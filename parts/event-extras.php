<?php
/**
 * Extras on an event booking: things bought straight after the tickets,
 * charged to the same card in one tap (the Christmas stocking fillers
 * first, then any event).
 *
 * The list lives on the tickets block, field `extras`, one extra per line
 * (or split by ";"):
 *
 *   Title | price | was price | shop sku | picture
 *
 *   Eastwood bobble hat | 9.95
 *   Eastwood scarf | 9.95
 *   Kids home shirt | 20 | 30 | home-shirt-2627-kids | /wp-content/...jpg
 *
 * A shop sku gives the extra sizes, read from the shop the same way the
 * shirt page and the ticket claim read them (sizes in stock from Square),
 * and a shirt sold here comes off the till's count (square-stock.php).
 * The price is the block's, never the browser's. An empty field means no
 * extras, and the page is exactly as before.
 *
 * Where the booking has children's names (the card layout's "Who's
 * coming?"), each extra can be marked for one of them, so whoever hands
 * them out knows whose is whose.
 *
 * The same extras are offered in two places from this one file:
 *   - the website, on the page they come back to after paying;
 *   - the fan app, through GET/POST /eastwood/v1/tickets/extras with the
 *     booking's id and key, until the event is over.
 *
 * Every word the booker sees is a field on the tickets block (extras_*).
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
		'extras_sub'    => '',
		'extras_for'    => 'Who is it for?',
		'extras_size'   => 'Size',
		'extras_add'    => 'Add',
		'extras_added'  => 'Added',
		'extras_was'    => 'Was',
		'extras_pay'    => 'Add to my booking',
		'extras_skip'   => 'No thanks',
		'extras_done'   => 'Added to your booking.',
		'extras_note'   => '',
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

/** The extras written on a block, as a list. */
function ew_xtra_list( $raw ) {
	$out = array();
	foreach ( preg_split( '/[;\r\n]+/', (string) $raw ) as $line ) {
		$b = array_map( 'trim', explode( '|', $line ) );
		if ( '' === ( $b[0] ?? '' ) ) {
			continue;
		}
		$pence = (int) round( (float) preg_replace( '/[^0-9.]/', '', (string) ( $b[1] ?? '' ) ) * 100 );
		if ( $pence <= 0 ) {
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
		$out[] = array(
			'title' => $b[0],
			'pence' => $pence,
			'was'   => $was > $pence ? $was : 0,
			'sku'   => $sku,
			'img'   => (string) ( $b[4] ?? '' ),
			'sizes' => $sizes,
		);
	}
	return $out;
}

/** The children's first names on a booking, if it has any. */
function ew_xtra_kids( $bid ) {
	$list = json_decode( (string) get_post_meta( $bid, '_ewt_child_list', true ), true );
	$out  = array();
	foreach ( (array) $list as $c ) {
		$n = trim( (string) ( $c['name'] ?? '' ) );
		if ( '' !== $n ) {
			$out[] = $n;
		}
	}
	return array_values( array_unique( $out ) );
}

/** What has already been bought as extras on a booking. */
function ew_xtra_bought( $bid ) {
	$b = json_decode( (string) get_post_meta( $bid, '_ewt_extras', true ), true );
	return is_array( $b ) ? $b : array();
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

/* --- The website: offered on the page they come back to after paying ---- */

add_filter( 'ew_tix_extras_html', function ( $h, $a, $s, $bid ) {
	$list = ew_xtra_list( $a['extras'] ?? '' );
	if ( ! $list || ! $bid || empty( $s['id'] ) ) {
		return $h;
	}
	$kids = ew_xtra_kids( $bid );
	$x    = '<div class="ewx-x" data-session="' . esc_attr( $s['id'] ) . '" data-rest="' . esc_url( rest_url( 'eastwood/v1/tickets/extras' ) ) . '"'
		. ' data-pay="' . esc_attr( $a['extras_pay'] ) . '" data-added="' . esc_attr( $a['extras_added'] ) . '" data-add="' . esc_attr( $a['extras_add'] ) . '"'
		. ' data-done="' . esc_attr( $a['extras_done'] ) . '" data-err="' . esc_attr( $a['extras_err'] ) . '">';
	$x .= '<p class="ewx-x-h">' . esc_html( $a['extras_title'] ) . '</p>';
	if ( '' !== $a['extras_sub'] ) {
		$x .= '<p class="ewx-x-sub">' . esc_html( $a['extras_sub'] ) . '</p>';
	}
	foreach ( $list as $i => $it ) {
		$x .= '<div class="ewx-x-it" data-i="' . (int) $i . '" data-p="' . (int) $it['pence'] . '">';
		if ( '' !== $it['img'] ) {
			$x .= '<img src="' . esc_url( $it['img'] ) . '" alt="">';
		}
		$x .= '<div class="ewx-x-tx"><p class="ewx-x-t">' . esc_html( $it['title'] ) . '</p><p class="ewx-x-p">' . esc_html( ew_tix_money( $it['pence'] ) );
		if ( $it['was'] ) {
			$x .= ' <s>' . esc_html( $a['extras_was'] . ' ' . ew_tix_money( $it['was'] ) ) . '</s>';
		}
		$x .= '</p>';
		if ( $it['sizes'] ) {
			$x .= '<label class="ewx-x-sel"><span>' . esc_html( $a['extras_size'] ) . '</span><select class="ewx-x-size"><option value=""></option>';
			foreach ( $it['sizes'] as $sz ) {
				$x .= '<option value="' . esc_attr( $sz['size'] ) . '"' . ( $sz['in'] ? '' : ' disabled' ) . '>' . esc_html( $sz['short'] ) . '</option>';
			}
			$x .= '</select></label>';
		}
		if ( $kids ) {
			$x .= '<label class="ewx-x-sel"><span>' . esc_html( $a['extras_for'] ) . '</span><select class="ewx-x-for">';
			foreach ( $kids as $k ) {
				$x .= '<option>' . esc_html( $k ) . '</option>';
			}
			$x .= '</select></label>';
		}
		$x .= '</div><button type="button" class="ewx-x-add">' . esc_html( $a['extras_add'] ) . '</button></div>';
	}
	$x .= '<ul class="ewx-x-basket" hidden></ul>';
	$x .= '<button type="button" class="ewx-x-buy" disabled>' . esc_html( $a['extras_pay'] ) . '</button>';
	if ( '' !== $a['extras_note'] ) {
		$x .= '<p class="ewx-x-note">' . esc_html( $a['extras_note'] ) . '</p>';
	}
	$x .= '<p class="ewx-x-msg" role="alert"></p>';
	$x .= '<button type="button" class="ewx-x-skip">' . esc_html( $a['extras_skip'] ) . '</button>';
	$x .= '</div>';
	return $h . $x;
}, 10, 4 );

/* --- One place that charges the saved card and writes it on the booking -- */

/**
 * Charge the picks to the card the booking was paid with and record them.
 *
 * @param int   $bid   Booking id.
 * @param array $picks list of array( i, size, for ).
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
	$kids  = ew_xtra_kids( $bid );
	$lines = array();
	$total = 0;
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
		$for     = in_array( (string) ( $p['for'] ?? '' ), $kids, true ) ? (string) $p['for'] : '';
		$lines[] = array( 'title' => $it['title'], 'size' => $size, 'for' => $for, 'pence' => $it['pence'], 'sku' => $it['sku'] );
		$total  += $it['pence'];
	}
	if ( ! $lines ) {
		return $err;
	}

	$sid = (string) get_post_meta( $bid, '_ewt_session', true );
	$s   = '' !== $sid ? ew_tix_stripe( 'GET', 'checkout/sessions/' . rawurlencode( $sid ) . '?expand[]=payment_intent' ) : array();
	$pi  = (array) ( $s['payment_intent'] ?? array() );
	$pm  = is_array( $pi['payment_method'] ?? null ) ? ( $pi['payment_method']['id'] ?? '' ) : (string) ( $pi['payment_method'] ?? '' );
	$cus = is_array( $s['customer'] ?? null ) ? ( $s['customer']['id'] ?? '' ) : (string) ( $s['customer'] ?? '' );
	if ( '' === $pm || '' === $cus ) {
		return $err;
	}
	$words = array();
	foreach ( $lines as $l ) {
		$words[] = $l['title'] . ( '' !== $l['size'] ? ' ' . $l['size'] : '' ) . ( '' !== $l['for'] ? ' (' . $l['for'] . ')' : '' );
	}
	$event = (string) get_post_meta( $bid, '_ewt_event', true );
	$pay   = ew_tix_stripe( 'POST', 'payment_intents', array(
		'amount'            => (string) $total,
		'currency'          => 'gbp',
		'customer'          => $cus,
		'payment_method'    => $pm,
		'off_session'       => 'true',
		'confirm'           => 'true',
		'description'       => mb_substr( trim( $event . ' · ' . implode( ', ', $words ), ' ·' ), 0, 500 ),
		'receipt_email'     => (string) get_post_meta( $bid, '_ewt_email', true ),
		'metadata[page]'    => (string) $post->ID,
		'metadata[booking]' => (string) $bid,
		'metadata[kind]'    => 'extras',
	) );
	if ( 'succeeded' !== ( $pay['status'] ?? '' ) ) {
		return new WP_Error( 'ewx', (string) $f['extras_err'], array( 'status' => 402 ) );
	}

	$bought = array_merge( ew_xtra_bought( $bid ), $lines );
	update_post_meta( $bid, '_ewt_extras', wp_slash( wp_json_encode( $bought, JSON_UNESCAPED_UNICODE ) ) );
	$all = array();
	foreach ( $bought as $l ) {
		$all[] = $l['title'] . ( '' !== $l['size'] ? ' ' . $l['size'] : '' ) . ( '' !== $l['for'] ? ' (' . $l['for'] . ')' : '' );
	}
	update_post_meta( $bid, '_ewt_extra', implode( '; ', $all ) );
	update_post_meta( $bid, '_ewt_paid', (int) get_post_meta( $bid, '_ewt_paid', true ) + $total );

	// Shirts come off the till's count, the same as a shirt sold on the shirt page.
	$shirts = array();
	foreach ( $bought as $l ) {
		if ( '' !== $l['sku'] && '' !== $l['size'] ) {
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
		'lines' => $words,
		'total' => ew_tix_money( $total ),
		'done'  => (string) $f['extras_done'],
	);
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
				$items = array();
				foreach ( ew_xtra_list( $f['extras'] ?? '' ) as $i => $it ) {
					$items[] = array(
						'i'     => $i,
						'title' => $it['title'],
						'price' => ew_tix_money( $it['pence'] ),
						'pence' => $it['pence'],
						'was'   => $it['was'] ? ew_tix_money( $it['was'] ) : '',
						'img'   => '' !== $it['img'] ? esc_url_raw( home_url( $it['img'] ) ) : '',
						'sizes' => $it['sizes'],
					);
				}
				$words = array();
				foreach ( ew_xtra_defaults() as $k => $v ) {
					if ( 'extras' !== $k ) {
						$words[ substr( $k, 7 ) ] = (string) ( $f[ $k ] ?? $v );
					}
				}
				return array(
					'event'  => (string) get_post_meta( $bid, '_ewt_event', true ),
					'words'  => $words,
					'items'  => $items,
					'for'    => ew_xtra_kids( $bid ),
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
				return ew_xtra_charge( $bid, (array) $req->get_param( 'picks' ) );
			},
		),
	) );
} );

/* --- Look and behaviour (printed with the tickets block's own) ------------ */

function ew_xtra_css() {
	return <<<'CSS'
.ewx-x{background:#fff;outline:3px solid #222;padding:20px 22px;margin:0 0 18px;color:#222;text-align:left}
.ewx-x .ewx-x-h{font-family:Anton,Impact,sans-serif;text-transform:uppercase;font-size:26px;line-height:1.05;margin:0 0 6px;color:#222}
.ewx-x .ewx-x-sub{font-size:14px;line-height:1.45;color:#444;margin:0 0 12px}
.ewx-x-it{display:flex;gap:12px;align-items:center;border-top:1px solid #ddd;padding:12px 0}
.ewx-x-it img{width:64px;height:64px;object-fit:cover;flex:none}
.ewx-x-tx{flex:1;min-width:0}
.ewx-x .ewx-x-t{margin:0;font-weight:700;font-size:15px;color:#222}
.ewx-x .ewx-x-p{margin:2px 0 0;font-family:Anton,Impact,sans-serif;font-size:18px;color:#222}
.ewx-x-p s{font-family:'Instrument Sans',system-ui,sans-serif;font-size:12px;color:#777;margin-left:6px}
.ewx-x-sel{display:inline-flex;align-items:center;gap:6px;margin:8px 10px 0 0}
.ewx-x-sel span{font-size:10px;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:#555}
.ewx-x-sel select{height:36px;border:2px solid #222;border-radius:0;background:#fff;color:#222;font:14px 'Instrument Sans',system-ui,sans-serif;padding:0 6px;min-width:64px}
.ewx-x-add{flex:none;font:700 11px Montserrat,'Instrument Sans',sans-serif;letter-spacing:.1em;text-transform:uppercase;color:#222;background:#fff;border:2px solid #222;padding:8px 12px;cursor:pointer;border-radius:0}
.ewx-x-add.ewt-sel{background:#222;color:#fff}
.ewx-x-basket{list-style:none;margin:10px 0 0;padding:10px 0 0;border-top:1px solid #ddd}
.ewx-x-basket[hidden]{display:none}
.ewx-x-basket li{display:flex;justify-content:space-between;gap:10px;font-size:14px;padding:3px 0}
.ewx-x-basket button{background:none;border:0;padding:0;font:inherit;font-size:12px;text-decoration:underline;color:#555;cursor:pointer}
.ewx-x-buy{display:block;width:100%;height:54px;margin-top:12px;background:#E00000;color:#fff;border:0;border-radius:0;font-family:Anton,Impact,sans-serif;font-size:22px;text-transform:uppercase;cursor:pointer}
.ewx-x-buy:disabled{opacity:.45;cursor:default}
.ewx-x .ewx-x-note{margin:8px 0 0;font-size:12px;font-weight:700;color:#222}
.ewx-x .ewx-x-msg{margin:8px 0 0;font-size:14px;font-weight:700;color:#222}
.ewx-x .ewx-x-msg:empty{display:none}
.ewx-x-skip{display:block;margin:10px auto 0;background:none;border:0;color:#555;text-decoration:underline;font:inherit;font-size:14px;cursor:pointer}
.ewx-x.ewx-x-ok .ewx-x-h{font-size:22px}
CSS;
}

function ew_xtra_js() {
	return <<<'JS'
(function(){
  document.querySelectorAll('.ewx-x').forEach(function(x){
    var picks=[], basket=x.querySelector('.ewx-x-basket'), buy=x.querySelector('.ewx-x-buy'), msg=x.querySelector('.ewx-x-msg');
    function money(p){return '£'+(p/100).toFixed(2).replace(/\.00$/,'');}
    function esc(s){return String(s).replace(/[&<>"]/g,function(c){return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
    function draw(){
      var t=0, h='';
      picks.forEach(function(p,n){t+=p.p;h+='<li><span>'+esc(p.label)+'</span><span>'+money(p.p)+' <button type="button" data-n="'+n+'">×</button></span></li>';});
      basket.innerHTML=h; basket.hidden=!picks.length;
      buy.disabled=!picks.length; buy.textContent=x.dataset.pay+(picks.length?' · '+money(t):'');
      basket.querySelectorAll('button').forEach(function(b){b.addEventListener('click',function(){picks.splice(+b.dataset.n,1);draw();});});
    }
    x.querySelectorAll('.ewx-x-it').forEach(function(it){
      var add=it.querySelector('.ewx-x-add'), size=it.querySelector('.ewx-x-size'), who=it.querySelector('.ewx-x-for');
      add.addEventListener('click',function(){
        if(size&&!size.value){size.focus();return;}
        var title=it.querySelector('.ewx-x-t').textContent;
        var label=title+(size?' '+size.options[size.selectedIndex].text:'')+(who?' · '+who.value:'');
        picks.push({i:+it.dataset.i,size:size?size.value:'',for:who?who.value:'',p:+it.dataset.p,label:label});
        msg.textContent=''; draw();
      });
    });
    buy.addEventListener('click',function(){
      if(!picks.length||buy.disabled)return;
      buy.disabled=true; msg.textContent='';
      fetch(x.dataset.rest,{method:'POST',headers:{'Content-Type':'application/json'},body:JSON.stringify({session:x.dataset.session,picks:picks.map(function(p){return {i:p.i,size:p.size,for:p.for};})})})
        .then(function(r){return r.json();}).then(function(j){
          if(!j.ok)throw new Error(j.message||'');
          x.classList.add('ewx-x-ok');
          x.innerHTML='<p class="ewx-x-h">'+esc(j.done)+'</p><ul class="ewx-x-basket">'+j.lines.map(function(l){return '<li><span>'+esc(l)+'</span></li>';}).join('')+'<li><b>'+esc(j.total)+'</b></li></ul>';
        }).catch(function(e){buy.disabled=false;msg.textContent=(e&&e.message)||x.dataset.err;});
    });
    x.querySelector('.ewx-x-skip').addEventListener('click',function(){x.remove();});
    draw();
  });
})();
JS;
}

/* Printed wherever the tickets block prints its own styles and script. */
add_action( 'wp_enqueue_scripts', function () {
	if ( wp_style_is( 'ew-tix', 'enqueued' ) || wp_style_is( 'ew-tix', 'registered' ) ) {
		wp_add_inline_style( 'ew-tix', ew_xtra_css() );
	}
	if ( wp_script_is( 'ew-tix', 'enqueued' ) || wp_script_is( 'ew-tix', 'registered' ) ) {
		wp_add_inline_script( 'ew-tix', ew_xtra_js() );
	}
}, 99 );
