<?php
/**
 * Flatsome UX Builder elements for the plugin's shortcodes.
 *
 * Flatsome fires `ux_builder_setup` only while its UX Builder loads, and
 * defines add_ux_builder_shortcode() only then. With any other theme, or
 * with Flatsome outside the builder, nothing here runs: the shortcodes
 * themselves are registered elsewhere and are not changed.
 *
 * Each element only writes the plugin's shortcode with its attributes
 * into the page, so pages keep working if Flatsome is switched off.
 *
 * @package RaceSeriesManager
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

add_action( 'ux_builder_setup', 'rsm_ux_builder_register_elements' );

/**
 * Register the plugin's shortcodes as UX Builder elements.
 */
function rsm_ux_builder_register_elements() {
    if ( ! function_exists( 'add_ux_builder_shortcode' ) ) {
        return;
    }

    foreach ( rsm_ux_builder_elements() as $tag => $element ) {
        add_ux_builder_shortcode( $tag, $element );
    }
}

/**
 * Element definitions, keyed by shortcode tag.
 *
 * Option names are the shortcode's attributes (see shortcode_atts() of
 * each shortcode) and defaults are the shortcode's own defaults, because
 * the builder leaves out an attribute whose value equals its default.
 *
 * @return array
 */
function rsm_ux_builder_elements() {
    $common = array(
        'category'  => 'Race Series Manager',
        'thumbnail' => RSM_PLUGIN_URL . 'assets/images/rsm-ux-builder.svg',
        'wrap'      => false,
    );

    $events  = rsm_ux_builder_post_choices( 'cmt_event' );
    $races   = rsm_ux_builder_post_choices( 'cmt_race' );
    $results = rsm_ux_builder_post_choices( 'cmt_result' );

    $event_option = array(
        'type'        => 'select',
        'heading'     => __( 'Event', 'race-series-manager' ),
        'description' => __( 'Choose one of your events.', 'race-series-manager' ),
        'default'     => '',
        'options'     => $events,
    );

    $elements = array(
        'rsm_events'         => array(
            'name'    => __( 'RSM Events list', 'race-series-manager' ),
            'options' => array(
                'show'     => array(
                    'type'    => 'select',
                    'heading' => __( 'Events to show', 'race-series-manager' ),
                    'default' => 'all',
                    'options' => array(
                        'all'      => __( 'All events', 'race-series-manager' ),
                        'upcoming' => __( 'Upcoming only', 'race-series-manager' ),
                        'past'     => __( 'Past only', 'race-series-manager' ),
                    ),
                ),
                'limit'    => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Maximum number of events', 'race-series-manager' ),
                    'description' => __( '0 shows all of them.', 'race-series-manager' ),
                    'default'     => '0',
                ),
                'featured' => array(
                    'type'        => 'select',
                    'heading'     => __( 'Next event as a wide card', 'race-series-manager' ),
                    'default'     => 'yes',
                    'options'     => array(
                        'yes' => __( 'Yes', 'race-series-manager' ),
                        'no'  => __( 'No', 'race-series-manager' ),
                    ),
                ),
            ),
        ),
        'rsm_event_overview' => array(
            'name'    => __( 'RSM Event overview', 'race-series-manager' ),
            'options' => array(
                'event' => $event_option,
            ),
        ),
        'rsm_race_showcase'  => array(
            'name'    => __( 'RSM Race showcase', 'race-series-manager' ),
            'options' => array(
                'event' => $event_option,
                'count' => array(
                    'type'    => 'slider',
                    'heading' => __( 'Number of races', 'race-series-manager' ),
                    'default' => 4,
                    'min'     => 1,
                    'max'     => 12,
                ),
                'title' => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Title', 'race-series-manager' ),
                    'description' => __( 'Leave empty for no title.', 'race-series-manager' ),
                    'default'     => '',
                ),
            ),
        ),
        'rsm_race_profiles'  => array(
            'name'    => __( 'RSM Race profiles', 'race-series-manager' ),
            'options' => array(
                'event' => array_merge(
                    $event_option,
                    array( 'description' => __( 'Empty: the event of the page being viewed.', 'race-series-manager' ) )
                ),
                'title' => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Title', 'race-series-manager' ),
                    'description' => __( 'Leave empty for no title.', 'race-series-manager' ),
                    'default'     => '',
                ),
                'bg'    => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Background colour', 'race-series-manager' ),
                    'description' => __( 'Hex colour such as #0f3a55. Empty: default.', 'race-series-manager' ),
                    'default'     => '',
                ),
                'fill'  => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Profile colour', 'race-series-manager' ),
                    'description' => __( 'Hex colour such as #f7941d. Empty: default.', 'race-series-manager' ),
                    'default'     => '',
                ),
                'size'  => array(
                    'type'    => 'select',
                    'heading' => __( 'Size', 'race-series-manager' ),
                    'default' => 'compact',
                    'options' => array(
                        'compact' => __( 'Compact (banner height)', 'race-series-manager' ),
                        'large'   => __( 'Large', 'race-series-manager' ),
                    ),
                ),
            ),
        ),
        'rsm_race_profiles_cards' => array(
            'name'    => __( 'RSM Race profiles & cards', 'race-series-manager' ),
            'options' => array(
                'event' => array_merge(
                    $event_option,
                    array( 'description' => __( 'Empty: the event of the page being viewed.', 'race-series-manager' ) )
                ),
                'title' => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Title', 'race-series-manager' ),
                    'description' => __( 'Leave empty for no title.', 'race-series-manager' ),
                    'default'     => '',
                ),
                'bg'    => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Background colour', 'race-series-manager' ),
                    'description' => __( 'Hex colour such as #0f3a55. Empty: default.', 'race-series-manager' ),
                    'default'     => '',
                ),
                'fill'  => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Profile colour', 'race-series-manager' ),
                    'description' => __( 'Hex colour such as #f7941d. Empty: default.', 'race-series-manager' ),
                    'default'     => '',
                ),
            ),
        ),
        'rsm_event_banner'   => array(
            'name'    => __( 'RSM Event banner', 'race-series-manager' ),
            'options' => array(
                'event' => $event_option,
                'title' => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Title', 'race-series-manager' ),
                    'description' => __( 'Leave empty to use the event title.', 'race-series-manager' ),
                    'default'     => '',
                ),
            ),
        ),
        'rsm_event_link'     => array(
            'name'    => __( 'RSM Event link', 'race-series-manager' ),
            'options' => array(
                'event' => $event_option,
                'label' => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Link text', 'race-series-manager' ),
                    'description' => __( 'Leave empty to use the title.', 'race-series-manager' ),
                    'default'     => '',
                ),
            ),
        ),
        'rsm_race_link'      => array(
            'name'    => __( 'RSM Race link', 'race-series-manager' ),
            'options' => array(
                'race'  => array(
                    'type'        => 'select',
                    'heading'     => __( 'Race', 'race-series-manager' ),
                    'description' => __( 'Choose one of your races.', 'race-series-manager' ),
                    'default'     => '',
                    'options'     => $races,
                ),
                'label' => array(
                    'type'        => 'textfield',
                    'heading'     => __( 'Link text', 'race-series-manager' ),
                    'description' => __( 'Leave empty to use the title.', 'race-series-manager' ),
                    'default'     => '',
                ),
            ),
        ),
        'rsm_results_table'  => array(
            'name'    => __( 'RSM Results table', 'race-series-manager' ),
            'options' => array(
                'id' => array(
                    'type'        => 'select',
                    'heading'     => __( 'Results', 'race-series-manager' ),
                    'description' => __( 'Choose one of your Results entries.', 'race-series-manager' ),
                    'default'     => '',
                    'options'     => $results,
                ),
            ),
        ),
    );

    foreach ( $elements as $tag => $element ) {
        $elements[ $tag ] = array_merge( $common, $element );
    }

    /**
     * Filter the UX Builder element definitions.
     *
     * @param array $elements Element arguments keyed by shortcode tag.
     */
    return apply_filters( 'rsm_ux_builder_elements', $elements );
}

