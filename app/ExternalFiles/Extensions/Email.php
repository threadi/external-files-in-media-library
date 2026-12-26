<?php
/**
 * This file controls the option to set an own email address for the notifications of each external source.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\ExternalFiles\Extensions;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Extension_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\SynchronizationDialog;

/**
 * Handler for the email address of each external source. The emails are sent by the notifications of this plugin.
 */
class Email extends Extension_Base {
	/**
	 * The internal extension name.
	 *
	 * @var string
	 */
	protected string $name = 'email';

	/**
	 * The extension types.
	 *
	 * @var array<int,string>
	 */
	protected array $extension_types = array( 'import_dialog', 'sync_dialog' );

	/**
	 * Instance of actual object.
	 *
	 * @var Email|null
	 */
	private static ?Email $instance = null;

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
	 * @return Email
	 */
	public static function get_instance(): Email {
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
		// use our own hooks.
		add_filter( 'efml_sync_configure_form', array( $this, 'add_option_on_sync_config' ), 10, 2 );
		add_action( 'efml_sync_save_config', array( $this, 'save_sync_settings' ) );
		add_filter( 'efml_sync_validate_config', array( $this, 'validate_sync_config' ), 10, 3 );
	}

	/**
	 * Return the object title.
	 *
	 * @return string
	 */
	public function get_title(): string {
		return __( 'Email notification', 'external-files-in-media-library' );
	}

	/**
	 * Add a config on sync configuration form.
	 *
	 * @param string $form The HTML-code of the form.
	 * @param int    $term_id The term ID.
	 *
	 * @return string
	 */
	public function add_option_on_sync_config( string $form, int $term_id ): string {
		// bail if extension is disabled.
		if ( ! in_array( $this->get_name(), SynchronizationDialog::get_instance()->get_enabled_extensions(), true ) ) {
			return $form;
		}

		// get actual email.
		$email = get_term_meta( $term_id, 'email', true );

		// add the HTML-code.
		$form .= '<div><label for="email">' . __( 'Send notifications via email to:', 'external-files-in-media-library' ) . '</label><input type="email" id="email" name="email" value="' . esc_attr( $email ) . '" placeholder="info@example.com"></div>';

		// return the resulting html-code for the form.
		return $form;
	}

	/**
	 * Save the custom sync configuration for an external directory.
	 *
	 * @param array<string,string> $fields List of fields.
	 *
	 * @return void
	 */
	public function save_sync_settings( array $fields ): void {
		// bail if extension is disabled.
		if ( ! in_array( $this->get_name(), SynchronizationDialog::get_instance()->get_enabled_extensions(), true ) ) {
			return;
		}

		// get the term ID.
		$term_id = absint( $fields['term_id'] );

		// if no email is given, just remove the setting.
		if ( empty( $fields['email'] ) ) {
			delete_term_meta( $term_id, 'email' );
			return;
		}

		// bail if given string is not an email.
		if ( ! is_email( $fields['email'] ) ) {
			return;
		}

		// save the setting.
		update_term_meta( $term_id, 'email', $fields['email'] );
	}

	/**
	 * Validate the email from config dialog for sync.
	 *
	 * @param bool                $result The result.
	 * @param array<string,mixed> $fields The submitted fields.
	 * @param array<string,mixed> $dialog The dialog.
	 *
	 * @return bool
	 */
	public function validate_sync_config( bool $result, array $fields, array $dialog ): bool {
		// bail if email is not in list of fields.
		if ( ! isset( $fields['email'] ) ) {
			return $result;
		}

		// bail if email field is empty.
		if ( empty( $fields['email'] ) ) {
			return $result;
		}

		// bail if email is valid.
		if ( is_email( $fields['email'] ) ) {
			return $result;
		}

		// add a hint in the dialog.
		$dialog['texts'][] = '<p>' . __( 'Given email is not valid!', 'external-files-in-media-library' ) . '</p>';
		wp_send_json( array( 'detail' => $dialog ) );

		// return true to prevent any further processing.
		return true; // @phpstan-ignore deadCode.unreachable
	}
}
