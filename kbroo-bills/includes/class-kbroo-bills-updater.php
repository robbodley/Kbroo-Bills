<?php
/**
 * One-click updates from GitHub releases.
 *
 * The plugin header's "Update URI" points at GitHub, so WordPress asks this
 * class (through the update_plugins_github.com filter) instead of
 * WordPress.org. The newest release's kbroo-bills.zip asset is offered as the
 * update, and WordPress shows the usual "update now" link on the Plugins
 * screen. Releases are built by .github/workflows/release.yml.
 *
 * The version is read from the release's kbroo-bills.json asset, a plain
 * download with no rate limit. GitHub's API is only a fallback: it allows 60
 * requests an hour per server address, which shared hosting can use up.
 */

defined( 'ABSPATH' ) || exit;

class Kbroo_Bills_Updater {

	const REPO  = 'robbodley/Kbroo-Bills';
	const ASSET    = 'kbroo-bills.zip';
	const MANIFEST = 'kbroo-bills.json';
	const CACHE    = 'kbroo_bills_latest_release';
	const NOTICE   = 'kbroo_bills_update_notice';
	const SLUG     = 'kbroo-bills';

	/** Why the last check failed, for the "Check for updates" message. */
	private static $error = '';

	public static function init() {
		add_filter( 'update_plugins_github.com', array( __CLASS__, 'check' ), 10, 3 );
		add_filter( 'plugins_api', array( __CLASS__, 'details' ), 10, 3 );
		add_filter( 'plugin_row_meta', array( __CLASS__, 'row_links' ), 10, 2 );
		add_action( 'admin_post_kbroo_bills_check_updates', array( __CLASS__, 'force_check' ) );
		add_action( 'upgrader_process_complete', array( __CLASS__, 'clear_cache' ) );
		add_action( 'admin_notices', array( __CLASS__, 'show_notice' ) );
	}

	private static function basename() {
		return plugin_basename( KBROO_BILLS_FILE );
	}

	public static function clear_cache() {
		delete_site_transient( self::CACHE );
	}

	/**
	 * The newest release, cached for 12 hours (15 minutes after a failed check).
	 *
	 * @return array|null version, package, url, notes, published
	 */
	public static function latest() {
		$cached = get_site_transient( self::CACHE );
		if ( is_array( $cached ) ) {
			return $cached ? $cached : null;
		}

		self::$error = '';
		$release     = self::from_manifest();
		if ( ! $release ) {
			$release = self::from_api();
		}

		set_site_transient( self::CACHE, $release ? $release : array(), $release ? 12 * HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS );
		return $release ? $release : null;
	}

	private static function get_json( $url ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout' => 15,
				'headers' => array(
					'Accept'     => 'application/json',
					'User-Agent' => 'Kbroo-Bills/' . KBROO_BILLS_VERSION,
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			self::$error = $response->get_error_message();
			return null;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( 200 !== $code ) {
			/* translators: %d: HTTP status code */
			self::$error = sprintf( __( 'GitHub answered with error %d.', 'kbroo-bills' ), $code );
			if ( 403 === $code || 429 === $code ) {
				self::$error .= ' ' . __( 'Its hourly limit for your server has probably been reached; try again later.', 'kbroo-bills' );
			}
			return null;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) ) {
			self::$error = __( 'GitHub sent something that could not be read.', 'kbroo-bills' );
			return null;
		}
		return $body;
	}

	/**
	 * Reads kbroo-bills.json from the latest release (a normal download).
	 */
	private static function from_manifest() {
		$body = self::get_json( 'https://github.com/' . self::REPO . '/releases/latest/download/' . self::MANIFEST );
		if ( ! $body || empty( $body['version'] ) || empty( $body['package'] ) ) {
			return null;
		}
		return array(
			'version'   => ltrim( (string) $body['version'], 'vV' ),
			'package'   => (string) $body['package'],
			'url'       => isset( $body['url'] ) ? (string) $body['url'] : '',
			'notes'     => isset( $body['notes'] ) ? (string) $body['notes'] : '',
			'published' => isset( $body['published'] ) ? (string) $body['published'] : '',
		);
	}

	/**
	 * Falls back to GitHub's API, for releases made before kbroo-bills.json existed.
	 */
	private static function from_api() {
		$body = self::get_json( 'https://api.github.com/repos/' . self::REPO . '/releases/latest' );
		if ( ! $body ) {
			return null;
		}
		$version = isset( $body['tag_name'] ) ? ltrim( $body['tag_name'], 'vV' ) : '';
		$package = '';
		foreach ( isset( $body['assets'] ) ? (array) $body['assets'] : array() as $asset ) {
			if ( isset( $asset['name'], $asset['browser_download_url'] ) && self::ASSET === $asset['name'] ) {
				$package = $asset['browser_download_url'];
			}
		}
		if ( ! $version || ! $package ) {
			self::$error = __( 'The latest release on GitHub has no kbroo-bills.zip.', 'kbroo-bills' );
			return null;
		}
		return array(
			'version'   => $version,
			'package'   => $package,
			'url'       => isset( $body['html_url'] ) ? $body['html_url'] : '',
			'notes'     => isset( $body['body'] ) ? (string) $body['body'] : '',
			'published' => isset( $body['published_at'] ) ? $body['published_at'] : '',
		);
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
		$release = self::latest();

		if ( ! $release ) {
			$notice = array(
				'error',
				/* translators: %s: reason */
				sprintf( __( 'Kbroo Bills could not check for updates. %s', 'kbroo-bills' ), self::$error ? self::$error : __( 'No release was found on GitHub.', 'kbroo-bills' ) ),
			);
		} elseif ( version_compare( $release['version'], KBROO_BILLS_VERSION, '>' ) ) {
			$notice = array(
				'warning',
				/* translators: 1: new version, 2: installed version */
				sprintf( __( 'Kbroo Bills %1$s is available (you have %2$s). Click "update now" under the plugin below.', 'kbroo-bills' ), $release['version'], KBROO_BILLS_VERSION ),
			);
		} else {
			$notice = array(
				'success',
				/* translators: %s: installed version */
				sprintf( __( 'Kbroo Bills is up to date (version %s).', 'kbroo-bills' ), KBROO_BILLS_VERSION ),
			);
		}
		set_site_transient( self::NOTICE, $notice, 5 * MINUTE_IN_SECONDS );

		delete_site_transient( 'update_plugins' );
		wp_update_plugins();
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}

	/**
	 * Shows the result of "Check for updates" once, on the Plugins screen.
	 */
	public static function show_notice() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		$notice = get_site_transient( self::NOTICE );
		if ( ! $screen || 'plugins' !== $screen->id || ! is_array( $notice ) || ! current_user_can( 'update_plugins' ) ) {
			return;
		}
		delete_site_transient( self::NOTICE );
		printf( '<div class="notice notice-%1$s is-dismissible"><p>%2$s</p></div>', esc_attr( $notice[0] ), esc_html( $notice[1] ) );
	}
}
