<?php
/**
* Plugin Name: WP MinIO Sync
* Description: Sincroniza mídias com o MinIO (S3-compatível) de forma contínua (em lotes de 50) – somente da pasta uploads. Verifica se o arquivo existe localmente e se existe no bucket; se faltar local, baixa; se faltar no bucket, sobe. Registra cada operação em uma tabela customizada e exibe um contador na interface.
* Version: 1.0
* Author: Sergio Alexandre de Carvalho
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WP_MINIO_SYNC_PATH', plugin_dir_path( __FILE__ ) );
define( 'WP_MINIO_SYNC_MAIN_FILE', __FILE__ );

require_once WP_MINIO_SYNC_PATH . 'includes/install.php';
require_once WP_MINIO_SYNC_PATH . 'includes/admin.php';
require_once WP_MINIO_SYNC_PATH . 'includes/sync.php';
require_once WP_MINIO_SYNC_PATH . 'includes/utils.php';
require_once WP_MINIO_SYNC_PATH . 'includes/redirect.php';