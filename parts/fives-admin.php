<?php
/**
 * The 5-a-side admin panel: wp-admin -> 5-a-side.
 *
 * Its own place in the admin, apart from Bookings, for Ben, Steve and
 * Jamie to run the league from:
 *
 *   Overview      places taken, teams, players, money, and what needs someone
 *   Teams         every team, filtered by where it stands, and a spreadsheet
 *   A team        its players; rename it, change a player, take one out
 *   Fixtures      each Monday: which teams play, on which pitch, and when
 *   Waiting list  everyone who asked to be told when a place comes up
 *   Payments      every payment, through Stripe; check one, refund one
 *   Settings      when places open, the price, places, squad sizes, who is told
 *
 * Nothing here holds a second copy of a setting. When places open, the
 * price, the places and the squad sizes are fields on the 5-a-side block on
 * the eastwoodfc.com/5-a-side page, and Settings writes them back onto that
 * block, so the page and the panel always agree. Who is told about a
 * sign-up is the same setting as Settings -> Eastwood FWP -> Who gets told.
 *
 * @package eastwood-fwp
 */
defined( 'ABSPATH' ) || exit;

/** Who may open the panel. The same as before: anyone who can edit posts. */
function ew_fp_cap() {
	return 'edit_posts';
}

function ew_fp_url( $args = array() ) {
	return add_query_arg( $args, admin_url( 'admin.php?page=ew-fives' ) );
}

/** The 5-a-side page: eastwoodfc.com/5-a-side, or the first page holding the block. */
function ew_fp_page() {
	$p = get_page_by_path( '5-a-side' );
	if ( $p && function_exists( 'ew_fives_block_on' ) && ew_fives_block_on( $p ) ) {
		return $p;
	}
	foreach ( get_pages( array( 'post_status' => 'publish,draft,private' ) ) as $p ) {
		if ( ew_fives_block_on( $p ) ) {
			return $p;
		}
	}
	return null;
}

/** The block's fields as the page has them now. */
function ew_fp_settings() {
	$p = ew_fp_page();
	$a = $p ? ew_fives_block_on( $p ) : null;
	return $a ? $a : ew_fives_defaults();
}

/**
 * Write some fields back onto the 5-a-side block on the page.
 * Every other field, and everything else on the page, is left as it is.
 *
 * @return true|string True, or what went wrong.
 */
function ew_fp_write_block( $changes ) {
	$post = ew_fp_page();
	if ( ! $post ) {
		return 'There is no page with the 5-a-side block on it.';
	}
	if ( ! function_exists( 'ew_blocks_read' ) ) {
		return 'The page tools are missing.';
	}
	foreach ( $changes as $k => $v ) {
		if ( false !== strpos( (string) $v, '[' ) || false !== strpos( (string) $v, ']' ) ) {
			return 'Square brackets cannot go in a setting.';
		}
	}
	$doc  = ew_blocks_read( $post );
	$done = false;
	ew_blocks_walk( $doc, function ( &$node ) use ( $changes, &$done ) {
		if ( $done ) {
			return;
		}
		$sc = (string) ( $node['settings']['shortcode'] ?? '' );
		if ( 0 !== strpos( ltrim( $sc ), '[eastwood_fives' ) ) {
			return;
		}
		$parsed = ew_blocks_parse( $sc );
		if ( ! $parsed ) {
			return;
		}
		$fields = (array) $parsed['fields'];
		foreach ( $changes as $k => $v ) {
			$fields[ $k ] = (string) $v;
		}
		$node['settings']['shortcode'] = ew_blocks_build( $parsed['block'], $fields, $parsed['lines'] );
		$done                          = true;
	} );
	if ( ! $done ) {
		return 'The 5-a-side block is not laid out in the page builder on ' . get_permalink( $post ) . '.';
	}
	ew_blocks_write( $post, $doc );
	return true;
}

/* --- Reading the league ------------------------------------------------ */

function ew_fp_status_words() {
	return array(
		'registered' => 'Registered',
		'place'      => 'Place secured',
		'out'        => 'No place (refunded)',
		'waiting'    => 'Waiting list',
	);
}

/** One team, read once: everything the panel shows about it. */
function ew_fp_team( $cap ) {
	$code    = (string) get_post_meta( $cap, '_ewt_team_code', true );
	$members = array_merge( array( (int) $cap ), array_map( 'intval', ew_fives_players( $code ) ) );
	$paid    = 0;
	$money   = 0;
	$pending = 0;
	foreach ( $members as $m ) {
		if ( function_exists( 'ew_fives_covered' ) && ew_fives_covered( $m ) ) {
			$paid++;
		}
		foreach ( ew_fp_payments_of( $m ) as $p ) {
			if ( 'paid' === ( $p['status'] ?? '' ) ) {
				$money += (int) $p['amount'];
			}
			if ( 'pending' === ( $p['status'] ?? '' ) ) {
				$pending++;
			}
		}
	}
	$list = (string) get_post_meta( $cap, '_ewt_fives_list', true );
	return array(
		'id'      => (int) $cap,
		'name'    => (string) get_post_meta( $cap, '_ewt_team', true ),
		'code'    => strtoupper( $code ),
		'list'    => '' === $list ? 'registered' : $list,
		'captain' => (string) get_post_meta( $cap, '_ewt_name', true ),
		'email'   => (string) get_post_meta( $cap, '_ewt_email', true ),
		'phone'   => (string) get_post_meta( $cap, '_ewt_phone', true ),
		'members' => $members,
		'count'   => count( $members ),
		'paid'    => $paid,
		'money'   => $money,
		'pending' => $pending,
		'entered' => get_post_time( 'U', true, $cap ),
		'placed'  => (int) get_post_meta( $cap, '_ewt_fives_placed_at', true ),
	);
}

