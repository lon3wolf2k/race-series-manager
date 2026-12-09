<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Per-runner results table for a result (edition) record.
 *
 * Organizers paste or load a CSV export from their timing system. The first
 * row holds the column names. Visitors get a searchable table with filters
 * for columns such as race, category or gender.
 *
 * Meta:
 * - _rsm_res_csv   Raw CSV text, kept so the table can be edited later.
 * - _rsm_res_table array( 'headers' => string[], 'rows' => string[][] ).
 */

const RSM_RESULTS_MAX_ROWS    = 20000;
const RSM_RESULTS_MAX_COLUMNS = 40;

/**
 * Parse CSV text into headers and rows.
 *
 * Accepts comma, semicolon (Excel in Greek/European locales) or tab
 * separated text, with or without a UTF-8 BOM.
 *
 * @param string $csv CSV text.
 *
 * @return array array( 'headers' => array, 'rows' => array ).
 */
function rsm_parse_results_csv( $csv ) {
    $empty = array(
        'headers' => array(),
        'rows'    => array(),
    );

    $csv = (string) $csv;
    $csv = preg_replace( '/^\xEF\xBB\xBF/', '', $csv );
    $csv = str_replace( array( "\r\n", "\r" ), "\n", $csv );

    if ( '' === trim( $csv ) ) {
        return $empty;
    }

    $first_line = strtok( $csv, "\n" );
    $delimiter  = ',';
    $best       = 0;
    foreach ( array( ',', ';', "\t" ) as $candidate ) {
        $count = substr_count( $first_line, $candidate );
        if ( $count > $best ) {
            $best      = $count;
            $delimiter = $candidate;
        }
    }

    $handle = fopen( 'php://temp', 'r+' );
    fwrite( $handle, $csv );
    rewind( $handle );

    $headers = array();
    $rows    = array();

    while ( false !== ( $fields = fgetcsv( $handle, 0, $delimiter, '"', '' ) ) ) {
        if ( array( null ) === $fields ) {
            continue; // Blank line.
        }

        $fields = array_slice( $fields, 0, RSM_RESULTS_MAX_COLUMNS );
        $fields = array_map(
            function ( $value ) {
                return sanitize_text_field( (string) $value );
            },
            $fields
        );

        if ( ! $headers ) {
            $headers = $fields;
            continue;
        }

        if ( '' === implode( '', $fields ) ) {
            continue;
        }

        $fields = array_pad( array_slice( $fields, 0, count( $headers ) ), count( $headers ), '' );
        $rows[] = $fields;

        if ( count( $rows ) >= RSM_RESULTS_MAX_ROWS ) {
            break;
        }
    }

    fclose( $handle );

    return array(
        'headers' => $headers,
        'rows'    => $rows,
    );
}

/**
 * Stored table for a result record.
 *
 * @param int $result_id Result post ID.
 *
 * @return array array( 'headers' => array, 'rows' => array ).
 */
function rsm_get_results_table( $result_id ) {
    $table = get_post_meta( $result_id, '_rsm_res_table', true );

    if ( ! is_array( $table ) || empty( $table['headers'] ) || ! isset( $table['rows'] ) || ! is_array( $table['rows'] ) ) {
        return array(
            'headers' => array(),
            'rows'    => array(),
        );
    }

    return $table;
}

/**
 * Whether a result record has a results table.
 *
 * @param int $result_id Result post ID.
 *
 * @return bool
 */
function rsm_result_has_table( $result_id ) {
    $table = rsm_get_results_table( $result_id );

    return ! empty( $table['rows'] );
}

// -----------------------------------------------------------------------------
// Admin
// -----------------------------------------------------------------------------

/**
 * Add the results table meta box.
 */
function rsm_add_results_table_meta_box() {
    add_meta_box(
        'rsm_result_table',
        esc_html__( 'Results table (CSV)', 'race-series-manager' ),
        'rsm_results_table_meta_box_callback',
        'cmt_result',
        'normal',
        'default'
    );
}
add_action( 'add_meta_boxes', 'rsm_add_results_table_meta_box' );

/**
 * Render the results table meta box.
 *
 * @param WP_Post $post Result post.
 */
