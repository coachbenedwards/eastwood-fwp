<?php
/**
 * The 5-a-side fixtures: wp-admin -> 5-a-side -> Fixtures.
 *
 * One Monday at a time: the pitches down the side, the kick-offs along the
 * top, two teams in each game. "Make fixtures" fills the night from the teams
 * with a place, every team once. Any game can be changed by hand, and a team
 * that is not signed up can be typed straight in.
 *
 * Nothing is seen outside this page until Publish. Publishing takes a copy of
 * the night, team names included, and that copy is what the 5-a-side screens
 * at the ground read (the big screen, the pitch screens, the control screen
 * and the Stream Deck). So a team changing its name after that does not reach
 * a screen until somebody here publishes again.
 *
 * Each night is its own option, ew_fives_night_YYYY-MM-DD:
 *   games      the working copy: kick-off -> pitch -> the two sides
 *   published  the copy the screens read, or missing when not published
 *   saved      when it was last saved, so two people cannot undo each other
 *
 * @package eastwood-fwp
 */
defined( 'ABSPATH' ) || exit;

/** How many Mondays ahead can be picked. */
const EW_FF_WEEKS = 16;
/** The longest team name the screens take. */
const EW_FF_NAME = 40;
/** How many random nights Make fixtures compares before it keeps the best. */
const EW_FF_TRIES = 300;

/** The kick-offs of a night, earliest first. A setting. */
function ew_ff_slots() {
	return ew_ff_parse_slots( (string) get_option( 'ew_fives_slots', '7:00, 7:40, 8:20, 9:00' ) );
}

/** "7:00, 7:40" as a list, leaving out anything that is not a time. */
function ew_ff_parse_slots( $text ) {
	$out = array();
	foreach ( preg_split( '/[\s,]+/', trim( $text ) ) as $s ) {
		if ( preg_match( '/^(\d{1,2}):(\d{2})$/', $s, $m ) && (int) $m[1] < 24 && (int) $m[2] < 60 ) {
			$out[ (int) $m[1] . ':' . $m[2] ] = (int) $m[1] * 60 + (int) $m[2];
		}
	}
	asort( $out );
	return array_map( 'strval', array_keys( $out ) );
}

/** How many pitches there are. A setting. */
function ew_ff_pitches() {
	return max( 1, min( 8, (int) get_option( 'ew_fives_pitches', 4 ) ) );
}

function ew_ff_date( $d ) {
	$d = (string) $d;
	$t = DateTime::createFromFormat( '!Y-m-d', $d, wp_timezone() );
	return $t && $t->format( 'Y-m-d' ) === $d ? $d : '';
}

function ew_ff_date_words( $d ) {
	return wp_date( 'l j F Y', ( new DateTime( $d . ' 12:00', wp_timezone() ) )->getTimestamp() );
}

function ew_ff_night( $date ) {
	$n = get_option( 'ew_fives_night_' . $date, array() );
	return wp_parse_args( is_array( $n ) ? $n : array(), array( 'games' => array(), 'saved' => 0 ) );
}

function ew_ff_store( $date, $night ) {
	// Always a new number, so a page opened before this save can be told apart.
	$night['saved'] = max( time(), (int) ( $night['saved'] ?? 0 ) + 1 );
	update_option( 'ew_fives_night_' . $date, $night, false );
	$dates = array_unique( array_merge( ew_ff_dates(), array( $date ) ) );
	sort( $dates );
	update_option( 'ew_fives_nights', $dates, false );
}

/** Every night that has been saved, oldest first. */
function ew_ff_dates() {
	return array_values( array_filter( (array) get_option( 'ew_fives_nights', array() ), 'ew_ff_date' ) );
}

/** The Mondays to choose from: the ones coming up, and any night already saved. */
function ew_ff_choices() {
	$d   = new DateTime( 'today', wp_timezone() );
	$add = ( 8 - (int) $d->format( 'N' ) ) % 7;
	$d->modify( '+' . $add . ' days' );
	$out = array();
	for ( $i = 0; $i < EW_FF_WEEKS; $i++ ) {
		$out[] = $d->format( 'Y-m-d' );
		$d->modify( '+7 days' );
	}
	$out = array_unique( array_merge( $out, ew_ff_dates() ) );
	sort( $out );
	return $out;
}

