<?php
/**
 * Cup runs, and removals that look after themselves once their date passes.
 *
 * Asked for by Ben, 15 Dec 2026: the round dates of every cup we are in are
 * fixed before the season starts, so the site should not wait to be told
 * what happens when we win.
 *
 * What it does, all of it visible and editable on the Fixtures screen:
 *
 * 1. Each cup has its round dates typed in once a season (FA Vase seeded
 *    for 2026-27 from the FA's published schedule).
 * 2. When the feed shows we won a round (score, then penalties; over two
 *    legs, the aggregate), the next round goes on the site on its date as
 *    "Opponent TBC", shown as an away game so nothing sells tickets for it,
 *    until the draw is typed in or the feed carries the real tie.
 * 3. Any league game of ours on the same day as a cup game of ours comes
 *    off the site. Nothing is stored for it: the moment the league gives
 *    that game a new date it shows again by itself.
 * 4. A game typed in by hand stops showing once the feed carries the same
 *    cup tie, so it never shows twice.
 * 5. A removal remembers the date it was made for. Once that date has
 *    passed: if the feed has a result, the game happened and the removal
 *    lifts; if the league has re-dated it, the removal lifts; if neither,
 *    the game did not happen and the removal is marked settled.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The FA Vase as the FA published it for 2026-27. */
function ew_cup_seed() {
	return array(
		array(
			'comp_id' => 30,
			'name'    => 'FA Vase',
			'rounds'  => array(
				array( 'name' => 'First Qualifying Round', 'date' => '2026-08-15' ),
				array( 'name' => 'Second Qualifying Round', 'date' => '2026-09-12' ),
				array( 'name' => 'First Round', 'date' => '2026-10-10' ),
				array( 'name' => 'Second Round', 'date' => '2026-10-31' ),
				array( 'name' => 'Third Round', 'date' => '2026-11-28' ),
				array( 'name' => 'Fourth Round', 'date' => '2027-01-09' ),
				array( 'name' => 'Fifth Round', 'date' => '2027-02-06' ),
				array( 'name' => 'Sixth Round', 'date' => '2027-03-06' ),
				array( 'name' => 'Semi-Final, first leg', 'date' => '2027-04-03', 'leg' => 1 ),
				array( 'name' => 'Semi-Final, second leg', 'date' => '2027-04-10', 'leg' => 2 ),
				array( 'name' => 'Final', 'date' => '2027-05-16', 'venue' => 'Wembley Stadium' ),
			),
		),
	);
}

/** Every cup we have round dates for. */
function ew_cup_runs() {
	$runs = get_option( 'ew_cup_runs', null );
	if ( null === $runs ) {
		$runs = ew_cup_seed();
		add_option( 'ew_cup_runs', $runs );
	}
	return (array) $runs;
}

function ew_cup_comp_ids() {
	$ids = array();
	foreach ( ew_cup_runs() as $c ) {
		$c = (array) $c;
		if ( ! empty( $c['comp_id'] ) ) {
			$ids[ (int) $c['comp_id'] ] = true;
		}
	}
	return $ids;
}

function ew_cup_ours( $m ) {
	return (int) ( $m['home-team']['id'] ?? 0 ) === (int) EW_TEAM
		|| (int) ( $m['away-team']['id'] ?? 0 ) === (int) EW_TEAM;
}

function ew_cup_days( $a, $b ) {
	$x = strtotime( (string) $a );
	$y = strtotime( (string) $b );
	return ( $x && $y ) ? abs( $x - $y ) / DAY_IN_SECONDS : 999;
}

/** Our goals and theirs in one game, and the penalties if there were any. */
function ew_cup_score( $m ) {
	$home = (int) ( $m['home-team']['id'] ?? 0 ) === (int) EW_TEAM;
	$us   = $home ? (array) ( $m['home-team'] ?? array() ) : (array) ( $m['away-team'] ?? array() );
	$them = $home ? (array) ( $m['away-team'] ?? array() ) : (array) ( $m['home-team'] ?? array() );
	return array(
		'us'      => (int) ( $us['score'] ?? 0 ),
		'them'    => (int) ( $them['score'] ?? 0 ),
		'pens_us' => isset( $us['penalties-score'] ) ? (int) $us['penalties-score'] : null,
		'pens_th' => isset( $them['penalties-score'] ) ? (int) $them['penalties-score'] : null,
	);
}

