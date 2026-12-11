<?php
/**
 * REST endpoint for the mobile app: GET /wp-json/rsm/v1/app/events
 *
 * One request returns the published events of one language with their
 * races nested inside, in a shape that is easy to read in an app: plain
 * numbers for distance and ascent, aid stations as rows, ISO 8601 dates,
 * the GPX file address with its last-change time, and a `modified` time per
 * event and per race so the app can tell what changed since its last sync.
 *
 * Query parameters:
 * - lang: Polylang language slug (en, el, ...). Default: the site's default
 *   language. Ignored when Polylang is not active.
 * - when: upcoming (default), past or all.
 *
 * `offline_map` holds the uploaded PMTiles file (address, version, size,
 * SHA-256, zoom levels, bounds) or null; see offline-map.php.
 *
 * The response carries an ETag. A request with the same If-None-Match gets
 * 304 Not Modified with no body. Cache-Control is no-cache, so a cache in
 * between must ask the site again before it reuses a copy.
 *
 * GET /wp-json/rsm/v1/app/config returns only the SOS switches and the
 * organizer contact, with no-store headers, so the app can check them each
 * time it opens without downloading the events.
 *
 * It follows the REST API settings: nothing is served while *Expose Events*
 * is off, races are left out while *Expose Races* is off, and the GPX
 * address is left out while *Expose GPX routes* is off. Only published
 * posts without a password are included.
 *
 * @package RaceSeriesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Version of the response shape. Raised when a field is renamed or removed,
 * not when one is added.
 */
if ( ! defined( 'RSM_APP_API_VERSION' ) ) {
    define( 'RSM_APP_API_VERSION', 1 );
}

/**
 * Register the app route.
 */
function rsm_app_api_register_routes() {
    $settings = function_exists( 'rsm_get_settings' ) ? rsm_get_settings() : array();

    if ( empty( $settings['rest_api_events'] ) ) {
        return;
    }

    register_rest_route(
        'rsm/v1',
        '/app/events',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'rsm_app_api_get_events',
            'permission_callback' => '__return_true',
            'args'                => array(
                'lang' => array(
                    'description'       => __( 'Language slug (Polylang). Default: the site default language.', 'race-series-manager' ),
                    'type'              => 'string',
                    'default'           => '',
                    'sanitize_callback' => 'sanitize_key',
                ),
                'when' => array(
                    'description' => __( 'Which events: upcoming, past or all.', 'race-series-manager' ),
                    'type'        => 'string',
                    'default'     => 'upcoming',
                    'enum'        => array( 'upcoming', 'past', 'all' ),
                ),
            ),
        )
    );

    register_rest_route(
        'rsm/v1',
        '/app/config',
        array(
            'methods'             => WP_REST_Server::READABLE,
            'callback'            => 'rsm_app_api_get_config',
            'permission_callback' => '__return_true',
        )
    );
}
add_action( 'rest_api_init', 'rsm_app_api_register_routes' );

/**
 * The SOS switches and the organizer contact, shared by both endpoints.
 *
 * @param array $settings Plugin settings.
 * @return array
 */
function rsm_app_api_sos_config( $settings ) {
    return array(
        'emergency'   => rsm_app_api_emergency( $settings ),
        'sos_enabled' => ! isset( $settings['app_sos_enabled'] ) || ! empty( $settings['app_sos_enabled'] ),
        'sos_112'     => ! isset( $settings['app_sos_112'] ) || ! empty( $settings['app_sos_112'] ),
    );
}

/**
 * Callback of GET rsm/v1/app/config. Never cached: the organizer may switch
 * SOS on or off minutes before a race.
 *
 * @return WP_REST_Response
 */
function rsm_app_api_get_config() {
    $body              = rsm_app_api_sos_config( rsm_get_settings() );
    $body['generated'] = gmdate( 'Y-m-d\TH:i:s\Z' );

    // LiteSpeed Cache and similar page caches: do not keep this response.
    do_action( 'litespeed_control_set_nocache', 'rsm app config' );

    $response = new WP_REST_Response( $body, 200 );
    $response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0' );
    $response->header( 'Pragma', 'no-cache' );
    $response->header( 'Expires', '0' );

    return $response;
}

