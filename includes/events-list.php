<?php
/**
 * Events list: the /events/ archive page and the [rsm_events] shortcode.
 *
 * Shows every published event as a card with its image, dates, start
 * location, races and distances, race status and the Registration button.
 * Upcoming events come first (soonest first, the next one larger), past
 * events follow in their own section (newest first).
 *
 * @package RaceSeriesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Races of an event, in the order chosen in Settings.
 *
 * @param int   $event_id Event post ID.
 * @param array $settings Plugin settings.
 *
 * @return WP_Post[]
 */
function rsm_events_list_get_races( $event_id, $settings ) {
    $query = new WP_Query(
        array_merge(
            array(
                'post_type'      => 'cmt_race',
                'post_status'    => 'publish',
                'posts_per_page' => -1,
                'no_found_rows'  => true,
                'meta_query'     => array(
                    array(
                        'key'   => '_rsm_race_event_id',
                        'value' => $event_id,
                    ),
                ),
            ),
            rsm_get_race_ordering_args( $settings )
        )
    );

    $races = array();
    foreach ( $query->posts as $race ) {
        if ( ! post_password_required( $race ) ) {
            $races[] = $race;
        }
    }

    return $races;
}

/**
 * First and last day of an event.
 *
 * The event date is used when it is set, otherwise the earliest race date.
 * The last day is the latest race date (multi-day events).
 *
 * @param int       $event_id Event post ID.
 * @param WP_Post[] $races    Races of the event.
 *
 * @return array { start: int|false, end: int|false } Timestamps at local midnight.
 */
function rsm_events_list_date_range( $event_id, $races ) {
    $days = array();

    foreach ( $races as $race ) {
        $ts = rsm_local_datetime_to_timestamp( get_post_meta( $race->ID, '_rsm_race_date', true ) );
        if ( $ts ) {
            $days[] = $ts;
        }
    }

    $event_ts = rsm_local_datetime_to_timestamp( get_post_meta( $event_id, '_rsm_event_date', true ) );

    if ( $event_ts ) {
        $start = $event_ts;
    } elseif ( $days ) {
        $start = min( $days );
    } else {
        return array(
            'start' => false,
            'end'   => false,
        );
    }

    $end = $days ? max( $start, max( $days ) ) : $start;

    return array(
        'start' => $start,
        'end'   => $end,
    );
}

/**
 * Date text for an event card, e.g. "5–7 July 2027".
 *
 * The "Banner date label" set on the event wins when it is filled in.
 *
 * @param int   $event_id Event post ID.
 * @param array $range    From rsm_events_list_date_range().
 *
 * @return string
 */
function rsm_events_list_date_label( $event_id, $range ) {
    $override = trim( (string) get_post_meta( $event_id, '_rsm_event_display_date', true ) );
    if ( '' !== $override ) {
        return $override;
    }

    if ( ! $range['start'] ) {
        return '';
    }

    $start = $range['start'];
    $end   = $range['end'];

    if ( wp_date( 'Y-m-d', $start ) === wp_date( 'Y-m-d', $end ) ) {
        return wp_date( 'j F Y', $start );
    }

    if ( wp_date( 'Y-m', $start ) === wp_date( 'Y-m', $end ) ) {
        return wp_date( 'j', $start ) . '–' . wp_date( 'j F Y', $end );
    }

    if ( wp_date( 'Y', $start ) === wp_date( 'Y', $end ) ) {
        return wp_date( 'j F', $start ) . ' – ' . wp_date( 'j F Y', $end );
    }

    return wp_date( 'j F Y', $start ) . ' – ' . wp_date( 'j F Y', $end );
}

/**
 * Short "when" text: "Today", "Tomorrow", "In 12 days", "Happening now".
 *
 * @param array $range From rsm_events_list_date_range().
 *
 * @return string
 */
