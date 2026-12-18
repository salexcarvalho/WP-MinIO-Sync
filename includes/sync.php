<?php
if (! defined('ABSPATH')) {
    exit;
}

/* Callback da ação AJAX que executa um ciclo de sincronização.
 * Processa um lote de anexos não sincronizados, realizando upload ou download conforme necessário. */
function wp_minio_sync_cycle_callback()
{
    check_ajax_referer('wp_minio_sync_nonce');

    if (! current_user_can('manage_options')) {
        wp_send_json_error(['message' => 'Permissão negada.']);
    }

    wp_minio_sync_debug("wp_minio_sync_cycle_callback chamado");

    $batchSize = 50;

    $attachments = get_posts([
        'post_type'      => 'attachment',
        'post_status'    => 'inherit',
        'posts_per_page' => $batchSize,
        'meta_query'     => [
            ['key' => '_minio_synced', 'compare' => 'NOT EXISTS']
        ],
        'fields' => 'ids',
    ]);

    $upload_dir     = wp_upload_dir();
    $upload_basedir = trailingslashit($upload_dir['basedir']);
    $attachments    = array_filter($attachments, function ($id) use ($upload_basedir) {
        $file = get_attached_file($id);
        return $file && (strpos($file, $upload_basedir) === 0);
    });

    if (empty($attachments)) {
        wp_minio_sync_debug("Nenhum anexo pendente na pasta uploads para sincronizar.");
        wp_send_json_success([
            'processedCount' => 0,
            'hasMore'        => false
        ]);
    }

    $opts = wp_minio_sync_get_options();
    wp_minio_sync_debug("Encontrados " . count($attachments) . " anexos pendentes na pasta uploads.");

    $processedCount = 0;
    foreach ($attachments as $attach_id) {
        $file_path = get_attached_file($attach_id);
        if (! $file_path) {
            wp_minio_sync_debug(" - #{$attach_id} sem caminho local. Ignorando.");
            continue;
        }

        $local_exists  = file_exists($file_path);
        $remote_exists = wp_minio_sync_head_object($opts, $file_path);

        if ($local_exists && ! $remote_exists) {
            $mime_type = get_post_mime_type($attach_id);
            $ok = wp_minio_sync_put_object($opts, $file_path, $mime_type);
            if ($ok) {
                wp_minio_sync_debug(" - #{$attach_id} enviado para o bucket.");
                wp_minio_sync_log($attach_id, 'upload', 'success', 'Enviado para o bucket.');
            } else {
                wp_minio_sync_debug(" - #{$attach_id} falha ao enviar para o bucket.");
                wp_minio_sync_log($attach_id, 'upload', 'fail', 'Falha no upload.');
            }
            $processedCount++;
        } elseif (! $local_exists && $remote_exists) {
            wp_mkdir_p(dirname($file_path));
            $ok = wp_minio_sync_get_object($opts, $file_path);
            if ($ok) {
                wp_minio_sync_debug(" - #{$attach_id} baixado do bucket.");
                wp_minio_sync_log($attach_id, 'download', 'success', 'Baixado do bucket.');
            } else {
                wp_minio_sync_debug(" - #{$attach_id} falha ao baixar do bucket.");
                wp_minio_sync_log($attach_id, 'download', 'fail', 'Falha no download.');
            }
            $processedCount++;
        } else {
            wp_minio_sync_debug(" - #{$attach_id} nada a fazer (local=" . ($local_exists ? "sim" : "não") . ", remote=" . ($remote_exists ? "sim" : "não") . ").");
            wp_minio_sync_log($attach_id, 'none', 'success', 'Nada a fazer.');
            $processedCount++;
        }

        update_post_meta($attach_id, '_minio_synced', 1);
    }

    $hasMore = (count($attachments) === $batchSize);
    wp_send_json_success([
        'processedCount' => $processedCount,
        'hasMore'        => $hasMore
    ]);
}
add_action('wp_ajax_wp_minio_sync_cycle', 'wp_minio_sync_cycle_callback');

