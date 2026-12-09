<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Race status: scheduled (default), postponed, cancelled or sold out.
 *
 * Stored in the _rsm_race_status meta. An empty value means "scheduled".
 */

/**
 * Status labels keyed by stored value.
 *
 * @return array
 */
function rsm_get_race_statuses() {
    return array(
        ''          => __( 'Scheduled', 'race-series-manager' ),
        'postponed' => __( 'Postponed', 'race-series-manager' ),
        'cancelled' => __( 'Cancelled', 'race-series-manager' ),
        'sold_out'  => __( 'Sold out', 'race-series-manager' ),
    );
}

/**
 * Current status of a race.
 *
 * @param int $race_id Race post ID.
 *
 * @return string One of the keys of rsm_get_race_statuses().
 */
function rsm_get_race_status( $race_id ) {
    $status = (string) get_post_meta( $race_id, '_rsm_race_status', true );

    return array_key_exists( $status, rsm_get_race_statuses() ) ? $status : '';
}

/**
 * Sanitize a submitted status value.
 *
 * @param string $status Raw value.
 *
 * @return string
 */
function rsm_sanitize_race_status( $status ) {
    $status = sanitize_key( (string) $status );

    return array_key_exists( $status, rsm_get_race_statuses() ) ? $status : '';
}

/**
 * Whether registration should be offered for a race.
 *
 * @param int $race_id Race post ID.
 *
 * @return bool
 */
function rsm_race_registration_open( $race_id ) {
    return ! in_array( rsm_get_race_status( $race_id ), array( 'cancelled', 'sold_out', 'postponed' ), true );
}

/**
 * Badge HTML for a race status. Empty for scheduled races.
 *
 * @param int $race_id Race post ID.
 *
 * @return string
 */
function rsm_get_race_status_badge( $race_id ) {
    $status = rsm_get_race_status( $race_id );
    if ( '' === $status ) {
        return '';
    }

    $labels = rsm_get_race_statuses();

    return sprintf(
        '<span class="rsm-status-badge rsm-status-badge--%1$s">%2$s</span>',
        esc_attr( str_replace( '_', '-', $status ) ),
        esc_html( $labels[ $status ] )
    );
}

/**
 * schema.org eventStatus URL for a race.
 *
 * @param int $race_id Race post ID.
 *
 * @return string
 */
function rsm_get_race_schema_status( $race_id ) {
    $map = array(
        ''          => 'https://schema.org/EventScheduled',
        'postponed' => 'https://schema.org/EventPostponed',
        'cancelled' => 'https://schema.org/EventCancelled',
        'sold_out'  => 'https://schema.org/EventScheduled',
    );

    return $map[ rsm_get_race_status( $race_id ) ];
}

/**
 * Render the status field inside the race details meta box.
 *
 * @param WP_Post $post Race post.
 */
function rsm_render_race_status_field( $post ) {
    $current = rsm_get_race_status( $post->ID );
    ?>
    <p>
        <label for="rsm_race_status"><strong><?php esc_html_e( 'Race status', 'race-series-manager' ); ?></strong></label><br>
        <select name="rsm_race_status" id="rsm_race_status">
            <?php foreach ( rsm_get_race_statuses() as $value => $label ) : ?>
                <option value="<?php echo esc_attr( $value ); ?>" <?php selected( $current, $value ); ?>><?php echo esc_html( $label ); ?></option>
            <?php endforeach; ?>
        </select>
        <br><small><?php esc_html_e( 'Shown as a badge on the site. Cancelled, postponed and sold out races hide the registration button and are skipped by countdowns.', 'race-series-manager' ); ?></small>
    </p>
    <?php
}

/**
 * Admin list column for race status.
 *
 * @param array $columns Columns.
 *
 * @return array
 */
function rsm_add_race_status_column( $columns ) {
    $new = array();
    foreach ( $columns as $key => $label ) {
        $new[ $key ] = $label;
        if ( 'title' === $key ) {
            $new['rsm_status'] = __( 'Status', 'race-series-manager' );
        }
    }

    if ( ! isset( $new['rsm_status'] ) ) {
        $new['rsm_status'] = __( 'Status', 'race-series-manager' );
    }

    return $new;
}
add_filter( 'manage_cmt_race_posts_columns', 'rsm_add_race_status_column', 20 );

/**
 * Render the race status column.
 *
 * @param string $column  Column key.
 * @param int    $post_id Post ID.
 */
function rsm_render_race_status_column( $column, $post_id ) {
    if ( 'rsm_status' !== $column ) {
        return;
    }

    $labels = rsm_get_race_statuses();
    echo esc_html( $labels[ rsm_get_race_status( $post_id ) ] );
}
add_action( 'manage_cmt_race_posts_custom_column', 'rsm_render_race_status_column', 10, 2 );
