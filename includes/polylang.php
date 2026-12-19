<?php
/**
 * Polylang compatibility.
 *
 * Results (cmt_result) are registered as non-public (they have no public
 * URLs of their own), so Polylang leaves them out of
 * Languages > Settings > Custom post types. This file offers them there, so
 * they can be translated like Events and Races, and makes the event results
 * page pick the right language version of each result.
 *
 * @package RaceSeriesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Offer Results in Polylang's "Custom post types" setting.
 *
 * Only the settings list is changed, so the choice stays with the site
 * owner: Results become translatable once the box is ticked there.
 *
 * @param array $post_types  Post type names.
 * @param bool  $is_settings True when Polylang builds its settings list.
 *
 * @return array
 */
function rsm_polylang_post_types( $post_types, $is_settings ) {
    if ( $is_settings ) {
        $post_types['cmt_result'] = 'cmt_result';
    }

    return $post_types;
}
add_filter( 'pll_get_post_types', 'rsm_polylang_post_types', 10, 2 );

/**
 * Whether Polylang translates the given post type.
 *
 * @param string $post_type Post type name.
 *
 * @return bool
 */
function rsm_polylang_is_translated( $post_type ) {
    return function_exists( 'pll_is_translated_post_type' ) && pll_is_translated_post_type( $post_type );
}

/**
 * IDs of an event and all its Polylang translations.
 *
 * Results point to one event (_rsm_res_event_id). When a result was made for
 * the Greek event, the English event page must still find it.
 *
 * @param int $event_id Event post ID.
 *
 * @return int[]
 */
function rsm_get_event_translation_ids( $event_id ) {
    $ids = array( absint( $event_id ) );

    if ( rsm_polylang_is_translated( 'cmt_event' ) && function_exists( 'pll_get_post_translations' ) ) {
        $ids = array_merge( $ids, array_map( 'absint', array_values( (array) pll_get_post_translations( $event_id ) ) ) );
    }

    return array_values( array_unique( array_filter( $ids ) ) );
}

/**
 * Keep one result per translation group, in the current language if it has one.
 *
 * A result that is not translated (or has no language) is shown in every
 * language, as before.
 *
 * @param WP_Post[] $posts Result posts.
 *
 * @return WP_Post[]
 */
function rsm_polylang_pick_result_translations( $posts ) {
    if ( ! rsm_polylang_is_translated( 'cmt_result' ) || ! function_exists( 'pll_get_post_translations' ) || ! function_exists( 'pll_current_language' ) ) {
        return $posts;
    }

    $current = pll_current_language( 'slug' );
    $groups  = array();
    $order   = array();

    foreach ( $posts as $post ) {
        $translations = (array) pll_get_post_translations( $post->ID );
        $ids          = array_map( 'absint', array_values( $translations ) );
        $ids[]        = $post->ID;
        sort( $ids );
        $key = implode( ',', array_unique( $ids ) );

        if ( ! isset( $groups[ $key ] ) ) {
            $groups[ $key ] = $post;
            $order[]        = $key;
            continue;
        }

        if ( $current && isset( $translations[ $current ] ) && absint( $translations[ $current ] ) === $post->ID ) {
            $groups[ $key ] = $post;
        }
    }

    $picked = array();
    foreach ( $order as $key ) {
        $picked[] = $groups[ $key ];
    }

    return $picked;
}

/**
 * The current-language translation of a result, if it is published.
 *
 * @param int $result_id Result post ID.
 *
 * @return int
 */
function rsm_polylang_result_in_current_language( $result_id ) {
    if ( ! rsm_polylang_is_translated( 'cmt_result' ) || ! function_exists( 'pll_get_post' ) ) {
        return $result_id;
    }

    $translated = absint( pll_get_post( $result_id ) );
    if ( $translated && 'publish' === get_post_status( $translated ) ) {
        return $translated;
    }

    return $result_id;
}

/*
 * -----------------------------------------------------------------------------
 * Export / import of Polylang data
 * -----------------------------------------------------------------------------
 *
 * The plugin's export carries, when Polylang is active, each item's language,
 * its translation links and the translations of the button labels that the
 * plugin registers as Polylang strings. The import applies them only when
 * Polylang is active on the receiving site too. Without Polylang on either
 * side nothing changes: the data is left out of the export, or ignored.
 */

