<?php
/**
 * Offline map for the mobile app: one PMTiles file of the area.
 *
 * The file is uploaded on RS Manager > Settings > Offline map. It is sent in
 * parts (assets/js/rsm-offline-map-upload.js), the same way as the data
 * import, so the host's upload limit does not matter. While it arrives it
 * sits in the protected uploads/rsm-import/ folder; once complete and
 * checked (PMTiles v3 header) it is moved to uploads/rsm-offline-map/ under
 * a new name for each upload, so apps and caches never mix two versions.
 *
 * The app learns its address, size, SHA-256 and version from
 * GET /wp-json/rsm/v1/app/offline-map and from the `offline_map` entry of
 * GET /wp-json/rsm/v1/app/events.
 *
 * PMTiles is already compressed, so it is uploaded as it is (no ZIP).
 *
 * @package RaceSeriesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Option that describes the current map file.
 */
if ( ! defined( 'RSM_OFFLINE_MAP_OPTION' ) ) {
    define( 'RSM_OFFLINE_MAP_OPTION', 'rsm_offline_map' );
}

/**
 * Largest map file accepted, in bytes (default 2 GB).
 *
 * @return int
 */
function rsm_offline_map_max_size() {
    return (int) apply_filters( 'rsm_offline_map_max_size', 2048 * MB_IN_BYTES );
}

/**
 * Public folder of the map file, created on first use.
 *
 * @return array|WP_Error { dir, url } with trailing slashes.
 */
function rsm_offline_map_public_dir() {
    $uploads = wp_upload_dir( null, false );
    if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
        return new WP_Error( 'rsm_offline_map_dir', esc_html__( 'The uploads folder cannot be written, so the file cannot be received.', 'race-series-manager' ) );
    }

    $dir = trailingslashit( $uploads['basedir'] ) . 'rsm-offline-map/';
    if ( ! is_dir( $dir ) && ! wp_mkdir_p( $dir ) ) {
        return new WP_Error( 'rsm_offline_map_dir', esc_html__( 'The uploads folder cannot be written, so the file cannot be received.', 'race-series-manager' ) );
    }

    if ( ! file_exists( $dir . 'index.php' ) ) {
        file_put_contents( $dir . 'index.php', "<?php\n// Silence is golden.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
    }

    return array(
        'dir' => $dir,
        'url' => trailingslashit( $uploads['baseurl'] ) . 'rsm-offline-map/',
    );
}

/**
 * Read the PMTiles v3 header (first 127 bytes) of a file.
 *
 * Layout from the PMTiles v3 specification: magic "PMTiles", version byte,
 * then little-endian fields; zoom levels at bytes 100-101, bounds as int32
 * degrees x 10^7 at 102-117, centre zoom at 118 and centre at 119-126.
 *
 * @param string $path File path.
 *
 * @return array|WP_Error
 */
