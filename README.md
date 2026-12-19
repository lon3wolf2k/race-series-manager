# Race Series Manager – WordPress Plugin

Race Series Manager is a lightweight WordPress plugin for organizing and displaying running and cycling events (road, trail, mountain, MTB and more) and their races. It lets you create events, add multiple races, and easily embed registration forms, results, participant lists, and live timing via iframe or external links.

## Version & author

- **Version:** 1.43
- **Author:** lon3wolf (lon3wolf2k@gmail.com)

## Key features

- Create and manage events with multiple race distances and dates.
- Add rich race metadata (distance, elevation, categories, terrain, etc.).
- Automatic buttons and layout blocks on event and race pages.
- Countdown timers for upcoming races (widgets and event pages).
- Front-end results display with lightbox galleries.
- Shortcodes for showcasing events, races, banners, and results on any page.
- Widgets for race showcases and event banners with theme-aware styling.
- PDF race booklet (via bundled Dompdf), cached between downloads: a printable, magazine-style A4 layout in the colour of the plugin theme, with the race details and key numbers, the uploaded static map image, an elevation profile drawn from the GPX file with km markers every 5 km and aid stations marked, the aid-station table, the schedule split by day and the contact details.
- Race status (scheduled, postponed, cancelled, sold out) with badges on the site.
- Interactive route map and elevation profile from the race GPX file (bundled Leaflet, OpenStreetMap tiles), each with its own checkbox, with aid stations shown as ▼ markers.
- Aid stations and cut-offs edited row by row (Station, KM, D+, D-, Cut-off), shown as a printable table on the race page and in the booklet.
- Searchable per-runner results tables imported from CSV, with race/category/gender filters.
- schema.org `SportsEvent` structured data and "Add to calendar" (.ics and Google Calendar) buttons.
- Admin dashboard and settings organised in tabs and cards (Overview, Shortcodes, Tools, Help; Display, REST API & embeds, Backup & tools).
- *Delete all plugin data* tool (Settings → Backup & tools → Danger zone) with YES confirmation, to start from scratch.
- Export/import of all Events, Races, Results and settings to another site, as JSON (files fetched from their address) or as a ZIP that carries the images, PDFs and GPX files. Import can update existing items (matched by slug) instead of skipping them, and sends large files in parts, so the host's upload limit does not matter. With Polylang active on both sites, the export also carries each item's language, its translation links and the translations of the button labels.
- REST API integration for external consumption of race data. Races can be shared with or without their GPX routes (*Expose GPX routes in REST*, on by default).
- Translation-ready with `.po`/`.mo` files in `/languages`.
- Polylang support: Events, Races and Results can be translated (Results appear under Languages > Settings > Custom post types). The results page shows each result in the visitor's language, or the original when it has no translation.
- Theme-friendly frontend styles with selectable light/dark/green/autumn/summer themes.

## Requirements

- WordPress 6.0 or newer.
- PHP 7.4 or newer.

## Installation

1. Upload the `race-series-manager` folder to the `/wp-content/plugins/` directory or install via the WordPress plugin uploader.
2. Activate the plugin through the **Plugins** menu in WordPress.
3. Go to **RS Manager** in the admin sidebar to configure settings and manage events/races.

## Usage

