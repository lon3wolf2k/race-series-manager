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

/**
 * Track points of the race GPX file, read from the server copy, with the
 * running distance in metres. Mirrors parseGpx() in rsm-gpx-map.js.
 *
 * @param int $race_id Race post ID.
 *
 * @return array[] Each point: lat, lon, ele (float|null), dist.
 */
function rsm_race_gpx_points( $race_id ) {
    static $cache = array();
    if ( isset( $cache[ $race_id ] ) ) {
        return $cache[ $race_id ];
    }
    $cache[ $race_id ] = rsm_race_gpx_read_points( $race_id );

    return $cache[ $race_id ];
}

/**
 * Read and parse the GPX file of a race. Use rsm_race_gpx_points() instead.
 *
 * @param int $race_id Race post ID.
 *
 * @return array[]
 */
function rsm_race_gpx_read_points( $race_id ) {
    $gpx_id = absint( get_post_meta( $race_id, '_rsm_race_gpx_file_id', true ) );
    $file   = $gpx_id ? get_attached_file( $gpx_id ) : '';

    if ( ! $file || ! is_readable( $file ) || filesize( $file ) > 20 * MB_IN_BYTES ) {
        return array();
    }

    $xml = file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
    if ( ! $xml || false !== stripos( $xml, '<!DOCTYPE' ) ) {
        return array();
    }

    $doc      = new DOMDocument();
    $previous = libxml_use_internal_errors( true );
    $loaded   = $doc->loadXML( $xml, LIBXML_NONET | LIBXML_COMPACT );
    libxml_clear_errors();
    libxml_use_internal_errors( $previous );
    if ( ! $loaded ) {
        return array();
    }

    $nodes = $doc->getElementsByTagNameNS( '*', 'trkpt' );
    if ( ! $nodes->length ) {
        $nodes = $doc->getElementsByTagNameNS( '*', 'rtept' );
    }

    $points = array();
    $dist   = 0.0;
    foreach ( $nodes as $node ) {
        $lat = $node->getAttribute( 'lat' );
        $lon = $node->getAttribute( 'lon' );
        if ( ! is_numeric( $lat ) || ! is_numeric( $lon ) ) {
            continue;
        }

        $ele      = null;
        $ele_node = $node->getElementsByTagNameNS( '*', 'ele' )->item( 0 );
        if ( $ele_node && is_numeric( trim( $ele_node->textContent ) ) ) {
            $ele = (float) trim( $ele_node->textContent );
        }

        $point = array(
            'lat'  => (float) $lat,
            'lon'  => (float) $lon,
            'ele'  => $ele,
            'dist' => 0.0,
        );

        if ( $points ) {
            $dist += rsm_gpx_haversine( $points[ count( $points ) - 1 ], $point );
        }
        $point['dist'] = $dist;
        $points[]      = $point;
    }

    return $points;
}

/**
 * Distance in metres between two points.
 *
 * @param array $a Point with lat/lon.
 * @param array $b Point with lat/lon.
 *
 * @return float
 */
function rsm_gpx_haversine( $a, $b ) {
    $d_lat = deg2rad( $b['lat'] - $a['lat'] );
    $d_lon = deg2rad( $b['lon'] - $a['lon'] );
    $h     = sin( $d_lat / 2 ) ** 2 + cos( deg2rad( $a['lat'] ) ) * cos( deg2rad( $b['lat'] ) ) * sin( $d_lon / 2 ) ** 2;

    return 2 * 6371000 * asin( min( 1, sqrt( $h ) ) );
}

/**
 * Total climb in metres, ignoring bumps under 5 m (same rule as the page).
 *
 * @param array[] $points Points from rsm_race_gpx_points().
 *
 * @return int
 */
function rsm_gpx_ascent( $points ) {
    $total = 0.0;
    $ref   = null;
    foreach ( $points as $p ) {
        if ( null === $p['ele'] ) {
            continue;
        }
        if ( null === $ref ) {
            $ref = $p['ele'];
        } elseif ( $p['ele'] - $ref >= 5 ) {
            $total += $p['ele'] - $ref;
            $ref    = $p['ele'];
        } elseif ( $p['ele'] < $ref ) {
            $ref = $p['ele'];
        }
    }

    return (int) round( $total );
}

