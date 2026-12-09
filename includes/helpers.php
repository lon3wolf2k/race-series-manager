<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Convert a date (Y-m-d) and optional time (H:i) entered in the admin into a
 * real Unix timestamp, interpreting them in the site's timezone.
 *
 * WordPress runs PHP in UTC, so strtotime() on these values would treat them
 * as UTC and wp_date() would then shift them by the site's offset.
 *
 * @param string $date Date string, e.g. 2026-05-10.
 * @param string $time Optional time string, e.g. 07:00.
 *
 * @return int|false Timestamp, or false when the date cannot be parsed.
 */
function rsm_local_datetime_to_timestamp( $date, $time = '' ) {
    $date = trim( (string) $date );
    $time = trim( (string) $time );

    if ( '' === $date ) {
        return false;
    }

    try {
        $datetime = new DateTimeImmutable( trim( $date . ' ' . $time ), wp_timezone() );
    } catch ( Exception $e ) {
        if ( '' === $time ) {
            return false;
        }

        try {
            $datetime = new DateTimeImmutable( $date, wp_timezone() );
        } catch ( Exception $e ) {
            return false;
        }
    }

    return $datetime->getTimestamp();
}

/**
 * Validate an attachment ID before it is saved in race, event or result meta.
 *
 * The ID must be an existing attachment of the expected kind, and when it
 * belongs to a post the current user cannot read (e.g. someone else's private
 * draft), it is refused.
 *
 * @param mixed  $id   Attachment ID.
 * @param string $kind 'image', 'gpx' or 'any'.
 *
 * @return int Attachment ID, or 0 when it is not acceptable.
 */
function rsm_sanitize_attachment_id( $id, $kind = 'any' ) {
    $id = absint( $id );

    if ( ! $id || 'attachment' !== get_post_type( $id ) ) {
        return 0;
    }

    $parent = (int) wp_get_post_parent_id( $id );
    if ( $parent && is_user_logged_in() && ! current_user_can( 'read_post', $parent ) ) {
        return 0;
    }

    if ( 'image' === $kind && ! wp_attachment_is_image( $id ) ) {
        return 0;
    }

    if ( 'gpx' === $kind ) {
        $file = (string) get_attached_file( $id );
        $ext  = strtolower( pathinfo( $file, PATHINFO_EXTENSION ) );
        $mime = (string) get_post_mime_type( $id );

        if ( ! in_array( $ext, array( 'gpx', 'xml' ), true ) && false === strpos( $mime, 'gpx' ) && false === strpos( $mime, 'xml' ) ) {
            return 0;
        }
    }

    return $id;
}

/**
 * Meta keys that hold a single attachment ID, with the kind each expects.
 *
 * @return array Meta key => kind for rsm_sanitize_attachment_id().
 */
function rsm_get_attachment_meta_kinds() {
    return array(
        '_thumbnail_id'           => 'image',
        '_rsm_event_logo_id'      => 'image',
        '_rsm_race_static_map_id' => 'image',
        '_rsm_race_elev_chart_id' => 'image',
        '_rsm_race_gpx_file_id'   => 'gpx',
        '_rsm_res_pdf_id'         => 'any',
    );
}

/**
 * Clean a list of gallery image IDs.
 *
 * @param mixed $ids Array or comma-separated string of IDs.
 *
 * @return int[]
 */
function rsm_sanitize_gallery_ids( $ids ) {
    if ( ! is_array( $ids ) ) {
        $ids = explode( ',', (string) $ids );
    }

    $clean = array();
    foreach ( $ids as $id ) {
        $id = rsm_sanitize_attachment_id( is_scalar( $id ) ? trim( (string) $id ) : 0, 'image' );
        if ( $id && ! in_array( $id, $clean, true ) ) {
            $clean[] = $id;
        }
    }

    return $clean;
}

/**
 * Whether the current visitor may see a race or event that a shortcode,
 * widget or block refers to: published (or readable by the current user)
 * and not waiting for a post password.
 *
 * @param int    $post_id   Post ID.
 * @param string $post_type Expected post type.
 *
 * @return bool
 */
function rsm_post_is_viewable( $post_id, $post_type ) {
    $post = get_post( $post_id );

    if ( ! $post || $post_type !== $post->post_type || post_password_required( $post ) ) {
        return false;
    }

    return is_post_publicly_viewable( $post ) || current_user_can( 'read_post', $post->ID );
}

/**
 * Field keys of one aid-station row, in column order.
 *
 * @return string[]
 */
function rsm_aid_station_fields() {
    return array( 'station', 'km', 'dplus', 'dminus', 'cutoff' );
}

/**
 * Parse the stored aid-stations text into rows.
 *
 * Storage format (unchanged since 1.0, also exposed over REST):
 * one station per line, "Station | KM | D+ | D- | Cut-off".
 *
 * @param string $raw Stored meta value.
 *
 * @return array[] Rows keyed by rsm_aid_station_fields().
 */
function rsm_parse_aid_stations( $raw ) {
    $rows = array();

    if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
        return $rows;
    }

    $fields = rsm_aid_station_fields();

    foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
        $line = trim( $line );
        if ( '' === $line ) {
            continue;
        }

        $parts = array_map( 'trim', explode( '|', $line ) );
        $row   = array();
        foreach ( $fields as $i => $key ) {
            $row[ $key ] = isset( $parts[ $i ] ) ? $parts[ $i ] : '';
        }

        if ( '' === implode( '', $row ) ) {
            continue;
        }

        $rows[] = $row;
    }

    return $rows;
}

/**
 * Build the stored aid-stations text from editor rows.
 *
 * Every value is free text typed by the editor. A "|" inside a value would
 * split the column, so it is turned into "/". Rows left completely empty
 * are dropped.
 *
 * @param array[] $rows Rows keyed by rsm_aid_station_fields().
 *
 * @return string
 */
function rsm_aid_stations_to_text( $rows ) {
    $lines = array();

    foreach ( (array) $rows as $row ) {
        $values = array();
        foreach ( rsm_aid_station_fields() as $key ) {
            $value    = ( isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ) ? (string) $row[ $key ] : '';
            $values[] = trim( str_replace( '|', '/', sanitize_text_field( $value ) ) );
        }

        if ( '' === implode( '', $values ) ) {
            continue;
        }

        $lines[] = rtrim( implode( ' | ', $values ) );
    }

    return implode( "\n", $lines );
}