/**
 * Dropdown choices (post ID => title) for one of the plugin's post types.
 *
 * Lists every language when Polylang is active, with the language code
 * in front of the title, and marks posts that are not published yet.
 * The first choice is empty, so nothing is picked by mistake.
 *
 * @param string $post_type cmt_event, cmt_race or cmt_result.
 * @return array
 */
function rsm_ux_builder_post_choices( $post_type ) {
    $choices = array(
        '' => __( '— Select —', 'race-series-manager' ),
    );

    $args = array(
        'post_type'        => $post_type,
        'post_status'      => array( 'publish', 'future', 'draft', 'pending', 'private' ),
        'posts_per_page'   => 500,
        'orderby'          => 'title',
        'order'            => 'ASC',
        'no_found_rows'    => true,
        'suppress_filters' => false,
    );

    $has_polylang = function_exists( 'pll_get_post_language' );
    if ( $has_polylang ) {
        $args['lang'] = ''; // All languages.
    }

    $posts = get_posts( $args );

    foreach ( $posts as $post ) {
        $title = get_the_title( $post );
        if ( '' === trim( wp_strip_all_tags( $title ) ) ) {
            /* translators: %d: post ID. */
            $title = sprintf( __( '(no title) #%d', 'race-series-manager' ), $post->ID );
        }
        $label = wp_strip_all_tags( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) );

        if ( $has_polylang ) {
            $lang = pll_get_post_language( $post->ID );
            if ( $lang ) {
                $label = '[' . strtoupper( $lang ) . '] ' . $label;
            }
        }

        if ( 'publish' !== $post->post_status ) {
            $status = get_post_status_object( $post->post_status );
            if ( $status && ! empty( $status->label ) ) {
                $label .= ' (' . $status->label . ')';
            }
        }

        $choices[ (string) $post->ID ] = $label;
    }

    return $choices;
}
