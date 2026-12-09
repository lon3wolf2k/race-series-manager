<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Allowed HTML for race embed fields (iframe-based providers only).
 */
function rsm_race_get_allowed_embed_html() {
    return array(
        'iframe' => array(
            'src'             => true,
            'width'           => true,
            'height'          => true,
            'frameborder'     => true,
            'allow'           => true,
            'allowfullscreen' => true,
            'title'           => true,
            'loading'         => true,
            'referrerpolicy'  => true,
            'class'           => true,
        ),
    );
}

/**
 * Built-in iframe embed hostnames that are always allowed.
 *
 * Subdomains of these hosts are also permitted.
 *
 * @return string[]
 */
function rsm_race_get_default_embed_hosts() {
    return array(
        'plotaroute.com',
        'youtube.com',
        'youtube-nocookie.com',
        'youtu.be',
        'player.vimeo.com',
        'www.google.com',
        'maps.google.com',
        'openstreetmap.org',
    );
}

/**
 * List of allowed iframe embed hostnames.
 *
 * Built-in hosts plus any extra hosts from Settings > Map & video embeds,
 * filterable via `rsm_race_allowed_embed_hosts`.
 *
 * @return string[]
 */
function rsm_race_get_allowed_embed_hosts() {
    $hosts = rsm_race_get_default_embed_hosts();

    if ( function_exists( 'rsm_get_settings' ) && function_exists( 'rsm_parse_embed_host_list' ) ) {
        $settings = rsm_get_settings();
        $hosts    = array_merge( $hosts, rsm_parse_embed_host_list( $settings['embed_extra_hosts'] ) );
    }

    /**
     * Filter the hostnames allowed as iframe src in race map/video embeds.
     *
     * @param string[] $hosts Hostnames; subdomains of each are allowed too.
     */
    $hosts = apply_filters( 'rsm_race_allowed_embed_hosts', $hosts );

    return array_values( array_unique( array_filter( array_map( 'strtolower', (array) $hosts ) ) ) );
}

/**
 * Validate embed src against allowed schemes and host list.
 *
 * @param string $src Raw src value.
 * @return string Sanitized https URL or empty string when blocked.
 */
function rsm_race_sanitize_embed_src( $src ) {
    if ( empty( $src ) ) {
        return '';
    }

    // Allow scheme-relative URLs by normalizing them to https for validation.
    if ( strpos( $src, '//' ) === 0 ) {
        $src = 'https:' . $src;
    }

    $src = esc_url_raw( $src, array( 'https' ) );
    if ( empty( $src ) ) {
        return '';
    }

    $parts = wp_parse_url( $src );
    if ( empty( $parts['host'] ) ) {
        return '';
    }

    $host          = strtolower( $parts['host'] );
    $allowed_hosts = rsm_race_get_allowed_embed_hosts();

    foreach ( $allowed_hosts as $allowed_host ) {
        $allowed_host = strtolower( $allowed_host );

        if ( $host === $allowed_host ) {
            return $src;
        }

        $suffix = '.' . $allowed_host;
        if ( substr( $host, -strlen( $suffix ) ) === $suffix ) {
            return $src;
        }
    }

    return '';
}

/**
 * Rebuild iframe tag with sanitized attributes or drop if invalid.
 *
 * @param string|array $iframe_html Raw iframe markup after kses or preg_replace_callback match array.
 * @return string Sanitized iframe markup or empty string.
 */
function rsm_race_sanitize_iframe_tag( $iframe_html ) {
    if ( is_array( $iframe_html ) ) {
        $iframe_html = isset( $iframe_html[0] ) ? $iframe_html[0] : '';
    }

    if ( ! preg_match( '/<iframe\b([^>]*)>/i', $iframe_html, $matches ) ) {
        return '';
    }

    $attributes = wp_kses_hair( '<iframe ' . $matches[1] . '>', array( 'https' ) );

    if ( empty( $attributes['src']['value'] ) ) {
        return '';
    }

    $safe_src = rsm_race_sanitize_embed_src( $attributes['src']['value'] );
    if ( ! $safe_src ) {
        return '';
    }

    $allowed_keys = array(
        'src',
        'width',
        'height',
        'frameborder',
        'allow',
        'allowfullscreen',
        'title',
        'loading',
        'referrerpolicy',
        'class',
    );

    $rebuilt = array();

    foreach ( $attributes as $name => $attribute ) {
        if ( ! in_array( $name, $allowed_keys, true ) ) {
            continue;
        }

        $value = $attribute['value'];

        if ( 'src' === $name ) {
            $value = $safe_src;
        }

        $rebuilt[] = $name . '="' . esc_attr( $value ) . '"';
    }

    if ( empty( $rebuilt ) ) {
        return '';
    }

    return '<iframe ' . implode( ' ', $rebuilt ) . '></iframe>';
}

/**
 * Sanitize iframe embed markup for storage/output.
 *
 * @param string $embed Raw embed HTML.
 * @return string Sanitized embed HTML.
 */
function rsm_race_sanitize_embed_html( $embed ) {
    if ( empty( $embed ) ) {
        return '';
    }

    $clean = wp_kses( $embed, rsm_race_get_allowed_embed_html() );

    if ( false === stripos( $clean, '<iframe' ) ) {
        return '';
    }

    // Rebuild every iframe opening tag, closed or not, dropping any whose src
    // is not https on an allowed host. Only the rebuilt tags are kept, so an
    // unclosed or self-closing iframe cannot slip past the allow-list.
    if ( ! preg_match_all( '/<iframe\b[^>]*>/i', $clean, $matches ) ) {
        return '';
    }

    $iframes = array();
    foreach ( $matches[0] as $tag ) {
        $rebuilt = rsm_race_sanitize_iframe_tag( $tag );
        if ( '' !== $rebuilt ) {
            $iframes[] = $rebuilt;
        }
    }

    return implode( "\n", $iframes );
}

