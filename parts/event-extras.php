<?php
/**
 * Extras on an event booking: things bought straight after the tickets,
 * charged to the same card in one tap. They look and work exactly like
 * the shirt offer on /claimticket (claim-shirt.php): the ticket stays on
 * screen and each offer takes the stub in turn, one at a time, then the
 * claim page's printing step after a shirt, then "You're in" with the
 * receipt. The claim page's own classes and styles are used, so the two
 * can't drift apart.
 *
 * The list lives on the tickets block, field `extras`, one line each
 * (or split by ";"). A line starting "--" starts a new offer (step):
 *
 *   -- Stocking fillers for Christmas Day | Collect them on Saturday | No thanks
 *   Eastwood hat | 9.95 | | | extras/hat-red.png | Red, white bobble = extras/hat-red.png / Black beanie = extras/hat-black.png
 *   (styles are split by " / " with a space either side)
 *   Eastwood scarf | 9.95 | | | extras/scarf.png
 *   -- Be truly part of it | Christmas price | No thanks, I'm not an Eastwood fan.
 *   Kids home shirt | 20 | 30 | home-shirt-2627-kids | claim/home-shirt-front.jpg
 *
 *   Item: Title | price | was price | shop sku | picture | styles
 *
 * A shop sku gives the extra sizes, read from the shop the same way the
 * shirt page and the ticket claim read them, and a shirt sold here comes
 * off the till's count. Styles are a choice with no change of price, each
 * with its own picture. The price is the block's, never the browser's.
 * An empty field means no extras, and the page is exactly as before.
 *
 * Printing after a shirt uses the shirt page's price, squad and limits
 * (the same source as the claim page), and the claim page's print_* words.
 *
 * The same extras are offered in two places from this one file:
 *   - the website, on the page they come back to after paying;
 *   - the fan app, through GET/POST /eastwood/v1/tickets/extras with the
 *     booking's id and key, until the event is over.
 *
 * Every word the booker sees is a field on the tickets block (extras_*),
 * or the claim block's print_* words for the printing step.
 *
 * @package eastwood-fwp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** The extras_* words, with what they say when a block leaves them empty. */
function ew_xtra_defaults() {
	return array(
		'extras'        => '',
		'extras_title'  => 'Add to your booking',
		'extras_paid'   => "Paid {price}. You're booked.",
		'extras_added'  => 'Added {price} to your booking.',
		'extras_shirt'  => 'Added {price}. Your shirt is ordered.',
		'extras_style'  => 'Style',
		'extras_size'   => 'Size',
		'extras_wrap'   => '',
		'extras_wrapped' => 'pre-wrapped',
		'extras_save'   => 'Save {price}',
		'extras_add'    => 'Add {price} · one tap',
		'extras_card'   => 'Charged to the card you just used',
		'extras_skip'   => 'No thanks',
		'extras_print'  => '1',
		'extras_done'   => "You're in",
		'extras_collect' => '',
		'extras_total'  => 'Total',
		'extras_ticket' => '',
		'extras_err'    => 'That did not work, so nothing was taken.',
	);
}

/* The tickets shortcode keeps only the attributes it knows; these are added to it. */
add_filter( 'shortcode_atts_eastwood_tickets', function ( $out, $pairs, $atts ) {
	foreach ( ew_xtra_defaults() as $k => $v ) {
		$out[ $k ] = isset( $atts[ $k ] ) ? (string) $atts[ $k ] : $v;
	}
	return $out;
}, 10, 3 );

/** One shop item (price, sizes in stock), read inside this request. */
function ew_xtra_shop( $sku ) {
	static $cache = array();
	if ( '' === $sku ) {
		return array();
	}
	if ( ! isset( $cache[ $sku ] ) ) {
		$req = new WP_REST_Request( 'GET', '/eastwood/v1/shop/item' );
		$req->set_query_params( array( 'sku' => $sku ) );
		$res           = rest_do_request( $req );
		$cache[ $sku ] = $res->is_error() ? array() : (array) $res->get_data();
	}
	return $cache[ $sku ];
}

/** A picture field: a full address, or a file in the plugin's assets. */
function ew_xtra_img( $v ) {
	$v = trim( (string) $v );
	if ( '' === $v ) {
		return '';
	}
	if ( function_exists( 'ew_claim_img' ) ) {
		return ew_claim_img( $v );
	}
	return preg_match( '#^(https?:)?//#', $v ) || 0 === strpos( $v, '/' ) ? $v : plugins_url( 'assets/' . $v, dirname( __FILE__ ) . '/eastwood-fwp.php' );
}

