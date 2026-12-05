<?php
/**
 * Domain price list: what each extension costs and what clients are charged.
 * No WordPress functions are used here so it can be tested on its own.
 *
 * A list is an array of extension => array( 'cost' => float, 'price' => float|null ).
 * A null price means "cost plus the markup percentage".
 */

defined( 'ABSPATH' ) || exit;

class Kbroo_Bills_Prices {

	/** Two-part UK extensions, so example.co.uk is ".co.uk" not ".uk". */
	const SECOND_LEVEL = array( 'co.uk', 'org.uk', 'me.uk', 'ltd.uk', 'plc.uk', 'net.uk', 'sch.uk', 'ac.uk', 'gov.uk' );

	/**
	 * The extension of a domain, without the leading dot: "co.uk", "com".
	 * The longest one in the price list wins, so a list can hold any extension.
	 */
	public static function extension( $domain, array $list = array() ) {
		$domain = strtolower( trim( $domain ) );
		$best   = '';
		foreach ( array_merge( array_keys( $list ), self::SECOND_LEVEL ) as $ext ) {
			if ( strlen( $ext ) > strlen( $best ) && substr( $domain, -strlen( $ext ) - 1 ) === '.' . $ext ) {
				$best = $ext;
			}
		}
		if ( '' === $best && false !== strpos( $domain, '.' ) ) {
			$best = substr( $domain, strrpos( $domain, '.' ) + 1 );
		}
		return $best;
	}

	public static function clean_extension( $ext ) {
		return trim( strtolower( trim( (string) $ext ) ), '.' );
	}

	/**
	 * What the client pays: the price if one is set, otherwise cost plus markup.
	 */
	public static function sell_price( array $entry, $markup ) {
		if ( isset( $entry['price'] ) && null !== $entry['price'] && '' !== $entry['price'] ) {
			return round( (float) $entry['price'], 2 );
		}
		return round( (float) $entry['cost'] * ( 1 + (float) $markup / 100 ), 2 );
	}

	/**
	 * Fills in cost and price for domains that follow the price list.
	 * Adds 'extension' and 'priced_from' ('list', 'list_missing' or 'own').
	 */
	public static function apply( array $domains, array $list, $markup ) {
		foreach ( $domains as &$domain ) {
			$ext                 = self::extension( $domain['name'], $list );
			$domain['extension'] = $ext;
			if ( empty( $domain['use_price_list'] ) ) {
				$domain['priced_from'] = 'own';
			} elseif ( isset( $list[ $ext ] ) ) {
				$domain['cost']        = round( (float) $list[ $ext ]['cost'], 2 );
				$domain['price']       = self::sell_price( $list[ $ext ], $markup );
				$domain['priced_from'] = 'list';
			} else {
				$domain['cost']        = 0;
				$domain['price']       = 0;
				$domain['priced_from'] = 'list_missing';
			}
		}
		unset( $domain );
		return $domains;
	}

	/**
	 * Builds a price list from the posted form rows. Rows with no extension or
	 * no cost are dropped, which is how a row is removed.
	 */
	public static function from_rows( array $exts, array $costs, array $prices ) {
		$list = array();
		foreach ( $exts as $i => $ext ) {
			$ext  = self::clean_extension( $ext );
			$cost = isset( $costs[ $i ] ) ? trim( (string) $costs[ $i ] ) : '';
			if ( '' === $ext || '' === $cost || ! preg_match( '/^[a-z0-9.-]+$/', $ext ) ) {
				continue;
			}
			$price        = isset( $prices[ $i ] ) ? trim( (string) $prices[ $i ] ) : '';
			$list[ $ext ] = array(
				'cost'  => round( abs( (float) $cost ), 2 ),
				'price' => '' === $price ? null : round( abs( (float) $price ), 2 ),
			);
		}
		ksort( $list );
		return $list;
	}
}
