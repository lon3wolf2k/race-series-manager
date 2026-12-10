<?php
/**
 * Import a full data export in parts.
 *
 * Many hosts accept only small uploads (upload_max_filesize, post_max_size),
 * and an export ZIP with images is often larger. The import forms therefore
 * send the file in pieces that fit under the limit (assets/js/rsm-import-upload.js):
 *
 * 1. start  – reserve a temporary file for the current user.
 * 2. chunk  – append each piece, in order.
 * 3. media  – add the export's files to the Media Library, a few per request,
 *             so that no request runs into the PHP time limit.
 * 4. finish – import the Events, Races, Results and settings, then delete
 *             the temporary file.
 *
 * The temporary file lives in uploads/rsm-import/ under a random name, with
 * an .htaccess and index.php that keep it from being listed or served.
 * Without JavaScript the forms post the whole file as before.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Largest export that can be sent in parts, in bytes.
 *
 * @return int
 */
function rsm_chunked_import_max_size() {
    return (int) apply_filters( 'rsm_import_max_upload_size', 1024 * MB_IN_BYTES );
}

/**
 * Size of one piece: below what the server accepts in one request.
 *
 * @return int
 */
function rsm_chunked_import_chunk_size() {
    $limit = (int) wp_max_upload_size();
    $size  = $limit > 0 ? (int) floor( $limit * 0.8 ) : 2 * MB_IN_BYTES;

    return (int) max( 64 * KB_IN_BYTES, min( 2 * MB_IN_BYTES, $size ) );
}

/**
 * Folder for the temporary files, created and protected on first use.
 *
 * @return string|WP_Error Folder path with a trailing slash.
 */
function rsm_chunked_import_dir() {
    $uploads = wp_upload_dir( null, false );
    if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
        return new WP_Error( 'rsm_import_dir', esc_html__( 'The uploads folder cannot be written, so the file cannot be received.', 'race-series-manager' ) );
    }

    $dir = trailingslashit( $uploads['basedir'] ) . 'rsm-import/';

    if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
        return new WP_Error( 'rsm_import_dir', esc_html__( 'The uploads folder cannot be written, so the file cannot be received.', 'race-series-manager' ) );
    }

    if ( ! file_exists( $dir . 'index.php' ) ) {
        file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }

    if ( ! file_exists( $dir . '.htaccess' ) ) {
        file_put_contents( $dir . '.htaccess', "Options -Indexes\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }

    return $dir;
}

/**
 * Delete temporary files left by imports that were not finished.
 *
 * @param string $dir Folder path.
 */
function rsm_chunked_import_cleanup( $dir ) {
    foreach ( (array) glob( $dir . '*.part' ) as $file ) {
        if ( $file && is_file( $file ) && filemtime( $file ) < time() - DAY_IN_SECONDS ) {
            wp_delete_file( $file );
        }
    }
}

/**
 * Check the request: capability, nonce, and, unless starting, the upload
 * it belongs to. Sends a JSON error and stops when something is wrong.
 *
 * @param bool $with_upload Whether the request names an upload.
 *
 * @return array { id, path, state } for an upload, or an empty array.
 */
function rsm_chunked_import_verify( $with_upload = true ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to import data.', 'race-series-manager' ) ), 403 );
    }

    if ( ! check_ajax_referer( 'rsm_import_data', '_wpnonce', false ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'The page has expired. Reload it and try again.', 'race-series-manager' ) ), 403 );
    }

    if ( ! $with_upload ) {
        return array();
    }

    $id    = isset( $_POST['upload_id'] ) ? sanitize_key( wp_unslash( $_POST['upload_id'] ) ) : '';
    $state = preg_match( '/^[a-f0-9]{32}$/', $id ) ? get_transient( 'rsm_import_' . $id ) : false;
    $dir   = rsm_chunked_import_dir();

    if ( ! is_array( $state ) || (int) $state['user'] !== get_current_user_id() || is_wp_error( $dir ) || ! is_file( $dir . $id . '.part' ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'This upload is no longer available. Please choose the file and import it again.', 'race-series-manager' ) ), 400 );
    }

    return array(
        'id'    => $id,
        'path'  => $dir . $id . '.part',
        'state' => $state,
    );
}

/**
 * Remove an upload's file and state.
 *
 * @param array $upload From rsm_chunked_import_verify().
 */
