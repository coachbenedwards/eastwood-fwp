<?php
/**
 * Each event's own words in the booking emails.
 *
 * The emails themselves (parts/order-mail.php) are one set for every event.
 * An event's ticket box adds its own lines to them, as fields on the block:
 *
 *   email_day      What to know on the day  ("Fun House from 12pm. Kick-off 3pm.")
 *   email_arrive   Arriving                 ("Show your ticket in the app at the turnstile.")
 *   email_bring    Anything to bring
 *
 * They fill {day} {arriving} {bring}. An email that has none of those
 * placeholders gets the filled ones added before its "Any questions" line.
 * A blank field adds nothing.
 *
 * When an event needs a whole email of its own, the block can carry it:
 * email_paid_subject / email_paid_body, email_done_subject / email_done_body,
 * email_reminder_subject / email_reminder_body. Blank means the standard one.
 *
 * The fields are copied onto the booking when it starts, so the reminder an
 * hour later and the confirmation use the wording the booker saw.
 *
 * {tickets} becomes one ticket per line when the checkout recorded them so.
 *
 * @package eastwood-fwp
 */

defined( 'ABSPATH' ) || exit;

/** The block fields copied onto a booking. */
function ew_em_fields() {
	return array(
		'email_day', 'email_arrive', 'email_bring',
		'email_paid_subject', 'email_paid_body',
		'email_done_subject', 'email_done_body',
		'email_reminder_subject', 'email_reminder_body',
	);
}

add_action( 'ew_tix_mail_fields', function ( $bid, $block ) {
	$f = (array) ( $block['fields'] ?? array() );
	foreach ( ew_em_fields() as $k ) {
		// Fields hold "\n" written as the two characters in a shortcode, so new lines survive.
		$v = str_replace( array( '\\n', '<br>', '<br />' ), "\n", (string) ( $f[ $k ] ?? '' ) );
		update_post_meta( $bid, '_ewt_' . $k, wp_slash( trim( $v ) ) );
	}
}, 10, 2 );

/** Which of the event's own emails stands for this email key (event_paid, signup_done ...). */
function ew_em_step( $key ) {
	foreach ( array( 'paid', 'done', 'reminder' ) as $s ) {
		if ( '_' . $s === substr( (string) $key, -strlen( $s ) - 1 ) ) {
			return $s;
		}
	}
	return '';
}

add_filter( 'ew_om_subject', function ( $text, $key, $bid ) {
	$s   = ew_em_step( $key );
	$own = '' !== $s ? (string) get_post_meta( $bid, '_ewt_email_' . $s . '_subject', true ) : '';
	return '' !== $own ? $own : $text;
}, 10, 3 );

add_filter( 'ew_om_body', function ( $text, $key, $bid ) {
	$s   = ew_em_step( $key );
	$own = '' !== $s ? (string) get_post_meta( $bid, '_ewt_email_' . $s . '_body', true ) : '';
	if ( '' !== $own ) {
		$text = $own;
	}
	// Slots the email does not place itself go before "Any questions".
	$add = array();
	foreach ( array( '{day}' => 'email_day', '{arriving}' => 'email_arrive', '{bring}' => 'email_bring' ) as $ph => $k ) {
		if ( false === strpos( $text, $ph ) && '' !== (string) get_post_meta( $bid, '_ewt_' . $k, true ) ) {
			$add[] = $ph;
		}
	}
	if ( $add ) {
		$block = implode( "\n\n", $add ) . "\n\n";
		$at    = strpos( $text, 'Any questions' );
		$text  = false === $at ? rtrim( $text ) . "\n\n" . rtrim( $block ) : substr( $text, 0, $at ) . $block . substr( $text, $at );
	}
	return $text;
}, 10, 3 );

add_filter( 'ew_om_map', function ( $map, $bid ) {
	$map['{day}']      = (string) get_post_meta( $bid, '_ewt_email_day', true );
	$map['{arriving}'] = (string) get_post_meta( $bid, '_ewt_email_arrive', true );
	$map['{bring}']    = (string) get_post_meta( $bid, '_ewt_email_bring', true );
	$list = json_decode( (string) get_post_meta( $bid, '_ewt_line_list', true ), true );
	if ( is_array( $list ) && $list ) {
		$map['{tickets}'] = implode( "\n", array_map( 'strval', $list ) );
	}
	return $map;
}, 10, 2 );

/*
 * Once: the saved paid-ticket email loses "On the night, just give your name
 * at the door." (it was written for evening events) and takes {arriving},
 * the event's own line, in its place.
 */
add_action( 'admin_init', function () {
	if ( '1' === get_option( 'ew_em_arriving_added', '' ) ) {
		return;
	}
	$v = get_option( 'ew_om_event_paid_body', null );
	if ( null !== $v && false !== strpos( (string) $v, 'On the night, just give your name at the door.' ) ) {
		update_option( 'ew_om_event_paid_body', str_replace( 'On the night, just give your name at the door.', '{arriving}', (string) $v ), false );
	}
	update_option( 'ew_em_arriving_added', '1', true );
} );
