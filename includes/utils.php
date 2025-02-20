<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* Registra uma mensagem de debug se a opção "debug" estiver ativada. */
function wp_minio_sync_debug( $msg ) {
    $opts = wp_minio_sync_get_options();
    if ( $opts['debug'] === 'yes' ) {
        error_log( "[WP MinIO Sync] " . $msg );
    }
}

/* Gera a chave de assinatura V4 para AWS com base no secret key, data, região e serviço. */
function wp_minio_sync_get_v4_signing_key( $secret_key, $date_stamp, $region, $service ) {
    $kDate    = hash_hmac( 'sha256', $date_stamp, 'AWS4' . $secret_key, true );
    $kRegion  = hash_hmac( 'sha256', $region, $kDate, true );
    $kService = hash_hmac( 'sha256', $service, $kRegion, true );
    return hash_hmac( 'sha256', 'aws4_request', $kService, true );
}

/* Retorna a "object key" do MinIO baseada no caminho relativo do arquivo na pasta de uploads. */
function wp_minio_sync_get_object_key( $local_file_path ) {
    $upload_dir = wp_upload_dir();
    $rel        = str_replace( $upload_dir['basedir'], '', $local_file_path );
    $rel        = ltrim( str_replace( '\\', '/', $rel ), '/' );
    wp_minio_sync_debug( "Generated object key: " . $rel );
    return $rel;
}
