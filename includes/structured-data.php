<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * schema.org structured data (JSON-LD) for races and events, plus
 * "add to calendar" support (.ics download and Google Calendar link).
 */

/**
 * Start and end of a race as timestamps.
 *
 * End is start + cut-off hours when a cut-off is set, otherwise one hour
 * after a timed start, or the next day for a race without a start time.
 *
 * @param int $race_id Race post ID.
 *
 * @return array|null array( 'start' => int, 'end' => int, 'all_day' => bool ) or null without a date.
 */
function rsm_get_race_time_range( $race_id ) {
    $date = (string) get_post_meta( $race_id, '_rsm_race_date', true );
    $time = (string) get_post_meta( $race_id, '_rsm_race_start_time', true );

    $start = rsm_local_datetime_to_timestamp( $date, $time );
    if ( ! $start ) {
        return null;
    }

    $all_day = '' === trim( $time );
    $cutoff  = (float) str_replace( ',', '.', (string) get_post_meta( $race_id, '_rsm_race_cutoff_hours', true ) );

    if ( $cutoff > 0 && ! $all_day ) {
        $end = $start + (int) round( $cutoff * HOUR_IN_SECONDS );
    } elseif ( $all_day ) {
        $end = $start + DAY_IN_SECONDS;
    } else {
        $end = $start + HOUR_IN_SECONDS;
    }

    return array(
        'start'   => $start,
        'end'     => $end,
        'all_day' => $all_day,
    );
}

/**
 * Plain-text description for a post (excerpt, or trimmed content).
 *
 * @param int $post_id Post ID.
 *
 * @return string
 */
function rsm_get_plain_description( $post_id ) {
    $post = get_post( $post_id );
    if ( ! $post ) {
        return '';
    }

    $text = has_excerpt( $post ) ? $post->post_excerpt : $post->post_content;
    $text = wp_strip_all_tags( strip_shortcodes( $text ) );

    return wp_trim_words( $text, 50, '…' );
}

/**
 * schema.org SportsEvent data for a race.
 *
 * @param int $race_id Race post ID.
 *
 * @return array Empty when the race has no date.
 */
function rsm_get_race_schema( $race_id ) {
    $range = rsm_get_race_time_range( $race_id );
    if ( ! $range ) {
        return array();
    }

    $tz        = wp_timezone();
    $format    = $range['all_day'] ? 'Y-m-d' : 'c';
    $event_id  = absint( get_post_meta( $race_id, '_rsm_race_event_id', true ) );
    $start_loc = (string) get_post_meta( $race_id, '_rsm_race_start_location', true );

    $location_name = $start_loc;
    if ( '' === $location_name ) {
        $location_name = $event_id ? get_the_title( $event_id ) : get_bloginfo( 'name' );
    }

    $schema = array(
        '@context'            => 'https://schema.org',
        '@type'               => 'SportsEvent',
        'name'                => get_the_title( $race_id ),
        'url'                 => get_permalink( $race_id ),
        'startDate'           => wp_date( $format, $range['start'], $tz ),
        'eventStatus'         => rsm_get_race_schema_status( $race_id ),
        'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
        'location'            => array(
            '@type' => 'Place',
            'name'  => $location_name,
        ),
        'organizer'           => array(
            '@type' => 'Organization',
            'name'  => get_bloginfo( 'name' ),
            'url'   => home_url( '/' ),
        ),
    );

    if ( ! $range['all_day'] ) {
        $schema['endDate'] = wp_date( 'c', $range['end'], $tz );
    }

    $map_link = (string) get_post_meta( $race_id, '_rsm_race_start_location_link', true );
    if ( $map_link ) {
        $schema['location']['hasMap'] = $map_link;
    }

    $description = rsm_get_plain_description( $race_id );
    if ( $description ) {
        $schema['description'] = $description;
    }

    $image = get_the_post_thumbnail_url( $race_id, 'large' );
    if ( $image ) {
        $schema['image'] = array( $image );
    }

    if ( $event_id ) {
        $schema['superEvent'] = array(
            '@type' => 'SportsEvent',
            'name'  => get_the_title( $event_id ),
            'url'   => get_permalink( $event_id ),
        );

        $reg_url = (string) get_post_meta( $event_id, '_rsm_event_registration_url', true );
        if ( $reg_url ) {
            $schema['offers'] = array(
                '@type'        => 'Offer',
                'url'          => $reg_url,
                'availability' => 'sold_out' === rsm_get_race_status( $race_id )
                    ? 'https://schema.org/SoldOut'
                    : 'https://schema.org/InStock',
            );
        }
    }

    /**
     * Filter the schema.org data printed for a race.
     *
     * @param array $schema  Schema data.
     * @param int   $race_id Race post ID.
     */
    return apply_filters( 'rsm_race_schema', $schema, $race_id );
}

