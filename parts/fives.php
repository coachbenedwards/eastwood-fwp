<?php
/**
 * The Monday 5-a-side league: getting a team ready before places open.
 *
 * eastwoodfc.com/5-a-side carries [eastwood_fives] in its hero, the way the
 * half time show page carries its form.
 *
 * One card, one step at a time:
 *   1. email on its own, saved the moment Continue is pressed (optin.php),
 *      under a countdown to when places open
 *   2. your details: full name and mobile
 *   3. start a new team, or join an existing one
 *        new:  the team is made with a number for a name (Team 482913),
 *              which whoever started it can change with the pencil
 *        join: type the team code, check it is the right team, join
 *   4. your team: the pitch with everyone on it, and one Invite players
 *      button. Whoever started it also sees a two-item checklist: name
 *      your team, and invite your players (ticked at five players).
 *
 * Somebody arriving from an invite link (/5-a-side/?team=<code>) gives
 * their email and details and goes straight into that team.
 *
 * Each person is a Booking with status "fives": whoever started the team
 * carries its name and code; everyone who joined carries the same code.
 * Nothing is charged here: places open later, and paying comes then.
 *
 * Every word the card shows is a field on the block. "opens" is when places
 * open, in the site's own time (2027-01-11 19:00); blank shows dashes.
 *
 * POST /wp-json/eastwood/v1/fives          start or join a team
 * GET  /wp-json/eastwood/v1/fives/team     a team by its code, to check it
 * GET  /wp-json/eastwood/v1/fives/me       your own team, on coming back
 * POST /wp-json/eastwood/v1/fives/rename   rename it (whoever started it)
 * wp-admin -> 5-a-side                     every team and its players
 *
 * @package eastwood-fwp
 */
defined( 'ABSPATH' ) || exit;

/** The block's fields, and what they say until someone changes them. */
function ew_fives_defaults() {
	return array(
		// The countdown over the card.
		'opens'         => '',
		'opens_label'   => 'Places open in',
		'open_now'      => 'Places are open',
		'unit_days'     => 'Days',
		'unit_hrs'      => 'Hrs',
		'unit_min'      => 'Min',
		'unit_sec'      => 'Sec',
		// Step one: the email on its own.
		'form_title'    => 'Get your team ready',
		'email_label'   => 'Your email',
		'send'          => 'Continue',
		'legal'         => '',
		'legal_tip'     => 'We’ll only use your email for the 5-a-side league and your team. You can unsubscribe at any time.',
		'legal_link'    => 'Privacy policy',
		'legal_url'     => 'https://eastwoodfc.com/privacy-policy/',
		// Step two: you.
		'details_title' => 'Your details',
		'name_label'    => 'Full name',
		'phone_label'   => 'Mobile number',
		'phone_note'    => 'For game reminders, account and billing updates.',
		'send2'         => 'Continue',
		// Step three: start or join.
		'choose_title'  => 'Your team',
		'new_btn'       => 'Start new team',
		'new_note'      => 'Name your team and invite your players.',
		'join_btn'      => 'Join existing team',
		'join_note'     => 'Been invited? Join with your team code.',
		// Joining with a code.
		'code_title'    => 'Join a team',
		'code_label'    => 'Team code',
		'code_hint'     => 'e.g. KB7Q2M',
		'code_note'     => 'Enter the code from your invite link.',
		'find'          => 'Find team',
		'bad_code'      => 'We can’t find that team. Check the code and try again.',
		'check_lead'    => 'Check this is your team, then join.',
		'join_send'     => 'Join team',
		'not_mine'      => 'Not my team',
		// From an invite link.
		'join_title'    => 'Join {team}',
		'bad_team'      => 'That invite link has expired. Ask whoever sent it for a new one.',
		// Your team.
		'team_prefix'   => 'Team',
		'done_of'       => '{n} of {total} done',
		'task_name'     => 'Name your team',
		'task_invite'   => 'Invite your players',
		'joined'        => '{n} joined',
		'players'       => '{n} players',
		'player_one'    => '1 player',
		'in_lead'       => 'You’re in. Invite anyone else who’s playing.',
		'squad_note'    => '5-a-side, squads of up to 10.',
		'invite_btn'    => 'Invite players',
		'invite_msg'    => 'Join {team} in the Eastwood FC 5-a-side league: {link} (team code {code})',
		'copied'        => 'Invite link copied',
		'rename_save'   => 'Save',
		'rename_cancel' => 'Cancel',
		'min'           => '5',
		'max'           => '10',
		// Claiming a place, once places open.
		'price'         => '5',
		'claim_btn'     => 'Claim your place',
		'claim_title'   => 'Claim your place',
		'claim_sub'     => '{team} · {n} players',
		'claim_lead'    => 'Pay as you play. £{price} a player, each game.',
		'pay_me'        => 'Pay for yourself',
		'pay_all'       => 'Pay for everyone',
		'today'         => 'Today',
		'pay_btn'       => 'Pay',
		'need_title'    => 'You need {min} players',
		'need_lead'     => 'Invite more players to claim your place.',
		'not_now'       => 'Not now',
		'wait_title'    => 'Waiting for payments',
		'wait_sub'      => '{team} · secured once {min} have paid',
		'paid_label'    => 'Paid',
		'unpaid_label'  => 'Not paid',
		'you'           => '(you)',
		'remind_btn'    => 'Send a reminder',
		'reminded'      => 'Reminder sent',
		'refund_note'   => 'If places sell out first, everyone is refunded.',
		'secured_title' => 'Place secured',
		'secured_sub'   => '{team} · {paid} of {n} paid',
		'full_title'    => 'Places are full',
		'full_lead'     => '{team} didn’t reach {min} paid players in time.',
		'refunded'      => 'Your {amount} has been refunded.',
		'waitlist_btn'  => 'Join the waiting list',
		'waitlisted'    => 'You’re on the waiting list.',
		'sold_title'    => 'All places taken',
		'sold_lead'     => 'Join the waiting list for the next season.',
		'not_open'      => 'Places aren’t open yet.',
		'already_paid'  => 'You’re already paid for.',
		'remind_subject' => 'Pay your £{price} to secure {team}’s place',
		'remind_body'   => "Hi {first_name},\n\n{from} has started paying for {team}’s place in the Eastwood FC 5-a-side league. The place is secured once enough of the team has paid.\n\nPay your £{price} here:\n{link}\n\nThanks,\nEastwood FC",
		// Errors.
		'need_email'    => 'We need an email to tell you on.',
		'need_team'     => 'We need a team name.',
		'need_name'     => 'We need your name.',
		'need_phone'    => 'We need a mobile number.',
		'failed'        => 'Something went wrong. Please try again.',
		// The league.
		'places'        => '32',
		'event'         => 'Eastwood FC 5-a-side league',
		'track'         => '5-a-side team',
		'crm_hook'      => '',
	);
}

function ew_fives_atts( $atts ) {
	return shortcode_atts( ew_fives_defaults(), (array) $atts, 'eastwood_fives' );
}

/** A team's code, from an invite link or typed in: letters and numbers only. */
function ew_fives_clean_code( $code ) {
	return substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $code ) ), 0, 12 );
}

/** The booking of whoever started a team, for its code, or 0. */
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

/** A name for a new team nobody has: the prefix and six numbers. */
function ew_fives_new_name( $prefix ) {
	$taken = array();
	foreach ( ew_fives_captains() as $id ) {
		$taken[ strtolower( (string) get_post_meta( $id, '_ewt_team', true ) ) ] = 1;
	}
	do {
		$name = trim( $prefix . ' ' . wp_rand( 100000, 999999 ) );
	} while ( isset( $taken[ strtolower( $name ) ] ) );
	return $name;
}

