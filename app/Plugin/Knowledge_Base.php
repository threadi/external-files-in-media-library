<?php
/**
 * File to handle the knowledge base: answers for questions and explanations of error messages.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Object to handle the knowledge base.
 *
 * Its entries are shown in the help of WordPress, explain error messages in dialogs and the log and are the knowledge
 * for the assistant.
 */
class Knowledge_Base {
	/**
	 * The entries, loaded on their first usage.
	 *
	 * @var array<string,Knowledge_Base_Entry>|null
	 */
	private ?array $entries = null;

	/**
	 * The regular expressions to find the entries, with the name of the entry.
	 *
	 * @var array<int,array{0: string, 1: string}>|null
	 */
	private ?array $patterns = null;

	/**
	 * The language, for which the regular expressions have been created.
	 *
	 * @var string
	 */
	private string $patterns_locale = '';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Knowledge_Base
	 */
	private static ?Knowledge_Base $instance = null;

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
	 * @return Knowledge_Base
	 */
	public static function get_instance(): Knowledge_Base {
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
		add_filter( 'efml_help_tabs', array( $this, 'add_help_tabs' ), 10 );
		add_filter( 'efml_command_palette_pages', array( $this, 'add_to_command_palette' ) );
	}

	/**
	 * Return the class names of the entries.
	 *
	 * The first matching entry explains a message, so special reasons are listed before general ones.
	 *
	 * @return array<int,string>
	 */
	private function get_class_names(): array {
		$list = array(
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Private_Networks',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Constants',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Dropbox',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Dropbox_Permission',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Storage_Full',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Ssl',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Timeout',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Unknown_Server',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Login',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Ftp_Connection',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Not_Reachable',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Forbidden',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Not_Found',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Rate_Limit',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Server_Error',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Mime_Type',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Missing_Type',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Already_Exists',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\No_Files',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\File_Size',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Archive',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Local_Path',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Permission',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Protocol',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Import_Aborted',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Add_Files',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Real_Import',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Youtube',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Imgur',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Content_Files',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Sources',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Synchronize',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Sync_Not_Running',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Sync_Incomplete',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Saved_Credentials',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Stays_Local',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Not_Public',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Target_Exists',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Offload',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Restore',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Proxy',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Access',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Private_Files',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Not_Displayed',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Signature',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Extensions',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Write_Error',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Log',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Ai',
			'\ExternalFilesInMediaLibrary\Plugin\Knowledge_Base\Support',
		);

		/**
		 * Filter the entries of the knowledge base.
		 *
		 * The first matching entry explains an error message. Add own entries at the start of the list, if they should be
		 * used before the entries of this plugin.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 * @param array<int,string> $list List of class names, which extend Knowledge_Base_Entry.
		 */
		return (array) apply_filters( 'efml_knowledge_base_entries', $list );
	}

	/**
	 * Return the entries.
	 *
	 * @return array<string,Knowledge_Base_Entry>
	 */
	public function get_entries(): array {
		if ( is_null( $this->entries ) ) {
			$this->entries = array();
			foreach ( $this->get_class_names() as $class_name ) {
				// bail if this is not an entry.
				if ( ! is_subclass_of( $class_name, Knowledge_Base_Entry::class ) ) {
					continue;
				}
				$entry                               = new $class_name();
				$this->entries[ $entry->get_name() ] = $entry;
			}
		}

		// return only the entries the actual user should see.
		return array_filter( $this->entries, static fn( Knowledge_Base_Entry $entry ): bool => $entry->is_visible() );
	}

	/**
	 * Return the entry with the given name.
	 *
	 * @param string $name The name.
	 *
	 * @return Knowledge_Base_Entry|false
	 */
	public function get_entry_by_name( string $name ): Knowledge_Base_Entry|false {
		return $this->get_entries()[ $name ] ?? false;
	}

	/**
	 * Return the groups. Each group is a tab in the help.
	 *
	 * @return array<string,string>
	 */
	public function get_groups(): array {
		$groups = array(
			'import'     => __( 'Add files', 'external-files-in-media-library' ),
			'sources'    => __( 'External sources', 'external-files-in-media-library' ),
			'export'     => __( 'Export', 'external-files-in-media-library' ),
			'delivery'   => __( 'Display and access', 'external-files-in-media-library' ),
			'connection' => __( 'Connection problems', 'external-files-in-media-library' ),
			'support'    => __( 'Errors and support', 'external-files-in-media-library' ),
		);

		/**
		 * Filter the groups of the knowledge base. Each group is a tab in the help.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 * @param array<string,string> $groups List of groups (internal name => title).
		 */
		return (array) apply_filters( 'efml_knowledge_base_groups', $groups );
	}