/** The offers written on a block: steps, each with its items. Items are numbered across all steps. */
function ew_xtra_steps( $raw, $title = '' ) {
	$steps = array();
	$cur   = null;
	$n     = 0;
	foreach ( preg_split( '/[;\r\n]+/', (string) $raw ) as $line ) {
		$line = trim( $line );
		if ( '' === $line ) {
			continue;
		}
		if ( 0 === strpos( $line, '--' ) ) {
			$b = array_map( 'trim', explode( '|', ltrim( $line, '- ' ) ) );
			if ( $cur && $cur['items'] ) {
				$steps[] = $cur;
			}
			$cur = array( 'title' => (string) ( $b[0] ?? '' ), 'label' => (string) ( $b[1] ?? '' ), 'skip' => (string) ( $b[2] ?? '' ), 'items' => array() );
			continue;
		}
		$b     = array_map( 'trim', explode( '|', $line ) );
		$pence = (int) round( (float) preg_replace( '/[^0-9.]/', '', (string) ( $b[1] ?? '' ) ) * 100 );
		if ( '' === ( $b[0] ?? '' ) || $pence <= 0 ) {
			continue;
		}
		$was   = (int) round( (float) preg_replace( '/[^0-9.]/', '', (string) ( $b[2] ?? '' ) ) * 100 );
		$sku   = (string) ( $b[3] ?? '' );
		$sizes = array();
		if ( '' !== $sku ) {
			foreach ( (array) ( ew_xtra_shop( $sku )['sizes'] ?? array() ) as $s ) {
				$full    = (string) ( $s['size'] ?? '' );
				$sizes[] = array(
					'size'  => $full,
					'short' => trim( preg_replace( '/^(ADULT|KIDS|WOMENS)\s+/i', '', $full ) ),
					'in'    => ! empty( $s['in_stock'] ),
				);
			}
			if ( ! $sizes ) {
				continue; // A sized item the shop does not answer for cannot be sold.
			}
		}
		$styles = array();
		foreach ( array_filter( array_map( 'trim', preg_split( '#\s/\s#', (string) ( $b[5] ?? '' ) ) ) ) as $st ) {
			$p        = array_map( 'trim', explode( '=', $st, 2 ) );
			$styles[] = array( 'name' => $p[0], 'img' => (string) ( $p[1] ?? '' ) );
		}
		if ( ! $cur ) {
			$cur = array( 'title' => $title, 'label' => '', 'skip' => '', 'items' => array() );
		}
		$cur['items'][] = array(
			'i'      => $n++,
			'title'  => $b[0],
			'pence'  => $pence,
			'was'    => $was > $pence ? $was : 0,
			'sku'    => $sku,
			'img'    => (string) ( $b[4] ?? '' ),
			'sizes'  => $sizes,
			'styles' => $styles,
		);
	}
	if ( $cur && $cur['items'] ) {
		$steps[] = $cur;
	}
	return $steps;
}

/** Every item, by number. */
function ew_xtra_list( $raw ) {
	$out = array();
	foreach ( ew_xtra_steps( $raw ) as $st ) {
		foreach ( $st['items'] as $it ) {
			$out[ $it['i'] ] = $it;
		}
	}
	return $out;
}

/** What has already been bought as extras on a booking. */
function ew_xtra_bought( $bid ) {
	$b = json_decode( (string) get_post_meta( $bid, '_ewt_extras', true ), true );
	return is_array( $b ) ? $b : array();
}

/** One bought line in words. */
function ew_xtra_words( $l, $f ) {
	$w = (string) $l['title'];
	foreach ( array( 'size', 'style' ) as $k ) {
		if ( '' !== (string) ( $l[ $k ] ?? '' ) ) {
			$w .= ' · ' . preg_replace( '/^(ADULT|KIDS|WOMENS)\s+/i', '', (string) $l[ $k ] );
		}
	}
	if ( ! empty( $l['wrap'] ) ) {
		$w .= ' · ' . (string) $f['extras_wrapped'];
	}
	return $w;
}

/** The block a booking was made on, and its fields. */
function ew_xtra_block( $bid ) {
	$post = get_post( (int) get_post_meta( $bid, '_ewt_page', true ) );
	if ( ! $post || ! function_exists( 'ew_tix_block_on' ) ) {
		return array( null, array() );
	}
	$block = ew_tix_block_on( $post );
	return array( $post, (array) ( $block['fields'] ?? array() ) + ew_xtra_defaults() );
}

/** The claim page's words and shirt-page settings for printing; 0 pence = no printing. */
function ew_xtra_print_setup() {
	if ( ! function_exists( 'ew_claim_defaults' ) || ! function_exists( 'ew_claim_print_pence' ) ) {
		return array( array(), 0 );
	}
	$ca = ew_claim_defaults();
	return array( $ca, ew_claim_print_pence( $ca ) );
}

/* --- The website: offered on the page they come back to after paying ---- */