/** Which round of a cup a game belongs to: the round date nearest it, within four days. */
function ew_cup_round_of( $run, $date ) {
	$best = -1;
	$gap  = 5;
	foreach ( (array) ( $run['rounds'] ?? array() ) as $i => $r ) {
		$d = ew_cup_days( $r['date'] ?? '', $date );
		if ( $d < $gap ) {
			$gap  = $d;
			$best = $i;
		}
	}
	return $best;
}

/**
 * Where we stand in one cup.
 *
 * @return array state: none | playing | out | through | unknown, plus the
 *               last game, its round and the next round if there is one.
 */
function ew_cup_state( $run, $list ) {
	$cid   = (int) ( $run['comp_id'] ?? 0 );
	$games = array();
	foreach ( (array) $list as $m ) {
		if ( ew_cup_ours( $m ) && (int) ( $m['competition']['id'] ?? 0 ) === $cid && '' !== (string) ( $m['date'] ?? '' ) ) {
			$games[] = $m;
		}
	}
	if ( ! $games ) {
		return array( 'state' => 'none' );
	}
	usort( $games, function ( $a, $b ) {
		return strcmp( (string) $a['date'], (string) $b['date'] );
	} );
	$last   = end( $games );
	$rounds = array_values( (array) ( $run['rounds'] ?? array() ) );
	$r      = ew_cup_round_of( $run, $last['date'] );
	$out    = array( 'last' => $last, 'round' => $r );

	if ( 'FT' !== (string) ( $last['status']['short'] ?? '' ) ) {
		return $out + array( 'state' => 'playing' );
	}

	$leg = $r >= 0 ? (int) ( $rounds[ $r ]['leg'] ?? 0 ) : 0;
	if ( 1 === $leg ) {
		$won = true;
	} else {
		$s = ew_cup_score( $last );
		$us = $s['us'];
		$them = $s['them'];
		if ( 2 === $leg && count( $games ) > 1 ) {
			$first = ew_cup_score( $games[ count( $games ) - 2 ] );
			$us   += $first['us'];
			$them += $first['them'];
		}
		if ( $us !== $them ) {
			$won = $us > $them;
		} elseif ( null !== $s['pens_us'] && null !== $s['pens_th'] && $s['pens_us'] !== $s['pens_th'] ) {
			$won = $s['pens_us'] > $s['pens_th'];
		} else {
			return $out + array( 'state' => 'unknown' );
		}
	}
	if ( ! $won ) {
		return $out + array( 'state' => 'out' );
	}
	$next = ( $r >= 0 && isset( $rounds[ $r + 1 ] ) ) ? $rounds[ $r + 1 ] : null;
	return $out + array( 'state' => 'through', 'next' => $next, 'next_i' => $r + 1 );
}

/**
 * Put the next rounds on, take clashing league games off. Called on
 * Eastwood's own corrected list, after hand corrections and added games.
 */