/**
 * Language slugs of the site, or an empty array without Polylang.
 *
 * @return string[]
 */
function rsm_app_api_languages() {
    if ( ! function_exists( 'pll_languages_list' ) ) {
        return array();
    }

    return array_values( array_filter( array_map( 'sanitize_key', (array) pll_languages_list( array( 'fields' => 'slug' ) ) ) ) );
}

/**
 * Language of a post (Polylang slug), or '' without Polylang.
 *
 * @param int $post_id Post ID.
 *
 * @return string
 */
function rsm_app_api_post_lang( $post_id ) {
    if ( ! function_exists( 'pll_get_post_language' ) ) {
        return '';
    }

    $lang = pll_get_post_language( $post_id, 'slug' );

    return $lang ? sanitize_key( $lang ) : '';
}

/**
 * Translations of a post as language slug => post ID (published ones only).
 *
 * @param int $post_id Post ID.
 *
 * @return array
 */
function rsm_app_api_translations( $post_id ) {
    $out = array();

    if ( ! function_exists( 'pll_get_post_translations' ) ) {
        return $out;
    }

    foreach ( (array) pll_get_post_translations( $post_id ) as $slug => $id ) {
        $id = absint( $id );
        if ( $id && 'publish' === get_post_status( $id ) ) {
            $out[ sanitize_key( $slug ) ] = $id;
        }
    }

    return $out;
}

/**
 * First number in a free-text value: "44", "44 km", "44,5" and "2.300 m"
 * all give a number. Returns null when there is no number.
 *
 * A comma is read as a decimal point. With $thousands, a dot or comma
 * followed by groups of exactly three digits (e.g. "2.300" or "2,300") is
 * read as a thousands separator instead, because ascent in metres is often
 * typed that way; this is not used for kilometres, where "21.100" means 21.1.
 *
 * @param mixed $value     Stored value.
 * @param bool  $thousands Read "2.300" as 2300.
 *
 * @return float|null
 */
function rsm_app_api_number( $value, $thousands = false ) {
    $value = trim( (string) $value );

    if ( '' === $value ) {
        return null;
    }

    if ( ! preg_match( '/-?\d+(?:[.,]\d+)*/', $value, $m ) ) {
        return null;
    }

    $num = $m[0];

    if ( $thousands && preg_match( '/^-?\d{1,3}(?:[.,]\d{3})+$/', $num ) ) {
        $num = str_replace( array( '.', ',' ), '', $num );
    } else {
        $num = str_replace( ',', '.', $num );
        // Keep only the first decimal point.
        $parts = explode( '.', $num );
        $num   = array_shift( $parts ) . ( $parts ? '.' . implode( '', $parts ) : '' );
    }

    return is_numeric( $num ) ? (float) $num : null;
}

/**
 * Local date and time as ISO 8601 with the site's offset, e.g.
 * 2027-05-09T07:00:00+03:00. Empty when the date is missing or invalid.
 *
 * @param string $date Y-m-d.
 * @param string $time H:i (optional).
 *
 * @return string
 */
function rsm_app_api_iso_datetime( $date, $time = '' ) {
    $ts = rsm_local_datetime_to_timestamp( $date, $time );

    return $ts ? wp_date( 'c', $ts ) : '';
}

/**
 * Post's last change as ISO 8601 in UTC.
 *
 * @param WP_Post|int $post Post.
 *
 * @return string
 */
function rsm_app_api_modified( $post ) {
    $gmt = get_post_field( 'post_modified_gmt', $post );

    if ( ! $gmt || '0000-00-00 00:00:00' === $gmt ) {
        return '';
    }

    return mysql2date( 'Y-m-d\TH:i:s\Z', $gmt, false );
}

/**
 * Absolute URL of an image attachment in a given size, or ''.
 *
 * @param int    $attachment_id Attachment ID.
 * @param string $size          Image size.
 *
 * @return string
 */
function rsm_app_api_image_url( $attachment_id, $size = 'large' ) {
    $attachment_id = absint( $attachment_id );
    if ( ! $attachment_id ) {
        return '';
    }

    $url = wp_get_attachment_image_url( $attachment_id, $size );

    return $url ? $url : '';
}