/**
 * Format metres as kilometres the way the page does (one decimal, comma).
 *
 * @param float $m Metres.
 *
 * @return string
 */
function rsm_gpx_format_km( $m ) {
    return str_replace( '.', ',', sprintf( '%.1f', $m / 1000 ) ) . ' km';
}

/**
 * Elevation profile of the race GPX file as a static SVG, drawn like the
 * interactive profile on the race page. Used where no JavaScript runs,
 * such as the PDF booklet.
 *
 * @param int $race_id Race post ID.
 *
 * @return array { svg: string, stats: string } or an empty array when the
 *               GPX file is missing or has fewer than two elevation points.
 */
function rsm_race_gpx_profile_static( $race_id ) {
    $points   = rsm_race_gpx_points( $race_id );
    $with_ele = array_values(
        array_filter(
            $points,
            function ( $p ) {
                return null !== $p['ele'];
            }
        )
    );

    if ( count( $with_ele ) < 2 ) {
        return array();
    }

    $w      = 800;
    $h      = 220;
    $pad_l  = 56;
    $pad_b  = 26;
    $pad_t  = 12;
    $pad_r  = 14;
    $total  = $with_ele[ count( $with_ele ) - 1 ]['dist'];
    $total  = $total > 0 ? $total : 1;
    $eles   = array_column( $with_ele, 'ele' );
    $min    = min( $eles );
    $max    = max( $eles );
    if ( $max - $min < 10 ) {
        $max = $min + 10;
    }

    $x = function ( $d ) use ( $pad_l, $pad_r, $w, $total ) {
        return $pad_l + ( $d / $total ) * ( $w - $pad_l - $pad_r );
    };
    $y = function ( $e ) use ( $pad_t, $pad_b, $h, $min, $max ) {
        return $pad_t + ( 1 - ( $e - $min ) / ( $max - $min ) ) * ( $h - $pad_t - $pad_b );
    };

    $step    = max( 1, (int) floor( count( $with_ele ) / 600 ) );
    $sampled = array();
    for ( $i = 0, $n = count( $with_ele ); $i < $n; $i += $step ) {
        $sampled[] = $with_ele[ $i ];
    }
    if ( end( $sampled ) !== end( $with_ele ) ) {
        $sampled[] = end( $with_ele );
    }

    $line = '';
    foreach ( $sampled as $idx => $p ) {
        $line .= ( $idx ? ' L' : 'M' ) . sprintf( '%.1f %.1f', $x( $p['dist'] ), $y( $p['ele'] ) );
    }
    $base = $h - $pad_b;
    $area = $line . sprintf( ' L%.1f %.1f L%.1f %.1f Z', $x( $total ), $base, $pad_l, $base );

    $accent = '#1f3c8a';
    $muted  = '#7d7d7d';
    $label  = function ( $tx, $ty, $anchor, $text ) use ( $muted ) {
        return sprintf(
            '<text x="%.1f" y="%.1f" text-anchor="%s" font-family="DejaVu Sans, sans-serif" font-size="13" fill="%s">%s</text>',
            $tx,
            $ty,
            $anchor,
            $muted,
            esc_html( $text )
        );
    };

    $svg  = sprintf( '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d">', $w, $h );
    $svg .= sprintf( '<line x1="%1$d" y1="%2$.1f" x2="%3$d" y2="%2$.1f" stroke="#e5e7f0" stroke-width="1"/>', $pad_l, $y( $max ), $w - $pad_r );
    $svg .= sprintf( '<line x1="%1$d" y1="%2$.1f" x2="%3$d" y2="%2$.1f" stroke="#e5e7f0" stroke-width="1"/>', $pad_l, $base, $w - $pad_r );
    $svg .= sprintf( '<path d="%s" fill="#dde2ee" stroke="none"/>', $area );
    $svg .= sprintf( '<path d="%s" fill="none" stroke="%s" stroke-width="2"/>', $line, $accent );
    $svg .= $label( $pad_l - 6, $y( $max ) + 5, 'end', round( $max ) . ' m' );
    $svg .= $label( $pad_l - 6, $y( $min ) + 5, 'end', round( $min ) . ' m' );
    $svg .= $label( $pad_l, $h - 6, 'start', '0 km' );
    $svg .= $label( $w - $pad_r, $h - 6, 'end', rsm_gpx_format_km( $total ) );
    $svg .= '</svg>';

    $stats = implode(
        ' · ',
        array(
            __( 'Distance', 'race-series-manager' ) . ': ' . rsm_gpx_format_km( $points[ count( $points ) - 1 ]['dist'] ),
            __( 'Ascent', 'race-series-manager' ) . ': ' . rsm_gpx_ascent( $points ) . ' m',
            __( 'Max altitude', 'race-series-manager' ) . ': ' . round( max( $eles ) ) . ' m',
        )
    );

    return array(
        'svg'   => $svg,
        'stats' => $stats,
    );
}