/* Realiza uma requisição HEAD para verificar se o objeto (arquivo) existe no bucket do MinIO. */
function wp_minio_sync_head_object($opts, $file_path)
{
    $endpoint   = rtrim($opts['endpoint'], '/');
    $bucket     = $opts['bucket'];
    $region     = $opts['region'] ?: 'us-east-1';
    $acc_key    = $opts['access_key'];
    $sec_key    = $opts['secret_key'];
    $host       = parse_url($endpoint, PHP_URL_HOST);
    $object_key = wp_minio_sync_get_object_key($file_path);

    $method    = 'HEAD';
    $amz_date  = gmdate('Ymd\THis\Z');
    $date_stamp = gmdate('Ymd');
    $service   = 's3';

    $headers = [
        'host'       => $host,
        'x-amz-date' => $amz_date,
    ];
    $query   = '';
    $sorted  = $headers;
    uksort($sorted, 'strcasecmp');
    $canonical_headers = '';
    foreach ($sorted as $k => $v) {
        $canonical_headers .= strtolower($k) . ':' . $v . "\n";
    }
    $signed_headers_list = array_map('strtolower', array_keys($sorted));
    sort($signed_headers_list);
    $signed_headers = implode(';', $signed_headers_list);

    $payload_hash     = hash('sha256', '');
    $canonical_request = implode("\n", [
        $method,
        "/{$bucket}/{$object_key}",
        $query,
        $canonical_headers,
        $signed_headers,
        $payload_hash
    ]);
    $cr_hash = hash('sha256', $canonical_request);

    $credential_scope = "{$date_stamp}/{$region}/{$service}/aws4_request";
    $string_to_sign   = "AWS4-HMAC-SHA256\n{$amz_date}\n{$credential_scope}\n{$cr_hash}";

    $signing_key = wp_minio_sync_get_v4_signing_key($sec_key, $date_stamp, $region, $service);
    $signature   = hash_hmac('sha256', $string_to_sign, $signing_key);

    $auth_header = "AWS4-HMAC-SHA256 Credential={$acc_key}/{$credential_scope}, SignedHeaders={$signed_headers}, Signature={$signature}";
    $headers['Authorization'] = $auth_header;

    $url = $endpoint . "/{$bucket}/{$object_key}";
    $ch  = curl_init($url);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

    $curl_headers = [];
    foreach ($headers as $k => $v) {
        $curl_headers[] = "{$k}: {$v}";
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $curl_headers);

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err       = curl_error($ch);
    curl_close($ch);

    if ($err) {
        wp_minio_sync_debug("HEAD error cURL: {$err}");
        return false;
    }
    return ($http_code === 200);
}

/* Envia o objeto (arquivo) para o bucket do MinIO via método PUT. */
function wp_minio_sync_put_object($opts, $file_path, $mime_type)
{
    $contents = @file_get_contents($file_path);
    if ($contents === false) {
        wp_minio_sync_debug("Falha ao ler arquivo local: {$file_path}");
        return false;
    }
    return wp_minio_sync_put_or_get('PUT', $opts, $file_path, $mime_type, $contents);
}

/* Baixa o objeto (arquivo) do bucket do MinIO via método GET e salva-o localmente. */
function wp_minio_sync_get_object($opts, $file_path)
{
    $upload_dir     = wp_upload_dir();
    $upload_basedir = trailingslashit($upload_dir['basedir']);

    if (strpos($file_path, $upload_basedir) !== 0) {
        wp_minio_sync_debug("Arquivo fora da pasta de uploads: {$file_path}");
        return false;
    }

    $body = wp_minio_sync_put_or_get('GET', $opts, $file_path);
    if ($body === false) {
        wp_minio_sync_debug("Falha ao baixar o arquivo do MinIO: {$file_path}");
        return false;
    }

    if (file_put_contents($file_path, $body) === false) {
        wp_minio_sync_debug("Falha ao salvar o arquivo localmente: {$file_path}");
        return false;
    }

    wp_minio_sync_debug("Arquivo principal baixado e salvo com sucesso: {$file_path}");

    $mime = mime_content_type($file_path);
    if (strpos($mime, 'image/') === 0) {
        $file_rel      = wp_minio_sync_get_object_key($file_path);
        $file_url      = trailingslashit($upload_dir['baseurl']) . $file_rel;
        $attachment_id = attachment_url_to_postid($file_url);

        if ($attachment_id) {
            $meta = wp_get_attachment_metadata($attachment_id);
            if (! empty($meta['sizes']) && is_array($meta['sizes'])) {
                $base_dir = dirname($file_path);
                foreach ($meta['sizes'] as $size_key => $size_data) {
                    $size_file        = $base_dir . '/' . $size_data['file'];
                    $object_key_size  = wp_minio_sync_get_object_key($size_file);
                    $size_url         = $opts['endpoint'] . "/" . $opts['bucket'] . "/" . $object_key_size;
                    wp_minio_sync_debug("Tamanho '{$size_key}' - URL GET: {$size_url}");

                    if (! file_exists($size_file)) {
                        wp_minio_sync_debug("Tamanho '{$size_key}' não existe localmente: {$size_file}");
                        $body_size = wp_minio_sync_put_or_get('GET', $opts, $size_file);
                        if ($body_size !== false) {
                            if (file_put_contents($size_file, $body_size) !== false) {
                                wp_minio_sync_debug("Tamanho '{$size_key}' baixado com sucesso: {$size_file}");
                            } else {
                                wp_minio_sync_debug("Falha ao salvar o tamanho '{$size_key}': {$size_file}");
                            }
                        } else {
                            wp_minio_sync_debug("Falha ao baixar o tamanho '{$size_key}': {$size_file}");
                        }
                    } else {
                        wp_minio_sync_debug("Tamanho '{$size_key}' já existe localmente: {$size_file}");
                    }
                }
            } else {
                wp_minio_sync_debug("Metadados de tamanhos não encontrados para o attachment ID {$attachment_id}");
            }
        } else {
            wp_minio_sync_debug("Não foi possível determinar o attachment ID para o arquivo: {$file_path}");
        }
    }
    return true;
}

