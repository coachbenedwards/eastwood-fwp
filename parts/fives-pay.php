<?php
/**
 * Paying for a 5-a-side place, through Stripe, on the page.
 *
 * Once places open (the block's "opens" field), anyone in a team with at
 * least the minimum number of players (the "min" field) can pay: for
 * themselves (the "price" field, £5), or for everyone in the team not yet
 * paid for (price x that many). Stripe's own payment form opens inside
 * the claim panel on the page, the same embedded checkout as tickets and
 * shirts, and Stripe sends them back to the team page once paid.
 *
 * The rules, as Ben set them (23 Dec 2026):
 *   - a team's place is secured once the minimum number of its players
 *     have been paid for, whoever paid;
 *   - the places (the "places" field, 32) go in the order teams are
 *     secured;
 *   - if places sell out before a team is secured, every payment for that
 *     team is refunded in full, straight away.
 *
 * The money goes to the website's Stripe account (Settings -> Eastwood
 * FWP -> Stripe), the same one tickets and shirts use: Eastwood Ventures.
 *
 * A payment is checked with Stripe when they come back to the page, when
 * anyone opens their team, and every five minutes until it is paid.
 *
 * POST /wp-json/eastwood/v1/fives/pay     a checkout page for me or everyone
 * POST /wp-json/eastwood/v1/fives/remind  email the players not yet paid
 * POST /wp-json/eastwood/v1/fives/wait    onto the waiting list
 *
 * @package eastwood-fwp
 */
defined( 'ABSPATH' ) || exit;

/* --- Stripe, for 5-a-side --------------------------------------------- */

/*
 * The website's one Stripe account (Settings -> Eastwood FWP -> Stripe),
 * the same as tickets and shirts: Eastwood Ventures. Its Test/Live switch
 * decides which keys are used here too.
 */
function ew_fives_keys() {
	$c = function_exists( 'ew_stripe_creds' ) ? ew_stripe_creds() : array( 'env' => 'test', 'publishable' => '', 'secret' => '' );
	return array(
		'env' => 'live' === $c['env'] ? 'live' : 'test',
		'pk'  => (string) $c['publishable'],
		'sk'  => (string) $c['secret'],
	);
}

function ew_fives_pay_ready() {
	$k = ew_fives_keys();
	return '' !== $k['pk'] && '' !== $k['sk'];
}

/** One call to Stripe. The decoded body, or a WP_Error. */
function ew_fives_stripe( $method, $path, $body = array(), $idem = '' ) {
	$k    = ew_fives_keys();
	$head = array(
		'Authorization'  => 'Bearer ' . $k['sk'],
		'Stripe-Version' => '2026-03-25.dahlia',
	);
	if ( '' !== $idem ) {
		$head['Idempotency-Key'] = $idem;
	}
	$args = array( 'method' => $method, 'timeout' => 20, 'headers' => $head );
	if ( $body ) {
		$args['body'] = $body;
	}
	$res = wp_remote_request( 'https://api.stripe.com/v1/' . ltrim( $path, '/' ), $args );
	if ( is_wp_error( $res ) ) {
		return $res;
	}
	$j = json_decode( (string) wp_remote_retrieve_body( $res ), true );
	if ( ! is_array( $j ) ) {
		return new WP_Error( 'ew_fives_stripe', 'Stripe did not answer.' );
	}
	if ( ! empty( $j['error'] ) ) {
		return new WP_Error( 'ew_fives_stripe', (string) ( $j['error']['message'] ?? 'Stripe refused.' ) );
	}
	return $j;
}

/** Give money back on one payment. The refund id, or a WP_Error. */
function ew_fives_refund( $payment, $amount, $key, $reason ) {
	$r = ew_fives_stripe( 'POST', 'refunds', array(
		'payment_intent'   => (string) $payment,
		'amount'           => (int) $amount,
		'metadata[reason]' => (string) $reason,
	), (string) $key );
	return is_wp_error( $r ) ? $r : (string) ( $r['id'] ?? '' );
}

/* --- The state of a team ---------------------------------------------- */

/** Everyone in a team: whoever started it, then everyone who joined. */
function ew_fives_members( $cap ) {
	return array_merge( array( (int) $cap ), array_map( 'intval', ew_fives_players( (string) get_post_meta( $cap, '_ewt_team_code', true ) ) ) );
}

