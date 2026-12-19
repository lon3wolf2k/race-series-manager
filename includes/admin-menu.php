<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the main RS Manager menu to group plugin post types.
 */
function rsm_register_admin_menu() {
    add_menu_page(
        esc_html__( 'RS Manager', 'race-series-manager' ),
        esc_html__( 'RS Manager', 'race-series-manager' ),
        'edit_posts',
        'rsm-manager',
        'rsm_render_admin_home',
        'dashicons-flag',
        6
    );
}
add_action( 'admin_menu', 'rsm_register_admin_menu' );

/**
 * Add submenus for Events, Races, and Results under the RS Manager parent.
 */
function rsm_register_content_submenus() {
    // Keep the dashboard/landing page accessible as the first submenu item.
    add_submenu_page(
        'rsm-manager',
        esc_html__( 'RS Manager', 'race-series-manager' ),
        esc_html__( 'Dashboard', 'race-series-manager' ),
        'edit_posts',
        'rsm-manager',
        'rsm_render_admin_home'
    );

    add_submenu_page(
        'rsm-manager',
        esc_html__( 'Events', 'race-series-manager' ),
        esc_html__( 'All Events', 'race-series-manager' ),
        'edit_posts',
        'edit.php?post_type=cmt_event'
    );

    add_submenu_page(
        'rsm-manager',
        esc_html__( 'Add New Event', 'race-series-manager' ),
        esc_html__( 'Add New Event', 'race-series-manager' ),
        'edit_posts',
        'post-new.php?post_type=cmt_event'
    );

    add_submenu_page(
        'rsm-manager',
        esc_html__( 'Races', 'race-series-manager' ),
        esc_html__( 'All Races', 'race-series-manager' ),
        'edit_posts',
        'edit.php?post_type=cmt_race'
    );

    add_submenu_page(
        'rsm-manager',
        esc_html__( 'Add New Race', 'race-series-manager' ),
        esc_html__( 'Add New Race', 'race-series-manager' ),
        'edit_posts',
        'post-new.php?post_type=cmt_race'
    );

    add_submenu_page(
        'rsm-manager',
        esc_html__( 'Results', 'race-series-manager' ),
        esc_html__( 'All Results', 'race-series-manager' ),
        'edit_posts',
        'edit.php?post_type=cmt_result'
    );

    add_submenu_page(
        'rsm-manager',
        esc_html__( 'Add New Result', 'race-series-manager' ),
        esc_html__( 'Add New Result', 'race-series-manager' ),
        'edit_posts',
        'post-new.php?post_type=cmt_result'
    );
}
add_action( 'admin_menu', 'rsm_register_content_submenus', 11 );

/**
 * Enqueue dashboard-only styles and scripts.
 *
 * @param string $hook The current admin page hook.
 */
