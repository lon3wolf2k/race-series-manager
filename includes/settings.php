<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Default plugin settings.
 */
function rsm_get_settings_defaults() {
    return array(
        'overview_registration_label' => 'Registration',
        'overview_participants_label' => 'Participants',
        'overview_live_label'         => 'Live',
        'overview_results_label'      => 'Results',
        'overview_gallery_label'      => 'Gallery',
        'overview_show_excerpt'       => 1,
        'overview_action_new_tab'     => 1,
        'results_year_picker'         => 1,
        'sidebar_upcoming_events'     => 1,
        'event_tabs'                  => 1,
        'sidebar_upcoming_label'      => 'Upcoming events',
        'banner_show_gallery'         => 0,
        'banner_other_events'         => 1,
        'banner_other_events_label'   => 'Other events',
        'race_ordering'               => 'post_id',
        'race_showcase_aspect_ratio'  => '4:3',
        'theme'                       => 'light',
        'rest_api_events'             => 1,
        'rest_api_races'              => 1,
        'rest_api_gpx'                => 1,
        'rest_api_results'            => 0,
        'embed_extra_hosts'           => '',
        'app_sos_enabled'             => 1,
        'app_sos_112'                 => 1,
        'app_emergency_phone'         => '',
        'app_emergency_name'          => '',
    );
}

/**
 * Normalize a newline/comma separated list of hostnames.
 *
 * Accepts bare hosts or full URLs, drops schemes, paths, ports and a leading
 * "*." wildcard (subdomains of every allowed host are permitted anyway), and
 * discards anything that is not a plausible hostname.
 *
 * @param string|array $raw Raw input.
 * @return string[] Unique, lower-case hostnames.
 */
function rsm_parse_embed_host_list( $raw ) {
    if ( is_array( $raw ) ) {
        $raw = implode( "\n", $raw );
    }

    $items = preg_split( '/[\s,]+/', strtolower( (string) $raw ) );
    $hosts = array();

    foreach ( $items as $item ) {
        $item = trim( $item );
        if ( '' === $item ) {
            continue;
        }

        if ( false !== strpos( $item, '//' ) ) {
            $parsed = wp_parse_url( 0 === strpos( $item, '//' ) ? 'https:' . $item : $item );
            $item   = isset( $parsed['host'] ) ? $parsed['host'] : '';
        } else {
            $item = preg_replace( '#[/:?].*$#', '', $item );
        }

        $item = preg_replace( '/^\*\./', '', $item );
        $item = trim( $item, '.' );

        // Require at least one dot so a bare TLD such as "com" cannot be added.
        if ( ! preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9-]{2,63}$/', $item ) ) {
            continue;
        }

        $hosts[ $item ] = true;
    }

    return array_keys( $hosts );
}

/**
 * Render a textarea listing extra embed hosts (one per line).
 */
function rsm_render_embed_hosts_setting_field() {
    $settings = rsm_get_settings();
    $value    = implode( "\n", rsm_parse_embed_host_list( $settings['embed_extra_hosts'] ) );
    ?>
    <textarea name="rsm_settings[embed_extra_hosts]"
              id="rsm_settings_embed_extra_hosts"
              rows="5"
              class="large-text code"
              placeholder="maps.example.com"><?php echo esc_textarea( $value ); ?></textarea>
    <p class="description">
        <?php esc_html_e( 'One hostname per line, e.g. www.komoot.com. Subdomains are allowed automatically. Only https iframes from these hosts or the built-in list are kept in race map and video embeds.', 'race-series-manager' ); ?>
    </p>
    <p class="description">
        <?php
        printf(
            /* translators: %s: comma separated list of hostnames */
            esc_html__( 'Always allowed: %s', 'race-series-manager' ),
            '<code>' . esc_html( implode( ', ', rsm_race_get_default_embed_hosts() ) ) . '</code>'
        );
        ?>
    </p>
    <?php
}

/**
 * Return a translated label for a settings field.
 *
 * @param array  $settings Settings array.
 * @param string $key      Settings key.
 * @param string $default  Default (English) label.
 *
 * @return string
 */
function rsm_get_setting_label( $settings, $key, $default ) {
    $label = isset( $settings[ $key ] ) ? $settings[ $key ] : '';

    if ( '' === $label ) {
        $label = $default;
    }

    return translate( $label, 'race-series-manager' );
}

/**
 * Retrieve settings merged with defaults.
 */
/**
 * target/rel attributes for the event action buttons (registration,
 * participants, live, results, gallery), following the
 * "Open action links in new tab" setting. Empty when the setting is off.
 *
 * @param array|null $settings Plugin settings, or null to read them.
 *
 * @return string Fixed attribute string, safe to echo.
 */
function rsm_action_link_target_attr( $settings = null ) {
    if ( ! is_array( $settings ) ) {
        $settings = rsm_get_settings();
    }

    return empty( $settings['overview_action_new_tab'] ) ? '' : ' target="_blank" rel="noopener"';
}

function rsm_get_settings() {
    $saved    = get_option( 'rsm_settings', array() );
    $defaults = rsm_get_settings_defaults();

    if ( ! is_array( $saved ) ) {
        $saved = array();
    }

    return wp_parse_args( $saved, $defaults );
}

/**
 * Sanitize settings before saving.
 */
function rsm_sanitize_settings( $input ) {
    $output   = array();
    $defaults = rsm_get_settings_defaults();

    $allowed_ordering = array( 'post_id', 'menu_order', 'distance_desc', 'distance_asc' );
    $allowed_themes   = array( 'light', 'dark', 'green', 'autumn', 'summer' );

    $output['overview_registration_label'] = isset( $input['overview_registration_label'] )
        ? sanitize_text_field( $input['overview_registration_label'] )
        : $defaults['overview_registration_label'];

    $output['overview_participants_label'] = isset( $input['overview_participants_label'] )
        ? sanitize_text_field( $input['overview_participants_label'] )
        : $defaults['overview_participants_label'];

    $output['overview_live_label'] = isset( $input['overview_live_label'] )
        ? sanitize_text_field( $input['overview_live_label'] )
        : $defaults['overview_live_label'];

    $output['overview_results_label'] = isset( $input['overview_results_label'] )
        ? sanitize_text_field( $input['overview_results_label'] )
        : $defaults['overview_results_label'];

    $output['overview_gallery_label'] = isset( $input['overview_gallery_label'] )
        ? sanitize_text_field( $input['overview_gallery_label'] )
        : $defaults['overview_gallery_label'];

    $output['overview_show_excerpt'] = empty( $input['overview_show_excerpt'] ) ? 0 : 1;

    $output['overview_action_new_tab'] = empty( $input['overview_action_new_tab'] ) ? 0 : 1;

    $output['results_year_picker'] = empty( $input['results_year_picker'] ) ? 0 : 1;

    $output['sidebar_upcoming_events'] = empty( $input['sidebar_upcoming_events'] ) ? 0 : 1;

    $output['event_tabs'] = empty( $input['event_tabs'] ) ? 0 : 1;

    $output['sidebar_upcoming_label'] = isset( $input['sidebar_upcoming_label'] )
        ? sanitize_text_field( $input['sidebar_upcoming_label'] )
        : $defaults['sidebar_upcoming_label'];

    $output['banner_show_gallery'] = empty( $input['banner_show_gallery'] ) ? 0 : 1;

    $output['banner_other_events'] = empty( $input['banner_other_events'] ) ? 0 : 1;

    $output['banner_other_events_label'] = isset( $input['banner_other_events_label'] )
        ? sanitize_text_field( $input['banner_other_events_label'] )
        : $defaults['banner_other_events_label'];

    $output['race_ordering'] = ( isset( $input['race_ordering'] ) && in_array( $input['race_ordering'], $allowed_ordering, true ) )
        ? $input['race_ordering']
        : $defaults['race_ordering'];

    $allowed_ratios = array( '4:3', '1:1', '16:9' );
    $output['race_showcase_aspect_ratio'] = ( isset( $input['race_showcase_aspect_ratio'] ) && in_array( $input['race_showcase_aspect_ratio'], $allowed_ratios, true ) )
        ? $input['race_showcase_aspect_ratio']
        : $defaults['race_showcase_aspect_ratio'];

    $output['theme'] = ( isset( $input['theme'] ) && in_array( $input['theme'], $allowed_themes, true ) )
        ? $input['theme']
        : $defaults['theme'];

    $output['rest_api_events']  = empty( $input['rest_api_events'] ) ? 0 : 1;
    $output['rest_api_races']   = empty( $input['rest_api_races'] ) ? 0 : 1;
    // The settings form always sends this key (a hidden 0 before the
    // checkbox), so a missing key means an older settings file: keep it on.
    $output['rest_api_gpx']     = ( ! isset( $input['rest_api_gpx'] ) || ! empty( $input['rest_api_gpx'] ) ) ? 1 : 0;
    $output['rest_api_results'] = empty( $input['rest_api_results'] ) ? 0 : 1;

    $output['embed_extra_hosts'] = isset( $input['embed_extra_hosts'] )
        ? implode( "\n", rsm_parse_embed_host_list( $input['embed_extra_hosts'] ) )
        : $defaults['embed_extra_hosts'];

    // The form always sends this key (hidden 0 before the checkbox); a
    // missing key means an older settings file: keep the button on.
    $output['app_sos_enabled'] = ( ! isset( $input['app_sos_enabled'] ) || ! empty( $input['app_sos_enabled'] ) ) ? 1 : 0;

    $output['app_sos_112']     = ( ! isset( $input['app_sos_112'] ) || ! empty( $input['app_sos_112'] ) ) ? 1 : 0;

    $output['app_emergency_phone'] = isset( $input['app_emergency_phone'] )
        ? rsm_sanitize_phone( $input['app_emergency_phone'] )
        : $defaults['app_emergency_phone'];
    $output['app_emergency_name']  = isset( $input['app_emergency_name'] )
        ? mb_substr( sanitize_text_field( $input['app_emergency_name'] ), 0, 80 )
        : $defaults['app_emergency_name'];

    return $output;
}

