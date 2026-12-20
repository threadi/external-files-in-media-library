<?php
/**
 * File for a button field in the settings, whose description is created only for its output.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Fields;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

/**
 * Button field, whose description could be created by a callback only when it is used.
 *
 * The settings are registered during each request. A description, which needs e.g. a request to an external API,
 * must therefore not be created during the registration, but only if the field is shown.
 *
 * @since 6.2.0 Available since 6.2.0.
 */
class Button extends \easySettingsForWordPress\Fields\Button {
	/**
	 * The callback, which returns the description.
	 *
	 * @var callable|null
	 */
	private $description_callback = null;

	/**
	 * The description returned by the callback.
	 *
	 * @var string|null
	 */
	private ?string $description_of_callback = null;

	/**
	 * Set the callback, which returns the description. It is called only once and only if the description is used.
	 *
	 * @param callable $callback The callback, which returns the description as string.
	 *
	 * @return void
	 */
	public function set_description_callback( callable $callback ): void {
		$this->description_callback    = $callback;
		$this->description_of_callback = null;
	}

	/**
	 * Return the description for this field.
	 *
	 * @return string
	 */
	public function get_description(): string {
		// use the description set as string, if no callback is set.
		if ( ! is_callable( $this->description_callback ) ) {
			return parent::get_description();
		}

		// call the callback only once.
		if ( is_null( $this->description_of_callback ) ) {
			$description                   = call_user_func( $this->description_callback );
			$this->description_of_callback = is_string( $description ) ? $description : '';
		}

		// return the description.
		return $this->description_of_callback;
	}
}