function rsm_events_list_when_label( $range ) {
    if ( ! $range['start'] ) {
        return '';
    }

    $today = rsm_local_datetime_to_timestamp( wp_date( 'Y-m-d' ) );
    $start = rsm_local_datetime_to_timestamp( wp_date( 'Y-m-d', $range['start'] ) );
    $end   = rsm_local_datetime_to_timestamp( wp_date( 'Y-m-d', $range['end'] ) );

    if ( ! $today || ! $start ) {
        return '';
    }

    if ( $start <= $today && $end >= $today && $start !== $end ) {
        return __( 'Happening now', 'race-series-manager' );
    }

    $days = (int) round( ( $start - $today ) / DAY_IN_SECONDS );

    if ( 0 === $days ) {
        return __( 'Today', 'race-series-manager' );
    }

    if ( 1 === $days ) {
        return __( 'Tomorrow', 'race-series-manager' );
    }

    if ( $days > 1 ) {
        /* translators: %s: number of days until the event */
        return sprintf( _n( 'In %s day', 'In %s days', $days, 'race-series-manager' ), number_format_i18n( $days ) );
    }

    return '';
}

/**
 * Whether an event already has results (any edition, any language).
 *
 * @param int $event_id Event post ID.
 *
 * @return bool
 */
function rsm_events_list_has_results( $event_id ) {
    $ids = function_exists( 'rsm_get_event_translation_ids' ) ? rsm_get_event_translation_ids( $event_id ) : array( $event_id );

    $query = new WP_Query(
        array(
            'post_type'      => 'cmt_result',
            'post_status'    => 'publish',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'lang'           => '',
            'meta_query'     => array(
                array(
                    'key'     => '_rsm_res_event_id',
                    'value'   => $ids,
                    'compare' => 'IN',
                ),
            ),
        )
    );

    return ! empty( $query->posts );
}

/**
 * The post and its Polylang translations, the post itself first.
 *
 * @param int $post_id Post ID.
 *
 * @return int[]
 */
