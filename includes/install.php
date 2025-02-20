<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* Registra a função wp_minio_sync_install para ser executada quando o plugin for ativado,
 * criando a tabela de log de sincronização no banco de dados. */
register_activation_hook( WP_MINIO_SYNC_MAIN_FILE, 'wp_minio_sync_install' );
function wp_minio_sync_install() {
    global $wpdb;
    $table_name      = $wpdb->prefix . 'minio_sync_log';
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
      id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
      attachment_id bigint(20) UNSIGNED NOT NULL,
      operation varchar(20) NOT NULL,
      status varchar(20) NOT NULL,
      message text NULL,
      processed_at datetime NOT NULL,
      PRIMARY KEY  (id),
      KEY attachment_id (attachment_id)
    ) $charset_collate;";

    require_once( ABSPATH . 'wp-admin/includes/upgrade.php' );
    dbDelta( $sql );
}
