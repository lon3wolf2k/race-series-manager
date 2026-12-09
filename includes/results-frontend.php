<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Front-end για Event results ΧΩΡΙΣ extra WordPress page.
 *
 * Λογική:
 * - Στο single Event βάζουμε κουμπί που πάει στο:
 *     /event-slug/?rsm_event_results=1
 * - Αυτό το αρχείο “πιάνει” το query param στο template_redirect
 *   και εμφανίζει μια σελίδα με όλα τα editions/years (cmt_result)
 *   που είναι συνδεδεμένα με το συγκεκριμένο Event.
 */

/**
 * Δίνει URL αποτελεσμάτων για ένα event:
 *   /event-slug/?rsm_event_results=1
 */
function rsm_get_results_page_url( $event_id ) {
    $event_id = intval( $event_id );
    if ( ! $event_id ) {
        return '';
    }

    $url = get_permalink( $event_id );
    if ( ! $url ) {
        return '';
    }

    $url = add_query_arg( 'rsm_event_results', '1', $url );
    return $url;
}

/**
 * Χτίζει το HTML block με τα αποτελέσματα ενός event.
 */
function rsm_build_event_results_block( $event_id ) {
    $event_id = intval( $event_id );

    $args = array(
        'post_type'      => 'cmt_result',
        'post_status'    => 'publish',
        'posts_per_page' => -1,
        // Polylang: also results attached to a translation of this event;
        // the language version is picked below, not by Polylang's filter.
        'lang'           => '',
        'meta_query'     => array(
            array(
                'key'     => '_rsm_res_event_id',
                'value'   => function_exists( 'rsm_get_event_translation_ids' ) ? rsm_get_event_translation_ids( $event_id ) : array( $event_id ),
                'compare' => 'IN',
            ),
        ),
    );

    $q = new WP_Query( $args );

    if ( function_exists( 'rsm_polylang_pick_result_translations' ) ) {
        $q->posts = rsm_polylang_pick_result_translations( $q->posts );
        $q->post_count = count( $q->posts );
    }

    // Newest edition first, comparing numbers naturally ("14th" before "9th",
    // "2025" before "2024"). Sorting by the meta value in SQL compared text
    // and also hid results with an empty edition.
    usort(
        $q->posts,
        function ( $a, $b ) {
            $edition_a = (string) get_post_meta( $a->ID, '_rsm_res_edition', true );
            $edition_b = (string) get_post_meta( $b->ID, '_rsm_res_edition', true );
            $cmp       = strnatcasecmp( $edition_b, $edition_a );

            return 0 !== $cmp ? $cmp : strcmp( $b->post_date, $a->post_date );
        }
    );

    ob_start();
    ?>
    <div class="rsm-event-results-page">
        <h1 class="rsm-event-results-title">
            <?php
            $event_title = get_the_title( $event_id );
            if ( $event_title ) {
                echo esc_html(
                    sprintf(
                        /* translators: %s: event title */
                        __( 'Results for %s', 'race-series-manager' ),
                        $event_title
                    )
                );
            } else {
                esc_html_e( 'Event results', 'race-series-manager' );
            }
            ?>
        </h1>

        <?php if ( $q->have_posts() ) : ?>
            <p class="rsm-event-results-intro">
                <?php esc_html_e( 'Select an edition/year to view the full results file or external results page.', 'race-series-manager' ); ?>
            </p>

            <div class="rsm-event-results-list">
                <?php
                while ( $q->have_posts() ) :
                    $q->the_post();
                    $res_id   = get_the_ID();
                    $event_name  = get_post_meta( $res_id, '_rsm_res_event_name', true );
                    $edition  = get_post_meta( $res_id, '_rsm_res_edition', true );
                    $pdf_id   = get_post_meta( $res_id, '_rsm_res_pdf_id', true );
                    $external = get_post_meta( $res_id, '_rsm_res_external_url', true );

                    $pdf_url = '';
                    if ( $pdf_id ) {
                        $pdf_url = wp_get_attachment_url( $pdf_id );
                    }

                    // Επιλέγουμε πού θα πάει ο χρήστης: προτεραιότητα στο external URL
                    $target_url   = '';
                    $target_label = '';

                    if ( $external ) {
                        $target_url   = $external;
                        $target_label = __( 'Open results page', 'race-series-manager' );
                    } elseif ( $pdf_url ) {
                        $target_url   = $pdf_url;
                        $target_label = __( 'Open results PDF', 'race-series-manager' );
                    }

                    ?>
                    <div class="rsm-event-result-item">
                        <div class="rsm-event-result-text">
                            <?php if ( $edition ) : ?>
                                <h2 class="rsm-event-result-edition"><?php echo esc_html( $edition ); ?></h2>
                            <?php else : ?>
                                <h2 class="rsm-event-result-edition"><?php esc_html_e( 'Results', 'race-series-manager' ); ?></h2>
                            <?php endif; ?>

                            <?php if ( $event_name ) : ?>
                                <div class="rsm-event-result-name"><?php echo esc_html( $event_name ); ?></div>
                            <?php endif; ?>
                        </div>

                        <div class="rsm-event-result-actions">
                            <?php if ( function_exists( 'rsm_result_has_table' ) && rsm_result_has_table( $res_id ) ) : ?>
                                <a href="<?php echo esc_url( add_query_arg( 'rsm_result', $res_id, rsm_get_results_page_url( $event_id ) ) ); ?>"
                                   class="rsm-btn">
                                    <?php esc_html_e( 'View results table', 'race-series-manager' ); ?>
                                </a>
                            <?php endif; ?>
                            <?php if ( $target_url ) : ?>
                                <a href="<?php echo esc_url( $target_url ); ?>"
                                   class="rsm-btn rsm-btn-outline"
                                   target="_blank"
                                   rel="noopener">
                                    <?php echo esc_html( $target_label ); ?>
                                </a>
                            <?php elseif ( ! ( function_exists( 'rsm_result_has_table' ) && rsm_result_has_table( $res_id ) ) ) : ?>
                                <span class="rsm-event-result-missing">
                                    <?php esc_html_e( 'No file or link set for this edition.', 'race-series-manager' ); ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php
                endwhile;
                wp_reset_postdata();
                ?>
            </div>
        <?php else : ?>
            <p>
                <?php esc_html_e( 'No results found for this event yet.', 'race-series-manager' ); ?>
            </p>
        <?php endif; ?>
    </div>
    <?php

    return ob_get_clean();
}