/**
 * Editor HTML of an event section (announcement, rules, schedule, ...),
 * formatted as on the event page.
 *
 * @param int    $post_id  Post ID.
 * @param string $meta_key Meta key.
 *
 * @return string
 */
function rsm_app_api_section_html( $post_id, $meta_key ) {
    $raw = (string) get_post_meta( $post_id, $meta_key, true );

    if ( '' === trim( $raw ) ) {
        return '';
    }

    return wp_kses_post( wpautop( $raw ) );
}

/**
 * Races of an event in the requested language.
 *
 * A race may point to the event in any language (editors sometimes link a
 * Greek race to the English event), so races of every translation of the
 * event are looked at. From each translation group the race in the requested
 * language is kept, or else the one that exists, so a race missing its
 * translation still shows.
 *
 * @param int    $event_id Event post ID.
 * @param string $lang     Language slug or ''.
 * @param array  $settings Plugin settings.
 *
 * @return WP_Post[]
 */
function rsm_app_api_get_races( $event_id, $lang, $settings ) {
    $event_ids = function_exists( 'rsm_get_event_translation_ids' ) ? rsm_get_event_translation_ids( $event_id ) : array( absint( $event_id ) );

    $args = array_merge(
        array(
            'post_type'        => 'cmt_race',
            'post_status'      => 'publish',
            'posts_per_page'   => -1,
            'no_found_rows'    => true,
            'suppress_filters' => false,
            'meta_query'       => array(
                array(
                    'key'     => '_rsm_race_event_id',
                    'value'   => array_map( 'strval', $event_ids ),
                    'compare' => 'IN',
                ),
            ),
        ),
        rsm_get_race_ordering_args( $settings )
    );

    if ( function_exists( 'pll_get_post_translations' ) ) {
        // Every language: the pick below chooses.
        $args['lang'] = '';
    }

    $query = new WP_Query( $args );
    $races = array();

    foreach ( $query->posts as $race ) {
        if ( ! post_password_required( $race ) ) {
            $races[] = $race;
        }
    }

    if ( '' === $lang || ! function_exists( 'pll_get_post_translations' ) ) {
        return $races;
    }

    $groups = array();
    $order  = array();

    foreach ( $races as $race ) {
        $translations = array_map( 'absint', array_values( (array) pll_get_post_translations( $race->ID ) ) );
        $translations[] = $race->ID;
        $translations   = array_unique( $translations );
        sort( $translations );
        $key = implode( ',', $translations );

        if ( ! isset( $groups[ $key ] ) ) {
            $groups[ $key ] = $race;
            $order[]        = $key;
            continue;
        }

        if ( rsm_app_api_post_lang( $race->ID ) === $lang && rsm_app_api_post_lang( $groups[ $key ]->ID ) !== $lang ) {
            $groups[ $key ] = $race;
        }
    }

    $picked = array();
    foreach ( $order as $key ) {
        $picked[] = $groups[ $key ];
    }

    return $picked;
}

/**
 * App data of one race.
 *
 * @param WP_Post $race     Race post.
 * @param array   $settings Plugin settings.
 * @param bool    $is_past  Whether the event is over.
 *
 * @return array
 */
