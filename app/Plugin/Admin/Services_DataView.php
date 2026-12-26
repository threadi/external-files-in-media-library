<?php
/**
 * File to show the services to choose the source of external files as DataView.
 *
 * Only usable with WordPress 7.0 or newer. Older versions show the tiles of the object Directory_Listing.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listing_Base;
use easyDirectoryListingForWordPress\Directory_Listings;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Plugin\Setup;
use ExternalFilesInMediaLibrary\Services\Service_Plugin_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_HTML_Tag_Processor;

/**
 * Object to show the services as DataView.
 *
 * @since 7.0.0 Available since 7.0.0.
 */
class Services_DataView {
	/**
	 * The handle of the script and the style.
	 */
	private const HANDLE = 'efml-services';

	/**
	 * The scope and the name of the settings of the view in the preferences, which WordPress saves for each user.
	 */
	public const PREFERENCES_SCOPE = 'external-files-in-media-library';
	public const PREFERENCES_NAME  = 'services_view';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Services_DataView
	 */
	private static ?Services_DataView $instance = null;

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
	 * @return Services_DataView
	 */
	public static function get_instance(): Services_DataView {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	/**
	 * Return whether the DataView is usable: it needs the components of WordPress 7.0 and our built script.
	 *
	 * @return bool
	 */
	public function is_usable(): bool {
		return version_compare( get_bloginfo( 'version' ), '7.0', '>=' ) && file_exists( $this->get_asset_path() );
	}

	/**
	 * Return the path of the file with the dependencies and the version of the script.
	 *
	 * @return string
	 */
	private function get_asset_path(): string {
		return Helper::get_plugin_path() . 'js/services/services.asset.php';
	}

	/**
	 * Add the script and the styles.
	 *
	 * @return void
	 */
	public function add_scripts(): void {
		// add the styles with the logos of the services.
		Helper::enqueue_components_style();

		// add our script and style.
		$asset = require $this->get_asset_path();
		wp_enqueue_script(
			self::HANDLE,
			Helper::get_plugin_url() . 'js/services/services.js',
			$asset['dependencies'],
			$asset['version'],
			true
		);
		wp_enqueue_style(
			self::HANDLE,
			Helper::get_plugin_url() . 'js/services/services.css',
			array( 'wp-components', Helper::register_components_style() ),
			$asset['version']
		);
		wp_style_add_data( self::HANDLE, 'rtl', 'replace' );

		// add the configuration.
		wp_add_inline_script( self::HANDLE, 'window.efmlServices = ' . Helper::get_json( $this->get_configuration(), JSON_HEX_TAG | JSON_HEX_AMP ) . ';', 'before' );

		// add the translations of the texts of DataViews: the package is part of our script, but WordPress has its
		// texts only in the translations of its own scripts, which contain it.
		$translations = load_script_textdomain( 'wp-media-utils' );
		if ( is_string( $translations ) && '' !== $translations ) {
			wp_add_inline_script( self::HANDLE, '( function( translations ) { wp.i18n.setLocaleData( translations.locale_data.messages ); } )( ' . $translations . ' );', 'before' );
		}
	}

	/**
	 * Show the page with its main actions next to the title, as on other pages of WordPress.
	 *
	 * @return void
	 */
	public function render(): void {
		?>
		<div class="wrap">
			<div class="efml-page-header">
				<h1 class="wp-heading-inline"><?php echo esc_html__( 'Add External Files', 'external-files-in-media-library' ); ?></h1>
				<?php
				foreach ( $this->get_actions() as $label => $url ) {
					?>
					<a class="page-title-action" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php
				}
				?>
			</div>
			<hr class="wp-header-end">
			<div id="efml-services"></div>
			<p class="efml-services-hint">
				<?php
				/* translators: %1$s will be replaced by a URL. */
				echo wp_kses_post( sprintf( __( 'Missing an external source like Flickr, Instagram or Google Photos? Ask in our <a href="%1$s" target="_blank">support forum%2$s</a>.', 'external-files-in-media-library' ), Helper::get_plugin_support_url(), Helper::get_a11n_window_hint() ) );
				if ( current_user_can( 'manage_options' ) ) {
					?>
					<a href="<?php echo esc_url( Settings::get_instance()->get_url() ); ?>"><?php echo esc_html__( 'Go to settings', 'external-files-in-media-library' ); ?></a>
					<?php
				}
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * Return the main actions of the page as list of labels and URLs.
	 *
	 * @return array<string,string>
	 */
	private function get_actions(): array {
		$actions = array();

		// add the import of URLs, if the user is allowed to use it.
		foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $obj ) {
			if ( 'import' === $obj->get_name() && current_user_can( $obj->get_permission_name() ) ) {
				$actions[ __( 'Add files by their URLs', 'external-files-in-media-library' ) ] = $this->get_url( $obj );
			}
		}

		// add the setup.
		if ( Setup::get_instance()->is_allowed() ) {
			$actions[ __( 'Quickstart', 'external-files-in-media-library' ) ] = Setup::get_instance()->get_url();
		}

		// add the files in contents.
		if ( Content_DataView::get_instance()->is_available() ) {
			$actions[ __( 'Find files in contents', 'external-files-in-media-library' ) ] = Content_DataView::get_instance()->get_url();
		}

		// add the list of the external sources.
		$actions[ __( 'Your external sources', 'external-files-in-media-library' ) ] = Directory_Listing::get_instance()->get_url();

		// return the resulting list.
		return $actions;
	}

	/**
	 * Return the URL to use a service.
	 *
	 * @param Directory_Listing_Base $obj The service.
	 *
	 * @return string
	 */
	private function get_url( Directory_Listing_Base $obj ): string {
		$url = $obj->get_view_url();
		return '' !== $url ? $url : Directory_Listing::get_instance()->get_view_directory_url( $obj );
	}

	/**
	 * Return the configuration for the script.
	 *
	 * @return array<string,mixed>
	 */
	public function get_configuration(): array {
		// get the features with their icons.
		$features = array();
		foreach ( Services::get_instance()->get_feature_definitions() as $name => $definition ) {
			$features[] = array(
				'value' => $name,
				'label' => $definition['label'],
				'icon'  => wp_kses( Helper::get_icon( $definition['icon'], $definition['dashicon'], '', 14 ), Helper::get_allowed_html_for_icons() ),
			);
		}

		// return the configuration.
		return array(
			'services'    => $this->get_services(),
			'features'    => $features,
			'preferences' => array( self::PREFERENCES_SCOPE, self::PREFERENCES_NAME ),
			'texts'       => array(
				'action'      => __( 'Action', 'external-files-in-media-library' ),
				'activate'    => __( 'Activate', 'external-files-in-media-library' ),
				'cancel'      => __( 'Cancel', 'external-files-in-media-library' ),
				'description' => __( 'Description', 'external-files-in-media-library' ),
				'extensions'  => __( 'More services with free extensions', 'external-files-in-media-library' ),
				'features'    => __( 'Features', 'external-files-in-media-library' ),
				'install'     => __( 'Install', 'external-files-in-media-library' ),
				'logo'        => __( 'Logo', 'external-files-in-media-library' ),
				'not_allowed' => __( 'You are not allowed to install plugins. Please contact your administrator.', 'external-files-in-media-library' ),
				'open'        => __( 'Open', 'external-files-in-media-library' ),
				'search'      => __( 'Search services', 'external-files-in-media-library' ),
				'service'     => __( 'Service', 'external-files-in-media-library' ),
				'services'    => __( 'Services', 'external-files-in-media-library' ),
				'type'        => __( 'Type', 'external-files-in-media-library' ),
			),
		);
	}

	/**
	 * Return the services, which the actual user could use, and the extensions for further services.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	private function get_services(): array {
		$services = array();
		foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $obj ) {
			// bail if the user has no capability for it or if this is the import of URLs, which is shown next to the title.
			if ( 'import' === $obj->get_name() || ! current_user_can( $obj->get_permission_name() ) ) {
				continue;
			}

			// collect the data.
			$service = array(
				'id'          => $obj->get_name(),
				'label'       => $this->get_text( $obj->get_label() ),
				'description' => '',
				'icon'        => sanitize_html_class( $obj->get_name() ),
				'features'    => array_values( Services::get_instance()->get_supported_features( $obj ) ),
				'url'         => '',
				'connect'     => '',
				'extension'   => null,
			);

			if ( $obj instanceof Service_Plugin_Base ) {
				// add the data to install or activate the extension.
				$provided               = array_values( $obj->get_provided_services() );
				$service['description'] = count( $provided ) > 1 ? implode( ', ', $provided ) : '';
				$service['extension']   = $this->get_extension( $obj );
			} elseif ( $obj->is_disabled() ) {
				// a service, which is not usable yet, leads to its connection or explains why it is not usable.
				$service = array_merge( $service, $this->get_disabled_state( $obj->get_description() ) );
			} else {
				$service['url'] = $this->get_url( $obj );
			}

			// add it to the list.
			$services[] = $service;
		}

		// return the resulting list.
		return $services;
	}

	/**
	 * Return the data of a service, which is not usable yet.
	 *
	 * The services describe this state as HTML: with a link to connect them or only with a text.
	 *
	 * @param string $html The description of the service.
	 *
	 * @return array<string,string>
	 */
	public function get_disabled_state( string $html ): array {
		$url   = '';
		$label = '';

		// get the first link and its text, e.g. "Connect".
		if ( 1 === preg_match( '#<a\s.*?</a>#is', $html, $matches ) ) {
			$link = new WP_HTML_Tag_Processor( $matches[0] );
			if ( $link->next_tag( 'a' ) ) {
				$url   = esc_url_raw( (string) $link->get_attribute( 'href' ) );
				$label = $this->get_text( $matches[0] );
			}

			// remove it from the text, as it is shown as button.
			if ( '' !== $url ) {
				$html = str_replace( $matches[0], '', $html );
			}
		}

		// get the text. Explain the state, if the service does not (e.g. as the user could not change the settings).
		$text = $this->get_text( $html );
		if ( '' === $url && '' === $text ) {
			$text = __( 'Not set up yet. Please contact your administrator.', 'external-files-in-media-library' );
		}

		// return the data.
		return array(
			'description' => $text,
			'url'         => $url,
			'connect'     => '' !== $url ? $label : '',
		);
	}

	/**
	 * Return the data to install or activate an extension.
	 *
	 * @param Service_Plugin_Base $obj The extension.
	 *
	 * @return array<string,mixed>
	 */
	private function get_extension( Service_Plugin_Base $obj ): array {
		$installed = Helper::is_plugin_installed( $obj->get_plugin_main_file() );

		// create the URL, if the user is allowed to do it (in multisites, extensions are managed in the network).
		$url = '';
		if ( current_user_can( 'install_plugins' ) && ! is_multisite() ) {
			$url = add_query_arg(
				array(
					'action' => $installed ? 'efml_activate_plugin' : 'efml_install_and_activate_plugin',
					'name'   => $obj->get_name(),
					'nonce'  => wp_create_nonce( $installed ? 'efml-activate-plugin' : 'efml-install-plugin' ),
				),
				get_admin_url() . 'admin.php'
			);
		}

		// get the texts for the dialog.
		if ( $installed ) {
			/* translators: %1$s will be replaced by a plugin title. */
			$title  = __( 'Activate %1$s', 'external-files-in-media-library' );
			$button = __( 'Yes, activate it', 'external-files-in-media-library' );
		} else {
			/* translators: %1$s will be replaced by a plugin title. */
			$title  = __( 'Install and activate %1$s', 'external-files-in-media-library' );
			$button = __( 'Yes, install and activate it', 'external-files-in-media-library' );
		}

		// return the data.
		return array(
			'installed' => $installed,
			'title'     => $this->get_text( sprintf( $title, $obj->get_plugin_label() ) ),
			'text'      => wp_kses_post( implode( '', $obj->get_install_description() ) ),
			'button'    => $button,
			'url'       => $url,
		);
	}

	/**
	 * Return HTML as plain text, as the script escapes it.
	 *
	 * @param string $html The HTML.
	 *
	 * @return string
	 */
	private function get_text( string $html ): string {
		return trim( html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' ) );
	}

	/**
	 * Remove the settings of the view of all users on the actual website.
	 *
	 * WordPress saves all preferences of a user in one user meta, also those of the editor, so only our scope is
	 * removed from it. The browsers of the users have a copy, which wins if it is newer: without a new timestamp it
	 * would bring our settings back.
	 *
	 * @return void
	 */
	public function uninstall(): void {
		global $wpdb;

		// get the users with settings of this view.
		$meta_key = $wpdb->get_blog_prefix() . 'persisted_preferences';
		$user_ids = $wpdb->get_col( $wpdb->prepare( 'SELECT `user_id` FROM %i WHERE `meta_key` = %s AND `meta_value` LIKE %s', $wpdb->usermeta, $meta_key, '%' . $wpdb->esc_like( '"' . self::PREFERENCES_SCOPE . '"' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( array_map( 'absint', $user_ids ) as $user_id ) {
			$preferences = get_user_meta( $user_id, $meta_key, true );

			// bail if there are no settings of this view.
			if ( ! is_array( $preferences ) || ! isset( $preferences[ self::PREFERENCES_SCOPE ] ) ) {
				continue;
			}

			// remove them.
			unset( $preferences[ self::PREFERENCES_SCOPE ] );
			$preferences['_modified'] = gmdate( 'Y-m-d\TH:i:s.000\Z' );
			update_user_meta( $user_id, $meta_key, $preferences );
		}
	}
}
