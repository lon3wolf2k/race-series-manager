<?php
/*
Plugin Name: Race Series Manager
Description: Manage running and cycling events and races (road, trail, mountain, MTB and more): race pages with GPX map and elevation profile, aid stations and cut-offs, CSV results tables, PDF race booklets, countdowns and Polylang support.
Version: 1.43
Author: lon3wolf (lon3wolf2k@gmail.com)
Text Domain: race-series-manager
Domain Path: /languages
*/

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// -----------------------------------------------------------------------------
// Constants
// -----------------------------------------------------------------------------
if ( ! defined( 'RSM_PLUGIN_DIR' ) ) {
    define( 'RSM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
}
if ( ! defined( 'RSM_PLUGIN_URL' ) ) {
    define( 'RSM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
}
if ( ! defined( 'RSM_PLUGIN_VERSION' ) ) {
    define( 'RSM_PLUGIN_VERSION', '1.43' );
}

// -----------------------------------------------------------------------------
// Load textdomain
// -----------------------------------------------------------------------------
function rsm_load_textdomain() {
    load_plugin_textdomain(
        'race-series-manager',
        false,
        dirname( plugin_basename( __FILE__ ) ) . '/languages'
    );

    // Also load the translation bundled with the plugin. An older copy in
    // wp-content/languages/plugins/ (for example from Loco Translate) takes
    // precedence and may be missing newer strings, which then showed in English.
    // Strings missing there are now filled in from the bundled file.
    $locale = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
    load_textdomain( 'race-series-manager', RSM_PLUGIN_DIR . 'languages/race-series-manager-' . $locale . '.mo', $locale );
}
add_action( 'plugins_loaded', 'rsm_load_textdomain' );

// -----------------------------------------------------------------------------
// Includes
// -----------------------------------------------------------------------------
require_once RSM_PLUGIN_DIR . 'includes/helpers.php';
require_once RSM_PLUGIN_DIR . 'includes/post-types.php';
require_once RSM_PLUGIN_DIR . 'includes/race-status.php';
require_once RSM_PLUGIN_DIR . 'includes/structured-data.php';
require_once RSM_PLUGIN_DIR . 'includes/gpx-map.php';
require_once RSM_PLUGIN_DIR . 'includes/gpx-upload.php';
require_once RSM_PLUGIN_DIR . 'includes/admin-menu.php';
require_once RSM_PLUGIN_DIR . 'includes/admin-help.php';
require_once RSM_PLUGIN_DIR . 'includes/admin-columns.php';
require_once RSM_PLUGIN_DIR . 'includes/settings.php';
require_once RSM_PLUGIN_DIR . 'includes/data-transfer.php';
require_once RSM_PLUGIN_DIR . 'includes/import-chunked.php';
require_once RSM_PLUGIN_DIR . 'includes/reset-data.php';
require_once RSM_PLUGIN_DIR . 'includes/rest-api.php';
require_once RSM_PLUGIN_DIR . 'includes/app-api.php';
require_once RSM_PLUGIN_DIR . 'includes/offline-map.php';
require_once RSM_PLUGIN_DIR . 'includes/clone.php';
require_once RSM_PLUGIN_DIR . 'includes/meta-event.php';
require_once RSM_PLUGIN_DIR . 'includes/meta-race.php';
require_once RSM_PLUGIN_DIR . 'includes/meta-shortcodes.php';
require_once RSM_PLUGIN_DIR . 'includes/meta-results.php';      // αποτελέσματα (backend)
require_once RSM_PLUGIN_DIR . 'includes/results-table.php';
require_once RSM_PLUGIN_DIR . 'includes/results-frontend.php';  // αποτελέσματα (frontend)
require_once RSM_PLUGIN_DIR . 'includes/shortcodes.php';
require_once RSM_PLUGIN_DIR . 'includes/events-list.php';
require_once RSM_PLUGIN_DIR . 'includes/widgets.php';
require_once RSM_PLUGIN_DIR . 'includes/race-profiles.php';  // race profiles widget/shortcode
require_once RSM_PLUGIN_DIR . 'includes/pdf-booklet.php';
require_once RSM_PLUGIN_DIR . 'includes/polylang.php';
require_once RSM_PLUGIN_DIR . 'includes/flatsome-ux-builder.php'; // Flatsome UX Builder elements (only when the builder loads)

// -----------------------------------------------------------------------------
// Activation / deactivation: register rewrite rules so /events/ and /races/
// work right away without re-saving the Permalinks settings.
// -----------------------------------------------------------------------------
function rsm_activate() {
    rsm_register_post_types();
    flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'rsm_activate' );

function rsm_deactivate() {
    unregister_post_type( 'cmt_event' );
    unregister_post_type( 'cmt_race' );
    unregister_post_type( 'cmt_result' );
    flush_rewrite_rules();
}
register_deactivation_hook( __FILE__, 'rsm_deactivate' );

// -----------------------------------------------------------------------------
// Front-end assets
// -----------------------------------------------------------------------------
function rsm_register_frontend_assets() {
    wp_register_style( 'rsm-core', RSM_PLUGIN_URL . 'assets/css/rsm-core.css', array(), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-event', RSM_PLUGIN_URL . 'assets/css/rsm-event.css', array( 'rsm-core' ), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-showcase', RSM_PLUGIN_URL . 'assets/css/rsm-showcase.css', array( 'rsm-core' ), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-banner', RSM_PLUGIN_URL . 'assets/css/rsm-banner.css', array( 'rsm-core' ), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-features', RSM_PLUGIN_URL . 'assets/css/rsm-features.css', array( 'rsm-core' ), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-events-list', RSM_PLUGIN_URL . 'assets/css/rsm-events-list.css', array( 'rsm-core' ), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-lightbox-style', RSM_PLUGIN_URL . 'assets/css/rsm-lightbox.css', array(), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-theme-light', RSM_PLUGIN_URL . 'assets/css/rsm-theme-light.css', array(), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-theme-dark', RSM_PLUGIN_URL . 'assets/css/rsm-theme-dark.css', array(), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-theme-green', RSM_PLUGIN_URL . 'assets/css/rsm-theme-green.css', array(), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-theme-autumn', RSM_PLUGIN_URL . 'assets/css/rsm-theme-autumn.css', array(), RSM_PLUGIN_VERSION );
    wp_register_style( 'rsm-theme-summer', RSM_PLUGIN_URL . 'assets/css/rsm-theme-summer.css', array(), RSM_PLUGIN_VERSION );

    wp_register_script(
        'rsm-lightbox',
        RSM_PLUGIN_URL . 'assets/js/rsm-lightbox.js',
        array( 'jquery' ),
        RSM_PLUGIN_VERSION,
        true
    );

    wp_register_script(
        'rsm-countdown',
        RSM_PLUGIN_URL . 'assets/js/rsm-countdown.js',
        array(),
        RSM_PLUGIN_VERSION,
        true
    );

    wp_register_script(
        'rsm-race',
        RSM_PLUGIN_URL . 'assets/js/rsm-race.js',
        array(),
        RSM_PLUGIN_VERSION,
        true
    );

    wp_register_script(
        'rsm-results-picker',
        RSM_PLUGIN_URL . 'assets/js/rsm-results-picker.js',
        array(),
        RSM_PLUGIN_VERSION,
        true
    );
}
add_action( 'wp_enqueue_scripts', 'rsm_register_frontend_assets', 5 );

function rsm_enqueue_theme_style() {
    if ( ! function_exists( 'rsm_get_settings' ) ) {
        return;
    }

    $settings      = rsm_get_settings();
    $theme        = isset( $settings['theme'] ) ? $settings['theme'] : 'light';
    $allowed_theme = array( 'light', 'dark', 'green', 'autumn', 'summer' );

    if ( ! in_array( $theme, $allowed_theme, true ) ) {
        $theme = 'light';
    }

    wp_enqueue_style( 'rsm-theme-' . $theme );
}

function rsm_enqueue_style_bundle() {
    wp_enqueue_style( 'rsm-core' );
    wp_enqueue_style( 'rsm-event' );
    wp_enqueue_style( 'rsm-showcase' );
    wp_enqueue_style( 'rsm-banner' );
    wp_enqueue_style( 'rsm-features' );
    wp_enqueue_style( 'rsm-events-list' );
    wp_enqueue_style( 'rsm-lightbox-style' );
    rsm_enqueue_theme_style();
}

function rsm_enqueue_countdown_assets() {
    wp_enqueue_script( 'rsm-countdown' );

    wp_localize_script(
        'rsm-countdown',
        'rsmCountdown',
        array(
            'days'        => __( 'Days', 'race-series-manager' ),
            'hours'       => __( 'Hours', 'race-series-manager' ),
            'minutes'     => __( 'Minutes', 'race-series-manager' ),
            'live'        => __( 'Live now', 'race-series-manager' ),
            'unavailable' => __( 'Countdown unavailable', 'race-series-manager' ),
        )
    );
}

function rsm_enqueue_assets() {

    $widget_active = function_exists( 'is_active_widget' ) && (
        is_active_widget( false, false, 'rsm_race_showcase_widget', true ) ||
        is_active_widget( false, false, 'rsm_event_banner_widget', true )
    );

    if (
        $widget_active ||
        is_singular( 'cmt_race' ) ||
        is_singular( 'cmt_event' ) ||
        is_post_type_archive( 'cmt_race' ) ||
        is_post_type_archive( 'cmt_event' )
    ) {
        rsm_enqueue_style_bundle();

        wp_enqueue_script( 'rsm-lightbox' );

        wp_localize_script(
            'rsm-lightbox',
            'rsmLightbox',
            array(
                'i18nClose' => __( 'Close', 'race-series-manager' ),
                'i18nPrev'  => __( 'Previous', 'race-series-manager' ),
                'i18nNext'  => __( 'Next', 'race-series-manager' ),
            )
        );

        if ( $widget_active ) {
            rsm_enqueue_countdown_assets();
        }

        if ( is_singular( 'cmt_event' ) ) {
            rsm_enqueue_countdown_assets();
        }

        if ( is_singular( 'cmt_race' ) ) {
            wp_enqueue_script( 'rsm-race' );
        }
    }
}
add_action( 'wp_enqueue_scripts', 'rsm_enqueue_assets' );

function rsm_add_theme_body_class( $classes ) {
    $settings      = rsm_get_settings();
    $theme        = isset( $settings['theme'] ) ? $settings['theme'] : 'light';
    $allowed_theme = array( 'light', 'dark', 'green', 'autumn', 'summer' );

    if ( ! in_array( $theme, $allowed_theme, true ) ) {
        $theme = 'light';
    }

    $classes[] = 'rsm-theme-' . $theme;

    return $classes;
}
add_filter( 'body_class', 'rsm_add_theme_body_class' );

// -----------------------------------------------------------------------------
// Template loader για Event & Race & Archive Races
// -----------------------------------------------------------------------------
function rsm_template_loader( $template ) {

    // Single Race
    if ( is_singular( 'cmt_race' ) ) {
        $race_template = RSM_PLUGIN_DIR . 'templates/single-cmt_race.php';
        if ( file_exists( $race_template ) ) {
            return $race_template;
        }
    }

    // Single Event
    if ( is_singular( 'cmt_event' ) ) {
        $event_template = RSM_PLUGIN_DIR . 'templates/single-cmt_event.php';
        if ( file_exists( $event_template ) ) {
            return $event_template;
        }
    }

    // Events archive (/events/): event cards. A theme can still use its own
    // archive-cmt_event.php.
    if ( is_post_type_archive( 'cmt_event' ) && ! locate_template( array( 'archive-cmt_event.php' ) ) ) {
        $archive_template = RSM_PLUGIN_DIR . 'templates/archive-cmt_event.php';
        if ( file_exists( $archive_template ) ) {
            return $archive_template;
        }
    }

    return $template;
}
add_filter( 'template_include', 'rsm_template_loader' );
