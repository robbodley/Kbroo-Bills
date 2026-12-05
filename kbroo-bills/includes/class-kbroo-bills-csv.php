<?php
/**
 * Reads a domain list exported as CSV (such as 20i's "Download as .csv").
 * No WordPress functions are used here so it can be tested on its own.
 *
 * The column names are not fixed: the domain column is the first heading
 * containing "domain" (or "name"), the date column the first containing
 * "renew" or "expir", and an optional auto-renew column the first
 * containing "auto".
 */

defined( 'ABSPATH' ) || exit;

class Kbroo_Bills_Csv {

	/**
	 * @return array{domains: array, error: string}
	 */
	public static function parse_domains( $text ) {
		$text  = preg_replace( '/^\xEF\xBB\xBF/', '', (string) $text );
		$lines = preg_split( '/\r\n|\r|\n/', trim( $text ) );
		if ( count( $lines ) < 2 ) {
			return array( 'domains' => array(), 'error' => 'empty' );
		}

		$sep    = substr_count( $lines[0], ';' ) > substr_count( $lines[0], ',' ) ? ';' : ',';
		$header = array_map( 'strtolower', array_map( 'trim', str_getcsv( $lines[0], $sep, '"', '\\' ) ) );

		$name_col = self::find_column( $header, array( 'domain', 'name' ) );
		$date_col = self::find_column( $header, array( 'renew', 'expir' ), array( 'auto' ) );
		$auto_col = self::find_column( $header, array( 'auto' ) );
		if ( null === $name_col || null === $date_col ) {
			return array( 'domains' => array(), 'error' => 'columns' );
		}

		$domains = array();
		foreach ( array_slice( $lines, 1 ) as $line ) {
			if ( '' === trim( $line ) ) {
				continue;
			}
			$row  = array_map( 'trim', str_getcsv( $line, $sep, '"', '\\' ) );
			$name = strtolower( isset( $row[ $name_col ] ) ? $row[ $name_col ] : '' );
			$date = self::parse_date( isset( $row[ $date_col ] ) ? $row[ $date_col ] : '' );
			if ( ! preg_match( '/^[a-z0-9-]+(\.[a-z0-9-]+)+$/', $name ) || ! $date ) {
				continue;
			}
			$auto = null === $auto_col || ! isset( $row[ $auto_col ] )
				|| ! preg_match( '/^(off|no|false|0|disabled)$/i', $row[ $auto_col ] );

			$domains[ $name ] = array(
				'name'         => $name,
				'renewal_date' => $date,
				'active'       => $auto ? 1 : 0,
			);
		}

		return array( 'domains' => array_values( $domains ), 'error' => $domains ? '' : 'rows' );
	}

	private static function find_column( array $header, array $words, array $not = array() ) {
		foreach ( $words as $word ) {
			foreach ( $header as $i => $title ) {
				if ( false === strpos( $title, $word ) ) {
					continue;
				}
				foreach ( $not as $skip ) {
					if ( false !== strpos( $title, $skip ) ) {
						continue 2;
					}
				}
				return $i;
			}
		}
		return null;
	}

	/**
	 * UK style dates first (day before month), then ISO.
	 */
	public static function parse_date( $value ) {
		$value = trim( $value );
		foreach ( array( 'd-m-Y', 'd/m/Y', 'd.m.Y', 'Y-m-d', 'Y/m/d', 'd-m-Y H:i', 'd/m/Y H:i', 'Y-m-d H:i:s', 'j M Y' ) as $format ) {
			$date   = DateTimeImmutable::createFromFormat( '!' . $format, $value );
			$errors = DateTimeImmutable::getLastErrors();
			// Rejects partial matches and impossible dates such as 31-02-2027.
			if ( $date && ( ! $errors || 0 === $errors['warning_count'] + $errors['error_count'] ) ) {
				return $date->format( 'Y-m-d' );
			}
		}
		return null;
	}
}
