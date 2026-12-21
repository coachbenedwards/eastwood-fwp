<?php
/**
 * Squad numbers set in the Team EastwoodFC app.
 *
 * When a manager gives a player a number on the team sheet and picks "Make it
 * his squad number", the app saves it to the app database. This reads those
 * and writes them into the squad list here, so the website, the app and
 * Media Centre OS all show the new number. A player who is not on the list
 * yet (someone added on the team sheet by name) is added to it.
 *
 * It looks every two minutes, when a page or the squad feed is loaded, and
 * remembers which changes it has already made, so each is made once. A
 * change made later by hand on the Squad screen stands.
 *
 * @package eastwood-fwp
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Changes the app has saved, oldest first: array of id, name, number, pos. */
function ew_squad_app_numbers() {
	if ( ! defined( 'EW_FAN_SUPABASE' ) || ! defined( 'EW_FAN_ANON' ) ) {
		return array();
	}
	$r = wp_remote_post( EW_FAN_SUPABASE . '/rest/v1/rpc/squad_numbers_for_site', array(
		'timeout' => 6,
		'headers' => array(
			'apikey'        => EW_FAN_ANON,
			'Authorization' => 'Bearer ' . EW_FAN_ANON,
			'Content-Type'  => 'application/json',
		),
		'body'    => '{}',
	) );
	if ( is_wp_error( $r ) || 200 !== (int) wp_remote_retrieve_response_code( $r ) ) {
		return array();
	}
	$rows = json_decode( (string) wp_remote_retrieve_body( $r ), true );
	return is_array( $rows ) ? $rows : array();
}

/** Write any new changes from the app into the squad list. */
function ew_squad_apply_app_numbers() {
	if ( ! function_exists( 'ew_squad_list' ) ) {
		return;
	}
	if ( false !== get_transient( 'ew_squad_app_look' ) ) {
		return;
	}
	set_transient( 'ew_squad_app_look', 1, 2 * MINUTE_IN_SECONDS );

	$done = (array) get_option( 'ew_squad_app_done', array() );
	$new  = array();
	foreach ( ew_squad_app_numbers() as $row ) {
		$id = (string) ( $row['id'] ?? '' );
		if ( '' === $id || in_array( $id, $done, true ) ) {
			continue;
		}
		$new[] = $row;
	}
	if ( ! $new ) {
		return;
	}

	$list = ew_squad_list();
	$pos  = function_exists( 'ew_squad_positions' ) ? ew_squad_positions() : array();
	foreach ( $new as $row ) {
		$done[] = (string) $row['id'];
		$name   = trim( sanitize_text_field( (string) ( $row['player_name'] ?? '' ) ) );
		$num    = (int) ( $row['number'] ?? 0 );
		$p      = (string) ( $row['pos'] ?? '' );
		if ( '' === $name || $num < 1 || $num > 99 ) {
			continue;
		}
		$found = false;
		foreach ( $list as $i => $have ) {
			if ( 0 === strcasecmp( trim( (string) $have['name'] ), $name ) ) {
				$list[ $i ]['number'] = $num;
				if ( '' === (string) ( $have['pos'] ?? '' ) && isset( $pos[ $p ] ) ) {
					$list[ $i ]['pos'] = $p;
				}
				$found = true;
				break;
			}
		}
		if ( ! $found ) {
			$list[] = array(
				'name'   => $name,
				'number' => $num,
				'pos'    => isset( $pos[ $p ] ) ? $p : '',
				'status' => 'squad',
				'teams'  => array( 'first' ),
			);
		}
	}

	update_option( 'ew_squad_list', $list, false );
	update_option( 'ew_squad_app_done', array_slice( $done, -500 ), false );
	if ( function_exists( 'ew_purge_cache' ) ) {
		ew_purge_cache();
	}
}

add_action( 'init', 'ew_squad_apply_app_numbers', 30 );