/** Teams with a place: id -> name. */
function ew_ff_placed() {
	$out = array();
	foreach ( ew_fives_captains() as $id ) {
		if ( 'place' === get_post_meta( $id, '_ewt_fives_list', true ) ) {
			$out[ (int) $id ] = (string) get_post_meta( $id, '_ewt_team', true );
		}
	}
	return $out;
}

function ew_ff_low( $s ) {
	return function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $s ) ) : strtolower( trim( $s ) );
}

/** Who has met whom, and each team's last kick-off, from every other night. */
function ew_ff_history( $not ) {
	$met  = array();
	$last = array();
	foreach ( ew_ff_dates() as $date ) {
		if ( $date >= $not ) {
			break;
		}
		$n = ew_ff_night( $date );
		foreach ( (array) ( $n['published']['games'] ?? array() ) as $slot => $row ) {
			foreach ( $row as $g ) {
				$h = (int) ( $g['home']['id'] ?? 0 );
				$a = (int) ( $g['away']['id'] ?? 0 );
				if ( $h && $a ) {
					$k         = min( $h, $a ) . '-' . max( $h, $a );
					$met[ $k ] = ( $met[ $k ] ?? 0 ) + 1;
				}
				foreach ( array( $h, $a ) as $t ) {
					if ( $t ) {
						$last[ $t ] = (string) $slot;
					}
				}
			}
		}
	}
	return array( $met, $last );
}

/**
 * A night's games from the teams with a place. Every team plays once. It
 * keeps teams from meeting again before they have to, and moves each team to
 * a different kick-off from last time where it can. Earlier kick-offs fill
 * first, so a short night finishes early.
 */
function ew_ff_make( $ids, $date ) {
	list( $met, $last ) = ew_ff_history( $date );
	$slots = ew_ff_slots();
	$room  = count( $slots ) * ew_ff_pitches();
	$best  = null;
	$cost  = PHP_INT_MAX;
	for ( $i = 0; $i < EW_FF_TRIES && $cost > 0; $i++ ) {
		$left = array_values( $ids );
		shuffle( $left );
		$pairs = array();
		$c     = 0;
		while ( count( $left ) > 1 && count( $pairs ) < $room ) {
			$h    = array_shift( $left );
			$pick = 0;
			$low  = PHP_INT_MAX;
			foreach ( $left as $k => $a ) {
				$m = $met[ min( $h, $a ) . '-' . max( $h, $a ) ] ?? 0;
				if ( $m < $low ) {
					$low  = $m;
					$pick = $k;
				}
			}
			$a = $left[ $pick ];
			array_splice( $left, $pick, 1 );
			$slot = $slots[ intdiv( count( $pairs ), ew_ff_pitches() ) ];
			$c   += 100 * $low + ( ( $last[ $h ] ?? '' ) === $slot ? 1 : 0 ) + ( ( $last[ $a ] ?? '' ) === $slot ? 1 : 0 );
			$pairs[] = array( $h, $a );
		}
		if ( $c < $cost ) {
			$cost = $c;
			$best = $pairs;
		}
	}
	$games = array();
	foreach ( (array) $best as $i => $p ) {
		$games[ $slots[ intdiv( $i, ew_ff_pitches() ) ] ][ $i % ew_ff_pitches() + 1 ] = array(
			'home' => array( 'id' => $p[0] ),
			'away' => array( 'id' => $p[1] ),
		);
	}
	return $games;
}

/** A side's name now: the signed-up team's own name, or what was typed. */
function ew_ff_name( $side, $placed ) {
	$id = (int) ( $side['id'] ?? 0 );
	return $id && isset( $placed[ $id ] ) ? $placed[ $id ] : (string) ( $side['name'] ?? '' );
}

