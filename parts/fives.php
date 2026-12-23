<?php
/**
 * The Monday 5-a-side league: entering a team, and mates joining it.
 *
 * eastwoodfc.com/5-a-side carries [eastwood_fives] in its hero, the way the
 * half time show page carries its form.
 *
 * Entering a team (the captain):
 *   1. email on its own, saved the moment Continue is pressed (optin.php)
 *   2. team name, their name and mobile
 *   3. the team's invite link, to send to their mates
 *   then the team's place in the app, or its place on the waiting list.
 *
 * Joining a team (a mate, from the captain's link: /5-a-side/?team=<code>):
 *   1. email, 2. name and mobile, then their place in the team, in the app.
 *
 * Each person is a Booking with status "fives": the captain carries the
 * team name, the team code and whether the team has a place or is waiting;
 * a mate carries the same team code. Nothing is charged here: paying is in
 * the app, once the prices are set.
 *
 * Every word the form shows is a field on the block. How many teams get a
 * place before the rest go on the waiting list is the "places" field.
 *
 * POST /wp-json/eastwood/v1/fives   the form
 * wp-admin -> Bookings -> 5-a-side  every team, its players and its place
 *
 * @package eastwood-fwp
 */
defined( 'ABSPATH' ) || exit;

/** The block's fields, and what they say until someone changes them. */
function ew_fives_defaults() {
	return array(
		// Step one: the email on its own.
		'form_title'   => 'Enter your team',
		'email_label'  => 'Your email',
		'send'         => 'Continue',
		'legal'        => 'We’ll email you about the 5-a-side league.',
		'legal_tip'    => 'We’ll only use your email for the 5-a-side league and your team. You can unsubscribe at any time.',
		'legal_link'   => 'Privacy policy',
		'legal_url'    => 'https://eastwoodfc.com/privacy-policy/',
		// Step two: the team.
		'next_title'   => 'Your team',
		'team_label'   => 'Team name',
		'name_label'   => 'Your full name',
		'phone_label'  => 'Your mobile',
		'phone_note'   => 'For texts about your games.',
		'consent'      => 'Tell me about other things on at the club',
		'send2'        => 'Enter my team',
		// Step three: the invite link.
		'invite_title' => 'Get your mates in',
		'invite_note'  => 'Send them this link. They sign up and they’re in your team.',
		'invite_wa'    => 'Share on WhatsApp',
		'invite_copy'  => 'Copy link',
		'invite_copied' => 'Copied',
		'invite_msg'   => 'Join {team} in the Eastwood FC 5-a-side league: {link}',
		'invite_done'  => 'Done',
		// Joining a team from an invite link.
		'join_title'   => 'Join {team}',
		'join_next'    => 'Your details',
		'join_send'    => 'Join the team',
		'bad_team'     => 'That invite link has expired. Ask your captain for a new one.',
		// Errors.
		'need_email'   => 'We need an email to tell you on.',
		'need_team'    => 'We need a team name.',
		'need_name'    => 'We need your name.',
		'need_phone'   => 'We need a mobile number.',
		'failed'       => 'Something went wrong. Please try again.',
		// The last page.
		'app_title'    => 'Your team’s place is in the app',
		'app_wait'     => 'You’re on the waiting list',
		'app_join'     => 'You’re in the team',
		'ticket_sub'   => 'Monday 5-a-side league',
		'ticket_date'  => 'Mondays from 4 January',
		'ticket_wait'  => 'Waiting list',
		// The league.
		'places'       => '32',
		'event'        => 'Eastwood FC 5-a-side league',
		'track'        => '5-a-side team',
		'crm_hook'     => '',
	);
}

function ew_fives_atts( $atts ) {
	return shortcode_atts( ew_fives_defaults(), (array) $atts, 'eastwood_fives' );
}

/** A team's code, from an invite link: letters and numbers only. */
function ew_fives_clean_code( $code ) {
	return substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $code ) ), 0, 12 );
}

/** The captain's booking for a team code, or 0. */
function ew_fives_team( $code ) {
	$code = ew_fives_clean_code( $code );
	if ( '' === $code ) {
		return 0;
	}
	$ids = get_posts( array(
		'post_type'   => 'ewt_booking',
		'post_status' => 'any',
		'numberposts' => 1,
		'fields'      => 'ids',
		'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array( 'key' => '_ewt_team_code', 'value' => $code ),
			array( 'key' => '_ewt_fives_role', 'value' => 'captain' ),
		),
	) );
	return $ids ? (int) $ids[0] : 0;
}

/** A new team code nobody has. */
function ew_fives_new_code() {
	$chars = 'abcdefghjkmnpqrstuvwxyz23456789';
	do {
		$code = '';
		for ( $i = 0; $i < 6; $i++ ) {
			$code .= $chars[ wp_rand( 0, strlen( $chars ) - 1 ) ];
		}
	} while ( ew_fives_team( $code ) );
	return $code;
}

/** Every team, oldest first. */
function ew_fives_captains() {
	return get_posts( array(
		'post_type'   => 'ewt_booking',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
		'orderby'     => 'date',
		'order'       => 'ASC',
		'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array( 'key' => '_ewt_status', 'value' => 'fives' ),
			array( 'key' => '_ewt_fives_role', 'value' => 'captain' ),
		),
	) );
}

