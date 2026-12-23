<?php
/**
 * Apple Pay on the website: Apple checks this address to confirm eastwoodfc.com
 * belongs to Eastwood Ventures' Square account (Square Developer > EastwoodFC >
 * Apple Pay > Web). The file is Square's own, unchanged.
 *
 * @package eastwood-fwp
 */

defined( 'ABSPATH' ) || exit;

add_action( 'init', function () {
	$path = (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '', PHP_URL_PATH ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( '/.well-known/apple-developer-merchantid-domain-association' !== untrailingslashit( $path ) ) {
		return;
	}
	$file = dirname( __DIR__ ) . '/assets/applepay/apple-developer-merchantid-domain-association';
	if ( ! is_readable( $file ) ) {
		return;
	}
	status_header( 200 );
	nocache_headers();
	header( 'Content-Type: application/octet-stream' );
	header( 'Content-Disposition: attachment; filename="apple-developer-merchantid-domain-association"' );
	header( 'Content-Length: ' . filesize( $file ) );
	readfile( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
}, 0 );