function rsm_results_table_meta_box_callback( $post ) {
    wp_nonce_field( 'rsm_save_result_table', 'rsm_result_table_nonce' );

    $csv   = (string) get_post_meta( $post->ID, '_rsm_res_csv', true );
    $table = rsm_get_results_table( $post->ID );
    ?>
    <p>
        <?php esc_html_e( 'Paste the results exported from your timing system, or load a .csv file. The first row must contain the column names (e.g. Rank, Bib, Name, Category, Time). Commas, semicolons and tabs are all accepted.', 'race-series-manager' ); ?>
    </p>
    <p>
        <input type="file" id="rsm_res_csv_file" accept=".csv,.txt,text/csv" style="display:none;">
        <button type="button" class="button" id="rsm_res_csv_load"><?php esc_html_e( 'Load CSV file…', 'race-series-manager' ); ?></button>
        <button type="button" class="button" id="rsm_res_csv_clear"><?php esc_html_e( 'Clear', 'race-series-manager' ); ?></button>
    </p>
    <textarea name="rsm_res_csv" id="rsm_res_csv" rows="12" class="large-text code" spellcheck="false"><?php echo esc_textarea( $csv ); ?></textarea>
    <?php if ( ! empty( $table['headers'] ) ) : ?>
        <p class="description">
            <?php
            echo esc_html(
                sprintf(
                    /* translators: 1: number of rows, 2: comma-separated column names */
                    __( 'Saved table: %1$d rows. Columns: %2$s', 'race-series-manager' ),
                    count( $table['rows'] ),
                    implode( ', ', $table['headers'] )
                )
            );
            ?>
        </p>
    <?php endif; ?>
    <p class="description">
        <?php
        echo esc_html(
            sprintf(
                /* translators: %d: maximum number of rows */
                __( 'Up to %d rows. Visitors can search by name or bib and filter columns such as race, category or gender.', 'race-series-manager' ),
                RSM_RESULTS_MAX_ROWS
            )
        );
        ?>
    </p>
    <script>
    (function(){
        var input = document.getElementById('rsm_res_csv_file');
        var area = document.getElementById('rsm_res_csv');
        document.getElementById('rsm_res_csv_load').addEventListener('click', function(){ input.click(); });
        document.getElementById('rsm_res_csv_clear').addEventListener('click', function(){ area.value = ''; });
        input.addEventListener('change', function(){
            var file = input.files && input.files[0];
            if (!file) { return; }
            var reader = new FileReader();
            reader.onload = function(){
                var bytes = new Uint8Array(reader.result);
                var text;
                try {
                    text = new TextDecoder('utf-8', { fatal: true }).decode(bytes);
                } catch (e) {
                    // Greek Excel exports are often Windows-1253.
                    text = new TextDecoder('windows-1253').decode(bytes);
                }
                area.value = text;
                input.value = '';
            };
            reader.readAsArrayBuffer(file);
        });
    })();
    </script>
    <?php
}

/**
 * Save the results table.
 *
 * @param int $post_id Post ID.
 */