/**
 * schema.org data for an event, listing its dated races as sub-events.
 *
 * @param int $event_id Event post ID.
 *
 * @return array Empty when no date is known.
 */
function rsm_get_event_schema( $event_id ) {
    $races = get_posts(
        array(
            'post_type'      => 'cmt_race',
            'post_status'    => 'publish',
            'posts_per_page' => 100,
            'no_found_rows'  => true,
            'meta_query'     => array(
                array(
                    'key'   => '_rsm_race_event_id',
                    'value' => $event_id,
                ),
            ),
        )
    );

    $sub_events = array();
    $starts     = array();
    $ends       = array();

    foreach ( $races as $race ) {
        $race_schema = rsm_get_race_schema( $race->ID );
        if ( empty( $race_schema ) ) {
            continue;
        }

        $range    = rsm_get_race_time_range( $race->ID );
        $starts[] = $range['start'];
        $ends[]   = $range['end'];

        unset( $race_schema['@context'], $race_schema['superEvent'] );
        $sub_events[] = $race_schema;
    }

    $start = rsm_local_datetime_to_timestamp(
        get_post_meta( $event_id, '_rsm_event_date', true ),
        get_post_meta( $event_id, '_rsm_event_time', true )
    );

    if ( ! $start && $starts ) {
        $start = min( $starts );
    }

    if ( ! $start ) {
        return array();
    }

    $schema = array(
        '@context'            => 'https://schema.org',
        '@type'               => 'SportsEvent',
        'name'                => get_the_title( $event_id ),
        'url'                 => get_permalink( $event_id ),
        'startDate'           => wp_date( 'c', $start, wp_timezone() ),
        'eventStatus'         => 'https://schema.org/EventScheduled',
        'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
        'location'            => array(
            '@type' => 'Place',
            'name'  => get_the_title( $event_id ),
        ),
        'organizer'           => array(
            '@type' => 'Organization',
            'name'  => get_bloginfo( 'name' ),
            'url'   => home_url( '/' ),
        ),
    );

    if ( $ends ) {
        $schema['endDate'] = wp_date( 'c', max( $ends ), wp_timezone() );
    }

    if ( $sub_events ) {
        $schema['subEvent'] = $sub_events;
        $schema['location'] = $sub_events[0]['location'];
    }

    $description = rsm_get_plain_description( $event_id );
    if ( $description ) {
        $schema['description'] = $description;
    }

    $image = get_the_post_thumbnail_url( $event_id, 'large' );
    if ( $image ) {
        $schema['image'] = array( $image );
    }

    /**
     * Filter the schema.org data printed for an event.
     *
     * @param array $schema   Schema data.
     * @param int   $event_id Event post ID.
     */
    return apply_filters( 'rsm_event_schema', $schema, $event_id );
}

/**
 * Print JSON-LD in the page head on single races and events.
 */
