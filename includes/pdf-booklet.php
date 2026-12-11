<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * PDF race booklet generation (Dompdf) with local image support.
 */

// -----------------------------------------------------------------------------
// Load Dompdf
// -----------------------------------------------------------------------------

if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
    $dompdf_autoload = RSM_PLUGIN_DIR . 'lib/dompdf/autoload.inc.php';
    if ( file_exists( $dompdf_autoload ) ) {
        require_once $dompdf_autoload;
    }
}

/**
 * Surface an admin warning when the Dompdf library is still unavailable.
 */
function rsm_dompdf_missing_notice() {
    if ( class_exists( '\Dompdf\Dompdf' ) ) {
        return;
    }

    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $autoload_path = RSM_PLUGIN_DIR . 'lib/dompdf/autoload.inc.php';
    if ( ! file_exists( $autoload_path ) || ! is_readable( $autoload_path ) ) {
        $message = sprintf(
            /* translators: %s: plugin-relative Dompdf autoload path */
            esc_html__( 'Dompdf PDF library is missing. Please ensure %s exists and is readable.', 'race-series-manager' ),
            esc_html( '/lib/dompdf/autoload.inc.php' )
        );
    } else {
        $message = esc_html__( 'Dompdf PDF library could not be initialized. Please reinstall the Dompdf files bundled with the plugin.', 'race-series-manager' );
    }

    printf(
        '<div class="notice notice-error"><p>%s</p></div>',
        $message
    );
}

if ( is_admin() ) {
    add_action( 'admin_notices', 'rsm_dompdf_missing_notice' );
}

use Dompdf\Dompdf;
use Dompdf\Options;

// -----------------------------------------------------------------------------
// Helper: get PDF-safe image src (relative path under ABSPATH)
// -----------------------------------------------------------------------------

function rsm_race_get_pdf_image_src_from_attachment( $attachment_id ) {
    $attachment_id = intval( $attachment_id );
    if ( ! $attachment_id || ! wp_attachment_is_image( $attachment_id ) ) {
        return '';
    }

    $file_path = get_attached_file( $attachment_id );
    if ( ! $file_path || ! file_exists( $file_path ) ) {
        return '';
    }

    $file_path = str_replace( '\\', '/', $file_path );
    $root      = str_replace( '\\', '/', ABSPATH );

    if ( strpos( $file_path, $root ) === 0 ) {
        $relative = substr( $file_path, strlen( $root ) );
        $relative = '/' . ltrim( $relative, '/' );
        return $relative;
    }

    return '';
}

// -----------------------------------------------------------------------------
// Hook: generate PDF on ?rsm_booklet=1
// -----------------------------------------------------------------------------

function rsm_maybe_output_race_booklet_pdf() {

    if ( ! is_singular( 'cmt_race' ) ) {
        return;
    }

    if ( ! isset( $_GET['rsm_booklet'] ) ) {
        return;
    }

    $race_id = get_queried_object_id();
    if ( ! $race_id ) {
        wp_die( esc_html__( 'Race not found for PDF generation.', 'race-series-manager' ) );
    }

    if ( post_password_required( $race_id ) ) {
        wp_die( esc_html__( 'This race is password protected.', 'race-series-manager' ), '', array( 'response' => 403 ) );
    }

    $filename = rsm_race_booklet_download_name( $race_id );

    // Serve a cached copy when the race and its event have not changed.
    // Only published races without a password are cached: the cache folder
    // is publicly reachable.
    $cacheable  = 'publish' === get_post_status( $race_id ) && '' === get_post_field( 'post_password', $race_id );
    $cache_file = $cacheable ? rsm_race_booklet_cache_path( $race_id ) : '';
    if ( $cache_file && is_readable( $cache_file ) ) {
        rsm_send_race_booklet( file_get_contents( $cache_file ), $filename );
    }

    if ( ! class_exists( '\Dompdf\Dompdf' ) ) {
        wp_die(
            esc_html__(
                'Dompdf PDF library is not loaded. Check that /lib/dompdf/autoload.inc.php exists and is readable.',
                'race-series-manager'
            )
        );
    }

    $html = rsm_build_race_booklet_html( $race_id );

    $dompdf_root   = RSM_PLUGIN_DIR . 'lib/dompdf/vendor/dompdf/dompdf';
    $version_file  = $dompdf_root . '/VERSION';

    if ( ! file_exists( $version_file ) ) {
        wp_die(
            esc_html__( 'Dompdf VERSION file is missing. Please reinstall the bundled Dompdf library.', 'race-series-manager' )
        );
    }

    $options = new Options();
    $options->set( 'isRemoteEnabled', false );
    // Χρησιμοποιούμε DejaVu Sans για υποστήριξη ελληνικών
    $options->set( 'defaultFont', 'DejaVu Sans' );
    $options->setChroot( ABSPATH );

    $dompdf = new Dompdf( $options );
    $dompdf->loadHtml( $html, 'UTF-8' );
    $dompdf->setPaper( 'A4', 'portrait' );
    $dompdf->render();

    $pdf = $dompdf->output();

    if ( $cache_file ) {
        rsm_store_race_booklet_cache( $race_id, $cache_file, $pdf );
    }

    rsm_send_race_booklet( $pdf, $filename );
}
add_action( 'template_redirect', 'rsm_maybe_output_race_booklet_pdf' );