function rsm_events_list_with_translations( $post_id ) {
    $ids = array( (int) $post_id );

    if ( function_exists( 'pll_get_post_translations' ) ) {
        foreach ( (array) pll_get_post_translations( $post_id ) as $id ) {
            $ids[] = (int) $id;
        }
    }

    return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * Image for an event card.
 *
 * In order: the event image, the event image of one of its translations
 * (Polylang does not copy it unless media sync is on), a race image (also
 * from translations), the first race gallery image. 0 when none exists, and
 * the card shows the theme-coloured placeholder.
 *
 * @param WP_Post   $event Event post.
 * @param WP_Post[] $races Races of the event.
 *
 * @return int Attachment ID.
 */
function rsm_events_list_image_id( $event, $races ) {
    foreach ( rsm_events_list_with_translations( $event->ID ) as $id ) {
        $image_id = (int) get_post_thumbnail_id( $id );
        if ( $image_id ) {
            return $image_id;
        }
    }

    foreach ( $races as $race ) {
        foreach ( rsm_events_list_with_translations( $race->ID ) as $id ) {
            $image_id = (int) get_post_thumbnail_id( $id );
            if ( $image_id ) {
                return $image_id;
            }
        }
    }

    foreach ( $races as $race ) {
        $raw     = get_post_meta( $race->ID, '_rsm_race_gallery_ids', true );
        $ids     = is_array( $raw ) ? $raw : explode( ',', (string) $raw );
        foreach ( $ids as $id ) {
            $id = absint( trim( (string) $id ) );
            if ( $id && wp_attachment_is_image( $id ) ) {
                return $id;
            }
        }
    }

    return 0;
}

/**
 * Collect everything an event card needs.
 *
 * @param WP_Post $event    Event post.
 * @param array   $settings Plugin settings.
 *
 * @return array
 */
function rsm_events_list_event_data( $event, $settings ) {
    $races = rsm_events_list_get_races( $event->ID, $settings );
    $range = rsm_events_list_date_range( $event->ID, $races );

    $today   = rsm_local_datetime_to_timestamp( wp_date( 'Y-m-d' ) );
    $is_past = $range['end'] && $today && $range['end'] < $today;

    $image_id = rsm_events_list_image_id( $event, $races );

    // Start locations, without repeats.
    $locations = array();
    foreach ( $races as $race ) {
        $loc = trim( (string) get_post_meta( $race->ID, '_rsm_race_start_location', true ) );
        if ( '' !== $loc && ! in_array( $loc, $locations, true ) ) {
            $locations[] = $loc;
        }
    }

    // Registration is offered while the event is ahead and at least one race
    // is open (or no races are listed yet).
    $open_races = 0;
    $statuses   = array();
    foreach ( $races as $race ) {
        $status     = rsm_get_race_status( $race->ID );
        $statuses[] = $status;
        if ( rsm_race_registration_open( $race->ID ) ) {
            ++$open_races;
        }
    }

    $all_cancelled = $races && count( array_unique( $statuses ) ) === 1 && 'cancelled' === $statuses[0];

    $reg_url = (string) get_post_meta( $event->ID, '_rsm_event_registration_url', true );
    if ( $is_past || ( $races && ! $open_races ) ) {
        $reg_url = '';
    }

    return array(
        'id'            => $event->ID,
        'title'         => get_the_title( $event ),
        'url'           => get_permalink( $event ),
        'excerpt'       => has_excerpt( $event ) ? get_the_excerpt( $event ) : '',
        'races'         => $races,
        'range'         => $range,
        'date_label'    => rsm_events_list_date_label( $event->ID, $range ),
        'when_label'    => $is_past ? '' : rsm_events_list_when_label( $range ),
        'is_past'       => (bool) $is_past,
        'all_cancelled' => $all_cancelled,
        'image_id'      => $image_id,
        'locations'     => $locations,
        'reg_url'       => $reg_url,
        'gallery_url'   => (string) get_post_meta( $event->ID, '_rsm_event_gallery_url', true ),
        'results_url'   => ( $is_past && rsm_events_list_has_results( $event->ID ) && function_exists( 'rsm_get_results_page_url' ) ) ? rsm_get_results_page_url( $event->ID ) : '',
    );
}

/**
 * Published events split into upcoming and past, each sorted by date.
 *
 * @param array $settings Plugin settings.
 *
 * @return array { upcoming: array[], past: array[] }
 */
function rsm_events_list_get_events( $settings ) {
    $query = new WP_Query(
        array(
            'post_type'      => 'cmt_event',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'no_found_rows'  => true,
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
        )
    );

    $upcoming = array();
    $past     = array();

    foreach ( $query->posts as $event ) {
        if ( post_password_required( $event ) ) {
            continue;
        }

        $data = rsm_events_list_event_data( $event, $settings );

        if ( $data['is_past'] ) {
            $past[] = $data;
        } else {
            $upcoming[] = $data;
        }
    }

    // Soonest first; events without a date go last.
    usort(
        $upcoming,
        function ( $a, $b ) {
            $a_ts = $a['range']['start'] ? $a['range']['start'] : PHP_INT_MAX;
            $b_ts = $b['range']['start'] ? $b['range']['start'] : PHP_INT_MAX;

            return $a_ts <=> $b_ts;
        }
    );

    // Most recent first.
    usort(
        $past,
        function ( $a, $b ) {
            return $b['range']['start'] <=> $a['range']['start'];
        }
    );

    return array(
        'upcoming' => $upcoming,
        'past'     => $past,
    );
}

/**
 * Markup of one event card.
 *
 * @param array  $event    From rsm_events_list_event_data().
 * @param array  $settings Plugin settings.
 * @param string $variant  '', 'featured' or 'past'.
 *
 * @return string
 */
function rsm_events_list_card_markup( $event, $settings, $variant = '' ) {
    $target_attr = rsm_action_link_target_attr( $settings );
    $max_races   = 'featured' === $variant ? 8 : 5;
    $races       = array_slice( $event['races'], 0, $max_races );
    $more_races  = count( $event['races'] ) - count( $races );

    $classes = array( 'rsm-events-card' );
    if ( $variant ) {
        $classes[] = 'rsm-events-card--' . $variant;
    }
    if ( $event['all_cancelled'] ) {
        $classes[] = 'is-cancelled';
    }

    ob_start();
    ?>
    <article class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
        <a class="rsm-events-card__media" href="<?php echo esc_url( $event['url'] ); ?>" tabindex="-1" aria-hidden="true">
            <?php
            if ( $event['image_id'] ) {
                echo wp_get_attachment_image(
                    $event['image_id'],
                    'large',
                    false,
                    array(
                        'class'   => 'rsm-events-card__img',
                        'loading' => 'featured' === $variant ? 'eager' : 'lazy',
                        'alt'     => '',
                    )
                );
            } else {
                echo '<span class="rsm-events-card__placeholder"></span>';
            }
            ?>
            <?php if ( $event['range']['start'] ) : ?>
                <span class="rsm-events-card__datetile">
                    <span class="rsm-events-card__day"><?php echo esc_html( wp_date( 'j', $event['range']['start'] ) ); ?></span>
                    <span class="rsm-events-card__month"><?php echo esc_html( wp_date( 'M', $event['range']['start'] ) ); ?></span>
                    <span class="rsm-events-card__year"><?php echo esc_html( wp_date( 'Y', $event['range']['start'] ) ); ?></span>
                </span>
            <?php endif; ?>
            <?php if ( $event['all_cancelled'] ) : ?>
                <span class="rsm-events-card__flag rsm-events-card__flag--cancelled"><?php esc_html_e( 'Cancelled', 'race-series-manager' ); ?></span>
            <?php elseif ( $event['when_label'] ) : ?>
                <span class="rsm-events-card__flag"><?php echo esc_html( $event['when_label'] ); ?></span>
            <?php endif; ?>
        </a>

        <div class="rsm-events-card__body">
            <h3 class="rsm-events-card__title">
                <a href="<?php echo esc_url( $event['url'] ); ?>"><?php echo esc_html( $event['title'] ); ?></a>
            </h3>

            <?php if ( $event['date_label'] || $event['locations'] ) : ?>
                <ul class="rsm-events-card__facts">
                    <?php if ( $event['date_label'] ) : ?>
                        <li class="rsm-events-card__fact rsm-events-card__fact--date">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 2v2H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h14a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2V2h-2v2H9V2H7Zm12 8H5v10h14V10Z"/></svg>
                            <span><?php echo esc_html( $event['date_label'] ); ?></span>
                        </li>
                    <?php endif; ?>
                    <?php if ( $event['locations'] ) : ?>
                        <li class="rsm-events-card__fact rsm-events-card__fact--place">
                            <svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M12 2a7 7 0 0 0-7 7c0 5.25 7 13 7 13s7-7.75 7-13a7 7 0 0 0-7-7Zm0 9.5A2.5 2.5 0 1 1 12 6.5a2.5 2.5 0 0 1 0 5Z"/></svg>
                            <span><?php
                            $place = implode( ' · ', array_slice( $event['locations'], 0, 2 ) );
                            if ( count( $event['locations'] ) > 2 ) {
                                $place .= ' +' . number_format_i18n( count( $event['locations'] ) - 2 );
                            }
                            echo esc_html( $place );
                            ?></span>
                        </li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

            <?php if ( $event['excerpt'] && 'past' !== $variant ) : ?>
                <p class="rsm-events-card__excerpt"><?php echo esc_html( wp_trim_words( $event['excerpt'], 'featured' === $variant ? 40 : 24 ) ); ?></p>
            <?php endif; ?>

            <?php if ( $races ) : ?>
                <ul class="rsm-events-card__races" aria-label="<?php esc_attr_e( 'Races', 'race-series-manager' ); ?>">
                    <?php
                    foreach ( $races as $race ) :
                        $distance  = trim( (string) get_post_meta( $race->ID, '_rsm_race_distance', true ) );
                        $elevation = trim( (string) get_post_meta( $race->ID, '_rsm_race_elevation', true ) );
                        $meta      = array_filter( array( $distance, $elevation ? 'D+ ' . $elevation : '' ) );
                        ?>
                        <li class="rsm-events-card__race">
                            <a class="rsm-events-card__race-name" href="<?php echo esc_url( get_permalink( $race ) ); ?>"><?php echo esc_html( get_the_title( $race ) ); ?></a>
                            <?php echo rsm_get_race_status_badge( $race->ID ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
                            <?php if ( $meta ) : ?>
                                <span class="rsm-events-card__race-meta"><?php echo esc_html( implode( ' · ', $meta ) ); ?></span>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                    <?php if ( $more_races > 0 ) : ?>
                        <li class="rsm-events-card__race rsm-events-card__race--more">
                            <a href="<?php echo esc_url( $event['url'] ); ?>">
                                <?php
                                /* translators: %s: number of races not listed on the card */
                                echo esc_html( sprintf( _n( '+%s more race', '+%s more races', $more_races, 'race-series-manager' ), number_format_i18n( $more_races ) ) );
                                ?>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            <?php endif; ?>

            <div class="rsm-events-card__actions">
                <?php if ( $event['reg_url'] ) : ?>
                    <a class="rsm-summary-btn rsm-btn-register" href="<?php echo esc_url( $event['reg_url'] ); ?>"<?php echo $target_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
                        <?php echo esc_html( rsm_get_setting_label( $settings, 'overview_registration_label', 'Registration' ) ); ?>
                    </a>
                <?php endif; ?>
                <?php if ( $event['results_url'] ) : ?>
                    <a class="rsm-summary-btn rsm-events-card__btn-results" href="<?php echo esc_url( $event['results_url'] ); ?>"<?php echo $target_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
                        <?php echo esc_html( rsm_get_setting_label( $settings, 'overview_results_label', 'Results' ) ); ?>
                    </a>
                <?php endif; ?>
                <?php if ( $event['gallery_url'] ) : ?>
                    <a class="rsm-summary-btn rsm-event-gallery-btn rsm-events-card__btn-gallery" href="<?php echo esc_url( $event['gallery_url'] ); ?>"<?php echo $target_attr; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
                        <?php echo esc_html( rsm_get_setting_label( $settings, 'overview_gallery_label', 'Gallery' ) ); ?>
                    </a>
                <?php endif; ?>
                <a class="rsm-events-card__more" href="<?php echo esc_url( $event['url'] ); ?>">
                    <?php esc_html_e( 'Event info', 'race-series-manager' ); ?>
                </a>
            </div>
        </div>
    </article>
    <?php

    return ob_get_clean();
}

/**
 * Markup of the whole events list.
 *
 * @param array $args {
 *     @type string $show     'all', 'upcoming' or 'past'.
 *     @type int    $limit    Most events per section, 0 for all.
 *     @type bool   $featured Show the next event as a wide card.
 * }
 *
 * @return string
 */
function rsm_get_events_list_markup( $args = array() ) {
    $args = wp_parse_args(
        $args,
        array(
            'show'     => 'all',
            'limit'    => 0,
            'featured' => true,
        )
    );

    if ( function_exists( 'rsm_enqueue_style_bundle' ) ) {
        rsm_enqueue_style_bundle();
    }

    $settings = rsm_get_settings();
    $events   = rsm_events_list_get_events( $settings );
    $limit    = absint( $args['limit'] );

    $upcoming = 'past' === $args['show'] ? array() : $events['upcoming'];
    $past     = 'upcoming' === $args['show'] ? array() : $events['past'];

    if ( $limit ) {
        $upcoming = array_slice( $upcoming, 0, $limit );
        $past     = array_slice( $past, 0, $limit );
    }

    ob_start();
    ?>
    <div class="rsm-events-list">
        <?php if ( ! $upcoming && ! $past ) : ?>
            <p class="rsm-events-list__empty"><?php esc_html_e( 'No events found.', 'race-series-manager' ); ?></p>
        <?php endif; ?>

        <?php if ( $upcoming ) : ?>
            <section class="rsm-events-list__section rsm-events-list__section--upcoming">
                <?php if ( $past ) : ?>
                    <h2 class="rsm-events-list__heading"><?php esc_html_e( 'Upcoming events', 'race-series-manager' ); ?></h2>
                <?php endif; ?>
                <?php
                // Keep rows balanced: one event is shown wide, two side by
                // side, three or more as one wide card for the next event and
                // the rest in up to three columns.
                $rsm_count    = count( $upcoming );
                $rsm_featured = $args['featured'] && 2 !== $rsm_count;
                $rsm_cols     = min( 3, max( 1, $rsm_featured ? $rsm_count - 1 : $rsm_count ) );
                ?>
                <div class="rsm-events-grid rsm-events-grid--cols-<?php echo (int) $rsm_cols; ?>">
                    <?php
                    foreach ( $upcoming as $i => $event ) {
                        $variant = ( 0 === $i && $rsm_featured ) ? 'featured' : '';
                        echo rsm_events_list_card_markup( $event, $settings, $variant ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
                    }
                    ?>
                </div>
            </section>
        <?php endif; ?>

        <?php if ( $past ) : ?>
            <section class="rsm-events-list__section rsm-events-list__section--past">
                <?php if ( $upcoming || 'past' !== $args['show'] ) : ?>
                    <h2 class="rsm-events-list__heading"><?php esc_html_e( 'Past events', 'race-series-manager' ); ?></h2>
                <?php endif; ?>
                <div class="rsm-events-grid rsm-events-grid--cols-3 rsm-events-grid--past">
                    <?php
                    foreach ( $past as $event ) {
                        echo rsm_events_list_card_markup( $event, $settings, 'past' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside.
                    }
                    ?>
                </div>
            </section>
        <?php endif; ?>
    </div>
    <?php

    return ob_get_clean();
}

/**
 * SHORTCODE: [rsm_events show="all|upcoming|past" limit="0" featured="yes"]
 *
 * @param array $atts Shortcode attributes.
 *
 * @return string
 */
function rsm_events_shortcode( $atts ) {
    $atts = shortcode_atts(
        array(
            'show'     => 'all',
            'limit'    => 0,
            'featured' => 'yes',
        ),
        $atts,
        'rsm_events'
    );

    $show = in_array( $atts['show'], array( 'all', 'upcoming', 'past' ), true ) ? $atts['show'] : 'all';

    return rsm_get_events_list_markup(
        array(
            'show'     => $show,
            'limit'    => absint( $atts['limit'] ),
            'featured' => ! in_array( strtolower( (string) $atts['featured'] ), array( 'no', '0', 'false' ), true ),
        )
    );
}
add_shortcode( 'rsm_events', 'rsm_events_shortcode' );

/**
 * Upcoming events for the sidebar box of event and race pages.
 *
 * Only events with a date that has not passed yet, soonest first. Polylang
 * keeps the query to the current language, as on the events page.
 *
 * @param int[] $exclude_ids Events to leave out (the event being viewed and its translations).
 * @param int   $limit       Most events to return.
 *
 * @return array[] Each { id, title, url, start, date_label, when_label }.
 */
function rsm_get_sidebar_upcoming_events( $exclude_ids = array(), $limit = 5 ) {
    $settings    = rsm_get_settings();
    $exclude_ids = array_map( 'absint', (array) $exclude_ids );

    $query = new WP_Query(
        array(
            'post_type'      => 'cmt_event',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'no_found_rows'  => true,
            'post__not_in'   => $exclude_ids,
        )
    );

    $today  = rsm_local_datetime_to_timestamp( wp_date( 'Y-m-d' ) );
    $events = array();

    foreach ( $query->posts as $event ) {
        if ( post_password_required( $event ) ) {
            continue;
        }

        $races = rsm_events_list_get_races( $event->ID, $settings );
        $range = rsm_events_list_date_range( $event->ID, $races );

        if ( ! $range['start'] || ( $today && $range['end'] < $today ) ) {
            continue;
        }

        $events[] = array(
            'id'         => $event->ID,
            'title'      => get_the_title( $event ),
            'url'        => get_permalink( $event ),
            'start'      => $range['start'],
            'date_label' => rsm_events_list_date_label( $event->ID, $range ),
            'when_label' => rsm_events_list_when_label( $range ),
        );
    }

    usort(
        $events,
        function ( $a, $b ) {
            return $a['start'] <=> $b['start'];
        }
    );

    /**
     * Filters how many events the sidebar "Upcoming events" box lists.
     *
     * @param int $limit Default 5.
     */
    $limit = max( 1, absint( apply_filters( 'rsm_sidebar_upcoming_events_limit', $limit ) ) );

    return array_slice( $events, 0, $limit );
}

/**
 * Other events for the event banner's "Other events" row.
 *
 * Every published event except the one on the banner (and its Polylang
 * translations), ordered by the event Order field (menu_order, lowest
 * first), then by date, then by title. Polylang keeps the query to the
 * current language.
 *
 * @param int $current_event_id Event shown on the banner.
 *
 * @return array[] Each { id, title, url, date_short }.
 */
function rsm_get_banner_other_events( $current_event_id ) {
    $settings = rsm_get_settings();
    $exclude  = function_exists( 'rsm_get_event_translation_ids' ) ? rsm_get_event_translation_ids( $current_event_id ) : array( absint( $current_event_id ) );

    $query = new WP_Query(
        array(
            'post_type'      => 'cmt_event',
            'post_status'    => 'publish',
            'posts_per_page' => -1,
            'no_found_rows'  => true,
            'post__not_in'   => array_map( 'absint', (array) $exclude ),
            'orderby'        => 'menu_order title',
            'order'          => 'ASC',
        )
    );

    $events = array();

    foreach ( $query->posts as $event ) {
        if ( post_password_required( $event ) ) {
            continue;
        }

        $races = rsm_events_list_get_races( $event->ID, $settings );
        $range = rsm_events_list_date_range( $event->ID, $races );

        $events[] = array(
            'id'         => $event->ID,
            'title'      => get_the_title( $event ),
            'url'        => get_permalink( $event ),
            'order'      => (int) $event->menu_order,
            'start'      => $range['start'] ? $range['start'] : PHP_INT_MAX,
            'date_short' => $range['start'] ? wp_date( 'j/n', $range['start'] ) : '',
        );
    }

    usort(
        $events,
        function ( $a, $b ) {
            if ( $a['order'] !== $b['order'] ) {
                return $a['order'] <=> $b['order'];
            }

            if ( $a['start'] !== $b['start'] ) {
                return $a['start'] <=> $b['start'];
            }

            return strcasecmp( $a['title'], $b['title'] );
        }
    );

    /**
     * Filters the events listed in the banner's "Other events" row.
     *
     * @param array[] $events           Each { id, title, url, order, start, date_short }.
     * @param int     $current_event_id Event shown on the banner.
     */
    return (array) apply_filters( 'rsm_banner_other_events', $events, $current_event_id );
}

/**
 * Markup of the sidebar "Upcoming events" box.
 *
 * Empty when the box is turned off in Settings or there is nothing to show.
 *
 * @param int $current_event_id Event being viewed (left out of the list), 0 for none.
 *
 * @return string
 */
function rsm_get_sidebar_upcoming_events_markup( $current_event_id = 0 ) {
    $settings = rsm_get_settings();

    if ( empty( $settings['sidebar_upcoming_events'] ) ) {
        return '';
    }

    $exclude = array();
    if ( $current_event_id ) {
        $exclude = function_exists( 'rsm_get_event_translation_ids' ) ? rsm_get_event_translation_ids( $current_event_id ) : array( absint( $current_event_id ) );
    }

    $events = rsm_get_sidebar_upcoming_events( $exclude );

    if ( ! $events ) {
        return '';
    }

    $heading = rsm_get_setting_label( $settings, 'sidebar_upcoming_label', 'Upcoming events' );

    ob_start();
    ?>
    <section class="rsm-sidebar-upcoming" aria-label="<?php echo esc_attr( $heading ); ?>">
        <h2 class="rsm-summary-title rsm-sidebar-upcoming__title"><?php echo esc_html( $heading ); ?></h2>
        <ul class="rsm-sidebar-upcoming__list">
            <?php foreach ( $events as $event ) : ?>
                <li class="rsm-sidebar-upcoming__item">
                    <a class="rsm-sidebar-upcoming__link" href="<?php echo esc_url( $event['url'] ); ?>">
                        <span class="rsm-sidebar-upcoming__name"><?php echo esc_html( $event['title'] ); ?></span>
                        <?php if ( $event['date_label'] ) : ?>
                            <span class="rsm-sidebar-upcoming__date"><?php echo esc_html( $event['date_label'] ); ?></span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
    <?php

    return ob_get_clean();
}
