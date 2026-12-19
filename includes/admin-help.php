<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Register the RS Manager Help submenu.
 */
function rsm_register_help_submenu() {
    add_submenu_page(
        'rsm-manager',
        esc_html__( 'RS Manager Help', 'race-series-manager' ),
        esc_html__( 'Help', 'race-series-manager' ),
        'edit_posts',
        'rsm-help',
        'rsm_render_help_page'
    );
}
add_action( 'admin_menu', 'rsm_register_help_submenu', 31 );

/**
 * Render the backend help page populated with inline guidance.
 */
function rsm_render_help_page() {
    if ( ! current_user_can( 'edit_posts' ) ) {
        return;
    }
    $content  = '<h2>' . esc_html__( 'Getting Started', 'race-series-manager' ) . '</h2>';
    $content .= '<p>' . esc_html__( 'Use the RS Manager menu to create Events and Races, attach races to their parent event, and publish when ready. Page Attributes let you set a numeric “Order” that controls manual ordering in admin lists.', 'race-series-manager' ) . '</p>';

    $content .= '<h2>' . esc_html__( 'Shortcodes', 'race-series-manager' ) . '</h2>';
    $content .= '<ul>';
    $content .= '<li><code>[rsm_event_overview event_slug="my-event" show_excerpt="true"]</code> ' . esc_html__( 'shows an event with its races, action buttons, race dates/times, and optional excerpts. Use event_id as an alternative parameter.', 'race-series-manager' ) . '</li>';
    $content .= '<li><code>[rsm_event_link id="123"]</code> ' . esc_html__( 'outputs a link to a specific event.', 'race-series-manager' ) . '</li>';
    $content .= '<li><code>[rsm_race_link id="456"]</code> ' . esc_html__( 'outputs a link to a specific race.', 'race-series-manager' ) . '</li>';
    $content .= '<li><code>[rsm_race_showcase event="123" count="4" title="Featured races"]</code> ' . esc_html__( 'embeds the race showcase grid used by the widget so you can drop it onto any page.', 'race-series-manager' ) . '</li>';
    $content .= '<li><code>[rsm_race_profiles event="123"]</code> ' . esc_html__( 'shows one elevation profile with the event’s races as a list; tapping a race animates the profile into that race’s GPX profile, with start and finish names from the race. Optional: race (shown first), title, bg and fill (hex colours). Also available as the “RS Manager: Race Profiles” widget.', 'race-series-manager' ) . '</li>';
    $content .= '<li><code>[rsm_race_profiles_cards event="123"]</code> ' . esc_html__( 'shows the race profile and the race cards in one block: the profile and the chosen race’s details on top, a photo card per race below; tapping a card shows that race’s profile. On phones the cards scroll sideways. Also available as the “RS Manager: Race Profiles & Cards” widget.', 'race-series-manager' ) . '</li>';
    $content .= '<li><code>[rsm_event_banner event="123" title="Race weekend"]</code> ' . esc_html__( 'outputs the countdown banner with Registration, Participants, and Live buttons for the selected event.', 'race-series-manager' ) . '</li>';
    $content .= '<li><code>[rsm_events show="upcoming" limit="6"]</code> ' . esc_html__( 'lists all events as cards with image, dates, start location, races and the Registration button, like the /events/ page. show = all, upcoming or past; limit = most events per section; featured="no" turns off the wide card for the next event.', 'race-series-manager' ) . '</li>';
    $content .= '</ul>';
    $content .= '<p>' . esc_html__( 'Event and Race edit screens include a “Shortcodes” box with copy-to-clipboard buttons you can paste into pages or posts.', 'race-series-manager' ) . '</p>';

    $content .= '<h2>' . esc_html__( 'Settings', 'race-series-manager' ) . '</h2>';
    $content .= '<ul>';
    $content .= '<li>' . esc_html__( 'Customize event overview button labels (Registration, Participants, Live, Results, Gallery).', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Toggle showing event excerpts in the overview table.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Choose whether action links open in a new tab.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Pick the plugin theme (light, dark, green, autumn or summer) to match your site.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Tick “Show event information as tabs” (Settings → Display) to show the event page sections (info, race announcement, rules, schedule, access, travel) one at a time, chosen with the buttons above them. Unchecked, all sections are shown one below the other.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Tick “Show upcoming events in sidebar” (Settings → Display) to list the next five upcoming events, with title and date, in a box below the summary on event and race pages. The event being viewed is left out, only events in the visitor’s language are listed with Polylang, and the box is hidden when there is nothing to show. Its heading can be changed and translated like the button labels.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Under Settings → REST API & embeds, choose what the WordPress REST API shares: Events, Races and Results, and with “Expose GPX routes in REST” whether each race’s GPX file and route download URL are included in the Races data (on by default, for the mobile app). Turning it off only removes them from the API; the GPX file stays public in the Media Library and the race page download button keeps working.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Export settings to JSON for backups or import them from another site via the Settings page.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Export or import all Events, Races, Results, and settings together from the Settings page for quick migrations.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Choose “Export with files (ZIP)” to carry the images, PDFs and GPX files too. When importing, you can update existing items (matched by slug) instead of skipping them.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'A large export is sent to the new site in parts, so it imports even when the host accepts only small uploads. Keep the page open until the Settings page shows the result.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'With Polylang on both sites, the export also carries each item’s language, its translation links and the translations of the button labels. Before importing, add the same languages on the new site and tick the same post types under Languages → Settings → Custom post types.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'To start from scratch, use “Delete all plugin data” in the Danger zone (Settings → Backup & tools). It permanently deletes every Event, Race and Result (all languages, drafts and trash), the settings and the cached booklets, after you type YES. Tick the box to also delete their Media Library files; files other content still uses are kept. Export your data first.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Review the “PDF Generator Status” panel to confirm the bundled Dompdf library is available.', 'race-series-manager' ) . '</li>';
    $content .= '</ul>';

    $content .= '<h2>' . esc_html__( 'Admin Lists & Ordering', 'race-series-manager' ) . '</h2>';
    $content .= '<ul>';
    $content .= '<li>' . esc_html__( 'ID and Order columns appear on Events, Races, and Results list tables and can be sorted.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Set the Order value via Page Attributes when editing a post to control manual ordering.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Clone row actions let you duplicate Events or Races as drafts, including metadata and taxonomies.', 'race-series-manager' ) . '</li>';
    $content .= '</ul>';

    $content .= '<h2>' . esc_html__( 'Race & Event Pages', 'race-series-manager' ) . '</h2>';
    $content .= '<ul>';
    $content .= '<li>' . esc_html__( 'Race galleries open in a lightbox with previous/next navigation and keyboard support.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Set the Event date (and optional time) on the event edit screen; banners use it for the countdown and display.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Provide an optional banner date label to override what shows next to the countdown (helpful for multi-day events).', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Add Google Maps links for race start and finish points to make the labels clickable on the race page.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Use the Hero image toggle on races to show or hide the featured image banner.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Event overview tables show races with dates, times, and configured action buttons that honor settings.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Add a Gallery URL on the event edit screen (under Live tracking) to show a Gallery button below Results on the event and race pages, the event overview, the event banner and the events page. It is hidden when the field is empty.', 'race-series-manager' ) . '</li>';
    $content .= '</ul>';

    $content .= '<h2>' . esc_html__( 'Route, map & aid stations', 'race-series-manager' ) . '</h2>';
    $content .= '<ul>';
    $content .= '<li>' . esc_html__( 'Upload the race GPX file under “Race media & map”, then tick whether to show an interactive map and/or an elevation profile from it on the race page.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Add aid stations and cut-offs one row per station (Station, KM, D+, D-, Cut-off). Every value is typed by hand; nothing is taken from the GPX file.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Aid stations appear as a table on the race page and in the PDF booklet, and as ▼ markers by KM on the GPX map and elevation profiles.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Set the Race status (Scheduled, Postponed, Cancelled, Sold out) to show a badge on the race and event pages.', 'race-series-manager' ) . '</li>';
    $content .= '</ul>';

    $content .= '<h2>' . esc_html__( 'Results', 'race-series-manager' ) . '</h2>';
    $content .= '<ul>';
    $content .= '<li>' . esc_html__( 'On a Result, paste or load the CSV exported from your timing system (first row = column names). Visitors get a searchable table with race, category and gender filters.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Place a results table anywhere with the [rsm_results_table id="123"] shortcode.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'The results page (opened by the Results button) shows a year dropdown with one button beside it instead of a list of every year (Settings → Results year dropdown). The button follows the chosen year: “Open results page” when that year has a CSV results table or an external results link, “Open results PDF” when it only has a PDF.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'With Polylang, tick Results under Languages → Settings → Custom post types to translate them. The results page shows each result in the visitor’s language, or the original when it has no translation.', 'race-series-manager' ) . '</li>';
    $content .= '</ul>';

    $content .= '<h2>' . esc_html__( 'Homepage widgets', 'race-series-manager' ) . '</h2>';
    $content .= '<ul>';
    $content .= '<li>' . esc_html__( 'Add the “RS Manager: Race Showcase” widget in Appearance → Widgets to highlight races on your front page.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Choose the parent Event from the dropdown and the number of races to show; races follow your manual order.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Race cards reuse each race’s featured image (or the default race image) and show distance, elevation, and a details link.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Use the [rsm_race_showcase] shortcode with the same attributes (event, count, optional title) anywhere a widget is not available.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'Add the “RS Manager: Event Banner” widget for a wide countdown banner with Registration/Participants/Live buttons, or drop the [rsm_event_banner] shortcode anywhere on your site.', 'race-series-manager' ) . '</li>';
    $content .= '</ul>';

    $content .= '<h2>' . esc_html__( 'PDF Booklet', 'race-series-manager' ) . '</h2>';
    $content .= '<p>' . esc_html__( 'The “Race booklet” button on the race page creates a printable, magazine-style A4 PDF in the colour of the plugin theme: race details and key numbers, the uploaded static map image, an elevation profile drawn from the GPX file (km markers every 5 km, aid stations marked), the aid-station table, the event schedule split by day and the contact details. If the GPX file has no elevation, the uploaded elevation image is used.', 'race-series-manager' ) . '</p>';
    $content .= '<p>' . esc_html__( 'The PDF generator relies on the bundled Dompdf library. If generation fails, check the status panel in settings and reinstall the /lib/dompdf directory if needed.', 'race-series-manager' ) . '</p>';

    $content .= '<h2>' . esc_html__( 'Troubleshooting', 'race-series-manager' ) . '</h2>';
    $content .= '<ul>';
    $content .= '<li>' . esc_html__( 'If shortcodes render blank, verify the Event or Race slug/ID is correct and published.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'If buttons disappear, confirm the link fields are filled on the event edit screen and saved.', 'race-series-manager' ) . '</li>';
    $content .= '<li>' . esc_html__( 'For Dompdf errors, ensure /lib/dompdf/autoload.inc.php exists and is readable.', 'race-series-manager' ) . '</li>';
    $content .= '</ul>';
    ?>
    <div class="wrap rsm-help-wrap">
        <h1><?php esc_html_e( 'RS Manager Help', 'race-series-manager' ); ?></h1>
        <?php if ( $content ) : ?>
            <div class="rsm-help-content">
                <?php echo $content; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
            </div>
        <?php else : ?>
            <div class="notice notice-warning inline">
                <p><?php esc_html_e( 'Help content is unavailable.', 'race-series-manager' ); ?></p>
            </div>
        <?php endif; ?>
    </div>
    <style>
        .rsm-help-content h1,
        .rsm-help-content h2,
        .rsm-help-content h3,
        .rsm-help-content h4,
        .rsm-help-content h5,
        .rsm-help-content h6 {
            margin-top: 1.5em;
        }

        .rsm-help-content ul,
        .rsm-help-content ol {
            margin-left: 1.4em;
        }

        .rsm-help-content code {
            background: #f6f7f7;
            padding: 0.15em 0.35em;
            border-radius: 3px;
        }

        .rsm-help-content pre {
            background: #f6f7f7;
            padding: 12px;
            border-radius: 4px;
            overflow: auto;
            white-space: pre-wrap;
        }
    </style>
    <?php
}
