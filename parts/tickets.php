<?php
/**
 * Event tickets: cards, a basket, and Stripe's own payment form on our page.
 *
 * [eastwood_tickets event="Peaky Blinders Night" title="Get your tickets"]
 * Basic ticket | 10 | | Entry from 7pm; Four vintage races; Casino tables from 9pm
 * Ticket with food | | Most popular | Everything in the basic ticket; Food on the night
 * [/eastwood_tickets]
 *
 * One ticket type per line: name | price in pounds | small tag | what is
 * included, separated by semicolons | places it uses (blank = 1; a table
 * of ten is 10). cap="160" on the block limits the places sold in total,
 * counted from paid Stripe bookings for this page.
 *
 * One card can be the featured one: feature="3" picks the third line, then
 * banner="Drinks on us" runs across its top, stamp="10" with
 * stamp_small="Seats" draws the round stamp, and bonus_head="On the house"
 * with bonus="10 pints; 2 bottles of wine" draws the drinks panel (a line
 * mentioning wine gets the bottle, anything else the pint glass).
 *
 * Any card can also take two more columns on its line:
 *   ... | seats | banner across the top | panel
 * The banner is an outline (the featured card's banner stays solid). The
 * panel is "Heading > item; item", e.g. "Plus > Food on the night": a
 * number or the first word is drawn big, the rest small, with an icon
 * picked from the words. icons="1" puts a small drawn icon at the start of
 * each included line on card 1 (a list of card numbers, e.g. "1,2"). A blank price shows the "to be
 * confirmed" wording and the ticket cannot be added until a price is set.
 *
 * Every word the block shows is a field or a line on the block, so a person
 * changes prices and wording in Elementor. Prices are read again on the
 * server from the page itself when someone checks out -- the browser only
 * says which tickets and how many, never what they cost.
 *
 * Money goes through Stripe's embedded Checkout: Stripe draws the card form
 * inside our page and card details never touch this site. The keys are the
 * Ventures Stripe keys held by ew_stripe_creds(); nothing secret is in here.
 *
 * @package eastwood-fwp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/* --- Keys ---------------------------------------------------------- */

/** The Ventures Stripe keys, from the one place the site keeps them. */
function ew_tix_pk() {
	return function_exists( 'ew_stripe_creds' ) ? (string) ( ew_stripe_creds()['publishable'] ?? '' ) : '';
}
function ew_tix_sk() {
	return function_exists( 'ew_stripe_creds' ) ? (string) ( ew_stripe_creds()['secret'] ?? '' ) : '';
}

/* --- The block -------------------------------------------------------- */

/** The ticket types written in a block body. */
function ew_tix_lines( $content ) {
	$out = array();
	foreach ( ew_hb_lines( (string) $content ) as $line ) {
		$b = array_map( 'trim', explode( '|', $line ) );
		if ( '' === (string) ( $b[0] ?? '' ) ) {
			continue;
		}
		$raw   = preg_replace( '/[^0-9.]/', '', (string) ( $b[1] ?? '' ) );
		$price = '' === $raw ? 0 : (int) round( (float) $raw * 100 );
		// A price written as Free (or 0) is a free place: it can be chosen and booked, with no card.
		$free  = 0 === $price && ( 'free' === strtolower( trim( (string) ( $b[1] ?? '' ) ) ) || '' !== $raw );
		$out[] = array(
			'name'  => (string) $b[0],
			'pence' => $price,
			'free'  => $free,
			// The most one booking can take (1 for a sign-up such as the grotto); 0 for no limit.
			'max'   => max( 0, (int) ( $b[7] ?? 0 ) ),
			'tag'   => (string) ( $b[2] ?? '' ),
			'inc'   => array_values( array_filter( array_map( 'trim', explode( ';', (string) ( $b[3] ?? '' ) ) ) ) ),
			'seats' => max( 1, (int) ( $b[4] ?? 1 ) ),
			'flag'  => (string) ( $b[5] ?? '' ),
			'panel' => (string) ( $b[6] ?? '' ),
		);
	}
	return $out;
}

/** Places already paid for on this page, from Stripe (kept two minutes). */
function ew_tix_sold( $page_id ) {
	$key  = 'ewt_sold_' . (int) $page_id;
	$sold = get_transient( $key );
	if ( false !== $sold ) {
		return (int) $sold;
	}
	$sk = ew_tix_sk();
	if ( '' === $sk ) {
		return 0;
	}
	$sold  = 0;
	$after = '';
	for ( $n = 0; $n < 20; $n++ ) {
		$url = 'https://api.stripe.com/v1/checkout/sessions?limit=100&status=complete' . ( $after ? '&starting_after=' . rawurlencode( $after ) : '' );
		$res = wp_remote_get( $url, array( 'timeout' => 15, 'headers' => array( 'Authorization' => 'Bearer ' . $sk ) ) );
		if ( is_wp_error( $res ) ) {
			return $sold;
		}
		$j = json_decode( (string) wp_remote_retrieve_body( $res ), true );
		foreach ( (array) ( $j['data'] ?? array() ) as $cs ) {
			if ( (string) ( $cs['metadata']['page'] ?? '' ) === (string) (int) $page_id && ( function_exists( 'ew_tix_is_paid' ) ? ew_tix_is_paid( $cs ) : 'paid' === ( $cs['payment_status'] ?? '' ) ) ) {
				$sold += (int) ( $cs['metadata']['seats'] ?? 0 );
			}
			$after = (string) $cs['id'];
		}
		if ( empty( $j['has_more'] ) ) {
			break;
		}
	}
	set_transient( $key, $sold, 2 * MINUTE_IN_SECONDS );
	return $sold;
}

/** A small line icon chosen from the words it sits next to. */
function ew_tix_icon( $words, $size = 30 ) {
	$w     = strtolower( (string) $words );
	$paths = array(
		'wine'   => 'M10 2h4v4.5c0 1 2 2.2 2 4.5V21a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V11c0-2.3 2-3.5 2-4.5zM8 13h8',
		'pint'   => 'M6 4h10l-1.2 16H7.2zM6.3 8h9.4M16 9h2a2 2 0 0 1 2 2v3a2 2 0 0 1-2 2h-2.6',
		'food'   => 'M3 18h18M4.5 18a7.5 7.5 0 0 1 15 0M12 10.5V8M10.5 8h3M4 21h16',
		'clock'  => 'M12 3.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17zM12 7v5l3 2',
		'race'   => 'M5 21V4M5 4h12l-2.5 4L17 12H5',
		'casino' => 'M12 3.5a8.5 8.5 0 1 0 0 17 8.5 8.5 0 0 0 0-17zM12 8a4 4 0 1 0 0 8 4 4 0 0 0 0-8zM12 3.5v3M12 17.5v3M3.5 12h3M17.5 12h3',
		'ticket' => 'M3 8a2 2 0 0 0 2-2h14a2 2 0 0 0 2 2v2a2 2 0 0 0 0 4v2a2 2 0 0 0-2 2H5a2 2 0 0 0-2-2v-2a2 2 0 0 0 0-4z',
	);
	$key = '';
	foreach ( array(
		'wine'   => '/wine/',
		'pint'   => '/pint|beer|lager|drink/',
		'food'   => '/food|meal|dinner|buffet/',
		'race'   => '/race/',
		'casino' => '/casino|roulette|blackjack|poker/',
		'clock'  => '/entry|doors|\d\s*(am|pm)\b/',
		'ticket' => '/ticket|everything/',
	) as $k => $re ) {
		if ( preg_match( $re, $w ) ) {
			$key = $k;
			break;
		}
	}
	if ( '' === $key ) {
		return '';
	}
	return '<svg width="' . (int) $size . '" height="' . (int) $size . '" viewBox="0 0 24 24" aria-hidden="true"><path d="' . $paths[ $key ] . '"/></svg>';
}

/** A boxed panel: a small heading, then items with a big number or word. */
function ew_tix_panel( $head, $items ) {
	$items = array_filter( array_map( 'trim', explode( ';', (string) $items ) ) );
	if ( ! $items ) {
		return '';
	}
	$h = '<div class="ewt-bonus">';
	if ( '' !== trim( (string) $head ) ) {
		$h .= '<p class="ewt-bonus-head">' . esc_html( trim( $head ) ) . '</p>';
	}
	$h .= '<div class="ewt-drinks">';
	foreach ( $items as $d ) {
		if ( preg_match( '/^(\d+)\s*(.*)$/', $d, $m ) || preg_match( '/^(\S+)\s*(.*)$/', $d, $m ) ) {
			$big   = $m[1];
			$small = $m[2];
		} else {
			$big   = $d;
			$small = '';
		}
		$h .= '<div class="ewt-drink">' . ew_tix_icon( $d ) . '<div><strong>' . esc_html( $big ) . '</strong>' . ( '' !== $small ? '<em>' . esc_html( $small ) . '</em>' : '' ) . '</div></div>';
	}
	return $h . '</div></div>';
}

function ew_tix_money( $pence ) {
	return '£' . ( 0 === $pence % 100 ? number_format( $pence / 100 ) : number_format( $pence / 100, 2 ) );
}