function ew_cup_apply( $list ) {
	$today = current_time( 'Y-m-d' );
	$cups  = ew_cup_comp_ids();
	$us    = array( 'id' => (int) EW_TEAM, 'name' => 'Eastwood FC' );

	foreach ( ew_cup_runs() as $ci => $run ) {
		$run = (array) $run;
		$st  = ew_cup_state( $run, $list );
		if ( 'through' !== $st['state'] || empty( $st['next']['date'] ) ) {
			continue;
		}
		$next = (array) $st['next'];
		if ( (string) $next['date'] < $today ) {
			continue;
		}
		$cid = (int) $run['comp_id'];
		foreach ( $list as $m ) {
			if ( ew_cup_ours( $m ) && (int) ( $m['competition']['id'] ?? 0 ) === $cid
				&& ew_cup_days( $m['date'] ?? '', $next['date'] ) <= 4 ) {
				continue 2; // the tie itself is already in, from the feed or by hand
			}
		}
		$list[] = array(
			'id'          => 995000 + $cid * 20 + (int) $st['next_i'],
			'date'        => (string) $next['date'],
			'time'        => ! empty( $next['time'] ) ? (string) $next['time'] : '15:00',
			'status'      => array( 'short' => '' ),
			'venue'       => (string) ( $next['venue'] ?? '' ),
			'competition' => array( 'id' => $cid, 'name' => (string) $run['name'] ),
			'round'       => array( 'id' => 0, 'name' => (string) $next['name'] ),
			'home-team'   => array( 'id' => 0, 'name' => 'Opponent TBC' ),
			'away-team'   => $us,
			'ew-added'    => true,
			'ew-cup-next' => true,
		);
	}

	// A league game of ours on the same day as a cup game of ours is off.
	$cup_days = array();
	foreach ( $list as $m ) {
		if ( ew_cup_ours( $m ) && isset( $cups[ (int) ( $m['competition']['id'] ?? 0 ) ] )
			&& 'FT' !== (string) ( $m['status']['short'] ?? '' ) && (string) ( $m['date'] ?? '' ) >= $today ) {
			$cup_days[ (string) $m['date'] ] = true;
		}
	}
	if ( $cup_days ) {
		$list = array_values( array_filter( $list, function ( $m ) use ( $cups, $cup_days ) {
			return ! ( ew_cup_ours( $m )
				&& ! isset( $cups[ (int) ( $m['competition']['id'] ?? 0 ) ] )
				&& 'FT' !== (string) ( $m['status']['short'] ?? '' )
				&& isset( $cup_days[ (string) ( $m['date'] ?? '' ) ] ) );
		} ) );
	}
	return $list;
}

/** True when the feed already carries the cup tie a hand-added game stands in for. */
function ew_cup_feed_has( $list, $add ) {
	$cid = (int) ( $add['competition']['id'] ?? 0 );
	if ( ! $cid ) {
		return false;
	}
	// A league game added by hand is only the feed's game if it is the same
	// opponent, home or away the same way. Any league game within four days
	// is not enough: a Saturday next to a Bank Holiday Monday would hide it.
	$league = 143 === $cid;
	$side   = function ( $m ) {
		$home = (int) ( $m['home-team']['id'] ?? 0 ) === (int) EW_TEAM;
		return array( $home, (int) ( $home ? ( $m['away-team']['id'] ?? 0 ) : ( $m['home-team']['id'] ?? 0 ) ) );
	};
	foreach ( (array) $list as $m ) {
		if ( (int) ( $m['id'] ?? 0 ) < 990001 && ew_cup_ours( $m )
			&& (int) ( $m['competition']['id'] ?? 0 ) === $cid
			&& ew_cup_days( $m['date'] ?? '', $add['date'] ?? '' ) <= 4
			&& ( ! $league || $side( $m ) === $side( $add ) ) ) {
			return true;
		}
	}
	return false;
}

/* --- Removals that settle themselves -------------------------------- */

function ew_fixture_settle() {
	$fixes = (array) get_option( 'ew_fixture_fixes', array() );
	$feed  = ew_fwp_fetch( 'fixtures-results', array( 'team' => EW_TEAM ), true );
	$all   = (array) ( $feed['fixtures-results']['matches'] ?? array() );
	if ( ! $all ) {
		return; // feed did not answer; try again next time
	}
	$by = array();
	foreach ( $all as $m ) {
		$by[ (int) ( $m['id'] ?? 0 ) ] = $m;
	}

	// The two removals that used to be written into the plugin move into the
	// screen once, with the date each was for, so they settle like any other.
	if ( ! get_option( 'ew_fix_migrated_1' ) ) {
		foreach ( array( 585757 => '2026-10-24', 585774 => '2026-10-31' ) as $id => $on ) {
			if ( ! isset( $fixes[ $id ] ) ) {
				$fixes[ $id ] = array( 'drop' => true, 'on' => $on );
			}
		}
		update_option( 'ew_fix_migrated_1', 1 );
	}

	$today = current_time( 'Y-m-d' );
	foreach ( $fixes as $id => $row ) {
		$row = (array) $row;
		if ( empty( $row['drop'] ) ) {
			continue;
		}
		$m = $by[ (int) $id ] ?? null;
		if ( empty( $row['on'] ) && $m ) {
			$row['on'] = (string) ( $m['date'] ?? '' ); // older removals learn their date
		}
		if ( empty( $row['on'] ) || (string) $row['on'] >= $today ) {
			$fixes[ $id ] = $row;
			continue;
		}
		$gone = ! $m
			|| 'FT' === (string) ( $m['status']['short'] ?? '' )
			|| (string) ( $m['date'] ?? '' ) !== (string) $row['on'];
		if ( $gone ) {
			unset( $row['drop'], $row['on'], $row['settled'] );
			$rest = array_diff_key( $row, array( 'seen' => 1 ) );
			if ( $rest ) {
				$fixes[ $id ] = $row;
			} else {
				unset( $fixes[ $id ] );
			}
		} else {
			$row['settled'] = 1;
			$fixes[ $id ]   = $row;
		}
	}
	update_option( 'ew_fixture_fixes', $fixes );
}

