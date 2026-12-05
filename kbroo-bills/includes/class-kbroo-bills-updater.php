<?php
/**
 * One-click updates from GitHub releases.
 *
 * The plugin header's "Update URI" points at GitHub, so WordPress asks this
 * class (through the update_plugins_github.com filter) instead of
 * WordPress.org. The newest release's kbroo-bills.zip asset is offered as the
 * update, and WordPress shows the usual "update now" link on the Plugins
 * screen. Releases are built by .github/workflows/release.yml.
 */

defined( 'ABSPATH' ) || exit;

class Kbroo_Bills_Updater {

	const REPO  = 'robbodley/Kbroo-Bills';
	const ASSET = 'kbroo-bills.zip';
	const CACHE = 'kbroo_bills_latest_release';
	const SLUG  = 'kbroo-bills';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_links' ), 10, 2 );
		add_action( 'admin_post_kbroo_bills_check_updates', array( __CLASS__, 'force_check' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ) );
	}

	private static function basename() {
		return plugin_basename( KBROO_BILLS_FILE );
	}

	public static function clear_cache() {
		delete_site_transient( self::CACHE );
	}

	/**
	 * The newest release, cached for 12 hours (1 hour after a failed check).
	 *
	 * @return array|null version, package, url, notes, published
	 */
	public static function latest() {
		$cached = get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}

		$release  = array();
		$response = wp_remote_get(
			'https://api.github.com/repos/' . self::REPO . '/releases/latest',
			array(
				'timeout' => 10,
				'headers' => array(
					'Accept'     => 'application/vnd.github+json',
					'User-Agent' => 'Kbroo-Bills/' . KBROO_BILLS_VERSION,
				),
			)
		);
		if ( ! is_wp_error( $response ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			$body    = json_decode( wp_remote_retrieve_body( $response ), true );
			$version = isset( $body['tag_name'] ) ? ltrim( $body['tag_name'], 'vV' ) : '';
			$package = '';
			foreach ( isset( $body['assets'] ) ? (array) $body['assets'] : array() as $asset ) {
				if ( isset( $asset['name'], $asset['browser_download_url'] ) && self::ASSET === $asset['name'] ) {
					$package = $asset['browser_download_url'];
				}
			}
			if ( $version && $package ) {
				$release = array(
					'version'   => $version,
					'package'   => $package,
					'url'       => isset( $body['html_url'] ) ? $body['html_url'] : '',
					'notes'     => isset( $body['body'] ) ? (string) $body['body'] : '',
					'published' => isset( $body['published_at'] ) ? $body['published_at'] : '',
				);
			}
		}

		set_site_transient( self::CACHE, $release, $release ? 12 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
		return $release ? $release : null;
	}

	/**
	 * Tells WordPress about the newest version; WordPress compares versions
	 * itself and shows "update now" when ours is newer.
	 */
	public static function check( $update, $plugin_data, $plugin_file ) {
		if ( self::basename() !== $plugin_file ) {
			return $update;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $update;
		}
		return array(
			'id'           => 'https://github.com/' . self::REPO,
			'slug'         => self::SLUG,
			'version'      => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'requires_php' => '7.4',
		);
	}

	/**
	 * Fills the "View details" pop-up on the Plugins and Updates screens.
	 */
	public static function details( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! isset( $args->slug ) || self::SLUG !== $args->slug ) {
			return $result;
		}
		$release = self::latest();
		if ( ! $release ) {
			return $result;
		}
		$notes = '' !== trim( $release['notes'] ) ? $release['notes'] : __( 'No release notes.', 'kbroo-bills' );
		return (object) array(
			'name'          => 'Kbroo Bills',
			'slug'          => self::SLUG,
			'version'       => $release['version'],
			'author'        => 'Kbroo',
			'homepage'      => $release['url'],
			'download_link' => $release['package'],
			'last_updated'  => $release['published'],
			'requires'      => '5.8',
			'requires_php'  => '7.4',
			'sections'      => array(
				'description' => esc_html__( 'Track client subscriptions paid through Stripe, monthly and yearly bills and domains, and forecast your business bank balance.', 'kbroo-bills' ),
				'changelog'   => wpautop( esc_html( $notes ) ),
			),
		);
	}

	public static function row_links( $links, $plugin_file ) {
		if ( self::basename() === $plugin_file && current_user_can( 'update_plugins' ) ) {
			$links[] = '<a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=kbroo_bills_check_updates' ), 'kbroo_bills_check_updates' ) ) . '">' . esc_html__( 'Check for updates', 'kbroo-bills' ) . '</a>';
		}
		return $links;
	}

	/**
	 * Forgets the cached release and asks WordPress to check all plugins again.
	 */
	public static function force_check() {
		if ( ! current_user_can( 'update_plugins' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'kbroo-bills' ) );
		}
		check_admin_referer( 'kbroo_bills_check_updates' );
		self::clear_cache();
		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}
}