function rsm_enqueue_dashboard_assets( $hook ) {
    if ( 'toplevel_page_rsm-manager' !== $hook ) {
        return;
    }

    wp_enqueue_style(
        'rsm-admin-settings',
        RSM_PLUGIN_URL . 'assets/css/rsm-admin-settings.css',
        array(),
        RSM_PLUGIN_VERSION
    );

    wp_enqueue_style(
        'rsm-admin-dashboard',
        RSM_PLUGIN_URL . 'assets/css/rsm-admin-dashboard.css',
        array( 'rsm-admin-settings' ),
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
add_action( 'admin_enqueue_scripts', 'rsm_enqueue_dashboard_assets' );

/**
 * Render one content stat tile on the dashboard.
 *
 * @param string $post_type  Post type slug.
 * @param string $label      Tile label.
 * @param string $icon       Dashicon class suffix.
 * @param string $link_label Text for the manage link.
 */
function rsm_render_dashboard_stat_tile( $post_type, $label, $icon, $link_label ) {
    $counts    = wp_count_posts( $post_type );
    $published = isset( $counts->publish ) ? intval( $counts->publish ) : 0;
    $drafts    = ( isset( $counts->draft ) ? intval( $counts->draft ) : 0 ) + ( isset( $counts->pending ) ? intval( $counts->pending ) : 0 );
    $list_url  = admin_url( 'edit.php?post_type=' . $post_type );
    ?>
    <a class="rsm-stat-tile" href="<?php echo esc_url( $list_url ); ?>">
        <span class="rsm-stat-tile__icon dashicons dashicons-<?php echo esc_attr( $icon ); ?>" aria-hidden="true"></span>
        <span class="rsm-stat-tile__body">
            <span class="rsm-stat-tile__value"><?php echo esc_html( number_format_i18n( $published ) ); ?></span>
            <span class="rsm-stat-tile__label"><?php echo esc_html( $label ); ?></span>
            <span class="rsm-stat-tile__meta">
                <?php
                if ( $drafts > 0 ) {
                    /* translators: %s: number of draft or pending posts */
                    echo esc_html( sprintf( _n( '%s draft', '%s drafts', $drafts, 'race-series-manager' ), number_format_i18n( $drafts ) ) );
                } else {
                    echo esc_html( $link_label );
                }
                ?>
            </span>
        </span>
    </a>
    <?php
}

/**
 * Render the RS Manager dashboard with tabbed cards.
 */
function rsm_render_admin_home() {
    if ( ! current_user_can( 'edit_posts' ) ) {
        return;
    }

    $settings_url = admin_url( 'admin.php?page=rsm-settings' );
    $help_url     = admin_url( 'admin.php?page=rsm-help' );
    $can_manage   = current_user_can( 'manage_options' );

    $dompdf_status = function_exists( 'rsm_get_dompdf_status_data' ) ? rsm_get_dompdf_status_data() : array();
    $pdf_ready     = ! empty( $dompdf_status['dompdf_loaded'] ) || ( ! empty( $dompdf_status['autoload_exists'] ) && ! empty( $dompdf_status['autoload_readable'] ) );

    $shortcodes = array(
        array( '[rsm_event_overview event_slug="my-event" show_excerpt="true"]', __( 'Show one event with its races, action buttons, and optional excerpts. Use event_id as an alternative.', 'race-series-manager' ) ),
        array( '[rsm_event_link id="123"]', __( 'Output a link to a specific event.', 'race-series-manager' ) ),
        array( '[rsm_race_link id="456"]', __( 'Output a link to a specific race.', 'race-series-manager' ) ),
        array( '[rsm_race_showcase event="123" count="4" title="Featured races"]', __( 'Embed the race showcase grid used by the widget.', 'race-series-manager' ) ),
        array( '[rsm_race_profiles event="123"]', __( 'One elevation profile with the event’s races; tap a race to see its profile.', 'race-series-manager' ) ),
        array( '[rsm_race_profiles_cards event="123"]', __( 'Race profile and race cards in one block; tap a card to see its profile.', 'race-series-manager' ) ),
        array( '[rsm_event_banner event="123" title="Race weekend"]', __( 'Render the countdown banner with Registration / Participants / Live buttons.', 'race-series-manager' ) ),
        array( '[rsm_events show="upcoming" limit="6"]', __( 'List all events as cards (the same cards as the /events/ page). show = all, upcoming or past.', 'race-series-manager' ) ),
    );
    ?>
    <div class="wrap rsm-admin rsm-dashboard-wrap" data-rsm-tabs="dashboard">
        <header class="rsm-page-header">
            <div class="rsm-page-header__brand">
                <span class="rsm-page-header__icon dashicons dashicons-flag" aria-hidden="true"></span>
                <div class="rsm-page-header__text">
                    <h1>
                        <?php esc_html_e( 'RS Manager Dashboard', 'race-series-manager' ); ?>
                        <span class="rsm-version-badge"><?php
                            /* translators: %s: plugin version number */
                            echo esc_html( sprintf( __( 'Version %s', 'race-series-manager' ), RSM_PLUGIN_VERSION ) );
                        ?></span>
                    </h1>
                    <p class="rsm-page-header__desc"><?php esc_html_e( 'Manage events, races, results, shortcodes, and tools from one place.', 'race-series-manager' ); ?></p>
                </div>
            </div>
            <div class="rsm-page-header__actions">
                <a class="button button-primary" href="<?php echo esc_url( admin_url( 'post-new.php?post_type=cmt_event' ) ); ?>"><span class="dashicons dashicons-plus-alt2" aria-hidden="true"></span><?php esc_html_e( 'Add new Event', 'race-series-manager' ); ?></a>
                <?php if ( $can_manage ) : ?>
                    <a class="button" href="<?php echo esc_url( $settings_url ); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Settings', 'race-series-manager' ); ?></a>
                <?php endif; ?>
                <a class="button" href="<?php echo esc_url( $help_url ); ?>"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span><?php esc_html_e( 'Help', 'race-series-manager' ); ?></a>
            </div>
        </header>
        <hr class="wp-header-end" />

        <div class="rsm-stat-row">
            <?php
            rsm_render_dashboard_stat_tile( 'cmt_event', __( 'Published events', 'race-series-manager' ), 'calendar-alt', __( 'Manage events', 'race-series-manager' ) );
            rsm_render_dashboard_stat_tile( 'cmt_race', __( 'Published races', 'race-series-manager' ), 'location-alt', __( 'Manage races', 'race-series-manager' ) );
            rsm_render_dashboard_stat_tile( 'cmt_result', __( 'Published results', 'race-series-manager' ), 'awards', __( 'Manage results', 'race-series-manager' ) );
            ?>
            <a class="rsm-stat-tile <?php echo $pdf_ready ? 'is-ok' : 'is-warning'; ?>" href="#rsm-tab-tools" data-rsm-tab-link="tools">
                <span class="rsm-stat-tile__icon dashicons dashicons-media-document" aria-hidden="true"></span>
                <span class="rsm-stat-tile__body">
                    <span class="rsm-stat-tile__value rsm-stat-tile__value--text"><?php echo $pdf_ready ? esc_html__( 'Ready', 'race-series-manager' ) : esc_html__( 'Needs attention', 'race-series-manager' ); ?></span>
                    <span class="rsm-stat-tile__label"><?php esc_html_e( 'PDF generator', 'race-series-manager' ); ?></span>
                    <span class="rsm-stat-tile__meta"><?php esc_html_e( 'Dompdf status', 'race-series-manager' ); ?></span>
                </span>
            </a>
        </div>

        <div class="rsm-tabs" role="tablist" aria-label="<?php esc_attr_e( 'RS Manager Dashboard', 'race-series-manager' ); ?>">
            <button type="button" class="rsm-tab" role="tab" id="rsm-tab-btn-overview" aria-controls="rsm-tab-overview" data-rsm-tab="overview"><span class="dashicons dashicons-dashboard" aria-hidden="true"></span><?php esc_html_e( 'Overview', 'race-series-manager' ); ?></button>
            <button type="button" class="rsm-tab" role="tab" id="rsm-tab-btn-shortcodes" aria-controls="rsm-tab-shortcodes" data-rsm-tab="shortcodes"><span class="dashicons dashicons-shortcode" aria-hidden="true"></span><?php esc_html_e( 'Shortcodes', 'race-series-manager' ); ?></button>
            <button type="button" class="rsm-tab" role="tab" id="rsm-tab-btn-tools" aria-controls="rsm-tab-tools" data-rsm-tab="tools"><span class="dashicons dashicons-admin-tools" aria-hidden="true"></span><?php esc_html_e( 'Settings & Tools', 'race-series-manager' ); ?></button>
            <button type="button" class="rsm-tab" role="tab" id="rsm-tab-btn-help" aria-controls="rsm-tab-help" data-rsm-tab="help"><span class="dashicons dashicons-sos" aria-hidden="true"></span><?php esc_html_e( 'Help', 'race-series-manager' ); ?></button>
        </div>

        <section id="rsm-tab-overview" class="rsm-tab-panel" role="tabpanel" aria-labelledby="rsm-tab-btn-overview">
            <div class="rsm-grid">
                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Shortcuts', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Create content fast', 'race-series-manager' ); ?></h2>
                    </div>
                    <ul class="rsm-action-list">
                        <li><a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=cmt_event' ) ); ?>"><span class="dashicons dashicons-calendar-alt" aria-hidden="true"></span><?php esc_html_e( 'Add new Event', 'race-series-manager' ); ?></a></li>
                        <li><a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=cmt_race' ) ); ?>"><span class="dashicons dashicons-location-alt" aria-hidden="true"></span><?php esc_html_e( 'Add new Race', 'race-series-manager' ); ?></a></li>
                        <li><a href="<?php echo esc_url( admin_url( 'post-new.php?post_type=cmt_result' ) ); ?>"><span class="dashicons dashicons-awards" aria-hidden="true"></span><?php esc_html_e( 'Add new Result', 'race-series-manager' ); ?></a></li>
                        <?php if ( $can_manage ) : ?>
                            <li><a href="<?php echo esc_url( $settings_url ); ?>"><span class="dashicons dashicons-admin-generic" aria-hidden="true"></span><?php esc_html_e( 'Open settings', 'race-series-manager' ); ?></a></li>
                        <?php endif; ?>
                        <li><a href="<?php echo esc_url( $help_url ); ?>"><span class="dashicons dashicons-editor-help" aria-hidden="true"></span><?php esc_html_e( 'Open help', 'race-series-manager' ); ?></a></li>
                    </ul>
                </div>

                <div class="rsm-card rsm-card--accent">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Widgets & banners', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Front page tools', 'race-series-manager' ); ?></h2>
                    </div>
                    <p><?php esc_html_e( 'Use the race showcase and event banner widgets to highlight your schedule anywhere on the site.', 'race-series-manager' ); ?></p>
                    <ul class="rsm-list">
                        <li><?php esc_html_e( 'Race showcase widget or [rsm_race_showcase] shortcode with event, count, and optional title.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Event banner widget or [rsm_event_banner] shortcode for countdowns and action buttons.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Race profiles widget or [rsm_race_profiles] shortcode: one elevation profile, tap a race to see it.', 'race-series-manager' ); ?></li>
                    </ul>
                    <p class="rsm-note"><?php esc_html_e( 'Shortcode boxes on Event and Race edit screens include ready-to-copy embeds.', 'race-series-manager' ); ?></p>
                </div>

                <div class="rsm-card rsm-card--wide rsm-brand-card">
                    <img src="<?php echo esc_url( RSM_PLUGIN_URL . 'assets/images/rsm-branding.svg' ); ?>" alt="<?php esc_attr_e( 'Race Series Manager logo', 'race-series-manager' ); ?>" class="rsm-brand-card__logo" width="160" height="144" />
                    <div class="rsm-brand-card__copy">
                        <h2><?php esc_html_e( 'Race Series Manager', 'race-series-manager' ); ?></h2>
                        <p class="rsm-brand-card__tagline"><?php esc_html_e( 'Quick setup, flexible shortcodes, and printable details for race directors.', 'race-series-manager' ); ?></p>
                        <ul class="rsm-check-list">
                            <li><?php esc_html_e( 'One dashboard for events, races, and results.', 'race-series-manager' ); ?></li>
                            <li><?php esc_html_e( 'Widgets and banners that highlight the next start line.', 'race-series-manager' ); ?></li>
                            <li><?php esc_html_e( 'Export, import, and PDF tools ready for race week.', 'race-series-manager' ); ?></li>
                        </ul>
                        <a class="button" href="<?php echo esc_url( $help_url ); ?>"><?php esc_html_e( 'View docs & help', 'race-series-manager' ); ?></a>
                    </div>
                </div>
            </div>
        </section>

        <section id="rsm-tab-shortcodes" class="rsm-tab-panel" role="tabpanel" aria-labelledby="rsm-tab-btn-shortcodes">
            <div class="rsm-grid rsm-grid--main-side">
                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Displays', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Embed shortcodes', 'race-series-manager' ); ?></h2>
                    </div>
                    <ul class="rsm-code-list">
                        <?php foreach ( $shortcodes as $shortcode ) : ?>
                            <li>
                                <div class="rsm-code-list__row">
                                    <code><?php echo esc_html( $shortcode[0] ); ?></code>
                                    <button type="button" class="button button-small rsm-copy" data-rsm-copy="<?php echo esc_attr( $shortcode[0] ); ?>" data-rsm-copied="<?php esc_attr_e( 'Copied!', 'race-series-manager' ); ?>"><?php esc_html_e( 'Copy', 'race-series-manager' ); ?></button>
                                </div>
                                <span class="rsm-code-list__desc"><?php echo esc_html( $shortcode[1] ); ?></span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <p class="rsm-note"><?php esc_html_e( 'Each Event or Race edit screen also includes copy-ready shortcode buttons.', 'race-series-manager' ); ?></p>
                </div>

                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Ordering & cloning', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Quick tips', 'race-series-manager' ); ?></h2>
                    </div>
                    <ul class="rsm-list">
                        <li><?php esc_html_e( 'Use the ID and Order columns on Events, Races, and Results lists to sort items.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Set the Order value via Page Attributes to control manual ordering.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Clone actions duplicate Events or Races (including metadata) as drafts.', 'race-series-manager' ); ?></li>
                    </ul>
                </div>
            </div>
        </section>

        <section id="rsm-tab-tools" class="rsm-tab-panel" role="tabpanel" aria-labelledby="rsm-tab-btn-tools">
            <div class="rsm-grid">
                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Configuration', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Settings overview', 'race-series-manager' ); ?></h2>
                    </div>
                    <ul class="rsm-list">
                        <li><?php esc_html_e( 'Customize event overview button labels and choose whether links open in a new tab.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Toggle event overview excerpts on or off.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Pick the plugin theme (light, dark, green, autumn or summer) for plugin styling.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Set event date, time, and optional banner date label on each event for countdowns.', 'race-series-manager' ); ?></li>
                    </ul>
                    <?php if ( $can_manage ) : ?>
                        <div class="rsm-card__footer">
                            <a class="button button-primary" href="<?php echo esc_url( $settings_url ); ?>"><?php esc_html_e( 'Open full settings', 'race-series-manager' ); ?></a>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'PDF generator', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Dompdf status', 'race-series-manager' ); ?></h2>
                    </div>
                    <?php if ( ! empty( $dompdf_status ) ) : ?>
                        <ul class="rsm-status-list">
                            <li><span><?php esc_html_e( 'Autoloader path:', 'race-series-manager' ); ?></span><?php echo rsm_admin_status_pill( $dompdf_status['autoload_exists'], __( 'Found', 'race-series-manager' ), __( 'Missing', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?></li>
                            <li><span><?php esc_html_e( 'Readable:', 'race-series-manager' ); ?></span><?php echo rsm_admin_status_pill( $dompdf_status['autoload_readable'], __( 'Yes', 'race-series-manager' ), __( 'No', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
                            <li><span><?php esc_html_e( 'Loaded:', 'race-series-manager' ); ?></span><?php echo rsm_admin_status_pill( $dompdf_status['dompdf_loaded'], __( 'Yes', 'race-series-manager' ), __( 'No', 'race-series-manager' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?></li>
                            <?php if ( ! empty( $dompdf_status['version'] ) ) : ?>
                                <li><span><?php esc_html_e( 'Version:', 'race-series-manager' ); ?></span><strong><?php echo esc_html( $dompdf_status['version'] ); ?></strong></li>
                            <?php endif; ?>
                        </ul>
                        <p class="rsm-note"><?php echo esc_html( $dompdf_status['message'] ); ?></p>
                    <?php else : ?>
                        <p class="rsm-note"><?php esc_html_e( 'Status data is unavailable right now.', 'race-series-manager' ); ?></p>
                    <?php endif; ?>
                </div>

                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Exports', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Backup your setup', 'race-series-manager' ); ?></h2>
                    </div>
                    <div class="rsm-tool">
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsm-tool__actions">
                            <?php wp_nonce_field( 'rsm_export_data' ); ?>
                            <input type="hidden" name="action" value="rsm_export_data" />
                            <?php submit_button( esc_html__( 'Export all data', 'race-series-manager' ), 'primary', 'submit', false ); ?>
                            <?php if ( class_exists( 'ZipArchive' ) ) : ?>
                                <?php submit_button( esc_html__( 'Export with files (ZIP)', 'race-series-manager' ), 'secondary', 'rsm_export_zip', false ); ?>
                            <?php endif; ?>
                        </form>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsm-tool__actions">
                            <?php wp_nonce_field( 'rsm_export_settings' ); ?>
                            <input type="hidden" name="action" value="rsm_export_settings" />
                            <?php submit_button( esc_html__( 'Export settings', 'race-series-manager' ), 'secondary', 'submit', false ); ?>
                        </form>
                    </div>
                </div>

                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Imports', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Restore from a file', 'race-series-manager' ); ?></h2>
                    </div>
                    <div class="rsm-tool">
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=rsm_import_data' ) ); ?>" enctype="multipart/form-data" class="rsm-tool__form">
                            <?php wp_nonce_field( 'rsm_import_data' ); ?>
                            <input type="hidden" name="action" value="rsm_import_data" />
                            <label for="rsm_data_import_dashboard" class="rsm-tool__label"><?php esc_html_e( 'Import full data file', 'race-series-manager' ); ?></label>
                            <input type="file" name="rsm_data_import" id="rsm_data_import_dashboard" class="rsm-file" accept=".json,.zip,application/json,application/zip" />
                            <?php rsm_render_import_size_hint(); ?>
                            <label for="rsm_data_import_dashboard_update" class="rsm-checkbox">
                                <input type="checkbox" name="rsm_import_update" id="rsm_data_import_dashboard_update" value="1" />
                                <?php esc_html_e( 'Update existing items (matched by slug) instead of skipping them', 'race-series-manager' ); ?>
                            </label>
                            <?php submit_button( esc_html__( 'Import all data', 'race-series-manager' ), 'primary', 'submit', false ); ?>
                        </form>
                        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=rsm_import_settings' ) ); ?>" enctype="multipart/form-data" class="rsm-tool__form">
                            <?php wp_nonce_field( 'rsm_import_settings' ); ?>
                            <input type="hidden" name="action" value="rsm_import_settings" />
                            <label for="rsm_settings_import_dashboard" class="rsm-tool__label"><?php esc_html_e( 'Import settings file', 'race-series-manager' ); ?></label>
                            <input type="file" name="rsm_settings_import" id="rsm_settings_import_dashboard" class="rsm-file" accept="application/json" />
                            <?php submit_button( esc_html__( 'Import settings', 'race-series-manager' ), 'secondary', 'submit', false ); ?>
                        </form>
                    </div>
                </div>
            </div>
        </section>

        <section id="rsm-tab-help" class="rsm-tab-panel" role="tabpanel" aria-labelledby="rsm-tab-btn-help">
            <div class="rsm-grid">
                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Editing tips', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Events & races', 'race-series-manager' ); ?></h2>
                    </div>
                    <ul class="rsm-list">
                        <li><?php esc_html_e( 'Attach races to their parent event and publish when ready.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Set race hero images to show or hide the featured banner per race.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Provide start and finish Google Maps links so labels become clickable.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Add event date/time and an optional banner date label for countdown banners.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Upload route map and elevation images for printable route details.', 'race-series-manager' ); ?></li>
                    </ul>
                </div>

                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Frontend behavior', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'What visitors see', 'race-series-manager' ); ?></h2>
                    </div>
                    <ul class="rsm-list">
                        <li><?php esc_html_e( 'Race galleries open in a keyboard-friendly lightbox with navigation arrows.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Aid-station and route map print buttons offer quick printable views.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Event banners hide the countdown automatically after race day passes.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'Race lists on events appear as prominent buttons for easy navigation.', 'race-series-manager' ); ?></li>
                    </ul>
                </div>

                <div class="rsm-card">
                    <div class="rsm-card__header">
                        <span class="rsm-card__kicker"><?php esc_html_e( 'Troubleshooting', 'race-series-manager' ); ?></span>
                        <h2><?php esc_html_e( 'Common fixes', 'race-series-manager' ); ?></h2>
                    </div>
                    <ul class="rsm-list">
                        <li><?php esc_html_e( 'If a shortcode is blank, confirm the slug/ID is correct and published.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'If buttons disappear, fill in registration/participants/live URLs on the event.', 'race-series-manager' ); ?></li>
                        <li><?php esc_html_e( 'If PDF generation fails, confirm /lib/dompdf/autoload.inc.php exists and is readable.', 'race-series-manager' ); ?></li>
                    </ul>
                </div>
            </div>
        </section>
    </div>
    <?php
}