/* Função genérica que realiza requisições PUT ou GET para o bucket do MinIO.
 * Prepara os cabeçalhos de autenticação AWS Signature V4 e executa a requisição via cURL. */
function wp_minio_sync_put_or_get($method, $opts, $file_path, $mime_type = '', $payload = '')
{
    $endpoint   = rtrim($opts['endpoint'], '/');
    $bucket     = $opts['bucket'];
    $region     = $opts['region'] ?: 'us-east-1';
    $acc_key    = $opts['access_key'];
    $sec_key    = $opts['secret_key'];
    $host       = parse_url($endpoint, PHP_URL_HOST);
    $object_key = wp_minio_sync_get_object_key($file_path);

    $amz_date     = gmdate('Ymd\THis\Z');
    $date_stamp   = gmdate('Ymd');
    $service      = 's3';
    $canonical_uri = "/{$bucket}/{$object_key}";

    $headers = [
        'host'       => $host,
        'x-amz-date' => $amz_date,
    ];

    if ($method === 'PUT') {
        $headers['content-type'] = $mime_type;
        $headers['x-amz-content-sha256'] = hash('sha256', $payload);
    }

    $query  = '';
    $sorted = $headers;
    uksort($sorted, 'strcasecmp');
    $canonical_headers = '';
    foreach ($sorted as $k => $v) {
        $canonical_headers .= strtolower($k) . ':' . $v . "\n";
    }
    $signed_headers_list = array_map('strtolower', array_keys($sorted));
    sort($signed_headers_list);
    $signed_headers = implode(';', $signed_headers_list);

    $payload_hash     = ($method === 'PUT') ? hash('sha256', $payload) : hash('sha256', '');
    $canonical_request = implode("\n", [
        $method,
        $canonical_uri,
        $query,
        $canonical_headers,
        $signed_headers,
        $payload_hash
    ]);
    $cr_hash = hash('sha256', $canonical_request);

    $credential_scope = "{$date_stamp}/{$region}/{$service}/aws4_request";
    $string_to_sign   = "AWS4-HMAC-SHA256\n{$amz_date}\n{$credential_scope}\n{$cr_hash}";

    $signing_key = wp_minio_sync_get_v4_signing_key($sec_key, $date_stamp, $region, $service);
    $signature   = hash_hmac('sha256', $string_to_sign, $signing_key);

    $auth_header = "AWS4-HMAC-SHA256 Credential={$acc_key}/{$credential_scope}, SignedHeaders={$signed_headers}, Signature={$signature}";
    $headers['Authorization'] = $auth_header;

    $url = $endpoint . $canonical_uri;
    $ch  = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    if ($method === 'PUT') {
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'PUT');
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
    } else {
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    }

    $curl_headers = [];
    foreach ($headers as $k => $v) {
        $curl_headers[] = "{$k}: {$v}";
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $curl_headers);

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err       = curl_error($ch);
    curl_close($ch);

    if ($err) {
        wp_minio_sync_debug("{$method} error cURL: {$err}");
        return false;
    }
    if ($http_code !== 200 && $http_code !== 201) {
        wp_minio_sync_debug("{$method} falhou (HTTP {$http_code}). Resp: " . substr($response, 0, 200));
        return false;
    }

    $result = ($method === 'GET') ? $response : true;

    if ($method === 'PUT' && strpos($mime_type, 'image/') === 0) {
        $upload      = wp_upload_dir();
        $file_rel    = wp_minio_sync_get_object_key($file_path);
        $file_url    = trailingslashit($upload['baseurl']) . $file_rel;
        $attachment_id = attachment_url_to_postid($file_url);
        if ($attachment_id) {
            $meta = wp_get_attachment_metadata($attachment_id);
            if (! empty($meta['sizes']) && is_array($meta['sizes'])) {
                foreach ($meta['sizes'] as $size_key => $size_data) {
                    $size_file = dirname($file_path) . '/' . $size_data['file'];
                    if (file_exists($size_file)) {
                        if (! wp_minio_sync_head_object($opts, $size_file)) {
                            $size_mime = mime_content_type($size_file);
                            $payload_size = file_get_contents($size_file);
                            $upload_result = wp_minio_sync_put_object($opts, $size_file, $size_mime);
                            if ($upload_result) {
                                wp_minio_sync_debug("Tamanho '{$size_key}' do attachment {$attachment_id} enviado para o bucket.");
                                wp_minio_sync_log($attachment_id, 'upload', 'success', "Tamanho '{$size_key}' enviado.");
                            } else {
                                wp_minio_sync_debug("Falha ao enviar o tamanho '{$size_key}' do attachment {$attachment_id}.");
                                wp_minio_sync_log($attachment_id, 'upload', 'fail', "Falha no upload do tamanho '{$size_key}'.");
                            }
                        } else {
                            wp_minio_sync_debug("Tamanho '{$size_key}' do attachment {$attachment_id} já existe no bucket.");
                        }
                    } else {
                        wp_minio_sync_debug("Arquivo para o tamanho '{$size_key}' não existe: {$size_file}");
                    }
                }
            }
        } else {
            wp_minio_sync_debug("Não foi possível determinar o attachment ID para o arquivo: {$file_path}");
        }
    }

    return $result;
}