/** Every player who joined a team from its link. */
function ew_fives_players( $code ) {
	return get_posts( array(
		'post_type'   => 'ewt_booking',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
		'orderby'     => 'date',
		'order'       => 'ASC',
		'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			array( 'key' => '_ewt_team_code', 'value' => $code ),
			array( 'key' => '_ewt_fives_role', 'value' => 'player' ),
		),
	) );
}

/** How many teams have a place. */
function ew_fives_placed() {
	$n = 0;
	foreach ( ew_fives_captains() as $id ) {
		if ( 'place' === get_post_meta( $id, '_ewt_fives_list', true ) ) {
			$n++;
		}
	}
	return $n;
}

/** The invite link for a team, on the page the team was entered on. */
function ew_fives_link( $captain ) {
	$page = (int) get_post_meta( $captain, '_ewt_page', true );
	$url  = $page ? get_permalink( $page ) : home_url( '/5-a-side/' );
	return add_query_arg( 'team', (string) get_post_meta( $captain, '_ewt_team_code', true ), $url );
}

function ew_fives_shortcode( $atts ) {
	$a    = ew_fives_atts( $atts );
	$post = get_post();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$code = isset( $_GET['team'] ) ? ew_fives_clean_code( wp_unslash( $_GET['team'] ) ) : '';
	$cap  = $code ? ew_fives_team( $code ) : 0;
	$team = $cap ? (string) get_post_meta( $cap, '_ewt_team', true ) : '';
	$join = '' !== $team;

	$words = array(
		'need_team'   => $a['need_team'],
		'need_name'   => $a['need_name'],
		'need_email'  => $a['need_email'],
		'need_phone'  => $a['need_phone'],
		'failed'      => $a['failed'],
		'copied'      => $a['invite_copied'],
		'copy'        => $a['invite_copy'],
		'msg'         => $a['invite_msg'],
		'app_title'   => $a['app_title'],
		'app_wait'    => $a['app_wait'],
		'app_join'    => $a['app_join'],
		'ticket_wait' => $a['ticket_wait'],
		'ticket_date' => $a['ticket_date'],
		'join'        => $join ? $code : '',
		'team'        => $team,
		'rest'        => esc_url_raw( rest_url( 'eastwood/v1/fives' ) ),
	) + ( function_exists( 'ew_optin_words' ) ? ew_optin_words( 'fives', $a ) : array() );

	$info = '<svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="10"/><line x1="12" y1="11" x2="12" y2="17"/><circle cx="12" cy="7.5" r="0.6" fill="currentColor"/></svg>';
	$wa   = '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24"><path fill="currentColor" d="M.057 24l1.687-6.163a11.867 11.867 0 0 1-1.587-5.946C.16 5.335 5.495 0 12.05 0a11.817 11.817 0 0 1 8.413 3.488 11.824 11.824 0 0 1 3.48 8.414c-.003 6.557-5.338 11.892-11.893 11.892a11.9 11.9 0 0 1-5.688-1.448L.057 24zm6.597-3.807c1.676.995 3.276 1.591 5.392 1.592 5.448 0 9.886-4.434 9.889-9.885.002-5.462-4.415-9.89-9.881-9.892-5.452 0-9.887 4.434-9.889 9.884a9.86 9.86 0 0 0 1.51 5.26l-.999 3.648 3.978-1.007zm11.387-5.464c-.074-.124-.272-.198-.57-.347-.297-.149-1.758-.868-2.031-.967-.272-.099-.47-.149-.669.149-.198.297-.768.967-.941 1.165-.173.198-.347.223-.644.074-.297-.149-1.255-.462-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.297-.347.446-.521.151-.172.2-.296.3-.495.099-.198.05-.372-.025-.521-.075-.148-.669-1.611-.916-2.206-.242-.579-.487-.501-.669-.51l-.57-.01c-.198 0-.52.074-.792.372s-1.04 1.016-1.04 2.479 1.065 2.876 1.213 3.074c.149.198 2.095 3.2 5.076 4.487.709.306 1.263.489 1.694.626.712.226 1.36.194 1.872.118.571-.085 1.758-.719 2.006-1.413.248-.695.248-1.29.173-1.414z"/></svg>';

	$head = $join ? str_replace( '{team}', $team, (string) $a['join_title'] ) : (string) $a['form_title'];

	$h  = '<section class="ewf" data-page="' . (int) ( $post ? $post->ID : 0 ) . '">';
	$h .= '<form class="ewf-form" data-step="1" novalidate>';
	$h .= '<div class="ewf-bar" aria-hidden="true"><span></span><span></span>' . ( $join ? '' : '<span></span>' ) . '</div>';
	if ( $code && ! $join ) {
		$h .= '<p class="ewf-err ewf-bad">' . esc_html( $a['bad_team'] ) . '</p>';
	}
	$h .= ew_optin_step_one( 'ewf', array_merge( $a, array( 'form_title' => $head ) ) );
	if ( '' !== trim( (string) $a['legal'] ) ) {
		$h .= '<p class="ewf-legal">' . esc_html( $a['legal'] ) . ' <button type="button" class="ewf-i" aria-label="' . esc_attr( $a['legal_tip'] ) . '" aria-expanded="false" data-ewf-i>' . $info . '</button></p>';
		$h .= '<p class="ewf-tip" data-ewf-tip hidden>' . esc_html( $a['legal_tip'] ) . ( '' !== trim( (string) $a['legal_url'] ) ? ' <a href="' . esc_url( $a['legal_url'] ) . '">' . esc_html( $a['legal_link'] ) . '</a>' : '' ) . '</p>';
	}
	// Step two: the team (or, joining, just the person).
	$h .= '<div class="ewf-two" data-ewo-two hidden>';
	$h .= '<p class="ewf-head">' . esc_html( $join ? $a['join_next'] : $a['next_title'] ) . '</p>';
	if ( ! $join ) {
		$h .= '<label class="ewf-lab" for="ewfTeam">' . esc_html( $a['team_label'] ) . '</label><input class="ewf-in" id="ewfTeam" type="text" maxlength="40" autocomplete="off">';
	}
	$h .= '<label class="ewf-lab" for="ewfName">' . esc_html( $a['name_label'] ) . '</label><input class="ewf-in" id="ewfName" type="text" autocomplete="name" data-ewo-save="name">';
	$h .= '<label class="ewf-lab" for="ewfPhone">' . esc_html( $a['phone_label'] ) . '</label><input class="ewf-in" id="ewfPhone" type="tel" autocomplete="tel" data-ewo-save="phone">';
	if ( '' !== trim( (string) $a['phone_note'] ) ) {
		$h .= '<p class="ewf-note">' . esc_html( $a['phone_note'] ) . '</p>';
	}
	$h .= '<label class="ewf-tick"><input type="checkbox" id="ewfConsent" checked><span>' . esc_html( $a['consent'] ) . '</span></label>';
	$h .= '<p class="ewf-err" role="alert" data-ewf-err2></p>';
	$h .= '<button type="submit" class="ewf-btn">' . esc_html( $join ? $a['join_send'] : $a['send2'] ) . '</button>';
	$h .= '</div>';
	// Step three: the team's invite link.
	if ( ! $join ) {
		$h .= '<div class="ewf-three" data-ewf-three hidden>';
		$h .= '<p class="ewf-head">' . esc_html( $a['invite_title'] ) . '</p>';
		$h .= '<p class="ewf-lead">' . esc_html( $a['invite_note'] ) . '</p>';
		$h .= '<p class="ewf-link" data-ewf-link></p>';
		$h .= '<a class="ewf-btn ewf-wa" data-ewf-wa href="#" target="_blank" rel="noopener">' . $wa . esc_html( $a['invite_wa'] ) . '</a>';
		$h .= '<button type="button" class="ewf-btn ewf-ghost" data-ewf-copy>' . esc_html( $a['invite_copy'] ) . '</button>';
		$h .= '<button type="button" class="ewf-skip" data-ewf-done>' . esc_html( $a['invite_done'] ) . '</button>';
		$h .= '</div>';
	}
	$h .= '</form>';
	// The last page: the place, in the app.
	$h .= ew_inapp_panel( $join ? $a['app_join'] : $a['app_title'], array(
		'title' => $join ? $team : '',
		'sub'   => (string) $a['ticket_sub'],
		'day'   => '',
		'date'  => strtoupper( (string) $a['ticket_date'] ),
		'time'  => '',
		'stub'  => '',
		'stub2' => '',
	) );
	$h .= '<script type="application/json" class="ewf-words">' . wp_json_encode( $words ) . '</script>';
	return $h . '</section>';
}
add_shortcode( 'eastwood_fives', 'ew_fives_shortcode' );