function rsm_save_results_table( $post_id ) {
    if ( ! isset( $_POST['rsm_result_table_nonce'] ) ||
         ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['rsm_result_table_nonce'] ) ), 'rsm_save_result_table' ) ) {
        return;
    }

    if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
        return;
    }

    if ( ! current_user_can( 'edit_post', $post_id ) ) {
        return;
    }

    $csv = isset( $_POST['rsm_res_csv'] ) ? (string) wp_unslash( $_POST['rsm_res_csv'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every cell is sanitized in rsm_parse_results_csv().
    $csv = wp_check_invalid_utf8( $csv, true );

    $table = rsm_parse_results_csv( $csv );

    if ( empty( $table['rows'] ) ) {
        delete_post_meta( $post_id, '_rsm_res_csv' );
        delete_post_meta( $post_id, '_rsm_res_table' );
        return;
    }

    // Store the CSV rebuilt from the sanitized cells, never the raw input.
    $handle = fopen( 'php://temp', 'r+' );
    fputcsv( $handle, $table['headers'], ',', '"', '' );
    foreach ( $table['rows'] as $row ) {
        fputcsv( $handle, $row, ',', '"', '' );
    }
    rewind( $handle );
    $clean_csv = stream_get_contents( $handle );
    fclose( $handle );

    update_post_meta( $post_id, '_rsm_res_csv', wp_slash( $clean_csv ) );
    update_post_meta( $post_id, '_rsm_res_table', wp_slash( $table ) );
}
add_action( 'save_post_cmt_result', 'rsm_save_results_table' );

// -----------------------------------------------------------------------------
// Front end
// -----------------------------------------------------------------------------

/**
 * Register the results table script.
 */
function rsm_register_results_table_assets() {
    wp_register_script( 'rsm-results-table', RSM_PLUGIN_URL . 'assets/js/rsm-results-table.js', array(), RSM_PLUGIN_VERSION, true );
}
add_action( 'wp_enqueue_scripts', 'rsm_register_results_table_assets', 5 );

/**
 * Indexes of columns worth a filter dropdown: names that look like race,
 * category or gender, with a small number of distinct values.
 *
 * @param array $table Table.
 *
 * @return array Column index => sorted distinct values.
 */
function rsm_get_results_filter_columns( $table ) {
    $pattern = '/(categ|κατηγ|race|αγών|αγων|distance|απόστ|αποστ|gender|sex|φύλο|φυλο|class|club|σύλλογ|συλλογ|team|ομάδ|ομαδ)/iu';
    $filters = array();

    foreach ( $table['headers'] as $index => $header ) {
        if ( ! preg_match( $pattern, $header ) ) {
            continue;
        }

        $values = array();
        foreach ( $table['rows'] as $row ) {
            if ( isset( $row[ $index ] ) && '' !== $row[ $index ] ) {
                $values[ $row[ $index ] ] = true;
            }
            if ( count( $values ) > 60 ) {
                break;
            }
        }

        if ( count( $values ) >= 2 && count( $values ) <= 60 ) {
            $values = array_keys( $values );
            natcasesort( $values );
            $filters[ $index ] = array_values( $values );
        }
    }

    return $filters;
}

/**
 * Render a searchable results table.
 *
 * @param int $result_id Result post ID.
 *
 * @return string HTML.
 */
function rsm_render_results_table( $result_id ) {
    $table = rsm_get_results_table( $result_id );
    if ( empty( $table['rows'] ) ) {
        return '';
    }

    wp_enqueue_script( 'rsm-results-table' );
    wp_localize_script(
        'rsm-results-table',
        'rsmResultsTable',
        array(
            /* translators: 1: rows shown, 2: total rows */
            'showing' => __( 'Showing %1$s of %2$s', 'race-series-manager' ),
            'none'    => __( 'No runners match your search.', 'race-series-manager' ),
        )
    );

    $filters = rsm_get_results_filter_columns( $table );
    $uid     = 'rsm-results-' . absint( $result_id );
    $total   = count( $table['rows'] );

    ob_start();
    ?>
    <div class="rsm-results-table" id="<?php echo esc_attr( $uid ); ?>">
        <div class="rsm-results-table__controls">
            <label class="rsm-results-table__search">
                <span class="screen-reader-text"><?php esc_html_e( 'Search runners', 'race-series-manager' ); ?></span>
                <input type="search" placeholder="<?php esc_attr_e( 'Search name, bib, club…', 'race-series-manager' ); ?>" data-rsm-search>
            </label>
            <?php foreach ( $filters as $index => $values ) : ?>
                <label class="rsm-results-table__filter">
                    <span class="screen-reader-text"><?php echo esc_html( $table['headers'][ $index ] ); ?></span>
                    <select data-rsm-filter="<?php echo esc_attr( $index ); ?>">
                        <option value=""><?php echo esc_html( sprintf( /* translators: %s: column name */ __( 'All: %s', 'race-series-manager' ), $table['headers'][ $index ] ) ); ?></option>
                        <?php foreach ( $values as $value ) : ?>
                            <option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $value ); ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
            <?php endforeach; ?>
            <span class="rsm-results-table__count" aria-live="polite" data-rsm-count>
                <?php echo esc_html( sprintf( __( 'Showing %1$s of %2$s', 'race-series-manager' ), number_format_i18n( $total ), number_format_i18n( $total ) ) ); ?>
            </span>
        </div>
        <div class="rsm-results-table__scroll">
            <table>
                <thead>
                    <tr>
                        <?php foreach ( $table['headers'] as $header ) : ?>
                            <th scope="col"><?php echo esc_html( $header ); ?></th>
                        <?php endforeach; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $table['rows'] as $row ) : ?>
                        <tr>
                            <?php foreach ( $row as $cell ) : ?>
                                <td><?php echo esc_html( $cell ); ?></td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <p class="rsm-results-table__empty" data-rsm-empty hidden><?php esc_html_e( 'No runners match your search.', 'race-series-manager' ); ?></p>
        </div>
    </div>
    <?php
    return ob_get_clean();
}

/**
 * Shortcode: [rsm_results_table id="123"].
 *
 * @param array $atts Attributes.
 *
 * @return string
 */
function rsm_results_table_shortcode( $atts ) {
    $atts = shortcode_atts( array( 'id' => 0 ), $atts, 'rsm_results_table' );
    $id   = absint( $atts['id'] );

    if ( $id && 'cmt_result' === get_post_type( $id ) && function_exists( 'rsm_polylang_result_in_current_language' ) ) {
        $id = rsm_polylang_result_in_current_language( $id );
    }

    if ( ! $id || 'cmt_result' !== get_post_type( $id ) || 'publish' !== get_post_status( $id ) || post_password_required( $id ) ) {
        return '';
    }

    if ( function_exists( 'rsm_enqueue_style_bundle' ) ) {
        rsm_enqueue_style_bundle();
    }

    return rsm_render_results_table( $id );
}
add_shortcode( 'rsm_results_table', 'rsm_results_table_shortcode' );