add_filter( 'ew_tix_extras_html', function ( $h, $a, $s, $bid ) {
	$steps = ew_xtra_steps( $a['extras'] ?? '', (string) ( $a['extras_title'] ?? '' ) );
	if ( ! $steps || ! $bid || empty( $s['id'] ) || ! function_exists( 'ew_claim_css' ) ) {
		return $h;
	}
	if ( ew_xtra_bought( $bid ) ) {
		return $h; // Already done once: straight to the tickets in the app.
	}
	$tick = function_exists( 'ew_claim_tick_svg' ) ? ew_claim_tick_svg() : '';
	$box  = '<span class="ewc-obox"><svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#101010" stroke-width="3" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></span>';

	// The left of the ticket: the next home game, as the claim page shows it, or the event.
	$ca = function_exists( 'ew_claim_defaults' ) ? ew_claim_defaults() : array();
	if ( 'next' === strtolower( trim( (string) $a['extras_ticket'] ) ) && function_exists( 'ew_claim_live' ) ) {
		$ca['follow'] = 'next';
		$ca           = ew_claim_live( $ca );
		$left         = ew_claim_match_html( $ca );
	} else {
		$left = '<div class="ewc-match"><div class="ewc-names"><p class="ewc-team">' . esc_html( (string) ( $a['event'] ?? '' ) ) . '</p></div>'
			. ( '' !== (string) ( $a['sub'] ?? '' ) ? '<p class="ewc-date">' . esc_html( (string) $a['sub'] ) . '</p>' : '' ) . '</div>';
	}
	$bg = ew_xtra_img( (string) ( $ca['background'] ?? 'claim/ticket-bg.jpg' ) );

	list( $pa, $pp ) = ew_xtra_print_setup();
	$print = '1' === trim( (string) $a['extras_print'] ) && $pp > 0;

	$paid  = (int) ( $s['amount_total'] ?? 0 );
	$money = function ( $p ) {
		return ew_tix_money( (int) $p );
	};
	$x  = '<section class="ewc ewx-claim" data-session="' . esc_attr( $s['id'] ) . '" data-rest="' . esc_url( rest_url( 'eastwood/v1/tickets/extras' ) ) . '"';
	$x .= ' data-added="' . esc_attr( $a['extras_added'] ) . '" data-shirt="' . esc_attr( $a['extras_shirt'] ) . '" data-add="' . esc_attr( $a['extras_add'] ) . '" data-err="' . esc_attr( $a['extras_err'] ) . '"';
	$x .= ' data-tline="' . esc_attr( (string) get_post_meta( $bid, '_ewt_lines', true ) ) . '" data-tpaid="' . (int) $paid . '">';
	$x .= '<div class="ewc-tk"' . ( '' !== $bg ? ' style="background-image:url(' . esc_url( $bg ) . ')"' : '' ) . '>';
	$x .= '<div class="ewx-left">' . $left . '</div>';
	if ( $print ) {
		$x .= '<div class="ewc-match ewc-shirtside ewx-shirtside" hidden><div class="ewc-prev"><img src="' . esc_url( ew_xtra_img( $pa['print_back'] ) ) . '" alt="" width="700" height="764"><b></b><i></i></div></div>';
	}
	$x .= '<div class="ewc-stub">';

	foreach ( $steps as $n => $st ) {
		$save = 0;
		foreach ( $st['items'] as $it ) {
			$save = max( $save, $it['was'] ? $it['was'] - $it['pence'] : 0 );
		}
		$x .= '<div class="ewc-offer ewx-step"' . ( $n ? ' hidden' : '' ) . '>';
		$x .= '<p class="ewc-tickline">' . $tick . '<span class="ewx-tick">' . esc_html( str_replace( '{price}', $money( $paid ), $a['extras_paid'] ) ) . '</span></p>';
		$x .= '<p class="ewc-otitle">' . esc_html( $st['title'] ) . '</p>';
		if ( '' !== $st['label'] || $save ) {
			$x .= '<p class="ewc-olab ewx-lab">' . esc_html( $st['label'] );
			if ( $save && '' !== $a['extras_save'] ) {
				$x .= ' <span class="ewx-save">' . esc_html( str_replace( '{price}', $money( $save ), $a['extras_save'] ) ) . '</span>';
			}
			$x .= '</p>';
		}
		foreach ( $st['items'] as $it ) {
			$img = '' !== $it['img'] ? $it['img'] : (string) ( $it['styles'][0]['img'] ?? '' );
			$x  .= '<div class="ewc-orow" data-i="' . (int) $it['i'] . '" data-p="' . (int) $it['pence'] . '" data-was="' . (int) $it['was'] . '" data-sku="' . ( '' !== $it['sku'] ? '1' : '' ) . '" data-t="' . esc_attr( $it['title'] ) . '">';
			$x  .= '<button type="button" class="ewc-otop" aria-pressed="false">' . $box;
			$x  .= '<img src="' . esc_url( ew_xtra_img( $img ) ) . '" alt="">';
			$x  .= '<span class="ewc-oname">' . esc_html( $it['title'] ) . '</span><span class="ewc-oprice">';
			if ( $it['was'] ) {
				$x .= '<s class="ewx-was">' . esc_html( $money( $it['was'] ) ) . '</s>';
			}
			$x .= esc_html( $money( $it['pence'] ) ) . '</span></button>';
			if ( $it['styles'] ) {
				$x .= '<div class="ewc-osizes ewx-styles" hidden><span class="ewc-oslab">' . esc_html( $a['extras_style'] ) . '</span>';
				foreach ( $it['styles'] as $k => $sy ) {
					$x .= '<button type="button" data-style="' . esc_attr( $sy['name'] ) . '" data-img="' . esc_url( ew_xtra_img( '' !== $sy['img'] ? $sy['img'] : $img ) ) . '"' . ( $k ? '' : ' class="on"' ) . '>' . esc_html( $sy['name'] ) . '</button>';
				}
				$x .= '</div>';
			}
			if ( $it['sizes'] ) {
				$x .= '<div class="ewc-osizes ewx-sizes" hidden><span class="ewc-oslab">' . esc_html( $a['extras_size'] ) . '</span>';
				foreach ( $it['sizes'] as $sz ) {
					$x .= '<button type="button" data-size="' . esc_attr( $sz['size'] ) . '"' . ( $sz['in'] ? '' : ' disabled' ) . '>' . esc_html( $sz['short'] ) . '</button>';
				}
				$x .= '</div>';
			}
			$x .= '</div>';
		}
		if ( '' !== trim( (string) $a['extras_wrap'] ) ) {
			$x .= '<label class="ewc-tick ewx-wrap"><input type="checkbox" checked><span>' . esc_html( $a['extras_wrap'] ) . '</span></label>';
		}
		$x .= '<p class="ewc-err ewx-msg" role="alert"></p>';
		$x .= '<button type="button" class="ewc-btn ewc-opay ewx-pay" disabled>' . esc_html( trim( (string) strstr( $a['extras_add'] . '{price}', '{price}', true ) ) ) . '</button>';
		$x .= '<p class="ewc-pcard">' . esc_html( $a['extras_card'] ) . '</p>';
		$x .= '<p class="ewc-oskip"><button type="button" class="ewx-skip">' . esc_html( '' !== $st['skip'] ? $st['skip'] : $a['extras_skip'] ) . '</button></p>';
		$x .= '</div>';
	}

	if ( $print ) {
		$squad = function_exists( 'ew_claim_squad' ) ? ew_claim_squad( $pa ) : array();
		$max   = function_exists( 'ew_claim_print_max' ) ? ew_claim_print_max( $pa ) : 12;
		$x    .= '<div class="ewc-print ewx-print" hidden data-max="' . (int) $max . '" data-prints="' . esc_attr( $pa['print_prints'] ) . '" data-and="' . esc_attr( $pa['print_and'] ) . '" data-bad="' . esc_attr( $pa['print_bad'] ) . '" data-go="' . esc_attr( $pa['print_go'] ) . '" data-addp="' . esc_attr( str_replace( '{price}', $money( $pp ), $pa['print_add'] ) ) . '" data-pp="' . (int) $pp . '">';
		$x    .= '<p class="ewc-tickline">' . $tick . '<span class="ewx-tick"></span></p>';
		$x    .= '<p class="ewc-ptitle">' . esc_html( $pa['print_shirt'] ) . '</p><p class="ewc-psub ewx-psub"></p>';
		$x    .= '<div class="ewc-pbox"><p class="ewc-plab">' . esc_html( $pa['print_title'] ) . '</p>';
		$x    .= '<div class="ewc-pmodes" role="group"><button type="button" data-m="player" class="on" aria-pressed="true">' . esc_html( $pa['print_players'] ) . '</button><button type="button" data-m="custom" aria-pressed="false">' . esc_html( $pa['print_custom'] ) . '</button><button type="button" data-m="none" aria-pressed="false">' . esc_html( $pa['print_none'] ) . '</button></div>';
		$x    .= '<div class="ewc-pplayer"><select class="ewc-psel"><option value="">' . esc_html( $pa['print_pick'] ) . '</option>';
		foreach ( $squad as $k => $p ) {
			$x .= '<option value="' . (int) $k . '" data-n="' . esc_attr( $p['n'] ) . '" data-last="' . esc_attr( $p['last'] ) . '">' . esc_html( ( '' !== $p['n'] ? $p['n'] . ' · ' : '' ) . $p['w'] ) . '</option>';
		}
		$x .= '</select><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="#101010" stroke-width="2" aria-hidden="true"><path d="M5 9l7 7 7-7"/></svg></div>';
		$x .= '<div class="ewc-pcustom" hidden><div class="ewc-pf"><label for="ewxPName">' . esc_html( $pa['print_name'] ) . '</label><input id="ewxPName" type="text" maxlength="' . (int) $max . '" autocomplete="off"></div>';
		$x .= '<div class="ewc-pf ewc-pfnum"><label for="ewxPNum">' . esc_html( $pa['print_num'] ) . '</label><input id="ewxPNum" type="text" inputmode="numeric" maxlength="2" autocomplete="off"><small>' . esc_html( $pa['print_range'] ) . '</small></div></div>';
		$x .= '<p class="ewc-pwhat"></p></div>';
		$x .= '<p class="ewc-err ewx-msg" role="alert"></p>';
		$x .= '<button type="button" class="ewc-btn ewc-padd ewx-padd" disabled>' . esc_html( str_replace( '{price}', $money( $pp ), $pa['print_add'] ) ) . '</button>';
		$x .= '<p class="ewc-pcard">' . esc_html( $a['extras_card'] ) . '</p>';
		$x .= '<p class="ewc-pwarn">' . esc_html( $pa['print_warn'] ) . ' <a href="/terms/">' . esc_html( (string) ( $pa['terms_word'] ?? 'Full terms' ) ) . '</a></p>';
		$x .= '</div>';
	}

	$x .= '<div class="ewx-done" hidden><p class="ewc-done">' . esc_html( $a['extras_done'] ) . '</p>';
	$x .= '<div class="ewc-rec ewx-rec" data-total="' . esc_attr( $a['extras_total'] ) . '"></div><div class="ewc-grow"></div>';
	if ( '' !== trim( (string) $a['extras_collect'] ) ) {
		$x .= '<p class="ewc-small">' . esc_html( $a['extras_collect'] ) . '</p>';
	}
	$x .= '</div>';
	$x .= '</div></div></section>';

	static $css = false;
	if ( ! $css ) {
		$css = true;
		$x   = '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Oswald:wght@700&amp;display=swap"><style>' . ew_claim_css() . ( function_exists( 'ew_claim_shirt_css' ) ? ew_claim_shirt_css() : '' ) . ew_xtra_css() . '</style>' . $x;
	}
	return $h . $x;
}, 10, 4 );

