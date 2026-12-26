<?php
/**
 * File to handle the Imgur support.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;

/**
 * Object to handle Imgur-support.
 */
class Imgur implements Service {

	/**
	 * Instance of actual object.
	 *
	 * @var ?Imgur
	 */
	private static ?Imgur $instance = null;

	/**
	 * Constructor, not used as this a Singleton object.
	 */
	private function __construct() {}

	/**
	 * Prevent cloning of this object.
	 *
	 * @return void
	 */
	private function __clone() {}

	/**
	 * Define the domain to use.
	 */
	private const DOMAIN = 'imgur.com'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent

	/**
	 * Return instance of this object as singleton.
	 *
	 * @return Imgur
	 */
	public static function get_instance(): Imgur {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Run during activation of the plugin.
	 *
	 * @return void
	 */
	public function activation(): void {}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		add_filter( 'efml_http_states', array( $this, 'add_http_state' ), 10, 2 );
		add_filter( 'efml_http_check_content_type_existence', array( $this, 'allow_http_response_without_content_type' ), 10, 2 );
		add_filter( 'efml_http_save_local', array( $this, 'force_local_saving' ), 10, 2 );
		add_filter( 'efml_prevent_import', array( $this, 'check_url' ), 10, 2 );
	}

	/**
	 * Add allowed http state for Imgur.
	 *
	 * @param array<int> $http_states List of HTTP-states.
	 * @param string     $url The used URL.
	 *
	 * @return array<int>
	 */
	public function add_http_state( array $http_states, string $url ): array {
		// bail if this is not an imgur-URL.
		if ( ! Helper::is_url_on_domain( $url, self::DOMAIN ) ) {
			return $http_states;
		}

		// add the states Imgur is sending.
		$http_states[] = 429;

		// return the resulting list.
		return $http_states;
	}

	/**
	 * Do not check for content type.
	 *
	 * @param bool   $results The result.
	 * @param string $url The used URL.
	 *
	 * @return bool
	 */
	public function allow_http_response_without_content_type( bool $results, string $url ): bool {
		// bail if this is not an imgur-URL.
		if ( ! Helper::is_url_on_domain( $url, self::DOMAIN ) ) {
			return $results;
		}

		// do not check for content type.
		return false;
	}

	/**
	 * Force local saving for Imgur files.
	 *
	 * @param bool   $results The result.
	 * @param string $url The used URL.
	 *
	 * @return bool
	 */
	public function force_local_saving( bool $results, string $url ): bool {
		// bail if this is not an imgur-URL.
		if ( ! Helper::is_url_on_domain( $url, self::DOMAIN ) ) {
			return $results;
		}

		// force local saving for Imgur files.
		return true;
	}

	/**
	 * Check if given URL is using a not possible Imgur-domain.
	 *
	 * @param bool   $results The result.
	 * @param string $url The used URL.
	 *
	 * @return bool
	 */
	public function check_url( bool $results, string $url ): bool {
		// bail if this is not an imgur-URL.
		if ( ! Helper::is_url_on_domain( $url, self::DOMAIN ) ) {
			return $results;
		}

		// List of "Imgur"-URLs, which cannot be used for <img>-elements.
		// These are compared against, not loaded - this is not offloaded content.
		// phpcs:disable PluginCheck.CodeAnalysis.Offloading.OffloadedContent
		$blacklist = array(
			'http://imgur.com',
			'https://imgur.com',
		);
		// phpcs:enable PluginCheck.CodeAnalysis.Offloading.OffloadedContent

		// check the URL against the blacklist.
		$match = false;
		foreach ( $blacklist as $blacklist_url ) {
			if ( str_contains( $url, $blacklist_url ) ) {
				$match = true;
			}
		}

		// bail on no match.
		if ( ! $match ) {
			return false;
		}

		// log this event.
		Log::get_instance()->create( __( 'Given Imgur-URL could not be used as external embed image in websites. This URL can be used for embedding, but not for selecting images.', 'external-files-in-media-library' ), esc_url( $url ), 'error' );

		// return result to prevent any further import.
		return true;
	}

	/**
	 * Initialize WP CLI for this service.
	 *
	 * @return void
	 */
	public function cli(): void {}

	/**
	 * Return list of user settings.
	 *
	 * @return array<string,mixed>
	 */
	public function get_user_settings(): array {
		return array();
	}

	/**
	 * Run during uninstallation of the plugin.
	 *
	 * @return void
	 */
	public function uninstall(): void {}
}