/** Every player who joined a team, oldest first. */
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

/** The invite link for a team, on the page the team was started on. */
function ew_fives_link( $captain ) {
	$page = (int) get_post_meta( $captain, '_ewt_page', true );
	$url  = $page ? get_permalink( $page ) : home_url( '/5-a-side/' );
	return add_query_arg( 'team', (string) get_post_meta( $captain, '_ewt_team_code', true ), $url );
}

/**
 * How a player shows on the pitch to anyone holding the team code: first
 * name and the first letter of the surname (Jack S.), and their initials.
 */
function ew_fives_face( $id ) {
	$name  = trim( (string) get_post_meta( $id, '_ewt_name', true ) );
	$parts = preg_split( '/\s+/', $name );
	$first = (string) ( $parts[0] ?? '' );
	$last  = count( $parts ) > 1 ? (string) end( $parts ) : '';
	$init  = function ( $s ) {
		return function_exists( 'mb_substr' ) ? mb_strtoupper( mb_substr( $s, 0, 1 ) ) : strtoupper( substr( $s, 0, 1 ) );
	};
	return array(
		'n' => $first . ( '' !== $last ? ' ' . $init( $last ) . '.' : '' ),
		'i' => $init( $first ) . ( '' !== $last ? $init( $last ) : '' ),
	);
}

/** A team as the page shows it: its name, code, link and everyone in it. */
function ew_fives_info( $captain ) {
	$code    = (string) get_post_meta( $captain, '_ewt_team_code', true );
	$members = array_merge( array( $captain ), ew_fives_players( $code ) );
	return array(
		'name'    => (string) get_post_meta( $captain, '_ewt_team', true ),
		'code'    => strtoupper( $code ),
		'link'    => ew_fives_link( $captain ),
		'named'   => '1' === (string) get_post_meta( $captain, '_ewt_fives_named', true ),
		'count'   => count( $members ),
		'players' => array_map( 'ew_fives_face', $members ),
	);
}

/** When places open, as a Unix time in milliseconds, or 0 when not set. */
function ew_fives_opens_ms( $opens ) {
	$opens = trim( (string) $opens );
	if ( '' === $opens ) {
		return 0;
	}
	try {
		$d = new DateTime( $opens, wp_timezone() );
	} catch ( Exception $e ) {
		return 0;
	}
	return $d->getTimestamp() * 1000;
}

