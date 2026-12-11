<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Who may change an RS Manager meta field over REST.
 *
 * WordPress calls this only for writes (add, update, delete); reading meta
 * follows the post's own read permission. Only users who can edit the post
 * may change its fields.
 *
 * @param bool   $allowed   Existing allowed value.
 * @param string $meta_key  Meta key.
 * @param int    $object_id Post ID.
 *
 * @return bool
 */
function rsm_rest_meta_auth( $allowed, $meta_key, $object_id ) {
    return current_user_can( 'edit_post', $object_id );
}

/**
 * Clean a meta value written over REST with the same rules as the edit
 * screen and the data import, so the API cannot store unfiltered values.
 *
 * @param mixed  $value    Meta value.
 * @param string $meta_key Meta key.
 *
 * @return mixed
 */
function rsm_rest_sanitize_meta( $value, $meta_key ) {
    if ( '_rsm_race_gallery_ids' === $meta_key ) {
        return rsm_sanitize_gallery_ids( is_array( $value ) ? $value : (string) $value );
    }

    if ( is_array( $value ) || is_object( $value ) ) {
        return '';
    }

    if ( in_array( $meta_key, array( '_rsm_race_show_hero', '_rsm_race_show_gpx_map', '_rsm_race_show_gpx_profile', '_rsm_race_show_elev_chart' ), true ) ) {
        return ( true === $value || '1' === (string) $value ) ? '1' : '0';
    }

    $clean = rsm_sanitize_imported_meta_value( $meta_key, $value );

    if ( null === $clean ) {
        $attachment_kinds = rsm_get_attachment_meta_kinds();
        return isset( $attachment_kinds[ $meta_key ] ) ? 0 : '';
    }

    return $clean;
}

/**
 * Hide RS Manager fields of password-protected posts in REST responses
 * until the right password is sent, as WordPress does for the content.
 *
 * @param WP_REST_Response $response Response.
 * @param WP_Post          $post     Post.
 * @param WP_REST_Request  $request  Request.
 *
 * @return WP_REST_Response
 */
function rsm_rest_hide_protected_fields( $response, $post, $request ) {
    if ( '' === $post->post_password || current_user_can( 'edit_post', $post->ID ) ) {
        return $response;
    }

    if ( hash_equals( $post->post_password, (string) $request['password'] ) ) {
        return $response;
    }

    $data = $response->get_data();

    if ( isset( $data['meta'] ) && is_array( $data['meta'] ) ) {
        foreach ( array_keys( $data['meta'] ) as $key ) {
            if ( 0 === strpos( $key, '_rsm_' ) ) {
                unset( $data['meta'][ $key ] );
            }
        }
    }

    unset( $data['gpx_file_url'] );

    $response->set_data( $data );

    return $response;
}
add_filter( 'rest_prepare_cmt_event', 'rsm_rest_hide_protected_fields', 10, 3 );
add_filter( 'rest_prepare_cmt_race', 'rsm_rest_hide_protected_fields', 10, 3 );

/**
 * Apply REST visibility preferences to custom post types.
 *
 * @param array  $args      Post type args.
 * @param string $post_type Post type slug.
 *
 * @return array
 */
function rsm_apply_rest_api_visibility_settings( $args, $post_type ) {
    $settings = function_exists( 'rsm_get_settings' ) ? rsm_get_settings() : array();

    $flags = array(
        'cmt_event'  => ! empty( $settings['rest_api_events'] ),
        'cmt_race'   => ! empty( $settings['rest_api_races'] ),
        'cmt_result' => ! empty( $settings['rest_api_results'] ),
    );

    if ( isset( $flags[ $post_type ] ) ) {
        $args['show_in_rest'] = (bool) $flags[ $post_type ];
    }

    return $args;
}
add_filter( 'register_post_type_args', 'rsm_apply_rest_api_visibility_settings', 10, 2 );