add_filter( 'ew_blocks_allowed', function ( $list ) {
	$list[] = 'eastwood_fives';
	return $list;
} );

add_filter( 'ew_optin_forms', function ( $forms ) {
	$forms['fives'] = 'ew_fives_block_on';
	return $forms;
} );

/** The block on a page, read from the page itself, so a sign-up carries its words. */
function ew_fives_block_on( $post ) {
	$found = null;
	$data  = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
	if ( is_array( $data ) ) {
		$walk = function ( $nodes ) use ( &$walk, &$found ) {
			foreach ( (array) $nodes as $n ) {
				if ( $found ) {
					return;
				}
				$sc = (string) ( $n['settings']['shortcode'] ?? '' );
				if ( 0 === strpos( ltrim( $sc ), '[eastwood_fives' ) ) {
					$found = $sc;
					return;
				}
				if ( ! empty( $n['elements'] ) ) {
					$walk( $n['elements'] );
				}
			}
		};
		$walk( $data );
	}
	if ( ! $found && preg_match( '/\[eastwood_fives[^\]]*\]/', (string) $post->post_content, $mm ) ) {
		$found = $mm[0];
	}
	if ( ! $found ) {
		return null;
	}
	$atts = array();
	if ( preg_match( '/\[eastwood_fives([^\]]*)\]/', $found, $o ) ) {
		$atts = (array) shortcode_parse_atts( $o[1] );
	}
	return ew_fives_atts( $atts );
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'eastwood/v1', '/fives', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$post = get_post( (int) $req->get_param( 'page' ) );
			$a    = $post ? ew_fives_block_on( $post ) : null;
			if ( ! $a ) {
				return new WP_REST_Response( array( 'message' => 'no block' ), 400 );
			}
			$join = ew_fives_clean_code( (string) $req->get_param( 'join' ) );
			$cap  = $join ? ew_fives_team( $join ) : 0;
			if ( $join && ! $cap ) {
				return new WP_REST_Response( array( 'message' => $a['bad_team'] ), 400 );
			}
			$name  = trim( sanitize_text_field( (string) $req->get_param( 'name' ) ) );
			$name  = ( '' !== $name && function_exists( 'ew_person_name' ) ) ? ew_person_name( $name ) : $name;
			$team  = trim( sanitize_text_field( (string) $req->get_param( 'team' ) ) );
			$bid   = function_exists( 'ew_optin_claim' ) ? ew_optin_claim( $req ) : 0;
			$email = $bid ? (string) get_post_meta( $bid, '_ewt_email', true ) : sanitize_email( (string) $req->get_param( 'email' ) );
			$phone = trim( sanitize_text_field( (string) $req->get_param( 'phone' ) ) );
			if ( ! $cap && '' === $team ) {
				return new WP_REST_Response( array( 'message' => $a['need_team'] ), 400 );
			}
			if ( '' === $name ) {
				return new WP_REST_Response( array( 'message' => $a['need_name'] ), 400 );
			}
			if ( ! is_email( $email ) ) {
				return new WP_REST_Response( array( 'message' => $a['need_email'] ), 400 );
			}
			if ( strlen( preg_replace( '/\D/', '', $phone ) ) < 10 ) {
				return new WP_REST_Response( array( 'message' => $a['need_phone'] ), 400 );
			}
			if ( $cap ) {
				$team = (string) get_post_meta( $cap, '_ewt_team', true );
				$code = $join;
				// Somebody already in this team, joining again, is the same player.
				foreach ( ew_fives_players( $code ) as $pid ) {
					if ( 0 === strcasecmp( (string) get_post_meta( $pid, '_ewt_email', true ), $email ) && $pid !== $bid ) {
						if ( $bid ) {
							wp_delete_post( $bid, true );
						}
						return ew_fives_answer( $pid );
					}
				}
			}
			if ( ! $cap ) {
				// The same captain entering the same team twice is one team.
				foreach ( ew_fives_captains() as $tid ) {
					if ( 0 === strcasecmp( (string) get_post_meta( $tid, '_ewt_email', true ), $email )
						&& 0 === strcasecmp( (string) get_post_meta( $tid, '_ewt_team', true ), $team ) && $tid !== $bid ) {
						if ( $bid ) {
							wp_delete_post( $bid, true );
						}
						return ew_fives_answer( $tid );
					}
				}
			}
			if ( $bid ) {
				$id = $bid;
				wp_update_post( array( 'ID' => $id, 'post_title' => $name ) );
			} else {
				$id = wp_insert_post( array(
					'post_type'   => 'ewt_booking',
					'post_status' => 'publish',
					'post_title'  => $name,
				) );
			}
			if ( ! $id || is_wp_error( $id ) ) {
				return new WP_REST_Response( array( 'message' => $a['failed'] ), 500 );
			}
			$meta = array(
				'name'    => $name,
				'email'   => $email,
				'phone'   => $phone,
				'event'   => (string) $a['event'],
				'page'    => $post->ID,
				'url'     => get_permalink( $post ),
				'lines'   => $team,
				'total'   => 0,
				'status'  => 'fives',
				'consent' => $req->get_param( 'consent' ) ? 'yes' : 'no',
				'hook'    => (string) $a['crm_hook'],
				'team'    => $team,
			);
			if ( $cap ) {
				$meta['fives_role'] = 'player';
				$meta['team_code']  = $code;
				$meta['extra']      = '5-a-side player';
			} else {
				$meta['fives_role'] = 'captain';
				$meta['team_code']  = ew_fives_new_code();
				$meta['fives_list'] = ew_fives_placed() < max( 0, (int) $a['places'] ) ? 'place' : 'waiting';
				$meta['extra']      = 'place' === $meta['fives_list'] ? '5-a-side team' : '5-a-side team, waiting list';
			}
			foreach ( $meta as $k => $v ) {
				update_post_meta( $id, '_ewt_' . $k, $v );
			}
			if ( function_exists( 'ew_tix_crm' ) ) {
				ew_tix_crm( (string) $a['crm_hook'], $id, 'fives' );
			}
			return ew_fives_answer( $id );
		},
	) );
} );