/**
 * Black-and-white route map of the race GPX file as a static SVG: the track,
 * start and finish, numbered aid stations placed by their KM, a scale bar and
 * a north arrow. No map tiles, so nothing is fetched from other servers.
 * Used where no JavaScript runs, such as the PDF booklet.
 *
 * @param int     $race_id  Race post ID.
 * @param array[] $aid_rows Aid stations (station, km, ...), optional.
 *
 * @return array { svg: string, width: int, legend: string[] } or an empty
 *               array when the GPX file is missing or has under two points.
 */
function rsm_race_gpx_route_map_static( $race_id, $aid_rows = array() ) {
    $points = rsm_race_gpx_points( $race_id );
    if ( count( $points ) < 2 ) {
        return array();
    }

    // Equirectangular projection around the mean latitude, in metres.
    $lats    = array_column( $points, 'lat' );
    $lons    = array_column( $points, 'lon' );
    $mid_lat = deg2rad( ( min( $lats ) + max( $lats ) ) / 2 );
    $k       = 6371000 * M_PI / 180;
    $min_x   = min( $lons ) * $k * cos( $mid_lat );
    $max_y   = max( $lats ) * $k;
    $span_x  = max( 1, ( max( $lons ) - min( $lons ) ) * $k * cos( $mid_lat ) );
    $span_y  = max( 1, ( max( $lats ) - min( $lats ) ) * $k );

    // Fit into at most 800 x 640, keeping the route's shape.
    $pad   = 30;
    $scale = min( ( 800 - 2 * $pad ) / $span_x, ( 640 - 2 * $pad ) / $span_y );
    $w     = (int) ceil( $span_x * $scale + 2 * $pad );
    $h     = (int) ceil( $span_y * $scale + 2 * $pad ) + 30;
    $w     = max( $w, 360 );

    $off_x = ( $w - $span_x * $scale ) / 2;
    $proj  = function ( $p ) use ( $k, $mid_lat, $min_x, $max_y, $scale, $off_x, $pad ) {
        return array(
            $off_x + ( $p['lon'] * $k * cos( $mid_lat ) - $min_x ) * $scale,
            $pad + ( $max_y - $p['lat'] * $k ) * $scale,
        );
    };

    $step = max( 1, (int) floor( count( $points ) / 1500 ) );
    $line = '';
    $n    = count( $points );
    for ( $i = 0; $i < $n; $i += $step ) {
        list( $px, $py ) = $proj( $points[ $i ] );
        $line           .= ( $i ? ' L' : 'M' ) . sprintf( '%.1f %.1f', $px, $py );
    }
    list( $px, $py ) = $proj( $points[ $n - 1 ] );
    $line           .= sprintf( ' L%.1f %.1f', $px, $py );

    $font = 'font-family="DejaVu Sans, sans-serif"';
    $svg  = sprintf( '<svg xmlns="http://www.w3.org/2000/svg" width="%1$d" height="%2$d" viewBox="0 0 %1$d %2$d">', $w, $h );
    $svg .= sprintf( '<rect x="0.5" y="0.5" width="%d" height="%d" fill="#ffffff" stroke="#bbbbbb" stroke-width="1"/>', $w - 1, $h - 1 );
    $svg .= sprintf( '<path d="%s" fill="none" stroke="#ffffff" stroke-width="7" stroke-linejoin="round" stroke-linecap="round"/>', $line );
    $svg .= sprintf( '<path d="%s" fill="none" stroke="#111111" stroke-width="3" stroke-linejoin="round" stroke-linecap="round"/>', $line );

    // Aid stations, numbered in the order of the table.
    $legend = array();
    $num    = 0;
    foreach ( (array) $aid_rows as $row ) {
        $km = isset( $row['km'] ) ? str_replace( ',', '.', trim( (string) $row['km'] ) ) : '';
        if ( ! is_numeric( $km ) ) {
            continue;
        }
        $target = (float) $km * 1000;
        $found  = $points[ $n - 1 ];
        foreach ( $points as $p ) {
            if ( $p['dist'] >= $target ) {
                $found = $p;
                break;
            }
        }
        ++$num;
        list( $ax, $ay ) = $proj( $found );
        $svg            .= sprintf( '<circle cx="%.1f" cy="%.1f" r="10" fill="#ffffff" stroke="#111111" stroke-width="2"/>', $ax, $ay );
        $svg            .= sprintf( '<text x="%.1f" y="%.1f" text-anchor="middle" %s font-size="11" font-weight="bold" fill="#111111">%d</text>', $ax, $ay + 4, $font, $num );
        $legend[]        = $num . ' ' . trim( (string) ( isset( $row['station'] ) ? $row['station'] : '' ) ) . ' (' . str_replace( '.', ',', $km ) . ' km)';
    }

    // Start (filled circle) and finish (square), drawn last so they stay on top.
    list( $sx, $sy ) = $proj( $points[0] );
    list( $fx, $fy ) = $proj( $points[ $n - 1 ] );
    $svg            .= sprintf( '<rect x="%.1f" y="%.1f" width="14" height="14" fill="#ffffff" stroke="#111111" stroke-width="3"/>', $fx - 7, $fy - 7 );
    $svg            .= sprintf( '<circle cx="%.1f" cy="%.1f" r="7" fill="#111111" stroke="#ffffff" stroke-width="2"/>', $sx, $sy );

    // Scale bar: a round length close to a fifth of the width.
    $target_m = ( $w / 5 ) / $scale;
    $nice     = 10 ** floor( log10( $target_m ) );
    foreach ( array( 5, 2, 1 ) as $mult ) {
        if ( $mult * $nice <= $target_m ) {
            $nice *= $mult;
            break;
        }
    }
    $bar_px = $nice * $scale;
    $bar_y  = $h - 16;
    $svg   .= sprintf( '<path d="M%1$d %2$d L%1$d %3$d L%4$.1f %3$d L%4$.1f %2$d" fill="none" stroke="#111111" stroke-width="2"/>', 16, $bar_y - 5, $bar_y, 16 + $bar_px );
    $svg   .= sprintf( '<text x="%.1f" y="%d" %s font-size="12" fill="#111111">%s</text>', 22 + $bar_px, $bar_y, $font, $nice >= 1000 ? ( $nice / 1000 ) . ' km' : $nice . ' m' );

    // North arrow.
    $nx   = $w - 22;
    $svg .= sprintf( '<path d="M%1$d 14 L%2$d 34 L%1$d 29 L%3$d 34 Z" fill="#111111"/>', $nx, $nx - 7, $nx + 7 );
    $svg .= sprintf( '<text x="%d" y="48" text-anchor="middle" %s font-size="12" font-weight="bold" fill="#111111">N</text>', $nx, $font );
    $svg .= '</svg>';

    return array(
        'svg'    => $svg,
        'width'  => $w,
        'legend' => $legend,
    );
}
