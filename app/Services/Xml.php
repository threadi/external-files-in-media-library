<?php
/**
 * File to handle the import of URLs from XML files.
 *
 * Supported are any XML files with URLs, e.g. sitemaps, RSS and Atom feeds, product feeds or WordPress exports.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Services\Url_List\Parser_Base;
use ExternalFilesInMediaLibrary\Services\Url_List\Xml_Parser;
use XMLReader;

// the properties of XMLReader are in camelCase.
// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase

/**
 * Object to handle the import of URLs from XML files.
 */
class Xml extends Url_List_Base {
	/**
	 * The object name.
	 *
	 * @var string
	 */
	protected string $name = 'xml';

	/**
	 * Namespaces of elements, which browsers could execute in XML files.
	 *
	 * @var array<int,string>
	 */
	private const UNSAFE_NAMESPACES = array(
		'http://www.w3.org/2000/svg',
		'http://www.w3.org/1998/Math/MathML',
		'http://www.w3.org/1999/XSL/Transform',
		'http://www.w3.org/2001/XInclude',
	);

	/**
	 * The public label.
	 *
	 * @var string
	 */
	protected string $label = 'XML';

	/**
	 * Slug of settings tab.
	 *
	 * @var string
	 */
	protected string $settings_sub_tab = 'eml_xml';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Xml
	 */
	private static ?Xml $instance = null;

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
	 * @return Xml
	 */
	public static function get_instance(): Xml {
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
		// set title.
		$this->title = __( 'Import URLs from an XML file', 'external-files-in-media-library' );

		// use parent initialization.
		parent::init();
	}

	/**
	 * Return whether the content of the given uploaded XML file is safe to be delivered by the web server.
	 *
	 * Browsers show XML files from the uploads directory and execute HTML and SVG elements in them. Lists of URLs
	 * (sitemaps, feeds, exports) do not need them: only the links to alternative languages of sitemaps
	 * ("xhtml:link") are allowed from the HTML namespace. Files with a DOCTYPE, a stylesheet or invalid XML are
	 * not accepted, as the import does not read them either.
	 *
	 * @since 6.1.1 Available since 6.1.1.
	 *
	 * @param string $file The path to the file.
	 *
	 * @return bool
	 */
	protected function is_upload_content_safe( string $file ): bool {
		// bail if XMLReader is not available.
		if ( ! class_exists( 'XMLReader' ) ) {
			return false;
		}

		// prevent output of libxml warnings for invalid files.
		$use_errors = libxml_use_internal_errors( true );
		libxml_clear_errors();

		// open the file without network access.
		$reader = new XMLReader();
		if ( ! $reader->open( $file, null, LIBXML_NONET | LIBXML_COMPACT ) ) {
			libxml_use_internal_errors( $use_errors );
			return false;
		}

		// check each node.
		$safe = true;
		while ( $safe && $reader->read() ) {
			switch ( $reader->nodeType ) {
				case XMLReader::DOC_TYPE:
					$safe = false;
					break;

				case XMLReader::PI:
					$safe = 'xml-stylesheet' !== strtolower( $reader->name );
					break;

				case XMLReader::ELEMENT:
					$safe = $this->is_element_safe( $reader );
					break;
			}
		}

		// treat invalid XML as unsafe.
		foreach ( libxml_get_errors() as $error ) {
			if ( $error->level >= LIBXML_ERR_ERROR ) {
				$safe = false;
			}
		}

		// clean up.
		$reader->close();
		libxml_clear_errors();
		libxml_use_internal_errors( $use_errors );

		// return the result.
		return $safe;
	}

	/**
	 * Return whether the actual element of the reader is safe.
	 *
	 * @since 6.1.1 Available since 6.1.1.
	 *
	 * @param XMLReader $reader The reader, positioned on an element.
	 *
	 * @return bool
	 */
	private function is_element_safe( XMLReader $reader ): bool {
		// get the namespace and the name of the element.
		$namespace  = (string) $reader->namespaceURI;
		$local_name = strtolower( (string) $reader->localName );

		// bail on scripts in any namespace.
		if ( 'script' === $local_name ) {
			return false;
		}

		// bail on namespaces, which browsers could execute.
		if ( in_array( $namespace, self::UNSAFE_NAMESPACES, true ) ) {
			return false;
		}

		// bail if this is not an element of the HTML namespace.
		if ( 'http://www.w3.org/1999/xhtml' !== $namespace ) {
			return true;
		}

		// allow only links (e.g. to alternative languages in sitemaps) from the HTML namespace.
		if ( 'link' !== $local_name ) {
			return false;
		}

		// bail on event handlers.
		$safe = true;
		if ( $reader->hasAttributes ) {
			while ( $reader->moveToNextAttribute() ) {
				if ( str_starts_with( strtolower( (string) $reader->localName ), 'on' ) ) {
					$safe = false;
				}
			}
			$reader->moveToElement();
		}

		// return the result.
		return $safe;
	}

	/**
	 * Return whether this listing object is disabled.
	 *
	 * @return bool
	 */
	public function is_disabled(): bool {
		return ! class_exists( 'XMLReader' );
	}

	/**
	 * Return the description for this listing object.
	 *
	 * @return string
	 */
	public function get_description(): string {
		return '<span>' . __( 'Requirements not matched!', 'external-files-in-media-library' ) . '</span>';
	}

	/**
	 * Return the parser for XML files.
	 *
	 * @return Parser_Base
	 */
	protected function get_parser(): Parser_Base {
		return new Xml_Parser();
	}

	/**
	 * Return the possible file extensions for XML files.
	 *
	 * @return array<int,string>
	 */
	protected function get_extensions(): array {
		return array( 'xml' );
	}

	/**
	 * Return the possible mime types for XML files.
	 *
	 * @return array<int,string>
	 */
	protected function get_list_mime_types(): array {
		return array( 'text/xml', 'application/xml', 'application/rss+xml', 'application/atom+xml' );
	}

	/**
	 * Initialize the WP CLI support for this service.
	 *
	 * @return void
	 */
	public function cli(): void {}

	/**
	 * Return further search terms of this service, separated by commas.
	 *
	 * @return string
	 */
	protected function get_keywords(): string {
		return _x( 'XML, list, URL list, sitemap, feed, RSS', 'search terms for the XML service, separated by commas', 'external-files-in-media-library' );
	}
}