function rsm_app_api_race_data( $race, $settings, $is_past ) {
    $id     = $race->ID;
    $meta   = function ( $key ) use ( $id ) {
        return trim( (string) get_post_meta( $id, $key, true ) );
    };
    $status = rsm_get_race_status( $id );

    $aid_stations = array();
    foreach ( rsm_parse_aid_stations( (string) get_post_meta( $id, '_rsm_race_aid_stations', true ) ) as $row ) {
        $aid_stations[] = array(
            'name'    => $row['station'],
            'km'      => rsm_app_api_number( $row['km'] ),
            'dplus'   => rsm_app_api_number( $row['dplus'], true ),
            'dminus'  => rsm_app_api_number( $row['dminus'], true ),
            'cutoff'  => $row['cutoff'],
            'raw'     => array(
                'km'     => $row['km'],
                'dplus'  => $row['dplus'],
                'dminus' => $row['dminus'],
            ),
        );
    }

    $gpx = null;
    if ( ! empty( $settings['rest_api_gpx'] ) ) {
        $gpx_id  = absint( get_post_meta( $id, '_rsm_race_gpx_file_id', true ) );
        $gpx_url = $gpx_id ? wp_get_attachment_url( $gpx_id ) : '';
        if ( $gpx_url ) {
            $file = get_attached_file( $gpx_id );
            $gpx  = array(
                'url'      => $gpx_url,
                'modified' => rsm_app_api_modified( $gpx_id ),
                'size'     => ( $file && file_exists( $file ) ) ? (int) filesize( $file ) : null,
            );
        }
    }

    $reg_url = esc_url_raw( $meta( '_rsm_race_registration_link' ) );
    if ( $is_past || ! rsm_race_registration_open( $id ) ) {
        $reg_url = '';
    }

    $date       = $meta( '_rsm_race_date' );
    $start_time = $meta( '_rsm_race_start_time' );

    $data = array(
        'id'               => $id,
        'lang'             => rsm_app_api_post_lang( $id ),
        'translations'     => (object) rsm_app_api_translations( $id ),
        'title'            => html_entity_decode( get_the_title( $race ), ENT_QUOTES, 'UTF-8' ),
        'slug'             => $race->post_name,
        'url'              => get_permalink( $race ),
        'excerpt'          => has_excerpt( $race ) ? wp_strip_all_tags( get_the_excerpt( $race ) ) : '',
        'status'           => '' === $status ? 'scheduled' : $status,
        'date'             => $date,
        'start_time'       => $start_time,
        'start'            => rsm_app_api_iso_datetime( $date, $start_time ),
        'distance_km'      => rsm_app_api_number( $meta( '_rsm_race_distance' ) ),
        'elevation_gain_m' => rsm_app_api_number( $meta( '_rsm_race_elevation' ), true ),
        'cutoff_hours'     => rsm_app_api_number( $meta( '_rsm_race_cutoff_hours' ) ),
        'raw'              => array(
            'distance'  => $meta( '_rsm_race_distance' ),
            'elevation' => $meta( '_rsm_race_elevation' ),
        ),
        'start_location'   => array(
            'name' => $meta( '_rsm_race_start_location' ),
            'link' => esc_url_raw( $meta( '_rsm_race_start_location_link' ) ),
        ),
        'finish_location'  => array(
            'name' => $meta( '_rsm_race_finish_location' ),
            'link' => esc_url_raw( $meta( '_rsm_race_finish_location_link' ) ),
        ),
        'registration_url' => $reg_url,
        'itra_url'         => esc_url_raw( $meta( '_rsm_race_itra_link' ) ),
        'image'            => rsm_app_api_image_url( get_post_thumbnail_id( $race ) ),
        'aid_stations'     => $aid_stations,
        'gpx'              => $gpx,
        'modified'         => rsm_app_api_modified( $race ),
    );

    /**
     * Filter the app data of one race.
     *
     * @param array   $data     Race data.
     * @param WP_Post $race     Race post.
     * @param array   $settings Plugin settings.
     */
    return apply_filters( 'rsm_app_api_race', $data, $race, $settings );
}

/**
 * App data of one event, with its races.
 *
 * @param WP_Post $event    Event post.
 * @param string  $lang     Language slug or ''.
 * @param array   $settings Plugin settings.
 *
 * @return array
 */