/* Registra uma entrada no log de sincronização no banco de dados. */
function wp_minio_sync_log($attachment_id, $operation, $status, $message = '')
{
    global $wpdb;
    $table_name = $wpdb->prefix . 'minio_sync_log';
    $wpdb->insert($table_name, [
        'attachment_id' => $attachment_id,
        'operation'     => $operation,
        'status'        => $status,
        'message'       => $message,
        'processed_at'  => current_time('mysql')
    ], [
        '%d',
        '%s',
        '%s',
        '%s',
        '%s'
    ]);
}

/* Retorna a quantidade total de registros no log de sincronização. */
function wp_minio_sync_get_log_count()
{
    global $wpdb;
    $table_name = $wpdb->prefix . 'minio_sync_log';
    return (int) $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
}

/* Testa a conexão com o bucket do MinIO.
 * Valida as configurações e realiza uma requisição GET para listar objetos no bucket. */
function wp_minio_sync_test_connection()
{
    $opts     = wp_minio_sync_get_options();
    $endpoint = $opts['endpoint'];
    $bucket   = $opts['bucket'];
    $region   = $opts['region'];
    $acc_key  = $opts['access_key'];
    $sec_key  = $opts['secret_key'];
    $debug    = $opts['debug'];

    if (! $endpoint || ! $bucket || ! $acc_key || ! $sec_key) {
        return "Preencha todos os campos (endpoint, bucket, region, access_key, secret_key).";
    }

    $method = 'GET';
    $host   = parse_url($endpoint, PHP_URL_HOST);
    if (! $host) {
        return "Endpoint inválido: não foi possível extrair o host.";
    }

    $base_uri      = "/{$bucket}";
    $query_params  = [
        'list-type' => '2',
        'max-keys'  => '1',
    ];
    $canonical_query = http_build_query($query_params, '', '&', PHP_QUERY_RFC3986);

    $amz_date   = gmdate('Ymd\THis\Z');
    $date_stamp = gmdate('Ymd');
    $payload_hash = hash("sha256", "");

    $canonical_headers = "host:{$host}\nx-amz-date:{$amz_date}\n";
    $signed_headers    = "host;x-amz-date";
    $canonical_request = implode("\n", [
        'GET',
        $base_uri,
        $canonical_query,
        $canonical_headers,
        $signed_headers,
        $payload_hash
    ]);
    $canonical_request_hash = hash('sha256', $canonical_request);

    $region = $region ?: 'us-east-1';
    $scope  = "{$date_stamp}/{$region}/s3/aws4_request";
    $string_to_sign = "AWS4-HMAC-SHA256\n{$amz_date}\n{$scope}\n{$canonical_request_hash}";

    $kDate    = hash_hmac('sha256', $date_stamp, 'AWS4' . $sec_key, true);
    $kRegion  = hash_hmac('sha256', $region, $kDate, true);
    $kService = hash_hmac('sha256', 's3', $kRegion, true);
    $kSigning = hash_hmac('sha256', 'aws4_request', $kService, true);
    $signature = hash_hmac('sha256', $string_to_sign, $kSigning);

    $auth_header = "AWS4-HMAC-SHA256 Credential={$acc_key}/{$scope}, SignedHeaders={$signed_headers}, Signature={$signature}";
    $headers     = [
        "Authorization: $auth_header",
        "x-amz-date: $amz_date",
        "Host: $host",
    ];

    $url = rtrim($endpoint, '/') . "{$base_uri}?{$canonical_query}";
    $ch  = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curl_err  = curl_error($ch);
    curl_close($ch);

    if ($debug === 'yes') {
        error_log("[WP MinIO Sync] TEST -> URL: {$url}");
        error_log("[WP MinIO Sync] TEST -> HTTP CODE: {$http_code}");
        error_log("[WP MinIO Sync] TEST -> RESPONSE: {$response}");
        if ($curl_err) {
            error_log("[WP MinIO Sync] TEST -> cURL Error: {$curl_err}");
        }
    }

    if ($curl_err) {
        return "Erro cURL: {$curl_err}";
    }
    if (in_array($http_code, [200, 204, 404])) {
        return true;
    }
    return "HTTP Code: {$http_code}. Resp: " . substr($response, 0, 200);
}
add_filter('wp_generate_attachment_metadata', 'wp_minio_sync_upload_attachment_all_sizes', 10, 2);

