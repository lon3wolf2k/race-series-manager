<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Interactive route map and elevation profile drawn from the race GPX file
 * (Leaflet, bundled locally; map tiles from OpenStreetMap).
 */

/**
 * Register map assets.
 */
function rsm_register_gpx_map_assets() {
    wp_register_style( 'rsm-leaflet', RSM_PLUGIN_URL . 'assets/vendor/leaflet/leaflet.css', array(), '1.9.4' );
    wp_register_script( 'rsm-leaflet', RSM_PLUGIN_URL . 'assets/vendor/leaflet/leaflet.js', array(), '1.9.4', true );
    wp_register_script( 'rsm-gpx-map', RSM_PLUGIN_URL . 'assets/js/rsm-gpx-map.js', array( 'rsm-leaflet' ), RSM_PLUGIN_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'rsm_register_gpx_map_assets', 5 );

/**
 * URL of the race's GPX attachment, if any.
 *
 * @param int $race_id Race post ID.
 *
 * @return string
 */
function rsm_get_race_gpx_attachment_url( $race_id ) {
    $gpx_id = absint( get_post_meta( $race_id, '_rsm_race_gpx_file_id', true ) );

    return $gpx_id ? (string) wp_get_attachment_url( $gpx_id ) : '';
}

/**
 * Whether the GPX map is turned on for a race. When never saved, it is on
 * only for races without a route embed, so existing pages do not get two maps.
 *
 * @param int $race_id Race post ID.
 *
 * @return bool
 */
function rsm_race_gpx_map_enabled( $race_id ) {
    $flag = (string) get_post_meta( $race_id, '_rsm_race_show_gpx_map', true );

    if ( '' === $flag ) {
        return '' === trim( (string) get_post_meta( $race_id, '_rsm_race_plotaroute_embed', true ) );
    }

    return '1' === $flag;
}

/**
 * Whether the GPX elevation profile is turned on for a race. Races saved
 * before the map and profile had separate checkboxes have no profile flag:
 * they keep whatever the old combined checkbox (now the map flag) says.
 *
 * @param int $race_id Race post ID.
 *
 * @return bool
 */
function rsm_race_gpx_profile_enabled( $race_id ) {
    $flag = (string) get_post_meta( $race_id, '_rsm_race_show_gpx_profile', true );

    if ( '' === $flag ) {
        return rsm_race_gpx_map_enabled( $race_id );
    }

    return '1' === $flag;
}

/**
 * Render the map and/or elevation profile, enqueueing the assets.
 *
 * @param int $race_id Race post ID.
 *
 * @return string HTML, empty when there is no GPX file or both are off.
 */
function rsm_render_race_gpx_map( $race_id ) {
    $gpx_url      = rsm_get_race_gpx_attachment_url( $race_id );
    $show_map     = rsm_race_gpx_map_enabled( $race_id );
    $show_profile = rsm_race_gpx_profile_enabled( $race_id );

    if ( ! $gpx_url || ( ! $show_map && ! $show_profile ) ) {
        return '';
    }

    wp_enqueue_style( 'rsm-leaflet' );
    wp_enqueue_script( 'rsm-gpx-map' );
    wp_localize_script(
        'rsm-gpx-map',
        'rsmGpxMap',
        array(
            'tileUrl'     => 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
            'attribution' => '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a>',
            'start'       => rtrim( __( 'Start', 'race-series-manager' ), ': ' ),
            'finish'      => rtrim( __( 'Finish', 'race-series-manager' ), ': ' ),
            'distance'    => __( 'Distance', 'race-series-manager' ),
            'ascent'      => __( 'Ascent', 'race-series-manager' ),
            'maxAltitude' => __( 'Max altitude', 'race-series-manager' ),
            'error'       => __( 'The route map could not be loaded.', 'race-series-manager' ),
            'profile'     => __( 'Elevation profile', 'race-series-manager' ),
        )
    );

    ob_start();
    ?>
    <div class="rsm-gpx<?php echo $show_map ? '' : ' rsm-gpx--no-map'; ?>" data-gpx-url="<?php echo esc_url( $gpx_url ); ?>">
        <?php if ( $show_map ) : ?>
            <div class="rsm-gpx__map" role="region" aria-label="<?php esc_attr_e( 'Interactive route map', 'race-series-manager' ); ?>"></div>
        <?php endif; ?>
        <div class="rsm-gpx__stats" aria-live="polite"></div>
        <?php if ( $show_profile ) : ?>
            <div class="rsm-gpx__profile"></div>
        <?php endif; ?>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Load the map stylesheet in the head on race pages that show the map, so
 * the map does not render unstyled before the footer styles arrive.
 */
function rsm_enqueue_gpx_map_head_assets() {
    if ( ! is_singular( 'cmt_race' ) ) {
        return;
    }

    $race_id = get_queried_object_id();
    if ( rsm_get_race_gpx_attachment_url( $race_id ) && rsm_race_gpx_map_enabled( $race_id ) ) {
        wp_enqueue_style( 'rsm-leaflet' );
    }
}
add_action( 'wp_enqueue_scripts', 'rsm_enqueue_gpx_map_head_assets', 20 );
