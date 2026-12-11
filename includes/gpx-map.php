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
            'station'     => __( 'Station', 'race-series-manager' ),
        )
    );

    // Aid stations with a KM, for markers on the map and the profile.
    $stations = array();
    if ( function_exists( 'rsm_parse_aid_stations' ) ) {
        foreach ( rsm_parse_aid_stations( (string) get_post_meta( $race_id, '_rsm_race_aid_stations', true ) ) as $row ) {
            $km = rsm_gpx_parse_km( $row['km'] );
            if ( null !== $km && $km > 0 ) {
                $stations[] = array(
                    'name' => $row['station'],
                    'km'   => $km,
                );
            }
        }
    }

    ob_start();
    ?>
    <div class="rsm-gpx<?php echo $show_map ? '' : ' rsm-gpx--no-map'; ?>" data-gpx-url="<?php echo esc_url( $gpx_url ); ?>" data-stations="<?php echo esc_attr( wp_json_encode( $stations ) ); ?>">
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
 * @param int     $race_id  Race post ID.
 * @param array[] $aid_rows Aid stations (station, km, ...); those with a KM
 *                          inside the route get a marker on the profile.
 * @param array   $colors   Optional colours: line, area, marker.
 *
 * @return array { svg: string, stats: string, stations: int } or an empty array when the
 *               GPX file is missing or has fewer than two elevation points.
 */
function rsm_race_gpx_profile_static( $race_id, $aid_rows = array(), $colors = array() ) {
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
    $pad_t  = 26;
    $pad_r  = 14;
    $total  = $with_ele[ count( $with_ele ) - 1 ]['dist'];
    $total  = $total > 0 ? $total : 1;
    $eles   = array_column( $with_ele, 'ele' );
    $min    = min( $eles );
    // GPS heights a few metres below sea level on coastal routes are noise:
    // start the axis at 0 m instead of showing e.g. "-1 m".
    if ( $min < 0 && $min > -10 ) {
        $min = 0;
    }
    $max    = max( $eles );
    if ( $max - $min < 10 ) {
        $max = $min + 10;
    }

    $x = function ( $d ) use ( $pad_l, $pad_r, $w, $total ) {
        return $pad_l + ( $d / $total ) * ( $w - $pad_l - $pad_r );
    };
    $y = function ( $e ) use ( $pad_t, $pad_b, $h, $min, $max ) {
        return $pad_t + ( 1 - ( max( $e, $min ) - $min ) / ( $max - $min ) ) * ( $h - $pad_t - $pad_b );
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

    $colors = wp_parse_args(
        $colors,
        array(
            'line'   => '#1f3c8a',
            'area'   => '#dde2ee',
            'marker' => '#1f2937',
        )
    );
    $accent = $colors['line'];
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
    $svg .= sprintf( '<path d="%s" fill="%s" stroke="none"/>', $area, $colors['area'] );
    $svg .= sprintf( '<path d="%s" fill="none" stroke="%s" stroke-width="2"/>', $line, $accent );
    $svg .= $label( $pad_l - 6, $y( $max ) + 5, 'end', round( $max ) . ' m' );
    $svg .= $label( $pad_l - 6, $y( $min ) + 5, 'end', round( $min ) . ' m' );
    $svg .= $label( $pad_l, $h - 6, 'start', '0 km' );

    // Distance markers every 5 km (every 10 km past 80 km, every 1 km under
    // 6 km), with a light vertical line. A label that would run past the
    // right edge is left out.
    $total_km = $total / 1000;
    $tick_km  = $total_km > 80 ? 10 : ( $total_km < 6 ? 1 : 5 );
    for ( $km = $tick_km; $km * 1000 < $total; $km += $tick_km ) {
        $tx   = $x( $km * 1000 );
        $svg .= sprintf( '<line x1="%1$.1f" y1="%2$d" x2="%1$.1f" y2="%3$d" stroke="#c9cdd8" stroke-width="1" stroke-dasharray="3 3"/>', $tx, $pad_t, $base + 4 );
        if ( $w - $tx > 24 ) {
            $svg .= $label( $tx, $h - 6, 'middle', $km . ' km' );
        }
    }

    // Aid stations whose KM falls on the route: an orange marker pointing at
    // the profile line. The KM may be typed with text, e.g. "12ΧΛΜ" or "12,5".
    $stations = 0;
    foreach ( (array) $aid_rows as $row ) {
        $km = rsm_gpx_parse_km( isset( $row['km'] ) ? $row['km'] : '' );
        if ( null === $km || $km <= 0 || $km * 1000 > $total * 1.02 ) {
            continue;
        }
        $d     = min( $km * 1000, $total );
        $found = $with_ele[ count( $with_ele ) - 1 ];
        foreach ( $with_ele as $p ) {
            if ( $p['dist'] >= $d ) {
                $found = $p;
                break;
            }
        }
        $sx   = $x( $d );
        $sy   = $y( $found['ele'] );
        $svg .= rsm_gpx_station_marker_svg( $sx, $sy, $colors['marker'] );
        ++$stations;
    }
    $svg .= '</svg>';

    $stats = implode(
        ' · ',
        array(
            __( 'Ascent', 'race-series-manager' ) . ': ' . rsm_gpx_ascent( $points ) . ' m',
            __( 'Max altitude', 'race-series-manager' ) . ': ' . round( max( $eles ) ) . ' m',
        )
    );

    return array(
        'svg'      => $svg,
        'stats'    => $stats,
        'stations' => $stations,
    );
}

/**
 * Read a kilometre value typed in the aid-station table, such as "12",
 * "12,5", "12.5 km" or "12ΧΛΜ".
 *
 * @param string $value Typed value.
 *
 * @return float|null Null when it holds no number.
 */
function rsm_gpx_parse_km( $value ) {
    if ( ! preg_match( '/\d+(?:[.,]\d+)?/', (string) $value, $m ) ) {
        return null;
    }

    return (float) str_replace( ',', '.', $m[0] );
}

/**
 * SVG of the aid-station marker: a triangle whose tip sits on ($x, $y).
 *
 * @param float  $x    Tip x.
 * @param float  $y    Tip y.
 * @param string $fill Marker colour.
 *
 * @return string
 */
function rsm_gpx_station_marker_svg( $x, $y, $fill = '#1f2937' ) {
    return sprintf(
        '<path d="M%1$.1f %2$.1f L%3$.1f %4$.1f L%5$.1f %4$.1f Z" fill="%6$s"/>',
        $x,
        $y,
        $x - 7,
        $y - 14,
        $x + 7,
        esc_attr( $fill )
    );
}
