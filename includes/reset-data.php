<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * "Delete all plugin data" tool (Settings > Backup & tools > Danger zone).
 *
 * Removes every Event, Race and Result (all languages and statuses, trash
 * included) with their fields, the plugin settings and the cached booklet
 * PDFs. Media Library files are removed only when asked, and never when
 * another part of the site still uses them.
 */

/**
 * Post types whose items the reset removes.
 *
 * @return array Post type => label.
 */
function rsm_reset_post_types() {
    return array(
        'cmt_event'  => __( 'Events', 'race-series-manager' ),
        'cmt_race'   => __( 'Races', 'race-series-manager' ),
        'cmt_result' => __( 'Results', 'race-series-manager' ),
    );
}

/**
 * IDs of every plugin item, whatever its status or language.
 *
 * Read straight from the posts table so that drafts, trash, auto-drafts and
 * every Polylang language are included.
 *
 * @return int[]
 */
function rsm_reset_get_post_ids() {
    global $wpdb;

    $types        = array_keys( rsm_reset_post_types() );
    $placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    $ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ( {$placeholders} )", $types ) );

    return array_map( 'absint', (array) $ids );
}

/**
 * Number of plugin items per post type, every status included.
 *
 * @return array Post type => count.
 */
function rsm_reset_count_posts() {
    global $wpdb;

    $types        = array_keys( rsm_reset_post_types() );
    $placeholders = implode( ', ', array_fill( 0, count( $types ), '%s' ) );
    $counts       = array_fill_keys( $types, 0 );

    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
    $rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_type, COUNT(*) AS total FROM {$wpdb->posts} WHERE post_type IN ( {$placeholders} ) GROUP BY post_type", $types ) );

    foreach ( (array) $rows as $row ) {
        $counts[ $row->post_type ] = (int) $row->total;
    }

    return $counts;
}

/**
 * Whether something outside the plugin's items still uses an attachment:
 * a featured image of another post or page, or an image or link in its
 * content.
 *
 * @param int   $attachment_id Attachment ID.
 * @param int[] $rsm_ids       IDs of the plugin items being deleted.
 *
 * @return bool
 */
function rsm_reset_attachment_in_use_elsewhere( $attachment_id, $rsm_ids ) {
    global $wpdb;

    $exclude = $rsm_ids ? implode( ',', array_map( 'absint', $rsm_ids ) ) : '0';

    // Featured image (or any of the plugin's image fields) on another post.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $meta_use = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value = %s AND post_id NOT IN ( {$exclude} ) LIMIT 1", (string) $attachment_id ) );
    if ( $meta_use ) {
        return true;
    }

    // Image block / classic image of the attachment in other content.
    $needles = array( 'wp-image-' . $attachment_id . '"', 'wp-image-' . $attachment_id . ' ' );

    // The file itself (any size) linked from other content.
    $file = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
    if ( '' !== $file ) {
        $base = preg_replace( '/\.[^.\/]+$/', '', $file );
        if ( strlen( $base ) > 4 ) {
            $needles[] = $base;
        }
    }

    foreach ( $needles as $needle ) {
        $like = '%' . $wpdb->esc_like( $needle ) . '%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $content_use = $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type NOT IN ( 'attachment', 'revision' ) AND post_content LIKE %s AND ID NOT IN ( {$exclude} ) LIMIT 1", $like ) );
        if ( $content_use ) {
            return true;
        }
    }

    // Site logo / site icon.
    if ( (int) get_option( 'site_icon' ) === (int) $attachment_id || (int) get_theme_mod( 'custom_logo' ) === (int) $attachment_id ) {
        return true;
    }

    return false;
}

/**
 * Remove the cached booklet PDFs.
 *
 * @return int Number of files removed.
 */