/** What the page needs once someone is in: the app panel, the team, its link, its list. */
function ew_fives_answer( $id ) {
	$out  = function_exists( 'ew_optin_finished' ) ? ew_optin_finished( $id ) : array( 'ok' => 1 );
	$code = (string) get_post_meta( $id, '_ewt_team_code', true );
	$cap  = 'captain' === get_post_meta( $id, '_ewt_fives_role', true ) ? $id : ew_fives_team( $code );
	$out['team'] = (string) get_post_meta( $id, '_ewt_team', true );
	$out['role'] = (string) get_post_meta( $id, '_ewt_fives_role', true );
	$out['list'] = $cap ? (string) get_post_meta( $cap, '_ewt_fives_list', true ) : '';
	$out['link'] = $cap ? ew_fives_link( $cap ) : '';
	return $out;
}

/* --- Other ways people type the address -------------------------------- */

/**
 * Addresses that all land on /5-a-side/, keeping anything after the ?
 * (a team's invite code, campaign tags). Lower case, no slashes.
 */
function ew_fives_aliases() {
	return array(
		'5aside', '5-aside', '5a-side', '5-a-side-league', '5aside-league', '5s', '5side', '5-side',
		'fives', 'fives-league', 'five-a-side', 'fiveaside', 'five-aside', 'five-a-side-league',
		'monday-league', 'monday-5-a-side', 'monday-five-a-side', '5-a-side-football', 'five-a-side-football',
	);
}

