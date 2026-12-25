<?php
/**
 * File to handle the files, which are added to the media library in the actual request.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Object to handle the files, which are added to the media library in the actual request.
 *
 * Other plugins often work with a file after they have added it to the media library, e.g. to send it via email. So:
 *
 * - the local files of an upload, which has been exported right away, are deleted at the end of the request.
 * - files without metadata wait for them: other plugins could create them in a later request. If this does not happen,
 *   the files are exported without them.
 */
class New_Uploads {
	/**
	 * Maximum number of exported files, whose local files are kept until the end of the request.
	 *
	 * Mass imports in one request would need the storage space for all files otherwise.
	 *
	 * @var int
	 */
	private const LIMIT = 100;

	/**
	 * The files added in this request (blog ID => attachment ID => true, if their export has been checked).
	 *
	 * @var array<int,array<int,bool>>
	 */
	private array $files = array();

	/**
	 * The local files to delete at the end of the request.
	 *
	 * @var array<int,array{blog_id: int, attachment_id: int, metadata: array<string,mixed>, sizes: array<string,mixed>, file: string}>
	 */
	private array $deletions = array();

	/**
	 * Instance of actual object.
	 *
	 * @var ?New_Uploads
	 */
	private static ?New_Uploads $instance = null;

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
	 * @return New_Uploads
	 */
	public static function get_instance(): New_Uploads {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object (only with enabled export).
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'shutdown', array( $this, 'finish' ), 900, 0 );
		add_action( 'efml_switch_to_local_after', array( $this, 'forget' ) );
	}

	/**
	 * Forget a file: it is no new upload, but an external file, which has been saved locally (its path is saved like for
	 * a new file). Without this it would be exported later, if it is imported as real file.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function forget( int $attachment_id ): void {
		unset( $this->files[ get_current_blog_id() ][ $attachment_id ] );
	}

	/**
	 * Remember a file, which has been added to the media library.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function add( int $attachment_id ): void {
		$blog_id = get_current_blog_id();
		if ( ! isset( $this->files[ $blog_id ][ $attachment_id ] ) ) {
			$this->files[ $blog_id ][ $attachment_id ] = false;
		}
	}

	/**
	 * Mark a file of this request as checked for its export: it does not have to wait for its metadata.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return void
	 */
	public function set_checked( int $attachment_id ): void {
		if ( isset( $this->files[ get_current_blog_id() ][ $attachment_id ] ) ) {
			$this->files[ get_current_blog_id() ][ $attachment_id ] = true;
		}
	}

	/**
	 * Delete the local files of the given exported file at the end of the request, if it has been added in this request.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param array<string,mixed> $metadata      The metadata with the local sizes.
	 * @param array<string,mixed> $sizes         The backup sizes.
	 * @param string              $file          The path of the file, relative to the uploads directory.
	 *
	 * @return bool True, if they are deleted at the end of the request, false, if they should be deleted now.
	 */
	public function delete_later( int $attachment_id, array $metadata, array $sizes, string $file ): bool {
		// bail if the file has not been added in this request.
		if ( ! isset( $this->files[ get_current_blog_id() ][ $attachment_id ] ) ) {
			return false;
		}

		$later = true;
		/**
		 * Filter whether the local files of an upload, which has been exported right away, are deleted at the end of the
		 * request, so other plugins could still work with them.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param bool $later         False to delete them right after the export.
		 * @param int  $attachment_id The attachment ID.
		 */
		if ( ! apply_filters( 'efml_export_delete_local_files_later', $later, $attachment_id ) ) {
			return false;
		}

		// add it. The metadata could be saved several times, the first ones contain the sizes.
		if ( ! $this->is_waiting_for_deletion( $attachment_id ) || ! empty( $metadata['sizes'] ) ) {
			$this->deletions[] = array(
				'blog_id'       => get_current_blog_id(),
				'attachment_id' => $attachment_id,
				'metadata'      => $metadata,
				'sizes'         => $sizes,
				'file'          => $file,
			);
		}

		// delete the oldest one now, if there are too many: a mass import does not need it anymore.
		if ( count( $this->deletions ) > self::LIMIT ) {
			$this->delete( array_shift( $this->deletions ) );
		}

		// return true as they are deleted later.
		return true;
	}

	/**
	 * Return whether the local files of the given exported file are deleted at the end of the request.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function is_waiting_for_deletion( int $attachment_id ): bool {
		return '' !== $this->get_waiting_file( $attachment_id );
	}

	/**
	 * Return the relative path of the file, whose local files are deleted at the end of the request.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	private function get_waiting_file( int $attachment_id ): string {
		foreach ( $this->deletions as $deletion ) {
			if ( $deletion['attachment_id'] === $attachment_id && get_current_blog_id() === $deletion['blog_id'] ) {
				return $deletion['file'];
			}
		}
		return '';
	}

	/**
	 * Return the absolute path of the local file of the given exported file, as long as it is kept in this request, or
	 * an empty string.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	public function get_local_file( int $attachment_id ): string {
		// bail if its local files do not wait for their deletion.
		$file = $this->get_waiting_file( $attachment_id );
		if ( '' === $file ) {
			return '';
		}

		// return the path, if the file exists.
		$path = path_is_absolute( $file ) ? $file : trailingslashit( wp_get_upload_dir()['basedir'] ) . $file;
		return is_file( $path ) ? $path : '';
	}

	/**
	 * Delete the local files and let files without metadata wait for them (at the end of the request).
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function finish(): void {
		// delete the local files.
		while ( ! empty( $this->deletions ) ) {
			$this->delete( array_shift( $this->deletions ) );
		}

		// get the files and forget them.
		$files       = $this->files;
		$this->files = array();

		// check the files, whose metadata have not been created.
		foreach ( $files as $blog_id => $attachments ) {
			$attachment_ids = array_keys( $attachments, false, true );
			if ( empty( $attachment_ids ) ) {
				continue;
			}

			$this->run_in_blog(
				$blog_id,
				function () use ( $attachment_ids ): void {
					foreach ( $attachment_ids as $attachment_id ) {
						if ( $this->is_missing_metadata( $attachment_id ) ) {
							Delayed_Uploads::get_instance()->wait_for_metadata( $attachment_id );
						}
					}
				}
			);
		}
	}

	/**
	 * Run the given function in the given website.
	 *
	 * @param int      $blog_id  The ID of the website.
	 * @param callable $callback The function.
	 *
	 * @return void
	 */
	private function run_in_blog( int $blog_id, callable $callback ): void {
		// run it directly, if this is the actual website.
		if ( ! is_multisite() || get_current_blog_id() === $blog_id ) {
			$callback();
			return;
		}

		// switch to the website.
		switch_to_blog( $blog_id );
		try {
			$callback();
		} finally {
			restore_current_blog();
		}
	}

	/**
	 * Delete the given local files, if their attachment is still an exported file.
	 *
	 * @param array{blog_id: int, attachment_id: int, metadata: array<string,mixed>, sizes: array<string,mixed>, file: string} $deletion The files.
	 *
	 * @return void
	 */
	private function delete( array $deletion ): void {
		$this->run_in_blog(
			$deletion['blog_id'],
			static function () use ( $deletion ): void {
				Export::get_instance()->delete_local_files_after_export( $deletion['attachment_id'], $deletion['metadata'], $deletion['sizes'], $deletion['file'] );
			}
		);
	}

	/**
	 * Return whether the given new file should be exported, but has no metadata yet.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	private function is_missing_metadata( int $attachment_id ): bool {
		// bail if the export is not enabled in this website or if no external source is usable.
		$export_obj = Export::get_instance();
		if ( ! $export_obj->is_enabled() || '' !== $export_obj->get_export_sources_problem() ) {
			return false;
		}

		// bail if it is not a normal file of the media library (e.g. deleted in the meantime or a private file).
		$post = get_post( $attachment_id );
		if ( ! $post instanceof \WP_Post || 'attachment' !== $post->post_type || 'inherit' !== $post->post_status ) {
			return false;
		}

		// bail if WordPress uses it only for the moment (files of importers and of updates of plugins and themes).
		if ( in_array( get_post_meta( $attachment_id, '_wp_attachment_context', true ), array( 'import', 'upgrader' ), true ) ) {
			return false;
		}

		// bail if it waits for its export already.
		if ( Client_Uploads::get_instance()->is_waiting( $attachment_id ) || Delayed_Uploads::get_instance()->is_waiting( $attachment_id ) ) {
			return false;
		}

		// bail if its local file does not exist or if it is also the file of another attachment (e.g. of a translation).
		$file = get_attached_file( $attachment_id, true );
		if ( ! is_string( $file ) || wp_is_stream( $file ) || ! is_file( $file ) || Deletion::get_instance()->is_used_by_other_attachment( (string) get_post_meta( $attachment_id, '_wp_attached_file', true ), $attachment_id ) ) {
			return false;
		}

		// return whether it is exported at all.
		return $export_obj->is_exportable( $attachment_id );
	}
}