/**
 * Map race ordering setting to WP_Query arguments.
 *
 * @param array $settings Settings array.
 *
 * @return array
 */
function rsm_get_race_ordering_args( $settings ) {
    $ordering = isset( $settings['race_ordering'] ) ? $settings['race_ordering'] : 'post_id';

    switch ( $ordering ) {
        case 'menu_order':
            return array(
                'orderby' => 'menu_order title',
                'order'   => 'ASC',
            );
        case 'distance_desc':
            return array(
                'orderby'  => 'meta_value_num',
                'order'    => 'DESC',
                'meta_key' => '_rsm_race_distance',
            );
        case 'distance_asc':
            return array(
                'orderby'  => 'meta_value_num',
                'order'    => 'ASC',
                'meta_key' => '_rsm_race_distance',
            );
        case 'post_id':
        default:
            return array(
                'orderby' => 'ID',
                'order'   => 'ASC',
            );
    }
}

/**
 * Register translatable strings with Polylang.
 */
function rsm_register_polylang_strings() {
    if ( ! function_exists( 'pll_register_string' ) ) {
        return;
    }

    $settings = rsm_get_settings();

    $labels = array(
        'overview_registration_label' => array(
            'name'    => __( 'Registration button label', 'race-series-manager' ),
            'default' => 'Registration',
        ),
        'overview_participants_label' => array(
            'name'    => __( 'Participants button label', 'race-series-manager' ),
            'default' => 'Participants',
        ),
        'overview_live_label'         => array(
            'name'    => __( 'Live button label', 'race-series-manager' ),
            'default' => 'Live',
        ),
        'overview_results_label'      => array(
            'name'    => __( 'Results button label', 'race-series-manager' ),
            'default' => 'Results',
        ),
        'overview_gallery_label'      => array(
            'name'    => __( 'Gallery button label', 'race-series-manager' ),
            'default' => 'Gallery',
        ),
        'sidebar_upcoming_label'      => array(
            'name'    => __( 'Upcoming events box heading', 'race-series-manager' ),
            'default' => 'Upcoming events',
        ),
        'banner_other_events_label'   => array(
            'name'    => __( 'Banner other events heading', 'race-series-manager' ),
            'default' => 'Other events',
        ),
    );

    foreach ( $labels as $key => $meta ) {
        $value = isset( $settings[ $key ] ) ? $settings[ $key ] : $meta['default'];

        pll_register_string( $meta['name'], $meta['default'], 'Race Series Manager' );
        pll_register_string( $meta['name'], $value, 'Race Series Manager' );
    }
}
add_action( 'init', 'rsm_register_polylang_strings' );

/**
 * Register plugin settings.
 */