/** A player's payments: order, payment, amount (pence), covers (ids), status, at. */
function ew_fives_payments( $id ) {
	$p = get_post_meta( $id, '_ewt_fives_payments', true );
	return is_array( $p ) ? $p : array();
}

/** Whether a player is paid for, by themselves or by someone else. */
function ew_fives_covered( $id ) {
	return '' !== (string) get_post_meta( $id, '_ewt_fives_covered_by', true );
}

/** How many teams have a place now. */
function ew_fives_placed_count() {
	return ew_fives_placed();
}

/** When places open, from the page a team was started on. */
function ew_fives_block_for( $cap ) {
	$post = get_post( (int) get_post_meta( $cap, '_ewt_page', true ) );
	$a    = $post ? ew_fives_block_on( $post ) : null;
	return $a ? $a : ew_fives_defaults();
}

function ew_fives_is_open( $a ) {
	$ms = ew_fives_opens_ms( $a['opens'] );
	return $ms > 0 && time() * 1000 >= $ms;
}

function ew_fives_sold_out( $a ) {
	return ew_fives_placed_count() >= max( 1, (int) $a['places'] );
}

/** The pay part of the answer the page gets for a player. */
function ew_fives_pay_state( $id ) {
	$code = (string) get_post_meta( $id, '_ewt_team_code', true );
	$cap  = 'captain' === get_post_meta( $id, '_ewt_fives_role', true ) ? $id : ew_fives_team( $code );
	if ( ! $cap ) {
		return null;
	}
	$a       = ew_fives_block_for( $cap );
	$members = ew_fives_members( $cap );
	$rows    = array();
	$paid    = 0;
	foreach ( $members as $m ) {
		$c      = ew_fives_covered( $m );
		$paid  += $c ? 1 : 0;
		$face   = ew_fives_face( $m );
		$rows[] = array( 'n' => $face['n'], 'i' => $face['i'], 'paid' => $c, 'me' => $m === (int) $id );
	}
	$refunded = 0;
	foreach ( ew_fives_payments( $id ) as $p ) {
		if ( 'refunded' === ( $p['status'] ?? '' ) ) {
			$refunded += (int) $p['amount'];
		}
	}
	return array(
		'open'     => ew_fives_is_open( $a ),
		'list'     => (string) get_post_meta( $cap, '_ewt_fives_list', true ),
		'sold'     => ew_fives_sold_out( $a ),
		'price'    => (float) $a['price'],
		'min'      => (int) $a['min'],
		'paid'     => $paid,
		'rows'     => $rows,
		'me_paid'  => ew_fives_covered( $id ),
		'refunded' => $refunded,
		'waiting'  => 'waiting' === (string) get_post_meta( $id, '_ewt_fives_wait', true ),
		'ready'    => ew_fives_pay_ready(),
	);
}

/* --- Taking the money --------------------------------------------------- */

/**
 * Check a player's unpaid checkouts with Stripe, and record any that are
 * paid. Then see whether their team is secured.
 */
function ew_fives_settle( $id ) {
	$pays    = ew_fives_payments( $id );
	$changed = false;
	foreach ( $pays as $k => $p ) {
		if ( 'pending' !== ( $p['status'] ?? '' ) || empty( $p['session'] ) ) {
			continue;
		}
		$cs = ew_fives_stripe( 'GET', 'checkout/sessions/' . rawurlencode( $p['session'] ) );
		if ( is_wp_error( $cs ) || 'paid' !== ( $cs['payment_status'] ?? '' ) ) {
			continue;
		}
		$pid = (string) ( is_array( $cs['payment_intent'] ?? null ) ? ( $cs['payment_intent']['id'] ?? '' ) : ( $cs['payment_intent'] ?? '' ) );
		$pays[ $k ]['status']  = 'paid';
		$pays[ $k ]['payment'] = $pid;
		$pays[ $k ]['paid_at'] = time();
		$changed               = true;
		$twice                 = 0;
		foreach ( (array) $p['covers'] as $c ) {
			if ( ! ew_fives_covered( (int) $c ) ) {
				update_post_meta( (int) $c, '_ewt_fives_covered_by', (int) $id );
			} else {
				$twice++;
			}
		}
		// Somebody already paid for by someone else in the meantime: that share goes back.
		if ( $twice && count( (array) $p['covers'] ) ) {
			$back = (int) round( (int) $p['amount'] * $twice / count( (array) $p['covers'] ) );
			$r    = ew_fives_refund( $pid, $back, 'ewf-twice-' . $pid, 'Player already paid for by a teammate' );
			if ( ! is_wp_error( $r ) ) {
				$pays[ $k ]['amount']        = (int) $p['amount'] - $back;
				$pays[ $k ]['part_refunded'] = $back;
				$p['amount']                 = $pays[ $k ]['amount'];
			}
		}
		update_post_meta( $id, '_ewt_fives_paid', (int) get_post_meta( $id, '_ewt_fives_paid', true ) + (int) $p['amount'] );
	}
	if ( $changed ) {
		update_post_meta( $id, '_ewt_fives_payments', $pays );
		$code = (string) get_post_meta( $id, '_ewt_team_code', true );
		$cap  = 'captain' === get_post_meta( $id, '_ewt_fives_role', true ) ? $id : ew_fives_team( $code );
		if ( $cap ) {
			ew_fives_try_place( $cap );
		}
	}
}