/* --- One place that charges the saved card and writes it on the booking -- */

/** The card a booking was paid with: array( customer, payment method ), or empties. */
function ew_xtra_card( $bid ) {
	$sid = (string) get_post_meta( $bid, '_ewt_session', true );
	$s   = '' !== $sid ? ew_tix_stripe( 'GET', 'checkout/sessions/' . rawurlencode( $sid ) . '?expand[]=payment_intent' ) : array();
	$pi  = (array) ( $s['payment_intent'] ?? array() );
	$pm  = is_array( $pi['payment_method'] ?? null ) ? ( $pi['payment_method']['id'] ?? '' ) : (string) ( $pi['payment_method'] ?? '' );
	$cus = is_array( $s['customer'] ?? null ) ? ( $s['customer']['id'] ?? '' ) : (string) ( $s['customer'] ?? '' );
	return array( (string) $cus, (string) $pm );
}

/** One off-session charge to that card. True when it went through. */
function ew_xtra_take( $bid, $post, $pence, $words, $kind ) {
	list( $cus, $pm ) = ew_xtra_card( $bid );
	if ( '' === $pm || '' === $cus || $pence <= 0 ) {
		return false;
	}
	$event = (string) get_post_meta( $bid, '_ewt_event', true );
	$pay   = ew_tix_stripe( 'POST', 'payment_intents', array(
		'amount'            => (string) (int) $pence,
		'currency'          => 'gbp',
		'customer'          => $cus,
		'payment_method'    => $pm,
		'off_session'       => 'true',
		'confirm'           => 'true',
		'description'       => mb_substr( trim( $event . ' · ' . $words, ' ·' ), 0, 500 ),
		'receipt_email'     => (string) get_post_meta( $bid, '_ewt_email', true ),
		'metadata[page]'    => (string) $post->ID,
		'metadata[booking]' => (string) $bid,
		'metadata[kind]'    => $kind,
	) );
	return 'succeeded' === ( $pay['status'] ?? '' );
}

