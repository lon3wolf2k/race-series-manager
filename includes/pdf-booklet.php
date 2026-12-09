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
    $event_access     = '';
    $event_contact    = '';

    if ( $event_id ) {
        $event_logo_id = get_post_meta( $event_id, '_rsm_event_logo_id', true );
        if ( $event_logo_id ) {
            $event_logo_src = rsm_race_get_pdf_image_src_from_attachment( $event_logo_id );
        }

        $event_schedule = get_post_meta( $event_id, '_rsm_event_schedule', true );
        $event_access   = get_post_meta( $event_id, '_rsm_event_access', true );
        $event_contact  = get_post_meta( $event_id, '_rsm_event_contact', true );
    }

    // Static map / elevation chart.
    $static_map_src = rsm_race_get_pdf_image_src_from_attachment( $static_map_id );
    $elev_chart_src = rsm_race_get_pdf_image_src_from_attachment( $elev_chart_id );

    // When the race has a GPX file with elevation data, the booklet always
    // uses the profile drawn from it instead of the uploaded image, whatever
    // the race page checkbox says.
    $gpx_profile = array();
    if ( function_exists( 'rsm_race_gpx_profile_static' ) ) {
        $gpx_profile = rsm_race_gpx_profile_static( $race_id );
    }
    if ( $gpx_profile ) {
        $elev_chart_src = '';
    }

    // Date / time formatted.
    $race_date_formatted = '';
    if ( $race_date ) {
        $ts = strtotime( $race_date );
        if ( $ts ) {
            $race_date_formatted = date_i18n( 'd-m-Y', $ts );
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

    // When the race has a GPX file, the booklet draws the route map from it
    // (black and white, with numbered aid stations) instead of the uploaded
    // static map image.
    $gpx_route_map = array();
    if ( function_exists( 'rsm_race_gpx_route_map_static' ) ) {
        $gpx_route_map = rsm_race_gpx_route_map_static( $race_id, $aid_rows );
    }
    if ( $gpx_route_map ) {
        $static_map_src = '';
    }

    ob_start();
    ?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?php echo esc_html( $title ); ?></title>
    <style>
        body {
            font-family: "DejaVu Sans", Helvetica, Arial, sans-serif;
            font-size: 12px;
            color: #222;
            margin: 0;
            padding: 30px 40px;
        }
        h1 {
            font-size: 24px;
            margin: 0 0 4px;
        }
        h2 {
            font-size: 16px;
            margin: 20px 0 6px;
            text-transform: uppercase;
            letter-spacing: 0.12em;
        }
        p {
            margin: 0 0 8px;
        }
        .rsm-booklet-logo {
            text-align: center;
            margin-bottom: 10px;
        }
        .rsm-booklet-logo img {
            max-height: 60px;
            width: auto;
        }
        .rsm-booklet-header {
            text-align: center;
            margin-bottom: 16px;
        }
        .rsm-summary-grid {
            width: 100%;
            border: 1px solid #ccc;
            border-collapse: collapse;
            margin-bottom: 18px;
        }
        .rsm-summary-grid th,
        .rsm-summary-grid td {
            border: 1px solid #ccc;
            padding: 6px 8px;
            font-size: 11px;
        }
        .rsm-summary-grid th {
            background: #f2f2f2;
            text-align: left;
            text-transform: uppercase;
            letter-spacing: 0.08em;
        }
        .rsm-aid-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 11px;
        }
        .rsm-aid-table th,
        .rsm-aid-table td {
            border: 1px solid #ddd;
            padding: 5px 6px;
        }
        .rsm-aid-table th {
            background: #f2f2f2;
        }
        .rsm-booklet-image-block {
            margin: 12px 0 16px;
            text-align: center;
        }
        .rsm-booklet-map-legend {
            margin: 6px 0 0;
            font-size: 10px;
            text-align: left;
        }
        .rsm-booklet-gpx-stats {
            margin: 6px 0 0;
            font-size: 11px;
            font-weight: bold;
        }
        .rsm-booklet-image-block img {
            max-width: 100%;
            height: auto;
        }
        .rsm-section-text {
            margin-bottom: 14px;
        }
        .rsm-footnote {
            margin-top: 12px;
            font-size: 10px;
        }
        .rsm-contact {
            margin-top: 10px;
            font-size: 11px;
        }
    </style>
</head>
<body>

    <?php if ( $event_logo_src ) : ?>
        <div class="rsm-booklet-logo">
            <img src="<?php echo esc_attr( $event_logo_src ); ?>" alt="">
        </div>
    <?php endif; ?>

    <div class="rsm-booklet-header">
        <h1><?php echo esc_html( $title ); ?></h1>
        <?php if ( $race_date_formatted || $start_time_formatted ) : ?>
            <p>
                <?php
                if ( $race_date_formatted ) {
                    echo esc_html( $race_date_formatted );
                }
                if ( $race_date_formatted && $start_time_formatted ) {
                    echo ' · ';
                }
                if ( $start_time_formatted ) {
                    echo esc_html( $start_time_formatted );
                }
                ?>
            </p>
        <?php endif; ?>
    </div>

    <table class="rsm-summary-grid">
        <tr>
            <th><?php esc_html_e( 'Distance', 'race-series-manager' ); ?></th>
            <td><?php echo esc_html( $distance ); ?></td>
            <th><?php esc_html_e( 'Total ascent', 'race-series-manager' ); ?></th>
            <td><?php echo esc_html( $elevation ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Start point', 'race-series-manager' ); ?></th>
            <td><?php echo esc_html( $start_loc ); ?></td>
            <th><?php esc_html_e( 'Finish point', 'race-series-manager' ); ?></th>
            <td><?php echo esc_html( $finish_loc ); ?></td>
        </tr>
        <tr>
            <th><?php esc_html_e( 'Cut-off', 'race-series-manager' ); ?></th>
            <td colspan="3"><?php echo $cutoff_hours ? esc_html( $cutoff_hours ) . ' ' . esc_html__( 'hours', 'race-series-manager' ) : ''; ?></td>
        </tr>
        <?php if ( $route_url ) : ?>
        <tr>
            <th><?php esc_html_e( 'Route / GPX', 'race-series-manager' ); ?></th>
            <td colspan="3"><?php echo esc_html( $route_url ); ?></td>
        </tr>
        <?php endif; ?>
    </table>

    <?php if ( $static_map_src ) : ?>
        <h2><?php esc_html_e( 'Route map', 'race-series-manager' ); ?></h2>
        <div class="rsm-booklet-image-block">
            <img src="<?php echo esc_attr( $static_map_src ); ?>" alt="">
        </div>
    <?php endif; ?>

    <?php if ( $gpx_route_map ) : ?>
        <h2><?php esc_html_e( 'Route map', 'race-series-manager' ); ?></h2>
        <div class="rsm-booklet-image-block">
            <img src="data:image/svg+xml;base64,<?php echo esc_attr( base64_encode( $gpx_route_map['svg'] ) ); ?>" alt="" style="width:<?php echo esc_attr( round( min( 100, $gpx_route_map['width'] / 8 ) ) ); ?>%;">
            <?php if ( ! empty( $gpx_route_map['legend'] ) ) : ?>
                <p class="rsm-booklet-map-legend"><?php echo esc_html( implode( '   ·   ', $gpx_route_map['legend'] ) ); ?></p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ( $gpx_profile ) : ?>
        <h2><?php esc_html_e( 'Elevation profile', 'race-series-manager' ); ?></h2>
        <div class="rsm-booklet-image-block">
            <img src="data:image/svg+xml;base64,<?php echo esc_attr( base64_encode( $gpx_profile['svg'] ) ); ?>" alt="" style="width:100%;">
            <p class="rsm-booklet-gpx-stats"><?php echo esc_html( $gpx_profile['stats'] ); ?></p>
        </div>
    <?php endif; ?>

    <?php if ( $elev_chart_src ) : ?>
        <h2><?php esc_html_e( 'Elevation profile', 'race-series-manager' ); ?></h2>
        <div class="rsm-booklet-image-block">
            <img src="<?php echo esc_attr( $elev_chart_src ); ?>" alt="">
        </div>
    <?php endif; ?>

    <?php if ( ! empty( $aid_rows ) ) : ?>
        <h2><?php esc_html_e( 'Cut-off times & aid stations', 'race-series-manager' ); ?></h2>
        <table class="rsm-aid-table">
            <thead>
                <tr>
                    <th><?php esc_html_e( 'Station', 'race-series-manager' ); ?></th>
                    <th><?php esc_html_e( 'KM', 'race-series-manager' ); ?></th>
                    <th><?php esc_html_e( 'D+', 'race-series-manager' ); ?></th>
                    <th><?php esc_html_e( 'D-', 'race-series-manager' ); ?></th>
                    <th><?php esc_html_e( 'Cut-off', 'race-series-manager' ); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ( $aid_rows as $row ) : ?>
                    <tr>
                        <td><?php echo esc_html( $row['station'] ); ?></td>
                        <td><?php echo esc_html( $row['km'] ); ?></td>
                        <td><?php echo esc_html( $row['dplus'] ); ?></td>
                        <td><?php echo esc_html( $row['dminus'] ); ?></td>
                        <td><?php echo esc_html( $row['cutoff'] ); ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <?php if ( ! empty( $event_schedule ) ) : ?>
        <h2><?php esc_html_e( 'Race schedule', 'race-series-manager' ); ?></h2>
        <div class="rsm-section-text">
            <?php echo wp_kses_post( wpautop( $event_schedule ) ); ?>
        </div>
    <?php endif; ?>

    <?php if ( ! empty( $event_access ) ) : ?>
        <h2><?php esc_html_e( 'Race access', 'race-series-manager' ); ?></h2>
        <div class="rsm-section-text">
            <?php echo wp_kses_post( wpautop( $event_access ) ); ?>
        </div>
    <?php endif; ?>

    <?php if ( ! empty( $event_contact ) ) : ?>
        <h2><?php esc_html_e( 'Contact details', 'race-series-manager' ); ?></h2>
        <div class="rsm-contact">
            <?php echo wp_kses_post( wpautop( $event_contact ) ); ?>
        </div>
    <?php endif; ?>

    <p class="rsm-footnote">
        <?php esc_html_e( 'This booklet is automatically generated from the race information on the website. Always consult the official briefing for last-minute changes.', 'race-series-manager' ); ?>
    </p>

</body>
</html>
    <?php
    return ob_get_clean();
}