/**
 * Let the REST API show the registered RS Manager fields under `meta`.
 *
 * WordPress (since 4.9.8) adds `meta` to a post type's REST data only when
 * the post type supports 'custom-fields'. Events and Races did not, so the
 * fields registered below never appeared in /wp/v2/cmt_event or
 * /wp/v2/cmt_race. Support is added only for the types shared over REST.
 * The classic "Custom Fields" box that comes with it is removed again in
 * rsm_remove_custom_fields_box(), so the edit screens look as before.
 *
 * @param array  $args      Post type args.
 * @param string $post_type Post type slug.
 *
 * @return array
 */
function rsm_add_rest_custom_fields_support( $args, $post_type ) {
    if ( ! in_array( $post_type, array( 'cmt_event', 'cmt_race' ), true ) || empty( $args['show_in_rest'] ) ) {
        return $args;
    }

    $supports = isset( $args['supports'] ) && is_array( $args['supports'] ) ? $args['supports'] : array();
    if ( ! in_array( 'custom-fields', $supports, true ) ) {
        $supports[]       = 'custom-fields';
        $args['supports'] = $supports;
    }

    return $args;
}
add_filter( 'register_post_type_args', 'rsm_add_rest_custom_fields_support', 20, 2 );

/**
 * Remove the classic "Custom Fields" box from the Event and Race edit
 * screens: every field already has its own box.
 */
function rsm_remove_custom_fields_box() {
    remove_meta_box( 'postcustom', 'cmt_event', 'normal' );
    remove_meta_box( 'postcustom', 'cmt_race', 'normal' );
}
add_action( 'add_meta_boxes', 'rsm_remove_custom_fields_box', 99 );

/**
 * Register REST-visible meta fields for events and races when enabled.
 */
function rsm_register_rest_api_fields() {
    if ( ! function_exists( 'rsm_get_settings' ) ) {
        return;
    }

    $settings = rsm_get_settings();

    if ( ! empty( $settings['rest_api_events'] ) ) {
        rsm_register_event_rest_meta();
    }

    if ( ! empty( $settings['rest_api_races'] ) ) {
        rsm_register_race_rest_meta( ! empty( $settings['rest_api_gpx'] ) );
    }
}
add_action( 'rest_api_init', 'rsm_register_rest_api_fields' );

/**
 * Register REST meta for events.
 */
function rsm_register_event_rest_meta() {
    $meta_fields = array(
        '_rsm_event_announcement'      => array( 'type' => 'string' ),
        '_rsm_event_rules'             => array( 'type' => 'string' ),
        '_rsm_event_schedule'          => array( 'type' => 'string' ),
        '_rsm_event_access'            => array( 'type' => 'string' ),
        '_rsm_event_travel'            => array( 'type' => 'string' ),
        '_rsm_event_logo_id'           => array( 'type' => 'integer' ),
        '_rsm_event_contact'           => array( 'type' => 'string' ),
        '_rsm_event_registration_url'  => array( 'type' => 'string' ),
        '_rsm_event_participants_url'  => array( 'type' => 'string' ),
        '_rsm_event_live_url'          => array( 'type' => 'string' ),
        '_rsm_event_gallery_url'       => array( 'type' => 'string' ),
        '_rsm_event_date'              => array( 'type' => 'string' ),
        '_rsm_event_time'              => array( 'type' => 'string' ),
        '_rsm_event_display_date'      => array( 'type' => 'string' ),
    );

    foreach ( $meta_fields as $key => $schema ) {
        register_post_meta(
            'cmt_event',
            $key,
            array(
                'single'        => true,
                'type'          => $schema['type'],
                'show_in_rest'  => array(
                    'schema' => array(
                        'type' => $schema['type'],
                    ),
                ),
                'auth_callback'     => 'rsm_rest_meta_auth',
                'sanitize_callback' => 'rsm_rest_sanitize_meta',
            )
        );
    }
}

/**
 * Register REST meta for races.
 *
 * @param bool $include_gpx Whether the GPX file and the GPX / route download URL are exposed.
 */