/** Write what has been bought on the booking (and the bookings list's Extra column). */
function ew_xtra_save( $bid, $bought, $f, $add ) {
	update_post_meta( $bid, '_ewt_extras', wp_slash( wp_json_encode( $bought, JSON_UNESCAPED_UNICODE ) ) );
	$all = array();
	foreach ( $bought as $l ) {
		$all[] = ew_xtra_words( $l, $f );
	}
	update_post_meta( $bid, '_ewt_extra', implode( '; ', $all ) );
	update_post_meta( $bid, '_ewt_paid', (int) get_post_meta( $bid, '_ewt_paid', true ) + (int) $add );
}

/**
 * Charge the picks to the card the booking was paid with and record them.
 *
 * @param int   $bid   Booking id.
 * @param array $picks list of array( i, size, style, wrap ).
 * @return array|WP_Error
 */
function ew_xtra_charge( $bid, $picks ) {
	list( $post, $f ) = ew_xtra_block( $bid );
	$err  = new WP_Error( 'ewx', (string) $f['extras_err'], array( 'status' => 400 ) );
	$list = ew_xtra_list( $f['extras'] ?? '' );
	if ( ! $post || ! $list || 'paid' !== get_post_meta( $bid, '_ewt_status', true ) ) {
		return $err;
	}
	// Once the event is over there is nothing to add to it, the same as the tickets themselves.
	if ( function_exists( 'ew_event_is_past' ) && ew_event_is_past( $post->post_name ) ) {
		return $err;
	}
	$wrapping = '' !== trim( (string) $f['extras_wrap'] );
	$lines    = array();
	$total    = 0;
	foreach ( array_slice( (array) $picks, 0, 30 ) as $p ) {
		$p  = (array) $p;
		$it = $list[ (int) ( $p['i'] ?? -1 ) ] ?? null;
		if ( ! $it ) {
			continue;
		}
		$size = '';
		if ( $it['sizes'] ) {
			$want = (string) ( $p['size'] ?? '' );
			foreach ( $it['sizes'] as $sz ) {
				if ( $sz['size'] === $want && $sz['in'] ) {
					$size = $sz['size'];
				}
			}
			if ( '' === $size ) {
				continue;
			}
		}
		$style = '';
		if ( $it['styles'] ) {
			$want = (string) ( $p['style'] ?? '' );
			foreach ( $it['styles'] as $sy ) {
				if ( $sy['name'] === $want ) {
					$style = $sy['name'];
				}
			}
			if ( '' === $style ) {
				$style = $it['styles'][0]['name'];
			}
		}
		$lines[] = array(
			'title' => $it['title'],
			'size'  => $size,
			'style' => $style,
			'wrap'  => $wrapping && ! empty( $p['wrap'] ),
			'pence' => $it['pence'],
			'sku'   => $it['sku'],
		);
		$total  += $it['pence'];
	}
	if ( ! $lines ) {
		return $err;
	}
	$words = array();
	foreach ( $lines as $l ) {
		$words[] = ew_xtra_words( $l, $f );
	}
	if ( ! ew_xtra_take( $bid, $post, $total, implode( ', ', $words ), 'extras' ) ) {
		return new WP_Error( 'ewx', (string) $f['extras_err'], array( 'status' => 402 ) );
	}
	$bought = array_merge( ew_xtra_bought( $bid ), $lines );
	ew_xtra_save( $bid, $bought, $f, $total );

	// Shirts come off the till's count, the same as a shirt sold on the shirt page.
	$shirts = array();
	foreach ( $bought as $l ) {
		if ( '' !== (string) ( $l['sku'] ?? '' ) && '' !== (string) ( $l['size'] ?? '' ) ) {
			$shirts[] = array( $l['sku'], preg_replace( '/^(ADULT|KIDS|WOMENS)\s+/i', '', $l['size'] ) );
		}
	}
	if ( $shirts && function_exists( 'ew_sq_record_sale' ) ) {
		update_post_meta( $bid, '_ewt_shirts', wp_slash( wp_json_encode( $shirts ) ) );
		delete_post_meta( $bid, '_ewt_sq_stock' );
		ew_sq_record_sale( $bid );
	}
	if ( function_exists( 'ew_tix_crm' ) ) {
		ew_tix_crm( $f['crm_hook'] ?? '', $bid, 'upsell' );
	}
	return array(
		'ok'    => true,
		'lines' => array_map( function ( $l ) use ( $f ) {
			return array( 'w' => ew_xtra_words( $l, $f ), 'p' => ew_tix_money( $l['pence'] ), 'pence' => (int) $l['pence'] );
		}, $lines ),
		'pence' => $total,
		'total' => ew_tix_money( $total ),
		'shirt' => (bool) array_filter( $lines, function ( $l ) {
			return '' !== $l['sku'] && '' !== $l['size'];
		} ),
	);
}

