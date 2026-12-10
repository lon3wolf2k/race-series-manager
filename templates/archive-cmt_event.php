<?php
/**
 * Events archive template (/events/).
 *
 * Lists every published event as a card; see includes/events-list.php.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

$rsm_intro = function_exists( 'get_the_post_type_description' ) ? get_the_post_type_description() : '';
?>

<div class="rsm-events-page">
    <header class="rsm-events-page__header">
        <h1 class="rsm-events-page__title"><?php post_type_archive_title(); ?></h1>
        <?php if ( $rsm_intro ) : ?>
            <p class="rsm-events-page__intro"><?php echo esc_html( wp_strip_all_tags( $rsm_intro ) ); ?></p>
        <?php endif; ?>
    </header>

    <?php echo rsm_get_events_list_markup(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
</div>

<?php
get_footer();