function rsm_app_api_event_data( $event, $lang, $settings ) {
    $id    = $event->ID;
    $races = rsm_app_api_get_races( $id, $lang, $settings );
    $range = rsm_events_list_date_range( $id, $races );

    $today   = rsm_local_datetime_to_timestamp( wp_date( 'Y-m-d' ) );
    $is_past = $range['end'] && $today && $range['end'] < $today;

    $modified = rsm_app_api_modified( $event );

    $race_data = array();
    if ( ! empty( $settings['rest_api_races'] ) ) {
        foreach ( $races as $race ) {
            $row = rsm_app_api_race_data( $race, $settings, $is_past );
            if ( $row['modified'] > $modified ) {
                $modified = $row['modified'];
            }
            if ( ! empty( $row['gpx']['modified'] ) && $row['gpx']['modified'] > $modified ) {
                $modified = $row['gpx']['modified'];
            }
            $race_data[] = $row;
        }
    }

    $open_races = 0;
    foreach ( $races as $race ) {
        if ( rsm_race_registration_open( $race->ID ) ) {
            ++$open_races;
        }
    }

    $reg_url = esc_url_raw( (string) get_post_meta( $id, '_rsm_event_registration_url', true ) );
    if ( $is_past || ( $races && ! $open_races ) ) {
        $reg_url = '';
    }

    $results_url = '';
    if ( $is_past && function_exists( 'rsm_events_list_has_results' ) && rsm_events_list_has_results( $id ) && function_exists( 'rsm_get_results_page_url' ) ) {
        $results_url = rsm_get_results_page_url( $id );
    }

    $data = array(
        'id'           => $id,
        'lang'         => rsm_app_api_post_lang( $id ),
        'translations' => (object) rsm_app_api_translations( $id ),
        'title'        => html_entity_decode( get_the_title( $event ), ENT_QUOTES, 'UTF-8' ),
        'slug'         => $event->post_name,
        'url'          => get_permalink( $event ),
        'excerpt'      => has_excerpt( $event ) ? wp_strip_all_tags( get_the_excerpt( $event ) ) : '',
        'start_date'   => $range['start'] ? wp_date( 'Y-m-d', $range['start'] ) : '',
        'end_date'     => $range['end'] ? wp_date( 'Y-m-d', $range['end'] ) : '',
        'time'         => trim( (string) get_post_meta( $id, '_rsm_event_time', true ) ),
        'date_label'   => trim( (string) get_post_meta( $id, '_rsm_event_display_date', true ) ),
        'is_past'      => (bool) $is_past,
        'image'        => rsm_app_api_image_url( rsm_events_list_image_id( $event, $races ) ),
        'logo'         => rsm_app_api_image_url( get_post_meta( $id, '_rsm_event_logo_id', true ), 'medium' ),
        'links'        => array(
            'registration' => $reg_url,
            'participants' => esc_url_raw( (string) get_post_meta( $id, '_rsm_event_participants_url', true ) ),
            'live'         => esc_url_raw( (string) get_post_meta( $id, '_rsm_event_live_url', true ) ),
            'gallery'      => esc_url_raw( (string) get_post_meta( $id, '_rsm_event_gallery_url', true ) ),
            'results'      => $results_url,
        ),
        'sections'     => array(
            'info'         => wp_kses_post( apply_filters( 'the_content', $event->post_content ) ),
            'announcement' => rsm_app_api_section_html( $id, '_rsm_event_announcement' ),
            'rules'        => rsm_app_api_section_html( $id, '_rsm_event_rules' ),
            'schedule'     => rsm_app_api_section_html( $id, '_rsm_event_schedule' ),
            'access'       => rsm_app_api_section_html( $id, '_rsm_event_access' ),
            'travel'       => rsm_app_api_section_html( $id, '_rsm_event_travel' ),
            'contact'      => rsm_app_api_section_html( $id, '_rsm_event_contact' ),
        ),
        'races'        => $race_data,
        'modified'     => $modified,
    );

    /**
     * Filter the app data of one event.
     *
     * @param array   $data     Event data.
     * @param WP_Post $event    Event post.
     * @param array   $settings Plugin settings.
     */
    return apply_filters( 'rsm_app_api_event', $data, $event, $settings );
}

/**
 * Organizer emergency contact for the app's SOS screen, or null when none is set.
 *
 * @param array $settings Plugin settings.
 * @return array|null
 */
function rsm_app_api_emergency( $settings ) {
    $phone = isset( $settings['app_emergency_phone'] ) ? trim( (string) $settings['app_emergency_phone'] ) : '';

    if ( '' === $phone ) {
        return null;
    }

    return array(
        'phone' => $phone,
        'name'  => isset( $settings['app_emergency_name'] ) ? trim( (string) $settings['app_emergency_name'] ) : '',
    );
}

/**
 * Callback of GET rsm/v1/app/events.
 *
 * @param WP_REST_Request $request Request.
 *
 * @return WP_REST_Response|WP_Error
 */
