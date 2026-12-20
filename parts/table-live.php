<?php
/**
 * The league table as it stands, worked out once here so the fan app, the
 * website and the big screen at the ground all show the same table.
 *
 *   GET /wp-json/eastwood/v1/table-live
 *
 * The rules are the app's own (lib/liveTable.ts and lib/matchClock.ts, fixed
 * 21 Nov 2026), carried over line for line. The published table is not a
 * fixed starting point: the feed often takes a game in while it is still
 * being played, and sometimes not until hours after it ends. So for each club
 * its played count is checked against the games it had finished before
 * today; any of today's games it has not counted yet are added from the live
 * scores, and the ones it has are left as the table has them. Nothing is
 * counted twice and nothing drops out at full time.
 *
 * Scores and the table come through this site's own feed proxy, so club
 * corrections from the Fixtures screen apply here too.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'eastwood/v1', '/table-live', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => 'ew_table_live_rest',
	) );
} );

function ew_table_live_rest() {
	$table = ew_tl_feed( array( 'endpoint' => 'league-table' ) );
	$fx    = ew_tl_feed( array( 'endpoint' => 'fixtures-results', 'comp' => (string) EW_COMP ) );
	if ( null === $table ) {
		return new WP_Error( 'ew_table_unavailable', 'The league table could not be read.', array( 'status' => 502 ) );
	}
	$now   = time();
	$today = wp_date( 'Y-m-d', $now, new DateTimeZone( 'Europe/London' ) );
	$out   = ew_tl_build(
		ew_tl_rows( $table, (int) EW_TEAM ),
		ew_tl_games( null === $fx ? array() : $fx, $now ),
		$today,
		(int) EW_TEAM
	);
	$out['date'] = $today;
	$res = new WP_REST_Response( $out, 200 );
	$res->header( 'Cache-Control', 'public, max-age=20' );
	return $res;
}

/** One of this site's feed reads, through the same proxy the app uses. Null when it failed. */
function ew_tl_feed( $args ) {
	$req = new WP_REST_Request( 'GET', '/eastwood/v1/fwp' );
	foreach ( $args as $k => $v ) {
		$req->set_param( $k, $v );
	}
	$res = ew_fwp_proxy( $req );
	if ( is_wp_error( $res ) ) {
		return null;
	}
	$d = $res->get_data();
	return is_array( $d ) ? $d : null;
}

function ew_tl_rows( $data, $us ) {
	$teams = isset( $data['league-table']['teams'] ) && is_array( $data['league-table']['teams'] ) ? $data['league-table']['teams'] : array();
	$rows  = array();
	foreach ( $teams as $t ) {
		$a      = isset( $t['all-matches'] ) && is_array( $t['all-matches'] ) ? $t['all-matches'] : array();
		$rows[] = array(
			'position'       => (int) $t['position'],
			'teamId'         => (int) $t['id'],
			'team'           => (string) $t['name'],
			'played'         => (int) ( $a['played'] ?? 0 ),
			'won'            => (int) ( $a['won'] ?? 0 ),
			'drawn'          => (int) ( $a['drawn'] ?? 0 ),
			'lost'           => (int) ( $a['lost'] ?? 0 ),
			'goalDifference' => (int) ( $a['goal-difference'] ?? 0 ),
			'goalsFor'       => (int) ( $a['for'] ?? 0 ),
			'points'         => (int) ( $t['total-points'] ?? 0 ),
			'zone'           => (string) ( $t['zone'] ?? '' ),
			'isUs'           => (int) $t['id'] === $us,
		);
	}
	usort( $rows, function ( $x, $y ) { return $x['position'] - $y['position']; } );
	return $rows;
}

