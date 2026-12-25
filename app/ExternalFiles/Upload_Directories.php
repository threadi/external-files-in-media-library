<?php
/**
 * File to handle the directories, in which other plugins save their uploads.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Object to handle the directories, in which other plugins save their uploads.
 *
 * WordPress saves uploads in the uploads directory or in its folders by year and month. Other plugins use their own
 * directories in it, e.g. for the files of forms or for protected downloads, and often save the paths and URLs of
 * these files in their own data. For files in such directories:
 *
 * - their names are not changed during the upload.
 * - their local files are kept after the export, so the paths and URLs saved by the other plugin still work.
 * - files, whose directory denies direct access, are only exported to external sources, on which they are not public.
 */
class Upload_Directories {
	/**
	 * The uploads directory of the website, before other plugins change it for single uploads.
	 *
	 * @var array{blog_id: int, basedir: string, folder: string}|null
	 */
	private ?array $default = null;

	/**
	 * The rules of the directories (absolute path => content of the .htaccess).
	 *
	 * @var array<string,string>
	 */
	private array $rules = array();

	/**
	 * Instance of actual object.
	 *
	 * @var ?Upload_Directories
	 */
	private static ?Upload_Directories $instance = null;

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
	 * @return Upload_Directories
	 */
	public static function get_instance(): Upload_Directories {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_loaded', array( $this, 'save_default' ), 5, 0 );
		add_filter( 'efml_prevent_export', array( $this, 'prevent_export' ), 10, 2 );
		add_filter( 'efml_prevent_export_on_service', array( $this, 'prevent_export_on_service' ), 10, 3 );
		add_filter( 'efml_export_prevent_reason', array( $this, 'get_prevent_reason' ), 10, 2 );
		add_action( 'efml_table_column_local_file', array( $this, 'show_marker' ) );
	}

	/**
	 * Remember the uploads directory of the website: it could be changed permanently for all uploads, while other
	 * plugins change it only for the moment of their own uploads.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function save_default(): void {
		// get the directory.
		$upload_dir = wp_get_upload_dir();

		// save it, without the folders by year and month.
		$this->default = array(
			'blog_id' => get_current_blog_id(),
			'basedir' => $upload_dir['basedir'],
			'folder'  => trim( (string) preg_replace( '#(^|/)\d{4}/\d{2}(/\d{2})?$#', '', untrailingslashit( $upload_dir['subdir'] ) ), '/' ),
		);
	}

	/**
	 * Return the uploads directory of the actual website, without trailing slash.
	 *
	 * @return string
	 */
	private function get_base_directory(): string {
		$directory = is_array( $this->default ) && get_current_blog_id() === $this->default['blog_id'] ? $this->default['basedir'] : wp_get_upload_dir()['basedir'];
		return untrailingslashit( wp_normalize_path( $directory ) );
	}

	/**
	 * Return whether the given directory is one, in which WordPress saves the uploads for the media library.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param string $directory The absolute path of the directory.
	 *
	 * @return bool
	 */
	public function is_media_directory( string $directory ): bool {
		// get the directories.
		$base_directory = $this->get_base_directory();
		$directory      = untrailingslashit( wp_normalize_path( $directory ) );

		// it must be the uploads directory or a directory in it.
		$is_media_directory = $directory === $base_directory;
		if ( str_starts_with( $directory, $base_directory . '/' ) ) {
			// get the folder.
			$folder = substr( $directory, strlen( $base_directory ) + 1 );

			// remove the folder, which is used for all uploads.
			$default_folder = is_array( $this->default ) && get_current_blog_id() === $this->default['blog_id'] ? $this->default['folder'] : '';
			if ( '' !== $default_folder && ( $folder === $default_folder || str_starts_with( $folder, $default_folder . '/' ) ) ) {
				$folder = ltrim( substr( $folder, strlen( $default_folder ) ), '/' );
			}

			// only the folders by year and month (and day) are left.
			$is_media_directory = '' === $folder || 1 === preg_match( '#^\d{4}/\d{2}(/\d{2})?$#', $folder );
		}

		/**
		 * Filter whether a directory is used for the uploads of the media library.
		 *
		 * All other directories belong to other plugins: names of their files are not changed and their local files are
		 * kept after the export. Use this hook, if your website saves the files of its media library in own folders.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param bool   $is_media_directory True, if the directory is used for the uploads of the media library.
		 * @param string $directory          The absolute path of the directory, without trailing slash.
		 */
		return (bool) apply_filters( 'efml_is_media_directory', $is_media_directory, $directory );
	}