/* Ao gerar os metadados de um anexo, tenta sincronizar todos os tamanhos da imagem com o bucket do MinIO */
function wp_minio_sync_upload_attachment_all_sizes($metadata, $attachment_id)
{
    $mime = get_post_mime_type($attachment_id);
    if (strpos($mime, 'image/') !== 0) {
        wp_minio_sync_debug("Attachment {$attachment_id} não é imagem. Ignorando upload automático de tamanhos.");
        return $metadata;
    }

    $opts = wp_minio_sync_get_options();

    $file = get_attached_file($attachment_id);
    if ($file && file_exists($file)) {
        if (! wp_minio_sync_head_object($opts, $file)) {
            $result = wp_minio_sync_put_object($opts, $file, $mime);
            if ($result) {
                wp_minio_sync_debug("Attachment {$attachment_id} (arquivo principal) enviado para o bucket.");
                wp_minio_sync_log($attachment_id, 'upload', 'success', 'Arquivo principal enviado.');
            } else {
                wp_minio_sync_debug("Falha ao enviar o arquivo principal do attachment {$attachment_id} para o bucket.");
                wp_minio_sync_log($attachment_id, 'upload', 'fail', 'Falha no upload do arquivo principal.');
            }
        } else {
            wp_minio_sync_debug("Attachment {$attachment_id} (arquivo principal) já existe no bucket.");
        }
    } else {
        wp_minio_sync_debug("Attachment {$attachment_id} não possui arquivo local ou não foi encontrado.");
    }

    if (! empty($metadata['sizes']) && is_array($metadata['sizes'])) {
        $base_dir = dirname($file);
        foreach ($metadata['sizes'] as $size_key => $size_data) {
            $size_file = $base_dir . '/' . $size_data['file'];
            if (! file_exists($size_file)) {
                wp_minio_sync_debug("Attachment {$attachment_id} - tamanho '{$size_key}' não existe localmente: {$size_file}");
                continue;
            }
            if (! wp_minio_sync_head_object($opts, $size_file)) {
                $size_mime = mime_content_type($size_file);
                $result = wp_minio_sync_put_object($opts, $size_file, $size_mime);
                if ($result) {
                    wp_minio_sync_debug("Attachment {$attachment_id} - tamanho '{$size_key}' enviado para o bucket: {$size_file}");
                    wp_minio_sync_log($attachment_id, 'upload', 'success', "Tamanho '{$size_key}' enviado.");
                } else {
                    wp_minio_sync_debug("Attachment {$attachment_id} - falha no envio do tamanho '{$size_key}': {$size_file}");
                    wp_minio_sync_log($attachment_id, 'upload', 'fail', "Falha no upload do tamanho '{$size_key}'.");
                }
            } else {
                wp_minio_sync_debug("Attachment {$attachment_id} - tamanho '{$size_key}' já existe no bucket.");
            }
        }
    }

    update_post_meta($attachment_id, '_minio_synced', 1);
    return $metadata;
}

