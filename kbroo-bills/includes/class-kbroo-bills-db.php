<?php
/**
 * Database tables, settings and data access.
 */

defined( 'ABSPATH' ) || exit;

class Kbroo_Bills_DB {

	const DB_VERSION   = '4';
	const PRICES_KEY   = 'kbroo_bills_domain_prices';
	const SETTINGS_KEY = 'kbroo_bills_settings';

	public static function items_table() {
		global $wpdb;
		return $wpdb->prefix . 'kbroo_items';
	}

	public static function oneoffs_table() {
		global $wpdb;
		return $wpdb->prefix . 'kbroo_oneoffs';
	}

	public static function domains_table() {
		global $wpdb;
		return $wpdb->prefix . 'kbroo_domains';
	}

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$items   = self::items_table();
		$oneoffs = self::oneoffs_table();
		$domains = self::domains_table();

		dbDelta(
			"CREATE TABLE {$items} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				kind varchar(10) NOT NULL DEFAULT 'bill',
				name varchar(190) NOT NULL DEFAULT '',
				amount decimal(10,2) NOT NULL DEFAULT 0,
				frequency varchar(10) NOT NULL DEFAULT 'monthly',
				day_of_month tinyint(2) unsigned NOT NULL DEFAULT 1,
				month tinyint(2) unsigned NOT NULL DEFAULT 1,
				active tinyint(1) NOT NULL DEFAULT 1,
				notes text NULL,
				PRIMARY KEY  (id),
				KEY kind (kind)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$oneoffs} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				entry_date date NOT NULL,
				description varchar(190) NOT NULL DEFAULT '',
				amount decimal(10,2) NOT NULL DEFAULT 0,
				PRIMARY KEY  (id),
				KEY entry_date (entry_date)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$domains} (
				id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
				name varchar(190) NOT NULL DEFAULT '',
				client_id bigint(20) unsigned NOT NULL DEFAULT 0,
				renewal_date date NOT NULL,
				years tinyint(2) unsigned NOT NULL DEFAULT 1,
				cost decimal(10,2) NOT NULL DEFAULT 0,
				price decimal(10,2) NOT NULL DEFAULT 0,
				active tinyint(1) NOT NULL DEFAULT 1,
				use_price_list tinyint(1) NOT NULL DEFAULT 1,
				notes text NULL,
				PRIMARY KEY  (id),
				KEY client_id (client_id)
			) {$charset};"
		);

		add_option( self::SETTINGS_KEY, self::default_settings() );
		// 20i's public prices (December 2026) as a starting point; edit them on the Domains screen.
		add_option(
			self::PRICES_KEY,
			array(
				'co.uk' => array( 'cost' => 9.99, 'price' => null ),
				'com'   => array( 'cost' => 15.99, 'price' => null ),
				'me'    => array( 'cost' => 18.99, 'price' => null ),
			)
		);
		self::add_roles();
		update_option( 'kbroo_bills_db_version', self::DB_VERSION );
	}

	/**
	 * A low-level role that can log in and view the [kbroo_bills] page but
	 * cannot change anything.
	 */
	public static function add_roles() {
		add_role(
			Kbroo_Bills_Shortcode::VIEWER_ROLE,
			__( 'Kbroo Bills Viewer', 'kbroo-bills' ),
			array(
				'read'                          => true,
				Kbroo_Bills_Shortcode::VIEW_CAP => true,
			)
		);
		$admin = get_role( 'administrator' );
		if ( $admin ) {
			$admin->add_cap( Kbroo_Bills_Shortcode::VIEW_CAP );
		}
	}

	public static function maybe_upgrade() {
		$from = get_option( 'kbroo_bills_db_version' );
		if ( self::DB_VERSION === $from ) {
			return;
		}
		self::install();
		if ( '3' === $from ) {
			// Domains priced by hand before the price list existed keep their prices.
			global $wpdb;
			$table = self::domains_table();
			$wpdb->query( "UPDATE {$table} SET use_price_list = 0 WHERE cost > 0 OR price > 0" );
		}
	}

	public static function default_settings() {
		return array(
			'start_date'      => gmdate( 'Y' ) . '-01-01',
			'start_balance'   => 0,
			'forecast_months' => 12,
			'stripe_percent'  => 1.5,
			'stripe_fixed'    => 0.20,
			'payout_delay'    => 3,
			'currency'        => '£',
			'domain_markup'   => 25,
		);
	}

	public static function settings() {
		return wp_parse_args( (array) get_option( self::SETTINGS_KEY, array() ), self::default_settings() );
	}

	public static function save_settings( array $raw ) {
		$s = self::settings();

		$date = isset( $raw['start_date'] ) ? sanitize_text_field( $raw['start_date'] ) : '';
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$s['start_date'] = $date;
		}
		$s['start_balance']   = isset( $raw['start_balance'] ) ? round( (float) $raw['start_balance'], 2 ) : 0;
		$s['forecast_months'] = isset( $raw['forecast_months'] ) ? min( 36, max( 1, (int) $raw['forecast_months'] ) ) : 12;
		$s['stripe_percent']  = isset( $raw['stripe_percent'] ) ? max( 0, (float) $raw['stripe_percent'] ) : 0;
		$s['stripe_fixed']    = isset( $raw['stripe_fixed'] ) ? max( 0, (float) $raw['stripe_fixed'] ) : 0;
		$s['payout_delay']    = isset( $raw['payout_delay'] ) ? min( 60, max( 0, (int) $raw['payout_delay'] ) ) : 0;
		$s['currency']        = isset( $raw['currency'] ) ? sanitize_text_field( $raw['currency'] ) : '£';

		update_option( self::SETTINGS_KEY, $s );
	}

	/* ---------- Domain price list ---------- */

	public static function price_list() {
		$list = get_option( self::PRICES_KEY, array() );
		return is_array( $list ) ? $list : array();
	}

	public static function save_price_list( array $raw ) {
		$list = Kbroo_Bills_Prices::from_rows(
			isset( $raw['ext'] ) ? array_map( 'sanitize_text_field', (array) $raw['ext'] ) : array(),
			isset( $raw['cost'] ) ? array_map( 'sanitize_text_field', (array) $raw['cost'] ) : array(),
			isset( $raw['price'] ) ? array_map( 'sanitize_text_field', (array) $raw['price'] ) : array()
		);
		update_option( self::PRICES_KEY, $list );

		$s                  = self::settings();
		$s['domain_markup'] = isset( $raw['markup'] ) ? min( 1000, max( 0, round( (float) $raw['markup'], 2 ) ) ) : $s['domain_markup'];
		update_option( self::SETTINGS_KEY, $s );
	}

	/* ---------- Clients and bills ---------- */

	public static function get_items( $kind = null ) {
		global $wpdb;
		$table = self::items_table();
		if ( $kind ) {
			return $wpdb->get_results(
				$wpdb->prepare( "SELECT * FROM {$table} WHERE kind = %s ORDER BY active DESC, frequency ASC, day_of_month ASC, name ASC", $kind ),
				ARRAY_A
			);
		}
		return $wpdb->get_results( "SELECT * FROM {$table}", ARRAY_A );
	}

	public static function get_item( $id ) {
		global $wpdb;
		$table = self::items_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
	}

	public static function save_item( array $raw, $id = 0 ) {
		global $wpdb;
		$data = array(
			'kind'         => ( isset( $raw['kind'] ) && 'client' === $raw['kind'] ) ? 'client' : 'bill',
			'name'         => isset( $raw['name'] ) ? sanitize_text_field( $raw['name'] ) : '',
			'amount'       => isset( $raw['amount'] ) ? round( abs( (float) $raw['amount'] ), 2 ) : 0,
			'frequency'    => ( isset( $raw['frequency'] ) && 'yearly' === $raw['frequency'] ) ? 'yearly' : 'monthly',
			'day_of_month' => isset( $raw['day_of_month'] ) ? min( 31, max( 1, (int) $raw['day_of_month'] ) ) : 1,
			'month'        => isset( $raw['month'] ) ? min( 12, max( 1, (int) $raw['month'] ) ) : 1,
			'active'       => empty( $raw['active'] ) ? 0 : 1,
			'notes'        => isset( $raw['notes'] ) ? sanitize_textarea_field( $raw['notes'] ) : '',
		);
		$formats = array( '%s', '%s', '%f', '%s', '%d', '%d', '%d', '%s' );

		if ( $id ) {
			$wpdb->update( self::items_table(), $data, array( 'id' => (int) $id ), $formats, array( '%d' ) );
			return (int) $id;
		}
		$wpdb->insert( self::items_table(), $data, $formats );
		return (int) $wpdb->insert_id;
	}

	public static function delete_item( $id ) {
		global $wpdb;
		$wpdb->delete( self::items_table(), array( 'id' => (int) $id ), array( '%d' ) );
		// Domains of a deleted client become unassigned rather than pointing nowhere.
		$wpdb->update( self::domains_table(), array( 'client_id' => 0 ), array( 'client_id' => (int) $id ), array( '%d' ), array( '%d' ) );
	}

	/* ---------- One-off entries ---------- */

	public static function get_oneoffs() {
		global $wpdb;
		$table = self::oneoffs_table();
		return $wpdb->get_results( "SELECT * FROM {$table} ORDER BY entry_date ASC, id ASC", ARRAY_A );
	}

	public static function get_oneoff( $id ) {
		global $wpdb;
		$table = self::oneoffs_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
	}

	public static function save_oneoff( array $raw, $id = 0 ) {
		global $wpdb;
		$date = isset( $raw['entry_date'] ) ? sanitize_text_field( $raw['entry_date'] ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = current_time( 'Y-m-d' );
		}
		$amount = isset( $raw['amount'] ) ? round( abs( (float) $raw['amount'] ), 2 ) : 0;
		if ( isset( $raw['direction'] ) && 'out' === $raw['direction'] ) {
			$amount = -$amount;
		}
		$data    = array(
			'entry_date'  => $date,
			'description' => isset( $raw['description'] ) ? sanitize_text_field( $raw['description'] ) : '',
			'amount'      => $amount,
		);
		$formats = array( '%s', '%s', '%f' );

		if ( $id ) {
			$wpdb->update( self::oneoffs_table(), $data, array( 'id' => (int) $id ), $formats, array( '%d' ) );
			return (int) $id;
		}
		$wpdb->insert( self::oneoffs_table(), $data, $formats );
		return (int) $wpdb->insert_id;
	}

	public static function delete_oneoff( $id ) {
		global $wpdb;
		$wpdb->delete( self::oneoffs_table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/* ---------- Domains ---------- */

	/**
	 * Domains with their client's name (empty when not assigned). Unless
	 * $raw is true, domains that follow the price list get its cost and price.
	 */
	public static function get_domains( $raw = false ) {
		global $wpdb;
		$domains = self::domains_table();
		$items   = self::items_table();
		$rows    = $wpdb->get_results(
			"SELECT d.*, COALESCE(i.name, '') AS client_name
			FROM {$domains} d
			LEFT JOIN {$items} i ON i.id = d.client_id AND i.kind = 'client'
			ORDER BY d.name ASC",
			ARRAY_A
		);
		if ( $raw ) {
			return $rows;
		}
		return Kbroo_Bills_Prices::apply( $rows, self::price_list(), self::settings()['domain_markup'] );
	}

	public static function get_domain( $id ) {
		global $wpdb;
		$table = self::domains_table();
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
	}

	public static function save_domain( array $raw, $id = 0 ) {
		global $wpdb;
		$date = isset( $raw['renewal_date'] ) ? sanitize_text_field( $raw['renewal_date'] ) : '';
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			$date = current_time( 'Y-m-d' );
		}
		$data    = array(
			'name'         => isset( $raw['name'] ) ? strtolower( sanitize_text_field( $raw['name'] ) ) : '',
			'client_id'    => isset( $raw['client_id'] ) ? absint( $raw['client_id'] ) : 0,
			'renewal_date' => $date,
			'years'        => isset( $raw['years'] ) ? min( 10, max( 1, (int) $raw['years'] ) ) : 1,
			'cost'         => isset( $raw['cost'] ) ? round( abs( (float) $raw['cost'] ), 2 ) : 0,
			'price'        => isset( $raw['price'] ) ? round( abs( (float) $raw['price'] ), 2 ) : 0,
			'active'       => empty( $raw['active'] ) ? 0 : 1,
			'notes'        => isset( $raw['notes'] ) ? sanitize_textarea_field( $raw['notes'] ) : '',
			// New and imported domains follow the price list unless told otherwise.
			'use_price_list' => isset( $raw['use_price_list'] ) && ! $raw['use_price_list'] ? 0 : 1,
		);
		$formats = array( '%s', '%d', '%s', '%d', '%f', '%f', '%d', '%s', '%d' );

		if ( $id ) {
			$wpdb->update( self::domains_table(), $data, array( 'id' => (int) $id ), $formats, array( '%d' ) );
			return (int) $id;
		}
		$wpdb->insert( self::domains_table(), $data, $formats );
		return (int) $wpdb->insert_id;
	}

	/**
	 * Puts every domain back on the price list.
	 *
	 * @return int How many domains were switched.
	 */
	public static function use_price_list_for_all() {
		global $wpdb;
		$table = self::domains_table();
		return (int) $wpdb->query( "UPDATE {$table} SET use_price_list = 1 WHERE use_price_list = 0" );
	}

	public static function delete_domain( $id ) {
		global $wpdb;
		$wpdb->delete( self::domains_table(), array( 'id' => (int) $id ), array( '%d' ) );
	}

	/**
	 * Adds domains from a CSV export. Domains already in the list only get
	 * their renewal date updated, so prices and clients are kept.
	 *
	 * @return array{added: int, updated: int, error: string}
	 */
	public static function import_domains_csv( $text ) {
		$parsed = Kbroo_Bills_Csv::parse_domains( $text );
		$result = array( 'added' => 0, 'updated' => 0, 'error' => $parsed['error'] );

		$existing = array();
		foreach ( self::get_domains( true ) as $row ) {
			$existing[ $row['name'] ] = $row;
		}

		foreach ( $parsed['domains'] as $domain ) {
			if ( isset( $existing[ $domain['name'] ] ) ) {
				$row                 = $existing[ $domain['name'] ];
				$row['renewal_date'] = $domain['renewal_date'];
				self::save_domain( $row, (int) $row['id'] );
				$result['updated']++;
			} else {
				self::save_domain( $domain );
				$result['added']++;
			}
		}
		return $result;
	}

	/* ---------- Helpers ---------- */

	public static function calculator() {
		return new Kbroo_Bills_Calculator( self::get_items(), self::get_oneoffs(), self::settings(), self::get_domains() );
	}

	/**
	 * Loads the clients and bills from the original Kbroo spreadsheet so there
	 * is something to start from. Charge days for clients are a guess.
	 */
	public static function import_example() {
		$year = (int) gmdate( 'Y' );

		$clients = array(
			array( 'J Kilburn', 30, 'monthly', 1, 1 ),
			array( 'Morgan', 12, 'monthly', 1, 1 ),
			array( 'Arctic Smart', 12, 'monthly', 1, 1 ),
			array( 'Mphigh Class', 12, 'monthly', 1, 1 ),
			array( 'Julia Tolley', 12, 'monthly', 1, 1 ),
			array( 'Rob', 45, 'monthly', 1, 1 ),
			array( 'Paul & Helen', 144, 'yearly', 5, 3 ),
		);
		$bills   = array(
			array( 'Anthropic', 18, 'monthly', 2, 1 ),
			array( '1Password', 4.5, 'monthly', 4, 1 ),
			array( 'Adobe Photography', 20, 'monthly', 14, 1 ),
			array( 'Account charges', 10, 'monthly', 19, 1 ),
			array( '20i', 18, 'monthly', 26, 1 ),
			array( '20i', 48, 'monthly', 29, 1 ),
			array( 'Kbroo domain', 16, 'yearly', 18, 5 ),
			array( 'Elementor', 110, 'yearly', 14, 8 ),
			array( 'Kbroo domain', 16, 'yearly', 20, 9 ),
		);

		foreach ( array( 'client' => $clients, 'bill' => $bills ) as $kind => $rows ) {
			foreach ( $rows as $r ) {
				self::save_item(
					array(
						'kind'         => $kind,
						'name'         => $r[0],
						'amount'       => $r[1],
						'frequency'    => $r[2],
						'day_of_month' => $r[3],
						'month'        => $r[4],
						'active'       => 1,
					)
				);
			}
		}

		self::save_oneoff(
			array(
				'entry_date'  => $year . '-10-30',
				'description' => 'Adjustment',
				'amount'      => 100,
				'direction'   => 'out',
			)
		);

		$s = self::settings();
		self::save_settings(
			array_merge(
				$s,
				array(
					'start_date'    => $year . '-01-01',
					'start_balance' => 50,
				)
			)
		);
	}
}
