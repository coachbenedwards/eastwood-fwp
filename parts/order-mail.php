<?php
/**
 * Order emails sent by the website itself, through Google as orders@.
 *
 * The confirmation and the one-hour reminder for shirt orders and event
 * tickets used to be sent by the GoHighLevel workflows. They now go from
 * the website, so they reach the main inbox; GoHighLevel still hears about
 * every step (contacts, tags, pipeline) and keeps the marketing emails.
 *
 * Every word of each email is a setting on the Eastwood FWP screen, not a
 * string in the code. The defaults below are the wording the GoHighLevel
 * emails had. Nothing is sent until "Send order emails from the website"
 * is ticked, so the switch-over can be made once GoHighLevel's own email
 * steps are taken out -- otherwise a buyer would get both.
 *
 * Placeholders: {first_name} {greeting} {event} {tickets} {paid} {total}
 * {event_url} {ref} {app_url} {backup}
 *
 * @package eastwood-fwp
 */

defined( 'ABSPATH' ) || exit;

/** The four emails: which kind of order, which step, and the default words. */
function ew_om_emails() {
	// Other parts add their own emails (the padel waiting list) through this filter.
	return apply_filters( 'ew_om_emails', array(
		'shop_paid'      => array(
			'label'   => 'Shirt order – paid',
			'subject' => 'Thanks for your order',
			'body'    => "Hi {first_name},\n\nThanks for your order.\n\n{tickets}\nTotal paid: £{paid}\n\nYour booking reference is {ref}. Your tickets are in the Eastwood FC app: download it and sign in with this email and that reference ({app_url}).\n\n{wallet}\n\nYour receipt comes separately from Stripe. We'll be in touch about getting it to you.\n\nAny questions, just reply to this email.\n\nEastwood FC",
		),
		'shop_reminder'  => array(
			'label'   => 'Shirt order – not finished (an hour later)',
			'subject' => 'Your order is still waiting',
			'body'    => "{greeting},\n\nYou started an order but didn't quite finish.\n\nIt's still here if you want it:\n{event_url}\n\nAny questions, just reply to this email.\n\nEastwood FC",
		),
		'event_paid'     => array(
			'label'   => 'Event tickets – paid',
			'subject' => "You're in: {event}",
			'body'    => "Hi {first_name},\n\nYou're booked for {event}.\n\n{tickets}\nTotal paid: £{paid}\n\nYour booking reference is {ref}. Your tickets are in the Eastwood FC app: download it and sign in with this email and that reference ({app_url}).\n\n{wallet}\n\nYour receipt comes separately from Stripe. {arriving}\n\nAny questions, just reply to this email.\n\nSee you there,\nEastwood FC",
		),
		'event_reminder' => array(
			'label'   => 'Event tickets – not finished (an hour later)',
			'subject' => 'Your {event} tickets are still waiting',
			'body'    => "{greeting},\n\nYou started booking {event} but didn't quite finish.\n\nYour tickets are still here if you want them:\n{event_url}\n\nAny questions, just reply to this email.\n\nEastwood FC",
		),
		'signup_done'     => array(
			'label'   => 'Sign-up (half time show and the rest) – finished',
			'subject' => "You're in: {event}",
			'body'    => "Hi {first_name},\n\nYou're in for {event}.\n\nYour booking reference is {ref}.\n\nYour place is in the Eastwood FC app. Download it, sign in with this email and your booking reference, and it's there:\n{app_url}\n\n{wallet}\n\nAny questions, just reply to this email.\n\nEastwood FC\n\n{backup}",
		),
		'signup_reminder' => array(
			'label'   => 'Sign-up – not finished (an hour later)',
			'subject' => 'You were nearly in: {event}',
			'body'    => "{greeting},\n\nYou started signing up for {event} but didn't quite finish.\n\nIt only takes a minute:\n{event_url}\n\nAny questions, just reply to this email.\n\nEastwood FC",
		),
	) );
}

function ew_om_on() {
	return '1' === (string) get_option( 'ew_om_on', '' ) && function_exists( 'ew_smtp_ready' ) && ew_smtp_ready();
}

function ew_om_text( $key, $part ) {
	$all = ew_om_emails();
	$v   = get_option( 'ew_om_' . $key . '_' . $part, null );
	return null === $v ? (string) $all[ $key ][ $part ] : (string) $v;
}

