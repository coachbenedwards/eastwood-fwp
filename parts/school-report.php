<?php
/**
 * Schools report: which schools' families claim free tickets, and which
 * actually come. Asked for by Ben, 15 Dec 2026.
 *
 * Bookings, Schools report. One row per school, with every home game as a
 * column. "Came" means the pass was let in at the gate (scanned, or Let
 * them in pressed). Nothing here changes a booking.
 *
 * How a claim is counted, so the numbers can be checked by hand:
 * - only claims (status claimed) count; merged, invited, test and paid
 *   bookings do not
 * - a claim naming one school counts all its people to that school
 * - a claim naming a school per child counts each child to that child's
 *   school, and the adults to the first school named
 * - two spellings of one school are one row (the claim page's own rule)
 * - paper tickets let in at the gate with no claim have their own row
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function ew_school_report_key( $s ) {
	return function_exists( 'ew_claim_school_key' )
		? ew_claim_school_key( $s )
		: preg_replace( '/[^a-z0-9]/', '', strtolower( (string) $s ) );
}

/** @return array rows, games, totals */
function ew_school_report() {
	$ids = get_posts( array(
		'post_type'      => 'ewt_booking',
		'post_status'    => 'any',
		'posts_per_page' => -1,
		'fields'         => 'ids',
		'meta_query'     => array( array( 'key' => '_ewt_status', 'value' => 'claimed' ) ), // phpcs:ignore WordPress.DB.SlowDBQuery
	) );

	$rows  = array();
	$games = array();
	$tot   = array( 'claims' => 0, 'people' => 0, 'claims_in' => 0, 'people_in' => 0 );

	$add = function ( $name, $event, $people, $came, $claim ) use ( &$rows, &$games ) {
		$name = trim( (string) $name );
		$key  = '' === $name ? '_none' : ew_school_report_key( $name );
		if ( '' === $key ) {
			$key = '_none';
		}
		if ( ! isset( $rows[ $key ] ) ) {
			$rows[ $key ] = array( 'names' => array(), 'claims' => 0, 'people' => 0, 'claims_in' => 0, 'people_in' => 0, 'by' => array() );
		}
		$r = &$rows[ $key ];
		$label = '' === $name ? 'No school given' : $name;
		$r['names'][ $label ] = ( $r['names'][ $label ] ?? 0 ) + 1;
		$r['claims']    += $claim;
		$r['people']    += $people;
		$r['claims_in'] += $came ? $claim : 0;
		$r['people_in'] += $came ? $people : 0;
		if ( ! isset( $r['by'][ $event ] ) ) {
			$r['by'][ $event ] = array( 'people' => 0, 'people_in' => 0 );
		}
		$r['by'][ $event ]['people']    += $people;
		$r['by'][ $event ]['people_in'] += $came ? $people : 0;
		$games[ $event ] = true;
		unset( $r );
	};

	foreach ( $ids as $id ) {
		if ( function_exists( 'ew_is_test_ticket' ) && ew_is_test_ticket( $id ) ) {
			continue;
		}
		$m = function ( $k ) use ( $id ) {
			return get_post_meta( $id, '_ewt_' . $k, true );
		};
		$event    = trim( (string) $m( 'event' ) );
		$event    = '' === $event ? 'Unknown game' : $event;
		$adults   = (int) $m( 'adults' );
		$children = (int) $m( 'children' );
		$came     = '' !== (string) $m( 'in' ) && '0' !== (string) $m( 'in' );
		$schools  = array_values( array_filter( array_map( 'trim', (array) $m( 'schools' ) ) ) );
		$school   = trim( (string) $m( 'school' ) );

		$tot['claims']++;
		$tot['people']    += $adults + $children;
		$tot['claims_in'] += $came ? 1 : 0;
		$tot['people_in'] += $came ? $adults + $children : 0;

		if ( count( $schools ) > 1 ) {
			$per = array();
			foreach ( $schools as $s ) {
				$k = ew_school_report_key( $s );
				$per[ $k ] = isset( $per[ $k ] ) ? array( $per[ $k ][0], $per[ $k ][1] + 1 ) : array( $s, 1 );
			}
			$first = true;
			foreach ( $per as $p ) {
				$add( $p[0], $event, $p[1] + ( $first ? $adults : 0 ), $came, $first ? 1 : 0 );
				$first = false;
			}
		} else {
			$add( $schools ? $schools[0] : $school, $event, $adults + $children, $came, 1 );
		}
	}

	foreach ( $rows as &$r ) {
		arsort( $r['names'] );
		$r['name'] = (string) array_key_first( $r['names'] );
		$r['rate'] = $r['people'] ? round( 100 * $r['people_in'] / $r['people'] ) : 0;
	}
	unset( $r );
	uasort( $rows, function ( $a, $b ) {
		return array( $b['people_in'], $b['people'] ) <=> array( $a['people_in'], $a['people'] );
	} );

	return array( 'rows' => array_values( $rows ), 'games' => array_keys( $games ), 'totals' => $tot );
}