/**
 * Give a team its place if enough of it is paid for and a place is left.
 * One team at a time, so two teams can never both take the last place.
 */
function ew_fives_try_place( $cap ) {
	global $wpdb;
	if ( 'place' === get_post_meta( $cap, '_ewt_fives_list', true ) ) {
		return;
	}
	$a       = ew_fives_block_for( $cap );
	$members = ew_fives_members( $cap );
	$paid    = count( array_filter( $members, 'ew_fives_covered' ) );
	if ( $paid < max( 1, (int) $a['min'] ) ) {
		// Not secured yet. If places have gone in the meantime, it never will be.
		if ( ew_fives_sold_out( $a ) ) {
			ew_fives_out( $cap );
		}
		return;
	}
	$wpdb->get_var( "SELECT GET_LOCK('ew_fives_place', 10)" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$placed = ew_fives_placed_count();
	$max    = max( 1, (int) $a['places'] );
	if ( $placed < $max ) {
		update_post_meta( $cap, '_ewt_fives_list', 'place' );
		update_post_meta( $cap, '_ewt_fives_placed_at', time() );
		$placed++;
	}
	$wpdb->get_var( "SELECT RELEASE_LOCK('ew_fives_place')" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	if ( 'place' !== get_post_meta( $cap, '_ewt_fives_list', true ) ) {
		ew_fives_out( $cap );
		return;
	}
	if ( $placed >= $max ) {
		// The last place has gone: every team not secured is refunded.
		wp_schedule_single_event( time(), 'ew_fives_sweep' );
	}
}

/** A team that did not get a place: every payment made for it goes back. */
function ew_fives_out( $cap ) {
	if ( 'place' === get_post_meta( $cap, '_ewt_fives_list', true ) ) {
		return;
	}
	update_post_meta( $cap, '_ewt_fives_list', 'out' );
	foreach ( ew_fives_members( $cap ) as $m ) {
		$pays    = ew_fives_payments( $m );
		$changed = false;
		foreach ( $pays as $k => $p ) {
			if ( 'paid' !== ( $p['status'] ?? '' ) || empty( $p['payment'] ) ) {
				continue;
			}
			$r = ew_fives_refund( $p['payment'], (int) $p['amount'], 'ewf-refund-' . $p['payment'], '5-a-side places sold out before the team was secured' );
			if ( is_wp_error( $r ) ) {
				$pays[ $k ]['refund_error'] = $r->get_error_message();
			} else {
				$pays[ $k ]['status']      = 'refunded';
				$pays[ $k ]['refund']      = (string) $r;
				$pays[ $k ]['refunded_at'] = time();
				foreach ( (array) $p['covers'] as $c ) {
					delete_post_meta( (int) $c, '_ewt_fives_covered_by' );
				}
			}
			$changed = true;
		}
		if ( $changed ) {
			update_post_meta( $m, '_ewt_fives_payments', $pays );
		}
	}
}

/** Every five minutes: unpaid checkouts are checked, and once full, the rest refunded. */
add_filter( 'cron_schedules', function ( $s ) {
	$s['ew_five_minutes'] = array( 'interval' => 300, 'display' => 'Every five minutes' );
	return $s;
} );

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'ew_fives_sweep_cron' ) ) {
		wp_schedule_event( time() + 300, 'ew_five_minutes', 'ew_fives_sweep_cron' );
	}
} );