/**
 * Directory that holds cached booklet PDFs.
 *
 * @return string Empty string when uploads are unavailable.
 */
function rsm_race_booklet_cache_dir() {
    $uploads = wp_upload_dir( null, false );
    if ( ! empty( $uploads['error'] ) || empty( $uploads['basedir'] ) ) {
        return '';
    }

    return trailingslashit( $uploads['basedir'] ) . 'rsm-booklets';
}

/**
 * Cache file path for a race booklet. The name changes whenever the race,
 * its event or the plugin version changes, so stale copies are never served.
 *
 * @param int $race_id Race post ID.
 *
 * @return string
 */
function rsm_race_booklet_cache_path( $race_id ) {
    $dir = rsm_race_booklet_cache_dir();
    if ( ! $dir ) {
        return '';
    }

    $race     = get_post( $race_id );
    $event_id = absint( get_post_meta( $race_id, '_rsm_race_event_id', true ) );
    $event    = $event_id ? get_post( $event_id ) : null;

    $key = implode(
        '|',
        array(
            RSM_PLUGIN_VERSION,
            $race ? $race->post_modified_gmt : '',
            $event ? $event->post_modified_gmt : '',
            determine_locale(),
            rsm_booklet_colors()['accent'],
        )
    );

    return $dir . '/' . absint( $race_id ) . '-' . md5( $key ) . '.pdf';
}

/**
 * Write a booklet to the cache and drop older copies for the same race.
 *
 * @param int    $race_id    Race post ID.
 * @param string $cache_file Target path.
 * @param string $pdf        PDF bytes.
 */
function rsm_store_race_booklet_cache( $race_id, $cache_file, $pdf ) {
    $dir = dirname( $cache_file );

    if ( ! wp_mkdir_p( $dir ) ) {
        return;
    }

    if ( ! file_exists( $dir . '/index.php' ) ) {
        file_put_contents( $dir . '/index.php', "<?php\n// Silence is golden.\n" );
    }

    foreach ( (array) glob( $dir . '/' . absint( $race_id ) . '-*.pdf' ) as $old ) {
        if ( $old && $old !== $cache_file ) {
            wp_delete_file( $old );
        }
    }

    file_put_contents( $cache_file, $pdf, LOCK_EX );
}

/**
 * Download file name for a booklet. Falls back to the race ID when the title
 * has no Latin characters (e.g. Greek titles would otherwise be URL-encoded).
 *
 * @param int $race_id Race post ID.
 *
 * @return string
 */
function rsm_race_booklet_download_name( $race_id ) {
    $slug = sanitize_title( remove_accents( get_the_title( $race_id ) ) );

    if ( '' === $slug || false !== strpos( $slug, '%' ) ) {
        $slug = 'race-' . absint( $race_id );
    }

    return $slug . '-booklet.pdf';
}

/**
 * Send PDF bytes as a download and stop.
 *
 * @param string $pdf      PDF bytes.
 * @param string $filename Download file name.
 */