/**
 * Whether a mistyped address means the 5-a-side page. Hyphens, spaces and
 * the word "five" are ironed out first, so 5_a_side, five a side and
 * 5-a-side all read the same; then anything one letter out or two letters swapped (two on a
 * longer address) still counts, so 5-a-sdie and fivesaside land there too.
 * Only ever asked on an address that would otherwise be page not found.
 */
function ew_fives_is_alias( $path ) {
	if ( '' === $path || false !== strpos( $path, '/' ) ) {
		return false;
	}
	$flat = function ( $s ) {
		return preg_replace( '/[^a-z0-9]/', '', str_replace( 'five', '5', strtolower( urldecode( $s ) ) ) );
	};
	$typed = $flat( $path );
	if ( strlen( $typed ) < 2 || strlen( $typed ) > 40 ) {
		return false;
	}
	$all  = array_merge( array( '5-a-side' ), ew_fives_aliases() );
	// Also the spelled-out forms, so a slip inside "five" (fvie-a-side) still matches.
	$word = function ( $s ) {
		return preg_replace( '/[^a-z0-9]/', '', str_replace( '5', 'five', strtolower( $s ) ) );
	};
	$keys = array_values( array_unique( array_merge( array_map( $flat, $all ), array_map( $word, $all ) ) ) );
	if ( in_array( preg_replace( '/[^a-z0-9]/', '', strtolower( urldecode( $path ) ) ), $keys, true ) ) {
		return true;
	}
	$typed2 = preg_replace( '/[^a-z0-9]/', '', strtolower( urldecode( $path ) ) );
	if ( in_array( $typed, $keys, true ) ) {
		return true;
	}
	foreach ( array_unique( array( $typed, $typed2 ) ) as $typed ) {
	// Two letters the wrong way round (5-a-sdie) is one slip, not two.
	for ( $i = 0; $i < strlen( $typed ) - 1; $i++ ) {
		$swap = $typed;
		$swap[ $i ] = $typed[ $i + 1 ];
		$swap[ $i + 1 ] = $typed[ $i ];
		if ( in_array( $swap, $keys, true ) ) {
			return true;
		}
	}
	$allow = strlen( $typed ) > 8 ? 2 : 1;
	foreach ( $keys as $k ) {
		if ( strlen( $k ) >= 6 && levenshtein( $typed, $k ) <= $allow ) {
			return true;
		}
	}
	}
	return false;
}