/* Função de filtro para excluir o arquivo do bucket do MinIO quando ele é excluído localmente. */
function wp_minio_sync_delete_object($file_path)
{
    $opts     = wp_minio_sync_get_options();
    $endpoint = rtrim($opts['endpoint'], '/');
    $bucket   = $opts['bucket'];
    $acc_key  = $opts['access_key'];
    $sec_key  = $opts['secret_key'];
    $region   = $opts['region'] ?: 'us-east-1';

    if (! $file_path || ! $bucket || ! $acc_key || ! $sec_key) {
        wp_minio_sync_debug("Erro ao excluir: configurações inválidas.");
        return $file_path;
    }

    $object_key    = wp_minio_sync_get_object_key($file_path);
    $canonical_uri = "/{$bucket}/{$object_key}";

    $method    = 'DELETE';
    $amz_date  = gmdate('Ymd\THis\Z');
    $date_stamp = gmdate('Ymd');
    $service   = 's3';

    $headers = [
        'host'       => parse_url($endpoint, PHP_URL_HOST),
        'x-amz-date' => $amz_date,
    ];

    $signed_headers  = implode(';', array_keys($headers));
    $canonical_headers = '';
    foreach ($headers as $k => $v) {
        $canonical_headers .= strtolower($k) . ':' . $v . "\n";
    }

    $payload_hash = hash('sha256', '');
    $canonical_request = implode("\n", [
        $method,
        $canonical_uri,
        '',
        $canonical_headers,
        $signed_headers,
        $payload_hash
    ]);
    $cr_hash = hash('sha256', $canonical_request);
    $credential_scope = "{$date_stamp}/{$region}/{$service}/aws4_request";
    $string_to_sign   = "AWS4-HMAC-SHA256\n{$amz_date}\n{$credential_scope}\n{$cr_hash}";

    $signing_key = wp_minio_sync_get_v4_signing_key($sec_key, $date_stamp, $region, $service);
    $signature   = hash_hmac('sha256', $string_to_sign, $signing_key);

    $auth_header = "AWS4-HMAC-SHA256 Credential={$acc_key}/{$credential_scope}, SignedHeaders={$signed_headers}, Signature={$signature}";
    $headers['Authorization'] = $auth_header;

    $url = "{$endpoint}{$canonical_uri}";
    $ch  = curl_init($url);
    curl_setopt($ch, CURLOPT_CUSTOMREQUEST, 'DELETE');
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    $curl_headers = [];

    foreach ($headers as $k => $v) {
        $curl_headers[] = "{$k}: {$v}";
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $curl_headers);

    $response  = curl_exec($ch);
    $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err       = curl_error($ch);
    curl_close($ch);

    if ($err) {
        wp_minio_sync_debug("Erro ao excluir {$object_key}: {$err}");
    } elseif ($http_code === 204 || $http_code === 200) {
        wp_minio_sync_debug("Arquivo {$object_key} removido do MinIO.");
    } else {
        wp_minio_sync_debug("Falha ao excluir {$object_key} (HTTP {$http_code}). Resp: " . substr($response, 0, 200));
    }

    return $file_path;
}
add_filter('wp_delete_file', 'wp_minio_sync_delete_object');

/**
 * Callback da ação AJAX que processa um ciclo de download por período.
 * Filtra os anexos (imagens) publicados entre as datas informadas, processando-os em lotes de 10.
 * Não leva em consideração a meta _minio_synced, ideal para pós-migração.
 */
