<?php

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * GPX uploads.
 *
 * WordPress does not allow .gpx files by default, so the media uploader
 * refused them with "This file cannot be processed by the web server."
 * This file allows .gpx in the media library (and so in the race GPX
 * picker and the block editor), accepts the XML type that the server
 * detects for GPX content, and refuses GPX files that carry scripts or
 * embedded HTML.
 */

/**
 * MIME type used for GPX attachments.
 */
if ( ! defined( 'RSM_GPX_MIME' ) ) {
    define( 'RSM_GPX_MIME', 'application/gpx+xml' );
}

/**
 * Allow the .gpx extension in uploads.
 *
 * @param array $mimes Extension regex => MIME type.
 * @return array
 */
function rsm_allow_gpx_upload_mime( $mimes ) {
    if ( ! is_array( $mimes ) ) {
        $mimes = array();
    }

    foreach ( array_keys( $mimes ) as $exts ) {
        if ( in_array( 'gpx', explode( '|', strtolower( (string) $exts ) ), true ) ) {
            return $mimes;
        }
    }

    $mimes['gpx'] = RSM_GPX_MIME;

    return $mimes;
}
add_filter( 'upload_mimes', 'rsm_allow_gpx_upload_mime' );

/**
 * Whether a file name ends in .gpx.
 *
 * @param string $filename File name.
 * @return bool
 */
function rsm_is_gpx_filename( $filename ) {
    return 'gpx' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) );
}

/**
 * Check that a file is a GPX document without active content.
 *
 * @param string $path Path of the uploaded file.
 * @return true|WP_Error
 */
