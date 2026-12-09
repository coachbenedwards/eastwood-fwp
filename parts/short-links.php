<?php
/**
 * Short addresses printed on posters: eastwoodfc.com/christmas.
 *
 * A poster carries one address that has to be easy to type. The event
 * page itself lives under /events/ with the others, so the short one
 * sends people on to it. Only an address that would otherwise be a 404
 * is sent on, so a real page made at the same address later wins.
 *
 * Temporary (302) rather than permanent, so the address can be pointed
 * somewhere else for the next event without browsers remembering this one.
 *
 * @package eastwood-fwp
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** short address => where it goes. */
function ew_short_links() {
	return array(
		'christmas' => '/events/christmas-special/',
		'comedy'    => '/events/christmas-comedy-night/',
	);
}

add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$path  = strtolower( trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' ) );
	$links = ew_short_links();
	if ( isset( $links[ $path ] ) ) {
		$query = (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY );
		wp_redirect( home_url( $links[ $path ] ) . ( '' !== $query ? '?' . $query : '' ), 302 );
		exit;
	}
}, 2 );