function wp_minio_sync_download_period_cycle_callback() {
    check_ajax_referer( 'wp_minio_sync_nonce' );

    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( [ 'message' => 'Permissão negada.' ] );
    }

    $start_date = isset($_POST['start_date']) ? sanitize_text_field(wp_unslash($_POST['start_date'])) : '';
    $end_date   = isset($_POST['end_date']) ? sanitize_text_field(wp_unslash($_POST['end_date'])) : '';
    $offset     = isset($_POST['offset']) ? absint(wp_unslash($_POST['offset'])) : 0;

    if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $start_date ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $end_date ) ) {
        wp_send_json_error( [ 'message' => 'Datas inválidas.' ] );
    }

    $start_date_mysql = date( 'Y-m-d H:i:s', strtotime( $start_date . ' 00:00:00' ) );
    $end_date_mysql   = date( 'Y-m-d H:i:s', strtotime( $end_date . ' 23:59:59' ) );

    wp_minio_sync_debug( "Iniciando ciclo de download por período entre {$start_date_mysql} e {$end_date_mysql} com offset {$offset}" );

    $batchSize = 10;

    $args = [
        'post_type'      => 'attachment',
        'post_mime_type' => 'image',
        'post_status'    => 'inherit',
        'date_query'     => [
            [
                'after'     => $start_date_mysql,
                'before'    => $end_date_mysql,
                'inclusive' => true,
            ],
        ],
        'posts_per_page' => $batchSize,
        'offset'         => $offset,
        'orderby'        => 'ID',
        'order'          => 'ASC',
        'fields'         => 'ids',
    ];

    $attachments = get_posts( $args );
    $totalFound = count( $attachments );
    wp_minio_sync_debug( "Encontrados {$totalFound} anexos para este ciclo." );

    if ( empty( $attachments ) ) {
        wp_minio_sync_debug( "Nenhum anexo encontrado para o período informado com offset {$offset}." );
        wp_send_json_success( [
            'processedCount' => 0,
            'hasMore'        => false,
        ] );
    }

    $opts = wp_minio_sync_get_options();
    $processedCount = 0;

    foreach ( $attachments as $attachment_id ) {
        $file_path = get_attached_file( $attachment_id );

        if ( ! $file_path ) {
            wp_minio_sync_debug( "Attachment #{$attachment_id} sem caminho de arquivo." );
            continue;
        }

        wp_minio_sync_debug( "Processando attachment #{$attachment_id} com caminho: {$file_path}" );

        if ( file_exists( $file_path ) ) {
            wp_minio_sync_debug( "Attachment #{$attachment_id} já existe localmente. Ignorando download." );
            $processedCount++;
            continue;
        }

        $dir = dirname( $file_path );
        if ( ! file_exists( $dir ) ) {
            if ( wp_mkdir_p( $dir ) ) {
                wp_minio_sync_debug( "Diretório {$dir} criado com sucesso." );
            } else {
                wp_minio_sync_debug( "Falha ao criar o diretório {$dir}." );
                $processedCount++;
                continue;
            }
        }

        wp_minio_sync_debug( "Attachment #{$attachment_id} não encontrado localmente. Tentando baixar do bucket." );
        $downloaded = wp_minio_sync_get_object( $opts, $file_path );
        if ( $downloaded ) {
            wp_minio_sync_debug( "Attachment #{$attachment_id} baixado com sucesso." );
            wp_minio_sync_log( $attachment_id, 'download', 'success', 'Baixado do bucket.' );
        } else {
            wp_minio_sync_debug( "Falha ao baixar attachment #{$attachment_id}." );
            wp_minio_sync_log( $attachment_id, 'download', 'fail', 'Falha no download.' );
        }
        $processedCount++;
    }

    $args_count = $args;
    unset( $args_count['posts_per_page'], $args_count['offset'], $args_count['fields'] );
    $query      = new WP_Query( $args_count );
    $total_count = $query->found_posts;

    $newOffset = $offset + $batchSize;
    $hasMore   = ( $newOffset < $total_count );

    wp_minio_sync_debug( "Ciclo finalizado. Processados: {$processedCount}. Novo offset: {$newOffset}. HasMore: " . ($hasMore ? "true" : "false") );

    wp_send_json_success( [
        'processedCount' => $processedCount,
        'hasMore'        => $hasMore,
        'newOffset'      => $newOffset
    ] );
}
add_action( 'wp_ajax_wp_minio_sync_download_period_cycle', 'wp_minio_sync_download_period_cycle_callback' );