function ew_fp_teams() {
	return array_map( 'ew_fp_team', ew_fives_captains() );
}

function ew_fp_payments_of( $id ) {
	$p = get_post_meta( $id, '_ewt_fives_payments', true );
	return is_array( $p ) ? $p : array();
}

/** Every payment anyone has started, newest first, with who made it. */
function ew_fp_all_payments() {
	$out = array();
	foreach ( ew_fives_captains() as $cap ) {
		$team = (string) get_post_meta( $cap, '_ewt_team', true );
		$code = (string) get_post_meta( $cap, '_ewt_team_code', true );
		foreach ( array_merge( array( (int) $cap ), array_map( 'intval', ew_fives_players( $code ) ) ) as $m ) {
			foreach ( ew_fp_payments_of( $m ) as $k => $p ) {
				$out[] = array_merge( $p, array( 'who' => (int) $m, 'key' => $k, 'team' => $team, 'cap' => (int) $cap ) );
			}
		}
	}
	usort( $out, function ( $a, $b ) {
		return (int) ( $b['at'] ?? 0 ) - (int) ( $a['at'] ?? 0 );
	} );
	return $out;
}

/** Everyone who asked to be told when a place comes up, first come first. */
function ew_fp_waiting() {
	$ids = get_posts( array(
		'post_type'   => 'ewt_booking',
		'post_status' => 'any',
		'numberposts' => -1,
		'fields'      => 'ids',
		'orderby'     => 'date',
		'order'       => 'ASC',
		'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery
			'relation' => 'OR',
			array( 'key' => '_ewt_fives_wait', 'value' => 'waiting' ),
			array( 'key' => '_ewt_fives_list', 'value' => 'waiting' ),
		),
	) );
	return array_map( 'intval', $ids );
}

function ew_fp_money( $pence ) {
	return '£' . number_format( (int) $pence / 100, 2 );
}

function ew_fp_when( $ts ) {
	return $ts ? wp_date( 'D j M, H:i', (int) $ts ) : '';
}

/* --- The page ------------------------------------------------------------ */

