<?php
/**
 * Files (images, PDFs, GPX) in the full data export/import.
 *
 * An export lists every attachment that Events, Races and Results point to,
 * with its URL, and can also carry the files themselves in a ZIP. On import
 * the files are added to this site's Media Library (downloaded from the URL
 * or read from the ZIP) and the IDs in the imported fields are remapped.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Name of the JSON file inside an export ZIP.
 */
if ( ! defined( 'RSM_EXPORT_ZIP_JSON' ) ) {
    define( 'RSM_EXPORT_ZIP_JSON', 'rsm-data.json' );
}

/**
 * Meta keys that hold attachment IDs, with the kind each expects.
 *
 * @return array Meta key => kind ('image', 'gpx', 'any').
 */
function rsm_transfer_attachment_keys() {
    $keys                          = rsm_get_attachment_meta_kinds();
    $keys['_rsm_race_gallery_ids'] = 'image';

    return $keys;
}

/**
 * File types an imported attachment of the given kind may have.
 *
 * @param string $kind Attachment kind.
 *
 * @return array Extension regex => MIME type, as used by upload_mimes.
 */
function rsm_transfer_allowed_mimes( $kind ) {
    $images = array(
        'jpg|jpeg|jpe' => 'image/jpeg',
        'png'          => 'image/png',
        'gif'          => 'image/gif',
        'webp'         => 'image/webp',
        'avif'         => 'image/avif',
    );

    if ( 'image' === $kind ) {
        return $images;
    }

    if ( 'gpx' === $kind ) {
        return array(
            'gpx' => 'application/gpx+xml',
            'xml' => 'application/xml',
        );
    }

    return array_merge( array( 'pdf' => 'application/pdf' ), $images );
}

/**
 * Attachment IDs a post's meta points to.
 *
 * @param int $post_id Post ID.
 *
 * @return int[]
 */
function rsm_transfer_post_attachment_ids( $post_id ) {
    $ids = array();

    foreach ( rsm_transfer_attachment_keys() as $meta_key => $kind ) {
        foreach ( get_post_meta( $post_id, $meta_key ) as $value ) {
            $values = is_array( $value ) ? $value : explode( ',', (string) $value );
            foreach ( $values as $id ) {
                $id = is_scalar( $id ) ? absint( $id ) : 0;
                if ( $id && 'attachment' === get_post_type( $id ) ) {
                    $ids[ $id ] = $id;
                }
            }
        }
    }

    return array_values( $ids );
}

/**
 * Describe one attachment for the export file.
 *
 * @param int $id Attachment ID.
 *
 * @return array|null
 */
function rsm_transfer_describe_attachment( $id ) {
    $url = wp_get_attachment_url( $id );
    if ( ! $url ) {
        return null;
    }

    $file = (string) get_attached_file( $id );

    return array(
        'id'       => (int) $id,
        'url'      => $url,
        'filename' => $file ? wp_basename( $file ) : wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
        'mime'     => (string) get_post_mime_type( $id ),
        'title'    => get_the_title( $id ),
        'alt'      => (string) get_post_meta( $id, '_wp_attachment_image_alt', true ),
    );
}

/**
 * Build the zip-relative path for an exported file.
 *
 * @param array $media Attachment description.
 *
 * @return string
 */
function rsm_transfer_zip_media_path( $media ) {
    $name = sanitize_file_name( $media['filename'] );
    if ( '' === $name ) {
        $name = 'file';
    }

    return 'media/' . absint( $media['id'] ) . '-' . $name;
}

/**
 * Stream a ZIP with the export JSON and the files it refers to, then exit.
 *
 * @param array $payload Export payload (with its 'media' list).
 */