/**
 * Printing on a shirt bought as an extra: the shirt page's price, the same
 * rules as the claim page (a squad player, or a name and/or a number).
 */
function ew_xtra_print( $bid, $pr ) {
	list( $post, $f ) = ew_xtra_block( $bid );
	list( $pa, $pp )  = ew_xtra_print_setup();
	$err  = new WP_Error( 'ewx', (string) $f['extras_err'], array( 'status' => 400 ) );
	if ( ! $post || ! $pp || '1' !== trim( (string) $f['extras_print'] ) || '' !== (string) get_post_meta( $bid, '_ewt_print', true ) ) {
		return $err;
	}
	if ( function_exists( 'ew_event_is_past' ) && ew_event_is_past( $post->post_name ) ) {
		return $err;
	}
	$shirt = null;
	foreach ( ew_xtra_bought( $bid ) as $l ) {
		if ( '' !== (string) ( $l['sku'] ?? '' ) && '' !== (string) ( $l['size'] ?? '' ) ) {
			$shirt = $l;
		}
	}
	if ( ! $shirt ) {
		return $err;
	}
	$pr    = (array) $pr;
	$max   = function_exists( 'ew_claim_print_max' ) ? ew_claim_print_max( $pa ) : 12;
	$name  = '';
	$num   = '';
	$squad = function_exists( 'ew_claim_squad' ) ? ew_claim_squad( $pa ) : array();
	if ( isset( $pr['player'] ) && '' !== (string) $pr['player'] ) {
		$p = $squad[ (int) $pr['player'] ] ?? null;
		if ( ! $p ) {
			return $err;
		}
		$name = $p['last'];
		$num  = $p['n'];
	} else {
		$name = strtoupper( mb_substr( preg_replace( "/[^A-Za-z '.-]/", '', (string) ( $pr['name'] ?? '' ) ), 0, $max ) );
		$num  = preg_replace( '/[^0-9]/', '', (string) ( $pr['num'] ?? '' ) );
		if ( '' !== $num && ( (int) $num < 1 || (int) $num > 99 ) ) {
			return new WP_Error( 'ewx', (string) $pa['print_bad'], array( 'status' => 400 ) );
		}
	}
	$label = trim( $name . ' ' . $num );
	if ( '' === $label ) {
		return new WP_Error( 'ewx', (string) $pa['print_bad'], array( 'status' => 400 ) );
	}
	if ( ! ew_xtra_take( $bid, $post, $pp, 'Printing · ' . $label, 'print' ) ) {
		return new WP_Error( 'ewx', (string) $f['extras_err'], array( 'status' => 402 ) );
	}
	update_post_meta( $bid, '_ewt_print', $label );
	update_post_meta( $bid, '_ewt_print_paid', (int) $pp );
	$bought   = ew_xtra_bought( $bid );
	$bought[] = array( 'title' => 'Printing', 'size' => '', 'style' => $label, 'wrap' => false, 'pence' => $pp, 'sku' => '' );
	ew_xtra_save( $bid, $bought, $f, $pp );
	return array( 'ok' => true, 'lines' => array( array( 'w' => 'Printing · ' . $label, 'p' => ew_tix_money( $pp ), 'pence' => (int) $pp ) ), 'pence' => $pp );
}

/* --- The API: the website after paying, and the fan app ------------------ */

/** The booking a request is about: the Stripe session (website) or id and key (app). */
function ew_xtra_req_booking( $req ) {
	$sid = (string) $req->get_param( 'session' );
	if ( preg_match( '/^cs_[A-Za-z0-9_]+$/', $sid ) && function_exists( 'ew_tix_booking_for' ) ) {
		$s = ew_tix_stripe( 'GET', 'checkout/sessions/' . rawurlencode( $sid ) );
		return ( ! empty( $s['id'] ) && 'paid' === ( $s['payment_status'] ?? '' ) ) ? (int) ew_tix_booking_for( $s ) : 0;
	}
	$bid = (int) $req->get_param( 'b' );
	$key = (string) $req->get_param( 'k' );
	return ( $bid && '' !== $key && function_exists( 'ew_tix_key' ) && hash_equals( ew_tix_key( $bid ), $key ) ) ? $bid : 0;
}