function ew_fives_sweep() {
	if ( ! ew_fives_pay_ready() ) {
		return;
	}
	foreach ( ew_fives_captains() as $cap ) {
		foreach ( ew_fives_members( $cap ) as $m ) {
			foreach ( ew_fives_payments( $m ) as $p ) {
				if ( 'pending' === ( $p['status'] ?? '' ) && (int) ( $p['at'] ?? 0 ) > time() - 2 * DAY_IN_SECONDS ) {
					ew_fives_settle( $m );
					break;
				}
			}
		}
		$list = (string) get_post_meta( $cap, '_ewt_fives_list', true );
		if ( 'place' !== $list && ew_fives_sold_out( ew_fives_block_for( $cap ) ) ) {
			$any = false;
			foreach ( ew_fives_members( $cap ) as $m ) {
				foreach ( ew_fives_payments( $m ) as $p ) {
					$any = $any || 'paid' === ( $p['status'] ?? '' );
				}
			}
			if ( $any || 'out' !== $list ) {
				ew_fives_out( $cap );
			}
		}
	}
}
add_action( 'ew_fives_sweep', 'ew_fives_sweep' );
add_action( 'ew_fives_sweep_cron', 'ew_fives_sweep' );

add_action( 'rest_api_init', function () {
	/* A Stripe checkout, for me or for everyone not yet paid for. */
	register_rest_route( 'eastwood/v1', '/fives/pay', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$id = ew_fives_me( $req );
			if ( ! $id ) {
				return new WP_REST_Response( array( 'message' => 'not yours' ), 403 );
			}
			$code = (string) get_post_meta( $id, '_ewt_team_code', true );
			$cap  = 'captain' === get_post_meta( $id, '_ewt_fives_role', true ) ? $id : ew_fives_team( $code );
			$a    = ew_fives_block_for( $cap );
			if ( ! ew_fives_pay_ready() ) {
				return new WP_REST_Response( array( 'message' => $a['failed'] ), 503 );
			}
			if ( ! ew_fives_is_open( $a ) ) {
				return new WP_REST_Response( array( 'message' => $a['not_open'] ), 400 );
			}
			if ( 'place' === get_post_meta( $cap, '_ewt_fives_list', true ) ) {
				return new WP_REST_Response( array( 'message' => $a['secured_title'] ), 400 );
			}
			if ( ew_fives_sold_out( $a ) ) {
				return new WP_REST_Response( array( 'message' => $a['full_title'] ), 400 );
			}
			$members = ew_fives_members( $cap );
			if ( count( $members ) < (int) $a['min'] ) {
				return new WP_REST_Response( array( 'message' => str_replace( '{min}', (string) $a['min'], $a['need_title'] ) ), 400 );
			}
			$who    = 'all' === $req->get_param( 'who' ) ? 'all' : 'me';
			$covers = 'all' === $who ? array_values( array_filter( $members, function ( $m ) {
				return ! ew_fives_covered( $m );
			} ) ) : ( ew_fives_covered( $id ) ? array() : array( $id ) );
			if ( ! $covers ) {
				return new WP_REST_Response( array( 'message' => $a['already_paid'] ), 400 );
			}
			$each   = (int) round( (float) $a['price'] * 100 );
			$amount = $each * count( $covers );
			$team   = (string) get_post_meta( $cap, '_ewt_team', true );
			$back   = add_query_arg( array( 'team' => $code, 'fives_paid' => '{CHECKOUT_SESSION_ID}' ), ew_fives_link( $cap ) );
			$res    = ew_fives_stripe( 'POST', 'checkout/sessions', array(
				'ui_mode'                                        => 'embedded_page',
				'mode'                                           => 'payment',
				'return_url'                                     => $back,
				'customer_email'                                 => (string) get_post_meta( $id, '_ewt_email', true ),
				'line_items[0][quantity]'                        => count( $covers ),
				'line_items[0][price_data][currency]'            => 'gbp',
				'line_items[0][price_data][unit_amount]'         => $each,
				'line_items[0][price_data][product_data][name]'  => sprintf( '5-a-side: %s', $team ),
				'payment_intent_data[description]'               => 'Eastwood 5-a-side · ' . $team . ' · ' . strtoupper( $code ),
				'metadata[kind]'                                 => 'fives',
				'metadata[page]'                                 => (string) get_post_meta( $cap, '_ewt_page', true ),
				'metadata[booking]'                              => (string) $id,
				'metadata[team]'                                 => strtoupper( $code ),
			) );
			if ( is_wp_error( $res ) || empty( $res['client_secret'] ) ) {
				return new WP_REST_Response( array( 'message' => $a['failed'] ), 502 );
			}
			$pays   = ew_fives_payments( $id );
			$pays[] = array(
				'session' => (string) $res['id'],
				'amount'  => $amount,
				'covers'  => $covers,
				'who'     => $who,
				'status'  => 'pending',
				'at'      => time(),
			);
			update_post_meta( $id, '_ewt_fives_payments', $pays );
			return array( 'secret' => (string) $res['client_secret'], 'pk' => ew_fives_keys()['pk'] );
		},
	) );

	/* Email everyone in the team not yet paid for. Once an hour at most. */
	register_rest_route( 'eastwood/v1', '/fives/remind', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$id = ew_fives_me( $req );
			if ( ! $id ) {
				return new WP_REST_Response( array( 'message' => 'not yours' ), 403 );
			}
			$cap  = 'captain' === get_post_meta( $id, '_ewt_fives_role', true ) ? $id : ew_fives_team( (string) get_post_meta( $id, '_ewt_team_code', true ) );
			$a    = ew_fives_block_for( $cap );
			$last = (int) get_post_meta( $cap, '_ewt_fives_reminded', true );
			if ( $last > time() - HOUR_IN_SECONDS ) {
				return array( 'ok' => 1, 'message' => $a['reminded'] );
			}
			$team = (string) get_post_meta( $cap, '_ewt_team', true );
			$from = trim( (string) get_post_meta( $id, '_ewt_name', true ) );
			$sent = 0;
			foreach ( ew_fives_members( $cap ) as $m ) {
				if ( $m === (int) $id || ew_fives_covered( $m ) ) {
					continue;
				}
				$to = (string) get_post_meta( $m, '_ewt_email', true );
				if ( ! is_email( $to ) ) {
					continue;
				}
				$map  = array(
					'{first_name}' => strtok( trim( (string) get_post_meta( $m, '_ewt_name', true ) ), ' ' ),
					'{from}'       => strtok( $from, ' ' ),
					'{team}'       => $team,
					'{price}'      => (string) $a['price'],
					'{link}'       => ew_fives_link( $cap ),
				);
				$sent += wp_mail( $to, strtr( (string) $a['remind_subject'], $map ), strtr( (string) $a['remind_body'], $map ) ) ? 1 : 0;
			}
			update_post_meta( $cap, '_ewt_fives_reminded', time() );
			return array( 'ok' => 1, 'sent' => $sent, 'message' => $a['reminded'] );
		},
	) );

	/* Onto the waiting list. */
	register_rest_route( 'eastwood/v1', '/fives/wait', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$id = ew_fives_me( $req );
			if ( ! $id && function_exists( 'ew_optin_claim' ) ) {
				// Somebody new, after places sold out: their email from step one.
				$id = ew_optin_claim( $req );
				if ( $id ) {
					update_post_meta( $id, '_ewt_status', 'fives' );
					update_post_meta( $id, '_ewt_fives_role', 'waiting' );
					update_post_meta( $id, '_ewt_extra', '5-a-side waiting list' );
				}
			}
			if ( ! $id ) {
				return new WP_REST_Response( array( 'message' => 'no booking' ), 400 );
			}
			update_post_meta( $id, '_ewt_fives_wait', 'waiting' );
			update_post_meta( $id, '_ewt_fives_wait_at', time() );
			return array( 'ok' => 1, 'claim' => $id . '.' . ( function_exists( 'ew_booking_key' ) ? ew_booking_key( $id ) : '' ) );
		},
	) );
} );

/* --- The admin page: the Stripe account, and who has paid ------------- */

function ew_fives_admin_square() {
	echo '<h2>Stripe</h2>';
	if ( ! ew_fives_pay_ready() ) {
		echo '<p>Not set up: no payments can be taken until Stripe is set up in Settings → Eastwood FWP → Stripe.</p>';
		return;
	}
	$k = ew_fives_keys();
	echo '<p>' . esc_html( 'Payments go to the website’s Stripe account, the same one tickets and shirts use (' . ( 'live' === $k['env'] ? 'Live' : 'Test' ) . ' mode): Settings → Eastwood FWP → Stripe.' ) . '</p>';
}