function rsm_send_race_booklet( $pdf, $filename ) {
    status_header( 200 );
    header( 'Content-Type: application/pdf' );
    header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
    header( 'Content-Length: ' . strlen( $pdf ) );
    header( 'X-Robots-Tag: noindex' );
    echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    exit;
}

/**
 * Remove cached booklets when a race is deleted.
 *
 * @param int $post_id Post ID being deleted.
 */
function rsm_delete_race_booklet_cache( $post_id ) {
    if ( 'cmt_race' !== get_post_type( $post_id ) ) {
        return;
    }

    $dir = rsm_race_booklet_cache_dir();
    if ( ! $dir ) {
        return;
    }

    foreach ( (array) glob( $dir . '/' . absint( $post_id ) . '-*.pdf' ) as $file ) {
        if ( $file ) {
            wp_delete_file( $file );
        }
    }
}
add_action( 'before_delete_post', 'rsm_delete_race_booklet_cache' );

// -----------------------------------------------------------------------------
// Build HTML
// -----------------------------------------------------------------------------

/**
 * Print colours of the booklet for the plugin theme chosen in Settings. The
 * dark, autumn and summer accents are too light for white paper, so a darker
 * shade of the same colour is used there.
 *
 * @return array { accent: string, soft: string, alt: string }
 */
function rsm_booklet_colors() {
    $settings = function_exists( 'rsm_get_settings' ) ? rsm_get_settings() : array();
    $theme    = isset( $settings['theme'] ) ? $settings['theme'] : 'light';

    $palette = array(
        'light'  => array( '#1f3c8a', '#e1e6f2', '#f5f7fb' ),
        'dark'   => array( '#24508f', '#dfe7f2', '#f4f7fb' ),
        'green'  => array( '#2f855a', '#e0efe7', '#f4f8f6' ),
        'autumn' => array( '#b45a17', '#f4e3d5', '#fcf6f1' ),
        'summer' => array( '#0b6fa4', '#dceef7', '#f3f9fc' ),
    );
    $colors = isset( $palette[ $theme ] ) ? $palette[ $theme ] : $palette['light'];

    return array(
        'accent' => $colors[0],
        'soft'   => $colors[1],
        'alt'    => $colors[2],
    );
}

/**
 * Upper-case text for booklet labels. Greek capitals take no accents, so the
 * tonos is dropped first (CSS text-transform would keep it).
 *
 * @param string $text Text.
 *
 * @return string
 */
function rsm_booklet_upper( $text ) {
    $text = strtr(
        (string) $text,
        array(
            'ά' => 'α', 'έ' => 'ε', 'ή' => 'η', 'ί' => 'ι', 'ό' => 'ο', 'ύ' => 'υ', 'ώ' => 'ω', 'ΐ' => 'ϊ', 'ΰ' => 'ϋ',
            'Ά' => 'Α', 'Έ' => 'Ε', 'Ή' => 'Η', 'Ί' => 'Ι', 'Ό' => 'Ο', 'Ύ' => 'Υ', 'Ώ' => 'Ω',
        )
    );

    return function_exists( 'mb_strtoupper' ) ? mb_strtoupper( $text, 'UTF-8' ) : strtoupper( $text );
}

/**
 * First paragraph of the race description, as plain text, for the booklet
 * introduction.
 *
 * @param WP_Post|null $post Race post.
 *
 * @return string
 */
function rsm_booklet_intro( $post ) {
    if ( ! $post || '' === trim( $post->post_content ) ) {
        return '';
    }

    $html = wpautop( strip_shortcodes( $post->post_content ) );
    if ( ! preg_match( '#<p[^>]*>(.*?)</p>#s', $html, $m ) ) {
        return '';
    }

    $text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $m[1] ) ) );

    return wp_trim_words( $text, 90, '…' );
}

/**
 * Split the event schedule into days when it is written as headings, each
 * followed by a list (e.g. "Saturday" + one item per time). An item that
 * starts with a time ("06:00", "13:00–15:30", "~16:00") keeps it apart.
 *
 * @param string $schedule Schedule HTML.
 *
 * @return array[] Days ( day, items[ time, text ] ), or an empty array when
 *                 the schedule has any other shape: it is then shown as is.
 */