/**
 * Whether Polylang's functions needed for export/import are available.
 *
 * @return bool
 */
function rsm_polylang_transfer_available() {
    return function_exists( 'pll_get_post_language' )
        && function_exists( 'pll_get_post_translations' )
        && function_exists( 'pll_set_post_language' )
        && function_exists( 'pll_save_post_translations' )
        && function_exists( 'pll_languages_list' );
}

/**
 * Polylang data of one post for the export.
 *
 * @param int $post_id Post ID.
 *
 * @return array|null { lang: language slug, translations: language slug => post ID }, or null.
 */
function rsm_polylang_export_post( $post_id ) {
    if ( ! rsm_polylang_transfer_available() ) {
        return null;
    }

    $lang = pll_get_post_language( $post_id, 'slug' );
    if ( ! $lang ) {
        return null;
    }

    $translations = array();
    foreach ( (array) pll_get_post_translations( $post_id ) as $slug => $id ) {
        $translations[ sanitize_key( $slug ) ] = absint( $id );
    }

    return array(
        'lang'         => sanitize_key( $lang ),
        'translations' => $translations,
    );
}

/**
 * The button label strings the plugin registers with Polylang.
 *
 * @return string[] Unique, non-empty strings (defaults and current values).
 */
function rsm_polylang_label_strings() {
    $settings = function_exists( 'rsm_get_settings' ) ? rsm_get_settings() : array();
    $defaults = array(
        'overview_registration_label' => 'Registration',
        'overview_participants_label' => 'Participants',
        'overview_live_label'         => 'Live',
        'overview_results_label'      => 'Results',
        'overview_gallery_label'      => 'Gallery',
        'sidebar_upcoming_label'      => 'Upcoming events',
        'banner_other_events_label'   => 'Other events',
    );

    $strings = array();
    foreach ( $defaults as $key => $default ) {
        $strings[] = $default;
        if ( isset( $settings[ $key ] ) && '' !== (string) $settings[ $key ] ) {
            $strings[] = (string) $settings[ $key ];
        }
    }

    return array_values( array_unique( $strings ) );
}

/**
 * Site-wide Polylang data for the export: languages and the translations of
 * the plugin's button labels.
 *
 * @return array|null
 */
function rsm_polylang_export_site() {
    if ( ! rsm_polylang_transfer_available() ) {
        return null;
    }

    $languages = array_map( 'sanitize_key', (array) pll_languages_list( array( 'fields' => 'slug' ) ) );
    $strings   = array();

    if ( function_exists( 'pll_translate_string' ) ) {
        foreach ( rsm_polylang_label_strings() as $string ) {
            $translations = array();
            foreach ( $languages as $lang ) {
                $translated = pll_translate_string( $string, $lang );
                if ( is_string( $translated ) && '' !== $translated && $translated !== $string ) {
                    $translations[ $lang ] = $translated;
                }
            }
            if ( $translations ) {
                $strings[] = array(
                    'string'       => $string,
                    'translations' => $translations,
                );
            }
        }
    }

    return array(
        'languages' => $languages,
        'strings'   => $strings,
    );
}

/**
 * Remember an imported item's Polylang data until all items are imported.
 *
 * Called by the importer for every item it created or updated.
 *
 * @param string     $post_type Post type.
 * @param int        $new_id    Post ID on this site.
 * @param array|null $pll       The item's 'pll' entry from the export.
 * @param bool       $reset     Return the queue and empty it.
 *
 * @return array Queued items when $reset is true.
 */
function rsm_polylang_import_queue( $post_type = '', $new_id = 0, $pll = null, $reset = false ) {
    static $queue = array();

    if ( $reset ) {
        $items = $queue;
        $queue = array();
        return $items;
    }

    if ( is_array( $pll ) && ! empty( $pll['lang'] ) ) {
        $queue[] = array(
            'post_type' => (string) $post_type,
            'new_id'    => absint( $new_id ),
            'pll'       => $pll,
        );
    }

    return array();
}

/**
 * Apply the queued Polylang data after an import.
 *
 * Sets each created or updated item's language, then links the translations
 * whose posts were part of the import (or already existed with the same slug).
 *
 * @param array $maps Post type => array( old ID => new ID ).
 *
 * @return array|null Summary, or null when there was nothing to do.
 */