/**
 * Tell Ben, through Emma on WhatsApp, about anything on the Fixtures screen
 * that needs a person (his choice, 15 Dec 2026). Each thing is said once.
 *
 * - the league now disagrees with a date, kick-off or venue we changed
 * - a cup game ended level with no penalties on the feed, so the site
 *   cannot tell whether we went through
 * - a side that reads FA Full-Time got nothing back
 */
function ew_fixture_alerts() {
	if ( ! function_exists( 'ew_tell_emma' ) ) {
		return;
	}
	$said = (array) get_option( 'ew_fix_alerts_sent', array() );
	$link = admin_url( 'admin.php?page=ew-fixtures' );
	$new  = array();

	if ( function_exists( 'ew_fixture_clashes' ) && function_exists( 'ew_fixtures_league_list' ) ) {
		$all   = ew_fixtures_league_list();
		$names = array();
		foreach ( $all as $m ) {
			$names[ (int) ( $m['id'] ?? 0 ) ] = ( $m['home-team']['name'] ?? '' ) . ' v ' . ( $m['away-team']['name'] ?? '' );
		}
		foreach ( ew_fixture_clashes() as $id => $fields ) {
			foreach ( $fields as $k => $pair ) {
				$key = 'clash:' . $id . ':' . $k . ':' . $pair['theirs'];
				if ( empty( $said[ $key ] ) ) {
					$new[ $key ] = 'The league now has ' . ( $names[ $id ] ?? 'a fixture' ) . ' with the ' . ( 'time' === $k ? 'kick-off' : $k )
						. ' ' . $pair['theirs'] . '. The website is still showing ' . $pair['mine'] . '. Keep ours or use theirs: ' . $link;
				}
			}
		}
		foreach ( ew_cup_runs() as $run ) {
			$st = ew_cup_state( (array) $run, $all );
			if ( 'unknown' === $st['state'] && ! empty( $st['last']['id'] ) ) {
				$key = 'level:' . (int) $st['last']['id'];
				if ( empty( $said[ $key ] ) ) {
					$new[ $key ] = $run['name'] . ': ' . ( $st['last']['home-team']['name'] ?? '' ) . ' v ' . ( $st['last']['away-team']['name'] ?? '' )
						. ' finished level and the feed has no penalties, so the website cannot tell if we went through. Add the next round by hand if we did: ' . $link;
				}
			}
		}
	}

	if ( function_exists( 'ew_ft_report' ) ) {
		foreach ( ew_ft_report() as $row ) {
			$key = 'ft:' . $row['label'];
			if ( ! empty( $row['found'] ) ) {
				unset( $said[ $key ] ); // working again, so the next failure is said again
			} elseif ( empty( $said[ $key ] ) ) {
				$new[ $key ] = 'FA Full-Time is not giving the website the ' . $row['label'] . ' fixtures ('
					. ( '' !== (string) $row['why'] ? $row['why'] : 'nothing read' ) . '), so that side shows no games.';
			}
		}
	}

	if ( ! $new ) {
		update_option( 'ew_fix_alerts_sent', $said, false );
		return;
	}
	ew_tell_emma( "Fixtures on the website:\n\n" . implode( "\n\n", $new ), 'fixtures' );
	foreach ( $new as $k => $v ) {
		$said[ $k ] = current_time( 'Y-m-d' );
	}
	update_option( 'ew_fix_alerts_sent', $said, false );
}
add_action( 'ew_fixture_settle_daily', 'ew_fixture_alerts', 20 );