/** The games with names written in, dropping empty ones. */
function ew_ff_named( $games, $placed ) {
	$out = array();
	foreach ( $games as $slot => $row ) {
		foreach ( $row as $pitch => $g ) {
			$h = ew_ff_name( $g['home'] ?? array(), $placed );
			$a = ew_ff_name( $g['away'] ?? array(), $placed );
			if ( '' === $h && '' === $a ) {
				continue;
			}
			$out[ $slot ][ $pitch ] = array(
				'home' => array( 'id' => (int) ( $g['home']['id'] ?? 0 ), 'name' => $h ),
				'away' => array( 'id' => (int) ( $g['away']['id'] ?? 0 ), 'name' => $a ),
			);
			if ( isset( $g['score'] ) ) {
				$out[ $slot ][ $pitch ]['score'] = $g['score'];
			}
		}
	}
	return $out;
}

/** Only who plays whom, for telling whether the screens are behind. */
function ew_ff_who( $games ) {
	foreach ( $games as $s => $row ) {
		foreach ( $row as $p => $g ) {
			unset( $games[ $s ][ $p ]['score'] );
		}
		ksort( $games[ $s ] );
	}
	ksort( $games );
	return wp_json_encode( $games );
}

/** What stops a night being published, or ''. */
function ew_ff_wrong( $named ) {
	if ( ! $named ) {
		return 'There are no games to publish yet.';
	}
	foreach ( $named as $slot => $row ) {
		$seen = array();
		foreach ( $row as $pitch => $g ) {
			foreach ( array( 'home', 'away' ) as $side ) {
				$name = $g[ $side ]['name'];
				if ( '' === $name ) {
					return $slot . ' on pitch ' . $pitch . ' has only one team.';
				}
				$k = ew_ff_low( $name );
				if ( isset( $seen[ $k ] ) ) {
					return $name . ' is down twice at ' . $slot . '.';
				}
				$seen[ $k ] = 1;
			}
		}
	}
	return '';
}

/* --- The page ------------------------------------------------------------ */

