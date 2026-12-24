<?php
/**
 * File to show and change the rules, which define who could load external files.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Access_Rules;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use WP_Term;

/**
 * Object to show and change the rules, which define who could load external files: for external sources in their list and
 * for files in the media library (also for several files via bulk action).
 *
 * The rules itself are handled by Access_Rules.
 *
 * @since 6.3.0 Available since 6.3.0.
 */
class Access_Dialog {
	/**
	 * The name of the nonce.
	 */
	public const NONCE = 'efml-access';

	/**
	 * The name of the bulk action and of the parameter with the chosen files.
	 */
	private const BULK_ACTION = 'efml_access';

	/**
	 * The max. number of users to choose.
	 */
	private const MAX_USERS = 200;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Access_Dialog
	 */
	private static ?Access_Dialog $instance = null;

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
	 * @return Access_Dialog
	 */
	public static function get_instance(): Access_Dialog {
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
		// external sources.
		add_filter( 'manage_' . Taxonomy::get_instance()->get_name() . '_custom_column', array( $this, 'change_column' ), 110, 3 );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'change_actions' ), 210, 2 );

		// files.
		add_action( 'efml_show_file_info', array( $this, 'show_file_info' ), 5 );
		add_filter( 'efml_table_column_file_source_dialog', array( $this, 'add_to_file_info_dialog' ), 10, 2 );
		add_filter( 'efml_table_column_source_title', array( $this, 'add_mark' ), 100, 2 );
		add_filter( 'bulk_actions-upload', array( $this, 'add_bulk_action' ) );
		add_filter( 'handle_bulk_actions-upload', array( $this, 'handle_bulk_action' ), 10, 3 );
		add_action( 'admin_footer-upload.php', array( $this, 'show_dialog_for_bulk_action' ) );
		add_filter( 'removable_query_args', array( $this, 'add_removable_query_arg' ) );

		// the dialog.
		add_action( 'wp_ajax_efml_get_access_dialog', array( $this, 'get_dialog_via_ajax' ), 10, 0 );
		add_action( 'wp_ajax_efml_save_access', array( $this, 'save_via_ajax' ), 10, 0 );
	}

	/**
	 * Return the info about the access to the files of an external source as HTML code (empty, if it has no own rule).
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return string
	 */
	public function get_info_html( int $term_id ): string {
		$rule = Access_Rules::get_instance()->get_source_rule( $term_id );
		/* translators: %1$s will be replaced by a description, e.g. "Logged-in users". */
		return empty( $rule ) ? '' : ' <span class="efml-source-access">' . esc_html( sprintf( __( 'Access to files: %1$s', 'external-files-in-media-library' ), Access_Rules::get_instance()->get_description( $rule ) ) ) . '</span>';
	}

	/**
	 * Show the info about the access after the type of an external source.
	 *
	 * @param string $content     The content.
	 * @param string $column_name The name of the column.
	 * @param int    $term_id     The ID of the external source.
	 *
	 * @return string
	 */
	public function change_column( string $content, string $column_name, int $term_id ): string {
		return 'type' === $column_name ? $content . $this->get_info_html( $term_id ) : $content;
	}

	/**
	 * Return whether the actual user could set the rule of an external source.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	private function is_source_allowed( int $term_id ): bool {
		return Access_Rules::get_instance()->is_allowed() && Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term_id );
	}

	/**
	 * Return whether the actual user could set the rule of a file.
	 *
	 * @param int $attachment_id The attachment ID.
	 *
	 * @return bool
	 */
	private function is_file_allowed( int $attachment_id ): bool {
		return Access_Rules::get_instance()->is_allowed() && 'attachment' === get_post_type( $attachment_id ) && current_user_can( 'edit_post', $attachment_id ) && Files::get_instance()->get_file( $attachment_id )->is_valid();
	}

	/**
	 * Add the action to set the access to the files of an external source.
	 *
	 * @param array<string,string> $actions The actions.
	 * @param WP_Term              $term    The external source.
	 *
	 * @return array<string,string>
	 */
	public function change_actions( array $actions, WP_Term $term ): array {
		if ( $this->is_source_allowed( $term->term_id ) ) {
			$actions['access'] = '<a href="#" class="efml-access-link" data-term-id="' . absint( $term->term_id ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '">' . esc_html( $this->get_action_label() ) . '</a>';
		}
		return $actions;
	}

	/**
	 * Return the label of the action.
	 *
	 * @return string
	 */
	public function get_action_label(): string {
		return __( 'Access to files', 'external-files-in-media-library' );
	}

	/**
	 * Show who could load a file in its info box.
	 *
	 * @param File $external_file_obj The external file object.
	 *
	 * @return void
	 */
	public function show_file_info( File $external_file_obj ): void {
		$attachment_id = $external_file_obj->get_id();
		?>
		<li><span class="dashicons dashicons-<?php echo Access_Rules::get_instance()->is_restricted( $attachment_id ) ? 'lock' : 'unlock'; ?>"></span> <?php echo esc_html__( 'Access:', 'external-files-in-media-library' ) . ' ' . esc_html( Access_Rules::get_instance()->get_description_of_file( $attachment_id ) ); ?>
		<?php
		if ( $this->is_file_allowed( $attachment_id ) ) {
			?>
			<br><a href="#" class="efml-access-link" data-ids="<?php echo absint( $attachment_id ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce( self::NONCE ) ); ?>"><?php echo esc_html__( 'Change access', 'external-files-in-media-library' ); ?></a>
			<?php
		}
		?>
		</li>
		<?php
		foreach ( Access_Rules::get_instance()->get_warnings( $external_file_obj ) as $warning ) {
			echo '<li><span class="dashicons dashicons-warning"></span> ' . esc_html( $warning ) . '</li>';
		}
	}

	/**
	 * Show who could load a file in its info dialog.
	 *
	 * @param array<string,mixed> $dialog            The dialog.
	 * @param File                $external_file_obj The external file object.
	 *
	 * @return array<string,mixed>
	 */
	public function add_to_file_info_dialog( array $dialog, File $external_file_obj ): array {
		$dialog['texts'][] = '<p><strong>' . esc_html__( 'Access:', 'external-files-in-media-library' ) . '</strong> ' . esc_html( Access_Rules::get_instance()->get_description_of_file( $external_file_obj->get_id() ) ) . '</p>';
		foreach ( Access_Rules::get_instance()->get_warnings( $external_file_obj ) as $warning ) {
			$dialog['texts'][] = '<p><span class="dashicons dashicons-warning"></span> ' . esc_html( $warning ) . '</p>';
		}
		return $dialog;
	}

	/**
	 * Mark files, which not everyone could load, in the list of the media library.
	 *
	 * @param string $title         The HTML code of the title.
	 * @param int    $attachment_id The attachment ID.
	 *
	 * @return string
	 */
	public function add_mark( string $title, int $attachment_id ): string {
		// bail if everyone could load it.
		if ( ! Access_Rules::get_instance()->is_restricted( $attachment_id ) ) {
			return $title;
		}

		// add the mark.
		return $title . '<span class="dashicons dashicons-lock" title="' . esc_attr( __( 'Access:', 'external-files-in-media-library' ) . ' ' . Access_Rules::get_instance()->get_description_of_file( $attachment_id ) ) . '"></span>';
	}

	/**
	 * Add the bulk action.
	 *
	 * @param array<string,string> $actions The bulk actions.
	 *
	 * @return array<string,string>
	 */
	public function add_bulk_action( array $actions ): array {
		if ( Access_Rules::get_instance()->is_allowed() ) {
			$actions[ self::BULK_ACTION ] = __( 'Set access to external files', 'external-files-in-media-library' );
		}
		return $actions;
	}

	/**
	 * Add the chosen files to the URL, so the dialog for them is shown after the redirect.
	 *
	 * @param string            $sendback The URL to redirect to.
	 * @param string            $doaction The used action.
	 * @param array<int,string> $items    The chosen files.
	 *
	 * @return string
	 */
	public function handle_bulk_action( string $sendback, string $doaction, array $items ): string {
		return self::BULK_ACTION === $doaction ? add_query_arg( self::BULK_ACTION, implode( ',', array_map( 'absint', $items ) ), $sendback ) : $sendback;
	}

	/**
	 * Remove the chosen files from the URL in the browser, so the dialog is not shown again after a reload.
	 *
	 * @param array<int,string> $args The parameters.
	 *
	 * @return array<int,string>
	 */
	public function add_removable_query_arg( array $args ): array {
		$args[] = self::BULK_ACTION;
		return $args;
	}

	/**
	 * Load the dialog for the files, which have been chosen via bulk action.
	 *
	 * @return void
	 */
	public function show_dialog_for_bulk_action(): void {
		// get the chosen files. The nonce is checked, if the dialog is loaded.
		$ids = isset( $_GET[ self::BULK_ACTION ] ) && is_string( $_GET[ self::BULK_ACTION ] ) ? wp_parse_id_list( sanitize_text_field( wp_unslash( $_GET[ self::BULK_ACTION ] ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		// bail if no files are chosen or if this is not allowed.
		if ( empty( $ids ) || ! Access_Rules::get_instance()->is_allowed() ) {
			return;
		}

		// add a hidden link, which is used by our script.
		echo '<a href="#" class="efml-access-link efml-access-autoload" hidden data-ids="' . esc_attr( implode( ',', $ids ) ) . '" data-nonce="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '"></a>';
	}

	/**
	 * Return a dialog with a simple message.
	 *
	 * @param string $title  The title.
	 * @param string $text   The text.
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
	 * Return the external source or the files from the request. Sends an error, if the user is not allowed to change them.
	 *
	 * @return array{term: ?WP_Term, ids: array<int,int>}
	 */
	private function get_requested_objects(): array {
		// check nonce.
		check_ajax_referer( self::NONCE, 'nonce' );

		// get the external source.
		$term = ! empty( $_POST['term_id'] ) ? get_term( absint( $_POST['term_id'] ), Taxonomy::get_instance()->get_name() ) : null;
		if ( $term instanceof WP_Term && $this->is_source_allowed( $term->term_id ) ) {
			return array(
				'term' => $term,
				'ids'  => array(),
			);
		}

		// get the files.
		$ids = isset( $_POST['ids'] ) && is_string( $_POST['ids'] ) ? wp_parse_id_list( sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) : array();
		$ids = array_values( array_filter( $ids, array( $this, 'is_file_allowed' ) ) );
		if ( ! empty( $ids ) ) {
			return array(
				'term' => null,
				'ids'  => $ids,
			);
		}

		// send an error.
		wp_send_json( array( 'detail' => $this->get_message( __( 'Error', 'external-files-in-media-library' ), __( 'You are not allowed to change the access or no external file has been chosen.', 'external-files-in-media-library' ) ) ) );
	}

	/**
	 * Return the dialog via AJAX.
	 *
	 * @return void
	 */
	public function get_dialog_via_ajax(): void {
		$objects = $this->get_requested_objects();
		wp_send_json( array( 'detail' => $this->get_dialog( $objects['term'], $objects['ids'] ) ) );
	}

	/**
	 * Return the dialog to change the access.
	 *
	 * @param ?WP_Term       $term The external source or null for files.
	 * @param array<int,int> $ids  The attachment IDs.
	 *
	 * @return array<string,mixed>
	 */
	public function get_dialog( ?WP_Term $term, array $ids ): array {
		$rules_obj = Access_Rules::get_instance();
		$texts     = array();

		// get the actual rule and the default.
		if ( $term instanceof WP_Term ) {
			/* translators: %1$s will be replaced by the name of an external source. */
			$title   = sprintf( __( 'Access to files of %1$s', 'external-files-in-media-library' ), $term->name );
			$rule    = $rules_obj->get_source_rule( $term->term_id );
			$default = $rules_obj->get_description( $rules_obj->get_global_rule() );
			$texts[] = '<p>' . esc_html__( 'Choose who can load the files of this external source via your website. Files with their own setting keep it. This does not change who can use the external source in the backend.', 'external-files-in-media-library' ) . '</p>';
		} else {
			// get the rules of all files.
			$rules = array_unique( array_map( array( $rules_obj, 'get_file_rule' ), $ids ), SORT_REGULAR );
			$rule  = 1 === count( $rules ) ? reset( $rules ) : null;
			/* translators: %1$d will be replaced by a number. */
			$title   = 1 === count( $ids ) ? sprintf( __( 'Access to %1$s', 'external-files-in-media-library' ), get_the_title( $ids[0] ) ) : sprintf( _n( 'Access to %1$d file', 'Access to %1$d files', count( $ids ), 'external-files-in-media-library' ), count( $ids ) );
			$default = 1 === count( $ids ) ? $rules_obj->get_description_of_file( $ids[0], true ) : '';
			$texts[] = '<p>' . ( 1 === count( $ids ) ? esc_html__( 'Choose who can load this file via your website.', 'external-files-in-media-library' ) : esc_html__( 'Choose who can load these files via your website.', 'external-files-in-media-library' ) ) . '</p>';
			if ( is_null( $rule ) ) {
				$texts[] = '<p>' . esc_html__( 'The files have different settings. Your choice will replace all of them.', 'external-files-in-media-library' ) . '</p>';
			}
		}

		// create the list of modes.
		$modes = array( 'default' => '' !== $default ? __( 'Use default', 'external-files-in-media-library' ) . ': ' . $default : __( 'Use default', 'external-files-in-media-library' ) ) + $rules_obj->get_modes();
		$mode  = is_null( $rule ) ? '' : ( $rule['mode'] ?? 'default' );
		$html  = '';
		foreach ( $modes as $name => $label ) {
			$html .= '<label><input type="radio" name="mode" value="' . esc_attr( $name ) . '"' . checked( $name, $mode, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		$texts[] = '<fieldset class="efml-access-modes"><legend class="screen-reader-text">' . esc_html__( 'Access', 'external-files-in-media-library' ) . '</legend>' . $html . '</fieldset>';

		// create the list of roles.
		$html = '';
		foreach ( $rules_obj->get_available_roles() as $name => $label ) {
			$html .= '<label><input type="checkbox" name="roles[]" value="' . esc_attr( $name ) . '"' . checked( in_array( $name, $rule['roles'] ?? array(), true ), true, false ) . '> ' . esc_html( $label ) . '</label>';
		}
		$texts[] = '<fieldset class="efml-access-selection"><legend>' . esc_html__( 'Roles', 'external-files-in-media-library' ) . '</legend>' . $html . '</fieldset>';

		// create the list of users.
		$texts[] = '<fieldset class="efml-access-selection"><legend>' . esc_html__( 'Users', 'external-files-in-media-library' ) . '</legend>' . $this->get_users_html( $rule['users'] ?? array() ) . '</fieldset>';

		// add the hints.
		$texts[] = '<p>' . esc_html__( 'Administrators and users, who are allowed to edit a file, can always load it. All others get the message that the file was not found.', 'external-files-in-media-library' ) . '</p>';
		foreach ( 1 === count( $ids ) ? $rules_obj->get_warnings( Files::get_instance()->get_file( $ids[0] ) ) : array() as $warning ) {
			$texts[] = '<p><span class="dashicons dashicons-warning"></span> ' . esc_html( $warning ) . '</p>';
		}

		// add the hidden fields.
		$texts[] = '<input type="hidden" name="term_id" value="' . absint( $term->term_id ?? 0 ) . '"><input type="hidden" name="ids" value="' . esc_attr( implode( ',', $ids ) ) . '"><input type="hidden" name="nonce" value="' . esc_attr( wp_create_nonce( self::NONCE ) ) . '">';

		// return the dialog.
		return array(
			'className' => 'efml efml-access',
			'title'     => $title,
			'texts'     => $texts,
			'buttons'   => array(
				array(
					'action'  => 'efml_save_access();',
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
	 * Return the list of users to choose: first the chosen ones, then all others.
	 *
	 * @param array<int,int> $chosen_users The IDs of the chosen users.
	 *
	 * @return string
	 */
	private function get_users_html( array $chosen_users ): string {
		// get the users.
		$users  = ! empty( $chosen_users ) ? get_users( array( 'include' => $chosen_users ) ) : array();
		$others = get_users(
			array(
				'exclude'      => $chosen_users,
				'role__not_in' => array( 'administrator' ),
				'number'       => self::MAX_USERS + 1,
				'orderby'      => 'display_name',
			)
		);

		// create the list.
		$html = '';
		foreach ( array_merge( $users, array_slice( $others, 0, self::MAX_USERS ) ) as $user ) {
			$html .= '<label><input type="checkbox" name="users[]" value="' . absint( $user->ID ) . '"' . checked( in_array( absint( $user->ID ), $chosen_users, true ), true, false ) . '> ' . esc_html( $user->display_name . ' (' . $user->user_login . ')' ) . '</label>';
		}

		// add a hint, if there are more or no users.
		if ( count( $others ) > self::MAX_USERS ) {
			/* translators: %1$d will be replaced by a number. */
			$html .= '<p>' . esc_html( sprintf( __( 'Only the first %1$d users are listed. Use a role for more users.', 'external-files-in-media-library' ), self::MAX_USERS ) ) . '</p>';
		}
		return '' !== $html ? $html : '<p>' . esc_html__( 'There are no other users.', 'external-files-in-media-library' ) . '</p>';
	}

	/**
	 * Save the access via AJAX.
	 *
	 * @return void
	 */
	public function save_via_ajax(): void {
		$objects   = $this->get_requested_objects();
		$rules_obj = Access_Rules::get_instance();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in get_requested_objects().
		$mode  = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : '';
		$roles = isset( $_POST['roles'] ) && is_array( $_POST['roles'] ) ? array_map( 'sanitize_text_field', wp_unslash( $_POST['roles'] ) ) : array();
		$users = isset( $_POST['users'] ) && is_array( $_POST['users'] ) ? array_map( 'absint', wp_unslash( $_POST['users'] ) ) : array();
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		// bail if nothing or an unknown mode has been chosen: do not change the access then.
		if ( 'default' !== $mode && ! array_key_exists( $mode, $rules_obj->get_modes() ) ) {
			wp_send_json( array( 'detail' => $this->get_message( __( 'Error', 'external-files-in-media-library' ), __( 'Please choose who can load the files.', 'external-files-in-media-library' ) ) ) );
		}
		if ( Access_Rules::MODE_SELECTED === $mode && empty( $roles ) && empty( $users ) ) {
			wp_send_json( array( 'detail' => $this->get_message( __( 'Error', 'external-files-in-media-library' ), __( 'Please choose at least one role or user.', 'external-files-in-media-library' ) ) ) );
		}

		// save the rule of the external source.
		if ( $objects['term'] instanceof WP_Term ) {
			$rules_obj->set_source_rule( $objects['term']->term_id, $mode, $roles, $users );
			$rule = $rules_obj->get_source_rule( $objects['term']->term_id );
			$text = $rules_obj->get_description( ! empty( $rule ) ? $rule : $rules_obj->get_global_rule() );
		}

		// save the rule of the files.
		foreach ( $objects['ids'] as $attachment_id ) {
			$rules_obj->set_file_rule( $attachment_id, $mode, $roles, $users );
			$text = 1 === count( $objects['ids'] ) || 'default' !== $mode ? $rules_obj->get_description_of_file( $attachment_id ) : $rules_obj->get_description( array() );
		}

		// return the result.
		wp_send_json( array( 'detail' => $this->get_message( __( 'The access has been saved', 'external-files-in-media-library' ), $text ?? '', 'location.reload();' ) ) );
	}
}