function rsm_booklet_schedule_days( $schedule ) {
    $pattern = '#<h[1-6][^>]*>(.*?)</h[1-6]>\s*<(?:ul|ol)[^>]*>(.*?)</(?:ul|ol)>#s';

    if ( ! preg_match_all( $pattern, (string) $schedule, $blocks, PREG_SET_ORDER ) ) {
        return array();
    }

    if ( '' !== trim( wp_strip_all_tags( preg_replace( $pattern, '', $schedule ) ) ) ) {
        return array();
    }

    $days = array();
    foreach ( $blocks as $block ) {
        preg_match_all( '#<li[^>]*>(.*?)</li>#s', $block[2], $items );
        $rows = array();
        foreach ( $items[1] as $item ) {
            $text = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $item ) ) );
            if ( preg_match( '/^(~?\d{1,2}[:.]\d{2}(?:\s*[–-]\s*\d{1,2}[:.]\d{2})?)\s+(.+)$/u', $text, $m ) ) {
                $rows[] = array( $m[1], $m[2] );
            } elseif ( '' !== $text ) {
                $rows[] = array( '', $text );
            }
        }
        $days[] = array(
            'day'   => trim( wp_strip_all_tags( $block[1] ) ),
            'items' => $rows,
        );
    }

    return $days;
}