/**
 * template_redirect: αν είμαστε σε single Event ΚΑΙ υπάρχει ?rsm_event_results=1,
 * τότε δείχνουμε τη σελίδα αποτελεσμάτων του event.
 */
function rsm_maybe_render_event_results_page() {
    if ( ! is_singular( 'cmt_event' ) ) {
        return;
    }

    if ( ! isset( $_GET['rsm_event_results'] ) ) {
        return;
    }

    $event_id = get_queried_object_id();
    if ( ! $event_id || post_password_required( $event_id ) ) {
        return; // Password-protected events show the normal page with the password form.
    }

    // Βάζουμε status 200 και φορτώνουμε κανονικά το header/footer του theme.
    status_header( 200 );

    get_header();

    echo '<div class="rsm-event-results-page-wrapper">';

    $result_id = isset( $_GET['rsm_result'] ) ? absint( $_GET['rsm_result'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    if ( $result_id && rsm_is_event_result( $result_id, $event_id ) ) {
        echo rsm_build_result_table_page( $result_id, $event_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    } else {
        echo rsm_build_event_results_block( $event_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }

    echo '</div>';

    get_footer();
    exit;
}
add_action( 'template_redirect', 'rsm_maybe_render_event_results_page' );

/**
 * Whether a published result record belongs to an event.
 *
 * @param int $result_id Result post ID.
 * @param int $event_id  Event post ID.
 *
 * @return bool
 */
function rsm_is_event_result( $result_id, $event_id ) {
    return 'cmt_result' === get_post_type( $result_id )
        && 'publish' === get_post_status( $result_id )
        && in_array(
            absint( get_post_meta( $result_id, '_rsm_res_event_id', true ) ),
            function_exists( 'rsm_get_event_translation_ids' ) ? rsm_get_event_translation_ids( $event_id ) : array( absint( $event_id ) ),
            true
        );
}

/**
 * Page body for one edition's results table.
 *
 * @param int $result_id Result post ID.
 * @param int $event_id  Event post ID.
 *
 * @return string HTML.
 */
function rsm_build_result_table_page( $result_id, $event_id ) {
    $edition  = get_post_meta( $result_id, '_rsm_res_edition', true );
    $pdf_id   = get_post_meta( $result_id, '_rsm_res_pdf_id', true );
    $pdf_url  = $pdf_id ? wp_get_attachment_url( $pdf_id ) : '';
    $external = get_post_meta( $result_id, '_rsm_res_external_url', true );

    ob_start();
    ?>
    <div class="rsm-event-results-page">
        <p class="rsm-event-results-back">
            <a href="<?php echo esc_url( rsm_get_results_page_url( $event_id ) ); ?>">&larr; <?php esc_html_e( 'All editions', 'race-series-manager' ); ?></a>
        </p>
        <h1 class="rsm-event-results-title">
            <?php
            echo esc_html(
                trim(
                    sprintf(
                        /* translators: 1: event title, 2: edition */
                        __( 'Results for %1$s %2$s', 'race-series-manager' ),
                        get_the_title( $event_id ),
                        $edition
                    )
                )
            );
            ?>
        </h1>
        <?php if ( $pdf_url || $external ) : ?>
            <p class="rsm-event-result-actions">
                <?php if ( $pdf_url ) : ?>
                    <a href="<?php echo esc_url( $pdf_url ); ?>" class="rsm-btn rsm-btn-outline" target="_blank" rel="noopener"><?php esc_html_e( 'Open results PDF', 'race-series-manager' ); ?></a>
                <?php endif; ?>
                <?php if ( $external ) : ?>
                    <a href="<?php echo esc_url( $external ); ?>" class="rsm-btn rsm-btn-outline" target="_blank" rel="noopener"><?php esc_html_e( 'Open results page', 'race-series-manager' ); ?></a>
                <?php endif; ?>
            </p>
        <?php endif; ?>
        <?php echo rsm_render_results_table( $result_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
    </div>
    <?php
    return ob_get_clean();
}