add_action( 'admin_menu', function () {
	add_submenu_page( 'edit.php?post_type=ewt_booking', 'Schools report', 'Schools report', 'edit_pages', 'ew-school-report', 'ew_school_report_page' );
} );

add_action( 'rest_api_init', function () {
	register_rest_route( 'eastwood/v1', '/schools-report', array(
		'methods'             => 'GET',
		'permission_callback' => function () {
			return current_user_can( 'edit_pages' );
		},
		'callback'            => 'ew_school_report',
	) );
} );

add_action( 'admin_post_ew_school_report_csv', function () {
	if ( ! current_user_can( 'edit_pages' ) || ! check_admin_referer( 'ew_school_report_csv' ) ) {
		wp_die( 'Not allowed.' );
	}
	$rep = ew_school_report();
	header( 'Content-Type: text/csv; charset=utf-8' );
	header( 'Content-Disposition: attachment; filename="schools-report-' . gmdate( 'Y-m-d' ) . '.csv"' );
	$out = fopen( 'php://output', 'w' );
	$head = array( 'School', 'Claims', 'People claimed', 'Claims that came', 'People who came', 'Came %' );
	foreach ( $rep['games'] as $g ) {
		$head[] = $g . ' claimed';
		$head[] = $g . ' came';
	}
	fputcsv( $out, $head );
	foreach ( $rep['rows'] as $r ) {
		$line = array( $r['name'], $r['claims'], $r['people'], $r['claims_in'], $r['people_in'], $r['rate'] );
		foreach ( $rep['games'] as $g ) {
			$line[] = $r['by'][ $g ]['people'] ?? 0;
			$line[] = $r['by'][ $g ]['people_in'] ?? 0;
		}
		fputcsv( $out, $line );
	}
	fclose( $out );
	exit;
} );

function ew_school_report_page() {
	if ( ! current_user_can( 'edit_pages' ) ) {
		return;
	}
	$rep = ew_school_report();
	$t   = $rep['totals'];
	$csv = wp_nonce_url( admin_url( 'admin-post.php?action=ew_school_report_csv' ), 'ew_school_report_csv' );
	?>
	<div class="wrap">
		<h1>Schools report</h1>
		<p style="font-size:14px;max-width:52em">Free school ticket claims by school, and how many of those people
			were let in at the gate. <?php echo (int) $t['claims']; ?> claims for <?php echo (int) $t['people']; ?> people;
			<?php echo (int) $t['people_in']; ?> people came.
			<a class="button" href="<?php echo esc_url( $csv ); ?>">Download spreadsheet</a></p>
		<table class="widefat striped" style="max-width:1200px">
			<thead><tr>
				<th>School</th><th>Claims</th><th>People claimed</th><th>People who came</th><th>Came</th>
				<?php foreach ( $rep['games'] as $g ) : ?><th style="font-size:11px"><?php echo esc_html( $g ); ?><br>came / claimed</th><?php endforeach; ?>
			</tr></thead>
			<tbody>
			<?php foreach ( $rep['rows'] as $r ) : ?>
				<tr>
					<td><strong><?php echo esc_html( $r['name'] ); ?></strong></td>
					<td><?php echo (int) $r['claims']; ?></td>
					<td><?php echo (int) $r['people']; ?></td>
					<td><?php echo (int) $r['people_in']; ?></td>
					<td><?php echo (int) $r['rate']; ?>%</td>
					<?php foreach ( $rep['games'] as $g ) : $c = $r['by'][ $g ] ?? null; ?>
					<td><?php echo $c ? (int) $c['people_in'] . ' / ' . (int) $c['people'] : ''; ?></td>
					<?php endforeach; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
	<?php
}