function ew_tl_games( $data, $now ) {
	$matches = isset( $data['fixtures-results']['matches'] ) && is_array( $data['fixtures-results']['matches'] ) ? $data['fixtures-results']['matches'] : array();
	$games   = array();
	foreach ( $matches as $m ) {
		$short  = (string) ( $m['status']['short'] ?? '' );
		$phase  = ew_tl_phase( (string) $m['date'], (string) ( $m['time'] ?? '' ), $short, $now );
		$up     = 'P' === $short || 'upcoming' === $phase;
		$minute = 'live' === $phase ? ( ew_tl_minute( $short ) ?? ew_tl_minute( (string) ( $m['status']['full'] ?? '' ) ) ) : null;
		$hs     = $m['home-team']['score'] ?? null;
		$as     = $m['away-team']['score'] ?? null;
		$games[] = array(
			'date'      => (string) $m['date'],
			'time'      => (string) ( $m['time'] ?? '' ),
			'homeId'    => (int) $m['home-team']['id'],
			'awayId'    => (int) $m['away-team']['id'],
			'homeScore' => $up || null === $hs ? null : (int) $hs,
			'awayScore' => $up || null === $as ? null : (int) $as,
			'phase'     => $phase,
			'minute'    => $minute,
		);
	}
	usort( $games, function ( $a, $b ) { return strcmp( $a['date'] . $a['time'], $b['date'] . $b['time'] ); } );
	return $games;
}

/** A minute the feed reports ("67'", "90+4'"), or null when it only has a time or a word. */
function ew_tl_minute( $status ) {
	if ( preg_match( "/(\\d{1,3})\\s*(?:\\+\\s*(\\d{1,2}))?\\s*'/", (string) $status, $m ) ) {
		return ! empty( $m[2] ) ? $m[1] . '+' . $m[2] . "'" : $m[1] . "'";
	}
	return null;
}

/**
 * live     in play: a minute or HT, or within two hours of kick-off with no FT yet
 * awaiting probably over but no FT yet: its score still counts
 * final    FT, or four hours after kick-off
 * off      abandoned or postponed: counts for nothing
 */
function ew_tl_phase( $date, $time, $status, $now ) {
	$s = trim( $status );
	if ( 'FT' === $s ) {
		return 'final';
	}
	if ( 'A' === $s || 'P' === $s ) {
		return 'off';
	}
	$h  = 0;
	$mi = 0;
	if ( preg_match( '/^(\d{1,2}):(\d{2})/', $time, $t ) ) {
		$h  = (int) $t[1];
		$mi = (int) $t[2];
	}
	try {
		$ko = new DateTimeImmutable( sprintf( '%s %02d:%02d', $date, $h, $mi ), new DateTimeZone( 'Europe/London' ) );
	} catch ( Exception $e ) {
		return 'final';
	}
	$since = $now - $ko->getTimestamp();
	if ( $since < 0 ) {
		return 'upcoming';
	}
	if ( $since >= 4 * 3600 ) {
		return 'final';
	}
	if ( 'HT' === $s || null !== ew_tl_minute( $s ) ) {
		return 'live';
	}
	return $since < 2 * 3600 ? 'live' : 'awaiting';
}

function ew_tl_apply( &$r, $scored, $conceded, $sign ) {
	$r['played']         += $sign;
	$r['goalsFor']       += $sign * $scored;
	$r['goalDifference'] += $sign * ( $scored - $conceded );
	if ( $scored > $conceded ) {
		$r['won']    += $sign;
		$r['points'] += $sign * 3;
	} elseif ( $scored === $conceded ) {
		$r['drawn']  += $sign;
		$r['points'] += $sign;
	} else {
		$r['lost'] += $sign;
	}
}

function ew_tl_order( $a, $b ) {
	return ( $b['points'] - $a['points'] ) ?: ( $b['goalDifference'] - $a['goalDifference'] ) ?: ( $b['goalsFor'] - $a['goalsFor'] ) ?: ( $a['base'] - $b['base'] );
}

