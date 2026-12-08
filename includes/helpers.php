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