function rsm_register_settings() {
    register_setting(
        'rsm_settings',
        'rsm_settings',
        array(
            'type'              => 'array',
            'sanitize_callback' => 'rsm_sanitize_settings',
            'default'           => rsm_get_settings_defaults(),
        )
    );

    add_settings_section(
        'rsm_overview_settings',
        esc_html__( 'Event overview shortcode', 'race-series-manager' ),
        function() {
            echo '<p>' . esc_html__( 'Configure how the event overview shortcode renders its buttons and description.', 'race-series-manager' ) . '</p>';
        },
        'rsm-settings'
    );

    add_settings_field(
        'overview_registration_label',
        esc_html__( 'Registration button label', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'        => 'overview_registration_label',
            'placeholder' => esc_html__( 'Registration', 'race-series-manager' ),
            'default'     => 'Registration',
        )
    );

    add_settings_field(
        'overview_participants_label',
        esc_html__( 'Participants button label', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'        => 'overview_participants_label',
            'placeholder' => esc_html__( 'Participants', 'race-series-manager' ),
            'default'     => 'Participants',
        )
    );

    add_settings_field(
        'overview_live_label',
        esc_html__( 'Live button label', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'        => 'overview_live_label',
            'placeholder' => esc_html__( 'Live', 'race-series-manager' ),
            'default'     => 'Live',
        )
    );

    add_settings_field(
        'overview_results_label',
        esc_html__( 'Results button label', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'        => 'overview_results_label',
            'placeholder' => esc_html__( 'Results', 'race-series-manager' ),
            'default'     => 'Results',
        )
    );

    add_settings_field(
        'overview_gallery_label',
        esc_html__( 'Gallery button label', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'        => 'overview_gallery_label',
            'placeholder' => esc_html__( 'Gallery', 'race-series-manager' ),
            'default'     => 'Gallery',
        )
    );

    add_settings_field(
        'overview_show_excerpt',
        esc_html__( 'Show event excerpt above table', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'        => 'overview_show_excerpt',
            'description' => esc_html__( 'Display the event excerpt when present to introduce the race list.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'overview_action_new_tab',
        esc_html__( 'Open action links in new tab', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'        => 'overview_action_new_tab',
            'description' => esc_html__( 'Open the event action buttons (registration, participants, live, results, gallery) in a new tab, on event and race pages, [rsm_event_overview], the event banner and the events page. Unchecked: they open in the same tab.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'results_year_picker',
        esc_html__( 'Results year dropdown', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'        => 'results_year_picker',
            'description' => esc_html__( 'Instead of the Results button, show a dropdown with the years that have results and a button beside it. The button follows the chosen year: "Open results page" when that year has a CSV results table (or an external results link), "Open results PDF" when it only has a PDF. Shown on event and race pages, [rsm_event_overview] and the event banner. Unchecked: the Results button opens the list of all years.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'race_ordering',
        esc_html__( 'Race ordering for events', 'race-series-manager' ),
        'rsm_render_select_setting_field',
        'rsm-settings',
        'rsm_overview_settings',
        array(
            'name'    => 'race_ordering',
            'options' => array(
                'post_id'       => esc_html__( 'By post ID (oldest first)', 'race-series-manager' ),
                'menu_order'    => esc_html__( 'By order field (manual order)', 'race-series-manager' ),
                'distance_desc' => esc_html__( 'By distance (longest first)', 'race-series-manager' ),
                'distance_asc'  => esc_html__( 'By distance (shortest first)', 'race-series-manager' ),
            ),
        )
    );

    add_settings_section(
        'rsm_showcase_settings',
        esc_html__( 'Race showcase', 'race-series-manager' ),
        function() {
            echo '<p>' . esc_html__( 'Control how the race showcase widget renders its thumbnail images.', 'race-series-manager' ) . '</p>';
        },
        'rsm-settings'
    );

    add_settings_field(
        'race_showcase_aspect_ratio',
        esc_html__( 'Thumbnail aspect ratio', 'race-series-manager' ),
        'rsm_render_select_setting_field',
        'rsm-settings',
        'rsm_showcase_settings',
        array(
            'name'    => 'race_showcase_aspect_ratio',
            'options' => array(
                '4:3'  => esc_html__( '4:3 (default)', 'race-series-manager' ),
                '1:1'  => esc_html__( '1:1', 'race-series-manager' ),
                '16:9' => esc_html__( '16:9', 'race-series-manager' ),
            ),
        )
    );

    add_settings_section(
        'rsm_display_settings',
        esc_html__( 'Display options', 'race-series-manager' ),
        function() {
            echo '<p>' . esc_html__( 'Choose the color theme of the plugin elements and what the event and race sidebars show.', 'race-series-manager' ) . '</p>';
        },
        'rsm-settings'
    );

    add_settings_field(
        'theme',
        esc_html__( 'Plugin theme', 'race-series-manager' ),
        'rsm_render_select_setting_field',
        'rsm-settings',
        'rsm_display_settings',
        array(
            'name'    => 'theme',
            'options' => array(
                'light'  => esc_html__( 'Light', 'race-series-manager' ),
                'dark'   => esc_html__( 'Dark', 'race-series-manager' ),
                'green'  => esc_html__( 'Green', 'race-series-manager' ),
                'autumn' => esc_html__( 'Autumn', 'race-series-manager' ),
                'summer' => esc_html__( 'Summer', 'race-series-manager' ),
            ),
        )
    );

    add_settings_field(
        'event_tabs',
        esc_html__( 'Show event information as tabs', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_display_settings',
        array(
            'name'        => 'event_tabs',
            'description' => esc_html__( 'On event pages, show the information sections (info, race announcement, rules, schedule, access, travel) one at a time, chosen with the tab buttons. Unchecked: all sections are shown one below the other and the buttons scroll to them.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'sidebar_upcoming_events',
        esc_html__( 'Show upcoming events in sidebar', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_display_settings',
        array(
            'name'        => 'sidebar_upcoming_events',
            'description' => esc_html__( 'Show a box with the next upcoming events (title and date) in the sidebar of event and race pages, below the summary. The event being viewed is left out and the box is hidden when there are no other upcoming events.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'sidebar_upcoming_label',
        esc_html__( 'Upcoming events box heading', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_display_settings',
        array(
            'name'        => 'sidebar_upcoming_label',
            'placeholder' => esc_html__( 'Upcoming events', 'race-series-manager' ),
            'default'     => 'Upcoming events',
        )
    );

    add_settings_field(
        'banner_show_gallery',
        esc_html__( 'Show Gallery button on the event banner', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_display_settings',
        array(
            'name'        => 'banner_show_gallery',
            'description' => esc_html__( 'Unchecked: the countdown banner leaves out the Gallery button. The button still shows on event pages, race pages and the events list.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'banner_other_events',
        esc_html__( 'Show other events on the event banner', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_display_settings',
        array(
            'name'        => 'banner_other_events',
            'description' => esc_html__( 'Below the banner buttons, show a button with the title and date of each other published event. They follow the Order field of the events (Event attributes box, lowest first), then the date.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'banner_other_events_label',
        esc_html__( 'Banner other events heading', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_display_settings',
        array(
            'name'        => 'banner_other_events_label',
            'placeholder' => esc_html__( 'Other events', 'race-series-manager' ),
            'default'     => 'Other events',
        )
    );

    add_settings_section(
        'rsm_rest_api_settings',
        esc_html__( 'REST API', 'race-series-manager' ),
        function() {
            echo '<p>' . esc_html__( 'Control which post types and fields are exposed over the WordPress REST API.', 'race-series-manager' ) . '</p>';
        },
        'rsm-settings'
    );

    add_settings_field(
        'rest_api_events',
        esc_html__( 'Expose Events in REST', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_rest_api_settings',
        array(
            'name'        => 'rest_api_events',
            'description' => esc_html__( 'Enable REST API access for Events and their meta fields.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'rest_api_races',
        esc_html__( 'Expose Races in REST', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_rest_api_settings',
        array(
            'name'        => 'rest_api_races',
            'description' => esc_html__( 'Enable REST API access for Races and their meta fields.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'rest_api_gpx',
        esc_html__( 'Expose GPX routes in REST', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_rest_api_settings',
        array(
            'name'        => 'rest_api_gpx',
            'send_off'    => true,
            'description' => esc_html__( 'Include each race’s GPX file (gpx_file_url, _rsm_race_gpx_file_id) and the GPX / route download URL in the Races REST data, for the mobile app. Needs “Expose Races in REST”. The GPX file itself stays a public file in the Media Library, and the download button on the race page is not affected.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'rest_api_results',
        esc_html__( 'Expose Results in REST', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_rest_api_settings',
        array(
            'name'        => 'rest_api_results',
            'description' => esc_html__( 'Allow Results custom post type to appear in the REST API.', 'race-series-manager' ),
        )
    );

    add_settings_section(
        'rsm_embed_settings',
        esc_html__( 'Map & video embeds', 'race-series-manager' ),
        function() {
            echo '<p>' . esc_html__( 'Race map and video embed codes may only load iframes from trusted hosts. Embeds from any other site are removed when the race is saved and when the page is shown.', 'race-series-manager' ) . '</p>';
        },
        'rsm-settings'
    );

    add_settings_field(
        'embed_extra_hosts',
        esc_html__( 'Additional allowed hosts', 'race-series-manager' ),
        'rsm_render_embed_hosts_setting_field',
        'rsm-settings',
        'rsm_embed_settings'
    );

    add_settings_section(
        'rsm_app_settings',
        esc_html__( 'Mobile app', 'race-series-manager' ),
        function() {
            echo '<p>' . esc_html__( 'The SOS button of the mobile app offers to call this number or send it the runner\'s location. Leave it empty to hide those options.', 'race-series-manager' ) . '</p>';
        },
        'rsm-settings'
    );

    add_settings_field(
        'app_sos_enabled',
        esc_html__( 'SOS button', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_app_settings',
        array(
            'name'        => 'app_sos_enabled',
            'send_off'    => true,
            'description' => esc_html__( 'Show the SOS button in the app. Turn it off on days without a race so it is not pressed by mistake. Phones pick up the change at their next sync.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'app_sos_112',
        esc_html__( '112 on the SOS screen', 'race-series-manager' ),
        'rsm_render_checkbox_setting_field',
        'rsm-settings',
        'rsm_app_settings',
        array(
            'name'        => 'app_sos_112',
            'send_off'    => true,
            'description' => esc_html__( 'Offer to call or text 112 on the SOS screen, below the organizer. The runner\'s coordinates and the share button are always shown.', 'race-series-manager' ),
        )
    );

    add_settings_field(
        'app_emergency_phone',
        esc_html__( 'Organizer emergency phone', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_app_settings',
        array(
            'name'        => 'app_emergency_phone',
            'placeholder' => '+30 69...',
        )
    );

    add_settings_field(
        'app_emergency_name',
        esc_html__( 'Name shown with the phone', 'race-series-manager' ),
        'rsm_render_text_setting_field',
        'rsm-settings',
        'rsm_app_settings',
        array(
            'name'        => 'app_emergency_name',
            'placeholder' => esc_html__( 'Race organizer', 'race-series-manager' ),
        )
    );
}
add_action( 'admin_init', 'rsm_register_settings' );

/**
 * Keep only the characters a phone number needs: digits, a leading + and spaces.
 *
 * @param string $raw Raw input.
 * @return string
 */
function rsm_sanitize_phone( $raw ) {
    $raw   = trim( (string) $raw );
    $plus  = ( '' !== $raw && '+' === $raw[0] ) ? '+' : '';
    $phone = preg_replace( '/[^0-9 ]/', '', $raw );
    $phone = trim( preg_replace( '/\s+/', ' ', $phone ) );

    return '' === $phone ? '' : substr( $plus . $phone, 0, 30 );
}

/**
 * Render text input field for settings.
 */
function rsm_render_text_setting_field( $args ) {
    $settings = rsm_get_settings();
    $name     = isset( $args['name'] ) ? $args['name'] : '';
    $default  = isset( $args['default'] ) ? $args['default'] : '';

    if ( ! $name ) {
        return;
    }

    $value       = rsm_get_setting_label( $settings, $name, $default );
    $placeholder = isset( $args['placeholder'] ) ? $args['placeholder'] : '';
    ?>
    <input type="text"
           class="regular-text"
           name="rsm_settings[<?php echo esc_attr( $name ); ?>]"
           id="rsm_settings_<?php echo esc_attr( $name ); ?>"
           value="<?php echo esc_attr( $value ); ?>"
           placeholder="<?php echo esc_attr( $placeholder ); ?>" />
    <?php
}

/**
 * Render checkbox field for settings.
 */
function rsm_render_checkbox_setting_field( $args ) {
    $settings = rsm_get_settings();
    $name     = isset( $args['name'] ) ? $args['name'] : '';

    if ( ! $name ) {
        return;
    }

    $checked     = ! empty( $settings[ $name ] );
    $description = isset( $args['description'] ) ? $args['description'] : '';
    ?>
    <?php if ( ! empty( $args['send_off'] ) ) : ?>
        <input type="hidden" name="rsm_settings[<?php echo esc_attr( $name ); ?>]" value="0" />
    <?php endif; ?>
    <label for="rsm_settings_<?php echo esc_attr( $name ); ?>">
        <input type="checkbox"
               name="rsm_settings[<?php echo esc_attr( $name ); ?>]"
               id="rsm_settings_<?php echo esc_attr( $name ); ?>"
               value="1" <?php checked( $checked ); ?> />
        <?php echo esc_html( $description ); ?>
    </label>
    <?php
}

/**
 * Render select field for settings.
 */
function rsm_render_select_setting_field( $args ) {
    $settings = rsm_get_settings();
    $name     = isset( $args['name'] ) ? $args['name'] : '';
    $options  = isset( $args['options'] ) ? (array) $args['options'] : array();

    if ( ! $name || empty( $options ) ) {
        return;
    }

    $value = isset( $settings[ $name ] ) ? $settings[ $name ] : '';
    ?>
    <select name="rsm_settings[<?php echo esc_attr( $name ); ?>]" id="rsm_settings_<?php echo esc_attr( $name ); ?>">
        <?php foreach ( $options as $option_value => $label ) : ?>
            <option value="<?php echo esc_attr( $option_value ); ?>" <?php selected( $value, $option_value ); ?>><?php echo esc_html( $label ); ?></option>
        <?php endforeach; ?>
    </select>
    <?php
}

/**
 * Gather Dompdf autoload and class availability info for diagnostics.
 */
function rsm_get_dompdf_status_data() {
    $autoload_path      = RSM_PLUGIN_DIR . 'lib/dompdf/autoload.inc.php';
    $autoload_relative  = '/lib/dompdf/autoload.inc.php';
    $autoload_exists    = file_exists( $autoload_path );
    $autoload_readable  = is_readable( $autoload_path );
    $dompdf_loaded      = class_exists( '\\Dompdf\\Dompdf', false );
    $loaded_from_bundle = false;

    if ( $autoload_exists && $autoload_readable && ! $dompdf_loaded ) {
        require_once $autoload_path;
        // The bundled autoloader loads classes on demand, so let it autoload here.
        $dompdf_loaded      = class_exists( '\\Dompdf\\Dompdf' );
        $loaded_from_bundle = $dompdf_loaded;
    }

    $version = defined( 'DOMPDF_VERSION' ) ? DOMPDF_VERSION : '';
    $version_file = RSM_PLUGIN_DIR . 'lib/dompdf/vendor/dompdf/dompdf/VERSION';
    if ( ! $version && $dompdf_loaded && is_readable( $version_file ) ) {
        $version = trim( (string) file_get_contents( $version_file ) );
    }

    if ( ! $autoload_exists ) {
        $message = sprintf(
            /* translators: %s: plugin-relative Dompdf autoload path */
            esc_html__( 'Autoload file missing at %s. Upload the Dompdf folder bundled with the plugin.', 'race-series-manager' ),
            esc_html( $autoload_relative )
        );
    } elseif ( ! $autoload_readable ) {
        $message = sprintf(
            /* translators: %s: plugin-relative Dompdf autoload path */
            esc_html__( 'Autoload file exists but is not readable (%s). Check file permissions on the server.', 'race-series-manager' ),
            esc_html( $autoload_relative )
        );
    } elseif ( ! $dompdf_loaded ) {
        $message = esc_html__( 'Autoload file loaded but Dompdf classes are still unavailable. Reinstall the Dompdf library.', 'race-series-manager' );
    } else {
        /* translators: %s: detected Dompdf version */
        $message = $version
            ? sprintf( esc_html__( 'Dompdf is available (version %s).', 'race-series-manager' ), esc_html( $version ) )
            : esc_html__( 'Dompdf is available.', 'race-series-manager' );
    }

    return array(
        'autoload_exists'   => $autoload_exists,
        'autoload_readable' => $autoload_readable,
        'dompdf_loaded'     => $dompdf_loaded,
        'loaded_from_bundle' => $loaded_from_bundle,
        'version'           => $version,
        'message'           => $message,
        'autoload_relative' => $autoload_relative,
    );
}

/**
 * Small coloured status label used on the admin screens.
 *
 * @param bool   $ok       Whether the check passed.
 * @param string $yes_text Label when it passed.
 * @param string $no_text  Label when it failed.
 * @return string Escaped HTML.
 */
function rsm_admin_status_pill( $ok, $yes_text, $no_text ) {
    return sprintf(
        '<span class="rsm-pill %1$s"><span class="dashicons %2$s" aria-hidden="true"></span>%3$s</span>',
        $ok ? 'rsm-pill--ok' : 'rsm-pill--error',
        $ok ? 'dashicons-yes-alt' : 'dashicons-warning',
        esc_html( $ok ? $yes_text : $no_text )
    );
}

/**
 * Render a diagnostics panel highlighting Dompdf availability.
 */
function rsm_render_dompdf_status_panel() {
    $status = rsm_get_dompdf_status_data();

    $loaded_text = __( 'Loaded', 'race-series-manager' );
    if ( $status['version'] ) {
        $loaded_text .= ' (' . $status['version'] . ')';
    }
    ?>
    <div class="rsm-diagnostics">
        <div class="rsm-card__header">
            <span class="rsm-card__kicker"><?php esc_html_e( 'PDF generator', 'race-series-manager' ); ?></span>
            <h2><?php esc_html_e( 'PDF Generator Status', 'race-series-manager' ); ?></h2>
        </div>
        <p class="rsm-card__desc"><?php esc_html_e( 'Use this quick check to confirm the bundled Dompdf library is installed and readable for race booklets.', 'race-series-manager' ); ?></p>
        <ul class="rsm-status-list">
            <li>
                <span><?php esc_html_e( 'Autoload file', 'race-series-manager' ); ?> <code><?php echo esc_html( $status['autoload_relative'] ); ?></code></span>
                <?php echo rsm_admin_status_pill( $status['autoload_exists'], __( 'Found', 'race-series-manager' ), __( 'Missing', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
            </li>
            <li>
                <span><?php esc_html_e( 'Readable', 'race-series-manager' ); ?></span>
                <?php echo rsm_admin_status_pill( $status['autoload_readable'], __( 'Yes', 'race-series-manager' ), __( 'No', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </li>
            <li>
                <span><?php esc_html_e( 'Dompdf classes loaded', 'race-series-manager' ); ?></span>
                <?php echo rsm_admin_status_pill( $status['dompdf_loaded'], $loaded_text, __( 'Unavailable', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </li>
        </ul>
        <p class="rsm-note">
            <?php
            echo esc_html( $status['message'] );
            if ( $status['dompdf_loaded'] && $status['loaded_from_bundle'] ) {
                echo ' ' . esc_html__( 'Loaded from bundled library', 'race-series-manager' );
            }
            ?>
        </p>
    </div>
    <?php
}

/**
 * Register the RS Manager settings submenu.
 */
function rsm_register_settings_submenu() {
    add_submenu_page(
        'rsm-manager',
        esc_html__( 'RS Manager Settings', 'race-series-manager' ),
        esc_html__( 'Settings', 'race-series-manager' ),
        'manage_options',
        'rsm-settings',
        'rsm_render_settings_page'
    );
}
add_action( 'admin_menu', 'rsm_register_settings_submenu', 30 );

/**
 * Enqueue admin-only styles and scripts for the settings screen.
 *
 * @param string $hook Current admin page hook suffix.
 */
function rsm_enqueue_settings_admin_assets( $hook ) {
    // The hook suffix is built from the (translatable) menu title, so compare
    // against WordPress' own page hook name instead of a hard-coded string.
    if ( get_plugin_page_hookname( 'rsm-settings', 'rsm-manager' ) !== $hook && 'rs_manager_page_rsm-settings' !== $hook ) {
        return;
    }

    wp_enqueue_style(
        'rsm-admin-settings',
        RSM_PLUGIN_URL . 'assets/css/rsm-admin-settings.css',
        array( 'dashicons' ),
        RSM_PLUGIN_VERSION
    );

    wp_enqueue_script(
        'rsm-admin-dashboard',
        RSM_PLUGIN_URL . 'assets/js/rsm-admin-dashboard.js',
        array(),
        RSM_PLUGIN_VERSION,
        true
    );
}
add_action( 'admin_enqueue_scripts', 'rsm_enqueue_settings_admin_assets' );

/**
 * Tabs of the settings screen and the settings sections each one holds.
 *
 * @return array
 */
function rsm_get_settings_tabs() {
    return array(
        'display'      => array(
            'label'    => __( 'Display', 'race-series-manager' ),
            'icon'     => 'admin-appearance',
            'sections' => array( 'rsm_overview_settings', 'rsm_showcase_settings', 'rsm_display_settings' ),
        ),
        'integrations' => array(
            'label'    => __( 'REST API & embeds', 'race-series-manager' ),
            'icon'     => 'rest-api',
            'sections' => array( 'rsm_rest_api_settings', 'rsm_embed_settings', 'rsm_app_settings' ),
        ),
        'offline_map'  => array(
            'label'    => __( 'Offline map', 'race-series-manager' ),
            'icon'     => 'location-alt',
            'sections' => array(),
        ),
        'tools'        => array(
            'label'    => __( 'Backup & tools', 'race-series-manager' ),
            'icon'     => 'admin-tools',
            'sections' => array(),
        ),
    );
}

/**
 * Render the settings page.
 */
function rsm_render_settings_page() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    global $wp_settings_sections;

    $tabs     = rsm_get_settings_tabs();
    $sections = isset( $wp_settings_sections['rsm-settings'] ) ? (array) $wp_settings_sections['rsm-settings'] : array();

    // Sections added later (or by other code) that no tab claims go to the first tab.
    $claimed = array();
    foreach ( $tabs as $tab ) {
        $claimed = array_merge( $claimed, $tab['sections'] );
    }
    $first_tab = key( $tabs );
    foreach ( array_keys( $sections ) as $section_id ) {
        if ( ! in_array( $section_id, $claimed, true ) ) {
            $tabs[ $first_tab ]['sections'][] = $section_id;
        }
    }
    ?>
    <div class="wrap rsm-admin rsm-settings-wrap" data-rsm-tabs="settings">
        <header class="rsm-page-header">
            <div class="rsm-page-header__brand">
                <span class="rsm-page-header__icon dashicons dashicons-admin-generic" aria-hidden="true"></span>
                <div class="rsm-page-header__text">
                    <h1>
                        <?php esc_html_e( 'RS Manager Settings', 'race-series-manager' ); ?>
                        <span class="rsm-version-badge"><?php
                            /* translators: %s: plugin version number */
                            echo esc_html( sprintf( __( 'Version %s', 'race-series-manager' ), RSM_PLUGIN_VERSION ) );
                        ?></span>
                    </h1>
                    <p class="rsm-page-header__desc"><?php esc_html_e( 'Choose how events and races look on the site, what the REST API shares, and back up your data.', 'race-series-manager' ); ?></p>
                </div>
            </div>
            <div class="rsm-page-header__actions">
                <a class="button" href="<?php echo esc_url( admin_url( 'admin.php?page=rsm-manager' ) ); ?>"><span class="dashicons dashicons-arrow-left-alt" aria-hidden="true"></span><?php esc_html_e( 'Dashboard', 'race-series-manager' ); ?></a>
            </div>
        </header>
        <hr class="wp-header-end" />
        <?php settings_errors( 'rsm_settings' ); ?>

        <div class="rsm-tabs" role="tablist" aria-label="<?php esc_attr_e( 'RS Manager Settings', 'race-series-manager' ); ?>">
            <?php foreach ( $tabs as $tab_id => $tab ) : ?>
                <button type="button" class="rsm-tab" role="tab" id="rsm-tab-btn-<?php echo esc_attr( $tab_id ); ?>" aria-controls="rsm-tab-<?php echo esc_attr( $tab_id ); ?>" data-rsm-tab="<?php echo esc_attr( $tab_id ); ?>"><span class="dashicons dashicons-<?php echo esc_attr( $tab['icon'] ); ?>" aria-hidden="true"></span><?php echo esc_html( $tab['label'] ); ?></button>
            <?php endforeach; ?>
        </div>

        <form action="options.php" method="post" class="rsm-settings-form">
            <?php settings_fields( 'rsm_settings' ); ?>

            <?php foreach ( $tabs as $tab_id => $tab ) : ?>
                <?php if ( empty( $tab['sections'] ) ) { continue; } ?>
                <section id="rsm-tab-<?php echo esc_attr( $tab_id ); ?>" class="rsm-tab-panel" role="tabpanel" aria-labelledby="rsm-tab-btn-<?php echo esc_attr( $tab_id ); ?>">
                    <?php foreach ( $tab['sections'] as $section_id ) : ?>
                        <?php
                        if ( ! isset( $sections[ $section_id ] ) ) {
                            continue;
                        }
                        $section = $sections[ $section_id ];
                        ?>
                        <div class="rsm-card rsm-settings-section" id="<?php echo esc_attr( $section_id ); ?>">
                            <div class="rsm-card__header">
                                <?php if ( ! empty( $section['title'] ) ) : ?>
                                    <h2><?php echo wp_kses_post( $section['title'] ); // Titles are escaped when registered, as in do_settings_sections(). ?></h2>
                                <?php endif; ?>
                                <?php if ( ! empty( $section['callback'] ) && is_callable( $section['callback'] ) ) : ?>
                                    <div class="rsm-card__desc"><?php call_user_func( $section['callback'], $section ); ?></div>
                                <?php endif; ?>
                            </div>
                            <table class="form-table" role="presentation">
                                <?php do_settings_fields( 'rsm-settings', $section_id ); ?>
                            </table>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endforeach; ?>

            <div class="rsm-savebar">
                <?php submit_button( null, 'primary', 'submit', false ); ?>
                <span class="rsm-savebar__hint"><?php esc_html_e( 'Saves the options on every tab.', 'race-series-manager' ); ?></span>
            </div>
        </form>

        <section id="rsm-tab-tools" class="rsm-tab-panel" role="tabpanel" aria-labelledby="rsm-tab-btn-tools">
            <div class="rsm-grid">
                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Configuration', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Export / Import settings', 'race-series-manager' ); ?></h2>
                    </div>
                    <p class="rsm-card__desc"><?php esc_html_e( 'Back up your RS Manager settings or import them from another site.', 'race-series-manager' ); ?></p>
                    <div class="rsm-tool">
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsm-tool__actions">
                            <?php wp_nonce_field( 'rsm_export_settings' ); ?>
                            <input type="hidden" name="action" value="rsm_export_settings" />
                            <?php submit_button( esc_html__( 'Export settings', 'race-series-manager' ), 'secondary', 'submit', false ); ?>
                        </form>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=rsm_import_settings' ) ); ?>" enctype="multipart/form-data" class="rsm-tool__form">
                            <?php wp_nonce_field( 'rsm_import_settings' ); ?>
                            <input type="hidden" name="action" value="rsm_import_settings" />
                            <label for="rsm_settings_import" class="rsm-tool__label"><?php esc_html_e( 'Import settings file', 'race-series-manager' ); ?></label>
                            <input type="file" name="rsm_settings_import" id="rsm_settings_import" class="rsm-file" accept="application/json" />
                            <?php submit_button( esc_html__( 'Import settings', 'race-series-manager' ), 'secondary', 'submit', false ); ?>
                        </form>
                    </div>
                </div>

                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Content', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Export / Import content', 'race-series-manager' ); ?></h2>
                    </div>
                    <p class="rsm-card__desc"><?php esc_html_e( 'Download all Events, Races, Results, and settings as a single JSON file or import them from another site.', 'race-series-manager' ); ?></p>
                    <p class="description"><?php esc_html_e( 'Images, PDFs and GPX files are listed by their address and downloaded into the Media Library on import. Choose the ZIP export to carry the files inside the export, for example when the old site will not be reachable.', 'race-series-manager' ); ?></p>
                    <div class="rsm-tool">
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsm-tool__actions">
                            <?php wp_nonce_field( 'rsm_export_data' ); ?>
                            <input type="hidden" name="action" value="rsm_export_data" />
                            <?php submit_button( esc_html__( 'Export all data', 'race-series-manager' ), 'primary', 'submit', false ); ?>
                            <?php if ( class_exists( 'ZipArchive' ) ) : ?>
                                <?php submit_button( esc_html__( 'Export with files (ZIP)', 'race-series-manager' ), 'secondary', 'rsm_export_zip', false ); ?>
                            <?php endif; ?>
                        </form>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=rsm_import_data' ) ); ?>" enctype="multipart/form-data" class="rsm-tool__form">
                            <?php wp_nonce_field( 'rsm_import_data' ); ?>
                            <input type="hidden" name="action" value="rsm_import_data" />
                            <label for="rsm_data_import" class="rsm-tool__label"><?php esc_html_e( 'Import RS Manager export', 'race-series-manager' ); ?></label>
                            <input type="file" name="rsm_data_import" id="rsm_data_import" class="rsm-file" accept=".json,.zip,application/json,application/zip" />
                            <?php rsm_render_import_size_hint(); ?>
                            <label for="rsm_data_import_update" class="rsm-checkbox">
                                <input type="checkbox" name="rsm_import_update" id="rsm_data_import_update" value="1" />
                                <?php esc_html_e( 'Update existing items (matched by slug) instead of skipping them', 'race-series-manager' ); ?>
                            </label>
                            <?php submit_button( esc_html__( 'Import all data', 'race-series-manager' ), 'primary', 'submit', false ); ?>
                        </form>
                    </div>
                </div>

                <div class="rsm-card">
                    <?php rsm_render_dompdf_status_panel(); ?>
                </div>

                <?php rsm_render_reset_data_panel(); ?>
            </div>
        </section>

        <?php if ( function_exists( 'rsm_render_offline_map_panel' ) ) : ?>
            <section id="rsm-tab-offline_map" class="rsm-tab-panel" role="tabpanel" aria-labelledby="rsm-tab-btn-offline_map">
                <?php rsm_render_offline_map_panel(); ?>
            </section>
        <?php endif; ?>
    </div>
    <?php
}

/**
 * Message for an import file that is larger than the server accepts.
 *
 * @return string Escaped message.
 */
function rsm_import_too_large_message() {
    return esc_html(
        sprintf(
            /* translators: %s: maximum upload size, e.g. "8 MB" */
            __( 'The file is larger than this server accepts (%s), so nothing was imported. Ask your host to raise upload_max_filesize and post_max_size, or import the export without files ("Export all data", JSON): Events, Races and Results are then imported, and files only if the old site can be reached on the internet.', 'race-series-manager' ),
            size_format( wp_max_upload_size() )
        )
    );
}

/**
 * Message for a file upload that failed.
 *
 * @param array|null $file Entry of $_FILES.
 *
 * @return string Escaped message.
 */
function rsm_import_upload_error_message( $file ) {
    $code = ( is_array( $file ) && isset( $file['error'] ) ) ? (int) $file['error'] : UPLOAD_ERR_NO_FILE;

    if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) {
        return rsm_import_too_large_message();
    }

    if ( UPLOAD_ERR_NO_FILE === $code ) {
        return esc_html__( 'No file was chosen. Please choose the file to import.', 'race-series-manager' );
    }

    return esc_html(
        sprintf(
            /* translators: %d: PHP upload error code */
            __( 'Upload failed (PHP upload error %d). Please try again.', 'race-series-manager' ),
            $code
        )
    );
}

/**
 * Show import messages on the Settings page and stop.
 *
 * @param array $messages List of array( message, type ); messages already escaped.
 */
function rsm_import_finish( $messages ) {
    foreach ( $messages as $message ) {
        add_settings_error( 'rsm_settings', 'rsm_import_message', $message[0], $message[1] );
    }

    set_transient( 'settings_errors', get_settings_errors(), 30 );

    wp_safe_redirect( add_query_arg( array( 'page' => 'rsm-settings', 'settings-updated' => 'true' ), admin_url( 'admin.php' ) ) . '#tools' );
    exit;
}

/**
 * When an upload is larger than post_max_size, PHP drops the whole form
 * (fields, nonce and file). Say so instead of failing silently.
 */
function rsm_import_check_post_size() {
    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the form data, nonce included, is what is missing.
    if ( empty( $_POST ) && empty( $_FILES ) && isset( $_SERVER['CONTENT_LENGTH'] ) && (int) $_SERVER['CONTENT_LENGTH'] > 0 ) {
        rsm_import_finish( array( array( rsm_import_too_large_message(), 'error' ) ) );
    }
}

/**
 * Whether decoded JSON looks like a settings export ("Export settings").
 *
 * @param mixed $data Decoded JSON.
 *
 * @return bool
 */
function rsm_is_settings_export( $data ) {
    if ( ! is_array( $data ) || isset( $data['type'] ) ) {
        return false;
    }

    return (bool) array_intersect_key( $data, rsm_get_settings_defaults() );
}

/**
 * Handle exporting settings as JSON.
 */
function rsm_handle_settings_export() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to export settings.', 'race-series-manager' ) );
    }

    check_admin_referer( 'rsm_export_settings' );

    $settings  = rsm_get_settings();
    $filename  = 'rsm-settings-' . gmdate( 'Y-m-d' ) . '.json';
    $json_data = wp_json_encode( $settings, JSON_PRETTY_PRINT );

    if ( false === $json_data ) {
        wp_die( esc_html__( 'Unable to export settings.', 'race-series-manager' ) );
    }

    nocache_headers();
    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=' . $filename );
    echo $json_data; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    exit;
}
add_action( 'admin_post_rsm_export_settings', 'rsm_handle_settings_export' );

/**
 * Handle importing settings from JSON upload.
 */
function rsm_handle_settings_import() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to import settings.', 'race-series-manager' ) );
    }

    rsm_import_check_post_size();

    check_admin_referer( 'rsm_import_settings' );

    $errors  = array();
    $warning = '';

    if ( empty( $_FILES['rsm_settings_import'] ) || UPLOAD_ERR_OK !== $_FILES['rsm_settings_import']['error'] ) {
        $errors[] = rsm_import_upload_error_message( isset( $_FILES['rsm_settings_import'] ) ? $_FILES['rsm_settings_import'] : null );
    } else {
        $tmp_name = $_FILES['rsm_settings_import']['tmp_name'];
        $contents = (string) file_get_contents( $tmp_name );
        $data     = json_decode( $contents, true );

        if ( 0 === strpos( $contents, "PK\x03\x04" ) ) {
            // A ZIP is always a full data export.
            $errors[] = esc_html__( 'This is a full data export (ZIP) with Events, Races and Results. Import it with "Import all data", not with "Import settings".', 'race-series-manager' );
        } elseif ( is_array( $data ) && isset( $data['type'] ) && 'rsm_export' === $data['type'] ) {
            // A full data export: take its settings and say where the rest goes.
            if ( ! empty( $data['settings'] ) && is_array( $data['settings'] ) ) {
                update_option( 'rsm_settings', rsm_sanitize_settings( $data['settings'] ) );
            }
            $warning = esc_html(
                sprintf(
                    /* translators: 1: number of events, 2: number of races, 3: number of results */
                    __( 'This file is a full data export (Events: %1$d, Races: %2$d, Results: %3$d). Only its settings were imported. To bring in the Events, Races and Results, import the same file with "Import all data".', 'race-series-manager' ),
                    isset( $data['events'] ) && is_array( $data['events'] ) ? count( $data['events'] ) : 0,
                    isset( $data['races'] ) && is_array( $data['races'] ) ? count( $data['races'] ) : 0,
                    isset( $data['results'] ) && is_array( $data['results'] ) ? count( $data['results'] ) : 0
                )
            );
        } elseif ( ! rsm_is_settings_export( $data ) ) {
            $errors[] = esc_html__( 'Invalid JSON file. Please export settings from RS Manager and try again.', 'race-series-manager' );
        } else {
            $sanitized = rsm_sanitize_settings( $data );
            update_option( 'rsm_settings', $sanitized );
        }
    }

    if ( '' !== $warning ) {
        add_settings_error( 'rsm_settings', 'rsm_settings_import_full_export', $warning, 'warning' );
    } elseif ( empty( $errors ) ) {
        add_settings_error( 'rsm_settings', 'rsm_settings_imported', esc_html__( 'Settings imported successfully.', 'race-series-manager' ), 'updated' );
    } else {
        foreach ( $errors as $error ) {
            add_settings_error( 'rsm_settings', 'rsm_settings_import_error', $error, 'error' );
        }
    }

    set_transient( 'settings_errors', get_settings_errors(), 30 );

    wp_safe_redirect( add_query_arg( array( 'page' => 'rsm-settings', 'settings-updated' => 'true' ), admin_url( 'admin.php' ) ) . '#tools' );
    exit;
}
add_action( 'admin_post_rsm_import_settings', 'rsm_handle_settings_import' );

/**
 * Prepare full data export payload for events, races, results, and settings.
 */
function rsm_build_full_export_payload() {
    $types  = array(
        'events'  => 'cmt_event',
        'races'   => 'cmt_race',
        'results' => 'cmt_result',
    );
    $export = array(
        'type'      => 'rsm_export',
        'version'   => 2,
        'generated' => gmdate( 'c' ),
        'source'    => home_url( '/' ),
        'settings'  => rsm_get_settings(),
    );

    // Attachments (images, PDFs, GPX) the exported items point to.
    $media_ids = array();

    foreach ( $types as $key => $post_type ) {
        $posts = get_posts(
            array(
                'post_type'      => $post_type,
                'post_status'    => 'any',
                'posts_per_page' => -1,
                'orderby'        => 'menu_order',
                'order'          => 'ASC',
                'lang'           => '', // Polylang: every language.
            )
        );

        $export[ $key ] = array();

        foreach ( $posts as $post ) {
            $meta = array();
            $raw  = get_post_custom( $post->ID );

            foreach ( $raw as $meta_key => $values ) {
                $meta[ $meta_key ] = array_map( 'maybe_unserialize', $values );
            }

            $entry = array(
                'post' => array(
                    'ID'             => $post->ID,
                    'post_title'     => $post->post_title,
                    'post_content'   => $post->post_content,
                    'post_excerpt'   => $post->post_excerpt,
                    'post_status'    => $post->post_status,
                    'post_name'      => $post->post_name,
                    'menu_order'     => $post->menu_order,
                    'post_date'      => $post->post_date,
                    'post_date_gmt'  => $post->post_date_gmt,
                    'post_author'    => $post->post_author,
                    'comment_status' => $post->comment_status,
                ),
                'meta' => $meta,
            );

            // Polylang: the item's language and translation links.
            $pll = function_exists( 'rsm_polylang_export_post' ) ? rsm_polylang_export_post( $post->ID ) : null;
            if ( $pll ) {
                $entry['pll'] = $pll;
            }

            $export[ $key ][] = $entry;

            foreach ( rsm_transfer_post_attachment_ids( $post->ID ) as $attachment_id ) {
                $media_ids[ $attachment_id ] = $attachment_id;
            }
        }
    }

    // Polylang: languages and the translations of the button labels.
    $pll_site = function_exists( 'rsm_polylang_export_site' ) ? rsm_polylang_export_site() : null;
    if ( $pll_site ) {
        $export['polylang'] = $pll_site;
    }

    $export['media'] = array();
    foreach ( $media_ids as $attachment_id ) {
        $described = rsm_transfer_describe_attachment( $attachment_id );
        if ( $described ) {
            $export['media'][] = $described;
        }
    }

    return $export;
}

/**
 * Handle exporting full RS Manager data.
 */
function rsm_handle_data_export() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to export data.', 'race-series-manager' ) );
    }

    check_admin_referer( 'rsm_export_data' );

    $payload = rsm_build_full_export_payload();

    if ( isset( $_POST['rsm_export_zip'] ) ) {
        rsm_transfer_send_zip( $payload );
    }

    $filename = 'rsm-data-' . gmdate( 'Y-m-d' ) . '.json';
    $json     = wp_json_encode( $payload, JSON_PRETTY_PRINT );

    if ( false === $json ) {
        wp_die( esc_html__( 'Unable to export data.', 'race-series-manager' ) );
    }

    nocache_headers();
    header( 'Content-Type: application/json; charset=utf-8' );
    header( 'Content-Disposition: attachment; filename=' . $filename );
    echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    exit;
}
add_action( 'admin_post_rsm_export_data', 'rsm_handle_data_export' );

/**
 * Sanitize one imported meta value according to its key.
 *
 * Imported files come from outside the site, so every value goes through the
 * same kind of cleaning as the edit screens apply. Values are never
 * unserialized (that would allow PHP object injection).
 *
 * @param string $meta_key Meta key.
 * @param mixed  $value    Value decoded from JSON.
 *
 * @return mixed|null Clean value, or null to skip it.
 */
function rsm_sanitize_imported_meta_value( $meta_key, $value ) {
    if ( is_object( $value ) ) {
        return null;
    }

    if ( '_rsm_race_gallery_ids' === $meta_key ) {
        return rsm_sanitize_gallery_ids( (array) $value );
    }

    if ( is_array( $value ) || '_rsm_res_table' === $meta_key ) {
        // The results table is rebuilt from _rsm_res_csv after import.
        return null;
    }

    if ( '_rsm_res_csv' === $meta_key ) {
        return sanitize_textarea_field( (string) $value );
    }

    $value = (string) $value;

    // Attachment references: keep only if an attachment of the right kind
    // exists on this site.
    $attachment_kinds = rsm_get_attachment_meta_kinds();
    if ( isset( $attachment_kinds[ $meta_key ] ) ) {
        $id = rsm_sanitize_attachment_id( $value, $attachment_kinds[ $meta_key ] );
        return $id ? $id : null;
    }

    if ( in_array( $meta_key, array( '_rsm_race_event_id', '_rsm_res_event_id' ), true ) ) {
        $id = absint( $value );
        return ( $id && 'cmt_event' === get_post_type( $id ) ) ? $id : 0;
    }

    if ( in_array( $meta_key, array( '_rsm_race_plotaroute_embed', '_rsm_race_video_embed' ), true ) ) {
        return function_exists( 'rsm_race_sanitize_embed_html' ) ? rsm_race_sanitize_embed_html( $value ) : '';
    }

    if ( '_rsm_race_status' === $meta_key ) {
        return rsm_sanitize_race_status( $value );
    }

    if ( in_array( $meta_key, array( '_rsm_race_show_hero', '_rsm_race_show_gpx_map', '_rsm_race_show_gpx_profile', '_rsm_race_show_elev_chart' ), true ) ) {
        return '1' === $value ? '1' : '0';
    }

    if ( preg_match( '/_(url|link)$/', $meta_key ) ) {
        return esc_url_raw( $value );
    }

    $rich_keys = array(
        '_rsm_event_announcement',
        '_rsm_event_rules',
        '_rsm_event_schedule',
        '_rsm_event_access',
        '_rsm_event_travel',
        '_rsm_event_contact',
        '_rsm_race_aid_stations',
    );
    if ( in_array( $meta_key, $rich_keys, true ) ) {
        return wp_kses_post( $value );
    }

    return sanitize_text_field( $value );
}

/**
 * Find a post of the same type and slug that already exists, so that
 * importing the same file twice does not create duplicates.
 *
 * @param string $post_type Post type.
 * @param string $post_name Slug.
 *
 * @return int Existing post ID or 0.
 */
function rsm_find_existing_import_post( $post_type, $post_name ) {
    if ( '' === $post_name ) {
        return 0;
    }

    $existing = get_posts(
        array(
            'post_type'      => $post_type,
            'name'           => $post_name,
            'post_status'    => 'any',
            'posts_per_page' => 1,
            'fields'         => 'ids',
            'no_found_rows'  => true,
            'lang'           => '', // Polylang: look in every language.
        )
    );

    return $existing ? (int) $existing[0] : 0;
}

/**
 * Import posts and meta, returning map of old to new IDs.
 *
 * A post whose slug already exists for the same post type is mapped to the
 * existing post, so relations still resolve. It is skipped, or, with the
 * 'update' option, overwritten with the imported fields.
 *
 * @param array  $items     Exported items for a post type.
 * @param string $post_type Target post type.
 * @param array  $event_map Map of old event IDs to new ones for relationship remapping.
 * @param array  $errors    Collected error messages.
 * @param array  $stats     Counters: created, updated, skipped.
 * @param array  $args      {
 *     @type bool                  $update Overwrite items that already exist.
 *     @type RSM_Import_Media|null $media  Adds the export's files to the Media Library.
 * }
 *
 * @return array
 */
function rsm_import_posts_from_payload( $items, $post_type, $event_map = array(), &$errors = array(), &$stats = array(), $args = array() ) {
    $id_map = array();
    $stats  = wp_parse_args(
        $stats,
        array(
            'created' => 0,
            'updated' => 0,
            'skipped' => 0,
        )
    );
    $update = ! empty( $args['update'] );
    $media  = ( isset( $args['media'] ) && $args['media'] instanceof RSM_Import_Media ) ? $args['media'] : null;
    $kinds  = rsm_transfer_attachment_keys();

    if ( empty( $items ) || ! is_array( $items ) ) {
        return $id_map;
    }

    $allowed_statuses = array( 'publish', 'draft', 'pending', 'private', 'future' );

    foreach ( $items as $item ) {
        if ( empty( $item['post'] ) || ! is_array( $item['post'] ) ) {
            continue;
        }

        $raw    = $item['post'];
        $old_id = isset( $raw['ID'] ) ? absint( $raw['ID'] ) : 0;

        $post_name = isset( $raw['post_name'] ) ? sanitize_title( $raw['post_name'] ) : '';

        $existing_id = rsm_find_existing_import_post( $post_type, $post_name );
        if ( $existing_id && ! $update ) {
            if ( $old_id ) {
                $id_map[ $old_id ] = $existing_id;
            }
            $stats['skipped']++;
            continue;
        }

        $status = isset( $raw['post_status'] ) ? sanitize_key( $raw['post_status'] ) : 'draft';
        if ( ! in_array( $status, $allowed_statuses, true ) ) {
            $status = 'draft';
        }

        $author = isset( $raw['post_author'] ) ? absint( $raw['post_author'] ) : 0;
        if ( ! $author || ! get_userdata( $author ) ) {
            $author = get_current_user_id();
        }

        // post_content / post_excerpt go through WordPress's own kses filters
        // in wp_insert_post() for users without the unfiltered_html capability.
        $post_data = array(
            'post_type'      => $post_type,
            'post_title'     => isset( $raw['post_title'] ) ? sanitize_text_field( $raw['post_title'] ) : '',
            'post_content'   => isset( $raw['post_content'] ) ? (string) $raw['post_content'] : '',
            'post_excerpt'   => isset( $raw['post_excerpt'] ) ? (string) $raw['post_excerpt'] : '',
            'post_status'    => $status,
            'post_name'      => $post_name,
            'menu_order'     => isset( $raw['menu_order'] ) ? (int) $raw['menu_order'] : 0,
            'post_date'      => isset( $raw['post_date'] ) ? sanitize_text_field( $raw['post_date'] ) : '',
            'post_date_gmt'  => isset( $raw['post_date_gmt'] ) ? sanitize_text_field( $raw['post_date_gmt'] ) : '',
            'post_author'    => $author,
            'comment_status' => ( isset( $raw['comment_status'] ) && 'open' === $raw['comment_status'] ) ? 'open' : 'closed',
        );

        if ( $existing_id ) {
            // Keep the existing author and slug; replace the rest.
            unset( $post_data['post_author'], $post_data['post_name'], $post_data['post_type'] );
            foreach ( array( 'post_date', 'post_date_gmt' ) as $date_field ) {
                if ( '' === $post_data[ $date_field ] ) {
                    unset( $post_data[ $date_field ] );
                }
            }
            $post_data['ID'] = $existing_id;

            $new_id = wp_update_post( wp_slash( $post_data ), true );
        } else {
            $new_id = wp_insert_post( wp_slash( $post_data ), true );
        }

        if ( is_wp_error( $new_id ) ) {
            $post_type_obj = get_post_type_object( $post_type );
            $label         = $post_type_obj && ! empty( $post_type_obj->labels->singular_name )
                ? $post_type_obj->labels->singular_name
                : $post_type;

            $errors[] = sprintf(
                /* translators: 1: post type label, 2: post title, 3: error message */
                esc_html__( 'Unable to import %1$s "%2$s": %3$s', 'race-series-manager' ),
                esc_html( $label ),
                esc_html( $post_data['post_title'] ),
                esc_html( $new_id->get_error_message() )
            );
            continue;
        }

        if ( $old_id ) {
            $id_map[ $old_id ] = $new_id;
        }

        if ( $existing_id ) {
            $stats['updated']++;
        } else {
            $stats['created']++;
        }

        // Polylang data is applied once every item is imported.
        if ( ! empty( $item['pll'] ) && function_exists( 'rsm_polylang_import_queue' ) ) {
            rsm_polylang_import_queue( $post_type, $new_id, $item['pll'] );
        }

        if ( empty( $item['meta'] ) || ! is_array( $item['meta'] ) ) {
            continue;
        }

        foreach ( $item['meta'] as $meta_key => $values ) {
            $meta_key = (string) $meta_key;

            // Only this plugin's fields and the featured image are imported.
            if ( 0 !== strpos( $meta_key, '_rsm_' ) && '_thumbnail_id' !== $meta_key ) {
                continue;
            }

            // Exports store each key as a list of values; the gallery is a
            // single value that is itself a list.
            $values = is_array( $values ) && array_keys( $values ) === range( 0, count( $values ) - 1 ) ? $values : array( $values );

            $clean_values = array();

            foreach ( $values as $value ) {
                if ( in_array( $meta_key, array( '_rsm_race_event_id', '_rsm_res_event_id' ), true ) ) {
                    $old_event_id = absint( $value );
                    $value        = ( $old_event_id && isset( $event_map[ $old_event_id ] ) ) ? $event_map[ $old_event_id ] : 0;
                }

                // Files: add them to this site's Media Library and use the
                // new attachment IDs.
                if ( $media && isset( $kinds[ $meta_key ] ) ) {
                    if ( '_rsm_race_gallery_ids' === $meta_key ) {
                        $list  = is_array( $value ) ? $value : explode( ',', (string) $value );
                        $value = array();
                        foreach ( $list as $gallery_id ) {
                            $resolved = $media->resolve( $gallery_id, 'image', $new_id );
                            if ( $resolved ) {
                                $value[] = $resolved;
                            }
                        }
                        if ( empty( $value ) && ! empty( array_filter( $list ) ) ) {
                            // None of the gallery images could be added.
                            continue;
                        }
                    } else {
                        $value = $media->resolve( $value, $kinds[ $meta_key ], $new_id );
                    }
                }

                $clean = rsm_sanitize_imported_meta_value( $meta_key, $value );
                if ( null === $clean ) {
                    continue;
                }

                $clean_values[] = $clean;
            }

            // When updating, a field is replaced only if the file has a usable
            // value for it, so a file that could not be fetched does not wipe
            // the one already there.
            if ( empty( $clean_values ) ) {
                continue;
            }

            if ( $existing_id ) {
                delete_post_meta( $new_id, $meta_key );
            }

            foreach ( $clean_values as $clean ) {
                add_post_meta( $new_id, $meta_key, wp_slash( $clean ) );
            }
        }

        if ( 'cmt_result' === $post_type && function_exists( 'rsm_parse_results_csv' ) ) {
            $table = rsm_parse_results_csv( get_post_meta( $new_id, '_rsm_res_csv', true ) );
            if ( ! empty( $table['rows'] ) ) {
                update_post_meta( $new_id, '_rsm_res_table', wp_slash( $table ) );
            } else {
                delete_post_meta( $new_id, '_rsm_res_table' );
            }
        }
    }

    return $id_map;
}

/**
 * Handle importing full RS Manager data export.
 */
function rsm_handle_data_import() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to import data.', 'race-series-manager' ) );
    }

    rsm_import_check_post_size();

    check_admin_referer( 'rsm_import_data' );

    if ( empty( $_FILES['rsm_data_import'] ) || UPLOAD_ERR_OK !== $_FILES['rsm_data_import']['error'] ) {
        add_settings_error( 'rsm_settings', 'rsm_data_import_error', rsm_import_upload_error_message( isset( $_FILES['rsm_data_import'] ) ? $_FILES['rsm_data_import'] : null ), 'error' );
    } else {
        rsm_import_data_from_file( $_FILES['rsm_data_import']['tmp_name'], ! empty( $_POST['rsm_import_update'] ) );
    }

    set_transient( 'settings_errors', get_settings_errors(), 30 );

    wp_safe_redirect( add_query_arg( array( 'page' => 'rsm-settings', 'settings-updated' => 'true' ), admin_url( 'admin.php' ) ) . '#tools' );
    exit;
}
add_action( 'admin_post_rsm_import_data', 'rsm_handle_data_import' );

/**
 * Import a full data export (JSON or ZIP) from a file on this server. The
 * outcome is added to the settings messages.
 *
 * Used by the import form and by the upload in parts (import-chunked.php).
 *
 * @param string $file_path  Path of the export file.
 * @param bool   $update     Overwrite items that already exist.
 * @param int    $prefetched Files already added to the Media Library by
 *                           the upload in parts, for the summary.
 */
function rsm_import_data_from_file( $file_path, $update, $prefetched = 0 ) {
    $errors        = array();
    $data          = array();
    $zip           = null;
    $import_errors = array();

    $read = rsm_transfer_read_upload( $file_path );

    if ( is_wp_error( $read ) ) {
        $errors[] = $read->get_error_message();
    } else {
        $data = $read['data'];
        $zip  = $read['zip'];
    }

    if ( empty( $errors ) ) {
        if ( ! empty( $data['settings'] ) && is_array( $data['settings'] ) ) {
            $sanitized = rsm_sanitize_settings( $data['settings'] );
            update_option( 'rsm_settings', $sanitized );
        }

        $media = new RSM_Import_Media( $data, $zip );
        if ( $media->has_media() && function_exists( 'set_time_limit' ) ) {
            // Downloading files can take a while.
            @set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        }

        $stats = array();
        $args  = array(
            'update' => $update,
            'media'  => $media,
        );

        $event_map = rsm_import_posts_from_payload( isset( $data['events'] ) ? $data['events'] : array(), 'cmt_event', array(), $import_errors, $stats, $args );
        $race_map   = rsm_import_posts_from_payload( isset( $data['races'] ) ? $data['races'] : array(), 'cmt_race', $event_map, $import_errors, $stats, $args );
        $result_map = rsm_import_posts_from_payload( isset( $data['results'] ) ? $data['results'] : array(), 'cmt_result', $event_map, $import_errors, $stats, $args );

        $media->close();

        if ( $prefetched > 0 ) {
            // Those files were added in earlier requests and were found again here.
            $media->stats['imported'] += $prefetched;
            $media->stats['reused']    = max( 0, $media->stats['reused'] - $prefetched );
        }

        // Polylang: languages, translation links and button label translations.
        // Only when Polylang is active here; otherwise the data is ignored.
        $pll_summary = null;
        $pll_strings = 0;
        if ( function_exists( 'rsm_polylang_transfer_available' ) && rsm_polylang_transfer_available() ) {
            $pll_summary = rsm_polylang_import_posts(
                array(
                    'cmt_event'  => $event_map,
                    'cmt_race'   => $race_map,
                    'cmt_result' => $result_map,
                )
            );
            if ( ! empty( $data['polylang'] ) && is_array( $data['polylang'] ) ) {
                $pll_strings = rsm_polylang_import_strings( $data['polylang'] );
            }
        } elseif ( function_exists( 'rsm_polylang_import_queue' ) ) {
            rsm_polylang_import_queue( '', 0, null, true );
        }

        if ( empty( $import_errors ) ) {
            add_settings_error( 'rsm_settings', 'rsm_data_imported', esc_html__( 'Data imported successfully.', 'race-series-manager' ), 'updated' );
        }

        add_settings_error(
            'rsm_settings',
            'rsm_data_import_summary',
            esc_html(
                sprintf(
                    /* translators: 1: created items, 2: updated items, 3: skipped items */
                    __( 'Created: %1$d. Updated: %2$d. Skipped: %3$d.', 'race-series-manager' ),
                    $stats['created'],
                    $stats['updated'],
                    $stats['skipped']
                )
            ),
            'info'
        );

        if ( array_sum( $media->stats ) ) {
            add_settings_error(
                'rsm_settings',
                'rsm_data_import_media',
                esc_html(
                    sprintf(
                        /* translators: 1: files added, 2: files already present, 3: files that failed */
                        __( 'Files: %1$d added to the Media Library, %2$d already there, %3$d failed.', 'race-series-manager' ),
                        $media->stats['imported'],
                        $media->stats['reused'],
                        $media->stats['failed']
                    )
                ),
                $media->stats['failed'] ? 'warning' : 'info'
            );
        }

        if ( $pll_summary || $pll_strings ) {
            add_settings_error(
                'rsm_settings',
                'rsm_data_import_polylang',
                esc_html(
                    sprintf(
                        /* translators: 1: items given a language, 2: translation groups linked, 3: button label translations */
                        __( 'Polylang: language set on %1$d items, %2$d groups of translations linked, %3$d button label translations added.', 'race-series-manager' ),
                        $pll_summary ? $pll_summary['languages_set'] : 0,
                        $pll_summary ? $pll_summary['groups_linked'] : 0,
                        $pll_strings
                    )
                ),
                'info'
            );
        }

        if ( $pll_summary && $pll_summary['missing_languages'] ) {
            add_settings_error(
                'rsm_settings',
                'rsm_data_import_polylang_languages',
                esc_html(
                    sprintf(
                        /* translators: %s: language codes, e.g. "en, de" */
                        __( 'Polylang: these languages do not exist on this site, so their items got no language: %s. Add them under Languages and import again with "Update existing items" ticked.', 'race-series-manager' ),
                        implode( ', ', $pll_summary['missing_languages'] )
                    )
                ),
                'warning'
            );
        }

        if ( $pll_summary && $pll_summary['untranslated'] ) {
            $type_labels = array();
            foreach ( $pll_summary['untranslated'] as $untranslated_type ) {
                $type_obj      = get_post_type_object( $untranslated_type );
                $type_labels[] = $type_obj ? $type_obj->labels->name : $untranslated_type;
            }
            add_settings_error(
                'rsm_settings',
                'rsm_data_import_polylang_types',
                esc_html(
                    sprintf(
                        /* translators: %s: post type names, e.g. "Results" */
                        __( 'Polylang does not translate %s on this site, so their languages were not set. Tick them under Languages > Settings > Custom post types and import again with "Update existing items" ticked.', 'race-series-manager' ),
                        implode( ', ', $type_labels )
                    )
                ),
                'warning'
            );
        }

        foreach ( array_slice( $media->errors, 0, 20 ) as $media_error ) {
            add_settings_error( 'rsm_settings', 'rsm_data_import_media_error', $media_error, 'warning' );
        }

        $file_items = 0;
        foreach ( array( 'events', 'races', 'results' ) as $type_key ) {
            $file_items += ( isset( $data[ $type_key ] ) && is_array( $data[ $type_key ] ) ) ? count( $data[ $type_key ] ) : 0;
        }
        if ( ! $file_items ) {
            add_settings_error(
                'rsm_settings',
                'rsm_data_import_empty',
                esc_html__( 'The file has no Events, Races or Results, so only its settings were imported. Export again on the old site with "Export all data" or "Export with files (ZIP)".', 'race-series-manager' ),
                'warning'
            );
        }

        $skipped = $stats['skipped'];
        if ( $skipped ) {
            add_settings_error(
                'rsm_settings',
                'rsm_data_import_skipped',
                esc_html(
                    sprintf(
                        /* translators: %d: number of skipped items */
                        _n(
                            '%d item was skipped because an item with the same slug already exists.',
                            '%d items were skipped because items with the same slug already exist.',
                            $skipped,
                            'race-series-manager'
                        ),
                        $skipped
                    ) . ' ' . __( 'Tick "Update existing items" to overwrite them.', 'race-series-manager' )
                ),
                'warning'
            );
        }

        if ( ! empty( $import_errors ) ) {
            foreach ( $import_errors as $error ) {
                add_settings_error( 'rsm_settings', 'rsm_data_import_error', $error, 'error' );
            }
        }
    }

    if ( ! empty( $errors ) ) {
        foreach ( $errors as $error ) {
            add_settings_error( 'rsm_settings', 'rsm_data_import_error', $error, 'error' );
        }
    }
}