add_action( 'rest_api_init', function () {
	register_rest_route( 'eastwood/v1', '/tickets/extras', array(
		array(
			'methods'             => 'GET',
			'permission_callback' => '__return_true',
			'callback'            => function ( $req ) {
				$bid = ew_xtra_req_booking( $req );
				if ( ! $bid ) {
					return new WP_Error( 'ewx', 'Not found.', array( 'status' => 404 ) );
				}
				list( $post, $f ) = ew_xtra_block( $bid );
				$steps = array();
				foreach ( ew_xtra_steps( $f['extras'] ?? '', (string) $f['extras_title'] ) as $st ) {
					$items = array();
					foreach ( $st['items'] as $it ) {
						$items[] = array(
							'i'      => $it['i'],
							'title'  => $it['title'],
							'price'  => ew_tix_money( $it['pence'] ),
							'pence'  => $it['pence'],
							'was'    => $it['was'] ? ew_tix_money( $it['was'] ) : '',
							'img'    => esc_url_raw( ew_xtra_img( '' !== $it['img'] ? $it['img'] : (string) ( $it['styles'][0]['img'] ?? '' ) ) ),
							'sizes'  => $it['sizes'],
							'styles' => array_map( function ( $sy ) {
								return array( 'name' => $sy['name'], 'img' => esc_url_raw( ew_xtra_img( $sy['img'] ) ) );
							}, $it['styles'] ),
						);
					}
					$steps[] = array( 'title' => $st['title'], 'label' => $st['label'], 'skip' => $st['skip'], 'items' => $items );
				}
				$words = array();
				foreach ( ew_xtra_defaults() as $k => $v ) {
					if ( 'extras' !== $k ) {
						$words[ substr( $k, 7 ) ] = (string) ( $f[ $k ] ?? $v );
					}
				}
				list( $pa, $pp ) = ew_xtra_print_setup();
				return array(
					'event'  => (string) get_post_meta( $bid, '_ewt_event', true ),
					'words'  => $words,
					'steps'  => $steps,
					'print'  => ( '1' === trim( (string) $f['extras_print'] ) && $pp ) ? array( 'price' => ew_tix_money( $pp ), 'pence' => $pp ) : null,
					'bought' => ew_xtra_bought( $bid ),
				);
			},
		),
		array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'callback'            => function ( $req ) {
				$bid = ew_xtra_req_booking( $req );
				if ( ! $bid ) {
					return new WP_Error( 'ewx', 'That did not work, so nothing was taken.', array( 'status' => 400 ) );
				}
				$pr = $req->get_param( 'print' );
				if ( is_array( $pr ) ) {
					return ew_xtra_print( $bid, $pr );
				}
				return ew_xtra_charge( $bid, (array) $req->get_param( 'picks' ) );
			},
		),
	) );
} );

/* --- Look and behaviour ---------------------------------------------------- */

