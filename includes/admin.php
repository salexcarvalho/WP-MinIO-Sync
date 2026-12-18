<?php
if (! defined('ABSPATH')) {
    exit;
}

/* Cria a página de menu "MinIO Sync" no painel de administração. */
add_action('admin_menu', 'wp_minio_sync_create_menu');
function wp_minio_sync_create_menu()
{
    add_menu_page(
        'MinIO Sync',
        'MinIO Sync',
        'manage_options',
        'wp-minio-sync',
        'wp_minio_sync_render_settings_page',
        'dashicons-cloud',
        81
    );
}

/* Registra as configurações do MinIO Sync e adiciona os campos de configuração na página. */
add_action('admin_init', 'wp_minio_sync_register_settings');
function wp_minio_sync_register_settings()
{
    register_setting(
        'wp_minio_sync_options_group',
        'wp_minio_sync_options',
        ['sanitize_callback' => 'wp_minio_sync_sanitize_options']
    );

    add_settings_section(
        'wp_minio_sync_main_section',
        __('Configurações do MinIO', 'wp-minio-sync'),
        null,
        'wp-minio-sync'
    );

    add_settings_field('endpoint',   'Endpoint',   'wp_minio_sync_render_field_endpoint',   'wp-minio-sync', 'wp_minio_sync_main_section');
    add_settings_field('bucket',     'Bucket',     'wp_minio_sync_render_field_bucket',     'wp-minio-sync', 'wp_minio_sync_main_section');
    add_settings_field('region',     __('Região', 'wp-minio-sync'),     'wp_minio_sync_render_field_region',     'wp-minio-sync', 'wp_minio_sync_main_section');
    add_settings_field('access_key', 'Access Key', 'wp_minio_sync_render_field_access_key', 'wp-minio-sync', 'wp_minio_sync_main_section');
    add_settings_field('secret_key', 'Secret Key', 'wp_minio_sync_render_field_secret_key', 'wp-minio-sync', 'wp_minio_sync_main_section');
    add_settings_field('debug',      'Debug Log',  'wp_minio_sync_render_field_debug',      'wp-minio-sync', 'wp_minio_sync_main_section');
}

/* Renderiza o campo "Endpoint" para a configuração do MinIO. */
function wp_minio_sync_render_field_endpoint()
{
    $opts = wp_minio_sync_get_options();
?>
    <input type="text" name="wp_minio_sync_options[endpoint]" value="<?php echo esc_attr($opts['endpoint']); ?>" style="width:350px;" placeholder="https://seu-minio.com:9000" />
<?php
}

/* Renderiza o campo "Bucket" para a configuração do MinIO. */
function wp_minio_sync_render_field_bucket()
{
    $opts = wp_minio_sync_get_options();
?>
    <input type="text" name="wp_minio_sync_options[bucket]" value="<?php echo esc_attr($opts['bucket']); ?>" style="width:250px;" placeholder="nome-do-bucket" />
<?php
}

/* Renderiza o campo "Região" para a configuração do MinIO. */
function wp_minio_sync_render_field_region()
{
    $opts = wp_minio_sync_get_options();
?>
    <input type="text" name="wp_minio_sync_options[region]" value="<?php echo esc_attr($opts['region']); ?>" style="width:200px;" placeholder="us-east-1" />
<?php
}

/* Renderiza o campo "Access Key" para a configuração do MinIO. */
function wp_minio_sync_render_field_access_key()
{
    $opts = wp_minio_sync_get_options();
?>
    <input type="text" name="wp_minio_sync_options[access_key]" value="<?php echo esc_attr($opts['access_key']); ?>" style="width:250px;" placeholder="ACCESS_KEY" />
<?php
}

/* Renderiza o campo "Secret Key" para a configuração do MinIO. */
function wp_minio_sync_render_field_secret_key()
{
    $opts = wp_minio_sync_get_options();
?>
    <input type="password" name="wp_minio_sync_options[secret_key]" value="<?php echo esc_attr($opts['secret_key']); ?>" style="width:250px;" placeholder="SECRET_KEY" />
<?php
}

/* renderiza o campo "Debug Log" para a configuração do MinIO. */
function wp_minio_sync_render_field_debug()
{
    $opts = wp_minio_sync_get_options();
?>
    <select name="wp_minio_sync_options[debug]">
        <option value="no" <?php selected($opts['debug'], 'no'); ?>>Não</option>
        <option value="yes" <?php selected($opts['debug'], 'yes'); ?>>Sim</option>
    </select>
    <p class="description">Se "Sim", logs de requisição/resposta serão enviados ao error_log.</p>
<?php
}

