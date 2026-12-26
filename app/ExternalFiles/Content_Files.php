<?php
/**
 * File to handle the files, which are used in contents.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Admin\Content_DataView;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Site_Copy;
use ExternalFilesInMediaLibrary\ThirdParty\ThirdPartySupport;
use WP_Error;
use WP_Post;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * Object to handle the files, which are used in contents: the decisions of the user, the REST API and the hints in the
 * backend. All hints use only the saved result of the last search (see Content_Scan).
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Content_Files {
	/**
	 * The actions for a file.
	 */
	public const ACTION_IMPORT   = 'import';
	public const ACTION_DELIVER  = 'deliver';
	public const ACTION_EXPORT   = 'export';
	public const ACTION_IGNORE   = 'ignore';
	public const ACTION_UNIGNORE = 'unignore';
	public const ACTION_STOP     = 'stop';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Content_Files
	 */
	private static ?Content_Files $instance = null;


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
	 * @return Content_Files
	 */
	public static function get_instance(): Content_Files {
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
		add_action( 'rest_api_init', array( $this, 'register_endpoints' ) );

		// add the hints in the backend.
		add_filter( 'efml_site_health_endpoints', array( $this, 'add_site_health_endpoint' ) );
		add_filter( 'efml_dashboard_problems', array( $this, 'add_dashboard_problem' ) );
		add_action( 'efml_show_file_info', array( $this, 'show_file_info' ) );
		add_filter( 'media_row_actions', array( $this, 'add_delete_warning' ), 30, 2 );
	}

	/**
	 * Return whether the actual user is allowed to manage these files. WP CLI is always allowed, as its other commands.
	 *
	 * @return bool
	 */
	public function is_allowed(): bool {
		return Helper::is_cli() || current_user_can( EFML_CAP_NAME );
	}

	/**
	 * Return the labels of the actions.
	 *
	 * @return array<string,string>
	 */
	public function get_action_labels(): array {
		return array(
			self::ACTION_IMPORT   => __( 'Add to media library', 'external-files-in-media-library' ),
			self::ACTION_DELIVER  => __( 'Deliver via media library', 'external-files-in-media-library' ),
			self::ACTION_EXPORT   => __( 'Offload', 'external-files-in-media-library' ),
			self::ACTION_IGNORE   => __( 'Ignore', 'external-files-in-media-library' ),
			self::ACTION_UNIGNORE => __( 'Do not ignore anymore', 'external-files-in-media-library' ),
			self::ACTION_STOP     => __( 'Do not deliver via media library anymore', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return the labels of the cases.
	 *
	 * @return array<string,string>
	 */
	public function get_case_labels(): array {
		return array(
			Content_Index::CASE_EXTERNAL => __( 'On another server', 'external-files-in-media-library' ),
			Content_Index::CASE_KNOWN    => __( 'On another server, also in your media library', 'external-files-in-media-library' ),
			Content_Index::CASE_LOCAL    => __( 'File of your media library', 'external-files-in-media-library' ),
			Content_Index::CASE_ORPHANED => __( 'Local file, not in your media library', 'external-files-in-media-library' ),
			Content_Index::CASE_MANAGED  => __( 'Already an external file', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return the labels of the states.
	 *
	 * @return array<string,string>
	 */
	public function get_status_labels(): array {
		return array(
			Content_Index::STATUS_OPEN        => __( 'Open', 'external-files-in-media-library' ),
			Content_Index::STATUS_UNCONFIRMED => __( 'Unconfirmed', 'external-files-in-media-library' ),
			Content_Index::STATUS_ACTIVE      => __( 'Delivered via media library', 'external-files-in-media-library' ),
			Content_Index::STATUS_IGNORED     => __( 'Ignored', 'external-files-in-media-library' ),
			Content_Index::STATUS_FAILED      => __( 'Failed', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return the actions, which the actual user could use for the given file.
	 *
	 * @param array<string,string> $row The entry of the index.
	 *
	 * @return array<int,string>
	 */
	public function get_actions( array $row ): array {
		// ignored files could only be used again.
		if ( Content_Index::STATUS_IGNORED === $row['status'] ) {
			return array( self::ACTION_UNIGNORE );
		}

		// files, which are delivered via the media library.
		if ( Content_Index::STATUS_ACTIVE === $row['status'] ) {
			return array( self::ACTION_STOP );
		}

		// all others.
		switch ( $row['file_case'] ) {
			case Content_Index::CASE_EXTERNAL:
			case Content_Index::CASE_ORPHANED:
				return array( self::ACTION_IMPORT, self::ACTION_IGNORE );
			case Content_Index::CASE_KNOWN:
				return array( self::ACTION_DELIVER, self::ACTION_IGNORE );
			case Content_Index::CASE_LOCAL:
				return $this->is_export_usable() && Export::get_instance()->is_exportable( absint( $row['attachment_id'] ) ) ? array( self::ACTION_EXPORT, self::ACTION_IGNORE ) : array( self::ACTION_IGNORE );
			default:
				return array();
		}
	}

	/**
	 * Return whether the actual user could export files.
	 *
	 * @return bool
	 */
	private function is_export_usable(): bool {
		return ( Helper::is_cli() || current_user_can( 'efml_cap_tools_export' ) ) && Export::get_instance()->is_enabled() && ! Site_Copy::get_instance()->is_copy() && '' === Export::get_instance()->get_export_sources_problem();
	}

	/**
	 * Run an action for a file.
	 *
	 * @param int    $id     The ID in the index.
	 * @param string $action The action.
	 *
	 * @return true|WP_Error
	 */
	public function run_action( int $id, string $action ): bool|WP_Error {
		$index = Content_Index::get_instance();

		// bail if the user is not allowed to do this.
		if ( ! $this->is_allowed() ) {
			return new WP_Error( 'efml_not_allowed', __( 'You are not allowed to manage external files.', 'external-files-in-media-library' ), array( 'status' => 403 ) );
		}

		// bail if the file is unknown.
		$row = $index->get( $id );
		if ( is_null( $row ) ) {
			return new WP_Error( 'efml_unknown_file', __( 'This file is not used in your contents anymore.', 'external-files-in-media-library' ), array( 'status' => 404 ) );
		}

		// bail if the action is not usable for this file.
		if ( ! in_array( $action, $this->get_actions( $row ), true ) ) {
			return new WP_Error( 'efml_action_not_usable', __( 'This action is not possible for this file.', 'external-files-in-media-library' ), array( 'status' => 400 ) );
		}

		// run it.
		switch ( $action ) {
			case self::ACTION_IMPORT:
				return Content_Index::CASE_ORPHANED === $row['file_case'] ? $this->add_upload( $row ) : $this->import( $row );
			case self::ACTION_DELIVER:
				$this->activate( $id, absint( $row['attachment_id'] ) );
				return true;
			case self::ACTION_EXPORT:
				return $this->export( $row );
			case self::ACTION_IGNORE:
				$index->update( $id, array( 'status' => Content_Index::STATUS_IGNORED ) );
				return true;
			case self::ACTION_STOP:
				$index->update( $id, array( 'status' => Content_Index::STATUS_OPEN ) );
				$index->refresh_state();
				$this->url_changed( $id );
				return true;
			default:
				$index->update( $id, array( 'status' => Content_Index::STATUS_OPEN ) );
				return true;
		}
	}

	/**
	 * Add a file of another server to the media library and use it in the contents.
	 *
	 * @param array<string,string> $row The entry of the index.
	 *
	 * @return true|WP_Error
	 */
	private function import( array $row ): bool|WP_Error {
		$id = absint( $row['id'] );

		// add the file or use the existing one, if it has been added in the meantime.
		$external_file_obj = Files::get_instance()->get_file_by_url( $row['url'] );
		$attachment_id     = $external_file_obj instanceof File ? $external_file_obj->get_id() : 0;
		$message           = '';
		if ( 0 === $attachment_id ) {
			$result = Abilities::get_instance()->import( array( 'urls' => array( $row['url'] ) ) );
			if ( is_wp_error( $result ) ) {
				$message = $result->get_error_message();
			} else {
				$imported      = isset( $result['imported'] ) && is_array( $result['imported'] ) ? reset( $result['imported'] ) : false;
				$attachment_id = is_array( $imported ) ? absint( $imported['attachment_id'] ?? 0 ) : 0;
				$errors        = isset( $result['errors'] ) && is_array( $result['errors'] ) ? array_filter( array_column( $result['errors'], 'message' ), 'is_string' ) : array();
				$message       = implode( ' ', array_unique( $errors ) );
			}
		}

		// remember that it failed.
		if ( 0 === $attachment_id ) {
			$message = '' !== $message ? trim( html_entity_decode( wp_strip_all_tags( $message ), ENT_QUOTES, 'UTF-8' ) ) : __( 'The URL could not be added to the media library.', 'external-files-in-media-library' );
			Content_Index::get_instance()->update(
				$id,
				array(
					'status'  => Content_Index::STATUS_FAILED,
					'message' => $message,
				)
			);
			return new WP_Error( 'efml_import_failed', $message, array( 'status' => 422 ) );
		}

		// use it.
		$this->activate( $id, $attachment_id );
		return true;
	}

	/**
	 * Use a file of the media library instead of the URL in the contents.
	 *
	 * @param int $id            The ID in the index.
	 * @param int $attachment_id The attachment.
	 *
	 * @return void
	 */
	private function activate( int $id, int $attachment_id ): void {
		$index = Content_Index::get_instance();
		$index->update(
			$id,
			array(
				'attachment_id' => $attachment_id,
				'file_case'     => Content_Index::CASE_KNOWN,
				'status'        => Content_Index::STATUS_ACTIVE,
				'message'       => '',
			)
		);
		$index->refresh_state();
		$this->url_changed( $id );
	}

	/**
	 * Add an existing file of the uploads directory to the media library. The file is not moved, so its URL stays usable.
	 *
	 * @param array<string,string> $row The entry of the index.
	 *
	 * @return true|WP_Error
	 */
	private function add_upload( array $row ): bool|WP_Error {
		// get the file.
		$path = Local_Urls::get_instance()->get_relative_path( $row['url'] );
		$file = trailingslashit( wp_get_upload_dir()['basedir'] ) . $path;
		$type = wp_check_filetype( wp_basename( $file ) );

		// bail if it does not exist or is not allowed in WordPress.
		if ( '' === $path || 0 !== validate_file( $path ) || ! is_file( $file ) || empty( $type['type'] ) ) {
			return new WP_Error( 'efml_file_not_usable', __( 'The file does not exist or its type is not allowed in WordPress.', 'external-files-in-media-library' ), array( 'status' => 422 ) );
		}

		// add it.
		$attachment_id = wp_insert_attachment(
			array(
				'post_title'     => pathinfo( $file, PATHINFO_FILENAME ),
				'post_mime_type' => $type['type'],
				'guid'           => trailingslashit( wp_get_upload_dir()['baseurl'] ) . $path,
			),
			$file,
			0,
			true
		);
		if ( is_wp_error( $attachment_id ) ) {
			return new WP_Error( 'efml_import_failed', $attachment_id->get_error_message(), array( 'status' => 422 ) );
		}

		// update the index before the metadata are created, as new files could be exported directly afterwards.
		Content_Index::get_instance()->update(
			absint( $row['id'] ),
			array(
				'attachment_id' => $attachment_id,
				'file_case'     => Content_Index::CASE_LOCAL,
				'status'        => Content_Index::STATUS_OPEN,
			)
		);

		// create the sizes.
		require_once ABSPATH . 'wp-admin/includes/image.php'; // @phpstan-ignore requireOnce.fileNotFound
		require_once ABSPATH . 'wp-admin/includes/media.php'; // @phpstan-ignore requireOnce.fileNotFound
		wp_update_attachment_metadata( $attachment_id, wp_generate_attachment_metadata( $attachment_id, $file ) );
		return true;
	}

	/**
	 * Export a file of the media library. Its URLs in contents are replaced by Local_Urls afterwards.
	 *
	 * @param array<string,string> $row The entry of the index.
	 *
	 * @return true|WP_Error
	 */
	private function export( array $row ): bool|WP_Error {
		// it could have been exported via another URL (e.g. of another size) in the meantime.
		if ( Export::get_instance()->export_file( absint( $row['attachment_id'] ) ) ) {
			$this->url_changed( absint( $row['id'] ) );
			return true;
		}
		return new WP_Error( 'efml_export_failed', __( 'The file could not be exported. Check the log for details.', 'external-files-in-media-library' ), array( 'status' => 422 ) );
	}

	/**
	 * Clear the caches of the contents with the given URL.
	 *
	 * @param int $id The ID in the index.
	 *
	 * @return void
	 */
	public function url_changed( int $id ): void {
		// get the contents.
		$post_ids  = array();
		$is_global = false;
		foreach ( Content_Index::get_instance()->get_usage( array( $id ) )[ $id ] ?? array() as $usage ) {
			$post = 'post' === $usage['object_type'] ? get_post( $usage['object_id'] ) : null;
			if ( ! $post instanceof WP_Post ) {
				$is_global = true;
				continue;
			}

			// get the visible post: templates, patterns etc. could be used in any page.
			$post_id    = $this->get_visible_post_id( $post, $usage['builder'] );
			$post_ids[] = $post_id;
			$is_global  = $is_global || ! is_post_type_viewable( (string) get_post_type( $post_id ) );
		}
		$post_ids = array_values( array_unique( $post_ids ) );

		// clear the caches of WordPress and of plugins, which use this hook.
		foreach ( $post_ids as $post_id ) {
			clean_post_cache( $post_id );
		}

		/**
		 * Run additional tasks after the URL of a file in the output of contents has been changed, e.g. to clear page caches.
		 *
		 * @since 7.0.0 Available since 7.0.0.
		 *
		 * @param array<int,int> $post_ids  The posts, which use this file.
		 * @param bool           $is_global True if the file could be used in any page, e.g. in widgets or templates.
		 * @param int            $id        The ID of the file in the index.
		 */
		do_action( 'efml_content_url_changed', $post_ids, $is_global, $id );
	}

	/**
	 * Return the ID of the post, in which visitors see the given post.
	 *
	 * @param WP_Post $post    The post.
	 * @param string  $builder The name of the page builder.
	 *
	 * @return int
	 */
	private function get_visible_post_id( WP_Post $post, string $builder ): int {
		$builders = ThirdPartySupport::get_instance()->get_page_builders();
		return isset( $builders[ $builder ] ) ? $builders[ $builder ]->get_related_post_id( $post ) : $post->ID;
	}

	/**
	 * Return files with everything, what is shown about them.
	 *
	 * @param array<string,mixed> $args The conditions, see Content_Index::query().
	 *
	 * @return array{items:array<int,array<string,mixed>>,total:int}
	 */
	public function get_files( array $args ): array {
		$result = Content_Index::get_instance()->query( $args );

		// load the contents and the attachments with few queries.
		$usage    = Content_Index::get_instance()->get_usage( array_map( static fn( array $row ) => absint( $row['id'] ), $result['items'] ) );
		$post_ids = array_filter( array_map( static fn( array $row ) => absint( $row['attachment_id'] ), $result['items'] ) );
		foreach ( $usage as $entries ) {
			foreach ( $entries as $entry ) {
				if ( 'post' === $entry['object_type'] ) {
					$post_ids[] = $entry['object_id'];
				}
			}
		}
		_prime_post_caches( array_values( array_unique( $post_ids ) ), false, true );

		// return the data.
		return array(
			'items' => array_map( fn( array $row ) => $this->get_file( $row, $usage[ absint( $row['id'] ) ] ?? array() ), $result['items'] ),
			'total' => $result['total'],
		);
	}

	/**
	 * Return the data of a file.
	 *
	 * @param array<string,string>                                                            $row   The entry of the index.
	 * @param array<int,array{object_type:string,object_id:int,builder:string,source:string}> $usage The contents, which use it.
	 *
	 * @return array<string,mixed>
	 */
	public function get_file( array $row, array $usage ): array {
		$attachment_id = absint( $row['attachment_id'] );
		$is_external   = in_array( $row['file_case'], array( Content_Index::CASE_EXTERNAL, Content_Index::CASE_KNOWN ), true );
		$is_active     = Content_Index::STATUS_ACTIVE === $row['status'];
		$extension     = strtolower( pathinfo( (string) wp_parse_url( $row['url'], PHP_URL_PATH ), PATHINFO_EXTENSION ) );

		// get the preview from the own website. Files of other servers are only loaded by a click of the user.
		$preview = '';
		if ( $attachment_id > 0 && ( ! $is_external || $is_active ) ) {
			$preview = (string) wp_get_attachment_image_url( $attachment_id, 'thumbnail' );
		} elseif ( Content_Index::CASE_ORPHANED === $row['file_case'] && in_array( $extension, array( 'avif', 'gif', 'jpeg', 'jpg', 'png', 'webp' ), true ) ) {
			$preview = $row['url'];
		}

		// add a hint for files, which are still loaded from the other server.
		$message = Content_Index::STATUS_FAILED === $row['status'] ? $row['message'] : '';
		if ( $is_active ) {
			$target = Content_Urls::get_instance()->get_target( $attachment_id, $row['url'] );
			if ( '' === $target || Content_Index::get_instance()->get_hash( $target ) === $row['url_hash'] ) {
				$message = __( 'Browsers still load this file from the other server, as the proxy is not enabled for this file type.', 'external-files-in-media-library' );
			}
		}

		// return the data.
		return array(
			'id'            => absint( $row['id'] ),
			'url'           => $row['url'],
			'host'          => $row['host'],
			'name'          => rawurldecode( wp_basename( (string) wp_parse_url( $row['url'], PHP_URL_PATH ) ) ),
			'case'          => $row['file_case'],
			'status'        => $row['status'],
			'message'       => $message,
			'attachment_id' => $attachment_id,
			'edit_url'      => $attachment_id > 0 && current_user_can( 'edit_post', $attachment_id ) ? (string) get_edit_post_link( $attachment_id, 'raw' ) : '',
			'preview'       => $preview,
			'is_image'      => Content_Index::STATUS_UNCONFIRMED === $row['status'] || in_array( $extension, array( 'avif', 'gif', 'jpeg', 'jpg', 'png', 'svg', 'webp' ), true ),
			'used_in'       => $this->get_used_in( $usage ),
			'actions'       => $this->get_actions( $row ),
		);
	}

	/**
	 * Return the contents, which use a file. Posts, which the actual user could not edit, are only counted.
	 *
	 * @param array<int,array{object_type:string,object_id:int,builder:string,source:string}> $usage The contents.
	 *
	 * @return array{contents:array<int,array<string,string>>,hidden:int}
	 */
	private function get_used_in( array $usage ): array {
		$builders = ThirdPartySupport::get_instance()->get_page_builders();
		$contents = array();
		$hidden   = array();
		foreach ( $usage as $entry ) {
			$builder = $builders[ $entry['builder'] ] ?? null;
			$key     = $entry['object_type'] . $entry['object_id'];

			// options are used in the complete website.
			if ( 'post' !== $entry['object_type'] ) {
				$contents[ $entry['source'] ] = array(
					'title'   => $this->get_option_label( $entry['source'] ),
					'type'    => __( 'Complete website', 'external-files-in-media-library' ),
					'builder' => $builder ? $builder->get_label() : '',
					'url'     => str_starts_with( $entry['source'], 'widget_' ) && current_user_can( 'edit_theme_options' ) ? admin_url( 'widgets.php' ) : '',
				);
				continue;
			}

			// bail if it is already part of the list.
			if ( isset( $contents[ $key ] ) ) {
				continue;
			}

			// get the visible post.
			$post = get_post( $entry['object_id'] );
			$post = $post instanceof WP_Post ? get_post( $this->get_visible_post_id( $post, $entry['builder'] ) ) : null;

			// only count it, if the user could not edit it.
			$type = $post instanceof WP_Post ? get_post_type_object( $post->post_type ) : null;
			if ( ! $post instanceof WP_Post || is_null( $type ) || ! current_user_can( 'edit_post', $post->ID ) ) {
				$hidden[ $key ] = true;
				continue;
			}

			// add it.
			$title            = html_entity_decode( get_the_title( $post ), ENT_QUOTES, 'UTF-8' );
			$contents[ $key ] = array(
				'title'   => '' !== $title ? $title : '#' . $post->ID,
				'type'    => (string) $type->labels->singular_name,
				'builder' => $builder ? $builder->get_label() : '',
				'url'     => $builder ? $builder->get_edit_url( $post ) : (string) get_edit_post_link( $post->ID, 'raw' ),
			);
		}

		// return the result.
		return array(
			'contents' => array_values( $contents ),
			'hidden'   => count( $hidden ),
		);
	}

	/**
	 * Return the label for an option.
	 *
	 * @param string $option The name of the option.
	 *
	 * @return string
	 */
	private function get_option_label( string $option ): string {
		if ( str_starts_with( $option, 'widget_' ) ) {
			return __( 'Widgets', 'external-files-in-media-library' );
		}
		return str_starts_with( $option, 'theme_mods_' ) ? __( 'Settings of your theme', 'external-files-in-media-library' ) : __( 'Global settings of the page builder', 'external-files-in-media-library' );
	}

	/**
	 * Return the state of the search for the backend.
	 *
	 * @return array<string,mixed>
	 */
	public function get_scan_state(): array {
		$progress = Content_Scan::get_instance()->get_progress();
		return array(
			'running'  => 'running' === $progress['status'],
			'total'    => $progress['total'],
			'done'     => $progress['done'],
			'finished' => $progress['finished'] > 0 ? (string) wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $progress['finished'] ) : '',
		);
	}

	/**
	 * Register the endpoints.
	 *
	 * @return void
	 */
	public function register_endpoints(): void {
		$permission_callback = array( $this, 'is_allowed' );
		$list                = array(
			'type'    => 'array',
			'items'   => array( 'type' => 'string' ),
			'default' => array(),
		);

		// the list of files.
		register_rest_route(
			'efml/v1',
			'/content-files/',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_files_via_rest' ),
				'permission_callback' => $permission_callback,
				'args'                => array(
					'cases'      => $list,
					'statuses'   => $list,
					'builders'   => $list,
					'post_types' => $list,
					'search'     => array(
						'type'    => 'string',
						'default' => '',
					),
					'orderby'    => array(
						'type'    => 'string',
						'default' => 'id',
					),
					'order'      => array(
						'type'    => 'string',
						'enum'    => array( 'asc', 'desc' ),
						'default' => 'asc',
					),
					'page'       => array(
						'type'    => 'integer',
						'minimum' => 1,
						'default' => 1,
					),
					'per_page'   => array(
						'type'    => 'integer',
						'minimum' => 1,
						'maximum' => 100,
						'default' => 20,
					),
				),
			)
		);

		// the actions for a file.
		register_rest_route(
			'efml/v1',
			'/content-files/(?P<id>\d+)',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'run_action_via_rest' ),
				'permission_callback' => $permission_callback,
				'args'                => array(
					'action' => array(
						'type'     => 'string',
						'enum'     => array_keys( $this->get_action_labels() ),
						'required' => true,
					),
				),
			)
		);

		// the search.
		register_rest_route(
			'efml/v1',
			'/content-scan/',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => fn() => new WP_REST_Response( $this->get_scan_state() ),
					'permission_callback' => $permission_callback,
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'scan_via_rest' ),
					'permission_callback' => $permission_callback,
					'args'                => array(
						'start' => array(
							'type'    => 'boolean',
							'default' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * Return files via the REST API.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response
	 */
	public function get_files_via_rest( WP_REST_Request $request ): WP_REST_Response {
		// @phpstan-ignore missingType.generics
		$result         = $this->get_files( $request->get_params() );
		$result['scan'] = $this->get_scan_state();
		return new WP_REST_Response( $result );
	}

	/**
	 * Run an action via the REST API.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function run_action_via_rest( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		// @phpstan-ignore missingType.generics
		$result = $this->run_action( absint( $request->get_param( 'id' ) ), Helper::get_as_string( $request->get_param( 'action' ) ) );
		return is_wp_error( $result ) ? $result : new WP_REST_Response( array( 'success' => true ) );
	}

	/**
	 * Start the search via the REST API or work on it: the open page continues it, so it does not depend on the schedule.
	 *
	 * @param WP_REST_Request $request The request.
	 *
	 * @return WP_REST_Response
	 */
	public function scan_via_rest( WP_REST_Request $request ): WP_REST_Response {
		// @phpstan-ignore missingType.generics
		if ( $request->get_param( 'start' ) ) {
			Content_Scan::get_instance()->start();
		}
		if ( Content_Scan::get_instance()->is_running() ) {
			Content_Scan::get_instance()->process( min( microtime( true ) + 5, Import_Runs::get_instance()->get_deadline() ) );
		}
		return new WP_REST_Response( $this->get_scan_state() );
	}

	/**
	 * Return the text about files, which are loaded from other servers.
	 *
	 * @param int $count The number of files.
	 *
	 * @return string
	 */
	private function get_open_text( int $count ): string {
		/* translators: %1$d will be replaced by a number. */
		return sprintf( _n( '%1$d file in your contents is loaded directly from another server.', '%1$d files in your contents are loaded directly from other servers.', $count, 'external-files-in-media-library' ), $count );
	}

	/**
	 * Add the hint in the dashboard.
	 *
	 * @param array<int,array{text:string,url:string,label:string}> $problems The list of hints.
	 *
	 * @return array<int,array{text:string,url:string,label:string}>
	 */
	public function add_dashboard_problem( array $problems ): array {
		// bail if the user could not solve it or if nothing has been searched yet.
		if ( ! Content_DataView::get_instance()->is_available() || ! Content_Scan::get_instance()->has_result() ) {
			return $problems;
		}

		// add the hint.
		$count = Content_Index::get_instance()->get_open_count();
		if ( $count > 0 ) {
			$problems[] = array(
				'text'  => $this->get_open_text( $count ),
				'url'   => Content_DataView::get_instance()->get_url(),
				'label' => __( 'Show files', 'external-files-in-media-library' ),
			);
		}
		return $problems;
	}

	/**
	 * Add the check to the Site Health.
	 *
	 * @param array<int,array<string,mixed>> $endpoints The checks.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function add_site_health_endpoint( array $endpoints ): array {
		// bail if the overview is not usable in this version of WordPress. The capability is checked with the result.
		if ( ! Content_DataView::get_instance()->is_usable() ) {
			return $endpoints;
		}
		$endpoints[] = array(
			'label'     => __( 'External Files in Media Library: files in contents', 'external-files-in-media-library' ),
			'namespace' => 'efml/v1',
			'route'     => '/content-files-health/',
			'callback'  => array( $this, 'check_health' ),
		);
		return $endpoints;
	}

	/**
	 * Return the result for the Site Health.
	 *
	 * @return array<string,mixed>
	 */
	public function check_health(): array {
		$link   = $this->is_allowed() ? '<p><a href="' . esc_url( Content_DataView::get_instance()->get_url() ) . '">%s</a></p>' : '';
		$text   = '<p>' . __( 'Files, which are embedded by their URL from another server, are loaded directly from there by the browsers of your visitors. This transfers e.g. their IP address. If such a file is removed there, it is missing in your content.', 'external-files-in-media-library' ) . '</p>';
		$result = array(
			'label'       => __( 'No undecided files from other servers in your contents', 'external-files-in-media-library' ),
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'External Files in Media Library', 'external-files-in-media-library' ),
				'color' => 'gray',
			),
			'description' => $text,
			'actions'     => '' !== $link ? sprintf( $link, esc_html__( 'Show files in contents', 'external-files-in-media-library' ) ) : '',
			'test'        => 'efml_test_content_files',
		);

		// recommend the first search.
		if ( ! Content_Scan::get_instance()->has_result() ) {
			$result['label']        = __( 'Your contents have not been checked for files from other servers', 'external-files-in-media-library' );
			$result['status']       = 'recommended';
			$result['description'] .= '<p>' . __( 'Start the search to find them. It only reads your contents and does not change anything.', 'external-files-in-media-library' ) . '</p>';
			$result['actions']      = '' !== $link ? sprintf( $link, esc_html__( 'Find files in contents', 'external-files-in-media-library' ) ) : '';
			return $result;
		}

		// show the open files.
		$count = Content_Index::get_instance()->get_open_count();
		if ( $count > 0 ) {
			$result['label']        = $this->get_open_text( $count );
			$result['status']       = 'recommended';
			$result['description'] .= '<p>' . __( 'Add them to your media library to deliver them via your own website, or ignore them if this is intended.', 'external-files-in-media-library' ) . '</p>';
		}
		return $result;
	}

	/**
	 * Show in the details of a file, in which contents it is used.
	 *
	 * @param File $external_file_obj The file.
	 *
	 * @return void
	 */
	public function show_file_info( File $external_file_obj ): void {
		// bail if nothing has been searched yet.
		if ( ! $this->is_allowed() || ! Content_Index::get_instance()->is_installed() ) {
			return;
		}

		// get the contents.
		$files = Content_Index::get_instance()->get_ids_of_attachment( $external_file_obj->get_id() );
		$usage = array_merge( array(), ...array_values( Content_Index::get_instance()->get_usage( $files ) ) );
		if ( empty( $usage ) ) {
			return;
		}
		$used_in = $this->get_used_in( $usage );

		// collect the links.
		$list = array();
		foreach ( array_slice( $used_in['contents'], 0, 10 ) as $content ) {
			$list[] = '' !== $content['url'] ? '<a href="' . esc_url( $content['url'] ) . '">' . esc_html( $content['title'] ) . '</a>' : esc_html( $content['title'] );
		}
		$more = $used_in['hidden'] + max( 0, count( $used_in['contents'] ) - 10 );
		if ( $more > 0 ) {
			/* translators: %1$d will be replaced by a number. */
			$list[] = esc_html( sprintf( _n( '%1$d further content', '%1$d further contents', $more, 'external-files-in-media-library' ), $more ) );
		}

		?>
		<li>
			<span id="efml_used_in"><span class="dashicons dashicons-admin-links"></span> <?php echo esc_html__( 'Used in:', 'external-files-in-media-library' ) . ' ' . wp_kses_post( implode( ', ', $list ) ); ?></span>
			<?php
			if ( Content_Index::get_instance()->is_attachment_active( $external_file_obj->get_id() ) ) {
				?>
				<br><em><?php echo esc_html__( 'If you delete this file, these contents load it directly from the other server again.', 'external-files-in-media-library' ); ?></em>
				<?php
			}
			?>
		</li>
		<?php
	}

	/**
	 * Add a warning to the link to delete a file, which is used in contents instead of its original URL.
	 *
	 * @param array<string,string> $actions The actions.
	 * @param WP_Post              $post    The attachment.
	 *
	 * @return array<string,string>
	 */
	public function add_delete_warning( array $actions, WP_Post $post ): array {
		// bail if there is no such link or the file is not used.
		$name = isset( $actions['delete'] ) ? 'delete' : 'trash';
		if ( empty( $actions[ $name ] ) || ! Content_Index::get_instance()->is_attachment_active( $post->ID ) ) {
			return $actions;
		}

		// replace the question of WordPress.
		$question         = __( 'This file is used in your contents. If you delete it, they load it directly from the other server again. Do you really want to delete it?', 'external-files-in-media-library' );
		$link             = (string) preg_replace( '#\s(?:onclick|data-[a-z-]*confirm)=(["\']).*?\1#i', '', $actions[ $name ] );
		$actions[ $name ] = (string) preg_replace( '#<a\s#i', '<a onclick="return confirm( ' . esc_attr( str_replace( array( '\\', '$' ), array( '\\\\', '\$' ), (string) wp_json_encode( $question ) ) ) . ' );" ', $link, 1 );
		return $actions;
	}
}
