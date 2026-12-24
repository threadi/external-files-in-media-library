<?php
/**
 * File to share external sources with other users.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Protocols;
use ExternalFilesInMediaLibrary\ExternalFiles\Results;
use ExternalFilesInMediaLibrary\ExternalFiles\Results\Url_Result;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_Term;
use WP_User;

/**
 * Object to share external sources with other users.
 *
 * An external source could be shared with roles and single users by administrators. These users could open it and
 * import files from it. Everything else (e.g. change, synchronize, export or delete) is reserved for its owner and
 * administrators: these actions check Directory_Listing::is_source_allowed_for_current_user(), which does not know
 * the sharing. Only the places, where an external source is just used, check is_source_usable_for_current_user().
 *
 * @since 6.3.0 Available since 6.3.0.
 */
class Source_Sharing {
	/**
	 * The name of the term meta with the roles (one entry per role).
	 */
	public const ROLE_META = 'efml_shared_role';

	/**
	 * The name of the term meta with the users (one entry per user ID).
	 */
	public const USER_META = 'efml_shared_user';

	/**
	 * The max. number of users to choose.
	 */
	private const MAX_USERS = 200;

	/**
	 * The ID of the external source of another user, which is used in this request.
	 *
	 * @var int
	 */
	private int $used_term_id = 0;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Source_Sharing
	 */
	private static ?Source_Sharing $instance = null;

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
	 * @return Source_Sharing
	 */
	public static function get_instance(): Source_Sharing {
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
		// protect external sources of other users.
		add_filter( 'map_meta_cap', array( $this, 'protect_sources_of_others' ), 10, 4 );
		add_action( 'load-edit-tags.php', array( $this, 'prevent_bulk_deletion_of_sources_of_others' ) );

		// show the sharing in the list of external sources.
		add_filter( 'manage_' . Taxonomy::get_instance()->get_name() . '_custom_column', array( $this, 'change_column' ), 100, 3 );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'change_actions' ), 200, 2 );

		// change the sharing.
		add_action( 'wp_ajax_efml_get_sharing_dialog', array( $this, 'get_dialog_via_ajax' ), 10, 0 );
		add_action( 'wp_ajax_efml_save_sharing', array( $this, 'save_via_ajax' ), 10, 0 );

		// cleanup.
		add_action( 'deleted_user', array( $this, 'delete_user' ) );
	}

	/**
	 * Return whether the actual user could share external sources: only administrators.
	 *
	 * @return bool
	 */
	public function is_sharing_allowed(): bool {
		return Helper::has_current_user_role( 'administrator' ) || is_super_admin();
	}

	/**
	 * Return the roles an external source is shared with.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array<int,string>
	 */
	public function get_roles( int $term_id ): array {
		$roles = get_term_meta( $term_id, self::ROLE_META, false );
		return is_array( $roles ) ? array_values( array_filter( $roles, 'is_string' ) ) : array();
	}

	/**
	 * Return the IDs of the users an external source is shared with.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array<int,int>
	 */
	public function get_user_ids( int $term_id ): array {
		$user_ids = get_term_meta( $term_id, self::USER_META, false );
		return is_array( $user_ids ) ? array_values( array_filter( array_map( 'absint', $user_ids ) ) ) : array();
	}

	/**
	 * Return whether an external source is shared with the actual user.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_shared_with_current_user( int $term_id ): bool {
		$user = wp_get_current_user();

		// bail if no user is logged in or this is not an external source.
		if ( 0 === $user->ID || $term_id <= 0 || ! get_term( $term_id, Taxonomy::get_instance()->get_name() ) instanceof WP_Term ) {
			return false;
		}

		// return whether the user or one of its roles is chosen.
		return in_array( $user->ID, $this->get_user_ids( $term_id ), true ) || array() !== array_intersect( $user->roles, $this->get_roles( $term_id ) );
	}

	/**
	 * Return whether the actual user could use an external source to open it and to import files from it.
	 *
	 * This does not allow to change or to delete it, see Directory_Listing::is_source_allowed_for_current_user().
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_source_usable_for_current_user( int $term_id ): bool {
		// the owner and administrators could always use it.
		if ( Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			return true;
		}

		// others only, if it is shared with them and they are allowed to use its service.
		return $this->is_shared_with_current_user( $term_id ) && Directory_Listing::get_instance()->is_service_of_source_allowed_for_current_user( $term_id );
	}

	/**
	 * Return whether the actual user is the owner of an external source or an administrator.
	 *
	 * Only they get full access to its credentials. This is not the case for users, who only use it, because it is
	 * shared with them or because all external sources are shown to all users.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_owner( int $term_id ): bool {
		// administrators are allowed to do everything.
		if ( $this->is_sharing_allowed() ) {
			return true;
		}

		// return whether the actual user has saved it.
		$user_ids = get_term_meta( $term_id, 'user_id', false );
		return is_array( $user_ids ) && get_current_user_id() > 0 && in_array( get_current_user_id(), array_map( 'absint', $user_ids ), true );
	}

	/**
	 * Remove the action to save an external source from the directory listing, if the actual user is not its owner.
	 *
	 * @param array<string,mixed> $config The configuration of the directory listing.
	 * @param int                 $term_id The ID of the external source.
	 *
	 * @return array<string,mixed>
	 */
	public function remove_save_action( array $config, int $term_id ): array {
		// bail if there are no actions or if the user has full access to it.
		if ( empty( $config['global_actions'] ) || ! is_array( $config['global_actions'] ) || $this->is_owner( $term_id ) ) {
			return $config;
		}

		// keep all other actions.
		$config['global_actions'] = array_values(
			array_filter(
				$config['global_actions'],
				static function ( $action ): bool {
					return ! is_array( $action ) || ! str_starts_with( (string) ( $action['action'] ?? '' ), 'efml_save_as_directory' );
				}
			)
		);

		// return the resulting configuration.
		return $config;
	}

	/**
	 * Remember the external source, which is used in this request.
	 *
	 * @param int $term_id The ID of the external source (0 to reset it).
	 *
	 * @return void
	 */
	public function set_used_term_id( int $term_id ): void {
		$this->used_term_id = $term_id;
	}

	/**
	 * Return the ID of the external source, which is used in this request, if it is shared with the actual user.
	 *
	 * Some services use a connection for each user. For a shared external source they need the connection of its owner.
	 *
	 * @return int
	 */
	public function get_used_shared_term_id(): int {
		$term_id = $this->used_term_id;

		// get it from the request to open an external source.
		if ( 0 === $term_id && is_admin() && isset( $_GET['page'], $_GET['term'] ) && 'efml_local_directories' === $_GET['page'] ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$term_id = absint( $_GET['term'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		}

		// bail if none is used or if it is not only shared with the user.
		if ( 0 === $term_id || $this->is_owner( $term_id ) || ! $this->is_source_usable_for_current_user( $term_id ) ) {
			return 0;
		}

		// return the ID.
		return $term_id;
	}

	/**
	 * Remove all URLs, for which the actual user must not use the credentials of an external source.
	 *
	 * The credentials of external sources of other users could only be used for files of these sources. Otherwise, they
	 * could be sent to any other server.
	 *
	 * @param array<int|string,mixed> $urls The URLs.
	 * @param int                     $term_id The ID of the external source.
	 *
	 * @return array<int|string,mixed>
	 */
	public function filter_urls( array $urls, int $term_id ): array {
		// bail if the user has full access to it.
		if ( $this->is_owner( $term_id ) ) {
			return $urls;
		}

		foreach ( $urls as $index => $url ) {
			// bail if the URL is empty or allowed.
			if ( empty( $url ) || ! is_string( $url ) || $this->is_url_of_source( str_replace( '&amp;', '&', $url ), $term_id ) ) {
				continue;
			}

			// log this event.
			$text = __( 'The URL does not belong to the external source of another user, which should be used for it. It has not been imported.', 'external-files-in-media-library' );
			Log::get_instance()->create( $text, esc_url_raw( $url ), 'error' );

			// show it in the result of the import.
			$error_obj = new Url_Result();
			$error_obj->set_result_text( $text );
			$error_obj->set_url( $url );
			$error_obj->set_error( true );
			Results::get_instance()->add( $error_obj );

			// remove the URL.
			unset( $urls[ $index ] );
		}

		// return the resulting list.
		return $urls;
	}

	/**
	 * Return whether a URL belongs to an external source.
	 *
	 * @param string $url The URL.
	 * @param int    $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_url_of_source( string $url, int $term_id ): bool {
		$type      = (string) get_term_meta( $term_id, 'type', true );
		$directory = (string) get_term_meta( $term_id, 'path', true );
		$result    = $this->check_url_of_source( $url, $directory, $type, $term_id );

		/**
		 * Filter whether a URL belongs to an external source of another user, so its credentials could be used for it.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param bool   $result True if it belongs to the external source.
		 * @param string $url The URL.
		 * @param int    $term_id The ID of the external source.
		 */
		return apply_filters( 'efml_url_of_shared_source', $result, $url, $term_id );
	}

	/**
	 * Check whether a URL belongs to an external source.
	 *
	 * @param string $url The URL.
	 * @param string $directory The directory of the external source.
	 * @param string $type The name of its service.
	 * @param int    $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	private function check_url_of_source( string $url, string $directory, string $type, int $term_id ): bool {
		// bail if the URL tries to leave the directory or could be read in different ways.
		$decoded_url = rawurldecode( $url );
		if ( '' === $directory || 1 === preg_match( '#\\\\|[\x00-\x1f]|(^|/)\.\.(/|$)#', $decoded_url ) ) {
			return false;
		}

		// get the parts of both.
		$url_parts       = wp_parse_url( $url );
		$directory_parts = wp_parse_url( $directory );
		$has_host        = is_array( $directory_parts ) && ! empty( $directory_parts['scheme'] ) && ! empty( $directory_parts['host'] );

		// bail if the URL contains its own access data.
		if ( ! is_array( $url_parts ) || isset( $url_parts['user'] ) || isset( $url_parts['pass'] ) ) {
			return false;
		}

		// the URL is part of the directory of the external source. Compare also the not decoded host.
		$is_same_origin = $has_host && $this->get_origin( $url_parts ) === $this->get_origin( $directory_parts );
		if ( ( ! $has_host || $is_same_origin ) && ( untrailingslashit( $url ) === untrailingslashit( $directory ) || 0 === stripos( $decoded_url, trailingslashit( rawurldecode( $directory ) ) ) ) ) {
			return true;
		}

		// the REST API of another website returns URLs of files outside the directory, but on the same host.
		if ( 'rest' === $type && $is_same_origin ) {
			return true;
		}

		// get the credentials.
		$entry  = Taxonomy::get_instance()->get_entry( $term_id );
		$fields = isset( $entry['fields'] ) && is_array( $entry['fields'] ) ? $entry['fields'] : array();

		// login and password are sent to the server of the URL: do not allow any other URL.
		if ( ! empty( $fields['login']['value'] ) || ! empty( $fields['password']['value'] ) ) {
			return false;
		}

		// these protocols use paths, so each of their files must be in the directory. All other services do not send their
		// credentials to the server of the URL, but only to the API of their platform. Their files have other URLs than
		// their directory (e.g. the public URL of a bucket or the ID of a file).
		$paths        = array( 'dropbox', 'file', 'ftp', 'sftp', 'webdav' );
		$protocol_obj = in_array( $type, array_merge( $paths, array( 'local' ) ), true ) ? false : Protocols::get_instance()->get_protocol_object_for_url( $url, $fields, false );
		return $protocol_obj && ! in_array( $protocol_obj->get_name(), $paths, true );
	}

	/**
	 * Return the protocol, host and port from the parts of a URL.
	 *
	 * @param array<string,int|string> $parts The parts of the URL.
	 *
	 * @return string
	 */
	private function get_origin( array $parts ): string {
		return strtolower( ( $parts['scheme'] ?? '' ) . '://' . ( $parts['host'] ?? '' ) ) . ':' . ( $parts['port'] ?? '' );
	}

	/**
	 * Prevent that users change or delete external sources of other users, also if this is requested via WordPress itself.
	 *
	 * @param array<int,string> $caps The necessary primitive capabilities.
	 * @param string            $cap The requested capability.
	 * @param int               $user_id The user ID.
	 * @param array<int,mixed>  $args The arguments (the term ID).
	 *
	 * @return array<int,string>
	 */
	public function protect_sources_of_others( array $caps, string $cap, int $user_id, array $args ): array {
		// bail if this is not a capability for a single term of the actual user.
		if ( ! in_array( $cap, array( 'edit_term', 'delete_term' ), true ) || empty( $args[0] ) || ! is_numeric( $args[0] ) || get_current_user_id() !== $user_id ) {
			return $caps;
		}

		// bail if this is not an external source.
		$term = get_term( absint( $args[0] ) );
		if ( ! $term instanceof WP_Term || Taxonomy::get_instance()->get_name() !== $term->taxonomy ) {
			return $caps;
		}

		// deny it, if the external source belongs to another user.
		if ( ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term->term_id ) ) {
			$caps[] = 'do_not_allow';
		}

		// return the resulting capabilities.
		return $caps;
	}

	/**
	 * Prevent the deletion of external sources of other users via bulk action: WordPress does not check the capability
	 * for each term there.
	 *
	 * @return void
	 */
	public function prevent_bulk_deletion_of_sources_of_others(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- this only denies requests, WordPress checks the nonce.
		// bail if no terms are given or this is another taxonomy.
		if ( empty( $_REQUEST['delete_tags'] ) || ! isset( $_REQUEST['taxonomy'] ) || Taxonomy::get_instance()->get_name() !== sanitize_key( wp_unslash( $_REQUEST['taxonomy'] ) ) ) {
			return;
		}

		// check each external source.
		foreach ( array_map( 'absint', (array) wp_unslash( $_REQUEST['delete_tags'] ) ) as $term_id ) {
			// bail if it does not exist or if it could be deleted by this user.
			if ( ! get_term( $term_id, Taxonomy::get_instance()->get_name() ) instanceof WP_Term || Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
				continue;
			}

			// stop the request, before anything is deleted.
			wp_die(
				esc_html__( 'You are not allowed to delete external sources of other users.', 'external-files-in-media-library' ),
				esc_html__( 'The external source could not be deleted', 'external-files-in-media-library' ),
				array(
					'response'  => 403,
					'back_link' => true,
				)
			);
		}
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * Return the conditions to get the external sources of the actual user incl. those shared with them.
	 *
	 * @return array<int|string,mixed>
	 */
	public function get_meta_query(): array {
		$user  = wp_get_current_user();
		$query = array(
			'relation' => 'OR',
			array(
				'key'     => 'user_id',
				'value'   => $user->ID,
				'compare' => '=',
			),
			array(
				'key'     => self::USER_META,
				'value'   => $user->ID,
				'compare' => '=',
			),
		);
		if ( ! empty( $user->roles ) ) {
			$query[] = array(
				'key'     => self::ROLE_META,
				'value'   => array_values( $user->roles ),
				'compare' => 'IN',
			);
		}
		return $query;
	}

	/**
	 * Return the info about the sharing of an external source: with whom (for its owner) or by whom it is shared.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function get_info( int $term_id ): string {
		// show from whom the external source is.
		if ( ! $this->is_owner( $term_id ) ) {
			// bail if it is not shared with this user.
			if ( ! $this->is_shared_with_current_user( $term_id ) ) {
				return '';
			}

			// get the owner.
			$owner = get_user_by( 'id', absint( get_term_meta( $term_id, 'user_id', true ) ) );

			/* translators: %1$s will be replaced by the name of a user. */
			return $owner instanceof WP_User ? sprintf( __( 'Shared by %1$s', 'external-files-in-media-library' ), $owner->display_name ) : __( 'Shared', 'external-files-in-media-library' );
		}

		// collect the names of the roles and users.
		$names = array();
		foreach ( $this->get_roles( $term_id ) as $role ) {
			if ( isset( wp_roles()->role_names[ $role ] ) ) {
				$names[] = translate_user_role( wp_roles()->role_names[ $role ] );
			}
		}
		foreach ( $this->get_user_ids( $term_id ) as $user_id ) {
			$user = get_user_by( 'id', $user_id );
			if ( $user instanceof WP_User ) {
				$names[] = $user->display_name;
			}
		}

		// bail if it is not shared.
		if ( empty( $names ) ) {
			return '';
		}

		/* translators: %1$s will be replaced by a list of roles and users. */
		return sprintf( __( 'Shared with %1$s', 'external-files-in-media-library' ), implode( ', ', $names ) );
	}

	/**
	 * Return the info about the sharing as HTML code (empty, if the external source is not shared).
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function get_info_html( int $term_id ): string {
		$info = $this->get_info( $term_id );
		return '' === $info ? '' : ' <span class="efml-source-sharing">' . esc_html( $info ) . '</span>';
	}

	/**
	 * Show the info about the sharing after the type and remove options, which users could not use, if the external
	 * source is only shared with them.
	 *
	 * @param string $content The content.
	 * @param string $column_name The name of the column.
	 * @param int    $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function change_column( string $content, string $column_name, int $term_id ): string {
		// show the info.
		if ( 'type' === $column_name ) {
			return $content . $this->get_info_html( $term_id );
		}

		// bail if this column does not contain options or if the user could use them.
		if ( ! in_array( $column_name, array( 'synchronization', 'synced_files', 'efml_sync_hint', 'efml_export', 'efml_export_files', 'efml_export_hint' ), true ) || Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id ) ) {
			return $content;
		}

		// return nothing.
		return '';
	}

	/**
	 * Add the action to share an external source and remove all actions, which change an external source of another user.
	 *
	 * @param array<string,string> $actions The actions.
	 * @param WP_Term              $term The external source.
	 *
	 * @return array<string,string>
	 */
	public function change_actions( array $actions, WP_Term $term ): array {
		// only keep the actions to use it, if it is only shared with the user.
		if ( ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term->term_id ) ) {
			return array_intersect_key( $actions, array_flip( array( 'connect', 'platform' ) ) );
		}

		// add the action to share it.
		if ( $this->is_sharing_allowed() ) {
			$actions['share'] = '<a href="#" class="efml-share-source" data-term-id="' . absint( $term->term_id ) . '" data-nonce="' . esc_attr( wp_create_nonce( 'efml-sharing' ) ) . '">' . esc_html__( 'Share', 'external-files-in-media-library' ) . '</a>';
		}

		// return the resulting actions.
		return $actions;
	}

	/**
	 * Return the roles, which could be chosen (without administrators, as they could use every external source).
	 *
	 * @return array<string,string>
	 */
	private function get_available_roles(): array {
		$roles = wp_roles()->role_names;
		unset( $roles['administrator'] );
		return array_map( 'translate_user_role', $roles );
	}

	/**
	 * Return the hint for a role or a user, who could not use a shared external source because of a missing permission.
	 *
	 * @param bool   $could_use_plugin True if external files could be used.
	 * @param bool   $could_use_service True if the service could be used.
	 * @param string $service The title of the service.
	 *
	 * @return string
	 */
	private function get_permission_hint( bool $could_use_plugin, bool $could_use_service, string $service ): string {
		if ( ! $could_use_plugin ) {
			return ' <em>(' . esc_html__( 'permission to use external files is missing', 'external-files-in-media-library' ) . ')</em>';
		}
		if ( ! $could_use_service ) {
			/* translators: %1$s will be replaced by the name of a service, e.g. DropBox. */
			return ' <em>(' . esc_html( sprintf( __( 'permission for %1$s is missing', 'external-files-in-media-library' ), $service ) ) . ')</em>';
		}
		return '';
	}

	/**
	 * Return the external source from the request. Sends an error, if the user is not allowed to share it.
	 *
	 * @return WP_Term
	 */
	private function get_requested_term(): WP_Term {
		// check nonce.
		check_ajax_referer( 'efml-sharing', 'nonce' );

		// get the external source.
		$term = isset( $_POST['term_id'] ) ? get_term( absint( $_POST['term_id'] ), Taxonomy::get_instance()->get_name() ) : null;

		// bail if the user is not allowed to share it or if it does not exist.
		if ( ! $this->is_sharing_allowed() || ! $term instanceof WP_Term ) {
			wp_send_json( array( 'detail' => $this->get_message( __( 'Error', 'external-files-in-media-library' ), __( 'This external source could not be shared.', 'external-files-in-media-library' ) ) ) );
		}

		// return the external source.
		return $term;
	}

	/**
	 * Return a dialog with a simple message.
	 *
	 * @param string $title The title.
	 * @param string $text The text.
	 * @param string $action The action of the button.
	 *
	 * @return array<string,mixed>
	 */
	private function get_message( string $title, string $text, string $action = 'closeDialog();' ): array {
		return array(
			'className' => 'efml',
			'title'     => $title,
			'texts'     => array( '<p>' . esc_html( $text ) . '</p>' ),
			'buttons'   => array(
				array(
					'action'  => $action,
					'variant' => 'primary',
					'text'    => __( 'OK', 'external-files-in-media-library' ),
				),
			),
		);
	}

	/**
	 * Return the dialog to share an external source via AJAX.
	 *
	 * @return void
	 */
	public function get_dialog_via_ajax(): void {
		$term = $this->get_requested_term();
		wp_send_json( array( 'detail' => $this->get_dialog( $term ) ) );
	}

	/**
	 * Return the dialog to share an external source.
	 *
	 * @param WP_Term $term The external source.
	 *
	 * @return array<string,mixed>
	 */
	public function get_dialog( WP_Term $term ): array {
		// get the service and its capability.
		$type        = (string) get_term_meta( $term->term_id, 'type', true );
		$service_obj = Services::get_instance()->get_service_by_name( $type );
		$service     = $service_obj ? $service_obj->get_label() : $type;
		$capability  = 'efml_cap_' . $type;

		// create the list of roles.
		$chosen_roles = $this->get_roles( $term->term_id );
		$roles        = '';
		foreach ( $this->get_available_roles() as $name => $label ) {
			// bail if this role is not allowed to use external files (and not already chosen).
			$role = get_role( $name );
			if ( ! ( $role && $role->has_cap( EFML_CAP_NAME ) ) && ! in_array( $name, $chosen_roles, true ) ) {
				continue;
			}

			// add it.
			$roles .= '<label><input type="checkbox" name="roles[]" value="' . esc_attr( $name ) . '"' . checked( in_array( $name, $chosen_roles, true ), true, false ) . '> ' . esc_html( $label ) . $this->get_permission_hint( $role && $role->has_cap( EFML_CAP_NAME ), $role && $role->has_cap( $capability ), $service ) . '</label>';
		}

		if ( '' === $roles ) {
			$roles = '<p>' . esc_html__( 'There are no other roles, which are allowed to use external files.', 'external-files-in-media-library' ) . '</p>';
		}

		// get the users: first the chosen ones, then all others.
		$chosen_users = $this->get_user_ids( $term->term_id );
		$owner_id     = absint( get_term_meta( $term->term_id, 'user_id', true ) );
		$users_list   = array();
		if ( ! empty( $chosen_users ) ) {
			$users_list = get_users( array( 'include' => $chosen_users ) );
		}
		$others     = get_users(
			array(
				'exclude'      => array_merge( $chosen_users, array( $owner_id ) ),
				'role__not_in' => array( 'administrator' ),
				'capability'   => EFML_CAP_NAME,
				'number'       => self::MAX_USERS + 1,
				'orderby'      => 'display_name',
			)
		);
		$users_list = array_merge( $users_list, array_slice( $others, 0, self::MAX_USERS ) );

		// create the list of users.
		$users = '';
		foreach ( $users_list as $user ) {
			$users .= '<label><input type="checkbox" name="users[]" value="' . absint( $user->ID ) . '"' . checked( in_array( $user->ID, $chosen_users, true ), true, false ) . '> ' . esc_html( $user->display_name . ' (' . $user->user_login . ')' ) . $this->get_permission_hint( $user->has_cap( EFML_CAP_NAME ), $user->has_cap( $capability ), $service ) . '</label>';
		}
		if ( '' === $users ) {
			$users = '<p>' . esc_html__( 'There are no other users, who are allowed to use external files.', 'external-files-in-media-library' ) . '</p>';
		}
		if ( count( $others ) > self::MAX_USERS ) {
			/* translators: %1$d will be replaced by a number. */
			$users .= '<p>' . esc_html( sprintf( __( 'Only the first %1$d users are listed. Use a role to share it with more users.', 'external-files-in-media-library' ), self::MAX_USERS ) ) . '</p>';
		}

		// return the dialog.
		return array(
			'className' => 'efml efml-sharing',
			/* translators: %1$s will be replaced by the name of an external source. */
			'title'     => sprintf( __( 'Share %1$s', 'external-files-in-media-library' ), $term->name ),
			'texts'     => array(
				'<p>' . esc_html__( 'The chosen users can open this external source and import files from it. They cannot change or delete it and do not see its access data.', 'external-files-in-media-library' ) . '</p>',
				'<fieldset><legend>' . esc_html__( 'Roles', 'external-files-in-media-library' ) . '</legend>' . $roles . '</fieldset>',
				'<fieldset><legend>' . esc_html__( 'Users', 'external-files-in-media-library' ) . '</legend>' . $users . '</fieldset>',
				'<input type="hidden" name="term_id" value="' . absint( $term->term_id ) . '"><input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( 'efml-sharing' ) ) . '">',
			),
			'buttons'   => array(
				array(
					'action'  => 'efml_save_sharing();',
					'variant' => 'primary',
					'text'    => __( 'Save', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);
	}

	/**
	 * Save the sharing via AJAX.
	 *
	 * @return void
	 */
	public function save_via_ajax(): void {
		$term = $this->get_requested_term();

		// get the values. The nonce is checked in get_requested_term().
		$roles = isset( $_POST['roles'] ) && is_array( $_POST['roles'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['roles'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$users = isset( $_POST['users'] ) && is_array( $_POST['users'] ) ? array_map( 'absint', wp_unslash( $_POST['users'] ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing

		// save them.
		$this->share( $term->term_id, $roles, $users );

		// return the result.
		wp_send_json( array( 'detail' => $this->get_message( __( 'The sharing has been saved', 'external-files-in-media-library' ), '' !== $this->get_info( $term->term_id ) ? $this->get_info( $term->term_id ) : __( 'The external source is not shared with other users.', 'external-files-in-media-library' ), 'location.reload();' ) ) );
	}

	/**
	 * Share an external source with roles and users. Replaces the previous sharing. Does not check the permissions.
	 *
	 * @param int               $term_id The ID of the external source.
	 * @param array<int,string> $roles The names of the roles.
	 * @param array<int,int>    $user_ids The IDs of the users.
	 *
	 * @return void
	 */
	public function share( int $term_id, array $roles, array $user_ids ): void {
		// remove the previous sharing.
		delete_term_meta( $term_id, self::ROLE_META );
		delete_term_meta( $term_id, self::USER_META );

		// save the roles.
		foreach ( array_intersect( array_keys( $this->get_available_roles() ), $roles ) as $role ) {
			add_term_meta( $term_id, self::ROLE_META, $role );
		}

		// save the existing users.
		foreach ( array_unique( array_map( 'absint', $user_ids ) ) as $user_id ) {
			if ( get_user_by( 'id', $user_id ) instanceof WP_User ) {
				add_term_meta( $term_id, self::USER_META, $user_id );
			}
		}

		// log this event.
		$info = $this->get_info( $term_id );
		Log::get_instance()->create( __( 'The sharing of an external source has been changed.', 'external-files-in-media-library' ) . ' ' . esc_html( '' !== $info ? $info : __( 'The external source is not shared with other users.', 'external-files-in-media-library' ) ), (string) get_term_meta( $term_id, 'path', true ), 'info', 2 );
	}

	/**
	 * Remove a deleted user from the sharing of all external sources.
	 *
	 * @param int $user_id The ID of the user.
	 *
	 * @return void
	 */
	public function delete_user( int $user_id ): void {
		delete_metadata( 'term', 0, self::USER_META, $user_id, true );
	}
}