/* Sanitiza as opções do MinIO Sync antes de salvá-las. */
function wp_minio_sync_sanitize_options($input)
{
    $output = [];
    $output['endpoint']   = isset($input['endpoint'])   ? esc_url_raw(trim($input['endpoint']))              : '';
    $output['bucket']     = isset($input['bucket'])     ? trim(sanitize_text_field($input['bucket']))     : '';
    $output['region']     = isset($input['region'])     ? trim(sanitize_text_field($input['region']))     : '';
    $output['access_key'] = isset($input['access_key']) ? trim(sanitize_text_field($input['access_key'])) : '';
    $output['secret_key'] = isset($input['secret_key']) ? trim(sanitize_text_field($input['secret_key'])) : '';
    $output['debug']      = (! empty($input['debug']) && $input['debug'] === 'yes') ? 'yes' : 'no';
    return $output;
}

/* Recupera as opções do MinIO Sync, preenchendo com valores padrão se necessário. */
function wp_minio_sync_get_options()
{
    $defaults = [
        'endpoint'   => '',
        'bucket'     => '',
        'region'     => '',
        'access_key' => '',
        'secret_key' => '',
        'debug'      => 'no',
    ];
    return wp_parse_args(get_option('wp_minio_sync_options', []), $defaults);
}

/* Renderiza a página de configurações do MinIO Sync. */
function wp_minio_sync_render_settings_page()
{
    if (! current_user_can('manage_options')) {
        return;
    }

    if (isset($_POST['test_connection'])) {
        check_admin_referer('wp_minio_sync_test_connection');
        $result = wp_minio_sync_test_connection();
        if ($result === true) {
            add_settings_error('wp_minio_sync_messages', 'wp_minio_sync_success', __('Conexão bem-sucedida! Credenciais e assinatura OK.', 'wp-minio-sync'), 'updated');
        } else {
            add_settings_error('wp_minio_sync_messages', 'wp_minio_sync_error', __('Falha na conexão: ', 'wp-minio-sync') . esc_html($result), 'error');
        }
    }

    $total_synced = wp_minio_sync_get_log_count();

    settings_errors('wp_minio_sync_messages');
?>
    <div class="wrap">
        <h1><?php esc_html_e('WP MinIO Sync - Configurações', 'wp-minio-sync'); ?></h1>
        <form method="post" action="options.php">
            <?php
            settings_fields('wp_minio_sync_options_group');
            do_settings_sections('wp-minio-sync');
            submit_button(__('Salvar Alterações', 'wp-minio-sync'));
            ?>
        </form>
        <form method="post" style="display:inline-block; margin-right:15px;">
            <?php wp_nonce_field('wp_minio_sync_test_connection'); ?>
            <input type="hidden" name="test_connection" value="1" />
            <?php submit_button(__('Testar Conexão', 'wp-minio-sync'), 'secondary'); ?>
        </form>
        <hr>
        <div id="wp-minio-sync-status" style="margin-bottom:10px; padding:5px; border:1px solid #ccc; width:60%; max-width:600px;">
            <p><strong><?php esc_html_e('Status:', 'wp-minio-sync'); ?></strong> <?php esc_html_e('Aguardando...', 'wp-minio-sync'); ?></p>
            <p id="wp-minio-sync-progress"><?php esc_html_e('Total sincronizados:', 'wp-minio-sync'); ?> <?php echo intval($total_synced); ?></p>
        </div>
        <button id="wp-minio-sync-btn-cycle" class="button button-primary"><?php esc_html_e('Sincronizar Mídias', 'wp-minio-sync'); ?></button>
        <hr>
        <h2><?php esc_html_e('Baixar Mídias por Período em Lote', 'wp-minio-sync'); ?></h2>
        <div id="wp-minio-sync-download-period-status" style="margin-top:10px; padding:5px; border:1px solid #ccc; width:60%; max-width:600px;">
            <p><strong><?php esc_html_e('Status:', 'wp-minio-sync'); ?></strong> <?php esc_html_e('Aguardando...', 'wp-minio-sync'); ?></p>
            <p id="wp-minio-sync-download-period-progress" data-total="0"><?php esc_html_e('Total baixados:', 'wp-minio-sync'); ?> 0</p>
        </div>
        <form id="wp-minio-sync-download-period-form">
            <table class="form-table">
                <tr>
                    <th scope="row"><label for="wp-minio-sync-start-date-period"><?php esc_html_e('Data Início', 'wp-minio-sync'); ?></label></th>
                    <td><input type="date" id="wp-minio-sync-start-date-period" name="start_date" required></td>
                </tr>
                <tr>
                    <th scope="row"><label for="wp-minio-sync-end-date-period"><?php esc_html_e('Data Fim', 'wp-minio-sync'); ?></label></th>
                    <td><input type="date" id="wp-minio-sync-end-date-period" name="end_date" required></td>
                </tr>
            </table>
            <button type="button" id="wp-minio-sync-download-period-btn-cycle" class="button button-primary"><?php esc_html_e('Baixar Mídias por Período', 'wp-minio-sync'); ?></button>
        </form>
    </div>
    <?php
}