function ew_fp_tab_fixtures() {
	$choices = ew_ff_choices();
	$date    = ew_ff_date( sanitize_text_field( wp_unslash( (string) ( $_GET['night'] ?? '' ) ) ) ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! in_array( $date, $choices, true ) ) {
		$today = wp_date( 'Y-m-d' );
		$next  = array_values( array_filter( $choices, function ( $d ) use ( $today ) {
			return $d >= $today;
		} ) );
		$date  = $next[0];
	}
	$night  = ew_ff_night( $date );
	$placed = ew_ff_placed();
	$named  = ew_ff_named( $night['games'], $placed );
	$pub    = $night['published'] ?? null;
	$slots  = array_values( array_unique( array_merge( ew_ff_slots(), array_map( 'strval', array_keys( $named ) ) ) ) );
	$slots  = ew_ff_parse_slots( implode( ',', $slots ) );
	$pitches = ew_ff_pitches();

	echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '" class="ewff-bar"><input type="hidden" name="page" value="ew-fives"><input type="hidden" name="tab" value="fixtures">';
	echo '<label class="screen-reader-text" for="ewffNight">Night</label><select id="ewffNight" name="night">';
	foreach ( $choices as $d ) {
		$n = ew_ff_night( $d );
		echo '<option value="' . esc_attr( $d ) . '"' . selected( $d, $date, false ) . '>' . esc_html( ew_ff_date_words( $d ) . ( isset( $n['published'] ) ? ' · published' : ( $n['games'] ? ' · not published' : '' ) ) ) . '</option>';
	}
	echo '</select><noscript><button class="button">Show</button></noscript></form>';

	echo '<form method="post" id="ewffForm" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" autocomplete="off">';
	wp_nonce_field( 'ewff_' . $date );
	echo '<input type="hidden" name="action" value="ewff_save"><input type="hidden" name="night" value="' . esc_attr( $date ) . '"><input type="hidden" name="saved" value="' . (int) $night['saved'] . '">';
	echo '<div class="ewff-do">';
	// Enter in a box saves; it never makes or publishes.
	echo '<button class="button" name="do" value="save">Save</button>';
	echo '<button class="button" name="do" value="make" data-ask="' . ( $named ? 'Replace every game on this night?' : '' ) . '">Make fixtures</button>';
	echo '<button class="button ewff-pub" name="do" value="publish">Publish</button>';
	if ( ! $pub ) {
		$state = $named ? 'Not published' : '';
	} elseif ( ew_ff_who( $pub['games'] ) === ew_ff_who( $named ) ) {
		$state = 'Published ' . ew_fp_when( $pub['at'] );
	} else {
		$state = 'Changed since it was published ' . ew_fp_when( $pub['at'] );
	}
	echo '<span class="ewff-state" data-state>' . esc_html( $state ) . '</span>';
	if ( $pub ) {
		echo '<button class="button-link ewff-off" name="do" value="unpublish" data-ask="Take this night off the screens?">Unpublish</button>';
	}
	echo '</div>';

	echo '<datalist id="ewffTeams">';
	foreach ( $placed as $name ) {
		echo '<option value="' . esc_attr( $name ) . '">';
	}
	echo '</datalist>';

	echo '<div class="ewff-scroll"><table class="ewff-grid"><thead><tr><th></th>';
	foreach ( $slots as $i => $s ) {
		echo '<th scope="col"><small>Session ' . (int) ( $i + 1 ) . '</small>' . esc_html( $s ) . '</th>';
	}
	echo '</tr></thead><tbody>';
	for ( $p = 1; $p <= $pitches; $p++ ) {
		echo '<tr><th scope="row">Pitch ' . (int) $p . '</th>';
		foreach ( $slots as $s ) {
			$g = $named[ $s ][ $p ] ?? array();
			echo '<td><div class="ewff-game">';
			foreach ( array( 'home', 'away' ) as $side ) {
				$f     = 'g[' . $s . '][' . $p . '][' . $side . ']';
				$score = $g['score'][ $side ] ?? '';
				$label = ( 'home' === $side ? 'First' : 'Second' ) . ' team, pitch ' . $p . ', ' . $s;
				echo '<div class="ewff-side"><input type="text" list="ewffTeams" maxlength="' . (int) EW_FF_NAME . '" name="' . esc_attr( $f ) . '" value="' . esc_attr( $g[ $side ]['name'] ?? '' ) . '" aria-label="' . esc_attr( $label ) . '">';
				echo '<input type="text" inputmode="numeric" pattern="[0-9]{0,2}" maxlength="2" class="ewff-score" name="' . esc_attr( 'sc[' . $s . '][' . $p . '][' . $side . ']' ) . '" value="' . esc_attr( (string) $score ) . '" aria-label="' . esc_attr( 'Score, ' . strtolower( $label ) ) . '"></div>';
			}
			echo '</div></td>';
		}
		echo '</tr>';
	}
	echo '</tbody></table></div></form>';

	// Teams with a place that this night leaves out.
	$in = array();
	foreach ( $night['games'] as $row ) {
		foreach ( $row as $g ) {
			$in[ (int) ( $g['home']['id'] ?? 0 ) ] = 1;
			$in[ (int) ( $g['away']['id'] ?? 0 ) ] = 1;
		}
	}
	$out = array_diff_key( $placed, $in );
	if ( $named && $out ) {
		echo '<p><strong>Not playing this night:</strong> ' . esc_html( implode( ', ', $out ) ) . '</p>';
	}
	if ( ! $placed ) {
		echo '<p class="ewfp-muted">No team has a place yet, so names have to be typed in.</p>';
	}
	?>
<style>
.ewff-bar{margin:18px 0 0}
.ewff-bar select{min-width:320px;height:38px}
.ewff-do{display:flex;gap:8px;align-items:center;flex-wrap:wrap;margin:10px 0 18px}
.ewff-do .button{height:38px;padding:0 16px;font-weight:600}
.ewfp .ewff-pub,.ewfp .ewff-pub:hover,.ewfp .ewff-pub:focus{background:#CC0000;border-color:#CC0000;color:#fff}
.ewff-state{color:#50575e;margin-left:6px}
.ewff-off{color:#50575e!important}
.ewff-scroll{overflow-x:auto;background:#fff;border:1px solid #dcdcde;border-radius:8px;max-width:1180px;margin-bottom:14px}
.ewff-grid{border-collapse:collapse;width:100%;min-width:860px;table-layout:fixed}
.ewff-grid th{text-align:left;padding:14px 8px;font-size:14px;white-space:nowrap}
.ewff-grid thead th{font-weight:600;border-bottom:1px solid #e2e3e5}
.ewff-grid thead small{display:block;font-size:11px;letter-spacing:.08em;text-transform:uppercase;color:#646970}
.ewff-grid th:first-child{padding-left:16px;width:58px}
.ewff-grid td{padding:8px}
.ewff-grid tbody tr+tr>*{border-top:1px solid #e2e3e5}
.ewff-game{background:#f6f7f7;border:1px solid #e2e3e5;border-radius:6px;padding:8px;display:grid;gap:6px}
.ewff-side{display:flex;gap:6px}
.ewff-side input{height:32px;font-weight:600}
.ewff-side input:first-child{flex:1;width:0;min-width:0}
.ewff-side .ewff-score{width:36px;text-align:center;padding:0}
</style>
<script>
(function(){
var form=document.getElementById('ewffForm'),night=document.getElementById('ewffNight'),dirty=false;
form.addEventListener('input',function(){dirty=true;form.querySelector('[data-state]').textContent='Not saved';});
form.addEventListener('submit',function(e){
var ask=e.submitter&&e.submitter.getAttribute('data-ask');
if(ask&&!confirm(ask)){e.preventDefault();return;}
dirty=false;
});
night.addEventListener('change',function(){night.form.submit();});
window.addEventListener('beforeunload',function(e){if(dirty){e.preventDefault();e.returnValue='';}});
})();
</script>
	<?php
}

/* --- Saving -------------------------------------------------------------- */

/** The games as posted. A name that is one signed-up team becomes that team. */
function ew_ff_posted( $placed ) {
	$byname = array();
	foreach ( $placed as $id => $name ) {
		$k            = ew_ff_low( $name );
		$byname[ $k ] = isset( $byname[ $k ] ) ? 0 : $id;
	}
	$in    = (array) wp_unslash( $_POST['g'] ?? array() ); // phpcs:ignore WordPress.Security
	$sc    = (array) wp_unslash( $_POST['sc'] ?? array() ); // phpcs:ignore WordPress.Security
	$games = array();
	foreach ( $in as $slot => $row ) {
		$slot = ew_ff_parse_slots( (string) $slot )[0] ?? '';
		if ( '' === $slot ) {
			continue;
		}
		foreach ( (array) $row as $pitch => $g ) {
			$pitch = (int) $pitch;
			if ( $pitch < 1 || $pitch > ew_ff_pitches() ) {
				continue;
			}
			$sides = array();
			foreach ( array( 'home', 'away' ) as $side ) {
				$name = trim( sanitize_text_field( (string) ( $g[ $side ] ?? '' ) ) );
				$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, EW_FF_NAME ) : substr( $name, 0, EW_FF_NAME );
				$id   = $byname[ ew_ff_low( $name ) ] ?? 0;
				$sides[ $side ] = array( 'id' => $id, 'name' => $name );
			}
			if ( ! $sides['home']['id'] && ! $sides['away']['id'] && '' === $sides['home']['name'] . $sides['away']['name'] ) {
				continue;
			}
			$h = trim( (string) ( $sc[ $slot ][ $pitch ]['home'] ?? '' ) );
			$a = trim( (string) ( $sc[ $slot ][ $pitch ]['away'] ?? '' ) );
			if ( ctype_digit( $h ) && ctype_digit( $a ) ) {
				$sides['score'] = array( 'home' => min( 99, (int) $h ), 'away' => min( 99, (int) $a ) );
			}
			$games[ $slot ][ $pitch ] = $sides;
		}
	}
	return $games;
}

add_action( 'admin_post_ewff_save', function () {
	$date = ew_ff_date( sanitize_text_field( wp_unslash( (string) ( $_POST['night'] ?? '' ) ) ) );
	ew_fp_guard( 'ewff_' . $date );
	$back = array( 'tab' => 'fixtures', 'night' => $date );
	if ( ! in_array( $date, ew_ff_choices(), true ) ) {
		ew_fp_done( 'That is not a night the league plays.', array( 'tab' => 'fixtures' ), false );
	}
	$night = ew_ff_night( $date );
	if ( (int) ( $_POST['saved'] ?? 0 ) !== (int) $night['saved'] ) {
		ew_fp_done( 'Somebody else changed this night while you had it open, so nothing of yours was saved. This is how it is now.', $back, false );
	}
	$do     = sanitize_key( (string) ( $_POST['do'] ?? 'save' ) );
	$placed = ew_ff_placed();
	if ( 'unpublish' === $do ) {
		unset( $night['published'] );
		ew_ff_store( $date, $night );
		ew_fp_done( 'Taken off. The screens keep the teams they already have until another night is published.', $back );
	}
	if ( 'make' === $do ) {
		if ( count( $placed ) < 2 ) {
			ew_fp_done( 'Fixtures are made from teams with a place, and there are not two yet. Type the names in instead.', $back, false );
		}
		$night['games'] = ew_ff_named( ew_ff_make( array_keys( $placed ), $date ), $placed );
		ew_ff_store( $date, $night );
		ew_fp_done( 'Fixtures made. Change anything you want, then publish.', $back );
	}
	$night['games'] = ew_ff_posted( $placed );
	if ( 'publish' === $do ) {
		$named = ew_ff_named( $night['games'], $placed );
		$wrong = ew_ff_wrong( $named );
		if ( '' !== $wrong ) {
			ew_ff_store( $date, $night );
			ew_fp_done( 'Saved, but not published: ' . $wrong, $back, false );
		}
		$night['published'] = array( 'at' => time(), 'by' => get_current_user_id(), 'games' => $named );
		ew_ff_store( $date, $night );
		ew_fp_done( 'Published. The screens at the ground pick this up on the night.', $back );
	}
	ew_ff_store( $date, $night );
	ew_fp_done( isset( $night['published'] ) ? 'Saved. The screens do not change until you publish.' : 'Saved.', $back );
} );

/* --- What the screens at the ground read --------------------------------- */

/*
 * GET /eastwood/v1/fives/fixtures?date=YYYY-MM-DD
 *
 * Open, because it says only what the screens show everyone: which team plays
 * which, where and when, and only once a night is published. No players.
 */
add_action( 'rest_api_init', function () {
	register_rest_route( 'eastwood/v1', '/fives/fixtures', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$date = ew_ff_date( (string) $req->get_param( 'date' ) );
			if ( '' === $date ) {
				return new WP_REST_Response( array( 'message' => 'Say which night, as date=YYYY-MM-DD.' ), 400 );
			}
			$pub   = ew_ff_night( $date )['published'] ?? null;
			$games = array();
			$slots = ew_ff_parse_slots( implode( ',', array_merge( ew_ff_slots(), array_keys( (array) ( $pub['games'] ?? array() ) ) ) ) );
			foreach ( (array) ( $pub['games'] ?? array() ) as $slot => $row ) {
				foreach ( $row as $pitch => $g ) {
					$games[] = array( 'slot' => (string) $slot, 'pitch' => (string) $pitch, 'home' => $g['home']['name'], 'away' => $g['away']['name'] );
				}
			}
			$r = new WP_REST_Response( array( 'date' => $date, 'published' => $pub ? (int) $pub['at'] : null, 'slots' => $slots, 'games' => $games ) );
			$r->header( 'Cache-Control', 'no-store, max-age=0' );
			return $r;
		},
	) );
} );
