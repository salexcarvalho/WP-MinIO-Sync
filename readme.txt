=== WP MinIO Sync ===
Contributors: salexcarvalho
Tags: minio, s3, media, sync, uploads
Requires at least: 5.0
Tested up to: 7.2
Requires PHP: 7.2
Stable tag: 1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Syncs your uploads folder with a MinIO (S3-compatible) bucket in batches, logging every operation.

== Description ==

WP MinIO Sync keeps the media in your `uploads` folder in sync with a MinIO (or any S3-compatible) bucket. For each attachment it checks whether the file exists locally and in the bucket: if it is missing in the bucket it is uploaded, if it is missing locally it is downloaded.

**Features**

* Batch sync: 50 attachments per AJAX request.
* Automatic upload of new media and their generated image sizes.
* Automatic download of files missing locally, and download by date range.
* Connection test (AWS Signature V4).
* Operation log stored in a custom table, with a counter on the settings screen.
* Media URLs rewritten to the bucket for synced items.
* Remote delete: removing a media item also removes the object from the bucket.
* Optional debug mode writing to the PHP `error_log`.

**Requirements**

* A MinIO or S3-compatible server with endpoint, bucket, region, access key and secret key.
* PHP with the cURL extension.

**Privacy and security**

The plugin sends your media files to the endpoint you configure. Credentials are stored in the WordPress options table (`wp_minio_sync_options`). Use an access key restricted to the target bucket.

*Nota (PT-BR):* a interface do plugin está em português do Brasil.

== Installation ==

1. Upload the plugin folder to `/wp-content/plugins/`, or install the ZIP through **Plugins > Add New**.
2. Activate the plugin. The log table is created on activation.
3. Open **MinIO Sync** in the admin menu and fill in endpoint (for example `https://minio.example.com:9000`), bucket, region (for example `us-east-1`), access key and secret key.
4. Click **Testar Conexão** to validate, then **Sincronizar Mídias** to start syncing.

== Frequently Asked Questions ==

= Which region should I use? =

MinIO accepts any region; `us-east-1` is the default. It must match the region configured on your server.

= Does it work with AWS S3 or other S3-compatible services? =

It uses AWS Signature V4 with path-style URLs, so S3-compatible services that support this should work. Only MinIO has been tested.

= What happens when I delete a media item? =

The corresponding object is also deleted from the bucket.

== Changelog ==

= 1.0 =
* Initial release.
* Nonce added to the "test connection" action; admin script loaded only on the plugin screen; escaped output and stricter input validation.

== Upgrade Notice ==

= 1.0 =
Initial release.