/* Enfileira os scripts e localiza variáveis para o JavaScript de sincronização. */
add_action('admin_enqueue_scripts', 'wp_minio_sync_admin_enqueue');
function wp_minio_sync_admin_enqueue($hook_suffix)
{
    if ('toplevel_page_wp-minio-sync' !== $hook_suffix) {
        return;
    }
    wp_enqueue_script('wp-minio-sync', plugins_url('assets/js/wp-minio-sync.js', WP_MINIO_SYNC_MAIN_FILE), ['jquery'], WP_MINIO_SYNC_VERSION, true);
    $ajax_object = [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('wp_minio_sync_nonce'),
    ];
    wp_localize_script('wp-minio-sync', 'WPMinioSync', $ajax_object);
}

/* Adiciona uma coluna "MinIO Sync" na lista de mídias no admin. */
add_filter('manage_media_columns', 'wp_minio_sync_add_media_column');
function wp_minio_sync_add_media_column($columns)
{
    $columns['minio_sync'] = __('MinIO Sync', 'wp-minio-sync');
    return $columns;
}

/* Exibe o conteúdo da coluna "MinIO Sync" na lista de mídias, indicando se a mídia foi sincronizada. */
add_action('manage_media_custom_column', 'wp_minio_sync_media_column_content', 10, 2);
function wp_minio_sync_media_column_content($column_name, $post_id)
{
    if ('minio_sync' === $column_name) {
        $synced = get_post_meta($post_id, '_minio_synced', true);
        if ($synced) {
            echo '<span style="color:green;">' . esc_html__('Sincronizado', 'wp-minio-sync') . '</span>';
        } else {
            echo '<span style="color:red;">' . esc_html__('Não Sincronizado', 'wp-minio-sync') . '</span>';
        }
    }
}

/* Adiciona um filtro de seleção para sincronização no gerenciador de mídias. */
add_action('restrict_manage_posts', 'wp_minio_sync_media_filter');
function wp_minio_sync_media_filter()
{
    $screen = get_current_screen();
    if (isset($screen->post_type) && $screen->post_type === 'attachment') {
        $selected = isset($_GET['minio_sync_filter']) ? sanitize_text_field(wp_unslash($_GET['minio_sync_filter'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    ?>
        <select name="minio_sync_filter">
            <option value=""><?php esc_html_e('Todos', 'wp-minio-sync'); ?></option>
            <option value="synced" <?php selected($selected, 'synced'); ?>><?php esc_html_e('Sincronizado', 'wp-minio-sync'); ?></option>
            <option value="not_synced" <?php selected($selected, 'not_synced'); ?>><?php esc_html_e('Não Sincronizado', 'wp-minio-sync'); ?></option>
        </select>
<?php
    }
}

/* Modifica a query de mídias para filtrar itens sincronizados ou não sincronizados com base no filtro selecionado. */
add_filter('request', 'wp_minio_sync_filter_query');
function wp_minio_sync_filter_query($vars)
{
    if (isset($_GET['minio_sync_filter']) && '' !== $_GET['minio_sync_filter']) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $filter = sanitize_text_field(wp_unslash($_GET['minio_sync_filter'])); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ('synced' === $filter) {
            $vars['meta_key']    = '_minio_synced';
            $vars['meta_compare'] = 'EXISTS';
        } elseif ('not_synced' === $filter) {
            $vars['meta_query'] = [
                [
                    'key'     => '_minio_synced',
                    'compare' => 'NOT EXISTS',
                ],
            ];
        }
    }
    return $vars;
}