- **Events & Races:** Create events (`cmt_event`) and attach one or more races (`cmt_race`) with full metadata.
- **Gallery link:** Fill the Gallery URL on the event edit screen to add a Gallery button below Results; it stays hidden while the field is empty.
- **Results:** Add results (`cmt_result`) and display them via shortcodes or the built-in results layout.
- **Shortcodes & Widgets:** Use the provided shortcodes and widgets to place showcases, banners, and countdowns anywhere on your site.
- **Results year dropdown:** The results page shows a year dropdown with one button beside it instead of a list of every year; the button opens the chosen year's results page (CSV table or external link) or its PDF and changes on its own when another year is picked. Setting *Results year dropdown*.
- **Results tables:** On a result record, paste or load the CSV from your timing system (first row = column names). Visitors open it from the event results page, or place it anywhere with `[rsm_results_table id="123"]`.
- **Aid stations & cut-offs:** In the race details, add one row per station (Station, KM, D+, D-, Cut-off), all typed by hand; add, remove and reorder rows. They show as a printable table on the race page and in the PDF booklet. Nothing is taken from the GPX file.
- **Route map & profile:** Upload the race GPX file under *Race media & map* and tick "Show an interactive map…" and/or "Show an elevation profile…". Aid stations with a KM value are marked on both. A separate checkbox shows or hides the uploaded elevation image on the race page. The plugin allows `.gpx` uploads in the media library; GPX files that contain scripts or embedded HTML are refused.
- **PDF Booklet:** The "Race booklet" button on the race page creates the PDF. The elevation profile is drawn from the GPX file when it has elevation data; otherwise the uploaded elevation image is used. The map is the uploaded static map image. Bundled Dompdf is used if no system version is available.
- **Event information as tabs:** With *Show event information as tabs* ticked (**RS Manager > Settings > Display**, on by default) the event page shows one section at a time (Info, Race announcement, Rules, Schedule, Access, Travel) and the buttons above them switch between them, instead of one long page. Links such as `#event-rules` open that tab directly. Without JavaScript, when printing, or with the setting unchecked, all sections are shown one below the other as before.
- **Upcoming events in the sidebar:** Tick *Show upcoming events in sidebar* under **RS Manager > Settings > Display** to add a box below the summary on event and race pages with the next five upcoming events (linked title and date). The event being viewed is left out, Polylang keeps the list to the visitor's language, and the box is hidden when there is nothing to show. The heading ("Upcoming events") can be changed and translated with Polylang like the button labels; the number can be changed with the `rsm_sidebar_upcoming_events_limit` filter.
- **Events page:** `/events/` lists all events as cards: image, dates, start location, races with distance and D+, race status, the Registration button and a link to the event. The next event is shown as a wide card; past events follow in their own section with a Results button when results exist. Place the same list on any page with `[rsm_events]` (`show="all|upcoming|past"`, `limit`, `featured="no"`). A theme's own `archive-cmt_event.php` still wins.
- **Mobile app API:** `GET /wp-json/rsm/v1/app/events?lang=en|el&when=upcoming|past|all` returns the published events of one language with their races nested inside: dates (ISO 8601), schedule and other sections as HTML, links, and per race the distance (km) and ascent (m) as numbers, start/finish, status, aid stations as rows, the GPX file (address, size, last change) and a `modified` time for syncing. A race linked to the event in another language, or not yet translated, is still listed. The response has an ETag, so an app can ask again with `If-None-Match` and get `304` when nothing changed. It follows the REST API settings (Events, Races, GPX routes). With Polylang the default is the site's default language; an unknown `lang` gives `400`. The standard `/wp/v2/cmt_event` and `/wp/v2/cmt_race` now also show the RS Manager fields under `meta`.
- **Offline map for the app:** Under **RS Manager > Settings > Offline map** upload one `.pmtiles` file (PMTiles v3) of the area. It is sent in parts, so the host's upload limit does not matter (up to 2 GB, change with the `rsm_offline_map_max_size` filter). Each upload gets a new file name and version number; the old file is deleted. The app finds the address, version, size, SHA-256, zoom levels and bounds at `GET /wp-json/rsm/v1/app/offline-map` and in the `offline_map` entry of the events response.
- **Flatsome UX Builder:** With the Flatsome theme, the shortcodes `[rsm_events]`, `[rsm_event_overview]`, `[rsm_race_showcase]`, `[rsm_race_profiles]`, `[rsm_event_banner]`, `[rsm_event_link]`, `[rsm_race_link]` and `[rsm_results_table]` appear as elements in the UX Builder under *Race Series Manager*, with their settings as fields: events, races and Results are picked from a dropdown (with the language code when Polylang is active). The builder saves ordinary shortcodes, so pages keep working if Flatsome is switched off. With any other theme nothing changes. Element definitions can be changed with the `rsm_ux_builder_elements` filter.
- **Race profiles:** `[rsm_race_profiles event="123"]` (or the *RS Manager: Race Profiles* widget) shows one elevation profile and the event's races as a list; tap a race to see its profile. The profile comes from each race's GPX file (races without one show a note), start and finish names from *Start location* / *Finish location*, peak names from the aid stations. Optional: `race` (shown first), `title`, `bg` and `fill` (hex colours of the panel and the profile), `size="large"` for the tall panel instead of the compact banner-height one. Without `event`, on an event or race page it shows that event.
- **Themes:** Choose a frontend theme (light, dark, green, autumn, summer) under **RS Manager > Settings** to match your site style.

## Changelog