/* The claim page's ticket, always laid out as on a phone: it sits in the booking column. */
function ew_xtra_css() {
	return <<<'CSS'
.ewx-claim{margin:0 0 18px;text-align:left}
.ewx-claim .ewc-tk{grid-template-columns:minmax(0,1fr);min-height:0}
.ewx-claim .ewc-match{padding:28px 24px;gap:22px}
.ewx-claim .ewc-team{font-size:44px}
.ewx-claim .ewc-v{font-size:30px}
.ewx-claim .ewc-crests{gap:14px}
.ewx-claim .ewc-crests img{width:64px;height:64px}
.ewx-claim .ewc-date{font-size:22px}
.ewx-claim .ewc-time{font-size:44px}
.ewx-claim .ewc-stub{border-left:0;border-top:3px dashed rgba(255,255,255,.85);padding:28px 22px}
.ewx-claim .ewc-shirtside{padding:22px}
.ewx-claim .ewc-prev{width:300px}
.ewx-claim .ewc-prev b{font-size:30px;line-height:22px}
.ewx-claim .ewc-prev i{font-size:110px;line-height:81px}
.ewx-claim .ewx-lab{display:flex;align-items:center;gap:8px;flex-wrap:wrap}
.ewx-claim .ewx-save{background:#CC0000;color:#fff;border-radius:4px;padding:3px 8px;letter-spacing:.08em}
.ewx-claim .ewx-was{font-size:20px;color:#8a8a8a;margin-right:8px;text-decoration-thickness:2px}
.ewx-claim .ewc-oprice{white-space:nowrap}
.ewx-claim .ewx-pay s{opacity:.7;font-weight:600;margin-left:6px}
.ewx-claim .ewx-wrap{margin:6px 0 14px}
.ewx-claim .ewc-err:empty{display:none}
.ewx-claim [hidden]{display:none!important}
CSS;
}

function ew_xtra_js() {
	return <<<'JS'
(function(){
  document.querySelectorAll('.ewx-claim').forEach(function(root){
    var D=root.dataset, steps=[].slice.call(root.querySelectorAll('.ewx-step')), P=root.querySelector('.ewx-print'),
        done=root.querySelector('.ewx-done'), left=root.querySelector('.ewx-left'), side=root.querySelector('.ewx-shirtside'),
        rec=[], cur=0, shirt=null;
    if(D.tline){ rec.push({w:D.tline,p:+D.tpaid}); }
    function money(p){return '£'+(p/100).toFixed(2).replace(/\.00$/,'');}
    function esc(s){return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
    function post(body){
      body.session=D.session;
      return fetch(D.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify(body)})
        .then(function(r){return r.json();}).then(function(j){ if(!j||!j.ok) throw new Error((j&&j.message)||D.err); return j; });
    }
    function show(el, tick){
      steps.concat([P,done]).forEach(function(s){ if(s) s.hidden = s!==el; });
      if(tick){ var t=el.querySelector('.ewx-tick'); if(t) t.textContent=tick; }
      var onPrint = el===P;
      if(side){ side.hidden=!onPrint; left.hidden=onPrint; }
      if(el===done){ drawRec(); }
      var top=root.getBoundingClientRect().top+scrollY-80; if(scrollY>top) window.scrollTo({top:top,behavior:'smooth'});
    }
    function next(tick){
      cur++;
      if(cur<steps.length){ show(steps[cur],tick); } else { show(done); }
    }
    function drawRec(){
      var box=root.querySelector('.ewx-rec'), t=0, h='';
      rec.forEach(function(l){ t+=l.p; h+='<p><span>'+esc(l.w)+'</span><span>'+money(l.p)+'</span></p>'; });
      h+='<p class="ewc-rec-t"><span>'+esc(box.dataset.total)+'</span><span>'+money(t)+'</span></p>';
      box.innerHTML=h;
    }
    steps.forEach(function(st){
      var rows=[].slice.call(st.querySelectorAll('.ewc-orow')), pay=st.querySelector('.ewx-pay'), msg=st.querySelector('.ewx-msg'),
          wrap=st.querySelector('.ewx-wrap input'), row=-1, size='', style='';
      function paint(){
        rows.forEach(function(r,n){
          var on=n===row; r.classList.toggle('on',on);
          r.querySelector('.ewc-otop').setAttribute('aria-pressed',on?'true':'false');
          r.querySelectorAll('.ewc-osizes').forEach(function(o){ o.hidden=!on; });
          r.querySelectorAll('.ewx-sizes button').forEach(function(b){ b.classList.toggle('on', on && b.dataset.size===size); });
        });
        var r=rows[row], need=r && r.querySelector('.ewx-sizes');
        pay.disabled=!(r && (!need || size));
        if(r){
          pay.innerHTML=esc(D.add.replace('{price}',money(+r.dataset.p)))+(+r.dataset.was?' <s>'+money(+r.dataset.was)+'</s>':'');
        }
      }
      rows.forEach(function(r,n){
        r.querySelector('.ewc-otop').addEventListener('click',function(){
          if(row!==n){ row=n; size=''; var s=r.querySelector('.ewx-styles button.on'); style=s?s.dataset.style:''; msg.textContent=''; paint(); }
        });
        r.querySelectorAll('.ewx-styles button').forEach(function(b){
          b.addEventListener('click',function(){
            r.querySelectorAll('.ewx-styles button').forEach(function(o){ o.classList.toggle('on',o===b); });
            style=b.dataset.style; if(b.dataset.img){ r.querySelector('.ewc-otop img').src=b.dataset.img; }
          });
        });
        r.querySelectorAll('.ewx-sizes button').forEach(function(b){
          b.addEventListener('click',function(){ if(b.disabled) return; size=b.dataset.size; paint(); });
        });
      });
      pay.addEventListener('click',function(){
        var r=rows[row]; if(!r||pay.disabled) return;
        pay.disabled=true; msg.textContent='';
        post({picks:[{i:+r.dataset.i,size:size,style:style,wrap:!!(wrap&&wrap.checked)}]}).then(function(j){
          j.lines.forEach(function(l){ rec.push({w:l.w,p:+l.pence}); });
          var price=money(j.pence);
          if(j.shirt && P){
            shirt={t:r.dataset.t,size:(r.querySelector('.ewx-sizes button.on')||{}).textContent||''};
            P.querySelector('.ewx-psub').textContent=shirt.t+(shirt.size?' · '+shirt.size:'');
            show(P, D.shirt.replace('{price}',price));
          } else {
            next(D.added.replace('{price}',price));
          }
        }).catch(function(e){ pay.disabled=false; msg.textContent=(e&&e.message)||D.err; });
      });
      st.querySelector('.ewx-skip').addEventListener('click',function(){ next(); });
      paint();
    });
    if(P){
      var mode='player', sel=P.querySelector('.ewc-psel'), nm=P.querySelector('#ewxPName'), nu=P.querySelector('#ewxPNum'),
          add=P.querySelector('.ewx-padd'), what=P.querySelector('.ewc-pwhat'), pmsg=P.querySelector('.ewx-msg'),
          pvN=side&&side.querySelector('.ewc-prev b'), pvI=side&&side.querySelector('.ewc-prev i');
      function chosen(){
        if(mode==='player'){ var o=sel.options[sel.selectedIndex]; return o&&o.value!==''?{n:o.dataset.last||'',i:o.dataset.n||''}:null; }
        if(mode==='custom'){ var n=(nm.value||'').toUpperCase().slice(0,+P.dataset.max), i=(nu.value||'').replace(/\D/g,''); return (n||i)?{n:n,i:i}:null; }
        return null;
      }
      function ppaint(){
        P.querySelectorAll('.ewc-pmodes button').forEach(function(b){ var on=b.dataset.m===mode; b.classList.toggle('on',on); b.setAttribute('aria-pressed',on?'true':'false'); });
        P.querySelector('.ewc-pplayer').hidden=mode!=='player'; P.querySelector('.ewc-pcustom').hidden=mode!=='custom';
        var c=chosen();
        if(pvN){ pvN.textContent=c?c.n:''; pvI.textContent=c?c.i:''; }
        what.textContent=c?P.dataset.prints.replace('{what}',[c.n,c.i].filter(Boolean).join(' '+P.dataset.and+' ')):'';
        if(mode==='none'){ add.disabled=false; add.textContent=P.dataset.go; } else { add.disabled=!c; add.textContent=P.dataset.addp; }
      }
      P.querySelectorAll('.ewc-pmodes button').forEach(function(b){ b.addEventListener('click',function(){ mode=b.dataset.m; pmsg.textContent=''; ppaint(); }); });
      [sel,nm,nu].forEach(function(el){ el.addEventListener('input',ppaint); el.addEventListener('change',ppaint); });
      add.addEventListener('click',function(){
        if(add.disabled) return;
        if(mode==='none'){ next(); return; }
        var body=mode==='player'?{player:sel.value}:{name:nm.value,num:nu.value};
        add.disabled=true; pmsg.textContent='';
        post({print:body}).then(function(j){
          j.lines.forEach(function(l){ rec.push({w:l.w,p:+l.pence}); });
          next(D.added.replace('{price}',money(j.pence)));
        }).catch(function(e){ add.disabled=false; pmsg.textContent=(e&&e.message)||D.err; });
      });
      ppaint();
    }
  });
})();
JS;
}

/* Printed wherever the tickets block prints its own script. */
add_action( 'wp_enqueue_scripts', function () {
	if ( wp_script_is( 'ew-tix', 'enqueued' ) || wp_script_is( 'ew-tix', 'registered' ) ) {
		wp_add_inline_script( 'ew-tix', ew_xtra_js() );
	}
}, 99 );