/** The app's buildLiveTable, the same rules. */
function ew_tl_build( $table, $games, $today, $us ) {
	$counts = function ( $g ) {
		return null !== $g['homeScore'] && null !== $g['awayScore'] && 'off' !== $g['phase'] && 'upcoming' !== $g['phase'];
	};
	$todays = array_values( array_filter( $games, function ( $g ) use ( $today, $counts ) { return $g['date'] === $today && $counts( $g ); } ) );
	usort( $todays, function ( $a, $b ) { return strcmp( $a['time'], $b['time'] ); } );
	$provisional = false;
	foreach ( $games as $g ) {
		if ( $g['date'] === $today && ( 'live' === $g['phase'] || 'awaiting' === $g['phase'] ) ) {
			$provisional = true;
		}
	}
	if ( ! $todays && ! $provisional ) {
		return array(
			'rows'   => array_map( function ( $r ) { return $r + array( 'moved' => 0, 'playing' => false ); }, $table ),
			'live'   => false,
			'minute' => null,
		);
	}

	$before = array();
	foreach ( $games as $g ) {
		if ( $g['date'] >= $today || 'final' !== $g['phase'] || null === $g['homeScore'] || null === $g['awayScore'] ) {
			continue;
		}
		$before[ $g['homeId'] ] = ( $before[ $g['homeId'] ] ?? 0 ) + 1;
		$before[ $g['awayId'] ] = ( $before[ $g['awayId'] ] ?? 0 ) + 1;
	}

	$now   = array();
	$start = array();
	foreach ( $table as $r ) {
		$line                  = $r;
		$line['base']          = $r['position'];
		$now[ $r['teamId'] ]   = $line;
		$start[ $r['teamId'] ] = $line;
	}
	$added = 0;
	foreach ( $table as $r ) {
		$id      = $r['teamId'];
		$mine    = array_values( array_filter( $todays, function ( $g ) use ( $id ) { return $g['homeId'] === $id || $g['awayId'] === $id; } ) );
		$inTable = max( 0, min( count( $mine ), $r['played'] - ( $before[ $id ] ?? 0 ) ) );
		foreach ( $mine as $i => $g ) {
			$home = $g['homeId'] === $id;
			$f    = $home ? $g['homeScore'] : $g['awayScore'];
			$a    = $home ? $g['awayScore'] : $g['homeScore'];
			if ( $i < $inTable ) {
				ew_tl_apply( $start[ $id ], $f, $a, -1 );
			} else {
				ew_tl_apply( $now[ $id ], $f, $a, 1 );
				$added++;
			}
		}
	}

	$s = array_values( $start );
	usort( $s, 'ew_tl_order' );
	$startPos = array();
	foreach ( $s as $i => $r ) {
		$startPos[ $r['teamId'] ] = $i + 1;
	}
	if ( $added ) {
		$rows = array_values( $now );
		usort( $rows, 'ew_tl_order' );
	} else {
		$rows = array_map( function ( $r ) use ( $now ) { return $now[ $r['teamId'] ]; }, $table );
	}
	$playing = array();
	$minute  = null;
	$ours    = false;
	foreach ( $games as $g ) {
		if ( $g['date'] === $today && 'live' === $g['phase'] ) {
			$playing[ $g['homeId'] ] = true;
			$playing[ $g['awayId'] ] = true;
			if ( ! $ours && ( $g['homeId'] === $us || $g['awayId'] === $us ) ) {
				$ours   = true;
				$minute = $g['minute'];
			}
		}
	}

	$out = array();
	foreach ( $rows as $i => $r ) {
		unset( $r['base'] );
		$pos            = $i + 1;
		$was            = $startPos[ $r['teamId'] ] ?? $pos;
		$r['position']  = $pos;
		$r['moved']     = ! $provisional ? 0 : ( $pos < $was ? 1 : ( $pos > $was ? -1 : 0 ) );
		$r['playing']   = isset( $playing[ $r['teamId'] ] );
		$out[]          = $r;
	}
	return array( 'rows' => $out, 'live' => $provisional, 'minute' => $minute );
}