add_action( 'init', function () {
	if ( ! wp_next_scheduled( 'ew_fixture_settle_daily' ) ) {
		wp_schedule_event( strtotime( 'tomorrow 04:10' ), 'daily', 'ew_fixture_settle_daily' );
	}
} );
add_action( 'ew_fixture_settle_daily', 'ew_fixture_settle' );

// The first request after this release moves the old removals across and
// settles anything already past, rather than waiting for the night.
add_action( 'init', function () {
	if ( ! get_option( 'ew_fix_migrated_1' ) ) {
		ew_fixture_settle();
	}
}, 30 );

/* --- The screen ------------------------------------------------------ */

add_action( 'admin_init', function () {
	register_setting( 'ew_fixtures_group', 'ew_cup_runs', array(
		'type'              => 'array',
		'sanitize_callback' => 'ew_cup_runs_sanitise',
		'default'           => array(),
	) );
} );

function ew_cup_runs_sanitise( $in ) {
	$out = array();
	foreach ( (array) $in as $c ) {
		$c = (array) $c;
		if ( ! empty( $c['remove'] ) ) {
			continue;
		}
		$cid  = (int) ( $c['comp_id'] ?? 0 );
		$name = sanitize_text_field( (string) ( $c['name'] ?? '' ) );
		if ( ! $cid || '' === trim( $name ) ) {
			continue;
		}
		$rounds = array();
		foreach ( (array) ( $c['rounds'] ?? array() ) as $r ) {
			$r    = (array) $r;
			$date = trim( (string) ( $r['date'] ?? '' ) );
			$rn   = sanitize_text_field( (string) ( $r['name'] ?? '' ) );
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) || '' === trim( $rn ) ) {
				continue;
			}
			$row = array( 'name' => $rn, 'date' => $date );
			$leg = (int) ( $r['leg'] ?? 0 );
			if ( in_array( $leg, array( 1, 2 ), true ) ) {
				$row['leg'] = $leg;
			}
			$t = trim( (string) ( $r['time'] ?? '' ) );
			if ( preg_match( '/^\d{2}:\d{2}$/', $t ) ) {
				$row['time'] = $t;
			}
			$v = sanitize_text_field( (string) ( $r['venue'] ?? '' ) );
			if ( '' !== trim( $v ) ) {
				$row['venue'] = $v;
			}
			$rounds[] = $row;
		}
		usort( $rounds, function ( $a, $b ) {
			return strcmp( $a['date'], $b['date'] );
		} );
		$out[] = array( 'comp_id' => $cid, 'name' => $name, 'rounds' => $rounds );
	}
	return $out;
}

