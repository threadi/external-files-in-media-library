<?php
/**
 * File to replace the URLs of external files in contents with the URLs of their files in the media library.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\ThirdParty\ThirdPartySupport;

/**
 * Object to replace the URLs of external files during the output.
 *
 * Contents could use files of other servers directly by their URL, so the browsers of the visitors load them from there.
 * If the user has chosen to deliver such a file via the media library (see Content_Files), its URL is replaced here.
 * The contents in the database are never changed: without this plugin they work as before.
 *
 * The complete page is changed via the output buffer of WordPress 6.9 or newer. Everything else (older versions, feeds,
 * REST API, AJAX and pages without this buffer) is changed via the same hooks, which Local_Urls uses.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Content_Urls {
	/**
	 * The characters of a URL after its host, in all notations: plain, with entities as in HTML and with escaped
	 * characters as in JSON. Entities for quotes and angle brackets end the URL, a comma only before a further URL.
	 */
	public const PATTERN_PATH = '(?:[^\s"\'<>()\\\\,&\#\[\]{}|^`]|\\\\/|\\\\u0026|&(?:amp|\#0?38|\#x26);|&(?!\#|quot;|apos;|lt;|gt;|nbsp;)|,(?!\s|https?:|/|\\\\/|$)|\([^\s"\'<>()\\\\]*\))';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Content_Urls
	 */
	private static ?Content_Urls $instance = null;


	/**
	 * The targets of the URLs, which have already been searched in this request.
	 *
	 * @var array<string,string>
	 */
	private array $targets = array();

	/**
	 * The version of the state, for which the targets have been collected.
	 *
	 * @var int
	 */
	private int $targets_version = -1;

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
	 * @return Content_Urls
	 */
	public static function get_instance(): Content_Urls {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// bail if no URL has to be replaced: the state is autoloaded, so this needs no query.
		if ( ! $this->is_used() ) {
			return;
		}

		// change the complete page.
		add_filter( 'wp_template_enhancement_output_buffer', array( $this, 'replace_in_page_buffer' ), 100 );

		// change single contents, if there is no output buffer for the page.
		foreach ( Local_Urls::get_instance()->get_hooks() as $hook ) {
			add_filter( $hook, array( $this, 'replace_in_content' ), 110 );
		}
	}

	/**
	 * Return whether any URL has to be replaced.
	 *
	 * @return bool
	 */
	public function is_used(): bool {
		return ! empty( Content_Index::get_instance()->get_state()['hosts'] );
	}

	/**
	 * Return whether the URLs should be replaced in the actual request.
	 *
	 * Editors must always get the original URLs, as they would save the replaced ones in the contents.
	 *
	 * @return bool
	 */
	public function is_allowed(): bool {
		$allowed = true;

		// bail in the backend and in the customizer.
		if ( ( is_admin() && ! wp_doing_ajax() ) || is_customize_preview() ) {
			$allowed = false;
		} elseif ( is_user_logged_in() && current_user_can( 'edit_posts' ) ) {
			// page builders load parts of the page via AJAX or the REST API and show the page in their editor.
			$allowed = ! wp_doing_ajax() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) && ! $this->is_editor_request();
		}

		/**
		 * Filter whether the URLs of external files are replaced in the output of the actual request.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 *
		 * @param bool $allowed True to replace them.
		 */
		return (bool) apply_filters( 'efml_replace_content_urls', $allowed );
	}

	/**
	 * Return whether a page builder shows its editor in the frontend.
	 *
	 * @return bool
	 */
	private function is_editor_request(): bool {
		// bail if there are no parameters.
		if ( empty( $_GET ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return false;
		}

		// check the parameters of each page builder.
		foreach ( ThirdPartySupport::get_instance()->get_page_builders() as $page_builder ) {
			foreach ( $page_builder->get_editor_parameters() as $parameter ) {
				if ( isset( $_GET[ $parameter ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Replace the URLs in the complete page, called by the output buffer of WordPress.
	 *
	 * @param mixed $html The HTML of the page.
	 *
	 * @return mixed
	 */
	public function replace_in_page_buffer( mixed $html ): mixed {
		return is_string( $html ) ? $this->replace_in_page( $html ) : $html;
	}

	/**
	 * Replace the URLs in the given HTML of a page, also in the CSS files it uses.
	 *
	 * @param string $html The HTML.
	 *
	 * @return string
	 */
	public function replace_in_page( string $html ): string {
		return $this->is_used() && $this->is_allowed() ? Content_Css::get_instance()->replace( $this->replace( $html ) ) : $html;
	}

	/**
	 * Replace the URLs in a single content, if the complete page is not changed afterwards.
	 *
	 * @param mixed $content The content.
	 *
	 * @return mixed
	 */
	public function replace_in_content( mixed $content ): mixed {
		return is_string( $content ) && 0 === did_action( 'wp_template_enhancement_output_buffer_started' ) && $this->is_allowed() ? $this->replace( $content ) : $content;
	}

	/**
	 * Replace the URLs in the given text.
	 *
	 * @param string $text The text (HTML or CSS).
	 *
	 * @return string
	 */
	public function replace( string $text ): string {
		// bail if none of the hosts is used in it: in most cases this is the end, without any query.
		$hosts = array_filter( Content_Index::get_instance()->get_state()['hosts'], static fn( string $host ) => false !== stripos( $text, $host ) );
		if ( empty( $hosts ) ) {
			return $text;
		}

		// find all URLs with these hosts.
		$pattern = '#(?:https?:)?(?://|\\\\/\\\\/)(?:' . implode( '|', array_map( static fn( string $host ) => preg_quote( $host, '#' ), $hosts ) ) . ')(?=[/?]|\\\\/)' . self::PATTERN_PATH . '++#i';
		if ( ! preg_match_all( $pattern, $text, $matches ) ) {
			return $text;
		}

		// search all of them with one query.
		$urls = array_values( array_unique( array_map( array( $this, 'trim_url' ), $matches[0] ) ) );
		$this->load_targets( $urls );

		// replace them.
		return (string) ( preg_replace_callback(
			$pattern,
			function ( array $url_match ): string {
				$url    = $this->trim_url( $url_match[0] );
				$target = $this->targets[ $url ] ?? '';
				return '' === $target ? $url_match[0] : $this->get_in_notation( $target, $url ) . substr( $url_match[0], strlen( $url ) );
			},
			$text
		) ?? $text );
	}

	/**
	 * Remove punctuation after a URL in a text.
	 *
	 * @param string $url The found URL.
	 *
	 * @return string
	 */
	public function trim_url( string $url ): string {
		// an entity at the end belongs to the URL.
		return str_ends_with( $url, ';' ) && 1 === preg_match( '/&[a-z0-9#]+;$/i', $url ) ? $url : rtrim( $url, '.,;:!' );
	}

	/**
	 * Return the target in the notation of the found URL.
	 *
	 * @param string $target The URL of the file.
	 * @param string $url    The found URL.
	 *
	 * @return string
	 */
	private function get_in_notation( string $target, string $url ): string {
		// use the notation of ampersands: only necessary, if the target uses parameters.
		if ( str_contains( $target, '&' ) ) {
			if ( 1 === preg_match( '#&(?:amp|\#0?38|\#x26);|\\\\u0026#i', $url, $matches ) ) {
				$target = str_replace( '&', $matches[0], $target );
			}
		}

		// use escaped slashes.
		return str_contains( $url, '\\/' ) ? str_replace( '/', '\\/', $target ) : $target;
	}

	/**
	 * Load the targets for the given URLs.
	 *
	 * @param array<int,string> $urls The URLs in the notation of the content.
	 *
	 * @return void
	 */
	private function load_targets( array $urls ): void {
		$index = Content_Index::get_instance();

		// forget the former targets after changes in this request.
		if ( $index->get_state()['version'] !== $this->targets_version ) {
			$this->targets         = array();
			$this->targets_version = $index->get_state()['version'];
		}

		// get the keys: for the URL itself and without its parameters, as page builders could add own ones.
		$hashes = array();
		foreach ( $urls as $url ) {
			// bail if it is already known.
			if ( isset( $this->targets[ $url ] ) ) {
				continue;
			}
			$this->targets[ $url ] = '';
			$hashes[ $url ]        = array( $index->get_hash( $url ) );
			if ( str_contains( $url, '?' ) ) {
				$hashes[ $url ][] = $index->get_hash( explode( '?', $url, 2 )[0] );
			}
		}

		// bail if all are known.
		if ( empty( $hashes ) ) {
			return;
		}

		// get the attachments and load their data with as few queries as possible.
		$attachments = $index->get_active_attachments( array_merge( ...array_values( $hashes ) ) );
		if ( empty( $attachments ) ) {
			return;
		}
		_prime_post_caches( array_values( array_unique( $attachments ) ), false, true );

		// save the targets.
		foreach ( $hashes as $url => $keys ) {
			foreach ( $keys as $key ) {
				if ( ! empty( $attachments[ $key ] ) ) {
					$this->targets[ $url ] = $this->get_target( $attachments[ $key ], (string) $url );
					break;
				}
			}
		}
	}

	/**
	 * Return the URL to use for the given attachment.
	 *
	 * @param int    $attachment_id The attachment.
	 * @param string $url           The URL in the content.
	 *
	 * @return string An empty string to keep the URL.
	 */
	public function get_target( int $attachment_id, string $url = '' ): string {
		// bail if the file does not exist or is in the trash.
		$status = get_post_status( $attachment_id );
		if ( false === $status || 'trash' === $status ) {
			return '';
		}

		// get the URL: files, which have been imported as real files, are no external files.
		$external_file_obj = Files::get_instance()->get_file( $attachment_id );
		$target            = $external_file_obj->is_valid() ? $external_file_obj->get_url() : (string) wp_get_attachment_url( $attachment_id );

		// bail if browsers could not load it.
		if ( 1 !== preg_match( '#^(https?:)?//#i', $target ) ) {
			$target = '';
		}

		/**
		 * Filter the URL, which is used in the output instead of the URL of an external file in a content.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 *
		 * @param string $target        The new URL, empty to keep the URL.
		 * @param string $url           The URL in the content.
		 * @param int    $attachment_id The file in the media library.
		 */
		$target = Helper::get_as_string( apply_filters( 'efml_content_url', $target, $url, $attachment_id ) );

		// the URL could contain the title of the file: encode everything, which ends a URL in HTML, CSS or JSON.
		return (string) preg_replace_callback( '#[\s"\'<>()\\\\`]#', static fn( array $character ) => rawurlencode( $character[0] ), wp_specialchars_decode( $target, ENT_QUOTES ) );
	}
}
