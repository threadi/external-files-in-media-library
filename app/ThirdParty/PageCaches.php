<?php
/**
 * File to handle support for plugins, which cache complete pages.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ThirdParty;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Object to clear the page caches of other plugins, if the URL of a file in contents has been changed.
 *
 * Other plugins (e.g. Comet Cache) react on "clean_post_cache" of WordPress, so they need no own entry for single pages.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class PageCaches extends ThirdParty_Base implements ThirdParty {
	/**
	 * Instance of actual object.
	 *
	 * @var ?PageCaches
	 */
	private static ?PageCaches $instance = null;

	/**
	 * Marker whether the complete caches are cleared at the end of this request.
	 *
	 * @var bool
	 */
	private bool $is_scheduled = false;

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
	 * Return instance of this object as singleton.
	 *
	 * @return PageCaches
	 */
	public static function get_instance(): PageCaches {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the plugin files of the supported plugins.
	 *
	 * @return array<int,string>
	 */
	public function get_plugin_files(): array {
		return array(
			'comet-cache/comet-cache.php',
			'litespeed-cache/litespeed-cache.php',
			'sg-cachepress/sg-cachepress.php',
			'w3-total-cache/w3-total-cache.php',
			'wp-fastest-cache/wpFastestCache.php',
			'wp-optimize/wp-optimize.php',
			'wp-rocket/wp-rocket.php',
			'wp-super-cache/wp-cache.php',
		);
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'efml_content_url_changed', array( $this, 'clear' ), 10, 2 );
	}

	/**
	 * Clear the caches.
	 *
	 * @param array<int,int> $post_ids  The posts, which have been changed.
	 * @param bool           $is_global True if every page could have been changed.
	 *
	 * @return void
	 */
	public function clear( array $post_ids, bool $is_global ): void {
		// clear everything, but only once at the end of the request: several files could be changed until then.
		if ( $is_global ) {
			// LiteSpeed collects this itself and sends it with the headers of this request.
			do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound

			if ( ! $this->is_scheduled ) {
				add_action( 'shutdown', array( $this, 'clear_all' ) );
				$this->is_scheduled = true;
			}
			return;
		}

		// clear single pages.
		foreach ( $post_ids as $post_id ) {
			$this->clear_post( $post_id );
		}
	}

	/**
	 * Clear the caches of the given post.
	 *
	 * @param int $post_id The post.
	 *
	 * @return void
	 */
	private function clear_post( int $post_id ): void {
		do_action( 'litespeed_purge_post', $post_id ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		foreach ( array( 'w3tc_flush_post', 'wpfc_clear_post_cache_by_id', 'rocket_clean_post', 'wpsc_delete_post_cache' ) as $function ) {
			if ( function_exists( $function ) ) {
				$function( $post_id );
			}
		}
		$wp_optimize = array( 'WPO_Page_Cache', 'delete_single_post_cache' );
		if ( is_callable( $wp_optimize ) ) {
			$wp_optimize( $post_id );
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache( (string) get_permalink( $post_id ) );
		}
	}

	/**
	 * Clear all pages in the caches, except LiteSpeed (see clear()).
	 *
	 * @return void
	 */
	public function clear_all(): void {
		$this->is_scheduled = false;
		foreach ( array( 'w3tc_flush_posts', 'wpfc_clear_all_cache', 'rocket_clean_domain', 'wp_cache_clear_cache', 'wpo_cache_flush', 'sg_cachepress_purge_everything' ) as $function ) {
			if ( function_exists( $function ) ) {
				$function();
			}
		}
		$comet_cache = array( 'comet_cache', 'clear' );
		if ( is_callable( $comet_cache ) ) {
			$comet_cache();
		}
	}
}
