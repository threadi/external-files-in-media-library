<?php
/**
 * File to handle export tasks for Dropbox.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services\DropBox;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use Exception;
use ExternalFilesInMediaLibrary\ExternalFiles\Export_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Services\DropBox;
use Spatie\Dropbox\Client;
use Spatie\Dropbox\Exceptions\BadRequest;
use WP_User;

/**
 * Object for export files to Dropbox.
 */
class Export extends Export_Base {
	/**
	 * Size of the parts in which a file is transferred to DropBox (8 MB).
	 */
	private const CHUNK_SIZE = 8 * 1024 * 1024;

	/**
	 * Seconds to wait for the connection to DropBox.
	 */
	private const CURL_CONNECT_TIMEOUT = 10;

	/**
	 * Maximum seconds for one request. It transfers at most one part, so 300 seconds allow
	 * 8 MB even with a slow upload of about 256 kbit/s.
	 */
	private const CURL_TIMEOUT = 300;

	/**
	 * A request is aborted, if it transfers fewer bytes per second than this …
	 */
	private const CURL_LOW_SPEED_LIMIT = 1024;

	/**
	 * … during this number of seconds (e.g. if DropBox does not answer anymore).
	 */
	private const CURL_LOW_SPEED_TIME = 30;

	/**
	 * Instance of actual object.
	 *
	 * @var Export|null
	 */
	private static ?Export $instance = null;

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
	 * @return Export
	 */
	public static function get_instance(): Export {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Export a file to this service. Returns the external URL if it was successfully and false if not.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param string              $target The target.
	 * @param array<string,mixed> $credentials The credentials.
	 * @return string|bool
	 */
	public function export_file( int $attachment_id, string $target, array $credentials ): string|bool {
		// get the protocol handler for this URL.
		$protocol_handler_obj = Protocols::get_instance()->get_protocol_object_for_url( $target );

		// bail if the detected protocol handler is not our own Protocol.
		if ( ! $protocol_handler_obj instanceof Protocol ) {
			// log this event.
			Log::get_instance()->create( __( 'Given path is not a DropBox-URL.', 'external-files-in-media-library' ), $target, 'error' );

			// do nothing more.
			return false;
		}

		// get the file path.
		$file_path = get_attached_file( $attachment_id, true );

		// bail if no file could be found.
		if ( ! is_string( $file_path ) ) {
			return false;
		}

		// get the user, whose connection to DropBox is used: the owner of the external source.
		$user = $this->get_owner( $attachment_id, $credentials );

		// upload the file.
		$result = $this->upload( $file_path, $target, $credentials, false, $user );

		// bail if result is not an array.
		if ( ! is_array( $result ) ) {
			return false;
		}

		// get the main object.
		$dropbox_obj = DropBox::get_instance();

		// get the target file name.
		$dropbox_target = (string) preg_replace( '#^DropBox#i', '', $target );

		// save the Dropbox path for this file.
		update_post_meta( $attachment_id, 'efml_dropbox_path', $result['path_lower'] );

		// return the internal DropBox URL without a shared link, if the file should be saved privately.
		if ( ! empty( $credentials['private'] ) ) {
			return $dropbox_obj->get_name() . ( ! empty( $result['path_display'] ) ? $result['path_display'] : $dropbox_target );
		}

		// get the shared link, which does not expire.
		$url = $this->get_shared_link( $result, $target, $user );

		// remove the uploaded file again, if no shared link could be created (e.g. if the app of the connection is not
		// allowed to share files), so it does not remain unused in Dropbox. It is always a new file, as existing files
		// are never overwritten here.
		if ( false === $url ) {
			$this->remove_uploaded_file( (string) $result['path_lower'], $target, $user );
			delete_post_meta( $attachment_id, 'efml_dropbox_path' );
		}

		// return the shared link.
		return $url;
	}

	/**
	 * Remove a file, which has just been uploaded, but could not be used.
	 *
	 * @param string        $path   The path of the file in Dropbox.
	 * @param string        $target The target of the file (for the log).
	 * @param WP_User|false $user   The user, whose connection is used.
	 *
	 * @return void
	 */
	private function remove_uploaded_file( string $path, string $target, WP_User|false $user ): void {
		// bail if no path is given.
		if ( '' === $path ) {
			return;
		}

		try {
			$client = DropBox::get_instance()->get_client_for_user( $user );
			if ( ! $client instanceof Client ) {
				return;
			}
			$client->delete( $path );
		} catch ( Exception $e ) {
			// log this event.
			Log::get_instance()->create( __( 'The uploaded file could not be removed from Dropbox again. Please remove it manually. Error:', 'external-files-in-media-library' ) . ' <code>' . esc_html( $e->getMessage() ) . '</code>', $target, 'error' );
			return;
		}

		// log this event.
		Log::get_instance()->create( __( 'The uploaded file has been removed from Dropbox again, as no shared link could be created for it. Check whether the app of your Dropbox connection is allowed to share files (permission "sharing.write").', 'external-files-in-media-library' ), $target, 'error' );
	}

	/**
	 * Return the user, whose connection to DropBox is used for the given file and external source: the owner of
	 * the external source, if each user has its own connection. False to use the connection of the website or of
	 * the actual user.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param array<string,mixed> $credentials   The credentials (with the ID of the external source, if known).
	 *
	 * @return WP_User|false
	 */
	private function get_owner( int $attachment_id, array $credentials ): WP_User|false {
		// get the DropBox object.
		$dropbox_obj = DropBox::get_instance();

		// use the owner of the given external source.
		if ( ! empty( $credentials['term_id'] ) ) {
			$user = $dropbox_obj->get_owner_of_source( absint( $credentials['term_id'] ) );
			if ( $user instanceof WP_User ) {
				return $user;
			}
		}

		// otherwise use the owner of the external source of the file.
		return $dropbox_obj->get_owner_of_file( $attachment_id );
	}

	/**
	 * Upload the given local file to the given target in Dropbox and return the data of the uploaded file.
	 *
	 * @param string              $file_path   The absolute path of the local file.
	 * @param string              $target      The target.
	 * @param array<string,mixed> $credentials The credentials.
	 * @param bool                $overwrite   True to overwrite an existing file (for sizes of images), otherwise
	 *                                         Dropbox renames the new file.
	 * @param WP_User|false       $user        The user, whose connection is used (false for the actual user).
	 *
	 * @return array<string,mixed>|false
	 */
	private function upload( string $file_path, string $target, array $credentials, bool $overwrite, WP_User|false $user = false ): array|false {
		// get the main object.
		$dropbox_obj = DropBox::get_instance();

		// set the credentials.
		$dropbox_obj->set_fields( isset( $credentials['fields'] ) ? $credentials['fields'] : array() );

		// get the access token.
		$access_token_data = $dropbox_obj->get_access_token_for_user( $user );

		// bail if no access token is available.
		if ( empty( $access_token_data['access_token'] ) ) {
			Log::get_instance()->create( __( 'DropBox client could not be loaded. Please check your DropBox connection.', 'external-files-in-media-library' ), $target, 'error' );
			return false;
		}
		$access_token = $access_token_data['access_token'];

		// get the local "WP_Filesystem".
		$wp_filesystem_local = Helper::get_wp_filesystem();

		// bail if source file does not exist.
		if ( ! $wp_filesystem_local->exists( $file_path ) ) {
			return false;
		}

		// get the target file name.
		$dropbox_target = (string) preg_replace( '#^DropBox#i', '', $target );

		// define the chunk size for the transfer parts.
		$chunk_size = self::CHUNK_SIZE;

		// open the file handle.
		$handle = fopen( $file_path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen

		// bail if handle could not be loaded.
		if ( ! $handle ) {
			return false;
		}

		/**
		 * Transfer the file per chunk.
		 *
		 * Hint: This is not compatible with WCS, but we need to read chunks here, that is impossible with "WP_Filesystem".
		 */

		/**
		 * Step 1: Start the session to upload the file.
		 */
		$first_chunk = fread( $handle, $chunk_size ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread

		// bail if chunk could not be loaded.
		if ( ! $first_chunk ) {
			return false;
		}

		// create the first request.
		$start = $this->dropbox_curl_request(
			'https://content.dropboxapi.com/2/files/upload_session/start',
			array(
				'Authorization: Bearer ' . $access_token,
				'Content-Type: application/octet-stream',
				'Dropbox-API-Arg: ' . wp_json_encode( array( 'close' => false ), JSON_UNESCAPED_SLASHES ),
			),
			$first_chunk
		);

		// bail if the session has not been started.
		if ( ! is_array( $start ) || empty( $start['session_id'] ) ) {
			return false;
		}

		// get the session ID.
		$session_id = $start['session_id'];

		// get the offset.
		$offset = strlen( $first_chunk );

		/**
		 * Step 2: add the chunks of the file in session.
		 */
		while ( ! feof( $handle ) ) {
			$chunk = fread( $handle, $chunk_size ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread

			// bail if chunk could not be loaded.
			if ( ! $chunk ) {
				continue;
			}

			// send request to upload this part.
			$result = $this->dropbox_curl_request(
				'https://content.dropboxapi.com/2/files/upload_session/append_v2',
				array(
					'Authorization: Bearer ' . $access_token,
					'Content-Type: application/octet-stream',
					'Dropbox-API-Arg: ' . wp_json_encode(
						array(
							'cursor' => array(
								'session_id' => $session_id,
								'offset'     => $offset,
							),
							'close'  => false,
						),
						JSON_UNESCAPED_SLASHES
					),
				),
				$chunk
			);

			// bail if result is not an array.
			if ( ! is_array( $result ) ) {
				return false;
			}

			// add offset.
			$offset += strlen( $chunk );
		}

		// close the file handle.
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		/**
		 * Step 3: save the session content as file in the Dropbox.
		 */
		$result = $this->dropbox_curl_request(
			'https://content.dropboxapi.com/2/files/upload_session/finish',
			array(
				'Authorization: Bearer ' . $access_token,
				'Content-Type: application/octet-stream',
				'Dropbox-API-Arg: ' . wp_json_encode(
					array(
						'cursor' => array(
							'session_id' => $session_id,
							'offset'     => $offset,
						),
						'commit' => array(
							'path'       => $dropbox_target,
							'mode'       => $overwrite ? 'overwrite' : 'add',
							'autorename' => ! $overwrite,
							'mute'       => false,
						),
					),
					JSON_UNESCAPED_SLASHES
				),
			)
		);

		// bail if the file has not been saved.
		if ( ! is_array( $result ) || empty( $result['path_lower'] ) ) {
			return false;
		}

		// return the data of the uploaded file.
		return $result;
	}

	/**
	 * Return the shared link of the given uploaded file with "raw=1", or false on error.
	 *
	 * This link does not expire, Dropbox forwards it to a temporary URL of the file content (valid for 4 hours).
	 * Therefore, the link itself must be saved and not the target of its forwarding. If the file has already a
	 * shared link, Dropbox does not create a new one: then its existing link is used.
	 *
	 * @param array<string,mixed> $result The data of the uploaded file.
	 * @param string              $target The target.
	 * @param WP_User|false       $user   The user, whose connection is used (false for the actual user).
	 *
	 * @return string|false
	 */
	private function get_shared_link( array $result, string $target, WP_User|false $user = false ): string|false {
		// get the path of the file in Dropbox.
		$path = ! empty( $result['path_lower'] ) ? (string) $result['path_lower'] : (string) preg_replace( '#^DropBox#i', '', $target );

		// get the client.
		$client = DropBox::get_instance()->get_client_for_user( $user );

		// bail if client could not be loaded.
		if ( ! $client instanceof Client ) {
			return false;
		}

		// get the shared link of this file: create it or use the existing one.
		$url = '';
		try {
			$shared_file_data = $client->createSharedLinkWithSettings( $path );
			$url              = (string) ( $shared_file_data['url'] ?? '' );
		} catch ( Exception $e ) {
			try {
				foreach ( $client->listSharedLinks( $path, true ) as $link ) {
					if ( ! empty( $link['url'] ) ) {
						$url = (string) $link['url'];
						break;
					}
				}
			} catch ( Exception $e ) {
				// log this event.
				Log::get_instance()->create( __( 'Error occurred during request for public DropBox URL of a given file:', 'external-files-in-media-library' ) . ' <code>' . esc_html( $e->getMessage() ) . '</code>', $target, 'error' );
			}
		}

		// bail if no link could be loaded.
		if ( '' === $url ) {
			return false;
		}

		// return the link to the file itself.
		return DropBox::get_instance()->get_raw_shared_link( $url );
	}

	/**
	 * Return whether this service could export the sizes of images.
	 *
	 * @return bool
	 */
	public function supports_sizes(): bool {
		return true;
	}

	/**
	 * Export an additional file of an attachment (e.g. a size of an image) to Dropbox.
	 *
	 * Returns its shared link (with "raw=1"), which does not expire, or its internal URL for private files.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param string              $source        The absolute path of the local file.
	 * @param string              $target        The target of the file.
	 * @param array<string,mixed> $credentials   The credentials.
	 *
	 * @return string|bool
	 */
	public function export_size( int $attachment_id, string $source, string $target, array $credentials ): string|bool {
		// get the user, whose connection to DropBox is used: the owner of the external source.
		$user = $this->get_owner( $attachment_id, $credentials );

		// upload the file.
		$result = $this->upload( $source, $target, $credentials, true, $user );

		// bail if it could not be uploaded.
		if ( ! is_array( $result ) || empty( $result['path_lower'] ) ) {
			return false;
		}

		// get the main object.
		$dropbox_obj = DropBox::get_instance();

		// return the internal URL for private files.
		if ( ! empty( $credentials['private'] ) ) {
			return $dropbox_obj->get_name() . ( ! empty( $result['path_display'] ) ? $result['path_display'] : (string) $result['path_lower'] );
		}

		// return the shared link, which does not expire.
		return $this->get_shared_link( $result, $target, $user );
	}

	/**
	 * Delete an additional file of an attachment in Dropbox.
	 *
	 * @param int                 $attachment_id The attachment ID.
	 * @param string              $url           The URL of the file.
	 * @param string              $target        The target of the file.
	 * @param array<string,mixed> $credentials   The credentials.
	 *
	 * @return bool
	 */
	public function delete_size( int $attachment_id, string $url, string $target, array $credentials ): bool {
		// get the main object.
		$dropbox_obj = DropBox::get_instance();

		// set the fields.
		$dropbox_obj->set_fields( isset( $credentials['fields'] ) ? $credentials['fields'] : array() );

		// delete the file via its path.
		try {
			$client = $dropbox_obj->get_client_for_user( $this->get_owner( $attachment_id, $credentials ) );

			// bail if client could not be loaded.
			if ( ! $client instanceof Client ) {
				return false;
			}

			// delete the file.
			$client->delete( (string) preg_replace( '#^DropBox#i', '', $target ) );
		} catch ( Exception $e ) {
			// return true, if the file does not exist anymore in DropBox: the aim of the deletion is reached.
			if ( str_contains( $e->getMessage(), 'not_found' ) ) {
				Log::get_instance()->create( __( 'The file to delete does not exist anymore in DropBox. It is treated as deleted.', 'external-files-in-media-library' ), $target, 'info', 1 );
				return true;
			}

			// log this event.
			Log::get_instance()->create( __( 'Error occurred during request to delete a file from DropBox:', 'external-files-in-media-library' ) . ' <code>' . esc_html( $e->getMessage() ) . '</code>', $target, 'error' );
			return false;
		}

		// return true as the file has been deleted.
		return true;
	}

	/**
	 * Delete an exported file.
	 *
	 * @param string              $url The URL to delete.
	 * @param array<string,mixed> $credentials The credentials to use.
	 * @param int                 $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	public function delete_exported_file( string $url, array $credentials, int $attachment_id ): bool {
		// get the Dropbox path for this file, saved during the export.
		$dropbox_path = get_post_meta( $attachment_id, 'efml_dropbox_path', true );

		// bail if no path is saved for this attachment.
		if ( ! is_string( $dropbox_path ) || '' === $dropbox_path ) {
			/* translators: %1$d will be replaced by the attachment ID. */
			Log::get_instance()->create( sprintf( __( 'No DropBox path is saved for attachment %1$d. The file cannot be deleted in DropBox.', 'external-files-in-media-library' ), $attachment_id ), $url, 'error' );

			// do nothing more.
			return false;
		}

		// get the main object.
		$dropbox_obj = DropBox::get_instance();

		// set the fields.
		$dropbox_obj->set_fields( $credentials['fields'] );

		// delete the file with the connection of the owner of its external source.
		try {
			$client = $dropbox_obj->get_client_for_user( $this->get_owner( $attachment_id, $credentials ) );

			// bail if client could not be loaded.
			if ( ! $client instanceof Client ) {
				Log::get_instance()->create( __( 'DropBox client could not be loaded. Please check your DropBox connection.', 'external-files-in-media-library' ), $url, 'error' );

				// do nothing more.
				return false;
			}

			// delete the file.
			$client->delete( $dropbox_path );
		} catch ( Exception $e ) {
			// get the message, fall back to the raw response body as Spatie's BadRequest
			// leaves the message empty if the response is not valid JSON.
			$message = $e->getMessage();
			if ( '' === $message && $e instanceof BadRequest ) {
				$message = (string) $e->response->getBody();
			}

			// return true, if the file does not exist anymore in DropBox (e.g. it has been deleted there): the aim of the
			// deletion is reached, so it must not be tried again.
			if ( str_contains( $message, 'not_found' ) ) {
				Log::get_instance()->create( __( 'The file to delete does not exist anymore in DropBox. It is treated as deleted.', 'external-files-in-media-library' ), $url, 'info', 1 );
				return true;
			}

			// log this event.
			Log::get_instance()->create( __( 'Error occurred during request to delete a file from DropBox:', 'external-files-in-media-library' ) . ' <code>' . esc_html( $message ) . '</code>', $url, 'error' );

			return false;
		}

		// return true as file has been deleted.
		return true;
	}

	/**
	 * Return whether this service supports folders for exported files.
	 *
	 * DropBox creates missing folders automatically during the upload.
	 *
	 * @return bool
	 */
	public function supports_folders(): bool {
		return true;
	}

	/**
	 * Return the options for a cURL request to the DropBox API.
	 *
	 * Without time limits a request, which DropBox does not answer, would wait until PHP stops the whole process.
	 *
	 * @param array<int,mixed> $headers The headers to use.
	 * @param string           $body The body to use.
	 *
	 * @return array<int,mixed>
	 */
	private function get_curl_options( array $headers, string $body ): array {
		return array(
			CURLOPT_POST            => true,
			CURLOPT_HTTPHEADER      => $headers,
			CURLOPT_POSTFIELDS      => $body,
			CURLOPT_RETURNTRANSFER  => true,
			CURLOPT_CONNECTTIMEOUT  => self::CURL_CONNECT_TIMEOUT,
			CURLOPT_TIMEOUT         => self::CURL_TIMEOUT,
			CURLOPT_LOW_SPEED_LIMIT => self::CURL_LOW_SPEED_LIMIT,
			CURLOPT_LOW_SPEED_TIME  => self::CURL_LOW_SPEED_TIME,
		);
	}

	/**
	 * Send request to Dropbox API using curl.
	 *
	 * Hint: The usage of curl is not compatible with WCS, but we need to handle chunks here, that is impossible with "WP_Filesystem".
	 *
	 * @param string           $url The Dropbox API URL to use.
	 * @param array<int,mixed> $headers The headers to use.
	 * @param string           $body The box to use.
	 *
	 * @return array<string,mixed>|bool
	 */
	private function dropbox_curl_request( string $url, array $headers, string $body = '' ): array|bool {
		// create the request.
		// phpcs:disable WordPress.WP.AlternativeFunctions.curl_curl_init, WordPress.WP.AlternativeFunctions.curl_curl_setopt, WordPress.WP.AlternativeFunctions.curl_curl_exec, WordPress.WP.AlternativeFunctions.curl_curl_error, WordPress.WP.AlternativeFunctions.curl_curl_getinfo
		$ch = curl_init( $url );
		curl_setopt_array( $ch, $this->get_curl_options( $headers, $body ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt_array

		// send the request.
		$response = curl_exec( $ch );
		$err      = curl_error( $ch );
		$status   = curl_getinfo( $ch, CURLINFO_HTTP_CODE );

		// free the connection (curl_close() is deprecated since PHP 8.5, the handle is freed automatically).
		unset( $ch );
		// phpcs:enable

		// bail on error.
		if ( $err ) {
			Log::get_instance()->create( __( 'Error during request to DropBox:', 'external-files-in-media-library' ) . ' <code>' . $err . '</code>', '', 'error' );
			return false;
		}

		// bail if status is something >= 400.
		if ( $status >= 400 ) {
			Log::get_instance()->create( __( 'Error during request to DropBox:', 'external-files-in-media-library' ) . ' <code>' . $response . '</code>', '', 'error' );
			return false;
		}

		// bail if response is not a string.
		if ( ! is_string( $response ) ) {
			Log::get_instance()->create( __( 'Result is not a string after request to DropBox:', 'external-files-in-media-library' ) . ' <code>' . $response . '</code>', '', 'error' );
			return false;
		}

		// return an empty list for successful requests without return value: DropBox answers them with "null" (e.g. each
		// further part of a file).
		if ( in_array( trim( $response ), array( '', 'null' ), true ) ) {
			return array();
		}

		// get the response as array.
		$data = json_decode( $response, true );

		// bail if response is not usable (e.g. the error page of a proxy).
		if ( ! is_array( $data ) ) {
			Log::get_instance()->create( __( 'Error during request to DropBox:', 'external-files-in-media-library' ) . ' <code>' . esc_html( substr( $response, 0, 500 ) ) . '</code>', '', 'error' );
			return false;
		}

		// return the resulting response as array.
		return $data;
	}

	/**
	 * Return whether this service could save exported files privately.
	 *
	 * Private files get no shared link in DropBox. They are delivered via the proxy, from its cache or via a
	 * redirect to a temporary link of DropBox.
	 *
	 * @since 6.0.0 Available since 6.0.0.
	 *
	 * @return bool
	 */
	public function supports_private_files(): bool {
		return true;
	}
}