/** The cup runs table, printed inside the Fixtures form. */
function ew_cup_admin_section( $all ) {
	$runs   = ew_cup_runs();
	$runs[] = array( 'comp_id' => 0, 'name' => '', 'rounds' => array() );
	$ff     = 'font-size:13px;color:#646970';
	?>
	<h2 style="margin-top:34px">Cup runs</h2>
	<p class="description" style="max-width:52em">Type each cup&rsquo;s round dates in once a season. When the
		feed shows we won a round (the score, then penalties, and over two legs the aggregate), the next round
		goes on the site on its date as <em>Opponent TBC</em>, shown as an away game so nothing sells tickets for
		it until the draw is typed in above or the feed carries the real tie. Any league game of ours on the
		same day as a cup game of ours comes off the site, and shows again by itself once the league gives it a
		new date. A game typed in above stops showing once the feed carries the same tie. Leg: 1 for a first
		leg (the next leg always follows), 2 for a second leg (decided on aggregate).</p>
	<?php foreach ( $runs as $ci => $run ) :
		$run   = (array) $run;
		$fresh = empty( $run['comp_id'] );
		$st    = $fresh ? array( 'state' => 'none' ) : ew_cup_state( $run, $all );
		$label = array(
			'none'    => 'No game of ours in it on the feed.',
			'playing' => 'Next game to play: ',
			'out'     => 'Out, last game ',
			'through' => 'Through, last game ',
			'unknown' => 'Level and no penalties on the feed for the last game ',
		)[ $st['state'] ];
		$last = isset( $st['last'] ) ? (array) $st['last'] : array();
		$rows = (array) ( $run['rounds'] ?? array() );
		$rows[] = array();
		$rows[] = array();
		?>
	<table class="widefat" style="max-width:1100px;margin-top:14px">
		<thead><tr>
			<th colspan="5">
				<input type="text" placeholder="Cup name, e.g. Notts Senior Cup" style="width:32%"
					name="ew_cup_runs[<?php echo (int) $ci; ?>][name]" value="<?php echo esc_attr( $run['name'] ?? '' ); ?>">
				<input type="text" placeholder="feed competition id" style="width:16%"
					name="ew_cup_runs[<?php echo (int) $ci; ?>][comp_id]" value="<?php echo $fresh ? '' : (int) $run['comp_id']; ?>">
				<?php if ( ! $fresh ) : ?>
				<label style="margin-left:10px"><input type="checkbox" value="1" name="ew_cup_runs[<?php echo (int) $ci; ?>][remove]"> remove this cup</label>
				<span style="display:block;margin-top:6px;<?php echo esc_attr( $ff ); ?>">
					<?php echo esc_html( $label ); ?>
					<?php if ( $last ) {
						$s = ew_cup_score( $last );
						echo esc_html( ( $last['home-team']['name'] ?? '' ) . ' v ' . ( $last['away-team']['name'] ?? '' )
							. ', ' . date_i18n( 'D j M', strtotime( (string) $last['date'] ) )
							. ( 'FT' === (string) ( $last['status']['short'] ?? '' ) ? ', ' . $s['us'] . '-' . $s['them'] . ' to us' : '' ) );
					} ?>
					<?php if ( 'through' === $st['state'] && ! empty( $st['next'] ) ) {
						echo esc_html( '. Next on the site: ' . $st['next']['name'] . ', ' . date_i18n( 'D j M Y', strtotime( $st['next']['date'] ) ) . '.' );
					} elseif ( 'through' === $st['state'] ) {
						echo esc_html( '. No round after that is typed in.' );
					} ?>
				</span>
				<?php else : ?>
				<span style="<?php echo esc_attr( $ff ); ?>">&nbsp;new cup</span>
				<?php endif; ?>
			</th>
		</tr>
		<tr><th style="width:34%">Round</th><th style="width:16%">Date</th><th style="width:10%">Kick-off</th><th style="width:10%">Leg</th><th>Venue (if known)</th></tr></thead>
		<tbody>
		<?php foreach ( $rows as $ri => $r ) : $r = (array) $r; $base = 'ew_cup_runs[' . (int) $ci . '][rounds][' . (int) $ri . ']'; ?>
		<tr>
			<td><input type="text" style="width:100%" placeholder="Round name" name="<?php echo esc_attr( $base ); ?>[name]" value="<?php echo esc_attr( $r['name'] ?? '' ); ?>"></td>
			<td><input type="text" style="width:100%" placeholder="2027-02-06" name="<?php echo esc_attr( $base ); ?>[date]" value="<?php echo esc_attr( $r['date'] ?? '' ); ?>"></td>
			<td><input type="text" style="width:100%" placeholder="15:00" name="<?php echo esc_attr( $base ); ?>[time]" value="<?php echo esc_attr( $r['time'] ?? '' ); ?>"></td>
			<td><input type="text" style="width:100%" placeholder="" name="<?php echo esc_attr( $base ); ?>[leg]" value="<?php echo esc_attr( isset( $r['leg'] ) ? (string) $r['leg'] : '' ); ?>"></td>
			<td><input type="text" style="width:100%" name="<?php echo esc_attr( $base ); ?>[venue]" value="<?php echo esc_attr( $r['venue'] ?? '' ); ?>"></td>
		</tr>
		<?php endforeach; ?>
		</tbody>
	</table>
	<?php endforeach;
}