function rsm_offline_map_read_header( $path ) {
    $handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    if ( ! $handle ) {
        return new WP_Error( 'rsm_offline_map_read', esc_html__( 'The file cannot be read.', 'race-series-manager' ) );
    }
    $head = fread( $handle, 127 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
    fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

    if ( ! is_string( $head ) || strlen( $head ) < 127 || 'PMTiles' !== substr( $head, 0, 7 ) ) {
        return new WP_Error( 'rsm_offline_map_type', esc_html__( 'This is not a PMTiles file.', 'race-series-manager' ) );
    }

    if ( 3 !== ord( $head[7] ) ) {
        return new WP_Error( 'rsm_offline_map_version', esc_html__( 'Only PMTiles version 3 files are supported.', 'race-series-manager' ) );
    }

    $int32 = function ( $offset ) use ( $head ) {
        $v = unpack( 'V', substr( $head, $offset, 4 ) );
        $v = (int) $v[1];
        return $v >= 2147483648 ? $v - 4294967296 : $v;
    };

    $tile_types = array( 0 => 'unknown', 1 => 'mvt', 2 => 'png', 3 => 'jpeg', 4 => 'webp', 5 => 'avif', 6 => 'mlt' );
    $tile_type  = ord( $head[99] );

    return array(
        'tile_type' => isset( $tile_types[ $tile_type ] ) ? $tile_types[ $tile_type ] : 'unknown',
        'min_zoom'  => ord( $head[100] ),
        'max_zoom'  => ord( $head[101] ),
        // west, south, east, north
        'bounds'    => array(
            $int32( 102 ) / 10000000,
            $int32( 106 ) / 10000000,
            $int32( 110 ) / 10000000,
            $int32( 114 ) / 10000000,
        ),
        'center'    => array(
            'lon'  => $int32( 119 ) / 10000000,
            'lat'  => $int32( 123 ) / 10000000,
            'zoom' => ord( $head[118] ),
        ),
    );
}

/**
 * The current map, as stored, or null.
 *
 * @return array|null
 */
function rsm_get_offline_map() {
    $map = get_option( RSM_OFFLINE_MAP_OPTION );

    if ( ! is_array( $map ) || empty( $map['file'] ) ) {
        return null;
    }

    $public = rsm_offline_map_public_dir();
    if ( is_wp_error( $public ) || ! is_file( $public['dir'] . $map['file'] ) ) {
        return null;
    }

    $map['url'] = $public['url'] . rawurlencode( $map['file'] );

    return $map;
}

/**
 * The current map as the app API shows it, or null when there is none.
 *
 * @return array|null
 */
function rsm_offline_map_api_data() {
    $map = rsm_get_offline_map();
    if ( ! $map ) {
        return null;
    }

    return array(
        'url'       => $map['url'],
        'version'   => (int) $map['version'],
        'size'      => (int) $map['size'],
        'sha256'    => (string) $map['sha256'],
        'uploaded'  => (string) $map['uploaded'],
        'format'    => 'pmtiles',
        'tile_type' => (string) $map['header']['tile_type'],
        'min_zoom'  => (int) $map['header']['min_zoom'],
        'max_zoom'  => (int) $map['header']['max_zoom'],
        'bounds'    => array_map( 'floatval', $map['header']['bounds'] ),
        'center'    => $map['header']['center'],
    );
}

/**
 * Check the request: capability, nonce and, unless starting, the upload.
 * Sends a JSON error and stops when something is wrong.
 *
 * @param bool $with_upload Whether the request names an upload.
 *
 * @return array { id, path, state } or an empty array.
 */
function rsm_offline_map_verify( $with_upload = true ) {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'You do not have permission to change the offline map.', 'race-series-manager' ) ), 403 );
    }

    if ( ! check_ajax_referer( 'rsm_offline_map', '_wpnonce', false ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'The page has expired. Reload it and try again.', 'race-series-manager' ) ), 403 );
    }

    if ( ! $with_upload ) {
        return array();
    }

    $id    = isset( $_POST['upload_id'] ) ? sanitize_key( wp_unslash( $_POST['upload_id'] ) ) : '';
    $state = preg_match( '/^[a-f0-9]{32}$/', $id ) ? get_transient( 'rsm_map_upload_' . $id ) : false;
    $dir   = rsm_chunked_import_dir();

    if ( ! is_array( $state ) || (int) $state['user'] !== get_current_user_id() || is_wp_error( $dir ) || ! is_file( $dir . $id . '.part' ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'This upload is no longer available. Please choose the file and upload it again.', 'race-series-manager' ) ), 400 );
    }

    return array(
        'id'    => $id,
        'path'  => $dir . $id . '.part',
        'state' => $state,
    );
}

/**
 * Remove an unfinished upload.
 *
 * @param array $upload From rsm_offline_map_verify().
 */
function rsm_offline_map_discard( $upload ) {
    if ( ! empty( $upload['path'] ) && is_file( $upload['path'] ) ) {
        wp_delete_file( $upload['path'] );
    }
    if ( ! empty( $upload['id'] ) ) {
        delete_transient( 'rsm_map_upload_' . $upload['id'] );
    }
}

/**
 * Step 1: reserve a temporary file.
 */