function rsm_build_race_booklet_html( $race_id ) {

    $post           = get_post( $race_id );
    $title          = get_the_title( $race_id );

    $distance       = get_post_meta( $race_id, '_rsm_race_distance', true );
    $elevation      = get_post_meta( $race_id, '_rsm_race_elevation', true );
    $route_url      = get_post_meta( $race_id, '_rsm_race_route_url', true );
    $race_date      = get_post_meta( $race_id, '_rsm_race_date', true );
    $start_time     = get_post_meta( $race_id, '_rsm_race_start_time', true );
    $start_loc      = get_post_meta( $race_id, '_rsm_race_start_location', true );
    $finish_loc     = get_post_meta( $race_id, '_rsm_race_finish_location', true );
    $cutoff_hours   = get_post_meta( $race_id, '_rsm_race_cutoff_hours', true );
    $aid_stations   = get_post_meta( $race_id, '_rsm_race_aid_stations', true );
    $static_map_id  = get_post_meta( $race_id, '_rsm_race_static_map_id', true );
    $elev_chart_id  = get_post_meta( $race_id, '_rsm_race_elev_chart_id', true );
    $event_id       = get_post_meta( $race_id, '_rsm_race_event_id', true );

    // Event-level data.
    $event_logo_src   = '';
    $event_schedule   = '';
    $event_contact    = '';
    $event_title      = '';
    $event_date_label = '';

    if ( $event_id ) {
        $event_logo_id = get_post_meta( $event_id, '_rsm_event_logo_id', true );
        if ( $event_logo_id ) {
            $event_logo_src = rsm_race_get_pdf_image_src_from_attachment( $event_logo_id );
        }

        $event_schedule   = get_post_meta( $event_id, '_rsm_event_schedule', true );
        $event_contact    = get_post_meta( $event_id, '_rsm_event_contact', true );
        $event_title      = get_the_title( $event_id );
        $event_date_label = get_post_meta( $event_id, '_rsm_event_display_date', true );
    }

    // Static map / elevation chart.
    $static_map_src = rsm_race_get_pdf_image_src_from_attachment( $static_map_id );
    $elev_chart_src = rsm_race_get_pdf_image_src_from_attachment( $elev_chart_id );

    // Date / time formatted.
    $race_date_formatted = '';
    if ( $race_date ) {
        $ts = strtotime( $race_date );
        if ( $ts ) {
            $race_date_formatted = date_i18n( 'l j F Y', $ts );
        }
    }

    $start_time_formatted = '';
    if ( $start_time ) {
        $ts = strtotime( $start_time );
        if ( $ts ) {
            $start_time_formatted = date_i18n( get_option( 'time_format' ), $ts );
        }
    }

    // Aid stations.
    $aid_rows = array();
    if ( ! empty( $aid_stations ) ) {
        $lines = preg_split( '/\r\n|\r|\n/', $aid_stations );
        foreach ( $lines as $line ) {
            $line = trim( $line );
            if ( '' === $line ) {
                continue;
            }
            $parts    = array_map( 'trim', explode( '|', $line ) );
            $station  = $parts[0] ?? '';
            $km       = $parts[1] ?? '';
            $d_plus   = $parts[2] ?? '';
            $d_minus  = $parts[3] ?? '';
            $cutoff   = $parts[4] ?? '';

            if ( '' === $station && '' === $km ) {
                continue;
            }

            $aid_rows[] = array(
                'station' => $station,
                'km'      => $km,
                'dplus'   => $d_plus,
                'dminus'  => $d_minus,
                'cutoff'  => $cutoff,
            );
        }
    }

    // Number of stations for the summary: a last row at the race distance
    // (the finish) is not counted.
    $station_count = count( $aid_rows );
    $distance_km   = function_exists( 'rsm_gpx_parse_km' ) ? rsm_gpx_parse_km( $distance ) : null;
    if ( $station_count && $distance_km && function_exists( 'rsm_gpx_parse_km' ) ) {
        $last_km = rsm_gpx_parse_km( $aid_rows[ $station_count - 1 ]['km'] );
        if ( null !== $last_km && $last_km >= $distance_km * 0.98 ) {
            --$station_count;
        }
    }

    $colors = rsm_booklet_colors();
    $accent = $colors['accent'];

    // When the race has a GPX file with elevation data, the booklet always
    // uses the profile drawn from it instead of the uploaded image, whatever
    // the race page checkbox says. Aid stations are marked on it by KM.
    $gpx_profile = array();
    if ( function_exists( 'rsm_race_gpx_profile_static' ) ) {
        $gpx_profile = rsm_race_gpx_profile_static(
            $race_id,
            $aid_rows,
            array(
                'line'   => $accent,
                'area'   => $colors['soft'],
                'marker' => $accent,
            )
        );
    }
    if ( $gpx_profile ) {
        $elev_chart_src = '';
    }

    $intro         = rsm_booklet_intro( $post );
    $schedule_days = rsm_booklet_schedule_days( $event_schedule );

    // Summary cards: only the values that are filled in.
    $cards = array();
    if ( '' !== trim( (string) $distance ) ) {
        $cards[] = array( $distance, __( 'Distance', 'race-series-manager' ) );
    }
    if ( '' !== trim( (string) $elevation ) ) {
        $cards[] = array( $elevation, __( 'Total ascent', 'race-series-manager' ) );
    }
    if ( '' !== trim( (string) $cutoff_hours ) ) {
        $cards[] = array( $cutoff_hours . ' ' . __( 'hours', 'race-series-manager' ), __( 'Cut-off', 'race-series-manager' ) );
    }
    if ( $station_count ) {
        $cards[] = array( (string) $station_count, __( 'Stations', 'race-series-manager' ) );
    }

    $places = array();
    if ( $start_loc ) {
        $places[] = array( __( 'Start point', 'race-series-manager' ), $start_loc );
    }
    if ( $finish_loc ) {
        $places[] = array( __( 'Finish point', 'race-series-manager' ), $finish_loc );
    }
    if ( $route_url ) {
        $places[] = array( __( 'Route / GPX', 'race-series-manager' ), $route_url );
    }

    $kicker = implode( ' · ', array_filter( array( $event_title, $event_date_label ) ) );
    $footer = implode( ' · ', array_filter( array( rsm_booklet_upper( $event_title ), $title ) ) );

    // Section numbers follow the sections that are shown.
    $section = 0;
    $heading = function ( $text ) use ( &$section ) {
        ++$section;
        return '<h2><span class="rsm-no">' . esc_html( sprintf( '%02d', $section ) ) . '</span>' . esc_html( rsm_booklet_upper( $text ) ) . '</h2>';
    };

    ob_start();
    ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?php echo esc_html( $title ); ?></title>
    <style>
        @page { margin: 14mm 14mm 16mm; }
        body { font-family: "DejaVu Sans", Helvetica, Arial, sans-serif; font-size: 9.5pt; color: #1b1b1b; line-height: 1.4; margin: 0; }
        p { margin: 0 0 2mm; }
        #rsm-footer { position: fixed; bottom: -10mm; left: 0; right: 0; font-size: 7pt; color: #777; }
        #rsm-footer .rsm-page { float: right; font-weight: bold; color: <?php echo esc_attr( $accent ); ?>; }
        #rsm-footer .rsm-page:after { content: counter(page); }
        .rsm-bar { height: 2.2mm; width: 30mm; background: <?php echo esc_attr( $accent ); ?>; margin-bottom: 4mm; }
        .rsm-logo { float: right; }
        .rsm-logo img { max-height: 16mm; max-width: 45mm; }
        .rsm-tag { font-size: 8pt; font-weight: bold; letter-spacing: .18em; color: <?php echo esc_attr( $accent ); ?>; }
        h1 { font-size: 34pt; font-weight: bold; line-height: 1; margin: 2mm 0 3mm; }
        .rsm-meta { font-size: 10.5pt; color: #444; margin-bottom: 5mm; }
        .rsm-meta b { color: #1b1b1b; }
        table.rsm-cards { width: 100%; border-collapse: separate; border-spacing: 2.5mm 0; margin: 0 -2.5mm 5mm; }
        table.rsm-cards td { border: 0.8pt solid #cfcfcf; border-top: 2.2pt solid <?php echo esc_attr( $accent ); ?>; padding: 2.5mm 3mm; vertical-align: top; }
        .rsm-big { font-size: 17pt; font-weight: bold; line-height: 1.1; }
        .rsm-lbl { font-size: 6.8pt; letter-spacing: .14em; color: #777; margin-top: 1mm; }
        table.rsm-intro { width: 100%; border-collapse: collapse; margin-bottom: 4mm; }
        table.rsm-intro td { vertical-align: top; }
        .rsm-lede { font-size: 10.5pt; line-height: 1.5; border-left: 2.2pt solid <?php echo esc_attr( $accent ); ?>; padding: 0 6mm 0 4mm; }
        .rsm-where { font-size: 8.5pt; }
        .rsm-where div { border-bottom: 0.5pt solid #ddd; padding: 1.5mm 0; }
        .rsm-where span { display: block; font-size: 6.8pt; letter-spacing: .14em; color: #777; }
        h2 { font-size: 13pt; letter-spacing: .04em; margin: 0 0 3mm; page-break-after: avoid; }
        h2 .rsm-no { color: <?php echo esc_attr( $accent ); ?>; margin-right: 2mm; }
        .rsm-sec { margin-top: 6mm; page-break-inside: avoid; }
        .rsm-new-page { page-break-before: always; margin-top: 0; }
        .rsm-img img { max-width: 100%; height: auto; }
        .rsm-legend { font-size: 7.5pt; color: #666; }
        table.rsm-aid { width: 100%; border-collapse: collapse; font-size: 8.5pt; }
        table.rsm-aid th { background: #1b1b1b; color: #fff; font-size: 7pt; letter-spacing: .12em; padding: 1.8mm 2mm; text-align: left; }
        table.rsm-aid td { padding: 1.6mm 2mm; border-bottom: 0.4pt solid #e2e2e2; }
        table.rsm-aid tr.rsm-alt td { background: <?php echo esc_attr( $colors['alt'] ); ?>; }
        table.rsm-aid .rsm-n { text-align: right; }
        .rsm-km { display: inline-block; min-width: 9mm; text-align: center; border: 0.8pt solid <?php echo esc_attr( $accent ); ?>; color: <?php echo esc_attr( $accent ); ?>; font-weight: bold; padding: 0.4mm 1mm; font-size: 8pt; }
        .rsm-co { display: inline-block; background: <?php echo esc_attr( $accent ); ?>; color: #fff; font-weight: bold; padding: 0.3mm 1.5mm; font-size: 7.5pt; }
        .rsm-day { page-break-inside: avoid; }
        .rsm-dayh { font-weight: bold; font-size: 9pt; letter-spacing: .08em; padding: 3mm 0 1mm; border-bottom: 1pt solid #1b1b1b; }
        table.rsm-tl { width: 100%; border-collapse: collapse; }
        table.rsm-tl td { padding: 1.2mm 2mm; vertical-align: top; font-size: 8.8pt; border-bottom: 0.4pt dotted #bbb; }
        table.rsm-tl td.rsm-t { width: 22mm; font-weight: bold; color: <?php echo esc_attr( $accent ); ?>; white-space: nowrap; }
        .rsm-text ul { margin: 0 0 2mm; padding-left: 5mm; }
        .rsm-text h3, .rsm-text h4 { font-size: 9.5pt; margin: 3mm 0 1mm; }
        .rsm-box { border: 0.8pt solid #cfcfcf; padding: 3mm 4mm; }
        .rsm-note { font-size: 7pt; color: #777; margin-top: 5mm; }
    </style>
</head>
<body>

    <div id="rsm-footer"><?php echo esc_html( $footer ); ?><span class="rsm-page"></span></div>

    <?php if ( $event_logo_src ) : ?>
        <div class="rsm-logo"><img src="<?php echo esc_attr( $event_logo_src ); ?>" alt=""></div>
    <?php endif; ?>
    <div class="rsm-bar"></div>
    <?php if ( $kicker ) : ?>
        <div class="rsm-tag"><?php echo esc_html( rsm_booklet_upper( $kicker ) ); ?></div>
    <?php endif; ?>
    <h1><?php echo esc_html( rsm_booklet_upper( $title ) ); ?></h1>
    <?php if ( $race_date_formatted || $start_time_formatted ) : ?>
        <div class="rsm-meta">
            <?php if ( $race_date_formatted ) : ?>
                <b><?php echo esc_html( $race_date_formatted ); ?></b>
            <?php endif; ?>
            <?php if ( $race_date_formatted && $start_time_formatted ) : ?>
                ·
            <?php endif; ?>
            <?php if ( $start_time_formatted ) : ?>
                <?php esc_html_e( 'Start time', 'race-series-manager' ); ?>: <b><?php echo esc_html( $start_time_formatted ); ?></b>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ( $cards ) : ?>
        <table class="rsm-cards"><tr>
            <?php foreach ( $cards as $card ) : ?>
                <td style="width:<?php echo esc_attr( floor( 100 / count( $cards ) ) ); ?>%">
                    <div class="rsm-big"><?php echo esc_html( $card[0] ); ?></div>
                    <div class="rsm-lbl"><?php echo esc_html( rsm_booklet_upper( $card[1] ) ); ?></div>
                </td>
            <?php endforeach; ?>
        </tr></table>
    <?php endif; ?>

    <?php if ( $intro || $places ) : ?>
        <table class="rsm-intro"><tr>
            <?php if ( $intro ) : ?>
                <td style="width:64%"><div class="rsm-lede"><?php echo esc_html( $intro ); ?></div></td>
            <?php endif; ?>
            <?php if ( $places ) : ?>
                <td class="rsm-where">
                    <?php foreach ( $places as $place ) : ?>
                        <div><span><?php echo esc_html( rsm_booklet_upper( $place[0] ) ); ?></span><b><?php echo esc_html( $place[1] ); ?></b></div>
                    <?php endforeach; ?>
                </td>
            <?php endif; ?>
        </tr></table>
    <?php endif; ?>

    <?php if ( $static_map_src ) : ?>
        <div class="rsm-sec" style="margin-top:2mm">
            <?php echo $heading( __( 'Route map', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <div class="rsm-img"><img src="<?php echo esc_attr( $static_map_src ); ?>" alt="" style="width:100%;"></div>
        </div>
    <?php endif; ?>

    <?php if ( $gpx_profile || $elev_chart_src ) : ?>
        <div class="rsm-sec rsm-new-page">
            <?php echo $heading( __( 'Elevation profile', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php if ( $gpx_profile ) : ?>
                <img src="data:image/svg+xml;base64,<?php echo esc_attr( base64_encode( $gpx_profile['svg'] ) ); ?>" alt="" style="width:100%;">
                <?php if ( ! empty( $gpx_profile['stations'] ) ) : ?>
                    <div class="rsm-legend">
                        <img src="data:image/svg+xml;base64,<?php echo esc_attr( base64_encode( '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 18 18">' . rsm_gpx_station_marker_svg( 9, 16, $accent ) . '</svg>' ) ); ?>" alt="" style="width:9px;height:9px;">
                        <?php esc_html_e( 'Station', 'race-series-manager' ); ?>
                    </div>
                <?php endif; ?>
            <?php else : ?>
                <div class="rsm-img"><img src="<?php echo esc_attr( $elev_chart_src ); ?>" alt=""></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ( ! empty( $aid_rows ) ) : ?>
        <div class="rsm-sec<?php echo ( $gpx_profile || $elev_chart_src ) ? '' : ' rsm-new-page'; ?>">
            <?php echo $heading( __( 'Cut-off times & aid stations', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <table class="rsm-aid">
                <thead>
                    <tr>
                        <th><?php echo esc_html( rsm_booklet_upper( __( 'KM', 'race-series-manager' ) ) ); ?></th>
                        <th><?php echo esc_html( rsm_booklet_upper( __( 'Station', 'race-series-manager' ) ) ); ?></th>
                        <th class="rsm-n"><?php echo esc_html( rsm_booklet_upper( __( 'D+', 'race-series-manager' ) ) ); ?></th>
                        <th class="rsm-n"><?php echo esc_html( rsm_booklet_upper( __( 'D-', 'race-series-manager' ) ) ); ?></th>
                        <th class="rsm-n"><?php echo esc_html( rsm_booklet_upper( __( 'Cut-off', 'race-series-manager' ) ) ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $aid_rows as $i => $row ) : ?>
                        <tr class="<?php echo $i % 2 ? 'rsm-alt' : ''; ?>">
                            <td><?php if ( '' !== $row['km'] ) : ?><span class="rsm-km"><?php echo esc_html( $row['km'] ); ?></span><?php endif; ?></td>
                            <td><b><?php echo esc_html( $row['station'] ); ?></b></td>
                            <td class="rsm-n"><?php echo esc_html( $row['dplus'] ); ?></td>
                            <td class="rsm-n"><?php echo esc_html( $row['dminus'] ); ?></td>
                            <td class="rsm-n"><?php if ( '' !== $row['cutoff'] ) : ?><span class="rsm-co"><?php echo esc_html( $row['cutoff'] ); ?></span><?php endif; ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ( ! empty( $event_schedule ) ) : ?>
        <div class="rsm-new-page">
            <?php echo $heading( __( 'Race schedule', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <?php if ( $schedule_days ) : ?>
                <?php foreach ( $schedule_days as $day ) : ?>
                    <div class="rsm-day">
                        <div class="rsm-dayh"><?php echo esc_html( rsm_booklet_upper( $day['day'] ) ); ?></div>
                        <table class="rsm-tl">
                            <?php foreach ( $day['items'] as $item ) : ?>
                                <tr><td class="rsm-t"><?php echo esc_html( $item[0] ); ?></td><td><?php echo esc_html( $item[1] ); ?></td></tr>
                            <?php endforeach; ?>
                        </table>
                    </div>
                <?php endforeach; ?>
            <?php else : ?>
                <div class="rsm-text"><?php echo wp_kses_post( wpautop( $event_schedule ) ); ?></div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ( ! empty( $event_contact ) ) : ?>
        <div class="rsm-sec<?php echo empty( $event_schedule ) ? ' rsm-new-page' : ''; ?>">
            <?php echo $heading( __( 'Contact details', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            <div class="rsm-box rsm-text"><?php echo wp_kses_post( wpautop( $event_contact ) ); ?></div>
        </div>
    <?php endif; ?>

    <p class="rsm-note">
        <?php esc_html_e( 'This booklet is automatically generated from the race information on the website. Always consult the official briefing for last-minute changes.', 'race-series-manager' ); ?>
    </p>

</body>
</html>
    <?php
    return ob_get_clean();
}
