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
