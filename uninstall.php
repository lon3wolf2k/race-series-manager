<?php
/**
 * Uninstall Race Series Manager.
 *
 * Removes the plugin's settings and cached booklet PDFs. Events, races and
 * results are kept, so reinstalling the plugin brings them back.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
    exit;
}

delete_option( 'rsm_settings' );

$rsm_uploads = wp_upload_dir( null, false );
if ( empty( $rsm_uploads['error'] ) && ! empty( $rsm_uploads['basedir'] ) ) {
    $rsm_dir = trailingslashit( $rsm_uploads['basedir'] ) . 'rsm-booklets';

    if ( is_dir( $rsm_dir ) ) {
        foreach ( (array) glob( $rsm_dir . '/*' ) as $rsm_file ) {
            if ( $rsm_file && is_file( $rsm_file ) ) {
                wp_delete_file( $rsm_file );
            }
        }
        @rmdir( $rsm_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    }
}