function rsm_print_structured_data() {
    if ( is_singular( 'cmt_race' ) ) {
        $schema = rsm_get_race_schema( get_queried_object_id() );
    } elseif ( is_singular( 'cmt_event' ) && ! isset( $_GET['rsm_event_results'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        $schema = rsm_get_event_schema( get_queried_object_id() );
    } else {
        return;
    }

    if ( empty( $schema ) || post_password_required( get_queried_object_id() ) ) {
        return;
    }

    echo "\n" . '<script type="application/ld+json">' . wp_json_encode( $schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG ) . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
add_action( 'wp_head', 'rsm_print_structured_data' );

// -----------------------------------------------------------------------------
// Add to calendar
// -----------------------------------------------------------------------------

/**
 * Whether calendar buttons make sense for a race (has a date, not over,
 * not cancelled or postponed).
 *
 * @param int $race_id Race post ID.
 *
 * @return bool
 */
function rsm_race_has_calendar( $race_id ) {
    $range = rsm_get_race_time_range( $race_id );

    return $range
        && $range['end'] > time()
        && ! in_array( rsm_get_race_status( $race_id ), array( 'cancelled', 'postponed' ), true );
}

/**
 * URL that downloads the race as an .ics file.
 *
 * @param int $race_id Race post ID.
 *
 * @return string
 */
function rsm_get_race_ics_url( $race_id ) {
    return add_query_arg( 'rsm_ics', '1', get_permalink( $race_id ) );
}

/**
 * Google Calendar "add event" link for a race.
 *
 * @param int $race_id Race post ID.
 *
 * @return string
 */
function rsm_get_race_google_calendar_url( $race_id ) {
    $range = rsm_get_race_time_range( $race_id );
    if ( ! $range ) {
        return '';
    }

    if ( $range['all_day'] ) {
        $tz    = wp_timezone();
        $dates = wp_date( 'Ymd', $range['start'], $tz ) . '/' . wp_date( 'Ymd', $range['end'], $tz );
    } else {
        $dates = gmdate( 'Ymd\THis\Z', $range['start'] ) . '/' . gmdate( 'Ymd\THis\Z', $range['end'] );
    }

    return add_query_arg(
        array(
            'action'   => 'TEMPLATE',
            'text'     => rawurlencode( wp_strip_all_tags( get_the_title( $race_id ) ) ),
            'dates'    => $dates,
            'details'  => rawurlencode( get_permalink( $race_id ) ),
            'location' => rawurlencode( (string) get_post_meta( $race_id, '_rsm_race_start_location', true ) ),
        ),
        'https://calendar.google.com/calendar/render'
    );
}

/**
 * Escape a text value for iCalendar.
 *
 * @param string $text Text.
 *
 * @return string
 */
function rsm_ics_escape( $text ) {
    $text = wp_strip_all_tags( (string) $text );
    $text = str_replace( array( '\\', ';', ',', "\r\n", "\n", "\r" ), array( '\\\\', '\;', '\,', '\n', '\n', '\n' ), $text );

    return $text;
}

/**
 * Fold an iCalendar content line at 75 octets without splitting UTF-8 characters.
 *
 * @param string $line Content line.
 *
 * @return string
 */
function rsm_ics_fold( $line ) {
    $out   = '';
    $limit = 75;

    while ( strlen( $line ) > $limit ) {
        $cut = $limit;
        // Step back to a UTF-8 character boundary.
        while ( $cut > 0 && ( ord( $line[ $cut ] ) & 0xC0 ) === 0x80 ) {
            $cut--;
        }
        $out  .= substr( $line, 0, $cut ) . "\r\n ";
        $line  = substr( $line, $cut );
        $limit = 74;
    }

    return $out . $line;
}

/**
 * Build the .ics file for a race.
 *
 * @param int $race_id Race post ID.
 *
 * @return string
 */
function rsm_build_race_ics( $race_id ) {
    $range = rsm_get_race_time_range( $race_id );
    if ( ! $range ) {
        return '';
    }

    $host  = wp_parse_url( home_url(), PHP_URL_HOST );
    $lines = array(
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Race Series Manager//' . RSM_PLUGIN_VERSION . '//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
        'BEGIN:VEVENT',
        'UID:rsm-race-' . absint( $race_id ) . '@' . $host,
        'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
    );

    if ( $range['all_day'] ) {
        $tz      = wp_timezone();
        $lines[] = 'DTSTART;VALUE=DATE:' . wp_date( 'Ymd', $range['start'], $tz );
        $lines[] = 'DTEND;VALUE=DATE:' . wp_date( 'Ymd', $range['end'], $tz );
    } else {
        $lines[] = 'DTSTART:' . gmdate( 'Ymd\THis\Z', $range['start'] );
        $lines[] = 'DTEND:' . gmdate( 'Ymd\THis\Z', $range['end'] );
    }

    $lines[] = 'SUMMARY:' . rsm_ics_escape( get_the_title( $race_id ) );
    $lines[] = 'URL:' . esc_url_raw( get_permalink( $race_id ) );

    $location = (string) get_post_meta( $race_id, '_rsm_race_start_location', true );
    if ( $location ) {
        $lines[] = 'LOCATION:' . rsm_ics_escape( $location );
    }

    $description = rsm_get_plain_description( $race_id );
    $lines[]     = 'DESCRIPTION:' . rsm_ics_escape( trim( $description . "\n\n" . get_permalink( $race_id ) ) );

    if ( 'cancelled' === rsm_get_race_status( $race_id ) ) {
        $lines[] = 'STATUS:CANCELLED';
    }

    $lines[] = 'END:VEVENT';
    $lines[] = 'END:VCALENDAR';

    return implode( "\r\n", array_map( 'rsm_ics_fold', $lines ) ) . "\r\n";
}

/**
 * Serve the .ics file on ?rsm_ics=1.
 */
function rsm_maybe_output_race_ics() {
    if ( ! is_singular( 'cmt_race' ) || ! isset( $_GET['rsm_ics'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        return;
    }

    $race_id = get_queried_object_id();
    if ( post_password_required( $race_id ) ) {
        wp_die( esc_html__( 'This race is password protected.', 'race-series-manager' ), '', array( 'response' => 403 ) );
    }

    $ics = rsm_build_race_ics( $race_id );

    if ( '' === $ics ) {
        wp_die( esc_html__( 'This race has no date yet.', 'race-series-manager' ), '', array( 'response' => 404 ) );
    }

    $slug = sanitize_title( remove_accents( get_the_title( $race_id ) ) );
    if ( '' === $slug || false !== strpos( $slug, '%' ) ) {
        $slug = 'race-' . absint( $race_id );
    }

    status_header( 200 );
    header( 'Content-Type: text/calendar; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename="' . $slug . '.ics"' );
    header( 'X-Robots-Tag: noindex' );
    echo $ics; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    exit;
}
add_action( 'template_redirect', 'rsm_maybe_output_race_ics' );
