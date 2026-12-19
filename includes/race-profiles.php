<?php
/**
 * Race profiles: one elevation profile with the races of an event as a list.
 * Tapping a race morphs the profile into that race's GPX profile.
 *
 * Shortcode: [rsm_race_profiles event="123" race="456" title="..."]
 * Widget:    RS Manager: Race Profiles
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Number of samples every profile is resampled to (same for all races, so they can morph). */
if ( ! defined( 'RSM_RACE_PROFILE_SAMPLES' ) ) {
    define( 'RSM_RACE_PROFILE_SAMPLES', 120 );
}

/**
 * Register the assets of the race profiles widget.
 */
function rsm_register_race_profiles_assets() {
    wp_register_style( 'rsm-race-profiles', RSM_PLUGIN_URL . 'assets/css/rsm-race-profiles.css', array(), RSM_PLUGIN_VERSION );
    wp_register_script( 'rsm-race-profiles', RSM_PLUGIN_URL . 'assets/js/rsm-race-profiles.js', array(), RSM_PLUGIN_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'rsm_register_race_profiles_assets', 5 );

/**
 * Load the stylesheet in the page head when the widget is placed in a sidebar,
 * so the widget does not show unstyled for a moment.
 */
function rsm_enqueue_race_profiles_widget_assets() {
    if ( function_exists( 'is_active_widget' ) && ( is_active_widget( false, false, 'rsm_race_profiles_widget', true ) || is_active_widget( false, false, 'rsm_race_profiles_cards_widget', true ) ) ) {
        wp_enqueue_style( 'rsm-race-profiles' );
    }
}
add_action( 'wp_enqueue_scripts', 'rsm_enqueue_race_profiles_widget_assets', 20 );

/**
 * Elevation samples of a race GPX: RSM_RACE_PROFILE_SAMPLES points evenly
 * spaced by distance. Cached per GPX file (changes when the file changes).
 *
 * @param int $race_id Race post ID.
 *
 * @return array { dist: float metres, ele: int[] } or empty array when the
 *               GPX file is missing or has fewer than two elevation points.
 */
function rsm_race_profile_samples( $race_id ) {
    $gpx_id = absint( get_post_meta( $race_id, '_rsm_race_gpx_file_id', true ) );
    $file   = $gpx_id ? get_attached_file( $gpx_id ) : '';
    if ( ! $file || ! is_readable( $file ) ) {
        return array();
    }

    $key    = 'rsm_rp_' . md5( $gpx_id . '|' . $file . '|' . filemtime( $file ) . '|' . filesize( $file ) . '|' . RSM_RACE_PROFILE_SAMPLES );
    $cached = get_transient( $key );
    if ( is_array( $cached ) ) {
        return $cached;
    }

    $points = array();
    foreach ( rsm_race_gpx_points( $race_id ) as $p ) {
        if ( null !== $p['ele'] ) {
            $points[] = $p;
        }
    }

    $result = array();
    $count  = count( $points );
    if ( $count >= 2 && $points[ $count - 1 ]['dist'] > 0 ) {
        $total = $points[ $count - 1 ]['dist'];
        $n     = RSM_RACE_PROFILE_SAMPLES;
        $eles  = array();
        $j     = 0;
        for ( $i = 0; $i < $n; $i++ ) {
            $d = $total * $i / ( $n - 1 );
            while ( $j < $count - 2 && $points[ $j + 1 ]['dist'] < $d ) {
                $j++;
            }
            $a    = $points[ $j ];
            $b    = $points[ $j + 1 ];
            $span = $b['dist'] - $a['dist'];
            $t    = $span > 0 ? max( 0, min( 1, ( $d - $a['dist'] ) / $span ) ) : 0;
            $eles[] = (int) round( $a['ele'] + ( $b['ele'] - $a['ele'] ) * $t );
        }

        // Light smoothing ([1,2,1]) so GPS noise does not show as spikes.
        $smooth = $eles;
        for ( $i = 1; $i < $n - 1; $i++ ) {
            $smooth[ $i ] = (int) round( ( $eles[ $i - 1 ] + 2 * $eles[ $i ] + $eles[ $i + 1 ] ) / 4 );
        }
        $eles = $smooth;

        $result = array(
            'dist' => (float) $total,
            'ele'  => $eles,
        );
    }

    set_transient( $key, $result, WEEK_IN_SECONDS );

    return $result;
}

/**
 * Format a kilometre value for the profile labels ("12", "12,5").
 *
 * @param float $km Kilometres.
 *
 * @return string
 */
function rsm_race_profile_format_km( $km ) {
    $decimals = ( $km < 100 && abs( $km - round( $km ) ) >= 0.05 ) ? 1 : 0;

    return number_format_i18n( $km, $decimals );
}

/**
 * Peaks to label on a profile: the highest point and, when the route has
 * another clear summit far enough from it, that one too. Each peak takes the
 * name of the aid station typed at (about) the same KM, if any.
 *
 * @param int[]   $eles     Elevation samples.
 * @param float   $dist_km  Route length in km.
 * @param array[] $stations Aid-station rows.
 *
 * @return array[] Each: index, km, ele, name.
 */
function rsm_race_profile_peaks( $eles, $dist_km, $stations ) {
    $n = count( $eles );
    if ( $n < 3 ) {
        return array();
    }

    $min   = min( $eles );
    $max   = max( $eles );
    $range = $max - $min;
    if ( $range < 30 ) {
        return array();
    }

    $top   = array_search( $max, $eles, true );
    $picks = array( $top );

    // Second summit: a local maximum at least a quarter of the route away,
    // rising clearly above the lowest point between it and the first summit.
    $best = null;
    for ( $i = 1; $i < $n - 1; $i++ ) {
        if ( abs( $i - $top ) < $n / 4 || $eles[ $i ] < $eles[ $i - 1 ] || $eles[ $i ] < $eles[ $i + 1 ] ) {
            continue;
        }
        $lo  = min( $i, $top );
        $hi  = max( $i, $top );
        $dip = min( array_slice( $eles, $lo, $hi - $lo + 1 ) );
        if ( $eles[ $i ] - $dip < $range * 0.25 ) {
            continue;
        }
        if ( null === $best || $eles[ $i ] > $eles[ $best ] ) {
            $best = $i;
        }
    }
    if ( null !== $best ) {
        $picks[] = $best;
    }
    sort( $picks );

    $peaks = array();
    foreach ( $picks as $i ) {
        $km   = $dist_km * $i / ( $n - 1 );
        $name = '';
        $near = max( 1.0, $dist_km * 0.03 );
        foreach ( $stations as $row ) {
            $skm = function_exists( 'rsm_gpx_parse_km' ) ? rsm_gpx_parse_km( $row['km'] ) : null;
            if ( null !== $skm && '' !== $row['station'] && abs( $skm - $km ) <= $near ) {
                $near = abs( $skm - $km );
                $name = $row['station'];
            }
        }
        $peaks[] = array(
            'index' => $i,
            'km'    => $km,
            'ele'   => $eles[ $i ],
            'name'  => $name,
        );
    }

    return $peaks;
}

/**
 * Collect what the widget shows for each race of an event.
 *
 * @param int $event_id Event post ID.
 *
 * @return array[]
 */
function rsm_race_profiles_data( $event_id ) {
    $settings = function_exists( 'rsm_get_settings' ) ? rsm_get_settings() : array();
    $races    = rsm_events_list_get_races( $event_id, $settings );
    $items    = array();

    foreach ( $races as $race ) {
        $samples  = rsm_race_profile_samples( $race->ID );
        $distance = trim( (string) get_post_meta( $race->ID, '_rsm_race_distance', true ) );
        $elev     = trim( (string) get_post_meta( $race->ID, '_rsm_race_elevation', true ) );
        $dist_km  = $samples ? $samples['dist'] / 1000 : 0;

        if ( ! $dist_km && '' !== $distance && function_exists( 'rsm_gpx_parse_km' ) ) {
            $dist_km = (float) rsm_gpx_parse_km( $distance );
        }

        if ( '' !== $elev && preg_match( '/^\d/', $elev ) ) {
            $elev = '+' . $elev;
        }

        $date       = (string) get_post_meta( $race->ID, '_rsm_race_date', true );
        $time       = (string) get_post_meta( $race->ID, '_rsm_race_start_time', true );
        $when       = '';
        $ts         = $date && function_exists( 'rsm_local_datetime_to_timestamp' ) ? rsm_local_datetime_to_timestamp( $date ) : false;
        if ( $ts ) {
            $when = date_i18n( 'l j F', $ts );
            if ( '' !== trim( $time ) ) {
                $when .= ', ' . trim( $time );
            }
        }

        $items[] = array(
            'id'       => $race->ID,
            'title'    => get_the_title( $race ),
            'url'      => get_permalink( $race ),
            'distance' => $distance,
            'elev'     => $elev,
            'dist_km'  => $dist_km,
            'samples'  => $samples,
            'stations' => function_exists( 'rsm_parse_aid_stations' ) ? rsm_parse_aid_stations( get_post_meta( $race->ID, '_rsm_race_aid_stations', true ) ) : array(),
            'start'    => trim( (string) get_post_meta( $race->ID, '_rsm_race_start_location', true ) ),
            'finish'   => trim( (string) get_post_meta( $race->ID, '_rsm_race_finish_location', true ) ),
            'when'     => $when,
            'cutoff'   => trim( (string) get_post_meta( $race->ID, '_rsm_race_cutoff_hours', true ) ),
            'badge'    => function_exists( 'rsm_format_race_showcase_date' ) ? rsm_format_race_showcase_date( $date ) : '',
        );
    }

    return $items;
}

/**
 * Event that the widget shows when no event is given: the event being viewed,
 * or the event of the race being viewed.
 *
 * @return int
 */
function rsm_race_profiles_context_event() {
    if ( is_singular( 'cmt_event' ) ) {
        return (int) get_queried_object_id();
    }
    if ( is_singular( 'cmt_race' ) ) {
        return (int) get_post_meta( get_queried_object_id(), '_rsm_race_event_id', true );
    }

    return 0;
}

/**
 * Markup of the race profiles widget.
 *
 * @param int   $event_id Event post ID.
 * @param array $args     title, race (ID selected first), bg, fill (hex colours),
 *                        size (compact = banner height, large = tall panel).
 *
 * @return string
 */
function rsm_get_race_profiles_markup( $event_id, $args = array() ) {
    $args = wp_parse_args(
        $args,
        array(
            'title' => '',
            'race'  => 0,
            'bg'    => '',
            'fill'  => '',
            'size'  => 'compact',
            'cards' => false,
        )
    );

    if ( ! $event_id || ! rsm_post_is_viewable( $event_id, 'cmt_event' ) ) {
        return '';
    }

    $items = rsm_race_profiles_data( $event_id );
    if ( ! $items ) {
        return '<p>' . esc_html__( 'No races found for this event yet.', 'race-series-manager' ) . '</p>';
    }

    wp_enqueue_style( 'rsm-race-profiles' );
    wp_enqueue_script( 'rsm-race-profiles' );

    $cards = ! empty( $args['cards'] );
    if ( $cards ) {
        $args['size'] = 'compact';
    }

    // Shared height scale, so a short race also looks smaller.
    $all_ele = array();
    $max_km  = 0;
    foreach ( $items as $item ) {
        if ( $item['samples'] ) {
            $all_ele[] = min( $item['samples']['ele'] );
            $all_ele[] = max( $item['samples']['ele'] );
        }
        $max_km = max( $max_km, $item['dist_km'] );
    }
    $ele_min = $all_ele ? min( $all_ele ) : 0;
    $ele_max = $all_ele ? max( $all_ele ) : 1;
    $ele_min = max( 0, $ele_min - ( $ele_max - $ele_min ) * 0.05 );
    $span    = max( 1, $ele_max - $ele_min );

    // Profile drawing area in % of the chart box (room above for peak labels).
    $top_pad = 22;

    $selected = 0;
    foreach ( $items as $i => $item ) {
        if ( (int) $args['race'] === (int) $item['id'] ) {
            $selected = $i;
        }
    }

    $style = '';
    $bg    = sanitize_hex_color( $args['bg'] );
    $fill  = sanitize_hex_color( $args['fill'] );
    if ( $bg ) {
        $style .= '--rsm-rp-bg:' . $bg . ';';
    }
    if ( $fill ) {
        $style .= '--rsm-rp-fill:' . $fill . ';--rsm-rp-active-bg:' . $fill . ';';
    }

    $uid = 'rsm-rp-' . wp_unique_id();

    // Profile heights (0-100, top to bottom) of every race; the selected one
    // is drawn on the server too, so the chart shows without JavaScript.
    $all_ys = array();
    foreach ( $items as $i => $item ) {
        $all_ys[ $i ] = array();
        if ( $item['samples'] ) {
            foreach ( $item['samples']['ele'] as $e ) {
                $all_ys[ $i ][] = round( $top_pad + ( 100 - $top_pad ) * ( 1 - ( $e - $ele_min ) / $span ), 2 );
            }
        }
    }
    $line_d = '';
    $ys     = $all_ys[ $selected ] ? $all_ys[ $selected ] : array( 100, 100 );
    $n      = count( $ys );
    foreach ( $ys as $k => $y ) {
        $line_d .= ( $k ? 'L' : 'M' ) . round( 1000 * $k / ( $n - 1 ), 1 ) . ',' . $y;
    }
    $area_d = $line_d . 'L1000,100L0,100Z';

    ob_start();
    ?>
    <div class="rsm-rp<?php echo 'large' === $args['size'] ? ' rsm-rp--large' : ''; ?><?php echo $cards ? ' rsm-rp--cards' : ''; ?>" id="<?php echo esc_attr( $uid ); ?>" data-rsm-race-profiles<?php echo $style ? ' style="' . esc_attr( $style ) . '"' : ''; ?>>
        <?php if ( '' !== $args['title'] ) : ?>
            <h2 class="rsm-rp__title"><?php echo esc_html( $args['title'] ); ?></h2>
        <?php endif; ?>

        <div class="rsm-rp__plot">
        <div class="rsm-rp__chart">
            <svg class="rsm-rp__svg" viewBox="0 0 1000 100" preserveAspectRatio="none" aria-hidden="true" focusable="false">
                <path class="rsm-rp__area" d="<?php echo esc_attr( $area_d ); ?>"></path>
                <path class="rsm-rp__line" d="<?php echo esc_attr( $line_d ); ?>" vector-effect="non-scaling-stroke"></path>
            </svg>

            <?php foreach ( $items as $i => $item ) : ?>
                <?php
                $ys    = $all_ys[ $i ];
                $peaks = $item['samples'] ? rsm_race_profile_peaks( $item['samples']['ele'], $item['dist_km'], $item['stations'] ) : array();
                ?>
                <div class="rsm-rp__labels<?php echo $i === $selected ? ' is-active' : ''; ?>" data-race-index="<?php echo esc_attr( $i ); ?>" data-ys="<?php echo esc_attr( implode( ',', $ys ) ); ?>"<?php echo $i === $selected ? '' : ' hidden'; ?>>
                    <?php if ( ! $ys ) : ?>
                        <p class="rsm-rp__empty"><?php esc_html_e( 'No elevation profile for this race yet.', 'race-series-manager' ); ?></p>
                    <?php endif; ?>
                    <?php foreach ( $peaks as $peak ) : ?>
                        <?php
                        $x     = 100 * $peak['index'] / ( RSM_RACE_PROFILE_SAMPLES - 1 );
                        $y     = $top_pad + ( 100 - $top_pad ) * ( 1 - ( $peak['ele'] - $ele_min ) / $span );
                        $align = $x < 15 ? ' is-left' : ( $x > 85 ? ' is-right' : '' );
                        ?>
                        <span class="rsm-rp__peak<?php echo esc_attr( $align ); ?>" style="left:<?php echo esc_attr( round( $x, 2 ) ); ?>%;top:<?php echo esc_attr( round( $y, 2 ) ); ?>%;">
                            <strong><?php echo esc_html( '' !== $peak['name'] ? $peak['name'] : number_format_i18n( $peak['ele'] ) . ' m' ); ?></strong>
                            <?php /* translators: %s: kilometre number */ ?>
                            <span><?php echo esc_html( sprintf( __( 'km %s', 'race-series-manager' ), rsm_race_profile_format_km( $peak['km'] ) ) ); ?></span>
                        </span>
                    <?php endforeach; ?>
                </div>
            <?php endforeach; ?>
        </div>

        <?php foreach ( $items as $i => $item ) : ?>
            <div class="rsm-rp__ends" data-race-index="<?php echo esc_attr( $i ); ?>"<?php echo $i === $selected ? '' : ' hidden'; ?>>
                <span>
                    <?php
                    $start = '' !== $item['start'] ? $item['start'] : __( 'Start', 'race-series-manager' );
                    /* translators: 1: place name, 2: kilometre number */
                    echo esc_html( sprintf( __( '%1$s, km %2$s', 'race-series-manager' ), $start, '0' ) );
                    ?>
                </span>
                <span>
                    <?php
                    $finish = '' !== $item['finish'] ? $item['finish'] : __( 'Finish', 'race-series-manager' );
                    echo esc_html( $item['dist_km'] ? sprintf( __( '%1$s, km %2$s', 'race-series-manager' ), $finish, rsm_race_profile_format_km( $item['dist_km'] ) ) : $finish );
                    ?>
                </span>
            </div>
        <?php endforeach; ?>
        </div>

        <div class="rsm-rp__side">
        <?php if ( ! $cards ) : ?>
        <ul class="rsm-rp__list" role="list">
            <?php foreach ( $items as $i => $item ) : ?>
                <?php
                $stats = implode( ', ', array_filter( array( $item['distance'], $item['elev'] ) ) );
                $pct   = $max_km > 0 && $item['dist_km'] > 0 ? max( 8, round( 100 * $item['dist_km'] / $max_km ) ) : 8;
                ?>
                <li>
                    <button type="button" class="rsm-rp__race<?php echo $i === $selected ? ' is-active' : ''; ?>" data-race-index="<?php echo esc_attr( $i ); ?>" aria-pressed="<?php echo $i === $selected ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $uid ); ?>" style="--rsm-rp-bar:<?php echo esc_attr( $pct ); ?>%;--rsm-rp-bar-ratio:<?php echo esc_attr( $pct / 100 ); ?>;">
                        <span class="rsm-rp__bar" aria-hidden="true"></span>
                        <span class="rsm-rp__name"><?php echo esc_html( $item['title'] ); ?></span>
                        <?php if ( '' !== $stats ) : ?>
                            <span class="rsm-rp__stats"><?php echo esc_html( $stats ); ?></span>
                        <?php endif; ?>
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <?php foreach ( $items as $i => $item ) : ?>
            <?php
            $parts = array();
            if ( '' !== $item['start'] && '' !== $item['finish'] ) {
                $parts[] = $item['start'] === $item['finish']
                    /* translators: %s: start and finish place */
                    ? sprintf( __( 'Start and finish in %s', 'race-series-manager' ), $item['start'] )
                    /* translators: 1: start place, 2: finish place */
                    : sprintf( __( 'From %1$s to %2$s', 'race-series-manager' ), $item['start'], $item['finish'] );
            }
            if ( '' !== $item['when'] ) {
                $parts[] = $item['when'];
            }
            if ( '' !== $item['cutoff'] ) {
                /* translators: %s: hours */
                $parts[] = sprintf( __( 'cut-off %s h', 'race-series-manager' ), $item['cutoff'] );
            }
            ?>
            <p class="rsm-rp__info" data-race-index="<?php echo esc_attr( $i ); ?>"<?php echo $i === $selected ? '' : ' hidden'; ?>>
                <strong class="rsm-rp__info-title"><?php echo esc_html( $item['title'] ); ?><span class="rsm-rp__colon">:</span></strong>
                <?php $info_stats = implode( ', ', array_filter( array( $item['distance'], $item['elev'] ) ) ); ?>
                <?php if ( '' !== $info_stats ) : ?>
                    <span class="rsm-rp__info-stats"><?php echo esc_html( $info_stats ); ?><span class="rsm-rp__sep"> · </span></span>
                <?php endif; ?>
                <?php echo esc_html( $parts ? implode( ' · ', $parts ) . '.' : '' ); ?>
                <a class="rsm-rp__more" href="<?php echo esc_url( $item['url'] ); ?>"><?php esc_html_e( 'Race details', 'race-series-manager' ); ?> &rarr;</a>
            </p>
        <?php endforeach; ?>
        </div>

        <?php if ( $cards ) : ?>
            <div class="rsm-rp__cards" role="list">
                <?php foreach ( $items as $i => $item ) : ?>
                    <?php
                    $stats = implode( ', ', array_filter( array( $item['distance'], $item['elev'] ) ) );
                    $pct   = $max_km > 0 && $item['dist_km'] > 0 ? max( 8, round( 100 * $item['dist_km'] / $max_km ) ) : 8;
                    $img   = function_exists( 'rsm_get_race_showcase_image_url' ) ? rsm_get_race_showcase_image_url( $item['id'] ) : '';
                    ?>
                    <div class="rsm-rp-card__item<?php echo $i === $selected ? ' is-active' : ''; ?>" role="listitem">
                        <button type="button" class="rsm-rp-card<?php echo $i === $selected ? ' is-active' : ''; ?>" data-race-index="<?php echo esc_attr( $i ); ?>" aria-pressed="<?php echo $i === $selected ? 'true' : 'false'; ?>" aria-controls="<?php echo esc_attr( $uid ); ?>" style="--rsm-rp-bar-ratio:<?php echo esc_attr( $pct / 100 ); ?>;">
                            <span class="rsm-rp-card__img"<?php echo $img ? ' style="background-image:url(\'' . esc_url( $img ) . '\');"' : ''; ?>>
                                <?php if ( '' !== $item['badge'] ) : ?>
                                    <span class="rsm-rp-card__date"><?php echo esc_html( $item['badge'] ); ?></span>
                                <?php endif; ?>
                            </span>
                            <span class="rsm-rp-card__body">
                                <span class="rsm-rp-card__bar" aria-hidden="true"></span>
                                <span class="rsm-rp-card__name"><?php echo esc_html( $item['title'] ); ?></span>
                                <?php if ( '' !== $stats ) : ?>
                                    <span class="rsm-rp-card__stats"><?php echo esc_html( $stats ); ?></span>
                                <?php endif; ?>
                            </span>
                        </button>
                        <a class="rsm-rp-card__link" href="<?php echo esc_url( $item['url'] ); ?>"><?php esc_html_e( 'Race details', 'race-series-manager' ); ?> &rarr;</a>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    <?php

    return ob_get_clean();
}

/**
 * SHORTCODE: [rsm_race_profiles event="123" race="456" title="..." bg="#0f3a55" fill="#f7941d" size="compact|large"]
 *
 * event: ID or slug; empty = the event being viewed (or the event of the race being viewed).
 * race:  race shown first (default: the first race in the list).
 *
 * @param array $atts Shortcode attributes.
 *
 * @return string
 */
function rsm_race_profiles_shortcode( $atts ) {
    $atts = shortcode_atts(
        array(
            'event' => '',
            'race'  => '',
            'title' => '',
            'bg'    => '',
            'fill'  => '',
            'size'  => 'compact',
            'cards' => '',
        ),
        $atts,
        'rsm_race_profiles'
    );

    $event_id = '' !== $atts['event'] ? rsm_resolve_event_id( $atts['event'] ) : rsm_race_profiles_context_event();
    if ( ! $event_id ) {
        return '<p>' . esc_html__( 'No event selected (invalid event attribute).', 'race-series-manager' ) . '</p>';
    }

    return rsm_get_race_profiles_markup(
        $event_id,
        array(
            'title' => $atts['title'],
            'race'  => '' !== $atts['race'] ? rsm_resolve_race_id( $atts['race'] ) : 0,
            'bg'    => $atts['bg'],
            'fill'  => $atts['fill'],
            'size'  => 'large' === $atts['size'] ? 'large' : 'compact',
            'cards' => in_array( strtolower( (string) $atts['cards'] ), array( 'yes', '1', 'true' ), true ),
        )
    );
}
add_shortcode( 'rsm_race_profiles', 'rsm_race_profiles_shortcode' );

/**
 * SHORTCODE: [rsm_race_profiles_cards event="123"]
 *
 * Race profiles and race cards in one block: the profile on top and a card
 * per race (photo, date, distance, D+) below; tapping a card shows that
 * race's profile. Same attributes as [rsm_race_profiles] (without size).
 *
 * @param array $atts Shortcode attributes.
 *
 * @return string
 */
function rsm_race_profiles_cards_shortcode( $atts ) {
    $atts          = is_array( $atts ) ? $atts : array();
    $atts['cards'] = 'yes';
    unset( $atts['size'] );

    return rsm_race_profiles_shortcode( $atts );
}
add_shortcode( 'rsm_race_profiles_cards', 'rsm_race_profiles_cards_shortcode' );

/**
 * Race profiles widget.
 */
class RSM_Race_Profiles_Widget extends WP_Widget {

    /** Show the race cards below the profile. */
    protected $cards = false;

    public function __construct() {
        parent::__construct(
            'rsm_race_profiles_widget',
            __( 'RS Manager: Race Profiles', 'race-series-manager' ),
            array(
                'description' => __( 'One elevation profile with the races of an event; tap a race to see its profile.', 'race-series-manager' ),
            )
        );
    }

    /**
     * Render the widget.
     *
     * @param array $args     Sidebar arguments.
     * @param array $instance Saved settings.
     */
    public function widget( $args, $instance ) {
        $event_id = isset( $instance['event_id'] ) ? absint( $instance['event_id'] ) : 0;
        if ( ! $event_id ) {
            $event_id = rsm_race_profiles_context_event();
        }

        $markup = rsm_get_race_profiles_markup( $event_id, array( 'cards' => $this->cards ) );
        if ( '' === $markup ) {
            return;
        }

        echo $args['before_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
        if ( ! empty( $instance['title'] ) ) {
            echo $args['before_title'] . esc_html( apply_filters( 'widget_title', $instance['title'] ) ) . $args['after_title']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
        }
        echo $markup; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped when built.
        echo $args['after_widget']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- theme markup.
    }

    /**
     * Save the widget settings.
     *
     * @param array $new_instance New settings.
     * @param array $old_instance Old settings.
     *
     * @return array
     */
    public function update( $new_instance, $old_instance ) {
        return array(
            'title'    => isset( $new_instance['title'] ) ? sanitize_text_field( $new_instance['title'] ) : '',
            'event_id' => isset( $new_instance['event_id'] ) ? absint( $new_instance['event_id'] ) : 0,
        );
    }

    /**
     * Widget settings form.
     *
     * @param array $instance Saved settings.
     */
    public function form( $instance ) {
        $title    = isset( $instance['title'] ) ? $instance['title'] : '';
        $event_id = isset( $instance['event_id'] ) ? absint( $instance['event_id'] ) : 0;
        $events   = get_posts(
            array(
                'post_type'      => 'cmt_event',
                'posts_per_page' => -1,
                'orderby'        => 'title',
                'order'          => 'ASC',
            )
        );
        ?>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>"><?php esc_html_e( 'Title:', 'race-series-manager' ); ?></label>
            <input class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'title' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'title' ) ); ?>" type="text" value="<?php echo esc_attr( $title ); ?>" />
        </p>
        <p>
            <label for="<?php echo esc_attr( $this->get_field_id( 'event_id' ) ); ?>"><?php esc_html_e( 'Event:', 'race-series-manager' ); ?></label>
            <select class="widefat" id="<?php echo esc_attr( $this->get_field_id( 'event_id' ) ); ?>" name="<?php echo esc_attr( $this->get_field_name( 'event_id' ) ); ?>">
                <option value="0" <?php selected( 0, $event_id ); ?>><?php esc_html_e( 'The event being viewed', 'race-series-manager' ); ?></option>
                <?php foreach ( $events as $event ) : ?>
                    <option value="<?php echo esc_attr( $event->ID ); ?>" <?php selected( $event->ID, $event_id ); ?>><?php echo esc_html( get_the_title( $event ) ); ?></option>
                <?php endforeach; ?>
            </select>
        </p>
        <?php
    }
}

/**
 * Race profiles + race cards widget: one block with the profile on top and
 * the race cards below.
 */
class RSM_Race_Profiles_Cards_Widget extends RSM_Race_Profiles_Widget {

    protected $cards = true;

    public function __construct() {
        WP_Widget::__construct(
            'rsm_race_profiles_cards_widget',
            __( 'RS Manager: Race Profiles & Cards', 'race-series-manager' ),
            array(
                'description' => __( 'Elevation profile and race cards in one block; tap a card to see that race\'s profile.', 'race-series-manager' ),
            )
        );
    }
}

/**
 * Register the widgets.
 */
function rsm_register_race_profiles_widget() {
    register_widget( 'RSM_Race_Profiles_Widget' );
    register_widget( 'RSM_Race_Profiles_Cards_Widget' );
}
add_action( 'widgets_init', 'rsm_register_race_profiles_widget' );