function rsm_reset_delete_booklet_cache() {
    $dir = function_exists( 'rsm_race_booklet_cache_dir' ) ? rsm_race_booklet_cache_dir() : '';
    if ( '' === $dir || ! is_dir( $dir ) ) {
        return 0;
    }

    $removed = 0;
    foreach ( (array) glob( $dir . '/*' ) as $file ) {
        if ( $file && is_file( $file ) ) {
            wp_delete_file( $file );
            $removed++;
        }
    }
    @rmdir( $dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged

    return $removed;
}

/**
 * Delete all plugin data.
 *
 * @param bool $delete_media Also delete Media Library files used only by the plugin's items.
 *
 * @return array Counts: posts, media, media_kept, booklets.
 */
function rsm_reset_all_data( $delete_media = false ) {
    $ids   = rsm_reset_get_post_ids();
    $stats = array(
        'posts'      => 0,
        'media'      => 0,
        'media_kept' => 0,
        'booklets'   => 0,
    );

    // Gather the files before the items (and their fields) are gone.
    $attachments = array();
    if ( $delete_media && function_exists( 'rsm_transfer_post_attachment_ids' ) ) {
        foreach ( $ids as $post_id ) {
            foreach ( rsm_transfer_post_attachment_ids( $post_id ) as $attachment_id ) {
                $attachments[ $attachment_id ] = $attachment_id;
            }
        }
        foreach ( $attachments as $attachment_id ) {
            if ( rsm_reset_attachment_in_use_elsewhere( $attachment_id, $ids ) ) {
                unset( $attachments[ $attachment_id ] );
                $stats['media_kept']++;
            }
        }
    }

    // wp_delete_post() also removes the fields, revisions, terms and
    // Polylang translation links of each item.
    foreach ( $ids as $post_id ) {
        if ( wp_delete_post( $post_id, true ) ) {
            $stats['posts']++;
        }
    }

    foreach ( $attachments as $attachment_id ) {
        if ( 'attachment' === get_post_type( $attachment_id ) && wp_delete_attachment( $attachment_id, true ) ) {
            $stats['media']++;
        }
    }

    delete_option( 'rsm_settings' );
    $stats['booklets'] = rsm_reset_delete_booklet_cache();

    /**
     * Fires after the plugin data has been deleted.
     *
     * @param array $stats What was removed.
     */
    do_action( 'rsm_after_reset_all_data', $stats );

    return $stats;
}

/**
 * Settings page card: the danger zone.
 */
function rsm_render_reset_data_panel() {
    if ( ! current_user_can( 'manage_options' ) ) {
        return;
    }

    $labels = rsm_reset_post_types();
    $counts = rsm_reset_count_posts();
    ?>
    <div class="rsm-card rsm-card--wide rsm-card--danger" id="rsm-danger-zone">
        <div class="rsm-card__header">
            <span class="rsm-card__kicker"><?php esc_html_e( 'Danger zone', 'race-series-manager' ); ?></span>
            <h2><?php esc_html_e( 'Delete all plugin data', 'race-series-manager' ); ?></h2>
        </div>
        <p class="rsm-card__desc"><?php esc_html_e( 'Start the plugin from scratch. This permanently deletes, in every language and status (drafts and trash included):', 'race-series-manager' ); ?></p>
        <ul class="rsm-list rsm-danger__list">
            <?php foreach ( $labels as $post_type => $label ) : ?>
                <li><?php echo esc_html( sprintf( '%s: %s', $label, number_format_i18n( $counts[ $post_type ] ) ) ); ?></li>
            <?php endforeach; ?>
            <li><?php esc_html_e( 'all their fields (dates, GPX, aid stations, results tables, gallery and so on)', 'race-series-manager' ); ?></li>
            <li><?php esc_html_e( 'the RS Manager settings on every tab', 'race-series-manager' ); ?></li>
            <li><?php esc_html_e( 'the cached PDF booklets', 'race-series-manager' ); ?></li>
        </ul>
        <p class="rsm-note"><?php esc_html_e( 'Pages, posts, menus, widgets and Polylang string translations are not touched. Shortcodes and widgets that point to deleted items will show nothing until you add new ones.', 'race-series-manager' ); ?></p>

        <div class="rsm-danger__backup">
            <p><strong><?php esc_html_e( 'This cannot be undone. Download a backup first.', 'race-series-manager' ); ?></strong></p>
            <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsm-tool__actions">
                <?php wp_nonce_field( 'rsm_export_data' ); ?>
                <input type="hidden" name="action" value="rsm_export_data" />
                <?php if ( class_exists( 'ZipArchive' ) ) : ?>
                    <?php submit_button( esc_html__( 'Export with files (ZIP)', 'race-series-manager' ), 'secondary', 'rsm_export_zip', false ); ?>
                <?php endif; ?>
                <?php submit_button( esc_html__( 'Export all data', 'race-series-manager' ), 'secondary', 'submit', false ); ?>
            </form>
        </div>

        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="rsm-tool__form rsm-danger__form" data-rsm-reset-form>
            <?php wp_nonce_field( 'rsm_reset_data' ); ?>
            <input type="hidden" name="action" value="rsm_reset_data" />
            <label for="rsm_reset_media" class="rsm-checkbox">
                <input type="checkbox" name="rsm_reset_media" id="rsm_reset_media" value="1" />
                <?php esc_html_e( 'Also delete their images, PDFs and GPX files from the Media Library', 'race-series-manager' ); ?>
            </label>
            <p class="description"><?php esc_html_e( 'Files that other pages or posts still use (featured image, image or link in their content, site logo or icon) are kept.', 'race-series-manager' ); ?></p>
            <label for="rsm_reset_confirm" class="rsm-tool__label">
                <?php
                /* translators: %s: the word to type, YES */
                echo esc_html( sprintf( __( 'Type %s to confirm', 'race-series-manager' ), 'YES' ) );
                ?>
            </label>
            <input type="text" name="rsm_reset_confirm" id="rsm_reset_confirm" class="regular-text rsm-danger__input" autocomplete="off" autocapitalize="characters" spellcheck="false" placeholder="YES" data-rsm-reset-input />
            <?php
            submit_button(
                esc_html__( 'Delete all data', 'race-series-manager' ),
                'delete rsm-button-danger',
                'rsm_reset_submit',
                false,
                array( 'data-rsm-reset-submit' => '1' )
            );
            ?>
        </form>
    </div>
    <?php
}

/**
 * Handle the "Delete all data" form.
 */
function rsm_handle_reset_data() {
    if ( ! current_user_can( 'manage_options' ) ) {
        wp_die( esc_html__( 'You do not have permission to delete the plugin data.', 'race-series-manager' ) );
    }

    check_admin_referer( 'rsm_reset_data' );

    $typed = isset( $_POST['rsm_reset_confirm'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['rsm_reset_confirm'] ) ) ) : '';

    if ( 'YES' !== $typed ) {
        add_settings_error(
            'rsm_settings',
            'rsm_reset_not_confirmed',
            esc_html(
                sprintf(
                    /* translators: %s: the word to type, YES */
                    __( 'Nothing was deleted: type %s in capital letters to confirm.', 'race-series-manager' ),
                    'YES'
                )
            ),
            'error'
        );
    } else {
        if ( function_exists( 'set_time_limit' ) ) {
            @set_time_limit( 0 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
        }

        $stats = rsm_reset_all_data( ! empty( $_POST['rsm_reset_media'] ) );

        $message = sprintf(
            /* translators: %d: number of deleted events, races and results */
            _n(
                'All plugin data was deleted: %d item, the settings and the cached booklets.',
                'All plugin data was deleted: %d items, the settings and the cached booklets.',
                $stats['posts'],
                'race-series-manager'
            ),
            $stats['posts']
        );

        if ( ! empty( $_POST['rsm_reset_media'] ) ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of deleted Media Library files */
                _n( '%d Media Library file deleted.', '%d Media Library files deleted.', $stats['media'], 'race-series-manager' ),
                $stats['media']
            );
            if ( $stats['media_kept'] ) {
                $message .= ' ' . sprintf(
                    /* translators: %d: number of kept Media Library files */
                    _n( '%d file was kept because other content uses it.', '%d files were kept because other content uses them.', $stats['media_kept'], 'race-series-manager' ),
                    $stats['media_kept']
                );
            }
        }

        add_settings_error( 'rsm_settings', 'rsm_reset_done', esc_html( $message ), 'updated' );
    }

    set_transient( 'settings_errors', get_settings_errors(), 30 );

    wp_safe_redirect( add_query_arg( array( 'page' => 'rsm-settings', 'settings-updated' => 'true' ), admin_url( 'admin.php' ) ) . '#tools' );
    exit;
}
add_action( 'admin_post_rsm_reset_data', 'rsm_handle_reset_data' );