/** Shirt orders are marked when they start; older ones are known by name. */
function ew_om_kind( $booking_id ) {
	$k = (string) get_post_meta( $booking_id, '_ewt_kind', true );
	if ( '' !== $k ) {
		return $k;
	}
	return false !== stripos( (string) get_post_meta( $booking_id, '_ewt_event', true ), 'shirt' ) ? 'shop' : 'event';
}

/** Fill the placeholders from the booking. */
function ew_om_fill( $text, $booking_id ) {
	$m     = function ( $k ) use ( $booking_id ) {
		return (string) get_post_meta( $booking_id, '_ewt_' . $k, true );
	};
	$name  = trim( $m( 'name' ) );
	$first = false === strpos( $name, ' ' ) ? $name : substr( $name, 0, strpos( $name, ' ' ) );
	$map   = array(
		'{first_name}' => $first,
		'{greeting}'   => '' !== $m( 'greeting' ) ? $m( 'greeting' ) : 'Hi Eastwood Fan',
		'{event}'      => $m( 'event' ),
		'{tickets}'    => $m( 'lines' ),
		'{paid}'       => number_format( (int) $m( 'paid' ) / 100, 2, '.', '' ),
		'{total}'      => number_format( (int) $m( 'total' ) / 100, 2, '.', '' ),
		'{event_url}'  => $m( 'url' ),
		'{ref}'        => function_exists( 'ew_booking_code' ) ? ew_booking_code( $booking_id ) : $m( 'code' ),
		// Their own link: on a phone with the app it opens the app with this booking in Tickets,
		// otherwise the App Store or Google Play (eastwoodfc.com/app/, parts/app-link.php).
		'{app_url}'    => function_exists( 'ew_booking_key' )
			? add_query_arg( 'claim', $booking_id . '.' . ew_booking_key( $booking_id ), home_url( '/app/' ) )
			: home_url( '/app/' ),
		// Adds the ticket to Apple Wallet (parts/wallet-pass.php).
		'{wallet_url}' => function_exists( 'ew_wp_link' ) ? ew_wp_link( $booking_id ) : '',
		// The whole Apple Wallet line, only for tickets and places (not shirts or the half-time show),
		// and only once passes can be signed: "On iPhone? Add your ticket to Apple Wallet:" then the link.
		'{wallet}'     => ( function_exists( 'ew_wp_link' ) && '' !== (string) get_option( 'ew_wallet_signing', '' )
			&& 'shop' !== ew_om_kind( $booking_id ) && 'halftime' !== $m( 'status' ) )
			? "On iPhone? Add your ticket to Apple Wallet:\n" . ew_wp_link( $booking_id )
			: '',
		// The QR backup for the day, only where the booking has a pass page (school claims):
		// "Can't use the app on the day?" then the link, each on its own line.
		'{backup}'     => ( '' !== $m( 'code' ) && '' !== $m( 'key' ) && $m( 'school' ) !== '' )
			? "Can't use the app on the day?\nShow your ticket here: " . add_query_arg( array( 'pass' => $m( 'code' ), 'k' => $m( 'key' ) ), home_url( '/claimticket/' ) )
			: '',
	);
	// Other parts add placeholders of their own (the event's wording slots, parts/event-mail.php).
	$map = (array) apply_filters( 'ew_om_map', $map, $booking_id );
	$out = strtr( (string) $text, $map );
	// "Hi ," when nobody gave a name reads as a mistake; "Hi," does not.
	$out = preg_replace( '/ +,/', ',', $out );
	// An empty {wallet} leaves no gap either.
	$out = preg_replace( "/\n{3,}/", "\n\n", $out );
	// An empty {backup} leaves no blank lines behind.
	return rtrim( $out );
}

/** Called for every step the CRM is told about. */
add_action( 'ew_tix_step', function ( $booking_id, $step ) {
	$signup = 'signup' === get_post_meta( $booking_id, '_ewt_kind', true );
	// A sign-up's last step is named after the form (halftime, trial ...):
	// for the emails it is simply done.
	// "invite" is the half-time show's bring-a-friend step, after done: no email of its own.
	if ( $signup && ! in_array( $step, array( 'started', 'details', 'reminder', 'invite' ), true ) ) {
		$step = 'done';
	}
	if ( ! in_array( $step, array( 'paid', 'reminder', 'done' ), true ) || ! ew_om_on() ) {
		return;
	}
	if ( apply_filters( 'ew_om_skip', false, $booking_id, $step ) ) {
		return;
	}
	$to = (string) get_post_meta( $booking_id, '_ewt_email', true );
	if ( ! is_email( $to ) ) {
		return;
	}
	// A form with an email of its own (the padel waiting list) names its key here.
	$key  = (string) apply_filters( 'ew_om_key', ew_om_kind( $booking_id ) . '_' . $step, $booking_id, $step );
	$sent = '_ewt_mailed_' . $step;
	if ( ! array_key_exists( $key, ew_om_emails() ) || get_post_meta( $booking_id, $sent, true ) ) {
		return;
	}
	// An event can carry its own wording for this email (parts/event-mail.php).
	$subj = (string) apply_filters( 'ew_om_subject', ew_om_text( $key, 'subject' ), $key, $booking_id );
	$text = (string) apply_filters( 'ew_om_body', ew_om_text( $key, 'body' ), $key, $booking_id );
	$ok   = wp_mail( $to, ew_om_fill( $subj, $booking_id ), ew_om_fill( $text, $booking_id ) );
	update_post_meta( $booking_id, $sent, $ok ? time() : 'failed' );
}, 10, 2 );

