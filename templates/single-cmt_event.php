<?php
/**
 * Single Event template (cmt_event)
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

get_header();

while ( have_posts() ) :
    the_post();

    // Password-protected: show only the password form, none of the details.
    if ( post_password_required() ) {
        echo '<div class="rsm-password-protected">' . get_the_password_form() . '</div>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- core form.
        continue;
    }

    $settings      = function_exists( 'rsm_get_settings' ) ? rsm_get_settings() : array();
    $race_ordering = function_exists( 'rsm_get_race_ordering_args' ) ? rsm_get_race_ordering_args( $settings ) : array(
        'orderby' => 'ID',
        'order'   => 'ASC',
    );

    $event_id      = get_the_ID();

    // Extra event sections from meta:
    $announcement  = get_post_meta( $event_id, '_rsm_event_announcement', true );
    $rules         = get_post_meta( $event_id, '_rsm_event_rules', true );
    $schedule      = get_post_meta( $event_id, '_rsm_event_schedule', true );
    $access        = get_post_meta( $event_id, '_rsm_event_access', true );
    $travel        = get_post_meta( $event_id, '_rsm_event_travel', true );
    $has_info      = '' !== trim( (string) get_post_field( 'post_content', $event_id ) );
    $use_tabs      = ! empty( $settings['event_tabs'] );

    // Registration / live URLs (ΜΟΝΟ URLs)
    $reg_url       = get_post_meta( $event_id, '_rsm_event_registration_url', true );
    $part_url      = get_post_meta( $event_id, '_rsm_event_participants_url', true );
    $live_url      = get_post_meta( $event_id, '_rsm_event_live_url', true );
    $gallery_url   = get_post_meta( $event_id, '_rsm_event_gallery_url', true );

    // Fetch linked races for sidebar list.
    $linked_races_args = array(
        'post_type'      => 'cmt_race',
        'posts_per_page' => -1,
        'meta_query'     => array(
            array(
                'key'   => '_rsm_race_event_id',
                'value' => $event_id,
            ),
        ),
    );

    $linked_races = new WP_Query( array_merge( $linked_races_args, $race_ordering ) );

    // Results page URL if exists helper.
    $results_url = '';
    if ( function_exists( 'rsm_get_results_page_url' ) ) {
        $results_url = rsm_get_results_page_url( $event_id );
    }
    ?>

<div class="rsm-race-wrapper rsm-event-wrapper">
    <div class="rsm-race-layout rsm-event-layout">

        <main class="rsm-race-main rsm-event-main">

            <!-- HERO IMAGE -->
            <?php if ( has_post_thumbnail() ) : ?>
                <div class="rsm-hero rsm-event-hero">
                    <?php the_post_thumbnail( 'large' ); ?>
                </div>
            <?php endif; ?>

            <!-- BREADCRUMB -->
            <nav class="rsm-breadcrumb">
                <a href="<?php echo esc_url( home_url() ); ?>">
                    <?php esc_html_e( 'Home', 'race-series-manager' ); ?>
                </a>
                <span class="rsm-breadcrumb-sep">/</span>
                <span><?php the_title(); ?></span>
            </nav>

            <!-- TITLE -->
            <header class="rsm-race-header rsm-event-header">
                <h1 class="rsm-race-title rsm-event-title"><?php the_title(); ?></h1>
            </header>

            <!-- TABS / ANCHOR NAV -->
            <nav class="rsm-event-tabs" aria-label="<?php esc_attr_e( 'Event information', 'race-series-manager' ); ?>"<?php echo $use_tabs ? ' data-rsm-tabs="1"' : ''; ?>>
                <?php if ( $has_info ) : ?>
                    <a href="#event-info" class="rsm-event-tab is-active">
                        <?php esc_html_e( 'Info', 'race-series-manager' ); ?>
                    </a>
                <?php endif; ?>

                <?php if ( ! empty( $announcement ) ) : ?>
                    <a href="#event-announcement" class="rsm-event-tab">
                        <?php esc_html_e( 'Announcement', 'race-series-manager' ); ?>
                    </a>
                <?php endif; ?>

                <?php if ( ! empty( $rules ) ) : ?>
                    <a href="#event-rules" class="rsm-event-tab">
                        <?php esc_html_e( 'Rules', 'race-series-manager' ); ?>
                    </a>
                <?php endif; ?>

                <?php if ( ! empty( $schedule ) ) : ?>
                    <a href="#event-schedule" class="rsm-event-tab">
                        <?php esc_html_e( 'Program', 'race-series-manager' ); ?>
                    </a>
                <?php endif; ?>

                <?php if ( ! empty( $access ) ) : ?>
                    <a href="#event-access" class="rsm-event-tab">
                        <?php esc_html_e( 'Access', 'race-series-manager' ); ?>
                    </a>
                <?php endif; ?>

                <?php if ( ! empty( $travel ) ) : ?>
                    <a href="#event-travel" class="rsm-event-tab">
                        <?php esc_html_e( 'Travel & stay', 'race-series-manager' ); ?>
                    </a>
                <?php endif; ?>
            </nav>

            <!-- MAIN EVENT CONTENT (WordPress editor) -->
            <?php if ( $has_info ) : ?>
                <section id="event-info" class="rsm-race-section rsm-race-section--content rsm-event-section rsm-event-section--info">
                    <?php the_content(); ?>
                </section>
            <?php endif; ?>

            <!-- 1. RACE ANNOUNCEMENT -->
            <?php if ( ! empty( $announcement ) ) : ?>
                <section id="event-announcement" class="rsm-race-section rsm-event-section rsm-event-section--announcement">
                    <h2 class="rsm-section-title rsm-event-section-title rsm-event-section-title--announcement">
                        <span class="rsm-event-section-icon">📢</span>
                        <span><?php esc_html_e( 'Race announcement', 'race-series-manager' ); ?></span>
                    </h2>
                    <hr class="rsm-section-divider" />
                    <div class="rsm-event-section-body">
    <?php echo wp_kses_post( wpautop( $announcement ) ); ?>
</div>

                </section>
            <?php endif; ?>

            <!-- 2. RULES & REGULATIONS -->
            <?php if ( ! empty( $rules ) ) : ?>
                <section id="event-rules" class="rsm-race-section rsm-event-section rsm-event-section--rules">
                    <h2 class="rsm-section-title rsm-event-section-title rsm-event-section-title--rules">
                        <span class="rsm-event-section-icon">⚖️</span>
                        <span><?php esc_html_e( 'Rules & regulations', 'race-series-manager' ); ?></span>
                    </h2>
                    <hr class="rsm-section-divider" />
                    <div class="rsm-event-section-body">
    <?php echo wp_kses_post( wpautop( $rules ) ); ?>
</div>
                </section>
            <?php endif; ?>

            <!-- 3. SCHEDULE -->
            <?php if ( ! empty( $schedule ) ) : ?>
                <section id="event-schedule" class="rsm-race-section rsm-event-section rsm-event-section--schedule">
                    <h2 class="rsm-section-title rsm-event-section-title rsm-event-section-title--schedule">
                        <span class="rsm-event-section-icon">🗓</span>
                        <span><?php esc_html_e( 'Schedule', 'race-series-manager' ); ?></span>
                    </h2>
                    <hr class="rsm-section-divider" />
                    <div class="rsm-event-section-body">
    <?php echo wp_kses_post( wpautop( $schedule ) ); ?>
</div>

                </section>
            <?php endif; ?>

            <!-- 4. RACE ACCESS -->
            <?php if ( ! empty( $access ) ) : ?>
                <section id="event-access" class="rsm-race-section rsm-event-section rsm-event-section--access">
                    <h2 class="rsm-section-title rsm-event-section-title rsm-event-section-title--access">
                        <span class="rsm-event-section-icon">🚌</span>
                        <span><?php esc_html_e( 'Race access', 'race-series-manager' ); ?></span>
                    </h2>
                    <hr class="rsm-section-divider" />
                    <div class="rsm-event-section-body">
    <?php echo wp_kses_post( wpautop( $access ) ); ?>
</div>

                </section>
            <?php endif; ?>

            <!-- 5. TRAVEL & ACCOMMODATION -->
            <?php if ( ! empty( $travel ) ) : ?>
                <section id="event-travel" class="rsm-race-section rsm-event-section rsm-event-section--travel">
                    <h2 class="rsm-section-title rsm-event-section-title rsm-event-section-title--travel">
                        <span class="rsm-event-section-icon">🛏</span>
                        <span><?php esc_html_e( 'Travel & accommodation', 'race-series-manager' ); ?></span>
                    </h2>
                    <hr class="rsm-section-divider" />
                    <div class="rsm-event-section-body">
    <?php echo wp_kses_post( wpautop( $travel ) ); ?>
</div>
                </section>
            <?php endif; ?>

        </main>

        <!-- SIDEBAR -->
        <aside class="rsm-race-sidebar rsm-event-sidebar">
            <div class="rsm-race-sidebar-inner rsm-event-sidebar-inner">

                <!-- ACTION BUTTONS -->
                <div class="rsm-event-sidebar-actions" style="margin-bottom:16px;">

                    <?php if ( $reg_url ) : ?>
                        <a href="<?php echo esc_url( $reg_url ); ?>"
                           class="rsm-summary-btn rsm-btn-register"<?php echo rsm_action_link_target_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
                            <?php echo esc_html( rsm_get_setting_label( rsm_get_settings(), 'overview_registration_label', 'Registration' ) ); ?>
                        </a>
                    <?php endif; ?>

                    <?php if ( $part_url ) : ?>
                        <a href="<?php echo esc_url( $part_url ); ?>"
                           class="rsm-summary-btn"<?php echo rsm_action_link_target_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
                            <?php esc_html_e( 'Participants', 'race-series-manager' ); ?>
                        </a>
                    <?php endif; ?>

                    <?php if ( $live_url ) : ?>
                        <a href="<?php echo esc_url( $live_url ); ?>"
                           class="rsm-summary-btn"<?php echo rsm_action_link_target_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
                            <?php esc_html_e( 'Live', 'race-series-manager' ); ?>
                        </a>
                    <?php endif; ?>

                    <?php $rsm_results_picker = ( $results_url && function_exists( 'rsm_render_results_picker' ) ) ? rsm_render_results_picker( $event_id ) : ''; ?>
                    <?php if ( $rsm_results_picker ) : ?>
                        <?php echo $rsm_results_picker; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
                    <?php elseif ( $results_url ) : ?>
                        <a href="<?php echo esc_url( $results_url ); ?>"
                           class="rsm-summary-btn rsm-event-results-btn"<?php echo rsm_action_link_target_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
                            <?php esc_html_e( 'Results', 'race-series-manager' ); ?>
                        </a>
                    <?php endif; ?>

                    <?php if ( $gallery_url ) : ?>
                        <a href="<?php echo esc_url( $gallery_url ); ?>"
                           class="rsm-summary-btn rsm-event-gallery-btn"<?php echo rsm_action_link_target_attr(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed string. ?>>
                            <?php echo esc_html( rsm_get_setting_label( rsm_get_settings(), 'overview_gallery_label', 'Gallery' ) ); ?>
                        </a>
                    <?php endif; ?>
                </div>

                <h2 class="rsm-sidebar-title">
                    <?php esc_html_e( 'Event races', 'race-series-manager' ); ?>
                </h2>

                <?php if ( $linked_races->have_posts() ) : ?>
                    <ul class="rsm-event-races-list">
                        <?php
                        while ( $linked_races->have_posts() ) :
                            $linked_races->the_post();
                            $race_id   = get_the_ID();
                            $distance  = get_post_meta( $race_id, '_rsm_race_distance', true );
                            $elevation = get_post_meta( $race_id, '_rsm_race_elevation', true );
                            ?>
                            <li class="rsm-event-race-item">
                                <a href="<?php echo esc_url( get_permalink( $race_id ) ); ?>" class="rsm-event-race-link">
                                    <span class="rsm-event-race-title"><?php echo esc_html( get_the_title( $race_id ) ); ?></span>
                                    <?php echo rsm_get_race_status_badge( $race_id ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in helper. ?>
                                    <?php if ( $distance || $elevation ) : ?>
                                        <span class="rsm-event-race-meta">
                                            <?php if ( $distance ) : ?>
                                                <span class="rsm-event-race-distance"><?php echo esc_html( $distance ); ?></span>
                                            <?php endif; ?>
                                            <?php if ( $elevation ) : ?>
                                                <span class="rsm-event-race-elevation"> · <?php echo esc_html( $elevation ); ?></span>
                                            <?php endif; ?>
                                        </span>
                                    <?php endif; ?>
                                </a>
                            </li>
                        <?php endwhile; ?>
                        <?php wp_reset_postdata(); ?>
                    </ul>
                <?php else : ?>
                    <p><?php esc_html_e( 'No races are linked to this event yet.', 'race-series-manager' ); ?></p>
                <?php endif; ?>

            </div>

            <?php echo function_exists( 'rsm_get_sidebar_upcoming_events_markup' ) ? rsm_get_sidebar_upcoming_events_markup( (int) $event_id ) : ''; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped inside. ?>
        </aside>

    </div>
</div>

<script>
(function() {
    var nav = document.querySelector('.rsm-event-tabs');
    if (!nav) return;

    var links = Array.prototype.slice.call(nav.querySelectorAll('.rsm-event-tab'));
    var items = [];
    links.forEach(function(link) {
        var id = (link.getAttribute('href') || '').replace(/^#/, '');
        var panel = id ? document.getElementById(id) : null;
        if (panel) items.push({ tab: link, panel: panel, id: id });
    });
    if (!items.length) return;

    // Scroll mode (setting off, or only one section): buttons jump to the section.
    if (!nav.hasAttribute('data-rsm-tabs') || items.length < 2) {
        items.forEach(function(item) {
            item.tab.addEventListener('click', function(e) {
                e.preventDefault();
                items.forEach(function(i) { i.tab.classList.remove('is-active'); });
                item.tab.classList.add('is-active');
                item.panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
            });
        });
        return;
    }

    // Tabs mode: one section visible at a time. Without JavaScript every
    // section stays visible and the buttons are plain anchor links.
    nav.setAttribute('role', 'tablist');
    nav.classList.add('is-tabs');

    function select(index, focus) {
        items.forEach(function(item, i) {
            var on = i === index;
            item.tab.classList.toggle('is-active', on);
            item.tab.setAttribute('aria-selected', on ? 'true' : 'false');
            item.tab.setAttribute('tabindex', on ? '0' : '-1');
            item.panel.hidden = !on;
        });
        if (focus) items[index].tab.focus();
    }

    function indexOfHash() {
        var hash = window.location.hash.replace(/^#/, '');
        for (var i = 0; i < items.length; i++) {
            if (items[i].id === hash) return i;
        }
        return -1;
    }

    items.forEach(function(item, i) {
        item.tab.setAttribute('role', 'tab');
        item.tab.setAttribute('aria-controls', item.id);
        if (!item.tab.id) item.tab.id = item.id + '-tab';
        item.panel.setAttribute('role', 'tabpanel');
        item.panel.setAttribute('aria-labelledby', item.tab.id);
        item.panel.classList.add('rsm-event-panel');

        item.tab.addEventListener('click', function(e) {
            e.preventDefault();
            select(i, false);
            if (window.history && window.history.replaceState) {
                window.history.replaceState(null, '', '#' + item.id);
            }
        });

        item.tab.addEventListener('keydown', function(e) {
            var next = -1;
            if (e.key === 'ArrowRight' || e.key === 'ArrowDown') next = (i + 1) % items.length;
            if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') next = (i - 1 + items.length) % items.length;
            if (e.key === 'Home') next = 0;
            if (e.key === 'End') next = items.length - 1;
            if (e.key === ' ') next = i;
            if (next < 0) return;
            e.preventDefault();
            select(next, true);
        });
    });

    var start = indexOfHash();
    select(start < 0 ? 0 : start, false);
    if (start >= 0) nav.scrollIntoView({ block: 'start' });

    window.addEventListener('hashchange', function() {
        var i = indexOfHash();
        if (i >= 0) {
            select(i, false);
            nav.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
})();
</script>

<?php
endwhile;

get_footer();
