<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/* Converte uma URL local (do uploads) para a URL correspondente no MinIO. */
function wp_minio_sync_replace_url_in_string( $url ) {
    $opts = wp_minio_sync_get_options();
    $minio_endpoint = rtrim( $opts['endpoint'], '/' );
    $bucket = $opts['bucket'];
    
    $upload_dir = wp_upload_dir();
    $baseurl = trailingslashit( $upload_dir['baseurl'] );
    
    if ( strpos( $url, $baseurl ) === 0 ) {
        $relative = substr( $url, strlen( $baseurl ) );
        return "{$minio_endpoint}/{$bucket}/{$relative}";
    }
    
    return $url;
}

/* Substitui a URL da imagem anexada se a mídia já estiver sincronizada com o MinIO.
 * Se o post tiver o meta '_minio_synced' definido, a URL original é substituída pela nova URL. */
function wp_minio_sync_replace_image_url( $url, $post_id ) {
    if ( get_post_meta( $post_id, '_minio_synced', true ) ) {
        $new_url = wp_minio_sync_replace_url_in_string( $url );
        wp_minio_sync_debug( "Substituindo URL da mídia #{$post_id}: {$url} -> {$new_url}" );
        return $new_url;
    }
    return $url;
}
add_filter( 'wp_get_attachment_url', 'wp_minio_sync_replace_image_url', 10, 2 );

/* Substitui a URL da imagem no array retornado pela função wp_get_attachment_image_src,
 * garantindo que a URL da imagem sincronizada seja usada em vez da URL original. */
function wp_minio_sync_replace_attachment_image_src( $image, $attachment_id, $size, $icon ) {
    if ( is_array( $image ) && ! empty( $image[0] ) ) {
        $image[0] = wp_minio_sync_replace_image_url( $image[0], $attachment_id );
    }
    return $image;
}
add_filter( 'wp_get_attachment_image_src', 'wp_minio_sync_replace_attachment_image_src', 10, 4 );

/* Atualiza as URLs das fontes (srcset) das imagens para refletir as URLs sincronizadas no MinIO.
 * Percorre cada fonte e substitui sua URL pela nova URL gerada. */
function wp_minio_sync_replace_image_srcset( $sources, $size_array, $image_src, $image_meta, $attachment_id ) {
    foreach ( $sources as &$source ) {
        if ( isset( $source['url'] ) ) {
            $source['url'] = wp_minio_sync_replace_url_in_string( $source['url'] );
        }
    }
    return $sources;
}
add_filter( 'wp_calculate_image_srcset', 'wp_minio_sync_replace_image_srcset', 10, 5 );


/* Modifica a resposta preparada para o JavaScript ao inserir anexos,
 * substituindo a URL da imagem se ela estiver sincronizada com o MinIO. */
function wp_minio_sync_replace_attachment_for_js( $response, $attachment, $meta ) {
    if ( isset( $response['url'] ) ) {
        $response['url'] = wp_minio_sync_replace_image_url( $response['url'], $attachment->ID );
    }
    return $response;
}
add_filter( 'wp_prepare_attachment_for_js', 'wp_minio_sync_replace_attachment_for_js', 10, 3 );