function ew_fives_shortcode( $atts ) {
	$a    = ew_fives_atts( $atts );
	$post = get_post();
	// phpcs:ignore WordPress.Security.NonceVerification.Recommended
	$code = isset( $_GET['team'] ) ? ew_fives_clean_code( wp_unslash( $_GET['team'] ) ) : '';
	$cap  = $code ? ew_fives_team( $code ) : 0;
	$team = $cap ? (string) get_post_meta( $cap, '_ewt_team', true ) : '';
	$join = '' !== $team;

	$keys  = array( 'need_team', 'need_name', 'need_email', 'need_phone', 'failed', 'bad_code', 'done_of', 'joined', 'players', 'player_one', 'in_lead', 'invite_msg', 'copied', 'open_now', 'min', 'max', 'join_title', 'price', 'claim_sub', 'claim_lead', 'need_title', 'wait_sub', 'paid_label', 'unpaid_label', 'you', 'reminded', 'secured_sub', 'full_lead', 'refunded', 'waitlisted', 'already_paid', 'secured_title', 'full_title', 'wait_title' );
	$words = array(
		'join'  => $join ? $code : '',
		'team'  => $team,
		'rest'  => esc_url_raw( rest_url( 'eastwood/v1/fives' ) ),
		'opens' => ew_fives_opens_ms( $a['opens'] ),
		'sold'  => function_exists( 'ew_fives_sold_out' ) && ew_fives_is_open( $a ) && ew_fives_sold_out( $a ) ? 1 : 0,
	);
	foreach ( $keys as $k ) {
		$words[ $k ] = (string) $a[ $k ];
	}
	$words += function_exists( 'ew_optin_words' ) ? ew_optin_words( 'fives', $a ) : array();

	$info   = '<svg aria-hidden="true" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><circle cx="12" cy="12" r="10"/><line x1="12" y1="11" x2="12" y2="17"/><circle cx="12" cy="7.5" r="0.6" fill="currentColor"/></svg>';
	$pencil = '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24"><path d="M4 20h4L19 9l-4-4L4 16v4z" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linejoin="round"/><path d="M13.5 6.5l4 4" fill="none" stroke="currentColor" stroke-width="1.6"/></svg>';
	$tick   = '<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24"><path d="M6 12.5l4 4 8-9" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$chev   = '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24"><path d="M9 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/></svg>';
	$share  = '<svg aria-hidden="true" width="20" height="20" viewBox="0 0 24 24"><path d="M12 3v12M7 8l5-5 5 5" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"/><path d="M5 13v6a2 2 0 002 2h10a2 2 0 002-2v-6" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round"/></svg>';

	$head = $join ? str_replace( '{team}', $team, (string) $a['join_title'] ) : (string) $a['form_title'];
	$sold = ! empty( $words['sold'] );
	if ( $sold && ! $join ) {
		$head = (string) $a['sold_title'];
	}

	$h = '<section class="ewf" data-page="' . (int) ( $post ? $post->ID : 0 ) . '">';

	// The countdown, over the card on the first step.
	$h .= '<div class="ewf-count" data-ewf-count>';
	$h .= '<p class="ewf-count-h" data-ewf-count-h>' . esc_html( $a['opens_label'] ) . '</p><div class="ewf-count-row">';
	foreach ( array( 'd' => 'unit_days', 'h' => 'unit_hrs', 'm' => 'unit_min', 's' => 'unit_sec' ) as $u => $f ) {
		$h .= '<div class="ewf-count-box"><span class="ewf-count-n" data-ewf-' . $u . '>--</span><span class="ewf-count-u">' . esc_html( $a[ $f ] ) . '</span></div>';
	}
	$h .= '</div></div>';

	$h .= '<form class="ewf-form" data-view="email" novalidate>';
	$h .= '<div class="ewf-bar" aria-hidden="true"><span></span><span></span><span></span></div>';
	if ( $code && ! $join ) {
		$h .= '<p class="ewf-err ewf-bad">' . esc_html( $a['bad_team'] ) . '</p>';
	}

	// Step one: email.
	if ( $sold && ! $join ) {
		$h .= '<p class="ewf-lead ewf-sold-lead">' . esc_html( $a['sold_lead'] ) . '</p>';
	}
	$h .= ew_optin_step_one( 'ewf', array_merge( $a, array( 'form_title' => $head ), $sold && ! $join ? array( 'send' => $a['waitlist_btn'] ) : array() ) );
	$h .= '<p class="ewf-lead" data-ewf-waited hidden>' . esc_html( $a['waitlisted'] ) . '</p>';
	if ( '' !== trim( (string) $a['legal'] ) ) {
		$h .= '<p class="ewf-legal">' . esc_html( $a['legal'] ) . ' <button type="button" class="ewf-i" aria-label="' . esc_attr( $a['legal_tip'] ) . '" aria-expanded="false" data-ewf-i>' . $info . '</button></p>';
		$h .= '<p class="ewf-tip" data-ewf-tip hidden>' . esc_html( $a['legal_tip'] ) . ( '' !== trim( (string) $a['legal_url'] ) ? ' <a href="' . esc_url( $a['legal_url'] ) . '">' . esc_html( $a['legal_link'] ) . '</a>' : '' ) . '</p>';
	}

	// Step two: your details.
	$h .= '<div class="ewf-two" data-ewo-two hidden>';
	$h .= '<p class="ewf-head">' . esc_html( $a['details_title'] ) . '</p>';
	$h .= '<label class="ewf-lab" for="ewfName">' . esc_html( $a['name_label'] ) . '</label><input class="ewf-in" id="ewfName" type="text" autocomplete="name" data-ewo-save="name">';
	$h .= '<label class="ewf-lab" for="ewfPhone">' . esc_html( $a['phone_label'] ) . '</label><input class="ewf-in" id="ewfPhone" type="tel" autocomplete="tel" data-ewo-save="phone">';
	if ( '' !== trim( (string) $a['phone_note'] ) ) {
		$h .= '<p class="ewf-note">' . esc_html( $a['phone_note'] ) . '</p>';
	}
	$h .= '<p class="ewf-err" role="alert" data-ewf-err2></p>';
	$h .= '<button type="submit" class="ewf-btn" data-ewf-details>' . esc_html( $a['send2'] ) . '</button>';
	$h .= '</div>';

	// Step three: start or join.
	$h .= '<div class="ewf-pane" data-ewf-pane="choose" hidden>';
	$h .= '<p class="ewf-head">' . esc_html( $a['choose_title'] ) . '</p>';
	$h .= '<button type="button" class="ewf-btn" data-ewf-new>' . esc_html( $a['new_btn'] ) . '</button>';
	$h .= '<p class="ewf-note">' . esc_html( $a['new_note'] ) . '</p>';
	$h .= '<button type="button" class="ewf-btn ewf-ghost" data-ewf-go="code">' . esc_html( $a['join_btn'] ) . '</button>';
	$h .= '<p class="ewf-note">' . esc_html( $a['join_note'] ) . '</p>';
	$h .= '<p class="ewf-err" role="alert" data-ewf-err3></p>';
	$h .= '</div>';

	// Joining: the code.
	$h .= '<div class="ewf-pane" data-ewf-pane="code" hidden>';
	$h .= '<p class="ewf-head">' . esc_html( $a['code_title'] ) . '</p>';
	$h .= '<label class="ewf-lab" for="ewfCode">' . esc_html( $a['code_label'] ) . '</label><input class="ewf-in ewf-code-in" id="ewfCode" type="text" autocomplete="off" autocapitalize="characters" spellcheck="false" maxlength="12" placeholder="' . esc_attr( $a['code_hint'] ) . '">';
	$h .= '<p class="ewf-note">' . esc_html( $a['code_note'] ) . '</p>';
	$h .= '<p class="ewf-err" role="alert" data-ewf-err4></p>';
	$h .= '<button type="button" class="ewf-btn" data-ewf-find>' . esc_html( $a['find'] ) . '</button>';
	$h .= '</div>';

	// Joining: is it the right team?
	$h .= '<div class="ewf-pane" data-ewf-pane="check" hidden>';
	$h .= '<p class="ewf-head" data-ewf-check-name></p>';
	$h .= '<p class="ewf-lead">' . esc_html( $a['check_lead'] ) . '</p>';
	$h .= '<div class="ewf-pitch" data-ewf-pitch></div>';
	$h .= '<p class="ewf-err" role="alert" data-ewf-err5></p>';
	$h .= '<button type="button" class="ewf-btn" data-ewf-join>' . esc_html( $a['join_send'] ) . '</button>';
	$h .= '<button type="button" class="ewf-btn ewf-ghost" data-ewf-go="code">' . esc_html( $a['not_mine'] ) . '</button>';
	$h .= '</div>';

	// Your team.
	$h .= '<div class="ewf-pane" data-ewf-pane="team" hidden>';
	$h .= '<div class="ewf-name"><p class="ewf-head" data-ewf-team-name></p><button type="button" class="ewf-pen" data-ewf-pen aria-label="' . esc_attr( $a['task_name'] ) . '" hidden>' . $pencil . '</button></div>';
	$h .= '<div class="ewf-rename" data-ewf-rename hidden><input class="ewf-in" type="text" maxlength="40" data-ewf-rename-in aria-label="' . esc_attr( $a['task_name'] ) . '"><div class="ewf-rename-row"><button type="button" class="ewf-btn" data-ewf-rename-save>' . esc_html( $a['rename_save'] ) . '</button><button type="button" class="ewf-btn ewf-ghost" data-ewf-rename-cancel>' . esc_html( $a['rename_cancel'] ) . '</button></div><p class="ewf-err" role="alert" data-ewf-err6></p></div>';
	$h .= '<div class="ewf-tasks" data-ewf-tasks hidden>';
	$h .= '<p class="ewf-done" data-ewf-done></p><div class="ewf-meter"><span data-ewf-meter></span></div>';
	$h .= '<button type="button" class="ewf-task" data-ewf-task="name"><span class="ewf-dot">' . $tick . '</span><span class="ewf-task-t">' . esc_html( $a['task_name'] ) . '</span><span class="ewf-task-s"></span>' . $chev . '</button>';
	$h .= '<button type="button" class="ewf-task" data-ewf-task="invite"><span class="ewf-dot">' . $tick . '</span><span class="ewf-task-t">' . esc_html( $a['task_invite'] ) . '</span><span class="ewf-task-s" data-ewf-joined></span>' . $chev . '</button>';
	$h .= '</div>';
	$h .= '<p class="ewf-lead" data-ewf-in-lead hidden>' . esc_html( $a['in_lead'] ) . '</p>';
	// Once places open: where the team stands.
	$h .= '<div class="ewf-state" data-ewf-state hidden>';
	$h .= '<p class="ewf-state-h" data-ewf-state-h></p><p class="ewf-state-s" data-ewf-state-s></p>';
	$h .= '<div class="ewf-rows" data-ewf-rows></div>';
	$h .= '<p class="ewf-state-s" data-ewf-state-note></p>';
	$h .= '<button type="button" class="ewf-btn ewf-ghost" data-ewf-remind hidden>' . esc_html( $a['remind_btn'] ) . '</button>';
	$h .= '<button type="button" class="ewf-btn ewf-ghost" data-ewf-waitlist hidden>' . esc_html( $a['waitlist_btn'] ) . '</button>';
	$h .= '<p class="ewf-state-s" data-ewf-state-msg></p>';
	$h .= '</div>';
	$h .= '<button type="button" class="ewf-btn" data-ewf-claim hidden>' . esc_html( $a['claim_btn'] ) . '</button>';
	$h .= '<p class="ewf-note ewf-mid" data-ewf-refund-note hidden>' . esc_html( $a['refund_note'] ) . '</p>';
	$h .= '<p class="ewf-count-p" data-ewf-count-p></p>';
	$h .= '<div class="ewf-pitch" data-ewf-pitch></div>';
	$h .= '<p class="ewf-squad">' . esc_html( $a['squad_note'] ) . '</p>';
	$h .= '<button type="button" class="ewf-btn ewf-white" data-ewf-invite>' . $share . esc_html( $a['invite_btn'] ) . '</button>';
	$h .= '<p class="ewf-copied" data-ewf-copied hidden></p>';
	$h .= '</div>';

	// Claiming a place: who pays.
	$h .= '<div class="ewf-pane" data-ewf-pane="claim" hidden>';
	$h .= '<p class="ewf-head">' . esc_html( $a['claim_title'] ) . '</p>';
	$h .= '<p class="ewf-lead" data-ewf-claim-sub></p>';
	$h .= '<p class="ewf-note ewf-claim-lead" data-ewf-claim-lead></p>';
	$h .= '<div class="ewf-need" data-ewf-need hidden><p class="ewf-state-h" data-ewf-need-h></p><p class="ewf-state-s">' . esc_html( $a['need_lead'] ) . '</p>';
	$h .= '<button type="button" class="ewf-btn ewf-white" data-ewf-need-invite>' . $share . esc_html( $a['invite_btn'] ) . '</button>';
	$h .= '<button type="button" class="ewf-btn ewf-ghost" data-ewf-need-close>' . esc_html( $a['not_now'] ) . '</button></div>';
	$h .= '<div data-ewf-opts>';
	$h .= '<label class="ewf-opt"><input type="radio" name="ewfWho" value="me" checked><span class="ewf-opt-t">' . esc_html( $a['pay_me'] ) . '</span><span class="ewf-opt-p" data-ewf-p-me></span></label>';
	$h .= '<label class="ewf-opt" data-ewf-opt-all><input type="radio" name="ewfWho" value="all"><span class="ewf-opt-t">' . esc_html( $a['pay_all'] ) . '</span><span class="ewf-opt-p" data-ewf-p-all></span></label>';
	$h .= '<div class="ewf-total"><span>' . esc_html( $a['today'] ) . '</span><span data-ewf-total></span></div>';
	$h .= '<p class="ewf-err" role="alert" data-ewf-err7></p>';
	$h .= '<button type="button" class="ewf-btn" data-ewf-pay>' . esc_html( $a['pay_btn'] ) . '</button>';
	$h .= '<button type="button" class="ewf-skip" data-ewf-go="team">' . esc_html( $a['not_now'] ) . '</button>';
	$h .= '</div></div>';
	$h .= '</form>';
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

/** The 5-a-side booking a finished claim ("bid.key") belongs to, or 0. */
function ew_fives_me( $req ) {
	$id = function_exists( 'ew_optin_owner' ) ? ew_optin_owner( $req ) : 0;
	return ( $id && 'fives' === get_post_meta( $id, '_ewt_status', true ) ) ? $id : 0;
}

add_action( 'rest_api_init', function () {
	/* Start a team, or join one. */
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
				return new WP_REST_Response( array( 'message' => $a['bad_code'] ), 400 );
			}
			$name  = trim( sanitize_text_field( (string) $req->get_param( 'name' ) ) );
			$name  = ( '' !== $name && function_exists( 'ew_person_name' ) ) ? ew_person_name( $name ) : $name;
			$bid   = function_exists( 'ew_optin_claim' ) ? ew_optin_claim( $req ) : 0;
			$email = $bid ? (string) get_post_meta( $bid, '_ewt_email', true ) : sanitize_email( (string) $req->get_param( 'email' ) );
			$phone = trim( sanitize_text_field( (string) $req->get_param( 'phone' ) ) );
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
				// Somebody already in this team, joining again, is the same player.
				$here = array_merge( array( $cap ), ew_fives_players( $join ) );
				foreach ( $here as $pid ) {
					if ( 0 === strcasecmp( (string) get_post_meta( $pid, '_ewt_email', true ), $email ) && $pid !== $bid ) {
						if ( $bid ) {
							wp_delete_post( $bid, true );
						}
						return ew_fives_answer( $pid );
					}
				}
				$team = (string) get_post_meta( $cap, '_ewt_team', true );
			} else {
				$team = ew_fives_new_name( (string) $a['team_prefix'] );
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
				'name'   => $name,
				'email'  => $email,
				'phone'  => $phone,
				'event'  => (string) $a['event'],
				'page'   => $post->ID,
				'url'    => get_permalink( $post ),
				'lines'  => $team,
				'total'  => 0,
				'status' => 'fives',
				'hook'   => (string) $a['crm_hook'],
				'team'   => $team,
			);
			if ( $cap ) {
				$meta['fives_role'] = 'player';
				$meta['team_code']  = $join;
				$meta['extra']      = '5-a-side player';
			} else {
				$meta['fives_role'] = 'captain';
				$meta['team_code']  = ew_fives_new_code();
				// No limit while teams register: the 32 places are only taken when places open and teams pay.
				$meta['fives_list'] = 'registered';
				$meta['extra']      = '5-a-side team';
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

	/* A team by its code: enough to check it is the right one. */
	register_rest_route( 'eastwood/v1', '/fives/team', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$cap = ew_fives_team( (string) $req->get_param( 'code' ) );
			if ( ! $cap ) {
				$post = get_post( (int) $req->get_param( 'page' ) );
				$a    = $post ? ew_fives_block_on( $post ) : ew_fives_defaults();
				return new WP_REST_Response( array( 'message' => $a ? $a['bad_code'] : '' ), 404 );
			}
			$info = ew_fives_info( $cap );
			unset( $info['link'] );
			return array( 'team' => $info );
		},
	) );

	/* Your own team, coming back to the page. */
	register_rest_route( 'eastwood/v1', '/fives/me', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$id = ew_fives_me( $req );
			if ( ! $id ) {
				return new WP_REST_Response( array( 'ok' => 0 ), 404 );
			}
			return ew_fives_answer( $id, true );
		},
	) );

	/* A new name for the team, by whoever started it. */
	register_rest_route( 'eastwood/v1', '/fives/rename', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$id = ew_fives_me( $req );
			if ( ! $id || 'captain' !== get_post_meta( $id, '_ewt_fives_role', true ) ) {
				return new WP_REST_Response( array( 'message' => 'not yours' ), 403 );
			}
			$post = get_post( (int) get_post_meta( $id, '_ewt_page', true ) );
			$a    = $post ? ew_fives_block_on( $post ) : null;
			$a    = $a ? $a : ew_fives_defaults();
			$name = trim( sanitize_text_field( (string) $req->get_param( 'name' ) ) );
			$name = function_exists( 'mb_substr' ) ? mb_substr( $name, 0, 40 ) : substr( $name, 0, 40 );
			if ( '' === $name ) {
				return new WP_REST_Response( array( 'message' => $a['need_team'] ), 400 );
			}
			$code = (string) get_post_meta( $id, '_ewt_team_code', true );
			foreach ( array_merge( array( $id ), ew_fives_players( $code ) ) as $pid ) {
				update_post_meta( $pid, '_ewt_team', $name );
				update_post_meta( $pid, '_ewt_lines', $name );
			}
			update_post_meta( $id, '_ewt_fives_named', '1' );
			return ew_fives_answer( $id );
		},
	) );
} );