function rsm_polylang_import_posts( $maps ) {
    $queue = rsm_polylang_import_queue( '', 0, null, true );

    if ( ! $queue || ! rsm_polylang_transfer_available() ) {
        return null;
    }

    $site_languages = array_map( 'sanitize_key', (array) pll_languages_list( array( 'fields' => 'slug' ) ) );
    $summary        = array(
        'languages_set'     => 0,
        'groups_linked'     => 0,
        'missing_languages' => array(),
        'untranslated'      => array(),
    );

    // 1. Languages.
    foreach ( $queue as $item ) {
        $lang = sanitize_key( $item['pll']['lang'] );

        if ( function_exists( 'pll_is_translated_post_type' ) && ! pll_is_translated_post_type( $item['post_type'] ) ) {
            $summary['untranslated'][ $item['post_type'] ] = $item['post_type'];
            continue;
        }
        if ( ! in_array( $lang, $site_languages, true ) ) {
            $summary['missing_languages'][ $lang ] = $lang;
            continue;
        }

        pll_set_post_language( $item['new_id'], $lang );
        $summary['languages_set']++;
    }

    // 2. Translation links.
    $done = array();
    foreach ( $queue as $item ) {
        if ( empty( $item['pll']['translations'] ) || ! is_array( $item['pll']['translations'] ) ) {
            continue;
        }

        $map   = isset( $maps[ $item['post_type'] ] ) ? $maps[ $item['post_type'] ] : array();
        $group = array();

        foreach ( $item['pll']['translations'] as $lang => $old_id ) {
            $lang   = sanitize_key( $lang );
            $old_id = absint( $old_id );
            if ( ! $old_id || ! isset( $map[ $old_id ] ) ) {
                continue;
            }
            $new_id = (int) $map[ $old_id ];
            // Only posts that really are in that language here.
            if ( pll_get_post_language( $new_id, 'slug' ) === $lang ) {
                $group[ $lang ] = $new_id;
            }
        }

        if ( count( $group ) < 2 ) {
            continue;
        }

        ksort( $group );
        $signature = implode( ',', $group );
        if ( isset( $done[ $signature ] ) ) {
            continue;
        }
        $done[ $signature ] = true;

        pll_save_post_translations( $group );
        $summary['groups_linked']++;
    }

    return $summary;
}

/**
 * Import the translations of the plugin's button labels.
 *
 * Polylang has no public function to save string translations, so this uses
 * its PLL_MO class the way Polylang's own Strings translations screen does.
 * Only strings the plugin registers are accepted. Any problem is skipped
 * quietly: the labels can still be translated by hand.
 *
 * @param array $site The export's 'polylang' entry.
 *
 * @return int Number of translations saved.
 */
function rsm_polylang_import_strings( $site ) {
    if ( empty( $site['strings'] ) || ! is_array( $site['strings'] ) ) {
        return 0;
    }
    if ( ! class_exists( 'PLL_MO' ) || ! function_exists( 'PLL' ) ) {
        return 0;
    }

    $allowed = rsm_polylang_label_strings();
    $by_lang = array();

    foreach ( $site['strings'] as $entry ) {
        if ( ! is_array( $entry ) || ! isset( $entry['string'] ) || empty( $entry['translations'] ) || ! is_array( $entry['translations'] ) ) {
            continue;
        }
        $string = sanitize_text_field( (string) $entry['string'] );
        if ( ! in_array( $string, $allowed, true ) ) {
            continue;
        }
        foreach ( $entry['translations'] as $lang => $translation ) {
            $translation = sanitize_text_field( (string) $translation );
            if ( '' !== $translation ) {
                $by_lang[ sanitize_key( $lang ) ][ $string ] = $translation;
            }
        }
    }

    $saved = 0;

    try {
        $pll = PLL();
        if ( ! $pll || empty( $pll->model ) ) {
            return 0;
        }

        foreach ( $by_lang as $lang => $pairs ) {
            // Polylang 3.7+ answers get_language() through its languages sub-model.
            $language = $pll->model->get_language( $lang );
            if ( ! $language ) {
                continue;
            }

            $mo = new PLL_MO();
            $mo->import_from_db( $language );
            foreach ( $pairs as $original => $translation ) {
                $mo->add_entry( $mo->make_entry( $original, $translation ) );
                $saved++;
            }
            $mo->export_to_db( $language );
        }
    } catch ( Throwable $e ) {
        return $saved;
    }

    return $saved;
}