function rsm_app_api_get_events( $request ) {
    $settings  = rsm_get_settings();
    $languages = rsm_app_api_languages();
    $lang      = (string) $request['lang'];
    $when      = (string) $request['when'];

    if ( $languages ) {
        if ( '' === $lang ) {
            $default = function_exists( 'pll_default_language' ) ? sanitize_key( (string) pll_default_language( 'slug' ) ) : '';
            $lang    = $default ? $default : $languages[0];
        } elseif ( ! in_array( $lang, $languages, true ) ) {
            return new WP_Error(
                'rsm_invalid_lang',
                /* translators: %s: comma-separated language slugs */
                sprintf( __( 'Unknown language. Use one of: %s', 'race-series-manager' ), implode( ', ', $languages ) ),
                array( 'status' => 400 )
            );
        }
    } else {
        $lang = '';
    }

    $args = array(
        'post_type'        => 'cmt_event',
        'post_status'      => 'publish',
        'posts_per_page'   => -1,
        'no_found_rows'    => true,
        'suppress_filters' => false,
        'orderby'          => 'menu_order title',
        'order'            => 'ASC',
    );

    if ( '' !== $lang && function_exists( 'pll_is_translated_post_type' ) && pll_is_translated_post_type( 'cmt_event' ) ) {
        $args['lang'] = $lang;
    }

    // Texts such as "Scheduled" and dates written by wp_date() in the
    // requested language, where the site has that locale.
    $switched = false;
    if ( '' !== $lang && function_exists( 'PLL' ) && function_exists( 'switch_to_locale' ) ) {
        $language = PLL()->model->get_language( $lang );
        if ( $language && ! empty( $language->locale ) ) {
            $switched = switch_to_locale( $language->locale );
        }
    }

    $query    = new WP_Query( $args );
    $upcoming = array();
    $past     = array();

    foreach ( $query->posts as $event ) {
        if ( post_password_required( $event ) ) {
            continue;
        }

        $row = rsm_app_api_event_data( $event, $lang, $settings );

        if ( $row['is_past'] ) {
            $past[] = $row;
        } else {
            $upcoming[] = $row;
        }
    }

    if ( $switched ) {
        restore_previous_locale();
    }

    // Soonest first; events without a date go last.
    usort(
        $upcoming,
        function ( $a, $b ) {
            $a_key = '' !== $a['start_date'] ? $a['start_date'] : '9999-99-99';
            $b_key = '' !== $b['start_date'] ? $b['start_date'] : '9999-99-99';

            return strcmp( $a_key, $b_key );
        }
    );

    // Most recent first.
    usort(
        $past,
        function ( $a, $b ) {
            return strcmp( $b['start_date'], $a['start_date'] );
        }
    );

    if ( 'upcoming' === $when ) {
        $events = $upcoming;
    } elseif ( 'past' === $when ) {
        $events = $past;
    } else {
        $events = array_merge( $upcoming, $past );
    }

    $modified = '';
    foreach ( $events as $event ) {
        if ( $event['modified'] > $modified ) {
            $modified = $event['modified'];
        }
    }

    $body = array(
        'api_version' => RSM_APP_API_VERSION,
        'lang'        => $lang,
        'languages'   => $languages,
        'when'        => $when,
        'timezone'    => wp_timezone_string(),
        'modified'    => $modified,
        'count'       => count( $events ),
        'events'      => $events,
        'offline_map' => function_exists( 'rsm_offline_map_api_data' ) ? rsm_offline_map_api_data() : null,
    ) + rsm_app_api_sos_config( $settings );

    $etag     = '"' . md5( wp_json_encode( $body ) ) . '"';
    $if_none  = (string) $request->get_header( 'if_none_match' );

    // "generated" changes on every call, so it is added after the ETag.
    $body['generated'] = gmdate( 'Y-m-d\TH:i:s\Z' );

    if ( '' !== $if_none && in_array( $etag, array_map( 'trim', explode( ',', $if_none ) ), true ) ) {
        $response = new WP_REST_Response( null, 304 );
    } else {
        $response = new WP_REST_Response( $body, 200 );
    }

    $response->header( 'ETag', $etag );
    // no-cache: caches may keep a copy but must revalidate it (cheap, thanks to
    // the ETag), so an SOS switch change is never served stale.
    $response->header( 'Cache-Control', 'no-cache' );
    if ( '' !== $lang ) {
        $response->header( 'Content-Language', $lang );
    }

    return $response;
}