function rsm_validate_gpx_file( $path ) {
    $contents = ( is_string( $path ) && '' !== $path && is_readable( $path ) ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local upload.

    if ( false === $contents || '' === trim( $contents ) ) {
        return new WP_Error( 'rsm_gpx_invalid', __( 'This does not look like a GPX file. Export the route again as GPX and try once more.', 'race-series-manager' ) );
    }

    // Strip a UTF-8 byte order mark.
    if ( 0 === strpos( $contents, "\xEF\xBB\xBF" ) ) {
        $contents = substr( $contents, 3 );
    }

    // The root element must be <gpx> (optionally after the XML declaration and comments).
    if ( ! preg_match( '/^\s*(<\?xml[^>]*\?>\s*)?(<!--.*?-->\s*)*<(\w+:)?gpx[\s>]/is', $contents ) ) {
        return new WP_Error( 'rsm_gpx_invalid', __( 'This does not look like a GPX file. Export the route again as GPX and try once more.', 'race-series-manager' ) );
    }

    // GPX files are served from the uploads folder as XML, which browsers can
    // render. Refuse anything that could run script there.
    $blocked = array(
        '<script',
        'http://www.w3.org/1999/xhtml',
        'http://www.w3.org/2000/svg',
        '<!doctype',
        '<!entity',
        '<?xml-stylesheet',
        'javascript:',
    );
    $lower   = strtolower( $contents );

    foreach ( $blocked as $needle ) {
        if ( false !== strpos( $lower, $needle ) ) {
            return new WP_Error( 'rsm_gpx_unsafe', __( 'This GPX file contains code that is not allowed (scripts or embedded HTML), so it was not uploaded.', 'race-series-manager' ) );
        }
    }

    // The text checks above can be dodged with character references
    // (xmlns:h="http://www.w3.org/1999/&#120;html") or prefixed tags
    // (<h:script>), so also read the file as XML and check what a browser
    // would see.
    if ( ! rsm_gpx_xml_is_safe( $contents ) ) {
        return new WP_Error( 'rsm_gpx_unsafe', __( 'This GPX file contains code that is not allowed (scripts or embedded HTML), so it was not uploaded.', 'race-series-manager' ) );
    }

    return true;
}

/**
 * Parse GPX content as XML and refuse anything a browser could run.
 *
 * The root must be <gpx>. No element may be in the XHTML, SVG, MathML or
 * XSLT namespace, the document may have no processing instruction (such as
 * xml-stylesheet) or DOCTYPE, and no attribute may hold a script URL or an
 * XLink. Content that is not well-formed XML is refused too.
 *
 * @param string $contents File content.
 * @return bool
 */
function rsm_gpx_xml_is_safe( $contents ) {
    if ( ! is_string( $contents ) || '' === trim( $contents ) || ! class_exists( 'DOMDocument' ) ) {
        return false;
    }

    $doc      = new DOMDocument();
    $previous = libxml_use_internal_errors( true );
    // LIBXML_NONET: no network access. Entities are not substituted.
    $loaded = $doc->loadXML( $contents, LIBXML_NONET );
    libxml_clear_errors();
    libxml_use_internal_errors( $previous );

    if ( ! $loaded || ! $doc->documentElement || $doc->doctype ) {
        return false;
    }

    if ( 'gpx' !== strtolower( (string) $doc->documentElement->localName ) ) {
        return false;
    }

    $blocked_ns = array(
        'http://www.w3.org/1999/xhtml',
        'http://www.w3.org/2000/svg',
        'http://www.w3.org/1998/math/mathml',
        'http://www.w3.org/1999/xsl/transform',
        'http://www.w3.org/1999/xlink',
        'http://www.w3.org/2001/xinclude',
    );

    $xpath = new DOMXPath( $doc );

    // Processing instructions anywhere (xml-stylesheet and the like).
    $pis = $xpath->query( '//processing-instruction()' );
    if ( false === $pis || $pis->length > 0 ) {
        return false;
    }

    $nodes = $xpath->query( '//* | //@*' );
    if ( false === $nodes ) {
        return false;
    }

    foreach ( $nodes as $node ) {
        $ns = strtolower( trim( (string) $node->namespaceURI ) );
        if ( '' !== $ns && in_array( $ns, $blocked_ns, true ) ) {
            return false;
        }

        if ( XML_ATTRIBUTE_NODE === $node->nodeType ) {
            $name  = strtolower( (string) $node->localName );
            $value = strtolower( preg_replace( '/[\x00-\x20]+/', '', (string) $node->value ) );
            if ( 0 === strpos( $name, 'on' ) || preg_match( '/^(javascript|vbscript|data):/', $value ) ) {
                return false;
            }
        }
    }

    // Namespace declarations are not attributes in DOM: check them apart.
    $declared = $xpath->query( '//namespace::*' );
    if ( false === $declared ) {
        return false;
    }
    foreach ( $declared as $ns_node ) {
        if ( in_array( strtolower( trim( (string) $ns_node->nodeValue ) ), $blocked_ns, true ) ) {
            return false;
        }
    }

    return true;
}

/**
 * Accept GPX files whose content the server detects as XML or plain text.
 *
 * WordPress compares the extension's type (application/gpx+xml) with the
 * type the server reads from the content (usually text/xml or
 * application/xml) and refuses the file when they differ.
 *
 * @param array       $data      ext, type, proper_filename.
 * @param string      $file      Full path to the file.
 * @param string      $filename  File name.
 * @param array|null  $mimes     Allowed MIME types.
 * @param string|bool $real_mime Detected MIME type.
 * @return array
 */
function rsm_fix_gpx_filetype_and_ext( $data, $file, $filename, $mimes = null, $real_mime = false ) {
    if ( ! rsm_is_gpx_filename( $filename ) ) {
        return $data;
    }

    if ( ! empty( $data['ext'] ) && ! empty( $data['type'] ) ) {
        return $data;
    }

    // The type must still be allowed for this user and site.
    $allowed = is_array( $mimes ) && $mimes ? $mimes : get_allowed_mime_types();
    $type    = wp_check_filetype( $filename, $allowed );
    if ( empty( $type['type'] ) ) {
        return $data;
    }

    $xml_types = array( 'text/xml', 'application/xml', 'text/plain', 'application/gpx+xml', 'application/gpx', 'application/octet-stream' );
    if ( $real_mime && ! in_array( strtolower( (string) $real_mime ), $xml_types, true ) ) {
        return $data;
    }

    if ( true !== rsm_validate_gpx_file( $file ) ) {
        return $data;
    }

    $data['ext']  = $type['ext'];
    $data['type'] = $type['type'];

    return $data;
}
add_filter( 'wp_check_filetype_and_ext', 'rsm_fix_gpx_filetype_and_ext', 10, 5 );

/**
 * Refuse GPX uploads that are not GPX or carry active content, with a clear message.
 *
 * @param array $file Upload data (name, tmp_name, ...).
 * @return array
 */
function rsm_gpx_upload_prefilter( $file ) {
    if ( empty( $file['name'] ) || ! empty( $file['error'] ) || ! rsm_is_gpx_filename( $file['name'] ) ) {
        return $file;
    }

    $check = rsm_validate_gpx_file( isset( $file['tmp_name'] ) ? $file['tmp_name'] : '' );
    if ( is_wp_error( $check ) ) {
        $file['error'] = $check->get_error_message();
    }

    return $file;
}
add_filter( 'wp_handle_upload_prefilter', 'rsm_gpx_upload_prefilter' );
add_filter( 'wp_handle_sideload_prefilter', 'rsm_gpx_upload_prefilter' );