function rsm_ajax_offline_map_start() {
    rsm_offline_map_verify( false );

    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in rsm_offline_map_verify().
    $size = isset( $_POST['size'] ) ? absint( $_POST['size'] ) : 0;
    $name = isset( $_POST['name'] ) ? sanitize_file_name( wp_unslash( $_POST['name'] ) ) : '';
    // phpcs:enable

    if ( ! $size ) {
        wp_send_json_error( array( 'message' => esc_html__( 'No file was chosen. Please choose the .pmtiles file.', 'race-series-manager' ) ), 400 );
    }

    if ( 'pmtiles' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
        wp_send_json_error( array( 'message' => esc_html__( 'Please choose a .pmtiles file.', 'race-series-manager' ) ), 400 );
    }

    if ( $size > rsm_offline_map_max_size() ) {
        wp_send_json_error(
            array(
                'message' => esc_html(
                    sprintf(
                        /* translators: %s: size, e.g. "2 GB" */
                        __( 'The file is larger than %s.', 'race-series-manager' ),
                        size_format( rsm_offline_map_max_size() )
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
        'rsm_map_upload_' . $id,
        array(
            'user'     => get_current_user_id(),
            'size'     => $size,
            'name'     => $name,
            'received' => 0,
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
add_action( 'wp_ajax_rsm_offline_map_start', 'rsm_ajax_offline_map_start' );

/**
 * Step 2: append one piece.
 */
function rsm_ajax_offline_map_chunk() {
    $upload = rsm_offline_map_verify();
    $state  = $upload['state'];

    // phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in rsm_offline_map_verify().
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
        rsm_offline_map_discard( $upload );
        wp_send_json_error( array( 'message' => esc_html__( 'The file arrived damaged. Please try again.', 'race-series-manager' ) ), 400 );
    }

    // The first piece already shows whether this is a PMTiles file.
    if ( 0 === (int) $state['received'] && ( strlen( $bytes ) < 8 || 'PMTiles' !== substr( $bytes, 0, 7 ) ) ) {
        rsm_offline_map_discard( $upload );
        wp_send_json_error( array( 'message' => esc_html__( 'This is not a PMTiles file.', 'race-series-manager' ) ), 400 );
    }

    if ( false === file_put_contents( $upload['path'], $bytes, FILE_APPEND | LOCK_EX ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
        rsm_offline_map_discard( $upload );
        wp_send_json_error( array( 'message' => esc_html__( 'The uploads folder cannot be written, so the file cannot be received.', 'race-series-manager' ) ), 500 );
    }

    clearstatcache( true, $upload['path'] );
    $state['received'] = (int) filesize( $upload['path'] );
    set_transient( 'rsm_map_upload_' . $upload['id'], $state, DAY_IN_SECONDS );

    wp_send_json_success( array( 'received' => $state['received'] ) );
}
add_action( 'wp_ajax_rsm_offline_map_chunk', 'rsm_ajax_offline_map_chunk' );

/**
 * Step 3: check the whole file and make it the current map.
 */
function rsm_ajax_offline_map_finish() {
    $upload = rsm_offline_map_verify();
    $state  = $upload['state'];

    clearstatcache( true, $upload['path'] );
    if ( (int) $state['received'] !== (int) $state['size'] || (int) filesize( $upload['path'] ) !== (int) $state['size'] ) {
        rsm_offline_map_discard( $upload );
        wp_send_json_error( array( 'message' => esc_html__( 'The file arrived damaged. Please try again.', 'race-series-manager' ) ), 400 );
    }

    $header = rsm_offline_map_read_header( $upload['path'] );
    if ( is_wp_error( $header ) ) {
        rsm_offline_map_discard( $upload );
        wp_send_json_error( array( 'message' => $header->get_error_message() ), 400 );
    }

    $public = rsm_offline_map_public_dir();
    if ( is_wp_error( $public ) ) {
        rsm_offline_map_discard( $upload );
        wp_send_json_error( array( 'message' => $public->get_error_message() ), 500 );
    }

    if ( function_exists( 'set_time_limit' ) ) {
        @set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
    }

    $previous = get_option( RSM_OFFLINE_MAP_OPTION );
    $version  = ( is_array( $previous ) && ! empty( $previous['version'] ) ) ? (int) $previous['version'] + 1 : 1;
    $base     = sanitize_file_name( pathinfo( $state['name'], PATHINFO_FILENAME ) );
    $base     = '' !== $base ? $base : 'map';
    $file     = $base . '-v' . $version . '-' . substr( $upload['id'], 0, 8 ) . '.pmtiles';
    $sha256   = hash_file( 'sha256', $upload['path'] );

    // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
    if ( ! @rename( $upload['path'], $public['dir'] . $file ) && ! @copy( $upload['path'], $public['dir'] . $file ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        rsm_offline_map_discard( $upload );
        wp_send_json_error( array( 'message' => esc_html__( 'The uploads folder cannot be written, so the file cannot be received.', 'race-series-manager' ) ), 500 );
    }
    rsm_offline_map_discard( $upload );

    update_option(
        RSM_OFFLINE_MAP_OPTION,
        array(
            'file'     => $file,
            'name'     => $state['name'],
            'version'  => $version,
            'size'     => (int) $state['size'],
            'sha256'   => (string) $sha256,
            'uploaded' => gmdate( 'Y-m-d\TH:i:s\Z' ),
            'header'   => $header,
        ),
        false
    );

    // The old file goes once the new one is in place.
    if ( is_array( $previous ) && ! empty( $previous['file'] ) && $previous['file'] !== $file ) {
        $old = $public['dir'] . basename( $previous['file'] );
        if ( is_file( $old ) ) {
            wp_delete_file( $old );
        }
    }

    wp_send_json_success(
        array(
            'redirect' => add_query_arg(
                array(
                    'page'           => 'rsm-settings',
                    'rsm_map_status' => 'uploaded',
                ),
                admin_url( 'admin.php' )
            ) . '#offline_map',
        )
    );
}
add_action( 'wp_ajax_rsm_offline_map_finish', 'rsm_ajax_offline_map_finish' );

/**
 * Remove the current map (admin-post form).
 */
function rsm_handle_offline_map_delete() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to change the offline map.', 'race-series-manager' ) );
    }

    check_admin_referer( 'rsm_offline_map_delete' );

    $map = get_option( RSM_OFFLINE_MAP_OPTION );
    if ( is_array( $map ) && ! empty( $map['file'] ) ) {
        $public = rsm_offline_map_public_dir();
        if ( ! is_wp_error( $public ) && is_file( $public['dir'] . basename( $map['file'] ) ) ) {
            wp_delete_file( $public['dir'] . basename( $map['file'] ) );
        }
        // Keep the version number, so a later upload is still newer for the app.
        update_option( RSM_OFFLINE_MAP_OPTION, array( 'version' => (int) $map['version'] ), false );
    }

    wp_safe_redirect(
        add_query_arg(
            array(
                'page'           => 'rsm-settings',
                'rsm_map_status' => 'deleted',
            ),
            admin_url( 'admin.php' )
        ) . '#offline_map'
    );
    exit;
}
add_action( 'admin_post_rsm_offline_map_delete', 'rsm_handle_offline_map_delete' );

/**
 * GET /wp-json/rsm/v1/app/offline-map
 */
function rsm_offline_map_register_route() {
    register_rest_route(
        'rsm/v1',
        '/app/offline-map',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'permission_callback' => '__return_true',
            'callback'            => function () {
                $data = rsm_offline_map_api_data();
                if ( ! $data ) {
                    return new WP_Error( 'rsm_no_offline_map', __( 'No offline map has been uploaded.', 'race-series-manager' ), array( 'status' => 404 ) );
                }

                $response = new WP_REST_Response( $data, 200 );
                $response->header( 'Cache-Control', 'public, max-age=300' );
                return $response;
            },
        )
    );
}
add_action( 'rest_api_init', 'rsm_offline_map_register_route' );

/**
 * Card on RS Manager > Settings > Offline map.
 */
function rsm_render_offline_map_panel() {
    $map    = rsm_get_offline_map();
    $status = isset( $_GET['rsm_map_status'] ) ? sanitize_key( wp_unslash( $_GET['rsm_map_status'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- message only.
    ?>
    <div class="rsm-grid">
        <div class="rsm-card">
            <div class="rsm-card__header">
                <span class="rsm-card__kicker"><?php esc_html_e( 'Mobile app', 'race-series-manager' ); ?></span>
                <h2><?php esc_html_e( 'Offline map (PMTiles)', 'race-series-manager' ); ?></h2>
            </div>
            <p class="rsm-card__desc"><?php esc_html_e( 'Upload one .pmtiles file of the area. The mobile app downloads it once and shows the map without a connection. The file is sent in parts, so the host upload limit does not matter. A new upload replaces the old file and raises the version, so the app knows to download it again.', 'race-series-manager' ); ?></p>

            <?php if ( 'uploaded' === $status ) : ?>
                <div class="notice notice-success inline"><p><?php esc_html_e( 'The offline map was uploaded.', 'race-series-manager' ); ?></p></div>
            <?php elseif ( 'deleted' === $status ) : ?>
                <div class="notice notice-success inline"><p><?php esc_html_e( 'The offline map was removed.', 'race-series-manager' ); ?></p></div>
            <?php endif; ?>

            <?php if ( $map ) : ?>
                <dl class="rsm-offline-map__facts">
                    <dt><?php esc_html_e( 'File', 'race-series-manager' ); ?></dt>
                    <dd><a href="<?php echo esc_url( $map['url'] ); ?>"><?php echo esc_html( $map['name'] ); ?></a></dd>
                    <dt><?php esc_html_e( 'Version', 'race-series-manager' ); ?></dt>
                    <dd><?php echo esc_html( (string) (int) $map['version'] ); ?></dd>
                    <dt><?php esc_html_e( 'Size', 'race-series-manager' ); ?></dt>
                    <dd><?php echo esc_html( size_format( (int) $map['size'], 1 ) ); ?></dd>
                    <dt><?php esc_html_e( 'Zoom levels', 'race-series-manager' ); ?></dt>
                    <dd><?php echo esc_html( (int) $map['header']['min_zoom'] . '–' . (int) $map['header']['max_zoom'] . ' (' . $map['header']['tile_type'] . ')' ); ?></dd>
                    <dt><?php esc_html_e( 'Area', 'race-series-manager' ); ?></dt>
                    <dd><?php echo esc_html( implode( ', ', array_map( function ( $v ) { return number_format( (float) $v, 4, '.', '' ); }, $map['header']['bounds'] ) ) ); ?></dd>
                    <dt><?php esc_html_e( 'Uploaded', 'race-series-manager' ); ?></dt>
                    <dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), strtotime( $map['uploaded'] ) ) ); ?></dd>
                    <dt><?php esc_html_e( 'App API', 'race-series-manager' ); ?></dt>
                    <dd><a href="<?php echo esc_url( rest_url( 'rsm/v1/app/offline-map' ) ); ?>"><?php echo esc_html( rest_url( 'rsm/v1/app/offline-map' ) ); ?></a></dd>
                </dl>
            <?php else : ?>
                <p><strong><?php esc_html_e( 'No offline map has been uploaded.', 'race-series-manager' ); ?></strong></p>
            <?php endif; ?>

            <div class="rsm-tool">
                <form method="post" action="#" class="rsm-tool__form" data-rsm-offline-map-form>
                    <?php wp_nonce_field( 'rsm_offline_map' ); ?>
                    <label for="rsm_offline_map_file" class="rsm-tool__label"><?php echo $map ? esc_html__( 'Replace with a new .pmtiles file', 'race-series-manager' ) : esc_html__( 'Choose the .pmtiles file', 'race-series-manager' ); ?></label>
                    <input type="file" name="rsm_offline_map_file" id="rsm_offline_map_file" class="rsm-file" accept=".pmtiles" />
                    <p class="description">
                        <?php
                        echo esc_html(
                            sprintf(
                                /* translators: %s: size, e.g. "2 GB" */
                                __( 'Up to %s. Needs JavaScript.', 'race-series-manager' ),
                                size_format( rsm_offline_map_max_size() )
                            )
                        );
                        ?>
                    </p>
                    <?php submit_button( esc_html__( 'Upload map', 'race-series-manager' ), 'primary', 'submit', false ); ?>
                </form>

                <?php if ( $map ) : ?>
                    <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsm-tool__actions">
                        <?php wp_nonce_field( 'rsm_offline_map_delete' ); ?>
                        <input type="hidden" name="action" value="rsm_offline_map_delete" />
                        <?php submit_button( esc_html__( 'Remove map', 'race-series-manager' ), 'delete', 'submit', false ); ?>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php
}

/**
 * Load the upload script on the Settings page.
 *
 * @param string $hook Current admin page hook.
 */
function rsm_enqueue_offline_map_script( $hook ) {
    if ( get_plugin_page_hookname( 'rsm-settings', 'rsm-manager' ) !== $hook && 'rs_manager_page_rsm-settings' !== $hook ) {
        return;
    }

    wp_enqueue_script(
        'rsm-offline-map-upload',
        RSM_PLUGIN_URL . 'assets/js/rsm-offline-map-upload.js',
        array(),
        RSM_PLUGIN_VERSION,
        true
    );

    wp_localize_script(
        'rsm-offline-map-upload',
        'rsmOfflineMapUpload',
        array(
            'ajaxUrl'   => admin_url( 'admin-ajax.php' ),
            /* translators: %s: percentage done, e.g. "42%" */
            'uploading' => __( 'Uploading the map: %s', 'race-series-manager' ),
            'checking'  => __( 'Checking the file…', 'race-series-manager' ),
            'failed'    => __( 'The upload stopped:', 'race-series-manager' ),
            'network'   => __( 'The connection to the site was lost. Please try again.', 'race-series-manager' ),
            'noFile'    => __( 'No file was chosen. Please choose the .pmtiles file.', 'race-series-manager' ),
        )
    );
}
add_action( 'admin_enqueue_scripts', 'rsm_enqueue_offline_map_script' );