function rsm_transfer_send_zip( $payload ) {
    if ( ! class_exists( 'ZipArchive' ) ) {
        wp_die( esc_html__( 'This server cannot create ZIP files (the PHP zip extension is missing). Use the JSON export instead.', 'race-series-manager' ) );
    }

    if ( ! function_exists( 'wp_tempnam' ) ) {
        require_once ABSPATH . 'wp-admin/includes/file.php';
    }

    $zip_path = wp_tempnam( 'rsm-export.zip' );
    $zip      = new ZipArchive();

    if ( true !== $zip->open( $zip_path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) {
        wp_die( esc_html__( 'Unable to export data.', 'race-series-manager' ) );
    }

    if ( ! empty( $payload['media'] ) ) {
        foreach ( $payload['media'] as $key => $media ) {
            $file = (string) get_attached_file( $media['id'] );
            if ( $file && is_readable( $file ) ) {
                $inner = rsm_transfer_zip_media_path( $media );
                if ( $zip->addFile( $file, $inner ) ) {
                    $payload['media'][ $key ]['file'] = $inner;
                }
            }
        }
    }

    $zip->addFromString( RSM_EXPORT_ZIP_JSON, (string) wp_json_encode( $payload, JSON_PRETTY_PRINT ) );
    $zip->close();

    $filename = 'rsm-data-' . gmdate( 'Y-m-d' ) . '.zip';

    nocache_headers();
    header( 'Content-Type: application/zip' );
    header( 'Content-Disposition: attachment; filename=' . $filename );
    header( 'Content-Length: ' . filesize( $zip_path ) );
    readfile( $zip_path );
    wp_delete_file( $zip_path );
    exit;
}

/**
 * Read an uploaded export, JSON or ZIP.
 *
 * @param string $tmp_name Uploaded file path.
 *
 * @return array|WP_Error Array with 'data' (decoded export) and 'zip'
 *                        (open ZipArchive or null).
 */
function rsm_transfer_read_upload( $tmp_name ) {
    $handle = fopen( $tmp_name, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
    $magic  = $handle ? fread( $handle, 4 ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
    if ( $handle ) {
        fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
    }

    $zip = null;

    if ( "PK\x03\x04" === $magic ) {
        if ( ! class_exists( 'ZipArchive' ) ) {
            return new WP_Error( 'rsm_no_zip', esc_html__( 'This server cannot read ZIP files (the PHP zip extension is missing). Import the JSON export instead.', 'race-series-manager' ) );
        }

        $zip = new ZipArchive();
        if ( true !== $zip->open( $tmp_name ) ) {
            return new WP_Error( 'rsm_bad_zip', esc_html__( 'The ZIP file could not be opened.', 'race-series-manager' ) );
        }

        $stat = $zip->statName( RSM_EXPORT_ZIP_JSON );
        if ( ! $stat || $stat['size'] > 50 * MB_IN_BYTES ) {
            $zip->close();
            return new WP_Error( 'rsm_bad_zip', esc_html__( 'The ZIP file is not an RS Manager export.', 'race-series-manager' ) );
        }

        $content = $zip->getFromName( RSM_EXPORT_ZIP_JSON );
    } else {
        $content = file_get_contents( $tmp_name ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
    }

    $data = is_string( $content ) ? json_decode( $content, true ) : null;

    if ( null === $data || ! is_array( $data ) || empty( $data['type'] ) || 'rsm_export' !== $data['type'] ) {
        if ( $zip ) {
            $zip->close();
        }
        if ( function_exists( 'rsm_is_settings_export' ) && rsm_is_settings_export( $data ) ) {
            return new WP_Error( 'rsm_settings_file', esc_html__( 'This file holds only the plugin settings (from "Export settings"), so it has no Events, Races or Results. On the old site use "Export all data" or "Export with files (ZIP)" and import that file here.', 'race-series-manager' ) );
        }
        return new WP_Error( 'rsm_bad_json', esc_html__( 'Invalid JSON file. Please export data from RS Manager and try again.', 'race-series-manager' ) );
    }

    return array(
        'data' => $data,
        'zip'  => $zip,
    );
}

/**
 * Print the largest file this server accepts, below an import field.
 */
function rsm_render_import_size_hint() {
    printf(
        '<p class="description">%s</p>',
        esc_html(
            sprintf(
                /* translators: %s: maximum upload size, e.g. "8 MB" */
                __( 'This server accepts uploads up to %s at a time; larger exports are sent in parts automatically.', 'race-series-manager' ),
                size_format( wp_max_upload_size() )
            )
        )
    );
}

/**
 * Adds the files of an import to the Media Library and remaps their IDs.
 */
class RSM_Import_Media {

    /**
     * Attachment descriptions from the export, keyed by old ID. Null for
     * exports made before files were included (version 1).
     *
     * @var array|null
     */
    private $media;

    /**
     * Open ZIP with the files, or null.
     *
     * @var ZipArchive|null
     */
    private $zip;

    /**
     * Old attachment ID => new attachment ID (0 when it failed).
     *
     * @var array
     */
    private $map = array();

    /**
     * Kind of the file currently being added, for the upload filters.
     *
     * @var string
     */
    private $current_kind = '';

    /**
     * Counters: imported, reused, failed.
     *
     * @var array
     */
    public $stats = array(
        'imported' => 0,
        'reused'   => 0,
        'failed'   => 0,
    );

    /**
     * Error messages, already escaped.
     *
     * @var string[]
     */
    public $errors = array();

    /**
     * Constructor.
     *
     * @param array           $data Decoded export.
     * @param ZipArchive|null $zip  Open ZIP or null.
     */
    public function __construct( $data, $zip = null ) {
        $this->zip = $zip;

        if ( isset( $data['media'] ) && is_array( $data['media'] ) ) {
            $this->media = array();
            foreach ( $data['media'] as $entry ) {
                if ( is_array( $entry ) && ! empty( $entry['id'] ) ) {
                    $this->media[ absint( $entry['id'] ) ] = $entry;
                }
            }
        }
    }

    /**
     * Whether the export has any files to bring over.
     *
     * @return bool
     */
    public function has_media() {
        return ! empty( $this->media );
    }

    /**
     * Number of files the export lists.
     *
     * @return int
     */
    public function media_count() {
        return is_array( $this->media ) ? count( $this->media ) : 0;
    }

    /**
     * Add files of the export to the Media Library before the items are
     * imported, a few at a time, so that a large import is spread over
     * several requests. The item import then finds them already there.
     *
     * @param int   $offset      First file to add (position in the list).
     * @param int   $max_files   Most files to add in this call.
     * @param float $max_seconds Stop after this many seconds (at least one file is handled).
     *
     * @return int Number of files handled.
     */
    public function prefetch( $offset, $max_files, $max_seconds ) {
        if ( empty( $this->media ) ) {
            return 0;
        }

        $entries = array_slice( array_values( $this->media ), max( 0, (int) $offset ) );
        $start   = microtime( true );
        $done    = 0;

        foreach ( $entries as $entry ) {
            $old_id = absint( $entry['id'] );
            if ( ! isset( $this->map[ $old_id ] ) ) {
                $this->map[ $old_id ] = $this->add_file( $entry, $this->entry_kind( $entry ), 0 );
            }

            $done++;
            if ( $done >= $max_files || ( microtime( true ) - $start ) >= $max_seconds ) {
                break;
            }
        }

        return $done;
    }

    /**
     * Kind of a listed file, from its name and type.
     *
     * @param array $entry Attachment description.
     *
     * @return string 'image', 'gpx' or 'any'.
     */
    private function entry_kind( $entry ) {
        $name = isset( $entry['filename'] ) ? (string) $entry['filename'] : '';
        $ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
        $mime = isset( $entry['mime'] ) ? (string) $entry['mime'] : '';

        if ( 'gpx' === $ext || false !== strpos( $mime, 'gpx' ) ) {
            return 'gpx';
        }

        if ( 0 === strpos( $mime, 'image/' ) ) {
            return 'image';
        }

        return 'any';
    }

    /**
     * Turn an attachment ID from the export into one on this site.
     *
     * @param mixed  $old_id  ID from the export.
     * @param string $kind    Expected kind ('image', 'gpx', 'any').
     * @param int    $post_id Post the file belongs to.
     *
     * @return int New ID, or 0.
     */
    public function resolve( $old_id, $kind, $post_id ) {
        $old_id = is_scalar( $old_id ) ? absint( $old_id ) : 0;
        if ( ! $old_id ) {
            return 0;
        }

        // Exports from version 1 carry no file list: keep the old behaviour
        // (the ID is used only if that attachment exists here).
        if ( null === $this->media ) {
            return $old_id;
        }

        if ( isset( $this->map[ $old_id ] ) ) {
            return $this->map[ $old_id ];
        }

        if ( ! isset( $this->media[ $old_id ] ) ) {
            $this->map[ $old_id ] = 0;
            return 0;
        }

        $new_id               = $this->add_file( $this->media[ $old_id ], $kind, $post_id );
        $this->map[ $old_id ] = $new_id;

        return $new_id;
    }

    /**
     * Find a file that is already in this Media Library: the same file on
     * the same site, or one added by an earlier import.
     *
     * @param string $url  File URL from the export.
     * @param string $kind Expected kind.
     *
     * @return int
     */
    private function find_existing( $url, $kind ) {
        if ( '' === $url ) {
            return 0;
        }

        $id = attachment_url_to_postid( $url );
        if ( $id && rsm_sanitize_attachment_id( $id, $kind ) ) {
            return $id;
        }

        $found = get_posts(
            array(
                'post_type'      => 'attachment',
                'post_status'    => 'inherit',
                'posts_per_page' => 1,
                'fields'         => 'ids',
                'no_found_rows'  => true,
                'meta_key'       => '_rsm_import_source', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                'meta_value'     => $url, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
            )
        );

        if ( $found && rsm_sanitize_attachment_id( $found[0], $kind ) ) {
            return (int) $found[0];
        }

        return 0;
    }

    /**
     * Add one file to the Media Library.
     *
     * @param array  $entry   Attachment description from the export.
     * @param string $kind    Expected kind.
     * @param int    $post_id Post the file belongs to.
     *
     * @return int New attachment ID, or 0.
     */
    private function add_file( $entry, $kind, $post_id ) {
        $url      = isset( $entry['url'] ) ? esc_url_raw( (string) $entry['url'], array( 'http', 'https' ) ) : '';
        $filename = isset( $entry['filename'] ) ? sanitize_file_name( wp_basename( (string) $entry['filename'] ) ) : '';
        if ( '' === $filename && '' !== $url ) {
            $filename = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
        }

        $existing = $this->find_existing( $url, $kind );
        if ( $existing ) {
            $this->stats['reused']++;
            return $existing;
        }

        $allowed = rsm_transfer_allowed_mimes( $kind );
        $check   = wp_check_filetype( $filename, $allowed );
        if ( '' === $filename || ! $check['ext'] ) {
            return $this->fail( $filename, esc_html__( 'this file type is not allowed here', 'race-series-manager' ) );
        }

        require_once ABSPATH . 'wp-admin/includes/file.php';
        require_once ABSPATH . 'wp-admin/includes/media.php';
        require_once ABSPATH . 'wp-admin/includes/image.php';

        $tmp = $this->fetch( $entry, $url, $filename );
        if ( is_wp_error( $tmp ) ) {
            return $this->fail( $filename, $tmp->get_error_message() );
        }

        if ( 'gpx' === $kind && ! $this->is_safe_gpx( $tmp ) ) {
            wp_delete_file( $tmp );
            return $this->fail( $filename, esc_html__( 'not a valid GPX file', 'race-series-manager' ) );
        }

        $this->current_kind = $kind;
        add_filter( 'upload_mimes', array( $this, 'filter_upload_mimes' ), 999 );
        add_filter( 'wp_check_filetype_and_ext', array( $this, 'filter_gpx_filetype' ), 999, 3 );

        $title = isset( $entry['title'] ) ? sanitize_text_field( (string) $entry['title'] ) : null;
        $id    = media_handle_sideload(
            array(
                'name'     => $filename,
                'tmp_name' => $tmp,
            ),
            (int) $post_id,
            $title ? $title : null
        );

        remove_filter( 'upload_mimes', array( $this, 'filter_upload_mimes' ), 999 );
        remove_filter( 'wp_check_filetype_and_ext', array( $this, 'filter_gpx_filetype' ), 999 );
        $this->current_kind = '';

        if ( is_wp_error( $id ) ) {
            if ( file_exists( $tmp ) ) {
                wp_delete_file( $tmp );
            }
            return $this->fail( $filename, $id->get_error_message() );
        }

        if ( ! rsm_sanitize_attachment_id( $id, $kind ) ) {
            wp_delete_attachment( $id, true );
            return $this->fail( $filename, esc_html__( 'this file type is not allowed here', 'race-series-manager' ) );
        }

        if ( '' !== $url ) {
            update_post_meta( $id, '_rsm_import_source', $url );
        }

        if ( ! empty( $entry['alt'] ) && wp_attachment_is_image( $id ) ) {
            update_post_meta( $id, '_wp_attachment_image_alt', sanitize_text_field( (string) $entry['alt'] ) );
        }

        $this->stats['imported']++;

        return (int) $id;
    }

    /**
     * Get the file into a temporary path: from the ZIP when it is there,
     * otherwise download it from its URL.
     *
     * @param array  $entry    Attachment description.
     * @param string $url      Clean URL.
     * @param string $filename Clean file name.
     *
     * @return string|WP_Error Temporary file path.
     */
    private function fetch( $entry, $url, $filename ) {
        $max_size = (int) apply_filters( 'rsm_import_max_file_size', 64 * MB_IN_BYTES );

        if ( $this->zip && ! empty( $entry['file'] ) ) {
            $inner = (string) $entry['file'];

            // Only plain names inside media/: no folders, no "..".
            if ( preg_match( '#^media/[A-Za-z0-9][A-Za-z0-9._-]*$#', $inner ) ) {
                $stat = $this->zip->statName( $inner );
                if ( $stat ) {
                    if ( $stat['size'] > $max_size ) {
                        return new WP_Error( 'rsm_too_big', esc_html__( 'the file is too large', 'race-series-manager' ) );
                    }

                    $bytes = $this->zip->getFromName( $inner );
                    if ( is_string( $bytes ) ) {
                        $tmp = wp_tempnam( $filename );
                        if ( $tmp && false !== file_put_contents( $tmp, $bytes ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
                            return $tmp;
                        }
                    }
                }
            }
        }

        if ( '' === $url ) {
            return new WP_Error( 'rsm_no_source', esc_html__( 'the file is not in the export', 'race-series-manager' ) );
        }

        // download_url() uses wp_safe_remote_get(), which refuses local and
        // private network addresses.
        $limit = function ( $args ) use ( $max_size ) {
            $args['limit_response_size'] = $max_size;
            return $args;
        };
        add_filter( 'http_request_args', $limit );
        $tmp = download_url( $url, 60 );
        remove_filter( 'http_request_args', $limit );

        return $tmp;
    }

    /**
     * A GPX must be XML with a <gpx> root and nothing that a browser or an
     * XML parser could run or expand.
     *
     * @param string $path File path.
     *
     * @return bool
     */
    private function is_safe_gpx( $path ) {
        // Same checks as a GPX uploaded in the Media Library.
        if ( function_exists( 'rsm_validate_gpx_file' ) ) {
            return true === rsm_validate_gpx_file( $path );
        }

        $content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
        if ( ! is_string( $content ) || '' === $content ) {
            return false;
        }

        if ( ! preg_match( '/<gpx[\s>]/i', $content ) ) {
            return false;
        }

        return ! preg_match( '/<!DOCTYPE|<!ENTITY|<script|<html|<\?php|xmlns\s*=\s*["\']http:\/\/www\.w3\.org\/1999\/xhtml/i', $content );
    }

    /**
     * Allow only the file types of the current kind while a file is added.
     *
     * @param array $mimes Allowed types.
     *
     * @return array
     */
    public function filter_upload_mimes( $mimes ) {
        return rsm_transfer_allowed_mimes( $this->current_kind );
    }

    /**
     * WordPress sees GPX files as text/xml and refuses them; accept them
     * while a GPX is being added (its content was checked before).
     *
     * @param array  $data     File type data.
     * @param string $file     Full path.
     * @param string $filename File name.
     *
     * @return array
     */
    public function filter_gpx_filetype( $data, $file, $filename ) {
        if ( 'gpx' !== $this->current_kind || ! empty( $data['ext'] ) ) {
            return $data;
        }

        $ext = strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
        if ( 'gpx' === $ext ) {
            $data['ext']  = 'gpx';
            $data['type'] = 'application/gpx+xml';
        } elseif ( 'xml' === $ext ) {
            $data['ext']  = 'xml';
            $data['type'] = 'application/xml';
        }

        return $data;
    }

    /**
     * Record a failed file.
     *
     * @param string $filename File name.
     * @param string $reason   Why it failed.
     *
     * @return int Always 0.
     */
    private function fail( $filename, $reason ) {
        $this->stats['failed']++;
        $this->errors[] = sprintf(
            /* translators: 1: file name, 2: reason */
            esc_html__( 'File "%1$s" was not imported: %2$s', 'race-series-manager' ),
            esc_html( '' !== $filename ? $filename : '?' ),
            esc_html( wp_strip_all_tags( (string) $reason ) )
        );

        return 0;
    }

    /**
     * Close the ZIP, if any.
     */
    public function close() {
        if ( $this->zip ) {
            $this->zip->close();
            $this->zip = null;
        }
    }
}