function rsm_register_race_rest_meta( $include_gpx = true ) {
    $meta_fields = array(
        '_rsm_race_event_id'             => array( 'type' => 'integer' ),
        '_rsm_race_distance'             => array( 'type' => 'string' ),
        '_rsm_race_elevation'            => array( 'type' => 'string' ),
        '_rsm_race_date'                 => array( 'type' => 'string' ),
        '_rsm_race_start_time'           => array( 'type' => 'string' ),
        '_rsm_race_start_location'       => array( 'type' => 'string' ),
        '_rsm_race_start_location_link'  => array( 'type' => 'string' ),
        '_rsm_race_finish_location'      => array( 'type' => 'string' ),
        '_rsm_race_finish_location_link' => array( 'type' => 'string' ),
        '_rsm_race_cutoff_hours'         => array( 'type' => 'string' ),
        '_rsm_race_itra_link'            => array( 'type' => 'string' ),
        '_rsm_race_registration_link'    => array( 'type' => 'string' ),
        '_rsm_race_aid_stations'         => array( 'type' => 'string' ),
        '_rsm_race_plotaroute_embed'     => array( 'type' => 'string' ),
        '_rsm_race_route_url'            => array( 'type' => 'string' ),
        '_rsm_race_video_embed'          => array( 'type' => 'string' ),
        '_rsm_race_gallery_ids'          => array(
            'type'   => 'array',
            'schema' => array(
                'type'  => 'array',
                'items' => array(
                    'type' => 'integer',
                ),
            ),
        ),
        '_rsm_race_static_map_id'        => array( 'type' => 'integer' ),
        '_rsm_race_elev_chart_id'        => array( 'type' => 'integer' ),
        '_rsm_race_gpx_file_id'          => array( 'type' => 'integer' ),
        '_rsm_race_show_hero'            => array( 'type' => 'boolean' ),
        '_rsm_race_status'               => array( 'type' => 'string' ),
        '_rsm_race_show_gpx_map'         => array( 'type' => 'string' ),
        '_rsm_race_show_gpx_profile'     => array( 'type' => 'string' ),
        '_rsm_race_show_elev_chart'      => array( 'type' => 'string' ),
    );

    if ( ! $include_gpx ) {
        unset( $meta_fields['_rsm_race_gpx_file_id'], $meta_fields['_rsm_race_route_url'] );
    }

    foreach ( $meta_fields as $key => $schema ) {
        $schema_definition = isset( $schema['schema'] ) ? $schema['schema'] : array( 'type' => $schema['type'] );

        register_post_meta(
            'cmt_race',
            $key,
            array(
                'single'        => true,
                'type'          => $schema['type'],
                'show_in_rest'  => array(
                    'schema' => $schema_definition,
                ),
                'auth_callback'     => 'rsm_rest_meta_auth',
                'sanitize_callback' => 'rsm_rest_sanitize_meta',
            )
        );
    }

    if ( ! $include_gpx ) {
        return;
    }

    register_rest_field(
        'cmt_race',
        'gpx_file_url',
        array(
            'get_callback' => 'rsm_get_race_gpx_file_url',
            'schema'       => array(
                'description' => __( 'Absolute URL of the GPX file', 'race-series-manager' ),
                'type'        => 'string',
                'format'      => 'uri',
                'context'     => array( 'view', 'edit' ),
            ),
        )
    );
}

/**
 * Return the GPX file URL for a race.
 *
 * @param array $post REST post array.
 *
 * @return string
 */
function rsm_get_race_gpx_file_url( $post ) {
    $race_id     = isset( $post['id'] ) ? absint( $post['id'] ) : 0;
    $attachment  = $race_id ? get_post_meta( $race_id, '_rsm_race_gpx_file_id', true ) : 0;
    $gpx_url     = $attachment ? wp_get_attachment_url( $attachment ) : '';

    return $gpx_url ? $gpx_url : '';
}