function rsm_chunked_import_discard( $upload ) {
    if ( ! empty( $upload['path'] ) && is_file( $upload['path'] ) ) {
        wp_delete_file( $upload['path'] );
    }
    if ( ! empty( $upload['id'] ) ) {
        delete_transient( 'rsm_import_' . $upload['id'] );
    }
}

/**
 * Step 1: reserve a temporary file.
 */
function rsm_ajax_import_start() {
    rsm_chunked_import_verify( false );

    $size = isset( $_POST['size'] ) ? absint( $_POST['size'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in rsm_chunked_import_verify().

    if ( ! $size ) {
        wp_send_json_error( array( 'message' => esc_html__( 'No file was chosen. Please choose the file to import.', 'race-series-manager' ) ), 400 );
    }

    if ( $size > rsm_chunked_import_max_size() ) {
        wp_send_json_error(
            array(
                'message' => esc_html(
                    sprintf(
                        /* translators: %s: size, e.g. "1 GB" */
                        __( 'The file is larger than %s and cannot be imported.', 'race-series-manager' ),
                        size_format( rsm_chunked_import_max_size() )
                    )
                ),
            ),
            400
        );
    }

    $dir = rsm_chunked_import_dir();
    if ( is_wp_error( $dir ) ) {
        wp_send_json_error( array( 'message' => $dir->get_error_message() ), 500 );
    }

    rsm_chunked_import_cleanup( $dir );

    $id = bin2hex( random_bytes( 16 ) );
    if ( false === file_put_contents( $dir . $id . '.part', '' ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        wp_send_json_error( array( 'message' => esc_html__( 'The uploads folder cannot be written, so the file cannot be received.', 'race-series-manager' ) ), 500 );
    }

    set_transient(
        'rsm_import_' . $id,
        array(
            'user'       => get_current_user_id(),
            'size'       => $size,
            'received'   => 0,
            'prefetched' => 0,
        ),
        DAY_IN_SECONDS
    );

    wp_send_json_success(
        array(
            'upload_id'  => $id,
            'chunk_size' => rsm_chunked_import_chunk_size(),
        )
    );
}
add_action( 'wp_ajax_rsm_import_start', 'rsm_ajax_import_start' );

/**
 * Step 2: append one piece.
 */
function rsm_ajax_import_chunk() {
    $upload = rsm_chunked_import_verify();
    $state  = $upload['state'];

    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in rsm_chunked_import_verify().
    $offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : -1;
    $chunk  = isset( $_FILES['chunk'] ) ? $_FILES['chunk'] : null; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
    // phpcs:enable

    if ( ! $chunk || UPLOAD_ERR_OK !== (int) $chunk['error'] || ! is_uploaded_file( $chunk['tmp_name'] ) ) {
        wp_send_json_error( array( 'message' => rsm_import_upload_error_message( $chunk ) ), 400 );
    }

    if ( $offset !== (int) $state['received'] ) {
        // A piece arrived twice or out of order: tell the browser where to go on.
        wp_send_json_success( array( 'received' => (int) $state['received'] ) );
    }

    $bytes = file_get_contents( $chunk['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
    $len   = is_string( $bytes ) ? strlen( $bytes ) : 0;

    if ( ! $len || $state['received'] + $len > $state['size'] ) {
        rsm_chunked_import_discard( $upload );
        wp_send_json_error( array( 'message' => esc_html__( 'The file arrived damaged. Please try again.', 'race-series-manager' ) ), 400 );
    }

    if ( false === file_put_contents( $upload['path'], $bytes, FILE_APPEND | LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        rsm_chunked_import_discard( $upload );
        wp_send_json_error( array( 'message' => esc_html__( 'The uploads folder cannot be written, so the file cannot be received.', 'race-series-manager' ) ), 500 );
    }

    clearstatcache( true, $upload['path'] );
    $state['received'] = (int) filesize( $upload['path'] );
    set_transient( 'rsm_import_' . $upload['id'], $state, DAY_IN_SECONDS );

    wp_send_json_success( array( 'received' => $state['received'] ) );
}
add_action( 'wp_ajax_rsm_import_chunk', 'rsm_ajax_import_chunk' );

/**
 * Check that the whole file arrived and is an export; open it.
 *
 * @param array $upload From rsm_chunked_import_verify().
 *
 * @return array From rsm_transfer_read_upload(). Sends a JSON error otherwise.
 */
function rsm_chunked_import_open( $upload ) {
    if ( (int) $upload['state']['received'] !== (int) $upload['state']['size'] ) {
        rsm_chunked_import_discard( $upload );
        wp_send_json_error( array( 'message' => esc_html__( 'The file arrived damaged. Please try again.', 'race-series-manager' ) ), 400 );
    }

    $read = rsm_transfer_read_upload( $upload['path'] );
    if ( is_wp_error( $read ) ) {
        rsm_chunked_import_discard( $upload );
        wp_send_json_error( array( 'message' => $read->get_error_message() ), 400 );
    }

    return $read;
}

/**
 * Step 3: add the next files of the export to the Media Library.
 */
function rsm_ajax_import_media() {
    $upload = rsm_chunked_import_verify();
    $offset = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in rsm_chunked_import_verify().
    $read   = rsm_chunked_import_open( $upload );

    if ( function_exists( 'set_time_limit' ) ) {
        @set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    }

    $media = new RSM_Import_Media( $read['data'], $read['zip'] );
    $total = $media->media_count();
    $done  = $offset < $total ? $media->prefetch( $offset, 10, 12.0 ) : 0;
    $media->close();

    $state                = $upload['state'];
    $state['prefetched'] += (int) $media->stats['imported'];
    set_transient( 'rsm_import_' . $upload['id'], $state, DAY_IN_SECONDS );

    wp_send_json_success(
        array(
            'offset' => min( $total, $offset + $done ),
            'total'  => $total,
        )
    );
}
add_action( 'wp_ajax_rsm_import_media', 'rsm_ajax_import_media' );

/**
 * Step 4: import the items and settings, then delete the file.
 */
function rsm_ajax_import_finish() {
    $upload = rsm_chunked_import_verify();
    $update = ! empty( $_POST['rsm_import_update'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- checked in rsm_chunked_import_verify().

    $read = rsm_chunked_import_open( $upload );
    if ( $read['zip'] ) {
        $read['zip']->close();
    }

    rsm_import_data_from_file( $upload['path'], $update, (int) $upload['state']['prefetched'] );
    rsm_chunked_import_discard( $upload );

    set_transient( 'settings_errors', get_settings_errors(), 30 );

    wp_send_json_success(
        array(
            'redirect' => add_query_arg(
                array(
                    'page'             => 'rsm-settings',
                    'settings-updated' => 'true',
                ),
                admin_url( 'admin.php' )
            ) . '#tools',
        )
    );
}
add_action( 'wp_ajax_rsm_import_finish', 'rsm_ajax_import_finish' );

/**
 * Load the upload script on the Dashboard and Settings pages.
 *
 * @param string $hook Current admin page hook.
 */
function rsm_enqueue_import_upload_script( $hook ) {
    $pages = array( 'toplevel_page_rsm-manager', 'rs_manager_page_rsm-settings', get_plugin_page_hookname( 'rsm-settings', 'rsm-manager' ) );
    if ( ! in_array( $hook, $pages, true ) ) {
        return;
    }

    wp_enqueue_script(
        'rsm-import-upload',
        RSM_PLUGIN_URL . 'assets/js/rsm-import-upload.js',
        array(),
        RSM_PLUGIN_VERSION,
        true
    );

    wp_localize_script(
        'rsm-import-upload',
        'rsmImportUpload',
        array(
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            /* translators: %s: percentage done, e.g. "42%" */
            'uploading' => __( 'Uploading the file: %s', 'race-series-manager' ),
            /* translators: 1: files done, 2: number of files */
            'media'     => __( 'Adding files to the Media Library: %1$s of %2$s', 'race-series-manager' ),
            'importing' => __( 'Importing Events, Races and Results…', 'race-series-manager' ),
            'failed'    => __( 'The import stopped:', 'race-series-manager' ),
            'network'   => __( 'The connection to the site was lost. Please try again.', 'race-series-manager' ),
            'noFile'    => __( 'No file was chosen. Please choose the file to import.', 'race-series-manager' ),
        )
    );
}
add_action( 'admin_enqueue_scripts', 'rsm_enqueue_import_upload_script' );