function ew_tix_shortcode( $atts, $content = null ) {
	$a = shortcode_atts( array(
		'event'    => '',
		// The day of the event, YYYY-MM-DD. The morning after, anything tied
		// to this page by an ewx-before-/ewx-after- class flips (event-dates.php).
		'date'     => '',
		'kicker'   => 'Tickets',
		'title'    => 'Get your tickets',
		'sub'      => '',
		'note'     => '',
		'each'     => 'each',
		'tbc'      => '£ TBC',
		'soon'     => 'Coming soon',
		'checkout' => 'Checkout',
		'co_title' => 'Your booking',
		'loading'  => 'Loading the payment form…',
		'off'      => 'Online booking opens soon.',
		'thanks'   => 'You are in. Your receipt is on its way to your email.',
		'cap'      => '',
		'promos'   => '',
		'stripe_products' => '',
		'soldout'  => 'Sold out',
		'feature'     => '',
		'banner'      => '',
		'stamp'       => '',
		'stamp_small' => '',
		'bonus_head'  => '',
		'bonus'       => '',
		'icons'       => '',
		'name_label'  => 'Name',
		// A name the booking is for (food tokens: the child's), asked for
		// above the email and required whenever the label is set.
		'child_label' => '',
		'child_need'  => '',
		// Set child_add to switch the block from one name to a list of them.
		'child_add'    => '',
		'child_help'   => '',
		'child_remove' => 'Remove',
		'email_label' => 'Email · your tickets are sent here',
		'continue'    => 'Continue to payment',
		'need'        => 'Please add your email.',
		'crm_hook'    => '',
		'greeting'    => '',
		'upsell'        => '',
		'upsell_title'  => '',
		'upsell_sub'    => '',
		'upsell_button' => 'Add',
		'upsell_note'   => '',
		'upsell_skip'   => '',
		'upsell_done'   => 'Added to your booking.',
		// The last page, after paying: the tickets in the app. The ticket
		// reads its day and time from these, or else from the sub line.
		'app_title'     => 'Your tickets are in the app',
		'ticket_sub'    => '',
		'ticket_date'   => '',
		'ticket_time'   => '',
		// Set by a page that sells for more than one event (food tokens);
		// sent back with the checkout so the server prices the right one.
		'ev'            => '',
		// layout="card": the tickets as one white card of rows (the Christmas
		// Special), to sit in a page's top section beside its heading.
		// addons and match name line numbers (1, 2 ...) drawn as an add-on row
		// or as the dark match row with the two crests.
		'layout'        => '',
		'addons'        => '',
		'match'         => '',
		'home_crest'    => '',
		'away_crest'    => '',
		'free_word'     => 'Free',
		'register'      => 'Register',
		'registered'    => 'Added',
		'total_label'   => 'Total',
		'free_go'       => 'Get my tickets',
		// The card layout's steps. family names the family ticket's line:
		// add-ons need it. Then the email in the same card, then who's coming.
		'family'        => '',
		'need_family'   => '',
		'card_go'       => 'Continue',
		'kids_title'    => "Who's coming?",
		'kids_sub'      => '',
		'kids_child'    => 'Child',
		'kids_name'     => 'First name',
		'kids_dob'      => 'Date of birth',
		'kids_pick'     => 'Pick one or both',
		'kids_add'      => '+ Add a child',
		'kids_max'      => '6',
		'kids_need'     => 'Please add each child and tick what they are doing.',
		'enq_title'     => '',
		'enq_text'      => '',
		'enq_button'    => '',
		'enq_url'       => '',
		// fixed="1" (card layout): the lines are already chosen, one of each,
		// with no plus/minus or Register button (one product, Buy now). The
		// button then reads checkout, and continue once the email is open.
		'fixed'         => '',
		// A "who is it for" choice in the email step (gift_label). Picking the
		// second option marks the booking a gift; gift_word is added to its line.
		'gift_label'    => '',
		'gift_me'       => 'For me',
		'gift_yes'      => 'It is a gift',
		'gift_word'     => 'a gift',
	), $atts, 'eastwood_tickets' );

	// Once the event is over there is nothing to book.
	if ( function_exists( 'ew_event_is_past' ) && function_exists( 'ew_event_this_page' ) ) {
		$me = ew_event_this_page();
		if ( '' !== $me && ew_event_is_past( $me ) ) {
			return '';
		}
	}

	$tix = ew_tix_lines( $content );
	if ( ! $tix ) {
		return '';
	}

	$page = get_the_ID();
	$paid = isset( $_GET['ewt_paid'] ); // phpcs:ignore WordPress.Security.NonceVerification
	if ( $paid ) {
		delete_transient( 'ewt_sold_' . (int) $page );
	}
	$cap  = (int) $a['cap'];
	$left = $cap > 0 ? max( 0, $cap - ew_tix_sold( $page ) ) : PHP_INT_MAX;

	$card = 'card' === $a['layout'];
	$h  = '<section class="ewt' . ( $card ? ' ewt-cardform' : '' ) . '" id="tickets" data-free="' . esc_attr( $a['free_word'] ) . '" data-free-go="' . esc_attr( $a['free_go'] ) . '" data-page="' . (int) $page . '" data-rest="' . esc_url( rest_url( 'eastwood/v1/tickets/checkout' ) ) . '"';
	$h .= '' !== $a['ev'] ? ' data-ev="' . esc_attr( $a['ev'] ) . '"' : '';
	$h .= ' data-pk="' . esc_attr( ew_tix_pk() ) . '" data-off="' . esc_attr( $a['off'] ) . '" data-loading="' . esc_attr( $a['loading'] ) . '" data-need="' . esc_attr( $a['need'] ) . '" data-child-need="' . esc_attr( $a['child_need'] ) . '" data-done="' . esc_attr( $a['upsell_done'] ) . '">';
	$freeb = ew_tix_free_back( $page );
	if ( $freeb ) {
		$app = function_exists( 'ew_tix_inapp' ) ? ew_tix_inapp( (string) $a['app_title'], ew_tix_event_ticket( $a, $freeb ), $freeb ) : '';
		$h  .= '' !== $app ? '<div class="ewt-after ewt-inapp">' . $app . '</div>' : '<div class="ewt-after"><p class="ewt-thanks">' . esc_html( $a['thanks'] ) . '</p></div>';
	}
	if ( $paid ) {
		$after = function_exists( 'ew_tix_after_pay' ) ? ew_tix_after_pay( $page, $a, sanitize_text_field( wp_unslash( $_GET['ewt_paid'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
		$h    .= '' !== $after ? $after : '<p class="ewt-thanks">' . esc_html( $a['thanks'] ) . '</p>';
	}
	if ( $card ) {
		$h .= ew_tix_cardform( $a, $tix, $left );
	} else {
	if ( '' !== $a['kicker'] ) {
		$h .= '<p class="ewt-kick">' . esc_html( $a['kicker'] ) . '</p>';
	}
	$h .= '<h2 class="ewt-title">' . esc_html( $a['title'] ) . '</h2>';
	if ( '' !== $a['sub'] ) {
		$h .= '<p class="ewt-sub">' . esc_html( $a['sub'] ) . '</p>';
	}
	$iconed = array_map( 'intval', array_filter( array_map( 'trim', explode( ',', (string) $a['icons'] ) ) ) );
	$h .= '<div class="ewt-grid ewt-n' . min( 4, count( $tix ) ) . '">';
	foreach ( $tix as $i => $t ) {
		$on  = $t['pence'] > 0 || $t['free'];
		$out  = $on && $left < $t['seats'];
		$feat = (int) $a['feature'] === $i + 1;
		$flag = $feat ? (string) $a['banner'] : $t['flag'];
		$h .= '<div class="ewt-card' . ( $on && ! $out ? '' : ' ewt-off' ) . ( $feat ? ' ewt-feat' : '' ) . ( '' !== $flag ? ' ewt-has-banner' : '' ) . ( ! $feat && '' !== $flag ? ' ewt-flagged' : '' ) . '" data-i="' . (int) $i . '" data-p="' . (int) $t['pence'] . '" data-max="' . (int) $t['max'] . '" data-n="' . esc_attr( $t['name'] ) . '">';
		if ( '' !== $flag ) {
			$h .= '<p class="ewt-banner' . ( $feat ? '' : ' ewt-banner-line' ) . '">' . esc_html( $flag ) . '</p>';
		}
		if ( $feat && '' !== $a['stamp'] ) {
			$h .= '<p class="ewt-stamp">' . ( '' !== $a['stamp_small'] ? '<small>' . esc_html( $a['stamp_small'] ) . '</small>' : '' ) . '<b>' . esc_html( $a['stamp'] ) . '</b></p>';
		}
		$h .= '<p class="ewt-tag">' . esc_html( $t['tag'] ) . '</p>';
		$h .= '<h3 class="ewt-name">' . esc_html( $t['name'] ) . '</h3>';
		$h .= '<p class="ewt-price">' . esc_html( $t['free'] ? $a['free_word'] : ( $on ? ew_tix_money( $t['pence'] ) : $a['tbc'] ) ) . ( $t['pence'] > 0 && '' !== $a['each'] ? '<small>' . esc_html( $a['each'] ) . '</small>' : '' ) . '</p>';
		if ( $feat && '' !== trim( $a['bonus'] ) ) {
			$h .= ew_tix_panel( $a['bonus_head'], $a['bonus'] );
		} elseif ( '' !== $t['panel'] ) {
			$pp  = explode( '>', $t['panel'], 2 );
			$h  .= isset( $pp[1] ) ? ew_tix_panel( $pp[0], $pp[1] ) : ew_tix_panel( '', $pp[0] );
		}
		if ( $t['inc'] ) {
			$withi = in_array( $i + 1, $iconed, true );
			$h    .= '<ul class="ewt-inc' . ( $withi ? ' ewt-inc-icons' : '' ) . '">';
			foreach ( $t['inc'] as $li ) {
				$h .= '<li>' . ( $withi ? ew_tix_icon( $li, 20 ) : '' ) . '<span>' . esc_html( $li ) . '</span></li>';
			}
			$h .= '</ul>';
		}
		if ( $out ) {
			$h .= '<div class="ewt-qty ewt-soon">' . esc_html( $a['soldout'] ) . '</div>';
		} elseif ( $on ) {
			$h .= '<div class="ewt-qty"><button type="button" data-d="-1" aria-label="One fewer">−</button><span>0</span><button type="button" data-d="1" aria-label="One more">+</button></div>';
		} else {
			$h .= '<div class="ewt-qty ewt-soon">' . esc_html( $a['soon'] ) . '</div>';
		}
		$h .= '</div>';
	}
	$h .= '</div>';
	if ( '' !== $a['note'] ) {
		$h .= '<p class="ewt-note">' . esc_html( $a['note'] ) . '</p>';
	}
	}
	$h .= '<div class="ewt-co" hidden><h3 class="ewt-co-title">' . esc_html( $a['co_title'] ) . '</h3><div class="ewt-lines"></div>';
	$h .= '<form class="ewt-who" novalidate>';
	if ( '' !== trim( $a['child_label'] ) ) {
		if ( '' === trim( $a['child_add'] ) ) {
			$h .= '<label><span>' . esc_html( $a['child_label'] ) . '</span><input type="text" name="child" autocomplete="off" maxlength="60" required></label>';
		} else {
			$h .= '<div class="ewt-kids" data-max="6" data-remove="' . esc_attr( $a['child_remove'] ) . '">';
			$h .= '<span class="ewt-kidsLab">' . esc_html( $a['child_label'] ) . '</span>';
			$h .= '<div class="ewt-kidRows"><div class="ewt-kidRow">'
				. '<input type="text" name="kids[]" autocomplete="off" maxlength="60" required>'
				. '<button type="button" class="ewt-kidX" aria-label="' . esc_attr( $a['child_remove'] ) . '" hidden>&times;</button>'
				. '</div></div>';
			$h .= '<button type="button" class="ewt-kidAdd">' . esc_html( $a['child_add'] ) . '</button>';
			if ( '' !== trim( $a['child_help'] ) ) {
				$h .= '<p class="ewt-kidHelp">' . esc_html( $a['child_help'] ) . '</p>';
			}
			$h .= '</div>';
		}
	}
	$h .= '<label><span>' . esc_html( $a['email_label'] ) . '</span><input type="email" name="email" autocomplete="email" required></label>';
	$h .= '<button type="submit" class="ewt-go">' . esc_html( $a['continue'] ) . '</button></form>';
	$h .= '<div class="ewt-mount"></div><p class="ewt-msg"></p></div>';
	$h .= '<div class="ewt-bar' . ( $card ? ' ewt-bar-card' : '' ) . '"><div class="ewt-bar-in"><span class="ewt-bar-lines"></span><span class="ewt-bar-tot">£0</span><button type="button" class="ewt-go">' . esc_html( $a['checkout'] ) . '</button></div></div>';
	$h .= '</section>';
	return $h;
}
add_shortcode( 'eastwood_tickets', 'ew_tix_shortcode' );

/**
 * The card layout's rules on a checkout: an add-on needs the family ticket
 * (field family, its line number), and each add-on is booked for the
 * children ticked for it (sent as children: name, dob, picks). Returns null
 * for a block that is not the card layout or names no family ticket.
 */
function ew_tix_card_rules( $block, $tix, $items, $req ) {
	$f = $block['fields'];
	if ( 'card' !== (string) ( $f['layout'] ?? '' ) || '' === trim( (string) ( $f['family'] ?? '' ) ) ) {
		return null;
	}
	$fam    = ew_tix_nums( $f['family'] );
	$fam    = $fam ? $fam[0] : -1;
	$addons = ew_tix_nums( $f['addons'] ?? '' );
	$famq   = max( 0, (int) ( $items[ $fam ] ?? 0 ) );
	$want   = array();
	foreach ( $addons as $i ) {
		if ( (int) ( $items[ $i ] ?? 0 ) > 0 ) {
			$want[] = $i;
		}
		$items[ $i ] = 0;
	}
	if ( $want && ! $famq ) {
		return new WP_Error( 'ewt_family', (string) ( $f['need_family'] ?? 'Add a family ticket first.' ), array( 'status' => 400 ) );
	}
	$max      = max( 1, (int) ( $f['kids_max'] ?? 6 ) ) * max( 1, $famq );
	$children = array();
	$names    = array();
	foreach ( (array) $req->get_param( 'children' ) as $c ) {
		$c    = (array) $c;
		$name = trim( sanitize_text_field( (string) ( $c['name'] ?? '' ) ) );
		if ( '' === $name ) {
			continue;
		}
		$name = function_exists( 'ew_person_name' ) ? ew_person_name( mb_substr( $name, 0, 60 ) ) : mb_substr( $name, 0, 60 );
		$dob  = (string) ( $c['dob'] ?? '' );
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $dob, $m ) || ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[1] < 2000 || $dob > current_time( 'Y-m-d' ) ) {
			$dob = '';
		}
		$picks = array();
		foreach ( (array) ( $c['picks'] ?? array() ) as $p ) {
			$p = (int) $p;
			if ( in_array( $p, $want, true ) ) {
				$picks[]          = $tix[ $p ]['name'];
				$names[ $p ][]    = $name;
				$items[ $p ]      = (int) ( $items[ $p ] ?? 0 ) + 1;
			}
		}
		$children[] = array( 'name' => $name, 'dob' => $dob, 'picks' => $picks );
		if ( count( $children ) >= $max ) {
			break;
		}
	}
	if ( $want && ! $names ) {
		return new WP_Error( 'ewt_kids', (string) ( $f['kids_need'] ?? 'Please add each child and tick what they are doing.' ), array( 'status' => 400 ) );
	}
	return array( 'items' => $items, 'addons' => $addons, 'children' => $children, 'names' => $names );
}

/** The line numbers (1, 2 ...) written in a field such as addons="2,3", as indexes. */
function ew_tix_nums( $raw ) {
	return array_map( function ( $n ) {
		return (int) $n - 1;
	}, array_filter( array_map( 'trim', explode( ',', (string) $raw ) ), 'is_numeric' ) );
}

/** The tickets drawn as one white card of rows (layout="card"). */
function ew_tix_cardform( $a, $tix, $left ) {
	$adds  = ew_tix_nums( $a['addons'] );
	$match = ew_tix_nums( $a['match'] );
	$fam   = ew_tix_nums( $a['family'] );
	$qty   = '<div class="ewt-qty"><button type="button" data-d="-1" aria-label="One fewer">−</button><span>0</span><button type="button" data-d="1" aria-label="One more">+</button></div>';
	$rows  = '';
	$mrows = '';
	foreach ( $tix as $i => $t ) {
		$on   = $t['pence'] > 0 || $t['free'];
		$out  = $on && $left < $t['seats'];
		$add  = in_array( $i, $adds, true );
		$isM  = in_array( $i, $match, true );
		$isF  = in_array( $i, $fam, true );
		$cls  = 'ewt-card ewt-cf-row' . ( $add ? ' ewt-cf-add' : '' ) . ( $isM ? ' ewt-cf-match' : '' ) . ( $isF ? ' ewt-cf-fam' : '' ) . ( $on && ! $out ? '' : ' ewt-off' );
		$r    = '<div class="' . $cls . '" data-i="' . (int) $i . '" data-p="' . (int) $t['pence'] . '" data-max="' . (int) $t['max'] . '" data-n="' . esc_attr( $t['name'] ) . '">';
		if ( $isM ) {
			foreach ( array( $a['home_crest'], '', $a['away_crest'] ) as $k => $src ) {
				if ( 1 === $k ) {
					$r .= '<span class="ewt-cf-v">V</span>';
				} elseif ( '' !== $src ) {
					$r .= '<img class="ewt-cf-crest" src="' . esc_url( $src ) . '" alt="" loading="lazy">';
				}
			}
		}
		$r .= '<div class="ewt-cf-txt">';
		if ( '' !== $t['tag'] ) {
			$r .= '<p class="ewt-cf-tag">' . esc_html( $t['tag'] ) . '</p>';
		}
		$r .= '<p class="ewt-cf-name">' . ( $add ? '<span>+ </span>' : '' ) . esc_html( $t['name'] ) . '</p></div><div class="ewt-cf-act">';
		if ( $isM && $t['free'] ) {
			$r .= '<p class="ewt-cf-stamp">' . esc_html( $a['free_word'] ) . '</p>';
		} elseif ( ! $add ) {
			$r .= '<p class="ewt-cf-price">' . esc_html( $t['free'] ? $a['free_word'] : ( $t['pence'] > 0 ? ew_tix_money( $t['pence'] ) : $a['tbc'] ) ) . ( $t['pence'] > 0 && '' !== $a['each'] ? '<small>' . esc_html( $a['each'] ) . '</small>' : '' ) . '</p>';
		}
		if ( $out ) {
			$r .= '<p class="ewt-cf-soon">' . esc_html( $a['soldout'] ) . '</p>';
		} elseif ( '' !== $a['fixed'] ) {
			$r .= '';
		} elseif ( ! $on ) {
			$r .= '<p class="ewt-cf-soon">' . esc_html( $a['soon'] ) . '</p>';
		} elseif ( $add || 1 === $t['max'] ) {
			$r .= '<button type="button" class="ewt-reg" data-off="' . esc_attr( $a['register'] ) . '" data-on="' . esc_attr( $a['registered'] ) . '">' . esc_html( $a['register'] ) . '</button>';
		} else {
			$r .= $qty;
		}
		$r .= '</div></div>';
		if ( $add && '' !== $a['need_family'] ) {
			$r .= '<p class="ewt-cf-need" hidden>' . esc_html( $a['need_family'] ) . '</p>';
		}
		if ( $isM ) {
			$mrows .= $r;
		} else {
			$rows .= $r;
		}
	}
	$h  = '<div class="ewt-cf' . ( '' !== $a['fixed'] ? ' ewt-cf-fixed' : '' ) . '"' . ( '' !== $a['fixed'] ? ' data-fixed="1"' : '' ) . ' data-family="' . esc_attr( $fam ? $fam[0] : '' ) . '" data-match="' . esc_attr( $match ? $match[0] : '' ) . '" data-addons="' . esc_attr( implode( ',', $adds ) ) . '">';
	if ( '' !== $a['title'] ) {
		$h .= '<p class="ewt-cf-tab">' . esc_html( $a['title'] ) . '</p>';
	}
	// Step one: the tickets, then the email opening in the same card.
	$h .= '<div class="ewt-cf-s1">' . $mrows;
	$h .= '' !== $rows ? '<div class="ewt-cf-rows">' . $rows . '</div>' : '';
	if ( '' !== $a['total_label'] ) {
		$h .= '<div class="ewt-cf-tot"><p>' . esc_html( $a['total_label'] ) . '</p><p class="ewt-cf-sum">£0.00</p></div>';
	}
	$gift = '';
	if ( '' !== trim( $a['gift_label'] ) ) {
		$gift = '<div class="ewt-gift"><span>' . esc_html( $a['gift_label'] ) . '</span><div class="ewt-gift-seg">'
			. '<label><input type="radio" name="ewt_gift" value="" checked><b>' . esc_html( $a['gift_me'] ) . '</b></label>'
			. '<label><input type="radio" name="ewt_gift" value="1"><b>' . esc_html( $a['gift_yes'] ) . '</b></label></div></div>';
	}
	$h .= '<div class="ewt-cf-email" hidden>' . $gift . '<label><span>' . esc_html( $a['email_label'] ) . '</span><input type="email" name="email" autocomplete="email"></label></div>';
	$h .= '<button type="button" class="ewt-open" disabled' . ( '' !== $a['fixed'] ? ' data-next="' . esc_attr( $a['continue'] ) . '"' : '' ) . '>' . esc_html( $a['checkout'] ) . '</button>';
	if ( '' !== $a['note'] ) {
		$h .= '<p class="ewt-cf-note">' . esc_html( $a['note'] ) . '</p>';
	}
	$h .= '</div>';
	// Step two: who's coming, shown only when an add-on was registered.
	if ( $adds ) {
		$months = '';
		for ( $m = 1; $m <= 12; $m++ ) {
			$months .= '<option value="' . $m . '">' . esc_html( date_i18n( 'F', mktime( 0, 0, 0, $m, 1, 2000 ) ) ) . '</option>';
		}
		$days = '';
		for ( $d = 1; $d <= 31; $d++ ) {
			$days .= '<option value="' . $d . '">' . $d . '</option>';
		}
		$years = '';
		$now   = (int) current_time( 'Y' );
		for ( $y = $now; $y >= $now - 18; $y-- ) {
			$years .= '<option value="' . $y . '">' . $y . '</option>';
		}
		$picks = '';
		foreach ( $adds as $i ) {
			if ( ! empty( $tix[ $i ] ) ) {
				$picks .= '<button type="button" class="ewt-kid-pick" data-i="' . (int) $i . '"><i>+</i>' . esc_html( $tix[ $i ]['name'] ) . '</button>';
			}
		}
		$kid  = '<div class="ewt-kid"><p class="ewt-kid-lab">' . esc_html( $a['kids_child'] ) . ' <b></b></p>';
		$kid .= '<input type="text" class="ewt-kid-name" maxlength="60" autocomplete="off" placeholder="' . esc_attr( $a['kids_name'] ) . '">';
		$kid .= '<div class="ewt-kid-dob"><span>' . esc_html( $a['kids_dob'] ) . '</span><select class="ewt-kid-d"><option value="">Day</option>' . $days . '</select><select class="ewt-kid-m"><option value="">Month</option>' . $months . '</select><select class="ewt-kid-y"><option value="">Year</option>' . $years . '</select></div>';
		$kid .= '<p class="ewt-kid-lab ewt-kid-picklab">' . esc_html( $a['kids_pick'] ) . '</p><div class="ewt-kid-picks">' . $picks . '</div></div>';
		$h .= '<div class="ewt-cf-s2" hidden data-max="' . (int) $a['kids_max'] . '" data-need="' . esc_attr( $a['kids_need'] ) . '">';
		$h .= '<h3 class="ewt-cf-h">' . esc_html( $a['kids_title'] ) . '</h3>';
		if ( '' !== $a['kids_sub'] ) {
			$h .= '<p class="ewt-cf-sub">' . esc_html( $a['kids_sub'] ) . '</p>';
		}
		$h .= '<template class="ewt-kid-tpl">' . $kid . '</template><div class="ewt-kids-list"></div>';
		$h .= '<button type="button" class="ewt-kid-add">' . esc_html( $a['kids_add'] ) . '</button>';
		if ( '' !== $a['enq_title'] ) {
			$h .= '<div class="ewt-enq" hidden><p class="ewt-enq-t">' . esc_html( $a['enq_title'] ) . '</p>';
			$h .= '' !== $a['enq_text'] ? '<p class="ewt-enq-s">' . esc_html( $a['enq_text'] ) . '</p>' : '';
			$h .= '' !== $a['enq_button'] && '' !== $a['enq_url'] ? '<a class="ewt-enq-b" href="' . esc_url( $a['enq_url'] ) . '">' . esc_html( $a['enq_button'] ) . '</a>' : '';
			$h .= '</div>';
		}
		$h .= '<button type="button" class="ewt-open ewt-cf-go2">' . esc_html( $a['card_go'] ) . '</button></div>';
	}
	$h .= '<div class="ewt-cf-pay" hidden><div class="ewt-mount"></div></div><p class="ewt-cf-msg"></p>';
	$h .= '</div>';
	return $h;
}

/**
 * A free booking coming back to its page (?ewt_free=<id>.<key>): the
 * booking, if the key is its own and it was made on this page.
 */
function ew_tix_free_back( $page ) {
	$raw = isset( $_GET['ewt_free'] ) ? sanitize_text_field( wp_unslash( $_GET['ewt_free'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! preg_match( '/^(\d+)\.([A-Za-z0-9_-]+)$/', $raw, $m ) || ! function_exists( 'ew_booking_key' ) ) {
		return 0;
	}
	$bid = (int) $m[1];
	if ( 'ewt_booking' !== get_post_type( $bid ) || (int) get_post_meta( $bid, '_ewt_page', true ) !== (int) $page ) {
		return 0;
	}
	return hash_equals( (string) ew_booking_key( $bid ), $m[2] ) ? $bid : 0;
}

/* --- Checkout --------------------------------------------------------- */

/**
 * The tickets block on a page, read from the page itself.
 *
 * $ev names one event on a page that sells for more than one (food
 * tokens). Such a page has no [eastwood_tickets] of its own; the
 * ew_tix_block filter hands back the same shape -- fields and lines --
 * built from wherever that page keeps its prices, so the checkout below
 * stays the one checkout.
 */
function ew_tix_block_on( $post, $ev = '' ) {
	$found = null;
	$data  = json_decode( (string) get_post_meta( $post->ID, '_elementor_data', true ), true );
	if ( is_array( $data ) ) {
		$walk = function ( $nodes ) use ( &$walk, &$found ) {
			foreach ( (array) $nodes as $n ) {
				if ( $found ) {
					return;
				}
				$sc = (string) ( $n['settings']['shortcode'] ?? '' );
				if ( 0 === strpos( ltrim( $sc ), '[eastwood_tickets' ) ) {
					$found = ew_blocks_parse( $sc );
					return;
				}
				if ( ! empty( $n['elements'] ) ) {
					$walk( $n['elements'] );
				}
			}
		};
		$walk( $data );
	}
	if ( ! $found && preg_match( '/\[eastwood_tickets[^\]]*\].*?\[\/eastwood_tickets\]/s', (string) $post->post_content, $m ) ) {
		$found = ew_blocks_parse( $m[0] );
	}
	return apply_filters( 'ew_tix_block', $found, $post, (string) $ev );
}

add_action( 'rest_api_init', function () {
	/* Step one of the card layout: the email on its own, saved as a started booking. */
	register_rest_route( 'eastwood/v1', '/tickets/start', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$post = get_post( (int) $req->get_param( 'page' ) );
			if ( ! $post || 'publish' !== $post->post_status ) {
				return new WP_Error( 'ewt_page', 'No such event.', array( 'status' => 404 ) );
			}
			$block = ew_tix_block_on( $post, sanitize_key( (string) $req->get_param( 'ev' ) ) );
			if ( ! $block ) {
				return new WP_Error( 'ewt_block', 'This page sells no tickets.', array( 'status' => 404 ) );
			}
			$email = sanitize_email( (string) $req->get_param( 'email' ) );
			if ( ! is_email( $email ) ) {
				return new WP_Error( 'ewt_who', (string) ( $block['fields']['need'] ?? 'Please add your email.' ), array( 'status' => 400 ) );
			}
			$tix  = ew_tix_lines( $block['lines'] );
			$said = array();
			foreach ( (array) $req->get_param( 'items' ) as $i => $qty ) {
				$qty = max( 0, min( 50, (int) $qty ) );
				if ( $qty && ! empty( $tix[ (int) $i ] ) ) {
					$said[] = $qty . ' × ' . $tix[ (int) $i ]['name'];
				}
			}
			$bid = function_exists( 'ew_tix_carry' ) ? ew_tix_carry( $req ) : 0;
			if ( $bid ) {
				update_post_meta( $bid, '_ewt_email', $email );
				update_post_meta( $bid, '_ewt_lines', implode( ', ', $said ) );
			} else {
				$bid = ew_tix_booking_start( $post, (string) ( $block['fields']['event'] ?? get_the_title( $post ) ), '', $email, implode( ', ', $said ), 0, (string) ( $block['fields']['crm_hook'] ?? '' ), (string) ( $block['fields']['greeting'] ?? '' ) );
			}
			if ( ! $bid ) {
				return new WP_Error( 'ewt_save', 'Could not save the booking. Please try again.', array( 'status' => 500 ) );
			}
			// The event's own email wording (parts/event-mail.php), so even the one-hour reminder uses it.
			do_action( 'ew_tix_mail_fields', (int) $bid, $block );
			return array( 'bid' => $bid, 'key' => ew_tix_key( $bid ) );
		},
	) );

	register_rest_route( 'eastwood/v1', '/tickets/checkout', array(
		'methods'             => 'POST',
		'permission_callback' => '__return_true',
		'callback'            => function ( $req ) {
			$sk   = ew_tix_sk();
			$post = get_post( (int) $req->get_param( 'page' ) );
			if ( ! $post || 'publish' !== $post->post_status ) {
				return new WP_Error( 'ewt_page', 'No such event.', array( 'status' => 404 ) );
			}
			$ev    = sanitize_key( (string) $req->get_param( 'ev' ) );
			$block = ew_tix_block_on( $post, $ev );
			if ( ! $block ) {
				return new WP_Error( 'ewt_block', 'This page sells no tickets.', array( 'status' => 404 ) );
			}
			$tix   = ew_tix_lines( $block['lines'] );
			$event = (string) ( $block['fields']['event'] ?? get_the_title( $post ) );
			$name  = ew_person_name( sanitize_text_field( (string) $req->get_param( 'name' ) ) );
			$email = sanitize_email( (string) $req->get_param( 'email' ) );
			$child = ew_person_name( mb_substr( sanitize_text_field( (string) $req->get_param( 'child' ) ), 0, 60 ) );
			// A booking can name more than one child (food tokens: the pass covers them all).
			$kids = array();
			foreach ( (array) $req->get_param( 'kids' ) as $kid ) {
				$kid = ew_person_name( mb_substr( sanitize_text_field( (string) $kid ), 0, 60 ) );
				if ( '' !== $kid && ! in_array( $kid, $kids, true ) ) {
					$kids[] = $kid;
				}
				if ( count( $kids ) >= 6 ) {
					break;
				}
			}
			if ( $kids ) {
				$child = ew_booking_kids_say( $kids );
			} elseif ( '' !== $child ) {
				$kids = array( $child );
			}
			if ( '' !== trim( (string) ( $block['fields']['child_label'] ?? '' ) ) && '' === $child ) {
				return new WP_Error( 'ewt_child', (string) ( $block['fields']['child_need'] ?? '' ) ?: 'Please add the name.', array( 'status' => 400 ) );
			}
			if ( ! is_email( $email ) ) {
				return new WP_Error( 'ewt_who', (string) ( $block['fields']['need'] ?? 'Please add your email.' ), array( 'status' => 400 ) );
			}

			$body  = array(
				'ui_mode'                         => 'embedded_page',
				'mode'                            => 'payment',
				'return_url'                      => add_query_arg( array_filter( array( 'ewt_paid' => '{CHECKOUT_SESSION_ID}', 'ev' => $ev ) ), get_permalink( $post ) ) . '#tickets',
				'phone_number_collection[enabled]' => 'true',
				'metadata[page]'                  => (string) $post->ID,
				'metadata[event]'                 => $event,
			);
			if ( '' !== $ev ) {
				$body['metadata[ev]'] = $ev;
			}
			if ( '' !== $child ) {
				$body['metadata[child]'] = $child;
			}
			if ( '' !== (string) ( $block['fields']['kind'] ?? '' ) ) {
				$body['metadata[kind]'] = (string) $block['fields']['kind'];
			}
			$count = 0;
			$seats = 0;
			$k     = 0;
			$total = 0;
			$said  = array();
			$items = (array) $req->get_param( 'items' );
			// layout="card": add-ons come only with the family ticket, and each
			// add-on is booked for the children ticked for it on the next step.
			$card = ew_tix_card_rules( $block, $tix, $items, $req );
			if ( is_wp_error( $card ) ) {
				return $card;
			}
			if ( $card ) {
				$items = $card['items'];
			}
			foreach ( $items as $i => $qty ) {
				$i   = (int) $i;
				$qty = max( 0, min( 50, (int) $qty ) );
				if ( ! $qty || empty( $tix[ $i ] ) || ( $tix[ $i ]['pence'] <= 0 && empty( $tix[ $i ]['free'] ) ) ) {
					continue;
				}
				if ( $tix[ $i ]['max'] > 0 && ! ( $card && in_array( $i, $card['addons'], true ) ) ) {
					$qty = min( $qty, $tix[ $i ]['max'] );
				}
				$count += $qty;
				$seats += $qty * $tix[ $i ]['seats'];
				$total += $qty * $tix[ $i ]['pence'];
				$said[] = ( $card && isset( $card['names'][ $i ] ) ) ? $tix[ $i ]['name'] . ': ' . implode( ', ', $card['names'][ $i ] ) : $qty . ' × ' . $tix[ $i ]['name'];
				// A free place is in the booking but is not a line on the card payment.
				if ( $tix[ $i ]['pence'] <= 0 ) {
					continue;
				}
				$body[ "line_items[$k][quantity]" ]                          = (string) $qty;
				$body[ "line_items[$k][price_data][currency]" ]              = 'gbp';
				$body[ "line_items[$k][price_data][unit_amount]" ]           = (string) $tix[ $i ]['pence'];
				// A ticket can be tied to a Stripe product (field stripe_products, one prod_ id per ticket line,
				// in line order, separated by ;) so a discount code can be limited to that ticket alone.
				$prods = array_map( 'trim', explode( ';', (string) ( $block['fields']['stripe_products'] ?? '' ) ) );
				if ( ! empty( $prods[ $i ] ) && preg_match( '/^prod_[A-Za-z0-9]+$/', $prods[ $i ] ) ) {
					$body[ "line_items[$k][price_data][product]" ] = $prods[ $i ];
				} else {
					$body[ "line_items[$k][price_data][product_data][name]" ] = trim( $event . ' · ' . $tix[ $i ]['name'], ' ·' );
				}
				$k++;
			}
			// A gift (field gift_label, the second choice picked): said on its line.
			$is_gift = '' !== trim( (string) ( $block['fields']['gift_label'] ?? '' ) ) && '' !== (string) $req->get_param( 'gift' );
			if ( $is_gift ) {
				$gw   = (string) ( $block['fields']['gift_word'] ?? '' ) ?: 'a gift';
				$said = array_map( function ( $s ) use ( $gw ) {
					return $s . ' (' . $gw . ')';
				}, $said );
				$body['metadata[gift]'] = 'yes';
			}
			if ( ! $count || $count > 100 ) {
				return new WP_Error( 'ewt_qty', 'Choose between 1 and 100 tickets.', array( 'status' => 400 ) );
			}
			if ( $total > 0 && '' === $sk ) {
				return new WP_Error( 'ewt_off', 'Payments are not switched on.', array( 'status' => 503 ) );
			}
			$cap = (int) ( $block['fields']['cap'] ?? 0 );
			if ( $cap > 0 ) {
				delete_transient( 'ewt_sold_' . (int) $post->ID );
				$left = max( 0, $cap - ew_tix_sold( $post->ID ) );
				if ( $seats > $left ) {
					return new WP_Error( 'ewt_full', sprintf( 'Only %d places left. Take some tickets out and try again.', $left ), array( 'status' => 409 ) );
				}
			}
			$body['metadata[seats]'] = (string) $seats;
			// Stripe's own discount-code box (field promos="yes"). A code can take the total to £0;
			// the booking is still recorded and counted (ew_tix_is_paid).
			if ( in_array( strtolower( (string) ( $block['fields']['promos'] ?? '' ) ), array( 'yes', 'true', '1', 'on' ), true ) ) {
				$body['allow_promotion_codes'] = 'true';
			}

			// The booker is saved before the card form opens.
			$hook = (string) ( $block['fields']['crm_hook'] ?? '' );
			$bid  = function_exists( 'ew_tix_carry' ) ? ew_tix_carry( $req ) : 0;
			if ( $bid ) {
				update_post_meta( $bid, '_ewt_email', $email );
				update_post_meta( $bid, '_ewt_event', $event );
				update_post_meta( $bid, '_ewt_lines', implode( ', ', $said ) );
				update_post_meta( $bid, '_ewt_total', $total );
			} else {
				$bid = function_exists( 'ew_tix_booking_start' ) ? ew_tix_booking_start( $post, $event, $name, $email, implode( ', ', $said ), $total, $hook, (string) ( $block['fields']['greeting'] ?? '' ) ) : 0;
			}
			if ( $bid ) {
				// One line per ticket for the emails ({tickets}); _ewt_lines keeps the one-line form.
				update_post_meta( $bid, '_ewt_line_list', wp_slash( wp_json_encode( $said, JSON_UNESCAPED_UNICODE ) ) );
				do_action( 'ew_tix_mail_fields', (int) $bid, $block );
			}
			if ( $bid && $card && $card['children'] ) {
				// _ewt_children is a head count everywhere else (claims, the gate), so the names go in _ewt_child_list.
				update_post_meta( $bid, '_ewt_children', count( $card['children'] ) );
				update_post_meta( $bid, '_ewt_child_list', wp_slash( wp_json_encode( $card['children'], JSON_UNESCAPED_UNICODE ) ) );
				update_post_meta( $bid, '_ewt_extra', implode( '; ', array_map( function ( $c ) {
					return $c['name'] . ( '' !== $c['dob'] ? ' (' . $c['dob'] . ')' : '' );
				}, $card['children'] ) ) );
			}
			if ( $bid && '' !== $child ) {
				update_post_meta( $bid, '_ewt_child', $child );
			}
			if ( $bid ) {
				update_post_meta( $bid, '_ewt_gift', $is_gift ? '1' : '' );
			}
			if ( $bid && $kids ) {
				update_post_meta( $bid, '_ewt_kids', wp_slash( wp_json_encode( $kids, JSON_UNESCAPED_UNICODE ) ) );
			}
			if ( $bid ) {
				do_action( 'ew_tix_started', (int) $bid, $block, $ev, $req );
			}
			// Nothing to pay (only free places chosen): the booking is made here,
			// with no card, and the page shows the tickets in the app.
			if ( $total <= 0 ) {
				if ( ! $bid ) {
					return new WP_Error( 'ewt_save', 'Could not save the booking. Please try again.', array( 'status' => 500 ) );
				}
				update_post_meta( $bid, '_ewt_status', 'claimed' );
				update_post_meta( $bid, '_ewt_seats', $seats );
				// Its email is the sign-up one ("You're in"), not the paid one with a receipt.
				update_post_meta( $bid, '_ewt_kind', 'signup' );
				ew_tix_crm( $hook, $bid, 'claimed' );
				return array(
					'free' => true,
					'url'  => add_query_arg( 'ewt_free', $bid . '.' . ew_tix_key( $bid ), get_permalink( $post ) ) . '#tickets',
				);
			}
			$cus  = function_exists( 'ew_tix_stripe' ) ? ew_tix_stripe( 'POST', 'customers', array(
				'name'              => $name,
				'email'             => $email,
				'metadata[booking]' => (string) $bid,
			) ) : array();
			if ( ! empty( $cus['id'] ) ) {
				$body['customer'] = $cus['id'];
				// The card is kept only for the one-tap upsell or the extras (event-extras.php); a free (£0) booking has no card to keep.
				if ( '' !== trim( (string) ( $block['fields']['upsell'] ?? '' ) ) || '' !== trim( (string) ( $block['fields']['extras'] ?? '' ) ) ) {
					$body['payment_intent_data[setup_future_usage]'] = 'off_session';
				}
				if ( $bid ) {
					update_post_meta( $bid, '_ewt_customer', $cus['id'] );
				}
			} else {
				$body['customer_email'] = $email;
			}
			$body['metadata[booking]'] = (string) $bid;

			$res = wp_remote_post( 'https://api.stripe.com/v1/checkout/sessions', array(
				'timeout' => 20,
				'headers' => array(
					'Authorization' => 'Bearer ' . $sk,
					'Stripe-Version' => '2026-03-25.dahlia',
				),
				'body'    => $body,
			) );
			if ( is_wp_error( $res ) ) {
				return new WP_Error( 'ewt_stripe', 'Could not reach Stripe.', array( 'status' => 503 ) );
			}
			$j = json_decode( (string) wp_remote_retrieve_body( $res ), true );
			if ( empty( $j['client_secret'] ) ) {
				$msg = (string) ( $j['error']['message'] ?? 'Stripe refused the booking.' );
				return new WP_Error( 'ewt_stripe', $msg, array( 'status' => 400 ) );
			}
			if ( $bid && ! empty( $j['id'] ) ) {
				update_post_meta( $bid, '_ewt_open_session', (string) $j['id'] );
				do_action( 'ew_tix_session', (int) $bid, (string) $j['id'] );
			}
			return array( 'clientSecret' => $j['client_secret'] );
		},
	) );
} );

/* --- Styles and script ------------------------------------------------ */

function ew_tix_css() {
	return <<<'CSS'
.ewt,.ewt-bar{--ewt-card:#231c16;--ewt-cream:#e8d5b0;--ewt-txt:#e9e2d6;--ewt-mut:rgba(233,226,214,.6);--ewt-line:rgba(232,213,176,.22)}
.ewt{max-width:1180px;margin:0 auto;padding:8px 0;color:var(--ewt-txt);font-family:'Instrument Sans',system-ui,sans-serif}
.ewt p{margin:0}
.ewt .ewt-kick{font-family:Anton,Impact,sans-serif;letter-spacing:.18em;text-transform:uppercase;color:var(--ewt-cream);font-size:15px;text-align:center}
.ewt .ewt-title{font-family:Anton,Impact,sans-serif;font-weight:400;text-transform:uppercase;color:var(--ewt-cream);font-size:clamp(34px,5vw,52px);line-height:1;text-align:center;margin:12px 0 10px;background:none;padding:0}
.ewt .ewt-sub{text-align:center;color:var(--ewt-mut);font-size:17px}
.ewt-grid{display:grid;gap:20px;margin-top:40px;grid-template-columns:repeat(3,1fr)}
.ewt-grid.ewt-n1{grid-template-columns:minmax(0,420px);justify-content:center}
.ewt-grid.ewt-n2{grid-template-columns:repeat(2,minmax(0,420px));justify-content:center}
.ewt-grid.ewt-n4{grid-template-columns:repeat(4,1fr)}
.ewt-card{background:var(--ewt-card);border:1px solid var(--ewt-line);display:flex;flex-direction:column;padding:28px;text-align:left}
.ewt-card.ewt-sel{border-color:rgba(232,213,176,.7)}
.ewt-card{position:relative}
.ewt-card.ewt-feat{border-color:rgba(232,213,176,.75);background:linear-gradient(180deg,#2c231b,#231c16);transform:translateY(-14px);box-shadow:0 18px 40px rgba(0,0,0,.45)}
.ewt .ewt-banner{position:absolute;top:-1px;left:-1px;right:-1px;background:var(--ewt-cream);color:#1b140f;text-align:center;font-family:Anton,Impact,sans-serif;letter-spacing:.14em;text-transform:uppercase;font-size:14px;padding:8px;margin:0}
.ewt-card.ewt-has-banner .ewt-tag{margin-top:30px}
.ewt-card.ewt-flagged{border-color:rgba(232,213,176,.45)}
.ewt .ewt-banner.ewt-banner-line{background:none;color:var(--ewt-cream);border:1px solid rgba(232,213,176,.45);border-bottom-color:var(--ewt-line)}
.ewt .ewt-inc.ewt-inc-icons li::before{display:none}
.ewt .ewt-inc.ewt-inc-icons li{display:flex;align-items:center;gap:12px}
.ewt .ewt-inc-icons li svg{stroke:var(--ewt-cream);fill:none;stroke-width:1.5;stroke-linecap:round;stroke-linejoin:round;flex:none}
.ewt .ewt-inc li span{display:inline}
.ewt .ewt-stamp{position:absolute;top:58px;right:22px;width:88px;height:88px;border:1.5px solid var(--ewt-cream);border-radius:50%;display:flex;flex-direction:column;align-items:center;justify-content:center;text-align:center;color:var(--ewt-cream);transform:rotate(-10deg);margin:0}
.ewt-stamp small{font-size:10px;letter-spacing:.14em;text-transform:uppercase}
.ewt-stamp b{font-family:Anton,Impact,sans-serif;font-weight:400;font-size:30px;line-height:1}
.ewt-bonus{border:1px solid rgba(232,213,176,.55);background:rgba(232,213,176,.06);padding:16px 18px;margin-bottom:22px}
.ewt .ewt-bonus-head{font-size:12px;letter-spacing:.16em;text-transform:uppercase;color:var(--ewt-cream);margin-bottom:12px}
.ewt-drinks{display:flex;gap:22px;flex-wrap:wrap}
.ewt-drink{display:flex;align-items:center;gap:10px;color:var(--ewt-cream)}
.ewt-drink svg{stroke:currentColor;fill:none;stroke-width:1.5;stroke-linecap:round;stroke-linejoin:round;flex:none}
.ewt-drink strong{display:block;font-family:Anton,Impact,sans-serif;font-weight:400;font-size:28px;line-height:1}
.ewt-drink em{font-style:normal;font-size:13px;color:var(--ewt-txt);display:block;line-height:1.2}
.ewt .ewt-tag{font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:var(--ewt-mut);min-height:18px}
.ewt .ewt-name{font-family:Anton,Impact,sans-serif;font-weight:400;text-transform:uppercase;color:var(--ewt-cream);font-size:30px;line-height:1.05;margin:8px 0 6px;background:none;padding:0}
.ewt .ewt-price{font-family:Anton,Impact,sans-serif;font-size:46px;color:var(--ewt-cream);line-height:1;margin:6px 0 16px}
.ewt .ewt-price small{font-family:'Instrument Sans',system-ui,sans-serif;font-size:14px;color:var(--ewt-mut);margin-left:6px}
.ewt .ewt-inc{list-style:none;margin:0 0 24px;padding:0;flex:1}
.ewt .ewt-inc li{border-top:1px solid var(--ewt-line);padding:9px 0;font-size:15px;color:var(--ewt-txt);list-style:none}
.ewt .ewt-inc li::before{content:'';display:inline-block;width:6px;height:6px;background:var(--ewt-cream);margin:0 10px 2px 0;transform:rotate(45deg)}
.ewt-qty{display:flex;align-items:center;justify-content:space-between;border:1px solid var(--ewt-line);height:52px}
.ewt-qty button{width:52px;height:100%;background:none;border:0;color:var(--ewt-cream);font-size:24px;cursor:pointer;padding:0}
.ewt-qty button:hover{background:rgba(232,213,176,.08)}
.ewt-qty span{font-family:Anton,Impact,sans-serif;font-size:24px;color:var(--ewt-txt)}
.ewt-qty.ewt-soon{justify-content:center;font-size:14px;letter-spacing:.12em;text-transform:uppercase;color:var(--ewt-mut)}
.ewt .ewt-note{font-size:14px;color:var(--ewt-mut);text-align:center;margin-top:24px}
.ewt .ewt-thanks{border:1px solid rgba(232,213,176,.7);color:var(--ewt-cream);padding:18px;text-align:center;margin-bottom:32px;font-size:18px}
.ewt-co{margin-top:48px;border-top:1px solid var(--ewt-line);padding-top:40px;text-align:left}
.ewt .ewt-co-title{font-family:Anton,Impact,sans-serif;font-weight:400;text-transform:uppercase;color:var(--ewt-cream);font-size:30px;margin:0 0 14px;background:none;padding:0}
.ewt-lines{margin-bottom:20px}
.ewt-lines div{display:flex;justify-content:space-between;border-top:1px solid var(--ewt-line);padding:10px 0;font-size:16px}
.ewt-lines div.ewt-t{font-family:Anton,Impact,sans-serif;font-size:26px;color:var(--ewt-cream)}
.ewt-who{display:grid;gap:14px;max-width:520px;margin:0 0 20px auto}
.ewt-who[hidden]{display:none}
.ewt-who label span{display:block;font-size:13px;color:var(--ewt-mut);margin-bottom:6px}
.ewt-who input{width:100%;background:#0f0c0a;border:1px solid var(--ewt-line);color:var(--ewt-txt);padding:14px;font:inherit;font-size:16px;border-radius:0}
.ewt-who input:focus{outline:none;border-color:rgba(232,213,176,.7)}
.ewt-who .ewt-go{justify-self:end;margin-top:4px}
.ewt-kidsLab{display:block;font-size:13px;color:var(--ewt-mut);margin-bottom:6px}
.ewt-kidRow{display:flex;gap:8px;align-items:stretch;margin-bottom:8px}
.ewt-kidRow input{flex:1;min-width:0}
.ewt-kidX{flex:none;width:50px;background:#0f0c0a;border:1px solid var(--ewt-line);color:var(--ewt-mut);font:inherit;font-size:20px;line-height:1;cursor:pointer}
.ewt-kidX:hover{color:var(--ewt-txt);border-color:rgba(232,213,176,.7)}
.ewt-kidX[hidden]{display:none}
.ewt-kidAdd{background:none;border:0;padding:0;font:inherit;font-size:15px;font-weight:600;color:var(--ewt-cream);cursor:pointer;text-decoration:underline}
.ewt-kidAdd[hidden]{display:none}
.ewt-kidHelp{margin:8px 0 0;font-size:13px;line-height:1.5;color:var(--ewt-mut)}
.ewt-after{max-width:640px;margin:0 auto 48px;text-align:center}
.ewt-after.ewt-inapp{max-width:520px;text-align:left}
.ewt-up{border:1px solid var(--ewt-line);background:var(--ewt-card);padding:28px;text-align:left}
.ewt .ewt-up-sub{color:var(--ewt-mut);font-size:16px;margin-bottom:18px}
.ewt-up-opts{display:grid;grid-template-columns:repeat(auto-fit,minmax(150px,1fr));gap:12px;margin-bottom:18px}
.ewt-up-o{background:none;border:1px solid var(--ewt-line);color:var(--ewt-txt);padding:16px 10px;text-align:center;cursor:pointer;font:inherit}
.ewt-up-o.ewt-sel{border-color:rgba(232,213,176,.8);background:rgba(232,213,176,.07)}
.ewt-up-o b{display:block;font-family:Anton,Impact,sans-serif;font-weight:400;font-size:30px;color:var(--ewt-cream);line-height:1}
.ewt-up-o small{display:block;font-size:13px;color:var(--ewt-mut);margin-top:6px}
.ewt-up .ewt-up-buy{width:100%}
.ewt-up .ewt-up-buy:disabled{opacity:.6;cursor:wait}
.ewt .ewt-up-note{font-size:13px;color:var(--ewt-mut);text-align:center;margin-top:10px}
.ewt .ewt-up-msg{font-size:14px;color:var(--ewt-mut);text-align:center;margin-top:8px}
.ewt-up-skip{display:block;margin:12px auto 0;background:none;border:0;color:var(--ewt-mut);text-decoration:underline;font:inherit;font-size:14px;cursor:pointer}
.ewt-mount{background:#fff;border-radius:6px;min-height:40px}
.ewt-mount:empty{display:none}
.ewt .ewt-msg{color:var(--ewt-mut);font-size:15px;margin-top:12px}
.ewt-bar{position:fixed;left:0;right:0;bottom:0;z-index:9990;background:#0b0908;border-top:1px solid var(--ewt-line);transform:translateY(110%);transition:transform .25s}
.ewt-bar.ewt-on{transform:none}
.ewt-bar-in{max-width:1180px;margin:0 auto;padding:14px 16px;display:flex;align-items:center;gap:20px}
.ewt-bar-lines{flex:1;font-size:14px;color:var(--ewt-mut)}
.ewt-bar-tot{font-family:Anton,Impact,sans-serif;font-size:30px;color:var(--ewt-cream)}
.ewt-go{background:var(--ewt-cream);color:#1b140f;border:0;font-family:Anton,Impact,sans-serif;text-transform:uppercase;letter-spacing:.06em;font-size:18px;padding:15px 34px;cursor:pointer}
.ewt-go:hover{background:#f3e6c8}
@media(max-width:900px){.ewt-card.ewt-feat{transform:none;margin-top:10px}.ewt-grid,.ewt-grid.ewt-n2,.ewt-grid.ewt-n4{grid-template-columns:1fr}.ewt-bar-lines{display:none}.ewt-bar-in{justify-content:space-between}}
.ewt-go:disabled,.ewt-open:disabled{opacity:.45;cursor:default}
/* layout="card": one white card of rows (the Christmas Special top section) */
.ewt.ewt-cardform{max-width:none;margin:0;padding:16px 0 0;color:#222;font-family:Montserrat,'Instrument Sans',system-ui,sans-serif}
.ewt-cardform p{margin:0}
.ewt-cf{background:#fff;padding:26px 24px 22px;outline:3px solid #222;position:relative;text-align:left}
.ewt-cardform .ewt-cf-tab{position:absolute;left:18px;top:-15px;background:#222;color:#fff;font-weight:700;font-size:12px;letter-spacing:.2em;text-transform:uppercase;padding:6px 12px;transform:rotate(-2deg)}
.ewt-cf-rows{border-top:2px solid #222}
.ewt-cardform .ewt-cf-row{display:flex;flex-direction:row;align-items:center;justify-content:space-between;gap:12px;padding:8px 0;margin:0;background:none;border:0;border-bottom:1.5px dashed #222;border-radius:0;box-shadow:none;transform:none;color:#222}
.ewt-cardform .ewt-cf-row.ewt-cf-add{padding-left:18px;border-bottom-style:dotted}
.ewt-cf-txt{display:flex;flex-direction:column;gap:2px;min-width:0}
.ewt-cardform .ewt-cf-tag{font-weight:700;font-size:10px;letter-spacing:.16em;text-transform:uppercase;color:#E00000}
.ewt-cardform .ewt-cf-name{font-family:Anton,Impact,sans-serif;font-weight:400;text-transform:uppercase;font-size:21px;line-height:1;color:#222}
.ewt-cardform .ewt-cf-add .ewt-cf-name{font-size:17px}
.ewt-cf-name span{color:#E00000}
.ewt-cf-act{display:flex;align-items:center;gap:10px;flex:none}
.ewt-cardform .ewt-cf-price{font-family:Anton,Impact,sans-serif;text-transform:uppercase;font-size:18px;color:#222;white-space:nowrap}
.ewt-cardform .ewt-cf-soon{font-weight:700;font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#888}
.ewt-cardform .ewt-qty{display:flex;align-items:center;border:2px solid #222;height:auto;justify-content:flex-start}
.ewt-cardform .ewt-qty button,.ewt-cardform .ewt-qty span{width:36px;height:36px;display:flex;align-items:center;justify-content:center;font-family:Anton,Impact,sans-serif;font-size:20px;color:#222;background:none;border:0;padding:0;cursor:pointer}
.ewt-cardform .ewt-qty span{border-left:2px solid #222;border-right:2px solid #222;cursor:default}
.ewt-cardform .ewt-qty button:hover{background:#f1f1f1}
.ewt-reg{font-family:inherit;font-weight:700;font-size:11px;letter-spacing:.1em;text-transform:uppercase;color:#222;background:#fff;border:2px solid #222;padding:5px 9px;white-space:nowrap;cursor:pointer;border-radius:0}
.ewt-card.ewt-sel .ewt-reg{background:#222;color:#fff}
.ewt-cardform .ewt-cf-match{flex-wrap:wrap;gap:8px 10px;border:2px solid #222;background:#222;padding:10px 12px;margin-top:12px;justify-content:flex-start}
.ewt-cf-match .ewt-cf-txt{flex:1;min-width:120px}
.ewt-cf-crest{width:36px;height:36px;object-fit:contain}
.ewt-cf-v{font-family:Anton,Impact,sans-serif;font-size:14px;color:#9a9aa3}
.ewt-cardform .ewt-cf-match .ewt-cf-tag{color:#ff6b6b}
.ewt-cardform .ewt-cf-match .ewt-cf-name,.ewt-cardform .ewt-cf-match .ewt-cf-price{color:#fff;font-size:20px}
.ewt-cardform .ewt-cf-match .ewt-qty{border-color:#fff}
.ewt-cardform .ewt-cf-match .ewt-qty button,.ewt-cardform .ewt-cf-match .ewt-qty span{width:30px;height:30px;font-size:18px;color:#fff}
.ewt-cardform .ewt-cf-match .ewt-qty span{border-color:#fff}
.ewt-cardform .ewt-cf-match .ewt-qty button:hover{background:rgba(255,255,255,.12)}
.ewt-cf-tot{display:flex;justify-content:space-between;align-items:baseline;margin-top:14px}
.ewt-cf-tot p:first-child{font-weight:700;font-size:12px;letter-spacing:.14em;text-transform:uppercase;color:#222}
.ewt-cardform .ewt-cf-sum{font-family:Anton,Impact,sans-serif;font-size:24px;color:#222}
.ewt-open{display:block;width:100%;height:54px;margin-top:10px;background:#E00000;color:#fff;border:0;border-radius:0;font-family:Anton,Impact,sans-serif;font-size:24px;text-transform:uppercase;cursor:pointer}
.ewt-open:not(:disabled):hover{background:#c40000}
.ewt-cardform .ewt-cf-note{margin-top:8px;font-size:12px;font-weight:700;color:#222}
.ewt-bar.ewt-bar-card{display:none}
.ewt-cardform .ewt-co{background:#fff;outline:3px solid #222;padding:22px 24px;margin-top:18px;border:0;color:#222}
.ewt-cardform .ewt-co-title{color:#222;font-size:24px}
.ewt-cardform .ewt-lines div{border-color:#ddd;color:#222;font-size:15px}
.ewt-cardform .ewt-lines div.ewt-t{color:#222}
.ewt-cardform .ewt-who{margin:0;max-width:none}
.ewt-cardform .ewt-who label span{color:#555}
.ewt-cardform .ewt-who input{background:#fff;border:2px solid #222;color:#222;box-sizing:border-box}
.ewt-cardform .ewt-who .ewt-go{justify-self:stretch;background:#E00000;color:#fff;font-size:22px}
.ewt-cardform .ewt-msg{color:#222}
.ewt-cardform .ewt-after{margin:0 0 18px}
.ewt-cardform .ewt-cf-s1>.ewt-cf-match{margin:0 0 12px;padding:12px}
.ewt-cardform .ewt-cf-stamp{margin:0;background:#E00000;color:#fff;font-family:Anton,Impact,sans-serif;font-size:20px;text-transform:uppercase;padding:4px 10px;transform:rotate(-3deg);line-height:1.1}
.ewt-cardform .ewt-cf-price small{display:block;font-family:Montserrat,'Instrument Sans',sans-serif;font-weight:700;font-size:9px;letter-spacing:.08em;text-transform:uppercase;margin-top:3px;text-align:right}
.ewt-cardform .ewt-cf-price{text-align:right;line-height:1}
.ewt-cardform .ewt-cf-ask{outline:2px solid #E00000;outline-offset:3px}
.ewt-cardform .ewt-cf-need{margin:6px 0 0;background:#222;color:#fff;font-size:12px;font-weight:700;padding:8px 10px}
.ewt-cardform .ewt-cf-need[hidden]{display:none}
.ewt-cf-email{margin-top:14px}
.ewt-gift{margin-bottom:14px}
.ewt-gift>span{display:block;font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#555;margin-bottom:6px}
.ewt-gift-seg{display:grid;grid-template-columns:1fr 1fr;border:1px solid #d4d4d8}
.ewt-gift-seg label{position:relative;cursor:pointer;margin:0}
.ewt-gift-seg input{position:absolute;opacity:0;pointer-events:none}
.ewt-gift-seg b{display:block;padding:11px 0;text-align:center;font-size:14px;font-weight:700;color:#111}
.ewt-gift-seg input:checked+b{background:#111;color:#fff}
.ewt-gift-seg input:focus-visible+b{outline:2px solid #111;outline-offset:2px}
.ewt-cf-email[hidden],.ewt-cf-s1[hidden],.ewt-cf-s2[hidden],.ewt-cf-pay[hidden],.ewt-enq[hidden],.ewt-kid-pick[hidden],.ewt-kid-picklab[hidden],.ewt-kid-add[hidden]{display:none!important}
.ewt-cf-email label span{display:block;font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#555;margin-bottom:6px}
.ewt-cardform input[type=email],.ewt-cardform .ewt-kid-name{width:100%;box-sizing:border-box;height:44px;border:2px solid #222;border-radius:0;background:#fff;color:#222;padding:0 12px;font:16px 'Instrument Sans',system-ui,sans-serif}
.ewt-cardform .ewt-cf-h{font-family:Anton,Impact,sans-serif;font-weight:400;text-transform:uppercase;font-size:24px;color:#222;margin:4px 0 4px;background:none;padding:0}
.ewt-cardform .ewt-cf-sub{font-size:13px;line-height:1.45;color:#555;margin:0 0 6px}
.ewt-kid{border-top:1px solid #ddd;padding:12px 0}
.ewt-cardform .ewt-kid-lab{margin:0 0 6px;font-size:11px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#555}
.ewt-kid-dob{display:flex;gap:6px;align-items:center;margin-top:8px;flex-wrap:wrap}
.ewt-kid-dob span{font-size:11px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;color:#555;width:70px}
.ewt-kid-dob select{height:42px;border:2px solid #222;border-radius:0;background:#fff;color:#222;font:15px 'Instrument Sans',system-ui,sans-serif;padding:0 8px}
.ewt-kid-d{width:76px}.ewt-kid-m{width:124px}.ewt-kid-y{width:90px}
.ewt-cardform .ewt-kid-picklab{margin:10px 0 6px}
.ewt-kid-picks{display:flex;gap:8px;flex-wrap:wrap;margin-top:8px}
.ewt-kid-pick{border:2px solid #222;background:#fff;color:#222;padding:6px 10px;font:700 11px Montserrat,'Instrument Sans',sans-serif;letter-spacing:.06em;text-transform:uppercase;cursor:pointer;border-radius:0}
.ewt-kid-pick i{font-style:normal;margin-right:6px}
.ewt-kid-pick.ewt-sel{background:#222;color:#fff}
.ewt-kid-add{margin:12px 0 0;background:none;border:0;padding:0;font:700 13px Montserrat,'Instrument Sans',sans-serif;text-decoration:underline;color:#222;cursor:pointer}
.ewt-enq{margin-top:14px;border:2px dashed #222;padding:14px;background:#fafafa}
.ewt-cardform .ewt-enq-t{margin:0;font-family:Anton,Impact,sans-serif;text-transform:uppercase;font-size:18px;color:#222}
.ewt-cardform .ewt-enq-s{margin:4px 0 0;font-size:13px;color:#444;line-height:1.45}
.ewt-cardform a.ewt-enq-b{display:inline-block;margin-top:10px;background:#222;color:#fff;font-weight:700;font-size:12px;letter-spacing:.1em;text-transform:uppercase;padding:9px 14px;text-decoration:none}
.ewt-cardform .ewt-cf-msg{margin:10px 0 0;font-size:14px;font-weight:700;color:#222}
.ewt-cardform .ewt-cf-msg:empty{display:none}
.ewt-cf-pay .ewt-mount{min-height:40px}
.ewt-cardform .ewt-after~.ewt-cf{display:none}
CSS;
}

function ew_tix_js() {
	return <<<'JS'
/* Stripe renamed initEmbeddedCheckout to createEmbeddedCheckoutPage. Ask for
   whichever this browser's copy of Stripe.js actually has, so the page keeps
   working either side of that change. */
function ewStripeCheckout(stripe, opts){
 var make = stripe.createEmbeddedCheckoutPage || stripe.initEmbeddedCheckout;
 return make.call(stripe, opts);
}
(function(){
  document.querySelectorAll('.ewt:not(.ewt-cardform)').forEach(function(root){
    var q={}, cards=root.querySelectorAll('.ewt-card'), bar=root.querySelector('.ewt-bar'), co=root.querySelector('.ewt-co'), mount=root.querySelector('.ewt-mount'), msg=root.querySelector('.ewt-msg'), checkout=null;
    document.body.appendChild(bar);
    var tot=0, any=0;
    function money(p){return '£'+(p%100?(p/100).toFixed(2):(p/100).toLocaleString('en-GB'));}
    function each(p){return p>0?money(p):(root.dataset.free||money(0));}
    function render(){
      tot=0; any=0; var lines=[];
      cards.forEach(function(c){var i=c.dataset.i,n=q[i]||0,s=c.querySelector('.ewt-qty span'),r=c.querySelector('.ewt-reg');if(s)s.textContent=n;if(r)r.textContent=n?r.dataset.on:r.dataset.off;c.classList.toggle('ewt-sel',n>0);if(n){any+=n;tot+=n*(+c.dataset.p);lines.push([n,c.dataset.n,n*(+c.dataset.p)]);}});
      bar.classList.toggle('ewt-on',any>0);
      bar.querySelector('.ewt-bar-tot').textContent=money(tot);
      bar.querySelector('.ewt-bar-lines').textContent=lines.map(function(l){return l[0]+' × '+l[1];}).join(' · ');
      root.querySelectorAll('.ewt-cf-sum').forEach(function(e){e.textContent='£'+(tot/100).toFixed(2);});
      root.querySelectorAll('.ewt-open').forEach(function(b){b.disabled=!any;});
      root.querySelector('.ewt-lines').innerHTML=lines.map(function(l){return '<div><span>'+l[0]+' × '+l[1].replace(/</g,'&lt;')+'</span><span>'+each(l[2])+'</span></div>';}).join('')+(any?'<div class="ewt-t"><span></span><span>'+money(tot)+'</span></div>':'');
      if(checkout){checkout.destroy();checkout=null;mount.innerHTML='';co.hidden=true;}
    }
    function most(c){return +c.dataset.max||50;}
    root.addEventListener('click',function(e){
      var g=e.target.closest('.ewt-reg');
      if(g){var gc=g.closest('.ewt-card'),gi=gc.dataset.i;q[gi]=q[gi]?0:1;render();return;}
      var b=e.target.closest('.ewt-qty button');if(!b)return;var c=b.closest('.ewt-card'),i=c.dataset.i;q[i]=Math.max(0,Math.min(most(c),(q[i]||0)+(+b.dataset.d)));render();
    });
    var who=root.querySelector('.ewt-who');
    var goBtn=who.querySelector('.ewt-go'), goWord=goBtn?goBtn.textContent:'';
    function openCo(){
      if(!any)return;
      co.hidden=false; co.scrollIntoView({behavior:'smooth',block:'start'});
      if(goBtn)goBtn.textContent=(tot>0||!root.dataset.freeGo)?goWord:root.dataset.freeGo;
      if(tot>0&&(!root.dataset.pk||!window.Stripe)){msg.textContent=root.dataset.off;who.hidden=true;return;}
      if(checkout)return;
      who.hidden=false; msg.textContent='';
      bar.classList.remove('ewt-on');
      var f=who.querySelector('input[name=child]')||who.querySelector('[name="kids[]"]')||who.querySelector('input[name=email]'); if(f&&!f.value)setTimeout(function(){f.focus({preventScroll:true});},400);
    }
    bar.querySelector('.ewt-go').addEventListener('click',openCo);
    root.querySelectorAll('.ewt-open').forEach(function(b){b.addEventListener('click',openCo);});
    var kids=who.querySelector('.ewt-kids');
    if(kids){
      var rows=kids.querySelector('.ewt-kidRows'), addBtn=kids.querySelector('.ewt-kidAdd');
      function tidy(){
        var rs=rows.querySelectorAll('.ewt-kidRow');
        rs.forEach(function(r){r.querySelector('.ewt-kidX').hidden=(rs.length<2);});
        addBtn.hidden=(rs.length>=(+kids.dataset.max||6));
      }
      addBtn.addEventListener('click',function(){
        var r=rows.querySelector('.ewt-kidRow').cloneNode(true);
        r.querySelector('input').value=''; rows.appendChild(r); tidy();
        r.querySelector('input').focus({preventScroll:true});
      });
      rows.addEventListener('click',function(e){
        var x=e.target.closest('.ewt-kidX'); if(!x)return;
        if(rows.querySelectorAll('.ewt-kidRow').length<2)return;
        x.closest('.ewt-kidRow').remove(); tidy();
      });
      tidy();
    }
    who.addEventListener('submit',function(e){
      e.preventDefault();
      var name='', email=who.querySelector('[name=email]').value.trim();
      var cf=who.querySelector('[name=child]'), child=cf?cf.value.trim():'';
      if(cf&&!child){msg.textContent=root.dataset.childNeed;cf.focus();return;}
      var kidEls=who.querySelectorAll('[name="kids[]"]'), kidList=[];
      for(var ki=0;ki<kidEls.length;ki++){var kv=kidEls[ki].value.trim(); if(kv)kidList.push(kv);}
      if(kidEls.length&&!kidList.length){msg.textContent=root.dataset.childNeed;kidEls[0].focus();return;}
      if(!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(email)){msg.textContent=root.dataset.need;return;}
      if(checkout)return;
      msg.textContent=root.dataset.loading;
      if(tot<=0){
        fetch(root.dataset.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({page:+root.dataset.page,ev:root.dataset.ev||'',items:q,name:name,child:child,kids:kidList,email:email,r:window.ewR||''})})
          .then(function(r){return r.json();}).then(function(j){if(!j.url)throw new Error(j.message||'');window.location.href=j.url;})
          .catch(function(err){msg.textContent=(err&&err.message)||root.dataset.off;});
        return;
      }
      var stripe=window.Stripe(root.dataset.pk);
      ewStripeCheckout(stripe,{fetchClientSecret:function(){
        return fetch(root.dataset.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({page:+root.dataset.page,ev:root.dataset.ev||'',items:q,name:name,child:child,kids:kidList,email:email,r:window.ewR||''})})
          .then(function(r){return r.json();}).then(function(j){if(!j.clientSecret)throw new Error(j.message||'error');return j.clientSecret;});
      }}).then(function(c){checkout=c;msg.textContent='';who.hidden=true;c.mount(mount);})
        .catch(function(err){msg.textContent=(err&&err.message)||root.dataset.off;});
    });
    var up=root.querySelector('.ewt-up');
    if(up){
      var buy=up.querySelector('.ewt-up-buy'), umsg=up.querySelector('.ewt-up-msg'), opts=up.querySelectorAll('.ewt-up-o');
      function pick(){var s=up.querySelector('.ewt-up-o.ewt-sel');buy.textContent=buy.dataset.word+' '+(s?s.dataset.label:'');}
      opts.forEach(function(o){o.addEventListener('click',function(){opts.forEach(function(x){x.classList.remove('ewt-sel');});o.classList.add('ewt-sel');pick();});});
      pick();
      buy.addEventListener('click',function(){
        var s=up.querySelector('.ewt-up-o.ewt-sel'); if(!s||buy.disabled)return;
        buy.disabled=true; umsg.textContent=root.dataset.loading;
        fetch(up.dataset.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({session:up.dataset.session,option:+s.dataset.o})})
          .then(function(r){return r.json();}).then(function(j){
            if(!j.ok)throw new Error(j.message||'');
            up.innerHTML='<p class="ewt-thanks">'+root.dataset.done.replace(/</g,'&lt;')+' '+String(j.label).replace(/</g,'&lt;')+' · '+j.price+'</p>';
          }).catch(function(err){buy.disabled=false;umsg.textContent=(err&&err.message)||root.dataset.off;});
      });
      var skip=up.querySelector('.ewt-up-skip'); if(skip)skip.addEventListener('click',function(){up.remove();});
    }
    render();
  });
})();
/* layout="card": tickets, then the email in the same card, then who's coming, then the card payment. */
(function(){
  document.querySelectorAll('.ewt-cardform').forEach(function(root){
    var cf=root.querySelector('.ewt-cf'); if(!cf)return;
    var q={}, cards=cf.querySelectorAll('.ewt-card'), s1=cf.querySelector('.ewt-cf-s1'), s2=cf.querySelector('.ewt-cf-s2'), pay=cf.querySelector('.ewt-cf-pay'), mount=cf.querySelector('.ewt-mount'), msg=cf.querySelector('.ewt-cf-msg');
    var emailBox=cf.querySelector('.ewt-cf-email'), emailIn=emailBox.querySelector('input'), go1=s1.querySelector('.ewt-open');
    var fam=cf.dataset.family, match=cf.dataset.match, adds=(cf.dataset.addons||'').split(',').filter(function(x){return x!=='';});
    var stage='pick', bid=0, key='', tot=0, any=0, busy=false;
    function card(i){return cf.querySelector('.ewt-card[data-i="'+i+'"]');}
    function render(){
      tot=0; any=0;
      cards.forEach(function(c){var i=c.dataset.i,n=q[i]||0,s=c.querySelector('.ewt-qty span'),r=c.querySelector('.ewt-reg');if(s)s.textContent=n;if(r)r.textContent=n?r.dataset.on:r.dataset.off;c.classList.toggle('ewt-sel',n>0);if(n){any+=n;tot+=n*(+c.dataset.p);}});
      cf.querySelectorAll('.ewt-cf-sum').forEach(function(e){e.textContent='£'+(tot/100).toFixed(2);});
      go1.disabled=!any||busy;
    }
    function picked(){return adds.filter(function(i){return (q[i]||0)>0;});}
    function hideNeed(){cf.querySelectorAll('.ewt-cf-need').forEach(function(n){n.hidden=true;}); var fr=fam!==''&&card(fam); if(fr)fr.classList.remove('ewt-cf-ask');}
    cf.addEventListener('click',function(e){
      if(stage!=='pick'&&stage!=='email')return;
      var g=e.target.closest('.ewt-reg');
      if(g){var gc=g.closest('.ewt-card'),gi=gc.dataset.i;
        if(adds.indexOf(gi)>=0&&fam!==''&&!(q[fam]>0)){hideNeed();var nd=gc.nextElementSibling;if(nd&&nd.classList.contains('ewt-cf-need'))nd.hidden=false;var fr=card(fam);if(fr)fr.classList.add('ewt-cf-ask');return;}
        q[gi]=q[gi]?0:1; hideNeed(); render(); return;}
      var b=e.target.closest('.ewt-qty button'); if(!b)return;
      var c=b.closest('.ewt-card'),i=c.dataset.i,was=q[i]||0;
      q[i]=Math.max(0,Math.min(+c.dataset.max||50,was+(+b.dataset.d)));
      if(i===fam){
        if(q[i]>0){hideNeed(); if(match!==''&&!(q[match]>0))q[match]=1;}
        else adds.forEach(function(a){q[a]=0;});
      }
      render();
    });
    function post(path,body){
      return fetch(root.dataset.rest.replace(/checkout$/,path),{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)})
        .then(function(r){return r.json().then(function(j){if(!r.ok)throw new Error(j.message||root.dataset.off);return j;});});
    }
    function base(){var gf=cf.querySelector('input[name=ewt_gift]:checked');return {page:+root.dataset.page,ev:root.dataset.ev||'',items:q,email:emailIn.value.trim(),gift:gf?gf.value:'',bid:bid,key:key,r:window.ewR||''};}
    /* kids */
    var list=s2?s2.querySelector('.ewt-kids-list'):null, tpl=s2?s2.querySelector('.ewt-kid-tpl'):null, addBtn=s2?s2.querySelector('.ewt-kid-add'):null, enq=s2?s2.querySelector('.ewt-enq'):null;
    function maxKids(){return (+s2.dataset.max||6)*Math.max(1,q[fam]||1);}
    function tidyKids(){
      var ks=list.querySelectorAll('.ewt-kid'), want=picked();
      ks.forEach(function(k,n){k.querySelector('.ewt-kid-lab b').textContent=n+1;k.querySelectorAll('.ewt-kid-pick').forEach(function(p){p.hidden=want.indexOf(p.dataset.i)<0;});k.querySelector('.ewt-kid-picklab').hidden=want.length<2;});
      var full=ks.length>=maxKids(); addBtn.hidden=full; if(enq)enq.hidden=!full;
    }
    function addKid(){var k=tpl.content.firstElementChild.cloneNode(true);list.appendChild(k);tidyKids();return k;}
    if(s2){
      addBtn.addEventListener('click',function(){var k=addKid();k.querySelector('.ewt-kid-name').focus();});
      list.addEventListener('click',function(e){var p=e.target.closest('.ewt-kid-pick');if(!p)return;p.classList.toggle('ewt-sel');p.querySelector('i').textContent=p.classList.contains('ewt-sel')?'✓':'+';});
    }
    function kids(){
      if(!list)return [];
      var out=[];
      list.querySelectorAll('.ewt-kid').forEach(function(k){
        var n=k.querySelector('.ewt-kid-name').value.trim(); if(!n)return;
        var d=k.querySelector('.ewt-kid-d').value,m=k.querySelector('.ewt-kid-m').value,y=k.querySelector('.ewt-kid-y').value;
        var dob=(d&&m&&y)?(y+'-'+('0'+m).slice(-2)+'-'+('0'+d).slice(-2)):'';
        var picks=[]; k.querySelectorAll('.ewt-kid-pick.ewt-sel').forEach(function(p){if(!p.hidden)picks.push(+p.dataset.i);});
        out.push({name:n,dob:dob,picks:picks});
      });
      return out;
    }
    function finish(){
      busy=true; msg.textContent=root.dataset.loading;
      var body=base(); body.children=kids();
      if(tot<=0){
        post('checkout',body).then(function(j){if(!j.url)throw new Error(j.message||'');window.location.href=j.url;})
          .catch(function(err){busy=false;msg.textContent=(err&&err.message)||root.dataset.off;});
        return;
      }
      if(!root.dataset.pk||!window.Stripe){busy=false;msg.textContent=root.dataset.off;return;}
      var stripe=window.Stripe(root.dataset.pk);
      ewStripeCheckout(stripe,{fetchClientSecret:function(){
        return post('checkout',body).then(function(j){if(!j.clientSecret)throw new Error(j.message||'error');return j.clientSecret;});
      }}).then(function(c){msg.textContent='';s1.hidden=true;if(s2)s2.hidden=true;pay.hidden=false;c.mount(mount);stage='pay';cf.scrollIntoView({behavior:'smooth',block:'start'});})
        .catch(function(err){busy=false;msg.textContent=(err&&err.message)||root.dataset.off;});
    }
    go1.addEventListener('click',function(){
      if(!any||busy)return; msg.textContent='';
      if(stage==='pick'){stage='email';emailBox.hidden=false;go1.textContent=go1.dataset.next||go1.textContent;setTimeout(function(){emailIn.focus();},50);return;}
      var em=emailIn.value.trim();
      if(!/^[^@\s]+@[^@\s]+\.[^@\s]+$/.test(em)){msg.textContent=root.dataset.need;emailIn.focus();return;}
      busy=true; render(); msg.textContent=root.dataset.loading;
      post('start',base()).then(function(j){
        bid=j.bid;key=j.key;busy=false;msg.textContent='';
        if(s2&&picked().length){
          stage='kids'; s1.hidden=true; s2.hidden=false;
          if(!list.querySelector('.ewt-kid'))addKid(); else tidyKids();
          cf.scrollIntoView({behavior:'smooth',block:'start'});
        } else finish();
      }).catch(function(err){busy=false;render();msg.textContent=(err&&err.message)||root.dataset.off;});
    });
    if(cf.dataset.fixed)cards.forEach(function(c){if(!c.classList.contains('ewt-off'))q[c.dataset.i]=1;});
    if(s2)s2.querySelector('.ewt-cf-go2').addEventListener('click',function(){
      if(busy)return; var ks=kids(), want=picked(), ok=ks.length>0;
      want.forEach(function(w){if(!ks.some(function(k){return k.picks.indexOf(+w)>=0;}))ok=false;});
      if(!ok){msg.textContent=s2.dataset.need;return;}
      finish();
    });
    render();
  });
})();

JS;
}

add_action( 'wp_enqueue_scripts', function () {
	if ( ! is_singular() ) {
		return;
	}
	$post = get_post();
	if ( ! $post || ! ( ew_post_contains( $post, 'eastwood_tickets' ) || ew_post_contains( $post, 'eastwood_food_tokens' ) ) ) {
		return;
	}
	wp_register_style( 'ew-tix', false, array(), EW_FWP_VERSION );
	wp_enqueue_style( 'ew-tix' );
	wp_add_inline_style( 'ew-tix', ew_tix_css() . ( function_exists( 'ew_inapp_css' ) ? ew_inapp_css() : '' ) );

	$deps = array();
	if ( '' !== ew_tix_pk() ) {
		wp_enqueue_script( 'stripe-js', 'https://js.stripe.com/v3/', array(), null, true ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
		$deps[] = 'stripe-js';
	}
	wp_register_script( 'ew-tix', '', $deps, EW_FWP_VERSION, true );
	wp_enqueue_script( 'ew-tix' );
	wp_add_inline_script( 'ew-tix', ew_tix_js() );
}, 22 );