/** The settings: the switch, and the words of each email. */
add_action( 'ew_fwp_after_settings', function () {
	if ( isset( $_POST['ew_om_save'] ) && check_admin_referer( 'ew_om_save' ) ) {
		update_option( 'ew_om_on', empty( $_POST['ew_om_on'] ) ? '' : '1' );
		foreach ( array_keys( ew_om_emails() ) as $key ) {
			update_option( 'ew_om_' . $key . '_subject', sanitize_text_field( wp_unslash( $_POST[ 'ew_om_' . $key . '_subject' ] ?? '' ) ) );
			update_option( 'ew_om_' . $key . '_body', sanitize_textarea_field( wp_unslash( $_POST[ 'ew_om_' . $key . '_body' ] ?? '' ) ) );
		}
		echo '<div class="notice notice-success"><p>Order emails saved.</p></div>';
	}
	echo '<h2>Order emails</h2>';
	echo '<p>The emails a buyer gets after paying, and an hour after starting checkout without paying. They go from the website through Google. '
		. 'Placeholders: {first_name} {greeting} {event} {tickets} {paid} {total} {event_url} {ref} {app_url} {wallet_url} (adds the ticket to Apple Wallet) {wallet} (the whole On iPhone? Add your ticket to Apple Wallet line, tickets only) {backup} (the QR backup link, school claims only), and from each event\'s ticket box {day} {arriving} {bring}.</p>';
	echo '<form method="post">';
	wp_nonce_field( 'ew_om_save' );
	echo '<input type="hidden" name="ew_om_save" value="1">';
	echo '<p><label><input type="checkbox" name="ew_om_on" value="1"' . checked( '1', (string) get_option( 'ew_om_on', '' ), false ) . '> Send order emails from the website</label></p>';
	foreach ( ew_om_emails() as $key => $e ) {
		echo '<h3>' . esc_html( $e['label'] ) . '</h3>';
		echo '<p><label>Subject<br><input type="text" class="large-text" name="ew_om_' . esc_attr( $key ) . '_subject" value="' . esc_attr( ew_om_text( $key, 'subject' ) ) . '"></label></p>';
		echo '<p><label>Email<br><textarea class="large-text" rows="10" name="ew_om_' . esc_attr( $key ) . '_body">' . esc_textarea( ew_om_text( $key, 'body' ) ) . '</textarea></label></p>';
	}
	submit_button( 'Save order emails' );
	echo '</form>';
}, 30 );

/*
 * Once: emails already edited and saved get the Apple Wallet line too, under
 * the app link (or at the end when there's no app link). Ben asked for it on
 * 25 Nov 2026; after this the text is his again to change or remove.
 */
add_action( 'admin_init', function () {
	if ( '1' === get_option( 'ew_om_wallet_added', '' ) ) {
		return;
	}
	foreach ( array( 'event_paid', 'signup_done' ) as $k ) {
		$v = get_option( 'ew_om_' . $k . '_body', null );
		if ( null === $v || false !== strpos( (string) $v, '{wallet}' ) ) {
			continue;
		}
		$v   = (string) $v;
		$pos = strpos( $v, '{app_url}' );
		if ( false !== $pos ) {
			$end = strpos( $v, "\n", $pos );
			$end = false === $end ? strlen( $v ) : $end;
			$v   = substr( $v, 0, $end ) . "\n\n{wallet}" . substr( $v, $end );
		} else {
			$v .= "\n\n{wallet}";
		}
		update_option( 'ew_om_' . $k . '_body', $v, false );
	}
	update_option( 'ew_om_wallet_added', '1', true );
} );

