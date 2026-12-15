<?php
/**
 * Every ticket makes the supporter's account.
 *
 * Ben, 15 Dec 2026: buying a ticket should make you an account, and a
 * claimed ticket should too. When a booking turns claimed or paid, the club
 * makes a supporter account (Supabase Auth) for the booking's email if there
 * is none yet. It has no password: the supporter gets in with an emailed
 * code, in the app or on My Tickets, so only that inbox can open it. Because
 * of that, the email is linked to the account straight away and the tickets
 * show the moment they sign in.
 *
 * An account that already exists for the email is left alone and is not
 * linked here: someone else may have typed that email, so it still needs
 * the usual proof (Apple, Google, a booking reference or the emailed link).
 *
 * POST /wp-json/eastwood/v1/fan-accounts/backfill  { limit?: 40 }
 * Admin only. Does the same for bookings made before this was here, a batch
 * at a time; call it until "left" is 0.
 *
 * @package eastwood-fwp
 */

defined( 'ABSPATH' ) || exit;

/**
 * A booking for a ticket or the shop, not a sign-up: academy interest, trial
 * days and their feedback, and waiting lists are left out.
 */
function ew_booking_is_ticket( $bid ) {
	$ev = strtolower( (string) get_post_meta( (int) $bid, '_ewt_event', true ) );
	return ! preg_match( '/academy|trial|feedback|waiting list|interest/', $ev );
}

/** Make the account for one booking's email. Returns made, had, skip or error. */
function ew_fan_auto_account( $bid ) {
	$bid = (int) $bid;
	if ( ! $bid || 'ewt_booking' !== get_post_type( $bid ) ) {
		return 'skip';
	}
	if ( '' !== (string) get_post_meta( $bid, '_ewt_account', true ) ) {
		return 'skip';
	}
	if ( ! ew_booking_is_ticket( $bid ) ) {
		return 'skip';
	}
	$email = strtolower( trim( (string) get_post_meta( $bid, '_ewt_email', true ) ) );
	if ( ! is_email( $email ) || ! function_exists( 'ew_runs_sb' ) ) {
		return 'skip';
	}
	list( $code, $body ) = ew_runs_sb( 'POST', '/auth/v1/admin/users', array(
		'email'         => $email,
		'email_confirm' => true,
	) );
	if ( ( 200 === $code || 201 === $code ) && ! empty( $body['id'] ) ) {
		if ( function_exists( 'ew_fan_link' ) ) {
			ew_fan_link( sanitize_key( $body['id'] ), $email );
		}
		update_post_meta( $bid, '_ewt_account', 'made' );
		$made           = get_option( 'ew_fan_made', array() );
		$made           = is_array( $made ) ? $made : array();
		$made[ $email ] = sanitize_key( $body['id'] );
		update_option( 'ew_fan_made', $made, false );
		if ( function_exists( 'ew_log' ) ) {
			ew_log( 'account.made', array( 'email' => $email, 'object_type' => 'booking', 'object_id' => $bid, 'source' => 'system' ) );
		}
		return 'made';
	}
	$msg = strtolower( (string) ( $body['msg'] ?? ( $body['message'] ?? ( $body['error_code'] ?? '' ) ) ) );
	if ( 422 === $code || false !== strpos( $msg, 'already' ) || false !== strpos( $msg, 'exists' ) ) {
		update_post_meta( $bid, '_ewt_account', 'had' );
		return 'had';
	}
	if ( function_exists( 'ew_log' ) ) {
		ew_log( 'account.made', array( 'email' => $email, 'object_type' => 'booking', 'object_id' => $bid, 'source' => 'system', 'result' => 'failed', 'detail' => array( 'code' => $code, 'message' => substr( $msg, 0, 200 ) ) ) );
	}
	return 'error';
}

/** True when the club made this email's account itself, from a booking. */
function ew_fan_made_by_club( $email ) {
	$made = get_option( 'ew_fan_made', array() );
	return is_array( $made ) && isset( $made[ strtolower( trim( (string) $email ) ) ] );
}

/* A booking turning claimed or paid, from any page that sells or gives tickets. */
function ew_fan_auto_on_status( $meta_id, $post_id, $key, $value ) {
	if ( '_ewt_status' === $key && in_array( (string) $value, array( 'claimed', 'paid' ), true ) ) {
		ew_fan_auto_account( $post_id );
	}
}
add_action( 'added_post_meta', 'ew_fan_auto_on_status', 20, 4 );
add_action( 'updated_post_meta', 'ew_fan_auto_on_status', 20, 4 );

add_action( 'rest_api_init', function () {
	register_rest_route( 'eastwood/v1', '/fan-accounts/backfill', array(
		'methods'             => 'POST',
		'permission_callback' => function () {
			return current_user_can( 'manage_options' );
		},
		'callback'            => function ( $req ) {
			$limit = max( 1, min( 100, (int) ( $req->get_param( 'limit' ) ?: 40 ) ) );
			$ids   = get_posts( array(
				'post_type'   => 'ewt_booking',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'orderby'     => 'date',
				'order'       => 'DESC',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array( 'key' => '_ewt_status', 'value' => array( 'claimed', 'paid' ), 'compare' => 'IN' ),
					array( 'key' => '_ewt_account', 'compare' => 'NOT EXISTS' ),
				),
			) );
			$seen = array();
			$out  = array( 'made' => 0, 'had' => 0, 'error' => 0, 'skip' => 0 );
			$done = 0;
			foreach ( $ids as $id ) {
				$em = strtolower( trim( (string) get_post_meta( $id, '_ewt_email', true ) ) );
				if ( isset( $seen[ $em ] ) ) {
					update_post_meta( $id, '_ewt_account', $seen[ $em ] );
					continue;
				}
				if ( $done >= $limit ) {
					break;
				}
				$r = ew_fan_auto_account( $id );
				++$out[ $r ];
				++$done;
				if ( 'made' === $r || 'had' === $r ) {
					$seen[ $em ] = $r;
				} elseif ( 'skip' === $r ) {
					update_post_meta( $id, '_ewt_account', 'none' );
				}
			}
			$out['left'] = count( get_posts( array(
				'post_type'   => 'ewt_booking',
				'post_status' => 'any',
				'numberposts' => -1,
				'fields'      => 'ids',
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
					array( 'key' => '_ewt_status', 'value' => array( 'claimed', 'paid' ), 'compare' => 'IN' ),
					array( 'key' => '_ewt_account', 'compare' => 'NOT EXISTS' ),
				),
			) ) );
			return $out;
		},
	) );
} );