/** What the page needs once someone is in: their team, and their claim to come back with. */
function ew_fives_answer( $id, $check = false ) {
	if ( $check && function_exists( 'ew_fives_settle' ) && ew_fives_sq_ready() ) {
		ew_fives_settle( $id );
	}
	$out  = function_exists( 'ew_optin_finished' ) ? ew_optin_finished( $id ) : array( 'ok' => 1 );
	$code = (string) get_post_meta( $id, '_ewt_team_code', true );
	$cap  = 'captain' === get_post_meta( $id, '_ewt_fives_role', true ) ? $id : ew_fives_team( $code );
	$out['role'] = (string) get_post_meta( $id, '_ewt_fives_role', true );
	$out['team'] = $cap ? ew_fives_info( $cap ) : null;
	$out['pay']  = function_exists( 'ew_fives_pay_state' ) ? ew_fives_pay_state( $id ) : null;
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
	echo '<p>' . esc_html( sprintf( 'Teams registered: %d.', count( $caps ) ) ) . '</p>';
	echo '<table class="widefat striped"><thead><tr><th>#</th><th>Team</th><th>Status</th><th>Captain</th><th>Email</th><th>Mobile</th><th>Players joined</th><th>Invite link</th><th>Entered</th><th>Paid for</th></tr></thead><tbody>';
	$n = 0;
	foreach ( $caps as $id ) {
		$n++;
		$code    = (string) get_post_meta( $id, '_ewt_team_code', true );
		$players = array();
		foreach ( ew_fives_players( $code ) as $pid ) {
			$players[] = (string) get_post_meta( $pid, '_ewt_name', true );
		}
		$lst  = (string) get_post_meta( $id, '_ewt_fives_list', true );
		$list = 'place' === $lst ? 'Place secured' : ( 'out' === $lst ? 'No place (refunded)' : ( 'waiting' === $lst ? 'Waiting list' : 'Registered' ) );
		echo '<tr><td>' . (int) $n . '</td>';
		echo '<td><strong>' . esc_html( (string) get_post_meta( $id, '_ewt_team', true ) ) . '</strong></td>';
		echo '<td>' . esc_html( $list ) . '</td>';
		echo '<td><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( (string) get_post_meta( $id, '_ewt_name', true ) ) . '</a></td>';
		echo '<td>' . esc_html( (string) get_post_meta( $id, '_ewt_email', true ) ) . '</td>';
		echo '<td>' . esc_html( (string) get_post_meta( $id, '_ewt_phone', true ) ) . '</td>';
		echo '<td>' . esc_html( count( $players ) . ( $players ? ': ' . implode( ', ', $players ) : '' ) ) . '</td>';
		echo '<td><code>' . esc_html( ew_fives_link( $id ) ) . '</code></td>';
		echo '<td>' . esc_html( get_the_date( 'j M, H:i', $id ) ) . '</td>';
		$paid = function_exists( 'ew_fives_covered' ) ? count( array_filter( ew_fives_members( $id ), 'ew_fives_covered' ) ) : 0;
		echo '<td>' . esc_html( $paid . ' of ' . ( count( $players ) + 1 ) ) . '</td></tr>';
	}
	if ( ! $caps ) {
		echo '<tr><td colspan="10">No teams yet.</td></tr>';
	}
	echo '</tbody></table>';
	if ( function_exists( 'ew_fives_admin_square' ) ) {
		ew_fives_admin_square();
	}
	echo '</div>';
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
.ewf{font-family:"Instrument Sans",system-ui,sans-serif;color:#fff;max-width:640px;margin:0 auto}
.ewf *{box-sizing:border-box}
.ewf [hidden]{display:none!important}
.ewf .ewf-count{margin:0 0 18px}
.ewf .ewf-count-h{margin:0 0 10px;font-size:12px;font-weight:700;letter-spacing:.14em;text-transform:uppercase;color:#fff}
.ewf .ewf-count-row{display:grid;grid-template-columns:repeat(4,1fr);gap:8px}
.ewf .ewf-count-box{display:flex;flex-direction:column;align-items:center;padding:8px 0 10px;border:1px solid rgba(255,255,255,.16);border-radius:8px;background:rgba(255,255,255,.08)}
.ewf .ewf-count-n{font-family:Anton,Impact,sans-serif;font-size:36px;line-height:40px;color:#fff}
.ewf .ewf-count-u{font-size:10px;font-weight:700;letter-spacing:.12em;text-transform:uppercase;color:rgba(255,255,255,.6)}
.ewf-form{background:#0b0b0b;color:#fff;border-radius:10px;padding:16px 16px 24px}
.ewf .ewf-head{margin:0 0 14px;font-family:Anton,Impact,sans-serif;font-size:26px;line-height:30px;text-transform:uppercase;color:#fff}
.ewf-bar{display:flex;gap:8px;margin:0 0 16px}
.ewf-bar span{flex:1;height:4px;border-radius:2px;background:#3a3a3c}
.ewf-form[data-view="email"] .ewf-bar span:nth-child(1),.ewf-form[data-view="details"] .ewf-bar span:nth-child(-n+2),.ewf-form[data-view="choose"] .ewf-bar span,.ewf-form[data-view="code"] .ewf-bar span,.ewf-form[data-view="check"] .ewf-bar span,.ewf-form[data-view="team"] .ewf-bar span{background:#fff}
.ewf .ewf-lab{display:block;margin:14px 0 6px;font-size:12px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#fff}
.ewf .ewf-in{width:100%;height:46px;border:1px solid #3d3d3f;border-radius:8px;background:#161616;color:#fff;font:inherit;font-size:16px;padding:0 14px}
.ewf .ewf-in::placeholder{color:#7c7c82}
.ewf .ewf-in:focus{outline:none;border-color:rgba(255,255,255,.7)}
.ewf .ewf-code-in{text-transform:uppercase;letter-spacing:.08em}
.ewf .ewf-err{margin:10px 0 0;min-height:1.2em;font-size:14px;color:#ff6b6b}
.ewf .ewf-err:empty{display:none}
.ewf .ewf-bad{margin:0 0 12px}
.ewf .ewf-btn{display:flex;align-items:center;justify-content:center;gap:10px;width:100%;height:48px;margin-top:14px;border:0;border-radius:8px;background:#CC0000;color:#fff;font-family:Anton,Impact,sans-serif;font-size:20px;letter-spacing:.01em;text-transform:uppercase;cursor:pointer;text-decoration:none}
.ewf .ewf-btn[disabled]{opacity:.6;cursor:default}
.ewf .ewf-ghost{background:transparent;border:1.5px solid #fff}
.ewf .ewf-white{background:#fff;color:#000;font-family:"Instrument Sans",system-ui,sans-serif;font-size:16px;font-weight:700;text-transform:none;height:52px}
.ewf .ewf-note{margin:8px 0 0;font-size:13px;line-height:18px;color:rgba(255,255,255,.65)}
.ewf .ewf-lead{margin:-4px 0 12px;font-size:15px;line-height:22px;font-weight:700;color:#fff}
.ewf .ewf-legal{margin:14px 0 0;font-size:13px;line-height:1.6;color:#9a9aa3}
.ewf .ewf-i{background:none;border:0;padding:0;color:#9a9aa3;cursor:pointer;vertical-align:-2px}
.ewf .ewf-tip{margin:6px 0 0;font-size:13px;line-height:1.5;color:#9a9aa3}
.ewf .ewf-tip a{color:#fff}
.ewf-form:not([data-view="email"]) .ewf-legal,.ewf-form:not([data-view="email"]) .ewf-tip,.ewf-form:not([data-view="email"]) .ewf-bad{display:none}
.ewf .ewf-name{display:flex;align-items:flex-start;gap:10px}
.ewf .ewf-name .ewf-head{margin-bottom:12px}
.ewf .ewf-pen{flex:none;margin-top:4px;padding:0;border:0;background:none;color:#fff;cursor:pointer}
.ewf .ewf-rename{margin:0 0 14px}
.ewf .ewf-rename-row{display:grid;grid-template-columns:1fr 1fr;gap:8px}
.ewf .ewf-done{margin:0 0 8px;font-size:13px;font-weight:700;color:#fff}
.ewf .ewf-meter{height:4px;border-radius:2px;background:rgba(255,255,255,.15);margin:0 0 6px;overflow:hidden}
.ewf .ewf-meter span{display:block;height:100%;width:0;background:#fff;border-radius:2px;transition:width .3s}
.ewf .ewf-task{display:flex;align-items:center;gap:14px;width:100%;padding:16px 0;border:0;border-bottom:1px solid rgba(255,255,255,.12);background:none;color:#fff;font:inherit;text-align:left;cursor:pointer}
.ewf .ewf-dot{flex:none;display:flex;align-items:center;justify-content:center;width:24px;height:24px;border-radius:50%;border:2px solid #fff;color:transparent}
.ewf .ewf-task-t{flex:1;font-size:16px;line-height:22px;font-weight:700}
.ewf .ewf-task-s{font-size:13px;font-weight:500;color:rgba(255,255,255,.55)}
.ewf .ewf-task > svg{flex:none;color:rgba(255,255,255,.55)}
.ewf .ewf-task.is-done .ewf-dot{background:#fff;color:#000}
.ewf .ewf-task.is-done .ewf-task-t{font-weight:500;color:rgba(255,255,255,.55);text-decoration:line-through}
.ewf .ewf-tasks{margin:0 0 20px}
.ewf .ewf-count-p{margin:16px 0 8px;font-size:15px;font-weight:700;color:#fff}
.ewf .ewf-pitch{position:relative;width:100%;aspect-ratio:366/340;border-radius:12px;background:#2A8049;overflow:hidden}
.ewf .ewf-pitch:before{content:"";position:absolute;inset:12px;border:1.5px solid rgba(255,255,255,.35);border-radius:4px}
.ewf .ewf-pitch:after{content:"";position:absolute;left:12px;right:12px;top:50%;height:1.5px;background:rgba(255,255,255,.35)}
.ewf .ewf-circle{position:absolute;left:50%;top:50%;width:20%;aspect-ratio:1;border:1.5px solid rgba(255,255,255,.35);border-radius:50%;transform:translate(-50%,-50%)}
.ewf .ewf-spot{position:absolute;width:88px;margin-left:-44px;margin-top:-24px;display:flex;flex-direction:column;align-items:center;gap:4px}
.ewf .ewf-av{display:flex;align-items:center;justify-content:center;width:48px;height:48px;border-radius:50%;background:#CC0000;border:2px solid #fff;color:#fff;font-weight:700;font-size:15px}
.ewf .ewf-av.is-empty{background:rgba(255,255,255,.08);border:1.5px dashed rgba(255,255,255,.4);color:rgba(255,255,255,.4);font-size:22px;font-weight:400}
.ewf .ewf-av.is-next{background:rgba(255,255,255,.18);border-color:rgba(255,255,255,.85);color:rgba(255,255,255,.85)}
.ewf .ewf-spot-n{font-size:12px;line-height:16px;font-weight:700;color:#fff;text-align:center;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;max-width:88px}
.ewf .ewf-squad{margin:12px 0 0;text-align:center;font-size:14px;line-height:20px;color:rgba(255,255,255,.75)}
.ewf .ewf-copied{margin:10px 0 0;text-align:center;font-size:14px;color:#fff;overflow-wrap:anywhere}
.ewf .ewf-state{margin:0 0 16px;padding:14px 14px 16px;border:1px solid rgba(255,255,255,.16);border-radius:8px}
.ewf .ewf-state-h{margin:0;font-family:Anton,Impact,sans-serif;font-size:22px;line-height:26px;text-transform:uppercase;color:#fff}
.ewf .ewf-state-s{margin:6px 0 0;font-size:14px;line-height:20px;color:rgba(255,255,255,.75)}
.ewf .ewf-state-s:empty{display:none}
.ewf .ewf-rows{margin:10px 0 0}
.ewf .ewf-row{display:flex;align-items:center;gap:12px;padding:10px 0;border-top:1px solid rgba(255,255,255,.12)}
.ewf .ewf-row-av{flex:none;display:flex;align-items:center;justify-content:center;width:34px;height:34px;border-radius:50%;background:#CC0000;border:2px solid #fff;font-size:12px;font-weight:700;color:#fff}
.ewf .ewf-row-n{flex:1;font-size:15px;font-weight:700;color:#fff}
.ewf .ewf-row-s{font-size:13px;color:rgba(255,255,255,.55)}
.ewf .ewf-row-s.is-paid{color:#fff;font-weight:700}
.ewf .ewf-mid{text-align:center}
.ewf .ewf-need{margin:4px 0 0;padding:14px;border:1px solid rgba(255,255,255,.16);border-radius:8px}
.ewf .ewf-claim-lead{margin:0 0 14px}
.ewf .ewf-opt{display:flex;align-items:center;gap:12px;padding:16px 14px;margin:0 0 10px;border:1.5px solid #3d3d3f;border-radius:8px;cursor:pointer}
.ewf .ewf-opt:has(input:checked){border-color:#fff}
.ewf .ewf-opt input{width:18px;height:18px;margin:0;accent-color:#CC0000}
.ewf .ewf-opt-t{flex:1;font-size:16px;font-weight:700;color:#fff}
.ewf .ewf-opt-p{font-family:Anton,Impact,sans-serif;font-size:20px;color:#fff}
.ewf .ewf-total{display:flex;justify-content:space-between;margin:14px 0 0;padding:12px 0 0;border-top:1px solid rgba(255,255,255,.12);font-size:15px;font-weight:700;color:#fff}
.ewf .ewf-skip{display:block;margin:12px auto 0;border:0;background:none;color:#9a9aa3;font:inherit;font-size:15px;text-decoration:underline;cursor:pointer;padding:4px 8px}
.ewf-form,.ewf .ewf-count{scroll-margin-top:100px}
@media (max-width:420px){.ewf .ewf-spot{width:70px;margin-left:-35px}.ewf .ewf-av{width:40px;height:40px;font-size:13px}.ewf .ewf-count-n{font-size:30px;line-height:34px}}
CSS;
}

function ew_fives_js() {
	return <<<'JS'
(function(){
 var root = document.querySelector('.ewf'); if(!root) return;
 var wordsEl = root.querySelector('.ewf-words'); if(!wordsEl) return;
 var W = JSON.parse(wordsEl.textContent), page = root.getAttribute('data-page');
 var form = root.querySelector('.ewf-form'), one = root.querySelector('[data-ewo-one]'), two = root.querySelector('[data-ewo-two]');
 var count = root.querySelector('[data-ewf-count]');
 var store = 'ewf:me:' + page;
 var me = null, found = '';
 function q(s){ return root.querySelector(s); }
 function pane(n){ return root.querySelector('[data-ewf-pane="' + n + '"]'); }
 function view(v){
  form.setAttribute('data-view', v);
  one.hidden = v !== 'email'; two.hidden = v !== 'details';
  ['choose','code','check','team','claim'].forEach(function(n){ pane(n).hidden = n !== v; });
  count.hidden = v !== 'email';
  if(v !== 'email'){ try{ form.scrollIntoView({behavior:'smooth', block:'start'}); }catch(e){} }
 }
 function val(id){ var el = root.querySelector('#' + id); return el ? el.value.trim() : ''; }
 function fill(s, map){ s = String(s); for(var k in map){ s = s.split('{' + k + '}').join(map[k]); } return s; }
 function call(method, path, body){
  var url = W.rest + path, opt = {method: method, headers: {'Content-Type':'application/json'}};
  if(method === 'GET'){ url += (url.indexOf('?') < 0 ? '?' : '&') + new URLSearchParams(body).toString(); }
  else { opt.body = JSON.stringify(body); }
  return fetch(url, opt).then(function(r){ return r.json().then(function(j){ return {ok: r.ok, j: j}; }, function(){ return {ok: false, j: {}}; }); });
 }

 /* The legal tip. */
 var ib = q('[data-ewf-i]'), tip = q('[data-ewf-tip]');
 if(ib && tip) ib.addEventListener('click', function(){ tip.hidden = !tip.hidden; ib.setAttribute('aria-expanded', tip.hidden ? 'false' : 'true'); });

 /* The countdown to places opening. */
 var opens = +W.opens || 0;
 function pad(n){ return n < 10 ? '0' + n : String(n); }
 function tick(){
  if(!opens) return;
  var left = Math.max(0, Math.floor((opens - Date.now()) / 1000));
  q('[data-ewf-d]').textContent = pad(Math.floor(left / 86400));
  q('[data-ewf-h]').textContent = pad(Math.floor(left % 86400 / 3600));
  q('[data-ewf-m]').textContent = pad(Math.floor(left % 3600 / 60));
  q('[data-ewf-s]').textContent = pad(left % 60);
  if(!left){ q('[data-ewf-count-h]').textContent = W.open_now; return; }
  setTimeout(tick, 1000);
 }
 tick();
 if(W.sold) count.hidden = true;

 /* The pitch: everyone in the team, then empty places up to the squad size. */
 var SPOTS = [[26,16],[50,16],[74,16],[38,38],[62,38],[38,64],[62,64],[26,86],[50,86],[74,86]];
 function pitch(el, players){
  el.innerHTML = '<span class="ewf-circle"></span>';
  var max = Math.max(+W.max || 10, players.length);
  for(var i = 0; i < max; i++){
   var at = SPOTS[i] || [50, 50], p = players[i];
   var s = document.createElement('div'); s.className = 'ewf-spot';
   s.style.left = at[0] + '%'; s.style.top = at[1] + '%';
   var av = document.createElement('div'); av.className = 'ewf-av' + (p ? '' : ' is-empty' + (i === players.length ? ' is-next' : ''));
   av.textContent = p ? p.i : '+'; s.appendChild(av);
   if(p){ var n = document.createElement('div'); n.className = 'ewf-spot-n'; n.textContent = p.n; s.appendChild(n); }
   el.appendChild(s);
  }
 }

 /* Your team. */
 function team(x){
  me = x; var t = x.team || {}, lead = x.role === 'captain';
  try{ localStorage.setItem(store, x.claim); }catch(e){}
  q('[data-ewf-team-name]').textContent = t.name || '';
  q('[data-ewf-pen]').hidden = !lead;
  q('[data-ewf-rename]').hidden = true;
  q('[data-ewf-tasks]').hidden = !lead;
  q('[data-ewf-in-lead]').hidden = lead;
  var min = +W.min || 5, n = t.count || 0, named = !!t.named, full = n >= min, done = (named ? 1 : 0) + (full ? 1 : 0);
  q('[data-ewf-done]').textContent = fill(W.done_of, {n: done, total: 2});
  q('[data-ewf-meter]').style.width = (done * 50) + '%';
  q('[data-ewf-task="name"]').classList.toggle('is-done', named);
  q('[data-ewf-task="invite"]').classList.toggle('is-done', full);
  q('[data-ewf-joined]').textContent = fill(W.joined, {n: n});
  q('[data-ewf-count-p]').textContent = n === 1 ? W.player_one : fill(W.players, {n: n});
  pitch(pane('team').querySelector('[data-ewf-pitch]'), t.players || []);
  state(x);
  view('team');
 }

 /* Once places open: claim, waiting for payments, secured, or full. */
 function money(p){ p = +p || 0; return '£' + (p % 1 ? p.toFixed(2) : String(p)); }
 function state(x){
  var P = x.pay || {}, t = x.team || {}, box = q('[data-ewf-state]'), claim = q('[data-ewf-claim]');
  var rows = q('[data-ewf-rows]'), remind = q('[data-ewf-remind]'), wl = q('[data-ewf-waitlist]');
  var map = {team: t.name || '', n: t.count || 0, min: P.min || W.min, paid: P.paid || 0, price: P.price || W.price};
  box.hidden = true; claim.hidden = true; remind.hidden = true; wl.hidden = true; rows.innerHTML = '';
  q('[data-ewf-refund-note]').hidden = true; q('[data-ewf-state-note]').textContent = ''; q('[data-ewf-state-msg]').textContent = '';
  if(!P.open) return;
  var h = q('[data-ewf-state-h]'), s = q('[data-ewf-state-s]');
  if(P.list === 'place'){
   box.hidden = false; h.textContent = W.secured_title; s.textContent = fill(W.secured_sub, map);
  } else if(P.list === 'out' || P.sold){
   box.hidden = false; h.textContent = W.full_title; s.textContent = fill(W.full_lead, map);
   if(P.refunded) q('[data-ewf-state-note]').textContent = fill(W.refunded, {amount: money(P.refunded / 100)});
   if(P.waiting) q('[data-ewf-state-msg]').textContent = W.waitlisted; else wl.hidden = false;
  } else if(P.paid > 0){
   box.hidden = false; h.textContent = W.wait_title; s.textContent = fill(W.wait_sub, map);
   q('[data-ewf-refund-note]').hidden = false;
   remind.hidden = false;
   if(!P.me_paid) claim.hidden = false;
  } else {
   claim.hidden = false;
  }
  if(!box.hidden && P.list !== 'out' && !P.sold){
   (P.rows || []).forEach(function(r){
    var d = document.createElement('div'); d.className = 'ewf-row';
    var av = document.createElement('span'); av.className = 'ewf-row-av'; av.textContent = r.i;
    var n = document.createElement('span'); n.className = 'ewf-row-n'; n.textContent = r.n + (r.me ? ' ' + W.you : '');
    var st = document.createElement('span'); st.className = 'ewf-row-s' + (r.paid ? ' is-paid' : ''); st.textContent = r.paid ? W.paid_label : W.unpaid_label;
    d.appendChild(av); d.appendChild(n); d.appendChild(st); rows.appendChild(d);
   });
  }
 }

 /* Claim: pay for yourself, or for everyone not yet paid for. */
 function claimView(){
  var P = me.pay || {}, t = me.team || {}, price = +P.price || +W.price || 5;
  var left = (P.rows || []).filter(function(r){ return !r.paid; }).length;
  q('[data-ewf-claim-sub]').textContent = fill(W.claim_sub, {team: t.name || '', n: t.count || 0});
  q('[data-ewf-claim-lead]').textContent = fill(W.claim_lead, {price: price});
  q('[data-ewf-p-me]').textContent = money(price);
  q('[data-ewf-p-all]').textContent = money(price * left);
  q('[data-ewf-opt-all]').hidden = left < 2;
  var need = (t.count || 0) < (+P.min || +W.min || 5);
  q('[data-ewf-need]').hidden = !need;
  q('[data-ewf-need-h]').textContent = fill(W.need_title, {min: P.min || W.min});
  q('[data-ewf-opts]').hidden = need;
  root.querySelector('input[name=ewfWho][value=me]').checked = true;
  total();
  q('[data-ewf-err7]').textContent = '';
  view('claim');
 }
 function total(){
  var all = root.querySelector('input[name=ewfWho][value=all]').checked;
  q('[data-ewf-total]').textContent = (all ? q('[data-ewf-p-all]') : q('[data-ewf-p-me]')).textContent;
 }
 root.querySelectorAll('input[name=ewfWho]').forEach(function(r){ r.addEventListener('change', total); });
 q('[data-ewf-claim]').addEventListener('click', claimView);
 q('[data-ewf-need-close]').addEventListener('click', function(){ view('team'); });
 q('[data-ewf-need-invite]').addEventListener('click', function(){ invite(); });
 q('[data-ewf-pay]').addEventListener('click', function(){
  var b = this, err = q('[data-ewf-err7]'), who = root.querySelector('input[name=ewfWho][value=all]').checked ? 'all' : 'me';
  b.disabled = true; err.textContent = '';
  call('POST', '/pay', {claim: me.claim, who: who}).then(function(x){
   if(!x.ok || !x.j.url){ b.disabled = false; err.textContent = (x.j && x.j.message) || W.failed; return; }
   location.href = x.j.url;
  }).catch(function(){ b.disabled = false; err.textContent = W.failed; });
 });
 q('[data-ewf-remind]').addEventListener('click', function(){
  var b = this; b.disabled = true;
  call('POST', '/remind', {claim: me.claim}).then(function(x){ q('[data-ewf-state-msg]').textContent = (x.j && x.j.message) || W.reminded; }).catch(function(){ b.disabled = false; });
 });
 q('[data-ewf-waitlist]').addEventListener('click', function(){
  var b = this; b.disabled = true;
  call('POST', '/wait', {claim: me.claim}).then(function(x){ if(x.ok){ b.hidden = true; q('[data-ewf-state-msg]').textContent = W.waitlisted; } else b.disabled = false; }).catch(function(){ b.disabled = false; });
 });

 /* Steps one and two: email, then you. */
 var O = window.ewOptin ? ewOptin(root, W, {open: function(o){
  if(W.sold && !W.join){
   call('POST', '/wait', {bid: o.bid, key: o.key}).then(function(x){
    if(x.ok){ if(O.done) O.done(); one.hidden = true; two.hidden = true; q('[data-ewf-waited]').hidden = false; }
   });
   one.hidden = false; two.hidden = true; return;
  }
  view('details');
 }}) : {bid: 0, key: '', email: ''};
 var err2 = q('[data-ewf-err2]');
 function you(){ return {page: page, bid: O.bid, key: O.key, email: O.email, name: val('ewfName'), phone: val('ewfPhone')}; }
 function enter(code, btn, err){
  var body = you(); if(code) body.join = code; else body['new'] = 1;
  btn.disabled = true; err.textContent = '';
  call('POST', '', body).then(function(x){
   btn.disabled = false;
   if(!x.ok){ err.textContent = (x.j && x.j.message) || W.failed; return; }
   if(O.done) O.done();
   team(x.j);
  }).catch(function(){ btn.disabled = false; err.textContent = W.failed; });
 }
 form.addEventListener('submit', function(e){
  e.preventDefault();
  if(form.getAttribute('data-view') !== 'details') return;
  err2.textContent = '';
  if(!val('ewfName')){ err2.textContent = W.need_name; return; }
  if(val('ewfPhone').replace(/\D/g,'').length < 10){ err2.textContent = W.need_phone; return; }
  if(W.join){ enter(W.join, q('[data-ewf-details]'), err2); return; }
  view('choose');
 });

 /* Step three: start one, or join one. */
 q('[data-ewf-new]').addEventListener('click', function(){ enter('', this, q('[data-ewf-err3]')); });
 root.querySelectorAll('[data-ewf-go]').forEach(function(b){ b.addEventListener('click', function(){ view(b.getAttribute('data-ewf-go')); try{ q('#ewfCode').focus(); }catch(e){} }); });
 var err4 = q('[data-ewf-err4]'), findBtn = q('[data-ewf-find]');
 function find(){
  var code = val('ewfCode').toLowerCase().replace(/[^a-z0-9]/g, '');
  err4.textContent = '';
  if(!code){ err4.textContent = W.bad_code; return; }
  findBtn.disabled = true;
  call('GET', '/team', {code: code, page: page}).then(function(x){
   findBtn.disabled = false;
   if(!x.ok || !x.j.team){ err4.textContent = (x.j && x.j.message) || W.bad_code; return; }
   found = code;
   q('[data-ewf-check-name]').textContent = x.j.team.name;
   pitch(pane('check').querySelector('[data-ewf-pitch]'), x.j.team.players || []);
   view('check');
  }).catch(function(){ findBtn.disabled = false; err4.textContent = W.failed; });
 }
 findBtn.addEventListener('click', find);
 q('#ewfCode').addEventListener('keydown', function(e){ if(e.key === 'Enter'){ e.preventDefault(); find(); } });
 q('[data-ewf-join]').addEventListener('click', function(){ enter(found, this, q('[data-ewf-err5]')); });

 /* Renaming, by whoever started the team. */
 var box = q('[data-ewf-rename]'), rin = q('[data-ewf-rename-in]'), err6 = q('[data-ewf-err6]');
 function rename(){ if(!me || me.role !== 'captain') return; rin.value = (me.team && me.team.name) || ''; err6.textContent = ''; box.hidden = false; try{ rin.focus(); rin.select(); }catch(e){} }
 q('[data-ewf-pen]').addEventListener('click', rename);
 q('[data-ewf-task="name"]').addEventListener('click', rename);
 q('[data-ewf-rename-cancel]').addEventListener('click', function(){ box.hidden = true; });
 function save(){
  var name = rin.value.trim(), b = q('[data-ewf-rename-save]');
  if(!name){ err6.textContent = W.need_team; return; }
  b.disabled = true;
  call('POST', '/rename', {claim: me.claim, name: name}).then(function(x){
   b.disabled = false;
   if(!x.ok){ err6.textContent = (x.j && x.j.message) || W.failed; return; }
   team(x.j);
  }).catch(function(){ b.disabled = false; err6.textContent = W.failed; });
 }
 q('[data-ewf-rename-save]').addEventListener('click', save);
 rin.addEventListener('keydown', function(e){ if(e.key === 'Enter'){ e.preventDefault(); save(); } });

 /* Inviting: the phone's own share sheet, or the link copied. */
 var copied = q('[data-ewf-copied]');
 function invite(){
  if(!me || !me.team) return;
  var t = me.team, text = fill(W.invite_msg, {team: t.name, link: t.link, code: t.code});
  if(navigator.share){ navigator.share({text: text}).catch(function(){}); return; }
  var show = function(){ copied.textContent = W.copied + ': ' + t.link; copied.hidden = false; };
  try{ navigator.clipboard.writeText(text).then(show, show); }catch(e){ show(); }
 }
 q('[data-ewf-invite]').addEventListener('click', invite);
 q('[data-ewf-task="invite"]').addEventListener('click', invite);

 /* Coming back: straight to your team. */
 var kept = ''; try{ kept = localStorage.getItem(store) || ''; }catch(e){}
 if(kept){
  call('GET', '/me', {claim: kept}).then(function(x){
   if(!x.ok || !x.j.team){ try{ localStorage.removeItem(store); }catch(e){} return; }
   if(W.join && x.j.team.code.toLowerCase() !== W.join) return;
   team(x.j);
  }).catch(function(){});
 }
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
	wp_enqueue_style( 'ewc-fonts', 'https://fonts.googleapis.com/css2?family=Anton&family=Instrument+Sans:wght@400;500;600;700&display=swap', array(), null ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
	wp_register_style( 'ew-fives', false, array(), EW_FWP_VERSION );
	wp_enqueue_style( 'ew-fives' );
	wp_add_inline_style( 'ew-fives', ew_fives_css() );
	wp_register_script( 'ew-fives', '', array(), EW_FWP_VERSION, true );
	wp_enqueue_script( 'ew-fives' );
	wp_add_inline_script( 'ew-fives', ( function_exists( 'ew_optin_js' ) ? ew_optin_js() : '' ) . ew_fives_js() );
}, 22 );
