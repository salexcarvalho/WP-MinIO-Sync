/**
 * Plugin Name:       WP MinIO Sync
 * Plugin URI:        https://github.com/salexcarvalho/WP-MinIO-Sync
 * Description:       Continuously syncs the uploads folder media with a MinIO (S3-compatible) bucket in batches of 50, logging every operation in a custom table.
 * Version:           1.0
 * Requires at least: 5.0
 * Requires PHP:      7.2
 * Author:            Sergio Alexandre de Carvalho
 * Author URI:        https://github.com/salexcarvalho
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-minio-sync
 *
 * @package WP_MinIO_Sync
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

define( 'WP_MINIO_SYNC_VERSION', '1.0' );
define( 'WP_MINIO_SYNC_PATH', plugin_dir_path( __FILE__ ) );
define( 'WP_MINIO_SYNC_MAIN_FILE', __FILE__ );

require_once WP_MINIO_SYNC_PATH . 'includes/install.php';
require_once WP_MINIO_SYNC_PATH . 'includes/admin.php';
require_once WP_MINIO_SYNC_PATH . 'includes/sync.php';
require_once WP_MINIO_SYNC_PATH . 'includes/utils.php';
require_once WP_MINIO_SYNC_PATH . 'includes/redirect.php';