add_action( 'template_redirect', function () {
	if ( ! is_404() ) {
		return;
	}
	$path = strtolower( trim( (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_PATH ), '/' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	if ( ! ew_fives_is_alias( $path ) ) {
		return;
	}
	$q = (string) wp_parse_url( (string) ( $_SERVER['REQUEST_URI'] ?? '' ), PHP_URL_QUERY ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	wp_safe_redirect( home_url( '/5-a-side/' ) . ( '' !== $q ? '?' . $q : '' ), 301 );
	exit;
}, 1 );

/* --- The admin list ---------------------------------------------------- */

/*
 * 5-a-side has its own place in the admin menu, apart from Bookings. Teams
 * and players are still kept on the same record underneath (the email-first
 * step, the emails and the app account all read it), but they are left out
 * of the Bookings list and its spreadsheet so the two never mix.
 */
add_action( 'admin_menu', function () {
	add_menu_page( '5-a-side teams', '5-a-side', 'edit_posts', 'ew-fives', 'ew_fives_admin', 'dashicons-groups', 27 );
}, 30 );

/** The query rule that leaves 5-a-side out of a list of bookings. */
function ew_fives_not_fives() {
	return array(
		'relation' => 'AND',
		array(
			'relation' => 'OR',
			array( 'key' => '_ewt_form', 'compare' => 'NOT EXISTS' ),
			array( 'key' => '_ewt_form', 'value' => 'fives', 'compare' => '!=' ),
		),
		array(
			'relation' => 'OR',
			array( 'key' => '_ewt_status', 'compare' => 'NOT EXISTS' ),
			array( 'key' => '_ewt_status', 'value' => 'fives', 'compare' => '!=' ),
		),
	);
}

add_action( 'pre_get_posts', function ( $q ) {
	if ( ! is_admin() || ! $q->is_main_query() || 'ewt_booking' !== $q->get( 'post_type' ) ) {
		return;
	}
	global $pagenow;
	if ( 'edit.php' !== $pagenow ) {
		return;
	}
	$mq   = (array) $q->get( 'meta_query' );
	$mq[] = ew_fives_not_fives();
	$q->set( 'meta_query', $mq );
} );

// Opening a 5-a-side player's record keeps the 5-a-side menu lit, not Bookings.
add_filter( 'parent_file', function ( $file ) {
	global $post, $pagenow;
	if ( 'post.php' === $pagenow && $post && 'ewt_booking' === $post->post_type && ew_fives_booking( $post->ID ) ) {
		return 'ew-fives';
	}
	return $file;
} );

function ew_fives_admin() {
	$caps = ew_fives_captains();
	echo '<div class="wrap"><h1>5-a-side teams</h1>';
	echo '<p>' . esc_html( sprintf( 'Teams entered: %d. With a place: %d. Waiting list: %d.', count( $caps ), ew_fives_placed(), count( $caps ) - ew_fives_placed() ) ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th>#</th><th>Team</th><th>Place</th><th>Captain</th><th>Email</th><th>Mobile</th><th>Players joined</th><th>Invite link</th><th>Entered</th></tr></thead><tbody>';
	$n = 0;
	foreach ( $caps as $id ) {
		$n++;
		$code    = (string) get_post_meta( $id, '_ewt_team_code', true );
		$players = array();
		foreach ( ew_fives_players( $code ) as $pid ) {
			$players[] = (string) get_post_meta( $pid, '_ewt_name', true );
		}
		$list = 'place' === get_post_meta( $id, '_ewt_fives_list', true ) ? 'Place' : 'Waiting list';
		echo '<tr><td>' . (int) $n . '</td>';
		echo '<td><strong>' . esc_html( (string) get_post_meta( $id, '_ewt_team', true ) ) . '</strong></td>';
		echo '<td>' . esc_html( $list ) . '</td>';
		echo '<td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( (string) get_post_meta( $id, '_ewt_name', true ) ) . '</a></td>';
		echo '<td>' . esc_html( (string) get_post_meta( $id, '_ewt_email', true ) ) . '</td>';
		echo '<td>' . esc_html( (string) get_post_meta( $id, '_ewt_phone', true ) ) . '</td>';
		echo '<td>' . esc_html( count( $players ) . ( $players ? ': ' . implode( ', ', $players ) : '' ) ) . '</td>';
		echo '<td><code>' . esc_html( ew_fives_link( $id ) ) . '</code></td>';
		echo '<td>' . esc_html( get_the_date( 'j M, H:i', $id ) ) . '</td></tr>';
	}
	if ( ! $caps ) {
		echo '<tr><td colspan="9">No teams yet.</td></tr>';
	}
	echo '</tbody></table></div>';
}

/* --- Emails ------------------------------------------------------------ */

add_filter( 'ew_om_emails', function ( $emails ) {
	$emails['fives_team_done'] = array(
		'label'   => '5-a-side – team entered',
		'subject' => '{tickets} is in: Eastwood FC 5-a-side',
		'body'    => "Hi {first_name},\n\n{tickets} is entered in the Eastwood FC Monday 5-a-side league at Coronation Park.\n\nGet your mates in with your team’s link:\n{team_link}\n\nYour team is in the Eastwood FC app. To see it:\n1. Download the Eastwood FC app: {app_url}\n2. Sign in with this email address\n\nThanks,\nEastwood FC",
	);
	$emails['fives_wait_done'] = array(
		'label'   => '5-a-side – team on the waiting list',
		'subject' => '{tickets} is on the waiting list: Eastwood FC 5-a-side',
		'body'    => "Hi {first_name},\n\nThe Monday league is full, so {tickets} is on the waiting list. We’ll be in touch the moment a place comes up.\n\nGet your mates signed up with your team’s link, so you’re ready to go:\n{team_link}\n\nThanks,\nEastwood FC",
	);
	$emails['fives_join_done'] = array(
		'label'   => '5-a-side – player joined a team',
		'subject' => 'You’re in {tickets}: Eastwood FC 5-a-side',
		'body'    => "Hi {first_name},\n\nYou’re in {tickets} for the Eastwood FC Monday 5-a-side league at Coronation Park.\n\nYour team is in the Eastwood FC app. To see it:\n1. Download the Eastwood FC app: {app_url}\n2. Sign in with this email address\n\nThanks,\nEastwood FC",
	);
	$emails['fives_reminder'] = array(
		'label'   => '5-a-side – not finished (an hour later)',
		'subject' => 'Nearly there: Eastwood FC 5-a-side',
		'body'    => "{greeting},\n\nYou started entering a team in the Eastwood FC 5-a-side league but didn’t quite finish.\n\nIt only takes a minute:\n{event_url}\n\nThanks,\nEastwood FC",
	);
	return $emails;
} );

function ew_fives_booking( $booking_id ) {
	return 'fives' === (string) get_post_meta( $booking_id, '_ewt_form', true )
		|| 'fives' === (string) get_post_meta( $booking_id, '_ewt_status', true );
}

add_filter( 'ew_om_key', function ( $key, $booking_id, $step ) {
	if ( ! ew_fives_booking( $booking_id ) ) {
		return $key;
	}
	if ( 'reminder' === $step ) {
		return 'fives_reminder';
	}
	if ( 'player' === get_post_meta( $booking_id, '_ewt_fives_role', true ) ) {
		return 'fives_join_done';
	}
	return 'waiting' === get_post_meta( $booking_id, '_ewt_fives_list', true ) ? 'fives_wait_done' : 'fives_team_done';
}, 10, 3 );

/** {team_link} in the 5-a-side emails. */
add_filter( 'ew_om_body', function ( $text, $key, $booking_id ) {
	if ( false === strpos( (string) $text, '{team_link}' ) ) {
		return $text;
	}
	$cap = ew_fives_team( (string) get_post_meta( $booking_id, '_ewt_team_code', true ) );
	return str_replace( '{team_link}', $cap ? ew_fives_link( $cap ) : home_url( '/5-a-side/' ), (string) $text );
}, 20, 3 );

/* --- Look and behaviour ------------------------------------------------ */

function ew_fives_css() {
	return <<<'CSS'
.ewf{font-family:"Instrument Sans",system-ui,sans-serif;color:#101010;max-width:640px;margin:0 auto}
.ewf *{box-sizing:border-box}
.ewf [hidden]{display:none!important}
.ewf-form{background:#000;color:#fff;border-radius:14px;padding:36px 40px 40px}
.ewf .ewf-head{margin:0 0 18px;font-family:Anton,Impact,sans-serif;font-size:34px;line-height:1;text-transform:uppercase;color:#fff}
.ewf-bar{display:flex;gap:6px;margin:0 0 18px}
.ewf-bar span{flex:1;height:4px;border-radius:2px;background:rgba(255,255,255,.22)}
.ewf-form[data-step="1"] .ewf-bar span:nth-child(1),.ewf-form[data-step="2"] .ewf-bar span:nth-child(-n+2),.ewf-form[data-step="3"] .ewf-bar span{background:#fff}
.ewf .ewf-lab{display:block;margin:16px 0 6px;font-size:14px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#fff}
.ewf .ewf-in{width:100%;height:50px;border:1px solid rgba(255,255,255,.35);border-radius:8px;background:#111;color:#fff;font:inherit;font-size:17px;padding:0 14px}
.ewf .ewf-in:focus{outline:none;border-color:#fff}
.ewf .ewf-tick{display:flex;gap:10px;align-items:flex-start;margin:18px 0 0;font-size:15px;color:#fff;cursor:pointer}
.ewf .ewf-tick input{margin:3px 0 0;width:18px;height:18px}
.ewf .ewf-err{margin:12px 0 0;min-height:1.2em;font-size:14px;color:#ff6b6b}
.ewf .ewf-err:empty{display:none}
.ewf .ewf-bad{margin:0 0 14px}
.ewf .ewf-btn{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;height:54px;margin-top:14px;border:0;border-radius:8px;background:#CC0000;color:#fff;font-family:Anton,Impact,sans-serif;font-size:22px;letter-spacing:.04em;text-transform:uppercase;cursor:pointer;text-decoration:none}
.ewf .ewf-btn[disabled]{opacity:.6;cursor:default}
.ewf .ewf-ghost{background:transparent;border:1px solid rgba(255,255,255,.35)}
.ewf .ewf-wa{background:#fff;color:#000!important}
.ewf .ewf-note{margin:6px 0 4px;font-size:14px;color:rgba(255,255,255,.7)}
.ewf .ewf-lead{margin:0 0 6px;font-size:15px;line-height:1.45;color:#c9c9cf}
.ewf .ewf-link{margin:12px 0 0;padding:12px 14px;border:1px solid rgba(255,255,255,.18);border-radius:8px;font-size:15px;color:#fff;overflow-wrap:anywhere}
.ewf .ewf-skip{display:block;margin:12px auto 0;border:0;background:none;color:#9a9aa3;font:inherit;font-size:15px;text-decoration:underline;cursor:pointer;padding:4px 8px}
.ewf .ewf-legal{margin:14px 0 0;font-size:13px;line-height:1.6;color:#9a9aa3}
.ewf .ewf-i{background:none;border:0;padding:0;color:#9a9aa3;cursor:pointer;vertical-align:-2px}
.ewf .ewf-tip{margin:6px 0 0;font-size:13px;line-height:1.5;color:#9a9aa3}
.ewf .ewf-tip a{color:#fff}
.ewf-form[data-step="2"] .ewf-legal,.ewf-form[data-step="2"] .ewf-tip,.ewf-form[data-step="3"] .ewf-legal,.ewf-form[data-step="3"] .ewf-tip{display:none}
.ewf-form,.ewf .ewi{scroll-margin-top:100px}
@media (max-width:640px){.ewf-form{padding:28px 20px 30px}}
CSS;
}

function ew_fives_js() {
	return <<<'JS'
(function(){
 var root = document.querySelector('.ewf'); if(!root) return;
 var wordsEl = root.querySelector('.ewf-words'); if(!wordsEl) return;
 var W = JSON.parse(wordsEl.textContent), page = root.getAttribute('data-page');
 var form = root.querySelector('.ewf-form'), err = root.querySelector('[data-ewf-err2]');
 var two = root.querySelector('.ewf-two'), three = root.querySelector('[data-ewf-three]');
 var ib = root.querySelector('[data-ewf-i]'), tip = root.querySelector('[data-ewf-tip]');
 if(ib && tip) ib.addEventListener('click', function(){ tip.hidden = !tip.hidden; ib.setAttribute('aria-expanded', tip.hidden ? 'false' : 'true'); });
 function step(n){ form.setAttribute('data-step', String(n)); }
 function val(id){ var el = root.querySelector('#' + id); return el ? el.value.trim() : ''; }
 var O = window.ewOptin ? ewOptin(root, W, {open: function(){ step(2); }}) : {bid: 0, key: '', email: ''};
 var claim = '';
 function done(x){
   form.hidden = true;
   var p = root.querySelector('[data-ewi]');
   if(p){
     var h = p.querySelector('.ewi-h'), t = p.querySelector('.ewi-tkt'), d = p.querySelector('.ewi-tkw span');
     var wait = x.list === 'waiting';
     if(h) h.textContent = W.join ? W.app_join : (wait ? W.app_wait : W.app_title);
     if(t) t.textContent = x.team || W.team || '';
     if(d) d.textContent = String(wait ? W.ticket_wait : W.ticket_date).toUpperCase();
   }
   if(window.ewInapp) ewInapp(root, claim);
 }
 form.addEventListener('submit', function(e){
   e.preventDefault(); err.textContent = '';
   var team = W.join ? '' : val('ewfTeam'), name = val('ewfName'), phone = val('ewfPhone');
   if(!W.join && !team){ err.textContent = W.need_team; return; }
   if(!name){ err.textContent = W.need_name; return; }
   if(phone.replace(/\D/g,'').length < 10){ err.textContent = W.need_phone; return; }
   var tick = root.querySelector('#ewfConsent');
   var btn = two.querySelector('.ewf-btn'); btn.disabled = true;
   fetch(W.rest, {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({
     page: page, bid: O.bid, key: O.key, email: O.email, name: name, phone: phone, team: team, join: W.join,
     consent: (tick && tick.checked) ? 1 : 0
   })})
   .then(function(r){ return r.json().then(function(j){ return {ok: r.ok, j: j}; }); })
   .then(function(x){
     if(!x.ok){ err.textContent = (x.j && x.j.message) || W.failed; btn.disabled = false; return; }
     if(O.done) O.done();
     claim = x.j.claim || '';
     if(W.join || !three || !x.j.link){ done(x.j); return; }
     var link = x.j.link, msg = String(W.msg).replace('{team}', x.j.team || team).replace('{link}', link);
     three.querySelector('[data-ewf-link]').textContent = link;
     three.querySelector('[data-ewf-wa]').href = 'https://wa.me/?text=' + encodeURIComponent(msg);
     var cp = three.querySelector('[data-ewf-copy]');
     cp.addEventListener('click', function(){
       var ok = function(){ cp.textContent = W.copied; setTimeout(function(){ cp.textContent = W.copy; }, 2000); };
       try{ navigator.clipboard.writeText(link).then(ok, ok); }catch(e2){ ok(); }
     });
     three.querySelector('[data-ewf-done]').addEventListener('click', function(){ done(x.j); });
     two.hidden = true; three.hidden = false; step(3);
     try{ form.scrollIntoView({behavior:'smooth', block:'start'}); }catch(e3){}
   })
   .catch(function(){ err.textContent = W.failed; btn.disabled = false; });
 });
})();
JS;
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular() ) {
		return;
	}
	$post = get_post();
	if ( ! $post || ! function_exists( 'ew_post_contains' ) || ! ew_post_contains( $post, 'eastwood_fives' ) ) {
		return;
	}
	wp_enqueue_style( 'ewc-fonts', 'https://fonts.googleapis.com/css2?family=Anton&family=Instrument+Sans:wght@400;600;700&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	wp_register_style( 'ew-fives', false, array(), EW_FWP_VERSION );
	wp_enqueue_style( 'ew-fives' );
	wp_add_inline_style( 'ew-fives', ew_fives_css() . ( function_exists( 'ew_inapp_css' ) ? ew_inapp_css() : '' ) );
	wp_register_script( 'ew-fives', '', array(), EW_FWP_VERSION, true );
	wp_enqueue_script( 'ew-fives' );
	wp_add_inline_script( 'ew-fives', ( function_exists( 'ew_optin_js' ) ? ew_optin_js() . ew_inapp_js() : '' ) . ew_fives_js() );
}, 22 );