/**
 * Race meta boxes
 */

function rsm_add_race_meta_boxes() {
    add_meta_box(
        'rsm_race_details',
        esc_html__( 'Race details', 'race-series-manager' ),
        'rsm_race_details_meta_box_callback',
        'cmt_race',
        'normal',
        'high'
    );

    add_meta_box(
        'rsm_race_media',
        esc_html__( 'Race media & map', 'race-series-manager' ),
        'rsm_race_media_meta_box_callback',
        'cmt_race',
        'normal',
        'default'
    );
}
add_action( 'add_meta_boxes', 'rsm_add_race_meta_boxes' );

/**
 * Main race details meta box (distance, ascent, etc.)
 */
function rsm_race_details_meta_box_callback( $post ) {

    wp_nonce_field( 'rsm_save_race_details', 'rsm_race_details_nonce' );

    $event_id         = get_post_meta( $post->ID, '_rsm_race_event_id', true );
    $distance         = get_post_meta( $post->ID, '_rsm_race_distance', true );
    $elevation        = get_post_meta( $post->ID, '_rsm_race_elevation', true );
    $date             = get_post_meta( $post->ID, '_rsm_race_date', true );
    $start_time       = get_post_meta( $post->ID, '_rsm_race_start_time', true );
    $start_loc        = get_post_meta( $post->ID, '_rsm_race_start_location', true );
    $start_loc_link   = get_post_meta( $post->ID, '_rsm_race_start_location_link', true );
    $finish_loc       = get_post_meta( $post->ID, '_rsm_race_finish_location', true );
    $finish_loc_link  = get_post_meta( $post->ID, '_rsm_race_finish_location_link', true );
    $cutoff_hours     = get_post_meta( $post->ID, '_rsm_race_cutoff_hours', true );
    $itra_link        = get_post_meta( $post->ID, '_rsm_race_itra_link', true );
    $reg_link         = get_post_meta( $post->ID, '_rsm_race_registration_link', true );
    $aid_stations     = get_post_meta( $post->ID, '_rsm_race_aid_stations', true );

    $events = get_posts( array(
        'post_type'      => 'cmt_event',
        'posts_per_page' => -1,
        'orderby'        => 'title',
        'order'          => 'ASC',
    ) );
    ?>
    <p>
        <label for="rsm_race_event_id"><strong><?php esc_html_e( 'Parent event', 'race-series-manager' ); ?></strong></label><br>
        <select name="rsm_race_event_id" id="rsm_race_event_id">
            <option value=""><?php esc_html_e( '— None —', 'race-series-manager' ); ?></option>
            <?php foreach ( $events as $event ) : ?>
                <option value="<?php echo esc_attr( $event->ID ); ?>" <?php selected( $event_id, $event->ID ); ?>>
                    <?php echo esc_html( get_the_title( $event ) ); ?>
                </option>
            <?php endforeach; ?>
        </select>
        <br><small><?php esc_html_e( 'Link this race to an event (for schedule, access, logo, etc.).', 'race-series-manager' ); ?></small>
    </p>

    <?php rsm_render_race_status_field( $post ); ?>

    <table class="form-table">
        <tr>
            <th><label for="rsm_race_distance"><?php esc_html_e( 'Distance', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="text" name="rsm_race_distance" id="rsm_race_distance" value="<?php echo esc_attr( $distance ); ?>" class="regular-text">
                <p class="description"><?php esc_html_e( 'e.g. 44km', 'race-series-manager' ); ?></p>
            </td>
        </tr>

        <tr>
            <th><label for="rsm_race_elevation"><?php esc_html_e( 'Total ascent', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="text" name="rsm_race_elevation" id="rsm_race_elevation" value="<?php echo esc_attr( $elevation ); ?>" class="regular-text">
                <p class="description"><?php esc_html_e( 'e.g. 2000m', 'race-series-manager' ); ?></p>
            </td>
        </tr>

        <tr>
            <th><label for="rsm_race_date"><?php esc_html_e( 'Race date', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="date" name="rsm_race_date" id="rsm_race_date" value="<?php echo esc_attr( $date ); ?>">
            </td>
        </tr>

        <tr>
            <th><label for="rsm_race_start_time"><?php esc_html_e( 'Start time', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="time" name="rsm_race_start_time" id="rsm_race_start_time" value="<?php echo esc_attr( $start_time ); ?>">
            </td>
        </tr>

        <tr>
            <th><label for="rsm_race_start_location"><?php esc_html_e( 'Start point', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="text" name="rsm_race_start_location" id="rsm_race_start_location" value="<?php echo esc_attr( $start_loc ); ?>" class="regular-text">
                <p class="description"><?php esc_html_e( 'Optional: provide a label for the start location.', 'race-series-manager' ); ?></p>
                <p>
                    <label for="rsm_race_start_location_link"><?php esc_html_e( 'Start point map link (Google Maps)', 'race-series-manager' ); ?></label><br>
                    <input type="url" name="rsm_race_start_location_link" id="rsm_race_start_location_link" value="<?php echo esc_attr( $start_loc_link ); ?>" class="regular-text">
                    <span class="description"><?php esc_html_e( 'Paste a Google Maps URL to make the start point clickable.', 'race-series-manager' ); ?></span>
                </p>
            </td>
        </tr>

        <tr>
            <th><label for="rsm_race_finish_location"><?php esc_html_e( 'Finish point', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="text" name="rsm_race_finish_location" id="rsm_race_finish_location" value="<?php echo esc_attr( $finish_loc ); ?>" class="regular-text">
                <p class="description"><?php esc_html_e( 'Optional: provide a label for the finish location.', 'race-series-manager' ); ?></p>
                <p>
                    <label for="rsm_race_finish_location_link"><?php esc_html_e( 'Finish point map link (Google Maps)', 'race-series-manager' ); ?></label><br>
                    <input type="url" name="rsm_race_finish_location_link" id="rsm_race_finish_location_link" value="<?php echo esc_attr( $finish_loc_link ); ?>" class="regular-text">
                    <span class="description"><?php esc_html_e( 'Paste a Google Maps URL to make the finish point clickable.', 'race-series-manager' ); ?></span>
                </p>
            </td>
        </tr>

        <tr>
            <th><label for="rsm_race_cutoff_hours"><?php esc_html_e( 'Cut-off time (hours)', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="number" step="0.5" min="0" name="rsm_race_cutoff_hours" id="rsm_race_cutoff_hours" value="<?php echo esc_attr( $cutoff_hours ); ?>" class="small-text">
            </td>
        </tr>

        <tr>
            <th><label for="rsm_race_itra_link"><?php esc_html_e( 'ITRA link', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="url" name="rsm_race_itra_link" id="rsm_race_itra_link" value="<?php echo esc_attr( $itra_link ); ?>" class="regular-text">
            </td>
        </tr>

        <tr>
            <th><label for="rsm_race_registration_link"><?php esc_html_e( 'Registration link', 'race-series-manager' ); ?></label></th>
            <td>
                <input type="url" name="rsm_race_registration_link" id="rsm_race_registration_link" value="<?php echo esc_attr( $reg_link ); ?>" class="regular-text">
            </td>
        </tr>

        <tr>
            <th><?php esc_html_e( 'Aid stations & cut-offs', 'race-series-manager' ); ?></th>
            <td>
                <?php
                $aid_rows = rsm_parse_aid_stations( $aid_stations );
                if ( empty( $aid_rows ) ) {
                    $aid_rows = array( array() );
                }
                wp_enqueue_script( 'jquery-ui-sortable' );
                ?>
                <input type="hidden" name="rsm_race_aid_editor" value="1">
                <table class="widefat striped rsm-aid-editor" id="rsm-aid-editor">
                    <thead>
                        <tr>
                            <th class="rsm-aid-col-handle"><span class="screen-reader-text"><?php esc_html_e( 'Drag to reorder', 'race-series-manager' ); ?></span></th>
                            <th><?php esc_html_e( 'Station', 'race-series-manager' ); ?></th>
                            <th class="rsm-aid-col-short"><?php esc_html_e( 'KM', 'race-series-manager' ); ?></th>
                            <th class="rsm-aid-col-short"><?php esc_html_e( 'D+', 'race-series-manager' ); ?></th>
                            <th class="rsm-aid-col-short"><?php esc_html_e( 'D-', 'race-series-manager' ); ?></th>
                            <th class="rsm-aid-col-short"><?php esc_html_e( 'Cut-off', 'race-series-manager' ); ?></th>
                            <th class="rsm-aid-col-actions"><span class="screen-reader-text"><?php esc_html_e( 'Actions', 'race-series-manager' ); ?></span></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $aid_rows as $aid_row ) {
                            rsm_render_aid_station_row( $aid_row );
                        } ?>
                    </tbody>
                </table>
                <template id="rsm-aid-row-template"><?php rsm_render_aid_station_row( array() ); ?></template>
                <p>
                    <button type="button" class="button" id="rsm-aid-add">
                        <span class="dashicons dashicons-plus-alt2" aria-hidden="true" style="vertical-align:text-bottom;"></span>
                        <?php esc_html_e( 'Add station', 'race-series-manager' ); ?>
                    </button>
                </p>
                <p class="description">
                    <?php esc_html_e( 'Type every value yourself; nothing is filled in from the GPX file. Drag a row by its handle or use the arrows to change the order. Empty rows are ignored.', 'race-series-manager' ); ?>
                </p>
                <style>
                    #rsm-aid-editor { max-width: 900px; }
                    #rsm-aid-editor th, #rsm-aid-editor td { vertical-align: middle; padding: 6px 8px; }
                    #rsm-aid-editor .rsm-aid-col-handle { width: 24px; }
                    #rsm-aid-editor .rsm-aid-col-short { width: 13%; }
                    #rsm-aid-editor .rsm-aid-col-actions { width: 96px; }
                    #rsm-aid-editor input[type="text"] { width: 100%; }
                    #rsm-aid-editor .rsm-aid-handle { cursor: move; color: #8c8f94; }
                    #rsm-aid-editor .rsm-aid-actions { white-space: nowrap; text-align: right; }
                    #rsm-aid-editor .rsm-aid-actions .button-link { padding: 2px; color: #50575e; }
                    #rsm-aid-editor .rsm-aid-actions .rsm-aid-remove { color: #b32d2e; }
                    #rsm-aid-editor .ui-sortable-placeholder { visibility: visible !important; background: #f0f6fc; }
                </style>
                <script>
                jQuery(function ($) {
                    var $body = $('#rsm-aid-editor tbody');
                    var tpl   = document.getElementById('rsm-aid-row-template');

                    function addRow() {
                        var $row = $($.trim(tpl.innerHTML));
                        $body.append($row);
                        $row.find('input').first().trigger('focus');
                    }

                    $('#rsm-aid-add').on('click', function (e) {
                        e.preventDefault();
                        addRow();
                    });

                    $body.on('click', '.rsm-aid-remove', function (e) {
                        e.preventDefault();
                        $(this).closest('tr').remove();
                        if (!$body.children('tr').length) {
                            addRow();
                        }
                    });

                    $body.on('click', '.rsm-aid-up', function (e) {
                        e.preventDefault();
                        var $tr = $(this).closest('tr');
                        $tr.prev('tr').before($tr);
                        $(this).trigger('focus');
                    });

                    $body.on('click', '.rsm-aid-down', function (e) {
                        e.preventDefault();
                        var $tr = $(this).closest('tr');
                        $tr.next('tr').after($tr);
                        $(this).trigger('focus');
                    });

                    if ($.fn.sortable) {
                        $body.sortable({
                            handle: '.rsm-aid-handle',
                            axis: 'y',
                            helper: function (e, tr) {
                                var $orig = tr.children();
                                var $help = tr.clone();
                                $help.children().each(function (i) {
                                    $(this).width($orig.eq(i).width());
                                });
                                return $help;
                            }
                        });
                    }
                });
                </script>
            </td>
        </tr>
    </table>
    <?php
}

/**
 * One editable aid-station row for the race details meta box.
 *
 * @param array $row Row keyed by rsm_aid_station_fields(); empty for a blank row.
 */
function rsm_render_aid_station_row( $row ) {
    $row    = wp_parse_args( (array) $row, array_fill_keys( rsm_aid_station_fields(), '' ) );
    $labels = array(
        'station' => __( 'Station', 'race-series-manager' ),
        'km'      => __( 'KM', 'race-series-manager' ),
        'dplus'   => __( 'D+', 'race-series-manager' ),
        'dminus'  => __( 'D-', 'race-series-manager' ),
        'cutoff'  => __( 'Cut-off', 'race-series-manager' ),
    );
    ?>
    <tr class="rsm-aid-row">
        <td class="rsm-aid-handle" title="<?php esc_attr_e( 'Drag to reorder', 'race-series-manager' ); ?>"><span class="dashicons dashicons-menu" aria-hidden="true"></span></td>
        <?php foreach ( $labels as $key => $label ) : ?>
            <td><input type="text" name="rsm_aid[<?php echo esc_attr( $key ); ?>][]" value="<?php echo esc_attr( $row[ $key ] ); ?>" aria-label="<?php echo esc_attr( $label ); ?>"></td>
        <?php endforeach; ?>
        <td class="rsm-aid-actions">
            <button type="button" class="button-link rsm-aid-up" title="<?php esc_attr_e( 'Move up', 'race-series-manager' ); ?>"><span class="dashicons dashicons-arrow-up-alt2" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Move up', 'race-series-manager' ); ?></span></button>
            <button type="button" class="button-link rsm-aid-down" title="<?php esc_attr_e( 'Move down', 'race-series-manager' ); ?>"><span class="dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Move down', 'race-series-manager' ); ?></span></button>
            <button type="button" class="button-link rsm-aid-remove" title="<?php esc_attr_e( 'Remove station', 'race-series-manager' ); ?>"><span class="dashicons dashicons-trash" aria-hidden="true"></span><span class="screen-reader-text"><?php esc_html_e( 'Remove station', 'race-series-manager' ); ?></span></button>
        </td>
    </tr>
    <?php
}

/**
 * Race media & map (plotaroute embed, video, gallery, static images)
 */
function rsm_race_media_meta_box_callback( $post ) {

    wp_nonce_field( 'rsm_save_race_media', 'rsm_race_media_nonce' );

    $plotaroute_embed = get_post_meta( $post->ID, '_rsm_race_plotaroute_embed', true );
    $route_url        = get_post_meta( $post->ID, '_rsm_race_route_url', true );
    $gpx_file_id      = get_post_meta( $post->ID, '_rsm_race_gpx_file_id', true );
    $video_embed      = get_post_meta( $post->ID, '_rsm_race_video_embed', true );
    $gallery_ids      = get_post_meta( $post->ID, '_rsm_race_gallery_ids', true );
    $static_map_id    = get_post_meta( $post->ID, '_rsm_race_static_map_id', true );
    $elev_chart_id    = get_post_meta( $post->ID, '_rsm_race_elev_chart_id', true );
    $show_hero        = get_post_meta( $post->ID, '_rsm_race_show_hero', true );
    $show_elev_chart  = '0' !== (string) get_post_meta( $post->ID, '_rsm_race_show_elev_chart', true );

    if ( '' === $show_hero ) {
        $show_hero = '1';
    }

    if ( ! is_array( $gallery_ids ) ) {
        $gallery_ids = array();
    }

    wp_enqueue_media();
    ?>
    <h4><?php esc_html_e( 'Plotaroute / route map embed code', 'race-series-manager' ); ?></h4>
    <p class="description">
        <?php esc_html_e( 'Paste the iframe code from Plotaroute (or similar). It will be embedded on the race page.', 'race-series-manager' ); ?>
    </p>
    <textarea name="rsm_race_plotaroute_embed" id="rsm_race_plotaroute_embed" rows="5" class="large-text code"><?php echo esc_textarea( $plotaroute_embed ); ?></textarea>
    <p class="description">
        <?php
        printf(
            /* translators: %s: comma separated list of hostnames */
            esc_html__( 'Allowed hosts: %s. Add more under RS Manager > Settings.', 'race-series-manager' ),
            esc_html( implode( ', ', rsm_race_get_allowed_embed_hosts() ) )
        );
        ?>
    </p>

    <h4 style="margin-top:1.5em;"><?php esc_html_e( 'GPX / route download URL', 'race-series-manager' ); ?></h4>
    <input type="url" name="rsm_race_route_url" id="rsm_race_route_url" value="<?php echo esc_attr( $route_url ); ?>" class="regular-text">
    <p class="description"><?php esc_html_e( 'Used for the “Download GPX / Route” button.', 'race-series-manager' ); ?></p>

    <h4 style="margin-top:1.5em;"><?php esc_html_e( 'Android app GPX file', 'race-series-manager' ); ?></h4>
    <p class="description">
        <?php esc_html_e( 'Upload the official GPX file that will be used by the Android app API.', 'race-series-manager' ); ?>
    </p>
    <input type="hidden" id="rsm_race_gpx_file_id" name="rsm_race_gpx_file_id" value="<?php echo esc_attr( $gpx_file_id ); ?>">
    <button type="button" class="button" id="rsm_race_gpx_file_button">
        <?php echo $gpx_file_id ? esc_html__( 'Change GPX file', 'race-series-manager' ) : esc_html__( 'Select GPX file', 'race-series-manager' ); ?>
    </button>
    <button type="button" class="button" id="rsm_race_gpx_file_remove" <?php echo $gpx_file_id ? '' : 'style="display:none;"'; ?>>
        <?php esc_html_e( 'Remove', 'race-series-manager' ); ?>
    </button>
    <div id="rsm_race_gpx_file_preview" style="margin-top:10px;">
        <?php
        if ( $gpx_file_id ) :
            $gpx_file_url = wp_get_attachment_url( $gpx_file_id );
            if ( $gpx_file_url ) :
                ?>
                <a href="<?php echo esc_url( $gpx_file_url ); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_html( basename( $gpx_file_url ) ); ?>
                </a>
                <?php
            endif;
        endif;
        ?>
    </div>
    <p>
        <input type="hidden" name="rsm_race_show_gpx_map" value="0">
        <label>
            <input type="checkbox" name="rsm_race_show_gpx_map" value="1" <?php checked( rsm_race_gpx_map_enabled( $post->ID ) ); ?>>
            <?php esc_html_e( 'Show an interactive map from this GPX file on the race page', 'race-series-manager' ); ?>
        </label>
    </p>
    <p>
        <input type="hidden" name="rsm_race_show_gpx_profile" value="0">
        <label>
            <input type="checkbox" name="rsm_race_show_gpx_profile" value="1" <?php checked( rsm_race_gpx_profile_enabled( $post->ID ) ); ?>>
            <?php esc_html_e( 'Show an elevation profile from this GPX file on the race page', 'race-series-manager' ); ?>
        </label>
    </p>

    <h4 style="margin-top:1.5em;"><?php esc_html_e( 'Race video embed code', 'race-series-manager' ); ?></h4>
    <p class="description">
        <?php esc_html_e( 'Paste a YouTube iframe embed code. It will appear in the Race Video section.', 'race-series-manager' ); ?>
    </p>
    <textarea name="rsm_race_video_embed" id="rsm_race_video_embed" rows="5" class="large-text code"><?php echo esc_textarea( $video_embed ); ?></textarea>
    <p class="description">
        <?php
        printf(
            /* translators: %s: comma separated list of hostnames */
            esc_html__( 'Allowed hosts: %s. Add more under RS Manager > Settings.', 'race-series-manager' ),
            esc_html( implode( ', ', rsm_race_get_allowed_embed_hosts() ) )
        );
        ?>
    </p>

    <h4 style="margin-top:1.5em;"><?php esc_html_e( 'Hero image', 'race-series-manager' ); ?></h4>
    <label>
        <input type="checkbox" name="rsm_race_show_hero" value="1" <?php checked( $show_hero, '1' ); ?>>
        <?php esc_html_e( 'Display the featured image as a hero banner on the race page.', 'race-series-manager' ); ?>
    </label>
    <p class="description"><?php esc_html_e( 'Uncheck to hide the featured image on the race frontend.', 'race-series-manager' ); ?></p>

    <h4 style="margin-top:1.5em;"><?php esc_html_e( 'Race gallery', 'race-series-manager' ); ?></h4>
    <p class="description">
        <?php esc_html_e( 'Choose images for the race gallery. They will appear with lightbox on the race page.', 'race-series-manager' ); ?>
    </p>
    <input type="hidden" id="rsm_race_gallery_ids" name="rsm_race_gallery_ids" value="<?php echo esc_attr( implode( ',', $gallery_ids ) ); ?>">
    <button type="button" class="button" id="rsm_race_gallery_button"><?php esc_html_e( 'Select images', 'race-series-manager' ); ?></button>
    <button type="button" class="button" id="rsm_race_gallery_clear" <?php echo ! empty( $gallery_ids ) ? '' : 'style="display:none;"'; ?>>
        <?php esc_html_e( 'Clear gallery', 'race-series-manager' ); ?>
    </button>

    <div id="rsm_race_gallery_preview" style="margin-top:10px;display:flex;flex-wrap:wrap;gap:6px;">
        <?php
        if ( ! empty( $gallery_ids ) ) :
            foreach ( $gallery_ids as $id ) :
                $thumb = wp_get_attachment_image_src( $id, 'thumbnail' );
                if ( ! $thumb ) {
                    continue;
                }
                ?>
                <div style="border:1px solid #ddd;padding:2px;background:#fff;">
                    <img src="<?php echo esc_url( $thumb[0] ); ?>" style="display:block;width:70px;height:auto;">
                </div>
                <?php
            endforeach;
        endif;
        ?>
    </div>

    <h4 style="margin-top:1.5em;"><?php esc_html_e( 'Static map image (for PDF only)', 'race-series-manager' ); ?></h4>
    <p class="description">
        <?php esc_html_e( 'Upload a static map image to be used in the race booklet PDF. It will not appear on the race page.', 'race-series-manager' ); ?>
    </p>
    <input type="hidden" id="rsm_race_static_map_id" name="rsm_race_static_map_id" value="<?php echo esc_attr( $static_map_id ); ?>">
    <button type="button" class="button" id="rsm_race_static_map_button">
        <?php echo $static_map_id ? esc_html__( 'Change image', 'race-series-manager' ) : esc_html__( 'Select image', 'race-series-manager' ); ?>
    </button>
    <button type="button" class="button" id="rsm_race_static_map_remove" <?php echo $static_map_id ? '' : 'style="display:none;"'; ?>>
        <?php esc_html_e( 'Remove', 'race-series-manager' ); ?>
    </button>
    <div id="rsm_race_static_map_preview" style="margin-top:10px;">
        <?php
        if ( $static_map_id ) :
            $img = wp_get_attachment_image_src( $static_map_id, 'medium' );
            if ( $img ) :
                ?>
                <img src="<?php echo esc_url( $img[0] ); ?>" style="max-width:200px;height:auto;border:1px solid #ddd;padding:4px;background:#fff;">
                <?php
            endif;
        endif;
        ?>
    </div>

    <h4 style="margin-top:1.5em;"><?php esc_html_e( 'Elevation profile image', 'race-series-manager' ); ?></h4>
    <p class="description">
        <?php esc_html_e( 'Upload a static elevation chart image for the race booklet PDF.', 'race-series-manager' ); ?>
    </p>
    <p>
        <input type="hidden" name="rsm_race_show_elev_chart" value="0">
        <label>
            <input type="checkbox" name="rsm_race_show_elev_chart" value="1" <?php checked( $show_elev_chart ); ?>>
            <?php esc_html_e( 'Show this image on the race page', 'race-series-manager' ); ?>
        </label>
    </p>
    <input type="hidden" id="rsm_race_elev_chart_id" name="rsm_race_elev_chart_id" value="<?php echo esc_attr( $elev_chart_id ); ?>">
    <button type="button" class="button" id="rsm_race_elev_chart_button">
        <?php echo $elev_chart_id ? esc_html__( 'Change image', 'race-series-manager' ) : esc_html__( 'Select image', 'race-series-manager' ); ?>
    </button>
    <button type="button" class="button" id="rsm_race_elev_chart_remove" <?php echo $elev_chart_id ? '' : 'style="display:none;"'; ?>>
        <?php esc_html_e( 'Remove', 'race-series-manager' ); ?>
    </button>
    <div id="rsm_race_elev_chart_preview" style="margin-top:10px;">
        <?php
        if ( $elev_chart_id ) :
            $img2 = wp_get_attachment_image_src( $elev_chart_id, 'medium' );
            if ( $img2 ) :
                ?>
                <img src="<?php echo esc_url( $img2[0] ); ?>" style="max-width:200px;height:auto;border:1px solid #ddd;padding:4px;background:#fff;">
                <?php
            endif;
        endif;
        ?>
    </div>

    <script>
    jQuery(document).ready(function($){
        var galleryFrame, mapFrame, elevFrame, gpxFrame;

        $('#rsm_race_gallery_button').on('click', function(e){
            e.preventDefault();

            if (galleryFrame) {
                galleryFrame.open();
                return;
            }

            galleryFrame = wp.media({
                title: '<?php echo esc_js( __( 'Select gallery images', 'race-series-manager' ) ); ?>',
                button: { text: '<?php echo esc_js( __( 'Use these images', 'race-series-manager' ) ); ?>' },
                multiple: true
            });

            galleryFrame.on('select', function(){
                var selection = galleryFrame.state().get('selection');
                var ids = [];
                var html = '';
                selection.each(function(attachment){
                    attachment = attachment.toJSON();
                    ids.push(attachment.id);
                    if (attachment.sizes && attachment.sizes.thumbnail) {
                        html += '<div style="border:1px solid #ddd;padding:2px;background:#fff;"><img src="'+attachment.sizes.thumbnail.url+'" style="display:block;width:70px;height:auto;" /></div>';
                    } else {
                        html += '<div style="border:1px solid #ddd;padding:2px;background:#fff;"><img src="'+attachment.url+'" style="display:block;width:70px;height:auto;" /></div>';
                    }
                });
                $('#rsm_race_gallery_ids').val(ids.join(','));
                $('#rsm_race_gallery_preview').html(html);
                $('#rsm_race_gallery_clear').show();
            });

            galleryFrame.open();
        });

        $('#rsm_race_gallery_clear').on('click', function(e){
            e.preventDefault();
            $('#rsm_race_gallery_ids').val('');
            $('#rsm_race_gallery_preview').empty();
            $('#rsm_race_gallery_clear').hide();
        });

        $('#rsm_race_static_map_button').on('click', function(e){
            e.preventDefault();

            if (mapFrame) {
                mapFrame.open();
                return;
            }

            mapFrame = wp.media({
                title: '<?php echo esc_js( __( 'Select map image', 'race-series-manager' ) ); ?>',
                button: { text: '<?php echo esc_js( __( 'Use this image', 'race-series-manager' ) ); ?>' },
                multiple: false
            });

            mapFrame.on('select', function(){
                var attachment = mapFrame.state().get('selection').first().toJSON();
                $('#rsm_race_static_map_id').val(attachment.id);
                $('#rsm_race_static_map_preview').html(
                    '<img src="'+attachment.url+'" style="max-width:200px;height:auto;border:1px solid #ddd;padding:4px;background:#fff;" />'
                );
                $('#rsm_race_static_map_remove').show();
                $('#rsm_race_static_map_button').text('<?php echo esc_js( __( 'Change image', 'race-series-manager' ) ); ?>');
            });

            mapFrame.open();
        });

        $('#rsm_race_static_map_remove').on('click', function(e){
            e.preventDefault();
            $('#rsm_race_static_map_id').val('');
            $('#rsm_race_static_map_preview').empty();
            $('#rsm_race_static_map_remove').hide();
            $('#rsm_race_static_map_button').text('<?php echo esc_js( __( 'Select image', 'race-series-manager' ) ); ?>');
        });

        $('#rsm_race_elev_chart_button').on('click', function(e){
            e.preventDefault();

            if (elevFrame) {
                elevFrame.open();
                return;
            }

            elevFrame = wp.media({
                title: '<?php echo esc_js( __( 'Select elevation image', 'race-series-manager' ) ); ?>',
                button: { text: '<?php echo esc_js( __( 'Use this image', 'race-series-manager' ) ); ?>' },
                multiple: false
            });

            elevFrame.on('select', function(){
                var attachment = elevFrame.state().get('selection').first().toJSON();
                $('#rsm_race_elev_chart_id').val(attachment.id);
                $('#rsm_race_elev_chart_preview').html(
                    '<img src="'+attachment.url+'" style="max-width:200px;height:auto;border:1px solid #ddd;padding:4px;background:#fff;" />'
                );
                $('#rsm_race_elev_chart_remove').show();
                $('#rsm_race_elev_chart_button').text('<?php echo esc_js( __( 'Change image', 'race-series-manager' ) ); ?>');
            });

            elevFrame.open();
        });

        $('#rsm_race_elev_chart_remove').on('click', function(e){
            e.preventDefault();
            $('#rsm_race_elev_chart_id').val('');
            $('#rsm_race_elev_chart_preview').empty();
            $('#rsm_race_elev_chart_remove').hide();
            $('#rsm_race_elev_chart_button').text('<?php echo esc_js( __( 'Select image', 'race-series-manager' ) ); ?>');
        });

        $('#rsm_race_gpx_file_button').on('click', function(e){
            e.preventDefault();

            if (gpxFrame) {
                gpxFrame.open();
                return;
            }

            gpxFrame = wp.media({
                title: '<?php echo esc_js( __( 'Select GPX file', 'race-series-manager' ) ); ?>',
                button: { text: '<?php echo esc_js( __( 'Use this file', 'race-series-manager' ) ); ?>' },
                multiple: false
            });

            gpxFrame.on('select', function(){
                var attachment = gpxFrame.state().get('selection').first().toJSON();
                $('#rsm_race_gpx_file_id').val(attachment.id);
                $('#rsm_race_gpx_file_preview').html(
                    '<a href="'+attachment.url+'" target="_blank" rel="noopener noreferrer">'+attachment.filename+'</a>'
                );
                $('#rsm_race_gpx_file_remove').show();
                $('#rsm_race_gpx_file_button').text('<?php echo esc_js( __( 'Change GPX file', 'race-series-manager' ) ); ?>');
            });

            gpxFrame.open();
        });

        $('#rsm_race_gpx_file_remove').on('click', function(e){
            e.preventDefault();
            $('#rsm_race_gpx_file_id').val('');
            $('#rsm_race_gpx_file_preview').empty();
            $('#rsm_race_gpx_file_remove').hide();
            $('#rsm_race_gpx_file_button').text('<?php echo esc_js( __( 'Select GPX file', 'race-series-manager' ) ); ?>');
        });
    });
    </script>
    <?php
}

/**
 * Save race meta.
 */
function rsm_save_race_meta( $post_id ) {

    // -----------------------------------------------------------------
    // Details
    // -----------------------------------------------------------------
    if ( isset( $_POST['rsm_race_details_nonce'] ) &&
         wp_verify_nonce( $_POST['rsm_race_details_nonce'], 'rsm_save_race_details' ) ) {

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( isset( $_POST['post_type'] ) && 'cmt_race' === $_POST['post_type'] ) {
            if ( ! current_user_can( 'edit_post', $post_id ) ) {
                return;
            }
        } else {
            return;
        }

        $event_id         = isset( $_POST['rsm_race_event_id'] ) ? absint( $_POST['rsm_race_event_id'] ) : 0;
        if ( $event_id && 'cmt_event' !== get_post_type( $event_id ) ) {
            $event_id = 0;
        }
        $distance         = isset( $_POST['rsm_race_distance'] ) ? sanitize_text_field( $_POST['rsm_race_distance'] ) : '';
        $elevation        = isset( $_POST['rsm_race_elevation'] ) ? sanitize_text_field( $_POST['rsm_race_elevation'] ) : '';
        $date             = isset( $_POST['rsm_race_date'] ) ? sanitize_text_field( $_POST['rsm_race_date'] ) : '';
        $start_time       = isset( $_POST['rsm_race_start_time'] ) ? sanitize_text_field( $_POST['rsm_race_start_time'] ) : '';
        $start_loc        = isset( $_POST['rsm_race_start_location'] ) ? sanitize_text_field( $_POST['rsm_race_start_location'] ) : '';
        $start_loc_link   = isset( $_POST['rsm_race_start_location_link'] ) ? esc_url_raw( $_POST['rsm_race_start_location_link'] ) : '';
        $finish_loc       = isset( $_POST['rsm_race_finish_location'] ) ? sanitize_text_field( $_POST['rsm_race_finish_location'] ) : '';
        $finish_loc_link  = isset( $_POST['rsm_race_finish_location_link'] ) ? esc_url_raw( $_POST['rsm_race_finish_location_link'] ) : '';
        $cutoff_hours     = isset( $_POST['rsm_race_cutoff_hours'] ) ? sanitize_text_field( $_POST['rsm_race_cutoff_hours'] ) : '';
        $itra_link        = isset( $_POST['rsm_race_itra_link'] ) ? esc_url_raw( $_POST['rsm_race_itra_link'] ) : '';
        $reg_link         = isset( $_POST['rsm_race_registration_link'] ) ? esc_url_raw( $_POST['rsm_race_registration_link'] ) : '';
        if ( isset( $_POST['rsm_race_aid_editor'] ) ) {
            // Row editor: parallel arrays rsm_aid[field][]. Values stay slashed,
            // because update_post_meta() unslashes them, as for the fields above.
            $aid_post = ( isset( $_POST['rsm_aid'] ) && is_array( $_POST['rsm_aid'] ) ) ? $_POST['rsm_aid'] : array();
            $aid_rows = array();
            $aid_max  = 0;
            foreach ( rsm_aid_station_fields() as $key ) {
                if ( isset( $aid_post[ $key ] ) && is_array( $aid_post[ $key ] ) ) {
                    $aid_post[ $key ] = array_values( $aid_post[ $key ] );
                    $aid_max          = max( $aid_max, count( $aid_post[ $key ] ) );
                }
            }
            for ( $i = 0; $i < $aid_max; $i++ ) {
                $aid_row = array();
                foreach ( rsm_aid_station_fields() as $key ) {
                    $aid_row[ $key ] = isset( $aid_post[ $key ][ $i ] ) ? $aid_post[ $key ][ $i ] : '';
                }
                $aid_rows[] = $aid_row;
            }
            $aid = rsm_aid_stations_to_text( $aid_rows );
        } else {
            $aid = isset( $_POST['rsm_race_aid_stations'] ) ? wp_kses_post( $_POST['rsm_race_aid_stations'] ) : '';
        }

        update_post_meta( $post_id, '_rsm_race_event_id',               $event_id );
        update_post_meta( $post_id, '_rsm_race_distance',               $distance );
        update_post_meta( $post_id, '_rsm_race_elevation',              $elevation );
        update_post_meta( $post_id, '_rsm_race_date',                   $date );
        update_post_meta( $post_id, '_rsm_race_start_time',             $start_time );
        update_post_meta( $post_id, '_rsm_race_start_location',         $start_loc );
        update_post_meta( $post_id, '_rsm_race_start_location_link',    $start_loc_link );
        update_post_meta( $post_id, '_rsm_race_finish_location',        $finish_loc );
        update_post_meta( $post_id, '_rsm_race_finish_location_link',   $finish_loc_link );
        update_post_meta( $post_id, '_rsm_race_cutoff_hours',           $cutoff_hours );
        update_post_meta( $post_id, '_rsm_race_itra_link',              $itra_link );
        update_post_meta( $post_id, '_rsm_race_registration_link',      $reg_link );
        update_post_meta( $post_id, '_rsm_race_aid_stations',           $aid );
        update_post_meta( $post_id, '_rsm_race_status', isset( $_POST['rsm_race_status'] ) ? rsm_sanitize_race_status( wp_unslash( $_POST['rsm_race_status'] ) ) : '' );
    }

    // -----------------------------------------------------------------
    // Media
    // -----------------------------------------------------------------
    if ( isset( $_POST['rsm_race_media_nonce'] ) &&
         wp_verify_nonce( $_POST['rsm_race_media_nonce'], 'rsm_save_race_media' ) ) {

        if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
            return;
        }

        if ( isset( $_POST['post_type'] ) && 'cmt_race' === $_POST['post_type'] ) {
            if ( ! current_user_can( 'edit_post', $post_id ) ) {
                return;
            }
        } else {
            return;
        }

        $plot_embed  = isset( $_POST['rsm_race_plotaroute_embed'] )
            ? rsm_race_sanitize_embed_html( wp_unslash( $_POST['rsm_race_plotaroute_embed'] ) )
            : '';

        $route_url   = isset( $_POST['rsm_race_route_url'] )
            ? esc_url_raw( $_POST['rsm_race_route_url'] )
            : '';

        $video_embed = isset( $_POST['rsm_race_video_embed'] )
            ? rsm_race_sanitize_embed_html( wp_unslash( $_POST['rsm_race_video_embed'] ) )
            : '';

        $gallery_ids = isset( $_POST['rsm_race_gallery_ids'] )
            ? sanitize_text_field( wp_unslash( $_POST['rsm_race_gallery_ids'] ) )
            : '';

        // Attachment IDs must point to an existing attachment of the right kind.
        $static_map  = isset( $_POST['rsm_race_static_map_id'] ) ? rsm_sanitize_attachment_id( wp_unslash( $_POST['rsm_race_static_map_id'] ), 'image' ) : 0;
        $elev_chart  = isset( $_POST['rsm_race_elev_chart_id'] ) ? rsm_sanitize_attachment_id( wp_unslash( $_POST['rsm_race_elev_chart_id'] ), 'image' ) : 0;
        $gpx_file_id = isset( $_POST['rsm_race_gpx_file_id'] ) ? rsm_sanitize_attachment_id( wp_unslash( $_POST['rsm_race_gpx_file_id'] ), 'gpx' ) : 0;
        $show_hero   = isset( $_POST['rsm_race_show_hero'] ) && '1' === $_POST['rsm_race_show_hero'] ? '1' : '0';

        $gallery_array = '' === $gallery_ids ? array() : rsm_sanitize_gallery_ids( $gallery_ids );

        update_post_meta( $post_id, '_rsm_race_plotaroute_embed', $plot_embed );
        update_post_meta( $post_id, '_rsm_race_route_url',        $route_url );
        update_post_meta( $post_id, '_rsm_race_video_embed',      $video_embed );
        update_post_meta( $post_id, '_rsm_race_gallery_ids',      $gallery_array );
        update_post_meta( $post_id, '_rsm_race_static_map_id',    $static_map );
        update_post_meta( $post_id, '_rsm_race_elev_chart_id',    $elev_chart );
        update_post_meta( $post_id, '_rsm_race_gpx_file_id',      $gpx_file_id );
        update_post_meta( $post_id, '_rsm_race_show_hero',        $show_hero );
        update_post_meta( $post_id, '_rsm_race_show_gpx_map', ( isset( $_POST['rsm_race_show_gpx_map'] ) && '1' === $_POST['rsm_race_show_gpx_map'] ) ? '1' : '0' );
        update_post_meta( $post_id, '_rsm_race_show_elev_chart', ( isset( $_POST['rsm_race_show_elev_chart'] ) && '1' === $_POST['rsm_race_show_elev_chart'] ) ? '1' : '0' );
        update_post_meta( $post_id, '_rsm_race_show_gpx_profile', ( isset( $_POST['rsm_race_show_gpx_profile'] ) && '1' === $_POST['rsm_race_show_gpx_profile'] ) ? '1' : '0' );
    }
}
add_action( 'save_post_cmt_race', 'rsm_save_race_meta' );