	/**
	 * Return the absolute path of the local file of the given attachment, also if it has been exported (its local file
	 * does not have to exist anymore then), or an empty string, if it is unknown.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	private function get_local_file( int $attachment_id ): string {
		// get the path: exported files have saved their former path.
		$paths = Local_Urls::get_instance()->get_local_paths( $attachment_id );
		$file  = ! empty( $paths ) ? $paths[0] : (string) get_post_meta( $attachment_id, '_wp_attached_file', true );

		// bail if it is unknown or a URL.
		if ( '' === $file || 1 === preg_match( '#^[a-z][a-z0-9+.-]*://#i', $file ) ) {
			return '';
		}

		// return absolute paths unchanged (files outside the uploads directory).
		if ( path_is_absolute( $file ) ) {
			return wp_normalize_path( $file );
		}

		// return the path in the uploads directory.
		return $this->get_base_directory() . '/' . $file;
	}

	/**
	 * Return whether the file of the given attachment is saved in the own directory of another plugin.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function is_in_foreign_directory( int $attachment_id ): bool {
		$file = $this->get_local_file( $attachment_id );
		return '' !== $file && ! $this->is_media_directory( dirname( $file ) );
	}

	/**
	 * Return whether the local files of the given attachment are kept after its export, as they are saved in the own
	 * directory of another plugin.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function are_files_of_other_plugin( int $attachment_id ): bool {
		$keep = $this->is_in_foreign_directory( $attachment_id );

		/**
		 * Filter whether the local files of an attachment are kept after its export, as another plugin uses them.
		 *
		 * This is the case for files in the own directories of other plugins. The setting "Do not delete local files"
		 * keeps the local files independent of this hook.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param bool $keep          True to keep the local files.
		 * @param int  $attachment_id The attachment ID.
		 */
		return (bool) apply_filters( 'efml_export_keep_local_files', $keep, $attachment_id );
	}

	/**
	 * Return whether the local files of the given attachment are kept after its export: by the setting or as another
	 * plugin uses them.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function are_local_files_kept( int $attachment_id ): bool {
		return 1 === absint( get_option( 'eml_export_do_not_delete_local_files' ) ) || $this->are_files_of_other_plugin( $attachment_id );
	}

	/**
	 * Return whether the direct access to the local file of the given attachment is denied by its directory.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function is_protected( int $attachment_id ): bool {
		// get the path.
		$file = $this->get_local_file( $attachment_id );

		// check the directory of the file and its parents, but not the uploads directory itself.
		$is_protected   = false;
		$base_directory = $this->get_base_directory();
		$directory      = dirname( $file );
		while ( '' !== $file && str_starts_with( $directory, $base_directory . '/' ) ) {
			if ( $this->is_denied_by_rules( $this->get_rules( $directory ), wp_basename( $file ) ) ) {
				$is_protected = true;
				break;
			}
			$directory = dirname( $directory );
		}

		/**
		 * Filter whether the direct access to the local file of an attachment is denied.
		 *
		 * Such files are only exported to external sources with prevented direct access and restricted access to their
		 * files. Directories, which are only protected in the configuration of the web server (e.g. nginx), are not
		 * detected: use this hook for them.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param bool   $is_protected  True, if the direct access is denied.
		 * @param int    $attachment_id The attachment ID.
		 * @param string $file          The absolute path of the file (empty, if unknown).
		 */
		return (bool) apply_filters( 'efml_export_is_protected_file', $is_protected, $attachment_id, $file );
	}

	/**
	 * Return the content of the .htaccess in the given directory.
	 *
	 * @param string $directory The absolute path of the directory.
	 *
	 * @return string
	 */
	private function get_rules( string $directory ): string {
		// load it one time per request.
		if ( ! isset( $this->rules[ $directory ] ) ) {
			$path                      = $directory . '/.htaccess';
			$this->rules[ $directory ] = is_file( $path ) && is_readable( $path ) ? (string) file_get_contents( $path ) : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		}

		// return it.
		return $this->rules[ $directory ];
	}

	/**
	 * Return whether the given rules deny the direct access to a file with the given name.
	 *
	 * @param string $rules The content of the .htaccess.
	 * @param string $name  The name of the file.
	 *
	 * @return bool
	 */
	private function is_denied_by_rules( string $rules, string $name ): bool {
		// bail if there are none.
		if ( '' === trim( $rules ) ) {
			return false;
		}

		// remove comments.
		$rules = (string) preg_replace( '/^\s*#.*$/m', '', $rules );

		// remove the rules for other files (e.g. to prevent only the execution of PHP files).
		$rules = (string) preg_replace_callback(
			'#<(Files|FilesMatch)\s+([^>]+)>(.*?)</\1>#is',
			function ( array $matches ) use ( $name ): string {
				return $this->is_name_matching( 'filesmatch' === strtolower( $matches[1] ), trim( $matches[2] ), $name ) ? $matches[3] : '';
			},
			$rules
		);

		// check for denied access and for passwords.
		if ( 1 === preg_match( '/^\s*(deny\s+from\s+all|require\s+all\s+denied|require\s+(valid-user|user|group)\b)/im', $rules ) ) {
			return true;
		}

		// check for rules, which forbid the request or let a script check it.
		preg_match_all( '/^\s*RewriteRule\s+(\S+)\s+(\S+)(?:\s+\[([^\]]*)\])?/im', $rules, $matches, PREG_SET_ORDER );
		foreach ( $matches as $match ) {
			$flags = array_map( 'trim', explode( ',', strtoupper( $match[3] ?? '' ) ) );
			if ( ! in_array( 'F', $flags, true ) && ! in_array( 'FORBIDDEN', $flags, true ) && 1 !== preg_match( '/\.php(\?|$)/i', trim( $match[2], '"\'' ) ) ) {
				continue;
			}
			if ( $this->is_pattern_matching( trim( $match[1], '"\'' ), $name, in_array( 'NC', $flags, true ) ) ) {
				return true;
			}
		}

		// return false as the access is not denied.
		return false;
	}

	/**
	 * Return whether the condition of a block for files matches the given name.
	 *
	 * @param bool   $is_expression True, if the condition is always a regular expression.
	 * @param string $condition     The condition, e.g. "*.php" or ~ "\.php$".
	 * @param string $name          The name of the file.
	 *
	 * @return bool
	 */
	private function is_name_matching( bool $is_expression, string $condition, string $name ): bool {
		// a tilde marks a regular expression.
		if ( str_starts_with( $condition, '~' ) ) {
			$is_expression = true;
			$condition     = ltrim( substr( $condition, 1 ) );
		}
		$condition = trim( $condition, '"\'' );

		// check it.
		return $is_expression ? $this->is_pattern_matching( $condition, $name, false ) : fnmatch( $condition, $name );
	}

	/**
	 * Return whether the given regular expression of a .htaccess matches the given name.
	 *
	 * Expressions, which could not be checked, match: the file is treated as protected then.
	 *
	 * @param string $pattern          The regular expression.
	 * @param string $name             The name of the file.
	 * @param bool   $case_insensitive True to ignore the case.
	 *
	 * @return bool
	 */
	private function is_pattern_matching( string $pattern, string $name, bool $case_insensitive ): bool {
		// a leading "!" negates the expression.
		$negate  = str_starts_with( $pattern, '!' );
		$pattern = $negate ? substr( $pattern, 1 ) : $pattern;

		// check it.
		$result = @preg_match( '#' . str_replace( '#', '\#', $pattern ) . '#' . ( $case_insensitive ? 'i' : '' ), $name ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- The expression is not ours and could be invalid.
		if ( false === $result ) {
			return true;
		}

		// return the result.
		return $negate ? 0 === $result : 1 === $result;
	}

	/**
	 * Return whether files on the given external source are not public: their direct access is prevented there and not
	 * everyone could load them via this website.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	private function is_source_protected( int $term_id ): bool {
		// bail if the files are public on the external source.
		if ( ! Export::get_instance()->is_private_export_source( $term_id ) ) {
			return false;
		}

		// return whether the access via this website is restricted.
		$rule = Access_Rules::get_instance()->get_source_rule( $term_id );
		if ( empty( $rule ) ) {
			$rule = Access_Rules::get_instance()->get_global_rule();
		}
		return Access_Rules::MODE_PUBLIC !== $rule['mode'];
	}

	/**
	 * Prevent the export of files with denied direct access, if they would be public on all external sources.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param bool $result            True to prevent the export.
	 * @param File $external_file_obj The file object.
	 *
	 * @return bool
	 */
	public function prevent_export( bool $result, File $external_file_obj ): bool {
		// bail if the export is prevented already or the file is not protected.
		if ( $result || ! $this->is_protected( $external_file_obj->get_id() ) ) {
			return $result;
		}

		// allow it, if one external source protects the file, too.
		foreach ( Export::get_instance()->get_usable_export_terms() as $term_id ) {
			if ( $this->is_source_protected( $term_id ) ) {
				return false;
			}
		}

		// prevent the export.
		return true;
	}

	/**
	 * Prevent the export of files with denied direct access to an external source, on which they would be public.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param bool $result            True to prevent the export.
	 * @param File $external_file_obj The file object.
	 * @param int  $term_id           The ID of the external source.
	 *
	 * @return bool
	 */
	public function prevent_export_on_service( bool $result, File $external_file_obj, int $term_id ): bool {
		return $result || ( $this->is_protected( $external_file_obj->get_id() ) && ! $this->is_source_protected( $term_id ) );
	}

	/**
	 * Return the reason, why the export of the given file is prevented, for the log.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param string $reason            The reason.
	 * @param File   $external_file_obj The file object.
	 *
	 * @return string
	 */
	public function get_prevent_reason( string $reason, File $external_file_obj ): string {
		// bail if a reason is known already or the file is not protected.
		if ( '' !== $reason || ! $this->is_protected( $external_file_obj->get_id() ) ) {
			return $reason;
		}

		// return the reason.
		return __( 'The directory of the file denies direct access, the file would be public on the external source. It is only exported to external sources with prevented direct access, whose files not everyone can load.', 'external-files-in-media-library' );
	}

	/**
	 * Show a marker for local files in the media library, which are not exported because of their protection.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function show_marker( int $attachment_id ): void {
		// bail if the export of the file is not prevented.
		if ( ! Export::get_instance()->is_enabled() || ! $this->prevent_export( false, Files::get_instance()->get_file( $attachment_id ) ) ) {
			return;
		}

		// show the marker.
		echo ' <span class="dashicons dashicons-lock" title="' . esc_attr__( 'This file is not exported, as its directory denies direct access.', 'external-files-in-media-library' ) . '"></span>';
	}
}