	/**
	 * Return the text of an entry.
	 *
	 * @param Knowledge_Base_Entry $entry The entry.
	 *
	 * @return string
	 */
	public function get_text( Knowledge_Base_Entry $entry ): string {
		$text = $entry->get_text();

		/**
		 * Filter the text of an entry in the knowledge base.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 * @param string               $text  The text (HTML).
		 * @param Knowledge_Base_Entry $entry The entry.
		 */
		return wp_kses_post( (string) apply_filters( 'efml_knowledge_base_text', $text, $entry ) );
	}

	/**
	 * Return a text without HTML in one line.
	 *
	 * @param string $text The text.
	 *
	 * @return string
	 */
	private function get_plain_text( string $text ): string {
		// add a space at each block, so the words of different paragraphs are not joined.
		$text = html_entity_decode( wp_strip_all_tags( (string) preg_replace( '#</?(p|li|ul|ol|br|div|h\d)\b#i', ' $0', $text ) ), ENT_QUOTES | ENT_HTML5 );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Return the regular expressions to find the entries for a message.
	 *
	 * @return array<int,array{0: string, 1: string}>
	 */
	private function get_patterns(): array {
		if ( ! is_null( $this->patterns ) && determine_locale() === $this->patterns_locale ) {
			return $this->patterns;
		}
		$this->patterns        = array();
		$this->patterns_locale = determine_locale();
		foreach ( $this->get_entries() as $entry ) {
			foreach ( $entry->get_patterns() as $text ) {
				$text = $this->get_plain_text( $text );

				// bail if the text does not contain anything besides placeholders, as it would match everything.
				if ( '' === trim( (string) preg_replace( '/%(\d+\$)?[sd]/', '', $text ), " \t.:" ) ) {
					continue;
				}
				$this->patterns[] = array( '/' . preg_replace( '/%(\d+\\\\\$)?[sd]/', '.*?', preg_quote( $text, '/' ) ) . '/iu', $entry->get_name() );
			}
		}
		return $this->patterns;
	}

	/**
	 * Return the entry, which explains the given message.
	 *
	 * @param string $message The message (could contain HTML).
	 *
	 * @return Knowledge_Base_Entry|false
	 */
	public function get_entry_by_message( string $message ): Knowledge_Base_Entry|false {
		$message = $this->get_plain_text( $message );
		$name    = '';
		if ( '' !== $message ) {
			foreach ( $this->get_patterns() as list( $pattern, $entry_name ) ) {
				if ( 1 === preg_match( $pattern, $message ) ) {
					$name = $entry_name;
					break;
				}
			}
		}

		/**
		 * Filter the entry of the knowledge base, which explains a message.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 * @param string $name    The name of the entry, empty if none has been found.
		 * @param string $message The message without HTML.
		 */
		return $this->get_entry_by_name( (string) apply_filters( 'efml_knowledge_base_entry_for_message', $name, $message ) );
	}

	/**
	 * Return the explanation, which is shown instead of an error message. The message itself is kept in the technical
	 * details, as the support needs it.
	 *
	 * @param string $message The message (HTML, already sanitized).
	 *
	 * @return string The unchanged message, if it is unknown.
	 */
	public function get_explanation( string $message ): string {
		$entry = $this->get_entry_by_message( $message );
		if ( ! $entry ) {
			return $message;
		}
		return '<div class="efml-knowledge-base-explanation"><strong>' . esc_html( $entry->get_title() ) . '</strong>' . $this->get_text( $entry ) . '<details><summary>' . esc_html__( 'Technical details', 'external-files-in-media-library' ) . '</summary><p>' . $message . '</p></details></div>';
	}

	/**
	 * Return the explanation, which is shown below a message, e.g. in the log.
	 *
	 * @param string $message The message.
	 *
	 * @return string Empty string, if the message is unknown.
	 */
	public function get_hint( string $message ): string {
		$entry = $this->get_entry_by_message( $message );
		return $entry ? $this->get_details( $entry, __( 'What you can do:', 'external-files-in-media-library' ) . ' ' ) : '';
	}

	/**
	 * Return an entry as expandable section.
	 *
	 * @param Knowledge_Base_Entry $entry  The entry.
	 * @param string               $prefix Text before its title.
	 * @param string               $id     The HTML-ID (optional).
	 *
	 * @return string
	 */
	public function get_details( Knowledge_Base_Entry $entry, string $prefix = '', string $id = '' ): string {
		return '<details class="efml-knowledge-base-entry"' . ( '' !== $id ? ' id="' . esc_attr( $id ) . '"' : '' ) . '><summary>' . esc_html( $prefix . $entry->get_title() ) . '</summary><div>' . $this->get_text( $entry ) . '</div></details>';
	}

	/**
	 * Return the URL, which opens an entry in the help.
	 *
	 * @param string $name The name of the entry.
	 *
	 * @return string
	 */
	public function get_url( string $name ): string {
		return add_query_arg( 'efml_help', rawurlencode( $name ), Admin\Directory_Listing::get_instance()->get_view_directory_url( false ) );
	}

	/**
	 * Add the groups with their entries as tabs in the help.
	 *
	 * @param array<int,array<string,mixed>> $help_list List of help tabs.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function add_help_tabs( array $help_list ): array {
		$groups     = $this->get_groups();
		$last_group = (string) array_key_last( $groups );

		// collect the entries of each group. Entries of an unknown group are added to the last one.
		$contents = array_fill_keys( array_keys( $groups ), '' );
		foreach ( $this->get_entries() as $entry ) {
			$group = isset( $groups[ $entry->get_group() ] ) ? $entry->get_group() : $last_group;
			if ( '' !== $group ) {
				$contents[ $group ] .= $this->get_details( $entry, '', 'efml-help-' . $entry->get_name() );
			}
		}

		// add the tabs.
		foreach ( array_filter( $contents ) as $group => $content ) {
			$help_list[] = array(
				'id'      => 'efml-knowledge-base-' . sanitize_html_class( (string) $group ),
				'title'   => $groups[ $group ],
				'content' => '<h2>' . esc_html( $groups[ $group ] ) . '</h2>' . $content,
			);
		}
		return $help_list;
	}

	/**
	 * Add the entries to the command palette, as the help of WordPress has no search.
	 *
	 * @param array<int,array<string,mixed>> $pages List of pages.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function add_to_command_palette( array $pages ): array {
		// bail if the user is not allowed to open the page with the help.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return $pages;
		}
		foreach ( $this->get_entries() as $entry ) {
			$pages[] = array(
				'name'     => 'help-' . $entry->get_name(),
				/* translators: %1$s will be replaced by the title of a help text. */
				'label'    => sprintf( __( 'External files help: %1$s', 'external-files-in-media-library' ), $entry->get_title() ),
				'url'      => $this->get_url( $entry->get_name() ),
				'keywords' => array( $entry->get_keywords() ),
				'external' => false,
			);
		}
		return $pages;
	}

	/**
	 * Return the entries matching a search, the best ones first.
	 *
	 * This is a simple search for single words, which also works without AI.
	 *
	 * @param string $search The search.
	 * @param int    $limit  The max amount of entries.
	 *
	 * @return array<int,Knowledge_Base_Entry>
	 */
	public function search( string $search, int $limit = 5 ): array {
		// an error message leads directly to its explanation.
		$exact = $this->get_entry_by_message( $search );

		// get the words with at least 3 chars.
		$words = preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $search ), -1, PREG_SPLIT_NO_EMPTY );
		$words = array_unique( array_filter( is_array( $words ) ? $words : array(), static fn( string $word ): bool => mb_strlen( $word ) > 2 ) );

		// get the weight of each word: words, which are part of many entries (e.g. "file"), do not say much.
		$texts = array();
		foreach ( $this->get_entries() as $name => $entry ) {
			$texts[ $name ] = array(
				mb_strtolower( $entry->get_title() . ' ' . $entry->get_keywords() ),
				mb_strtolower( $this->get_plain_text( $this->get_text( $entry ) ) ),
			);
		}
		$scores = array_fill_keys( array_keys( $texts ), 0.0 );
		foreach ( $words as $word ) {
			$matches = array();
			foreach ( $texts as $name => list( $title, $text ) ) {
				if ( str_contains( $title, $word ) ) {
					$matches[ $name ] = 3;
				} elseif ( str_contains( $text, $word ) ) {
					$matches[ $name ] = 1;
				}
			}
			foreach ( $matches as $name => $points ) {
				$scores[ $name ] += $points * log( 1 + count( $texts ) / count( $matches ) );
			}
		}
		if ( $exact ) {
			$scores[ $exact->get_name() ] = PHP_INT_MAX;
		}

		// return the best ones.
		$scores = array_filter( $scores );
		arsort( $scores );
		$entries = $this->get_entries();
		return array_map( static fn( string $name ): Knowledge_Base_Entry => $entries[ $name ], array_slice( array_keys( $scores ), 0, $limit ) );
	}

	/**
	 * Return the data of an entry as plain text, e.g. for AI.
	 *
	 * @param Knowledge_Base_Entry $entry The entry.
	 *
	 * @return array{name: string, title: string, text: string, url: string}
	 */
	public function get_data( Knowledge_Base_Entry $entry ): array {
		return array(
			'name'  => $entry->get_name(),
			'title' => $entry->get_title(),
			'text'  => $this->get_plain_text( $this->get_text( $entry ) ),
			'url'   => $this->get_url( $entry->get_name() ),
		);
	}
}