function ew_fives_panel() {
	if ( ! current_user_can( ew_fp_cap() ) ) {
		return;
	}
	$tab  = sanitize_key( (string) ( $_GET['tab'] ?? 'overview' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$team = (int) ( $_GET['team'] ?? 0 ); // phpcs:ignore WordPress.Security.NonceVerification
	$tabs = array(
		'overview' => 'Overview',
		'teams'    => 'Teams',
		'fixtures' => 'Fixtures',
		'waiting'  => 'Waiting list',
		'payments' => 'Payments',
		'settings' => 'Settings',
	);
	if ( $team ) {
		$tab = 'teams';
	}
	echo '<div class="wrap ewfp"><h1>5-a-side</h1>';
	ew_fp_notice();
	echo '<nav class="nav-tab-wrapper">';
	foreach ( $tabs as $k => $label ) {
		echo '<a class="nav-tab' . ( $k === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( ew_fp_url( array( 'tab' => $k ) ) ) . '">' . esc_html( $label ) . '</a>';
	}
	echo '</nav>';
	if ( $team ) {
		ew_fp_team_page( $team );
	} elseif ( isset( $tabs[ $tab ] ) ) {
		call_user_func( 'ew_fp_tab_' . $tab );
	}
	echo '</div>';
	echo '<style>
.ewfp .ewfp-tiles{display:grid;grid-template-columns:repeat(auto-fill,minmax(190px,1fr));gap:12px;margin:18px 0 26px;max-width:1100px}
.ewfp .ewfp-tile{background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:16px 18px}
.ewfp .ewfp-tile b{display:block;font-size:28px;line-height:1.1;margin-bottom:4px}
.ewfp .ewfp-tile span{color:#50575e}
.ewfp .ewfp-sub{display:flex;gap:6px;flex-wrap:wrap;margin:14px 0}
.ewfp .ewfp-pill{display:inline-block;padding:2px 9px;border-radius:20px;background:#f0f0f1;font-size:12px}
.ewfp .ewfp-pill.on{background:#1d2327;color:#fff}
.ewfp .ewfp-st-place{color:#00703c;font-weight:600}
.ewfp .ewfp-st-out{color:#b32d2e}
.ewfp table.widefat td{vertical-align:middle}
.ewfp .ewfp-form th{width:230px}
.ewfp .ewfp-muted{color:#646970}
.ewfp .ewfp-inline{display:inline}
.ewfp .ewfp-danger{color:#b32d2e!important;border-color:#b32d2e!important}
</style>';
}

function ew_fp_notice() {
	$m = (string) ( $_GET['ewfp'] ?? '' ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( '' === $m ) {
		return;
	}
	$msg = get_transient( 'ewfp_msg_' . get_current_user_id() );
	delete_transient( 'ewfp_msg_' . get_current_user_id() );
	if ( $msg ) {
		echo '<div class="notice notice-' . ( 'err' === $m ? 'error' : 'success' ) . ' is-dismissible"><p>' . esc_html( $msg ) . '</p></div>';
	}
}

/* Overview */
function ew_fp_tab_overview() {
	$a      = ew_fp_settings();
	$teams  = ew_fp_teams();
	$places = max( 1, (int) $a['places'] );
	$min    = max( 1, (int) $a['min'] );
	$placed = 0;
	$players = 0;
	$paidp  = 0;
	$money  = 0;
	$ready  = 0;
	foreach ( $teams as $t ) {
		$placed  += 'place' === $t['list'] ? 1 : 0;
		$players += $t['count'];
		$paidp   += $t['paid'];
		$money   += $t['money'];
		$ready   += ( 'registered' === $t['list'] && $t['count'] >= $min ) ? 1 : 0;
	}
	$opens = ew_fives_opens_ms( $a['opens'] );
	if ( ! $opens ) {
		$when = 'Not set';
	} elseif ( $opens / 1000 > time() ) {
		$when = wp_date( 'D j M, H:i', (int) ( $opens / 1000 ) );
	} else {
		$when = 'Open now';
	}
	$tiles = array(
		array( $placed . ' / ' . $places, 'Places taken' ),
		array( count( $teams ), 'Teams registered' ),
		array( $ready, 'Teams with ' . $min . '+ players, not yet secured' ),
		array( $players, 'Players registered' ),
		array( $paidp, 'Players paid for' ),
		array( ew_fp_money( $money ), 'Taken' ),
		array( count( ew_fp_waiting() ), 'On the waiting list' ),
		array( $when, 'Places open' ),
	);
	echo '<div class="ewfp-tiles">';
	foreach ( $tiles as $t ) {
		echo '<div class="ewfp-tile"><b>' . esc_html( (string) $t[0] ) . '</b><span>' . esc_html( $t[1] ) . '</span></div>';
	}
	echo '</div>';

	// Things somebody should look at. Only what the records say, nothing guessed.
	$rows = array();
	foreach ( $teams as $t ) {
		if ( 'registered' === $t['list'] && $t['count'] < $min ) {
			$rows[] = array( $t, $t['count'] . ' of ' . $min . ' players so far' );
		}
	}
	foreach ( ew_fp_all_payments() as $p ) {
		if ( ! empty( $p['refund_error'] ) ) {
			$rows[] = array( ew_fp_team( $p['cap'] ), 'A refund failed: ' . $p['refund_error'] );
		} elseif ( 'pending' === ( $p['status'] ?? '' ) && (int) ( $p['at'] ?? 0 ) < time() - HOUR_IN_SECONDS && (int) ( $p['at'] ?? 0 ) > time() - 2 * DAY_IN_SECONDS ) {
			$rows[] = array( ew_fp_team( $p['cap'] ), get_post_meta( $p['who'], '_ewt_name', true ) . ' started paying over an hour ago and has not finished' );
		}
	}
	echo '<h2>Needs looking at</h2>';
	if ( ! $rows ) {
		echo '<p class="ewfp-muted">Nothing right now.</p>';
		return;
	}
	echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>Team</th><th>What</th></tr></thead><tbody>';
	foreach ( $rows as $r ) {
		echo '<tr><td><a href="' . esc_url( ew_fp_url( array( 'team' => $r[0]['id'] ) ) ) . '"><strong>' . esc_html( $r[0]['name'] ) . '</strong></a></td><td>' . esc_html( $r[1] ) . '</td></tr>';
	}
	echo '</tbody></table>';
}

/* Teams */
function ew_fp_tab_teams() {
	$words = ew_fp_status_words();
	$only  = sanitize_key( (string) ( $_GET['show'] ?? '' ) ); // phpcs:ignore WordPress.Security.NonceVerification
	$teams = ew_fp_teams();
	$count = array();
	foreach ( $teams as $t ) {
		$count[ $t['list'] ] = ( $count[ $t['list'] ] ?? 0 ) + 1;
	}
	echo '<div class="ewfp-sub">';
	echo '<a class="ewfp-pill' . ( '' === $only ? ' on' : '' ) . '" href="' . esc_url( ew_fp_url( array( 'tab' => 'teams' ) ) ) . '">All ' . count( $teams ) . '</a>';
	foreach ( $words as $k => $w ) {
		echo '<a class="ewfp-pill' . ( $k === $only ? ' on' : '' ) . '" href="' . esc_url( ew_fp_url( array( 'tab' => 'teams', 'show' => $k ) ) ) . '">' . esc_html( $w . ' ' . ( $count[ $k ] ?? 0 ) ) . '</a>';
	}
	echo ' <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=ewfp_csv' ), 'ewfp_csv' ) ) . '">Download spreadsheet</a>';
	echo '</div>';
	echo '<table class="widefat striped"><thead><tr><th>#</th><th>Team</th><th>Code</th><th>Status</th><th>Started by</th><th>Mobile</th><th>Players</th><th>Paid for</th><th>Taken</th><th>Entered</th></tr></thead><tbody>';
	$n = 0;
	foreach ( $teams as $t ) {
		if ( '' !== $only && $only !== $t['list'] ) {
			continue;
		}
		$n++;
		echo '<tr><td>' . (int) $n . '</td>';
		echo '<td><a href="' . esc_url( ew_fp_url( array( 'team' => $t['id'] ) ) ) . '"><strong>' . esc_html( $t['name'] ) . '</strong></a></td>';
		echo '<td><code>' . esc_html( $t['code'] ) . '</code></td>';
		echo '<td class="ewfp-st-' . esc_attr( $t['list'] ) . '">' . esc_html( $words[ $t['list'] ] ?? $t['list'] ) . '</td>';
		echo '<td>' . esc_html( $t['captain'] ) . '<br><span class="ewfp-muted">' . esc_html( $t['email'] ) . '</span></td>';
		echo '<td>' . esc_html( $t['phone'] ) . '</td>';
		echo '<td>' . (int) $t['count'] . '</td>';
		echo '<td>' . (int) $t['paid'] . ( $t['pending'] ? ' <span class="ewfp-muted">(' . (int) $t['pending'] . ' paying)</span>' : '' ) . '</td>';
		echo '<td>' . esc_html( ew_fp_money( $t['money'] ) ) . '</td>';
		echo '<td>' . esc_html( ew_fp_when( $t['entered'] ) ) . '</td></tr>';
	}
	if ( ! $n ) {
		echo '<tr><td colspan="10">No teams here yet.</td></tr>';
	}
	echo '</tbody></table>';
}

/* One team */
function ew_fp_team_page( $cap ) {
	if ( 'captain' !== get_post_meta( $cap, '_ewt_fives_role', true ) || 'fives' !== get_post_meta( $cap, '_ewt_status', true ) ) {
		echo '<p>That team is not there any more. <a href="' . esc_url( ew_fp_url( array( 'tab' => 'teams' ) ) ) . '">Back to teams</a></p>';
		return;
	}
	$t     = ew_fp_team( $cap );
	$words = ew_fp_status_words();
	echo '<p><a href="' . esc_url( ew_fp_url( array( 'tab' => 'teams' ) ) ) . '">← All teams</a></p>';
	echo '<h2 style="font-size:22px;margin:6px 0 4px">' . esc_html( $t['name'] ) . '</h2>';
	echo '<p class="ewfp-muted">' . esc_html( ( $words[ $t['list'] ] ?? $t['list'] ) . ' · code ' . $t['code'] . ' · ' . $t['count'] . ' players · ' . $t['paid'] . ' paid for · entered ' . ew_fp_when( $t['entered'] ) . ( $t['placed'] ? ' · secured ' . ew_fp_when( $t['placed'] ) : '' ) ) . '</p>';
	echo '<p>Invite link: <code>' . esc_html( ew_fives_link( $cap ) ) . '</code></p>';

	// Rename.
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:14px 0 22px">';
	wp_nonce_field( 'ewfp_team_' . $cap );
	echo '<input type="hidden" name="action" value="ewfp_rename"><input type="hidden" name="team" value="' . (int) $cap . '">';
	echo '<input type="text" name="name" value="' . esc_attr( $t['name'] ) . '" class="regular-text"> <button class="button">Rename team</button></form>';

	echo '<table class="widefat striped"><thead><tr><th>Player</th><th>Email</th><th>Mobile</th><th>Role</th><th>Paid for</th><th>Joined</th><th></th></tr></thead><tbody>';
	foreach ( $t['members'] as $m ) {
		$role    = 'captain' === get_post_meta( $m, '_ewt_fives_role', true ) ? 'Started the team' : 'Player';
		$covered = function_exists( 'ew_fives_covered' ) ? ew_fives_covered( $m ) : false;
		$by      = (int) get_post_meta( $m, '_ewt_fives_covered_by', true );
		$paidtxt = $covered ? ( $by && $by !== $m ? 'Yes, by ' . get_post_meta( $by, '_ewt_name', true ) : 'Yes' ) : 'No';
		$form    = 'ewfp_p' . (int) $m;
		echo '<tr>';
		echo '<td><input form="' . esc_attr( $form ) . '" type="text" name="name" value="' . esc_attr( (string) get_post_meta( $m, '_ewt_name', true ) ) . '"></td>';
		echo '<td><input form="' . esc_attr( $form ) . '" type="email" name="email" value="' . esc_attr( (string) get_post_meta( $m, '_ewt_email', true ) ) . '" style="width:230px"></td>';
		echo '<td><input form="' . esc_attr( $form ) . '" type="tel" name="phone" value="' . esc_attr( (string) get_post_meta( $m, '_ewt_phone', true ) ) . '"></td>';
		echo '<td>' . esc_html( $role ) . '</td><td>' . esc_html( $paidtxt ) . '</td>';
		echo '<td>' . esc_html( ew_fp_when( get_post_time( 'U', true, $m ) ) ) . '</td><td style="white-space:nowrap">';
		echo '<form id="' . esc_attr( $form ) . '" class="ewfp-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( 'ewfp_team_' . $cap );
		echo '<input type="hidden" name="action" value="ewfp_player"><input type="hidden" name="team" value="' . (int) $cap . '"><input type="hidden" name="player" value="' . (int) $m . '"><button class="button">Save</button></form> ';
		if ( 'Player' === $role ) {
			echo '<form class="ewfp-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Take this player out of the team?\')">';
			wp_nonce_field( 'ewfp_team_' . $cap );
			echo '<input type="hidden" name="action" value="ewfp_remove_player"><input type="hidden" name="team" value="' . (int) $cap . '"><input type="hidden" name="player" value="' . (int) $m . '"><button class="button ewfp-danger">Take out</button></form>';
		}
		echo '</td></tr>';
	}
	echo '</tbody></table>';

	// Payments for this team.
	$pays = array_filter( ew_fp_all_payments(), function ( $p ) use ( $cap ) {
		return (int) $p['cap'] === (int) $cap;
	} );
	echo '<h3 style="margin-top:28px">Payments</h3>';
	ew_fp_payments_table( $pays );

	echo '<h3 style="margin-top:28px">Remove the team</h3>';
	echo '<p class="ewfp-muted">Takes the team and its players off the league. A team with any money paid has to be refunded first, on Payments.</p>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Remove ' . esc_js( $t['name'] ) . ' and its players from the league?\')">';
	wp_nonce_field( 'ewfp_team_' . $cap );
	echo '<input type="hidden" name="action" value="ewfp_remove_team"><input type="hidden" name="team" value="' . (int) $cap . '"><button class="button ewfp-danger">Remove team</button></form>';
}

/* Waiting list */
function ew_fp_tab_waiting() {
	$ids = ew_fp_waiting();
	echo '<p class="ewfp-muted">In the order they joined the list.</p>';
	echo '<table class="widefat striped"><thead><tr><th>#</th><th>Name</th><th>Email</th><th>Mobile</th><th>Team</th><th>Players in the team</th><th>Joined the list</th></tr></thead><tbody>';
	$n = 0;
	foreach ( $ids as $id ) {
		$n++;
		$code = (string) get_post_meta( $id, '_ewt_team_code', true );
		$cap  = $code ? ew_fives_team( $code ) : 0;
		echo '<tr><td>' . (int) $n . '</td>';
		echo '<td>' . esc_html( (string) get_post_meta( $id, '_ewt_name', true ) ) . '</td>';
		echo '<td>' . esc_html( (string) get_post_meta( $id, '_ewt_email', true ) ) . '</td>';
		echo '<td>' . esc_html( (string) get_post_meta( $id, '_ewt_phone', true ) ) . '</td>';
		echo '<td>' . ( $cap ? '<a href="' . esc_url( ew_fp_url( array( 'team' => $cap ) ) ) . '">' . esc_html( (string) get_post_meta( $cap, '_ewt_team', true ) ) . '</a>' : '<span class="ewfp-muted">No team</span>' ) . '</td>';
		echo '<td>' . ( $cap ? (int) ( 1 + count( ew_fives_players( $code ) ) ) : '' ) . '</td>';
		echo '<td>' . esc_html( ew_fp_when( get_post_time( 'U', true, $id ) ) ) . '</td></tr>';
	}
	if ( ! $n ) {
		echo '<tr><td colspan="7">Nobody on the waiting list yet.</td></tr>';
	}
	echo '</tbody></table>';
}

/* Payments */
function ew_fp_tab_payments() {
	if ( function_exists( 'ew_fives_admin_square' ) ) {
		ew_fives_admin_square();
	}
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin:10px 0 18px">';
	wp_nonce_field( 'ewfp_sweep' );
	echo '<input type="hidden" name="action" value="ewfp_sweep"><button class="button">Check unfinished payments with Stripe now</button> <span class="ewfp-muted">This also runs by itself every five minutes.</span></form>';
	ew_fp_payments_table( ew_fp_all_payments() );
}

function ew_fp_payments_table( $pays ) {
	$st = array( 'pending' => 'Not finished', 'paid' => 'Paid', 'refunded' => 'Refunded' );
	echo '<table class="widefat striped"><thead><tr><th>Started</th><th>Paid by</th><th>Team</th><th>For</th><th>Amount</th><th>Status</th><th>Stripe</th><th></th></tr></thead><tbody>';
	$any = false;
	foreach ( $pays as $p ) {
		$any   = true;
		$for   = array();
		foreach ( (array) ( $p['covers'] ?? array() ) as $c ) {
			$for[] = (string) get_post_meta( (int) $c, '_ewt_name', true );
		}
		$state = $st[ $p['status'] ?? '' ] ?? (string) ( $p['status'] ?? '' );
		if ( ! empty( $p['part_refunded'] ) ) {
			$state .= ' (' . ew_fp_money( $p['part_refunded'] ) . ' back: already paid for)';
		}
		if ( ! empty( $p['refund_error'] ) ) {
			$state .= ' · refund failed: ' . $p['refund_error'];
		}
		echo '<tr><td>' . esc_html( ew_fp_when( $p['at'] ?? 0 ) ) . '</td>';
		echo '<td>' . esc_html( (string) get_post_meta( $p['who'], '_ewt_name', true ) ) . '</td>';
		echo '<td><a href="' . esc_url( ew_fp_url( array( 'team' => $p['cap'] ) ) ) . '">' . esc_html( $p['team'] ) . '</a></td>';
		echo '<td>' . esc_html( implode( ', ', $for ) ) . '</td>';
		echo '<td>' . esc_html( ew_fp_money( $p['amount'] ?? 0 ) ) . '</td>';
		echo '<td>' . esc_html( $state ) . '</td>';
		echo '<td><code style="font-size:11px">' . esc_html( (string) ( $p['payment'] ?? ( $p['session'] ?? ( $p['order'] ?? '' ) ) ) ) . '</code></td><td>';
		if ( 'paid' === ( $p['status'] ?? '' ) && ! empty( $p['payment'] ) ) {
			echo '<form class="ewfp-inline" method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" onsubmit="return confirm(\'Refund ' . esc_js( ew_fp_money( $p['amount'] ?? 0 ) ) . ' to ' . esc_js( (string) get_post_meta( $p['who'], '_ewt_name', true ) ) . ' ? This cannot be undone.\')">';
			wp_nonce_field( 'ewfp_refund_' . $p['who'] );
			echo '<input type="hidden" name="action" value="ewfp_refund"><input type="hidden" name="who" value="' . (int) $p['who'] . '"><input type="hidden" name="key" value="' . esc_attr( (string) $p['key'] ) . '"><button class="button ewfp-danger">Refund</button></form>';
		}
		echo '</td></tr>';
	}
	if ( ! $any ) {
		echo '<tr><td colspan="8">No payments yet.</td></tr>';
	}
	echo '</tbody></table>';
}

/* Settings */
function ew_fp_tab_settings() {
	$a    = ew_fp_settings();
	$page = ew_fp_page();
	$ms   = ew_fives_opens_ms( $a['opens'] );
	$val  = $ms ? wp_date( 'Y-m-d\TH:i', (int) ( $ms / 1000 ) ) : '';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="ewfp-form">';
	wp_nonce_field( 'ewfp_settings' );
	echo '<input type="hidden" name="action" value="ewfp_settings">';
	echo '<table class="form-table" role="presentation"><tbody>';
	echo '<tr><th><label for="ewfpOpens">Places open</label></th><td><input id="ewfpOpens" type="datetime-local" name="opens" value="' . esc_attr( $val ) . '"> <p class="description">The countdown on the page runs to this, and paying opens at it. Leave empty to keep places closed.</p></td></tr>';
	echo '<tr><th><label for="ewfpPrice">Price per player, each game (£)</label></th><td><input id="ewfpPrice" type="number" min="0" step="0.5" name="price" value="' . esc_attr( (string) $a['price'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th><label for="ewfpPlaces">Team places</label></th><td><input id="ewfpPlaces" type="number" min="1" name="places" value="' . esc_attr( (string) $a['places'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th><label for="ewfpMin">Players needed to claim a place</label></th><td><input id="ewfpMin" type="number" min="1" name="min" value="' . esc_attr( (string) $a['min'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th><label for="ewfpMax">Most players in a squad</label></th><td><input id="ewfpMax" type="number" min="1" name="max" value="' . esc_attr( (string) $a['max'] ) . '" class="small-text"></td></tr>';
	echo '<tr><th><label for="ewfpSlots">Kick-offs</label></th><td><input id="ewfpSlots" type="text" name="slots" value="' . esc_attr( implode( ', ', ew_ff_slots() ) ) . '" class="regular-text"><p class="description">Separate with commas. The screens at the ground use these times too.</p></td></tr>';
	echo '<tr><th><label for="ewfpPitches">Pitches</label></th><td><input id="ewfpPitches" type="number" min="1" max="8" name="pitches" value="' . (int) ew_ff_pitches() . '" class="small-text"></td></tr>';
	echo '<tr><th><label for="ewfpTo">Sign-up emails go to</label></th><td><input id="ewfpTo" type="text" name="notify" value="' . esc_attr( (string) get_option( 'ew_notify_to_fives', '' ) ) . '" class="regular-text"><p class="description">An email for every team entered and every player who joins. More than one address: separate with commas.</p></td></tr>';
	echo '</tbody></table>';
	echo '<p class="ewfp-muted">Places open, the price, places and squad sizes are fields on the 5-a-side block' . ( $page ? ' on <a href="' . esc_url( get_permalink( $page ) ) . '" target="_blank">' . esc_html( wp_parse_url( get_permalink( $page ), PHP_URL_PATH ) ) . '</a>' : '' ) . ', so changing them here changes the page too.</p>';
	submit_button( 'Save changes' );
	echo '</form>';
	echo '<h2>Who can open this panel</h2><p>Anyone with a website login who can edit posts. People with that login now:</p><ul style="list-style:disc;margin-left:20px">';
	foreach ( get_users( array( 'capability' => ew_fp_cap(), 'fields' => array( 'display_name', 'user_email' ) ) ) as $u ) {
		echo '<li>' . esc_html( $u->display_name . ' (' . $u->user_email . ')' ) . '</li>';
	}
	echo '</ul>';
}

/* --- Actions ------------------------------------------------------------- */

function ew_fp_done( $msg, $args = array(), $ok = true ) {
	set_transient( 'ewfp_msg_' . get_current_user_id(), $msg, 120 );
	wp_safe_redirect( ew_fp_url( array_merge( $args, array( 'ewfp' => $ok ? 'ok' : 'err' ) ) ) );
	exit;
}

function ew_fp_guard( $nonce ) {
	if ( ! current_user_can( ew_fp_cap() ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( $nonce );
}

add_action( 'admin_post_ewfp_settings', function () {
	ew_fp_guard( 'ewfp_settings' );
	$opens = trim( str_replace( 'T', ' ', sanitize_text_field( wp_unslash( (string) ( $_POST['opens'] ?? '' ) ) ) ) );
	$set   = array(
		'opens'  => $opens,
		'price'  => (string) max( 0, (float) ( $_POST['price'] ?? 0 ) ),
		'places' => (string) max( 1, (int) ( $_POST['places'] ?? 1 ) ),
		'min'    => (string) max( 1, (int) ( $_POST['min'] ?? 1 ) ),
		'max'    => (string) max( 1, (int) ( $_POST['max'] ?? 1 ) ),
	);
	if ( (int) $set['max'] < (int) $set['min'] ) {
		ew_fp_done( 'The most players in a squad cannot be fewer than the players needed to claim a place.', array( 'tab' => 'settings' ), false );
	}
	$slots = ew_ff_parse_slots( sanitize_text_field( wp_unslash( (string) ( $_POST['slots'] ?? '' ) ) ) );
	if ( ! $slots ) {
		ew_fp_done( 'Kick-offs need at least one time, like 7:00.', array( 'tab' => 'settings' ), false );
	}
	$r = ew_fp_write_block( $set );
	if ( true !== $r ) {
		ew_fp_done( $r, array( 'tab' => 'settings' ), false );
	}
	update_option( 'ew_fives_slots', implode( ', ', $slots ) );
	update_option( 'ew_fives_pitches', max( 1, min( 8, (int) ( $_POST['pitches'] ?? 4 ) ) ) );
	$to = function_exists( 'ew_notify_parse' ) ? ew_notify_parse( wp_unslash( (string) ( $_POST['notify'] ?? '' ) ) ) : array();
	update_option( 'ew_notify_to_fives', implode( ', ', $to ) );
	ew_fp_done( 'Saved. The page shows the new settings once its cache is cleared (CDN Cache → Purge Everything).', array( 'tab' => 'settings' ) );
} );

add_action( 'admin_post_ewfp_rename', function () {
	$cap = (int) ( $_POST['team'] ?? 0 );
	ew_fp_guard( 'ewfp_team_' . $cap );
	$name = trim( sanitize_text_field( wp_unslash( (string) ( $_POST['name'] ?? '' ) ) ) );
	if ( '' === $name ) {
		ew_fp_done( 'A team needs a name.', array( 'team' => $cap ), false );
	}
	$code = (string) get_post_meta( $cap, '_ewt_team_code', true );
	foreach ( array_merge( array( $cap ), ew_fives_players( $code ) ) as $m ) {
		update_post_meta( $m, '_ewt_team', $name );
		update_post_meta( $m, '_ewt_lines', $name );
	}
	update_post_meta( $cap, '_ewt_fives_named', '1' );
	ew_fp_done( 'Team renamed.', array( 'team' => $cap ) );
} );

add_action( 'admin_post_ewfp_player', function () {
	$cap = (int) ( $_POST['team'] ?? 0 );
	$pid = (int) ( $_POST['player'] ?? 0 );
	ew_fp_guard( 'ewfp_team_' . $cap );
	$name  = trim( sanitize_text_field( wp_unslash( (string) ( $_POST['name'] ?? '' ) ) ) );
	$email = sanitize_email( wp_unslash( (string) ( $_POST['email'] ?? '' ) ) );
	$phone = trim( sanitize_text_field( wp_unslash( (string) ( $_POST['phone'] ?? '' ) ) ) );
	if ( '' === $name || ! is_email( $email ) ) {
		ew_fp_done( 'A player needs a name and a proper email address.', array( 'team' => $cap ), false );
	}
	update_post_meta( $pid, '_ewt_name', $name );
	update_post_meta( $pid, '_ewt_email', $email );
	update_post_meta( $pid, '_ewt_phone', $phone );
	wp_update_post( array( 'ID' => $pid, 'post_title' => $name ) );
	ew_fp_done( 'Saved ' . $name . '.', array( 'team' => $cap ) );
} );

/** Anything paid by or for one player. */
function ew_fp_has_money( $id ) {
	if ( function_exists( 'ew_fives_covered' ) && ew_fives_covered( $id ) ) {
		return true;
	}
	foreach ( ew_fp_payments_of( $id ) as $p ) {
		if ( 'paid' === ( $p['status'] ?? '' ) ) {
			return true;
		}
	}
	return false;
}

/** Take one booking off the league. Kept, marked, never deleted. */
function ew_fp_take_off( $id ) {
	update_post_meta( $id, '_ewt_fives_removed', array(
		'role' => (string) get_post_meta( $id, '_ewt_fives_role', true ),
		'code' => (string) get_post_meta( $id, '_ewt_team_code', true ),
		'by'   => get_current_user_id(),
		'at'   => time(),
	) );
	update_post_meta( $id, '_ewt_fives_role', 'removed' );
	update_post_meta( $id, '_ewt_status', 'fives_removed' );
}

add_action( 'admin_post_ewfp_remove_player', function () {
	$cap = (int) ( $_POST['team'] ?? 0 );
	$pid = (int) ( $_POST['player'] ?? 0 );
	ew_fp_guard( 'ewfp_team_' . $cap );
	if ( 'player' !== get_post_meta( $pid, '_ewt_fives_role', true ) ) {
		ew_fp_done( 'That player is not in the team.', array( 'team' => $cap ), false );
	}
	if ( ew_fp_has_money( $pid ) ) {
		ew_fp_done( 'This player has been paid for. Refund them on Payments first.', array( 'team' => $cap ), false );
	}
	$name = (string) get_post_meta( $pid, '_ewt_name', true );
	ew_fp_take_off( $pid );
	ew_fp_done( $name . ' is out of the team.', array( 'team' => $cap ) );
} );

add_action( 'admin_post_ewfp_remove_team', function () {
	$cap = (int) ( $_POST['team'] ?? 0 );
	ew_fp_guard( 'ewfp_team_' . $cap );
	$code    = (string) get_post_meta( $cap, '_ewt_team_code', true );
	$members = array_merge( array( $cap ), ew_fives_players( $code ) );
	foreach ( $members as $m ) {
		if ( ew_fp_has_money( $m ) ) {
			ew_fp_done( 'Somebody in this team has paid. Refund them on Payments first.', array( 'team' => $cap ), false );
		}
	}
	$name = (string) get_post_meta( $cap, '_ewt_team', true );
	foreach ( $members as $m ) {
		ew_fp_take_off( $m );
	}
	ew_fp_done( $name . ' has been removed.', array( 'tab' => 'teams' ) );
} );

add_action( 'admin_post_ewfp_refund', function () {
	$who = (int) ( $_POST['who'] ?? 0 );
	$key = (string) ( $_POST['key'] ?? '' );
	ew_fp_guard( 'ewfp_refund_' . $who );
	$pays = ew_fp_payments_of( $who );
	$code = (string) get_post_meta( $who, '_ewt_team_code', true );
	$cap  = 'captain' === get_post_meta( $who, '_ewt_fives_role', true ) ? $who : ew_fives_team( $code );
	if ( ! isset( $pays[ $key ] ) || 'paid' !== ( $pays[ $key ]['status'] ?? '' ) || empty( $pays[ $key ]['payment'] ) ) {
		ew_fp_done( 'That payment cannot be refunded from here.', array( 'tab' => 'payments' ), false );
	}
	$p = $pays[ $key ];
	$r = ew_fives_refund( $p['payment'], (int) $p['amount'], 'ewf-admin-' . $p['payment'], 'Refunded by Eastwood FC' );
	if ( is_wp_error( $r ) ) {
		ew_fp_done( 'Stripe said: ' . $r->get_error_message(), array( 'tab' => 'payments' ), false );
	}
	$pays[ $key ]['status']      = 'refunded';
	$pays[ $key ]['refund']      = (string) $r;
	$pays[ $key ]['refunded_at'] = time();
	$pays[ $key ]['refunded_by'] = get_current_user_id();
	update_post_meta( $who, '_ewt_fives_payments', $pays );
	foreach ( (array) $p['covers'] as $c ) {
		if ( (int) get_post_meta( (int) $c, '_ewt_fives_covered_by', true ) === $who ) {
			delete_post_meta( (int) $c, '_ewt_fives_covered_by' );
		}
	}
	$note = '';
	if ( $cap && 'place' === get_post_meta( $cap, '_ewt_fives_list', true ) ) {
		$note = ' The team still has its place.';
	}
	ew_fp_done( ew_fp_money( $p['amount'] ) . ' refunded to ' . get_post_meta( $who, '_ewt_name', true ) . '.' . $note, array( 'tab' => 'payments' ) );
} );

add_action( 'admin_post_ewfp_sweep', function () {
	ew_fp_guard( 'ewfp_sweep' );
	if ( function_exists( 'ew_fives_sweep' ) ) {
		ew_fives_sweep();
	}
	ew_fp_done( 'Checked with Stripe.', array( 'tab' => 'payments' ) );
} );

/** Every team and player, as a spreadsheet. */
add_action( 'admin_post_ewfp_csv', function () {
	if ( ! current_user_can( ew_fp_cap() ) ) {
		wp_die( 'Not allowed.' );
	}
	check_admin_referer( 'ewfp_csv' );
	$words = ew_fp_status_words();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename=5-a-side-' . wp_date( 'Y-m-d' ) . '.csv' );
	$out = fopen( 'php://output', 'w' );
	fputcsv( $out, array( 'Team', 'Code', 'Status', 'Player', 'Role', 'Email', 'Mobile', 'Paid for', 'Joined' ) );
	foreach ( ew_fp_teams() as $t ) {
		foreach ( $t['members'] as $m ) {
			fputcsv( $out, array(
				$t['name'],
				$t['code'],
				$words[ $t['list'] ] ?? $t['list'],
				(string) get_post_meta( $m, '_ewt_name', true ),
				'captain' === get_post_meta( $m, '_ewt_fives_role', true ) ? 'Started the team' : 'Player',
				(string) get_post_meta( $m, '_ewt_email', true ),
				(string) get_post_meta( $m, '_ewt_phone', true ),
				( function_exists( 'ew_fives_covered' ) && ew_fives_covered( $m ) ) ? 'Yes' : 'No',
				wp_date( 'Y-m-d H:i', get_post_time( 'U', true, $m ) ),
			) );
		}
	}
	fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	exit;
} );

/* --- Sign-up emails to the club ------------------------------------------ */

/*
 * Every team entered and every player who joins is emailed to the 5-a-side
 * inbox, through the same "Who gets told" machinery as tickets and shirts.
 * The address starts as fives@eastwoodfc.com and is changed in Settings.
 */
add_action( 'init', function () {
	add_option( 'ew_notify_to_fives', 'fives@eastwoodfc.com' );
} );

/** The subject tag for a 5-a-side sign-up. */
function ew_fives_notify_tag( $id ) {
	if ( 'player' === get_post_meta( $id, '_ewt_fives_role', true ) ) {
		return '5-A-SIDE PLAYER JOINED';
	}
	if ( 'waiting' === get_post_meta( $id, '_ewt_fives_list', true ) || 'waiting' === get_post_meta( $id, '_ewt_fives_wait', true ) ) {
		return '5-A-SIDE WAITING LIST';
	}
	return '5-A-SIDE TEAM ENTERED';
}