- **1.43** – Security check: password-protected Results records no longer appear in the results list, the year dropdown or the results table page. A race whose event is not public (draft, private, scheduled or with a password) no longer shows that event's title, links and buttons on the race page, and the PDF booklet leaves out that event's schedule, contact and logo (the booklet is cached for everyone).
- **1.42** – The year dropdown moved to the results page: the Results button on event pages, race pages, `[rsm_event_overview]` and the event banner is the plain button again, and the results page it opens shows a dropdown with the years and one button beside it (*Open results page* or *Open results PDF*, following the chosen year) instead of a long list of every year. A results table opened from there stays in the same tab. Setting *Results year dropdown* unchecked = the old list.
- **1.41** – Results year dropdown: instead of a plain Results button, event pages, race pages, `[rsm_event_overview]` and the event banner show a dropdown with the years that have results and a button beside it. The button changes with the chosen year: *Open results page* when that year has a CSV results table (or an external results link), *Open results PDF* when it only has a PDF. With one year there is no dropdown, only the year and the button. Turn it off under Settings (*Results year dropdown*) to get the old Results button that opens the list of all years.
- **1.40** – Race profiles widget is now compact by default, about the height of the event banner: race buttons on the left with a thin distance bar (the chosen race's bar fills its button), a low profile on the right with one-line summit labels. On phones the profile sits on top, buttons show race names only and distance/D+ move to the line below. The earlier tall panel is still available with `size="large"`.
- **1.39** – Event banner *Other events* buttons are now the same size as the action buttons (Registration etc.); on phones they stack one per row, full width, name left and date right.
- **1.38** – New *Race profiles* widget and shortcode `[rsm_race_profiles]`: one elevation profile with the event's races listed below it. Tapping a race morphs the profile into that race's GPX profile (shared height scale, so shorter races look smaller), with an animated bar, start and finish names from the race data (*Start location*, *Finish location*), the highest summits labelled with the aid-station name typed at that KM, and a line with start/finish, date, time and cut-off. Also a Flatsome UX Builder element. Greek translation.
- **1.37** – Event banner: Registration is the first button, solid red with white text; Gallery button hidden on the banner (setting *Show Gallery button on the event banner*); new *Other events* row below the buttons with a button per other event (title + date, e.g. 14/9), ordered by the event Order field then date (settings *Show other events on the event banner*, *Banner other events heading*, translatable with Polylang). Race showcase cards: race name in bold dark text that theme rules (e.g. Flatsome dark sections) can no longer turn white. Greek translation.
- **1.36** – Flatsome UX Builder: the plugin's seven shortcodes are UX Builder elements (group *Race Series Manager*) with settings fields and dropdowns for event, race and Results. Loaded only when Flatsome's builder runs; shortcodes unchanged. Greek translation.
- **1.35** – Mobile app: new `rsm/v1/app/config` (SOS switches and organizer contact, never cached), so the app picks up an SOS change every time it opens. `rsm/v1/app/events` now sends `Cache-Control: no-cache` instead of `public, max-age=300`.
- **1.34** – Mobile app: *112 on the SOS screen* on/off (default on). `rsm/v1/app/events` returns `sos_112`. Greek translation.
- **1.33** – Mobile app: *SOS button* on/off switch in the *Mobile app* settings section. `rsm/v1/app/events` returns `sos_enabled` (true/false); the app hides the SOS button when it is false. Greek translation.
- **1.32** – Mobile app: new *Mobile app* section under *REST API & embeds* for the organizer emergency phone (and a name shown with it). `rsm/v1/app/events` returns it as `emergency: {phone, name}` (null when empty) for the app's SOS button. Greek translation for the new texts.
- **1.31** – App API for the mobile app: new endpoint `rsm/v1/app/events` (events of one language with nested races, aid stations, GPX and modified times, ETag). `/wp/v2/cmt_event` and `/wp/v2/cmt_race` now include the registered RS Manager fields under `meta` (Events and Races gained 'custom-fields' support for the REST API; the classic Custom Fields box stays hidden). New *Offline map* settings tab to upload a `.pmtiles` file in parts, exposed at `rsm/v1/app/offline-map`. Greek translation for the new texts.
- **1.30** – New setting *Expose GPX routes in REST* (Settings → REST API & embeds, on by default, so nothing changes after updating). Unticked, the Races REST data leaves out `gpx_file_url`, `_rsm_race_gpx_file_id` and `_rsm_race_route_url`; the rest of the race data stays. The GPX file stays a public Media Library file and the race page download button still works.
- **1.29** – Race booklet: the introduction taken from the race description is removed; start, finish and route now sit in one row under the key-number cards.
- **1.28** – Race booklet redesigned in a magazine style that stays easy to print: white A4 pages with one accent colour that follows the plugin theme (darker shades for print on the dark, autumn and summer themes), a large title and key-number cards (distance, ascent, cut-off, stations), the first paragraph of the race description as an introduction next to start/finish, numbered sections, aid stations with km badges and highlighted cut-offs, the schedule split by day with the times in their own column (when written as headings with lists; otherwise shown as typed), and page numbers. Greek capitals are written without accents. Changing the theme refreshes cached booklets.
- **1.27** – Event page information as tabs: the Info, Race announcement, Rules, Schedule, Access and Travel sections are shown one at a time, chosen with the buttons above them, instead of one long page. New setting *Show event information as tabs* (Settings → Display, on by default; uncheck it for the old layout). Tabs work with the keyboard and screen readers, `#event-…` links open the right tab, printing shows every section, and the Info tab is left out when the event has no main text.
- **1.26** – The plugin description now says it is for running and cycling races in general, not only trail running. The *Open action links in new tab* setting now applies to every event action button: Registration, Participants, Live, Results and Gallery open in the same tab when it is unchecked and in a new tab when it is checked, on event pages, race pages, `[rsm_event_overview]`, the event banner and the `/events/` cards. Before, the event and race page sidebars always opened Results and Gallery in a new tab, and the `/events/` cards ignored the setting for them.
- **1.25** – *Import all data* works on hosts with a small upload limit: the browser sends the export (JSON or ZIP) in parts that fit under the limit, the files are added to the Media Library a few per request (with a progress bar), so neither the upload limit nor the PHP time limit stops a large ZIP; nothing needs changing on the server. Without JavaScript the form posts the whole file as before. Clearer messages: importing a full data export with *Import settings* imports only its settings and says to use *Import all data* (a ZIP is refused there); *Import all data* explains when the file holds only settings or no items; a file larger than the server accepts gives a message instead of a blank page or "The link you followed has expired".
- **1.24** – *Delete all plugin data* (Settings → Backup & tools → Danger zone) to start from scratch: removes every Event, Race and Result in every language and status (drafts and trash included) with all their fields, the plugin settings and the cached PDF booklets. Typing YES is required (checked on the server too), and the card offers an export first. An optional checkbox also deletes their images, PDFs and GPX files from the Media Library, keeping files that other content still uses. Uninstalling the plugin still keeps the data. Messages after importing settings or data now show on the Settings page.
- **1.23** – Registration button shows its label exactly as set in Settings (no forced capitals), also on race and event pages, and keeps the same size as the other buttons. On the event banner it is now a solid white button so it stands out on the orange end of the gradient.
- **1.22** – Upcoming events box in the sidebar of event and race pages, below the summary: the next five upcoming events with linked title and date, leaving out the event being viewed and following the Polylang language. Turned on or off with the new *Show upcoming events in sidebar* setting (Settings → Display), with its own translatable heading. On race pages the summary no longer sticks while scrolling when the box is shown, so it never covers it.
- **1.21** – Security: GPX files (uploads and imports) are now also read as XML and refused when they hide HTML/SVG code with character references or prefixed tags, carry processing instructions or script links. The Print buttons escape the page heading they copy into the print window. The race placeholder image shows a translated label and its colours again.
- **1.20** – Gallery button: a new Gallery URL field on the event edit screen (under Live tracking). When filled, a Gallery button appears right below Results on the event and race pages, in the event overview, the event banner and the events page cards. Its label can be changed (and translated with Polylang) like the other buttons; included in export/import and the REST API (`_rsm_event_gallery_url`).
- **1.19** – Events page: an event without its own image now borrows one from its Polylang translation, a race (or race translation) or the first race gallery image, before falling back to the placeholder. Balanced layout: one upcoming event is shown wide, two side by side, three or more as a wide card plus up to three columns.
- **1.18** – The map Print button on the race page no longer prints empty frames: it waits for the map and elevation images to load, then prints them together on one A4 landscape page.
- **1.17** – New events page (`/events/`) and `[rsm_events]` shortcode: event cards with image, date tile, "in N days", start location, races, status and the Registration button; upcoming and past events in separate sections.
- **1.16** – The Registration button stands out on race and event pages, the event overview and the event banner: filled call-to-action colour per theme, larger, bold, with an arrow.
- **1.15** – Export/import carries Polylang data (language, translation links, button label translations) when Polylang is active on both sites; nothing changes without Polylang.
- **1.14** – Help page, dashboard tips, plugin description and this README brought up to date with the latest features; Greek translation for the new texts.
- **1.13** – Aid-station ▼ markers on the booklet profile and on the race page map and profile; booklet profile stats line removed.
- **1.12** – Results can be translated with Polylang.
- **1.11** – Admin Dashboard and Settings redesigned with tabs and cards.
- **1.10** – Booklet headings stay with their content; profile axis starts at 0 m for small negative values.
- **1.09** – Booklet: Race access section removed.
- **1.08** – Booklet profile: no total km label at the end of the axis.
- **1.07** – Booklet profile: km markers every 5 km; stats line without distance.
- **1.06** – Booklet: elevation profile drawn from the GPX file.
- **1.05** – Separate checkboxes for the GPX map, the GPX elevation profile and the elevation image.
- **1.04** – Export/import with files (ZIP) and update of existing items by slug.
- **1.03** – GPX uploads allowed in the media library (scripts/HTML refused).
- **1.02** – Aid stations row editor.
- **1.01** – Bundled translation always loaded as a fallback.
- **1.0** – First release: events, races, results, shortcodes, widgets, PDF booklet, GPX map, CSV results tables, race status, calendar buttons, REST API, Greek translation.

## Support

For questions or issues, contact lon3wolf at **lon3wolf2k@gmail.com**. Bug reports and feature suggestions are welcome.
