<?php
/**
 * File to handle each directory listing.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listing_Base;
use easyDirectoryListingForWordPress\Directory_Listings;
use easyDirectoryListingForWordPress\Init;
use easyDirectoryListingForWordPress\Taxonomy;
use easySettingsForWordPress\Fields\Checkboxes;
use easySettingsForWordPress\Fields\MultiSelect;
use easySettingsForWordPress\Page;
use easySettingsForWordPress\Section;
use easySettingsForWordPress\Tab;
use ExternalFilesInMediaLibrary\Plugin\Connection_Test;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Roles;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use ExternalFilesInMediaLibrary\Plugin\Setup;
use ExternalFilesInMediaLibrary\Services\AwsS3;
use ExternalFilesInMediaLibrary\Services\GoogleCloudStorage;
use ExternalFilesInMediaLibrary\Services\GoogleDrive;
use ExternalFilesInMediaLibrary\Services\HelloDolly;
use ExternalFilesInMediaLibrary\Services\Service_Plugin_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use ExternalFilesInMediaLibrary\Services\WebDav;
use Throwable;
use WP_Error;
use WP_REST_Request;
use WP_Screen;
use WP_Term;

/**
 * Initialize the directory listing support.
 */
class Directory_Listing {
	/**
	 * The settings with the roles, which could manage, read and delete external sources.
	 *
	 * Their save callback sets the capabilities, see set_capabilities().
	 *
	 * @since 6.2.0 Available since 6.2.0.
	 */
	public const SOURCE_PERMISSION_SETTINGS = array( 'eml_sources_manage', 'eml_sources_read', 'eml_sources_delete' );

	/**
	 * Name of the option with the additional actions, which are shown for external sources.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 */
	public const OPTION_ACTIONS = 'eml_source_actions';


	/**
	 * The nonce name.
	 *
	 * @var string
	 */
	private string $nonce_name = 'efml-directory-listing';

	/**
	 * The menu slug.
	 *
	 * @var non-falsy-string
	 */
	private string $menu_slug = 'efml_local_directories';

	/**
	 * Instance of actual object.
	 *
	 * @var ?Directory_Listing
	 */
	private static ?Directory_Listing $instance = null;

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
	 * @return Directory_Listing
	 */
	public static function get_instance(): Directory_Listing {
		if ( is_null( self::$instance ) ) {
			self::$instance = new static();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @return void
	 */
	public function init(): void {
		// protect and share the external sources.
		Source_Sharing::get_instance()->init();
		Access_Dialog::get_instance()->init();

		// bail if block support does not exist.
		if ( ! Helper::is_block_support_enabled() ) {
			return;
		}

		// add the page in te backend.
		add_action( 'admin_menu', array( $this, 'add_view_directory_page' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'add_services_scripts' ) );
		add_action( 'init', array( $this, 'register_directory_listing' ) );
		add_action( 'init', array( $this, 'add_settings' ), 30 );
		add_filter( 'hidden_columns', array( $this, 'hide_columns' ), 10, 3 );

		// misc.
		add_filter( 'get_edit_term_link', array( $this, 'prevent_edit_of_archive_terms' ), 10, 3 );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'remove_edit_action_for_archive_terms' ) );
		add_action( 'efml_directory_listing_added', array( $this, 'add_user_mark' ) );
		add_action( 'efml_directory_listing_added', array( $this, 'add_date' ) );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'add_option_to_set_name' ), 10, 2 );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'add_platform_action' ), 10, 2 );
		add_filter( 'efml_directory_listing_item_actions', array( $this, 'remove_disabled_actions' ), 300 );
		add_filter( 'efml_directory_listing_objects', array( $this, 'add_directory_listing_plugins' ) );
		add_filter( 'efml_directory_listing_objects', array( $this, 'sort_list' ), 100 );
		add_filter( 'efml_directory_listing_term_allowed', array( $this, 'is_term_allowed_in_listing' ), 10, 2 );
		add_action( 'registered_taxonomy_' . Taxonomy::get_instance()->get_name(), array( $this, 'show_taxonomy_in_media_menu' ) );
		add_filter( 'efml_help_tabs', array( $this, 'add_help' ), 30 );
		add_filter( 'efml_site_health_endpoints', array( $this, 'add_site_health_endpoints' ) );

		// use AJAX hooks.
		add_action( 'wp_ajax_efml_add_archive', array( $this, 'add_archive_via_ajax' ) );
		add_action( 'wp_ajax_efml_delete_archive', array( $this, 'delete_archive_via_ajax' ) );
		add_action( 'wp_ajax_eml_change_term_name', array( $this, 'save_new_listing_name_via_ajax' ) );

		// initialize the serverside tasks object for directory listing.
		$directory_listing_obj = Init::get_instance();
		$directory_listing_obj->set_plugin_path( EFML_PLUGIN );
		$directory_listing_obj->set_path( Helper::get_plugin_dir() );
		$directory_listing_obj->set_url( Helper::get_plugin_url() );
		$directory_listing_obj->set_prefix( 'efml' );
		$directory_listing_obj->set_nonce_name( $this->get_nonce_name() );
		$directory_listing_obj->set_preview_state( 1 !== absint( get_option( 'eml_directory_listing_hide_preview', 0 ) ) );
		$directory_listing_obj->set_page_hook( 'media_page_' . $this->get_menu_slug() );
		$directory_listing_obj->set_menu_slug( $this->get_menu_slug() );
		$directory_listing_obj->set_capabilities(
			array(
				'manage_terms' => EFML_CAP_NAME,
				'edit_terms'   => EFML_CAP_NAME . '_edit',
				'delete_terms' => EFML_CAP_NAME . '_delete',
			)
		);
		$directory_listing_obj->init();

		// describe the external sources for their DataView.
		Sources_DataView::get_instance()->init();
	}

	/**
	 * Add the role settings.
	 *
	 * @return void
	 */
	public function add_settings(): void {
		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the settings page.
		$settings_page = $settings_obj->get_page( 'eml_settings' );

		// bail if page could not be found.
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// add the setting for the actions.
		$this->add_actions_setting( $settings_page );

		// get the permission tab (a sub-tab of the advanced tab).
		$permissions_tab = Settings::get_instance()->get_tab( 'eml_permissions' );

		// bail if tab could not be found.
		if ( ! $permissions_tab instanceof Tab ) {
			return;
		}

		// get user roles.
		$user_roles = array();
		if ( function_exists( 'wp_roles' ) && ! empty( wp_roles()->roles ) ) {
			foreach ( wp_roles()->roles as $slug => $role ) {
				$user_roles[ $slug ] = $role['name'];
			}
		}

		// add the files section.
		$permissions_tab_sources = $permissions_tab->add_section( 'settings_section_efml_sources_permissions', 15 );
		$permissions_tab_sources->set_title( __( 'Permissions for external sources', 'external-files-in-media-library' ) );
		$permissions_tab_sources->set_setting( $settings_obj );
		$permissions_tab_sources->set_callback( array( $this, 'head_of_permission_section' ) );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_sources_manage' );
		$setting->set_section( $permissions_tab_sources );
		$setting->set_type( 'array' );
		$setting->set_default( array( 'administrator', 'editor' ) );
		$setting->set_save_callback( array( $this, 'set_capabilities' ) );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $settings_obj );
		$field->set_title( __( 'Manage external sources', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Select the roles that should be allowed to manage external sources.', 'external-files-in-media-library' ) );
		$field->set_options( $user_roles );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_sources_read' );
		$setting->set_section( $permissions_tab_sources );
		$setting->set_type( 'array' );
		$setting->set_default( array( 'administrator', 'editor' ) );
		$setting->set_save_callback( array( $this, 'set_capabilities' ) );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $settings_obj );
		$field->set_title( __( 'Read external sources', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Select the roles that should be allowed to read external sources.', 'external-files-in-media-library' ) );
		$field->set_options( $user_roles );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );

		// add setting.
		$setting = $settings_obj->add_setting( 'eml_sources_delete' );
		$setting->set_section( $permissions_tab_sources );
		$setting->set_type( 'array' );
		$setting->set_default( array( 'administrator', 'editor' ) );
		$setting->set_save_callback( array( $this, 'set_capabilities' ) );
		$setting->set_show_in_rest( array( 'schema' => array( 'items' => array( 'type' => 'string' ) ) ) );
		$field = new MultiSelect( $settings_obj );
		$field->set_title( __( 'Delete external sources', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Select the roles that should be allowed to delete external sources.', 'external-files-in-media-library' ) );
		$field->set_options( $user_roles );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );
	}

	/**
	 * Add backend page for directory view.
	 *
	 * @return void
	 */
	public function add_view_directory_page(): void {
		add_submenu_page(
			'upload.php',
			__( 'Add External Files', 'external-files-in-media-library' ),
			__( 'Add External Files', 'external-files-in-media-library' ),
			EFML_CAP_NAME,
			$this->get_menu_slug(),
			array( $this, 'render_view_directory_page' ),
			2
		);
	}

	/**
	 * Register directory listing as object.
	 *
	 * @return void
	 */
	public function register_directory_listing(): void {
		// initialize the serverside tasks object for directory listing.
		$directory_listing_obj = Init::get_instance();
		$directory_listing_obj->set_translations( $this->get_translations() );
	}

	/**
	 * Return the URL where the directory view will be displayed.
	 *
	 * @param Directory_Listing_Base|false $obj The object to use (or false for listing).
	 *
	 * @return string
	 */
	public function get_view_directory_url( Directory_Listing_Base|false $obj ): string {
		if ( ! $obj ) {
			return add_query_arg(
				array(
					'page' => $this->get_menu_slug(),
				),
				get_admin_url() . 'upload.php'
			);
		}
		return add_query_arg(
			array(
				'page'   => $this->get_menu_slug(),
				'method' => $obj->get_name(),
			),
			get_admin_url() . 'upload.php'
		);
	}

	/**
	 * Add the scripts to choose a service as DataView, if this is supported.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param string $hook The hook of the actual page.
	 *
	 * @return void
	 */
	public function add_services_scripts( string $hook ): void {
		// bail if this is not our page.
		if ( 'media_page_' . $this->get_menu_slug() !== $hook ) {
			return;
		}

		// bail if the setup or a service is shown.
		if ( Setup::get_instance()->is_setup_page() || ! is_null( Request::get( INPUT_GET, 'method', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) ) {
			return;
		}

		// add the scripts for the files in contents, if they are requested.
		if ( Content_DataView::get_instance()->is_requested() ) {
			Content_DataView::get_instance()->add_scripts();
			return;
		}

		// bail if the DataView is not usable.
		if ( ! Services_DataView::get_instance()->is_usable() ) {
			return;
		}

		// add them.
		Services_DataView::get_instance()->add_scripts();
	}

	/**
	 * Initialize the output of the directory listing.
	 *
	 * @return void
	 */
	public function render_view_directory_page(): void {
		// show the setup, if it is requested.
		if ( Setup::get_instance()->is_setup_page() ) {
			Setup::get_instance()->display();
			return;
		}

		// show the files in contents, if they are requested.
		if ( Content_DataView::get_instance()->is_requested() ) {
			Content_DataView::get_instance()->render();
			return;
		}

		// get method from request.
		$method = Request::get( INPUT_GET, 'method', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// show the services as DataView, if method is not set and this is supported.
		if ( is_null( $method ) && Services_DataView::get_instance()->is_usable() ) {
			Services_DataView::get_instance()->render();
			return;
		}

		// show the services as tiles, if method is not set.
		if ( is_null( $method ) ) {
			?>
			<div class="wrap">
				<h1 class="wp-heading-inline"><?php echo esc_html__( 'Select the source of your external files', 'external-files-in-media-library' ); ?></h1>
				<label class="efml-services-filter">
					<?php echo esc_html__( 'Feature:', 'external-files-in-media-library' ); ?>
					<select id="efml-directory-listing-services-filter">
						<option value=""><?php echo esc_html__( 'All', 'external-files-in-media-library' ); ?></option>
						<?php
						foreach ( Services::get_instance()->get_feature_definitions() as $name => $definition ) {
							?>
							<option value="<?php echo esc_attr( $name ); ?>"><?php echo esc_html( $definition['label'] ); ?></option>
							<?php
						}
						?>
					</select>
				</label>
				<hr class="wp-header-end">
				<ul id="efml-directory-listing-services">
					<?php
					// marker whether the tile for the setup has been shown (or should not be shown) and whether a tile has been shown.
					$setup_shown = ! Setup::get_instance()->is_allowed();
					$tile_shown  = false;

					foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $obj ) {
						// hide listing object if user has no capability for it.
						if ( ! current_user_can( $obj->get_permission_name() ) ) {
							continue;
						}

						// show the tile for the setup as second tile.
						if ( ! $setup_shown && $tile_shown ) {
							$this->show_setup_tile();
							$setup_shown = true;
						}
						$tile_shown = true;

						// get the features of this service and their icons.
						$features      = implode( ' ', Services::get_instance()->get_supported_features( $obj ) );
						$feature_icons = Services::get_instance()->get_feature_icons( $obj );

						// show disabled listing object.
						if ( $obj->is_disabled() ) {
							// show enabled listing object.
							?>
							<li class="efml-<?php echo esc_attr( sanitize_html_class( $obj->get_name() ) ); ?><?php echo $obj instanceof Service_Plugin_Base ? ' efml-is-extension' : ''; ?>" data-efml-features="<?php echo esc_attr( $features ); ?>">
								<?php
								// show a marker for service plugins, which are not installed or not active.
								if ( $obj instanceof Service_Plugin_Base ) {
									?>
									<div class="efml-service-badge"><?php echo wp_kses( Helper::get_icon( 'core-admin/plugins', 'dashicons-admin-plugins', '', 14 ), Helper::get_allowed_html_for_icons() ); ?> <?php echo esc_html__( 'Extension', 'external-files-in-media-library' ); ?></div>
									<?php
								}
								?>
								<span><?php echo esc_html( $obj->get_label() ); ?></span><?php echo wp_kses_post( $obj->get_description() ); ?>
								<div class="efml-service-features"><?php echo wp_kses( $feature_icons, Helper::get_allowed_html_for_icons() ); ?></div>
							</li>
							<?php
							continue;
						}

						// get the URL.
						$url = $obj->get_view_url();
						if ( empty( $url ) ) {
							$url = $this->get_view_directory_url( $obj );
						}

						// show enabled listing object.
						?>
							<li class="efml-<?php echo esc_attr( sanitize_html_class( $obj->get_name() ) ); ?>" data-efml-features="<?php echo esc_attr( $features ); ?>"><a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $obj->get_label() ); ?></a>
								<div class="efml-service-features"><?php echo wp_kses( $feature_icons, Helper::get_allowed_html_for_icons() ); ?></div>
							</li>
							<?php
					}

					// show the tile for the setup, if it has not been shown yet.
					if ( ! $setup_shown ) {
						$this->show_setup_tile();
					}
					?>
					<li class="efml-directory" data-efml-features=""><a href="<?php echo esc_url( $this->get_url() ); ?>"><?php echo esc_html__( 'Your external sources', 'external-files-in-media-library' ); ?></a></li>
					<li class="efml-hint">
						<?php
							/* translators: %1$s will be replaced by a URL. */
							echo '<p>' . wp_kses_post( sprintf( __( 'Missing an external source like Flickr, Instagram or Google Photos? Ask in our <a href="%1$s" target="_blank">support forum%2$s</a>.', 'external-files-in-media-library' ), Helper::get_plugin_support_url(), Helper::get_a11n_window_hint() ) ) . '</p>';
						if ( current_user_can( 'manage_options' ) ) {
							?>
							<p><a href="<?php echo esc_url( Settings::get_instance()->get_url() ); ?>" title="<?php echo esc_attr__( 'Go to settings', 'external-files-in-media-library' ); ?>"><span class="dashicons dashicons-admin-generic"></span></a></p>
								<?php
						}
						?>
					</li>
				</ul>
				<ul class="efml-services-legend">
					<?php
					foreach ( Services::get_instance()->get_feature_definitions() as $definition ) {
						?>
						<li><?php echo wp_kses( Helper::get_icon( $definition['icon'], $definition['dashicon'], '', 18 ), Helper::get_allowed_html_for_icons() ); ?> <?php echo esc_html( $definition['label'] ); ?></li>
						<?php
					}
					?>
				</ul>
			</div>
			<?php
			return;
		}

		try {

			// get the method object by its name.
			$directory_listing_obj = Services::get_instance()->get_service_by_name( $method );

			// bail if no object could be loaded.
			if ( ! $directory_listing_obj instanceof Directory_Listing_Base ) {
				$this->show_error( '<p>' . __( 'Requested service for external files could not be found!', 'external-files-in-media-library' ) . '</p>' );
				return;
			}

			// get the service object for this listing and bail if it is a plugin.
			if ( method_exists( $directory_listing_obj, 'is_plugin' ) && $directory_listing_obj->is_plugin() ) {
				$this->show_error( '<p>' . __( 'Requested service is a plugin, that is not installed and activate!', 'external-files-in-media-library' ) . '</p>' );
				return;
			}

			// bail if user has no capability for it.
			if ( ! current_user_can( 'efml_cap_' . $directory_listing_obj->get_name() ) ) {
				$this->show_error( '<p>' . __( 'Missing permission to use this service for external files! Contact your administrator for clarification.', 'external-files-in-media-library' ) . '</p>' );
				return;
			}

			// set nonce on listing object configuration.
			$config          = $directory_listing_obj->get_config();
			$config['nonce'] = wp_create_nonce( $this->get_nonce_name() );

			// get directory to connect to from request.
			$term_id = absint( Request::get( INPUT_GET, 'term', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
			if ( $term_id > 0 ) {
				// bail if the actual user is not allowed to use this entry (not saved by this user, no administrator and setting is disabled).
				if ( ! Source_Sharing::get_instance()->is_source_usable_for_current_user( $term_id ) ) {
					$this->show_error( '<p><strong>' . __( 'Access not allowed!', 'external-files-in-media-library' ) . '</strong> ' . __( 'This entry has been saved by another user.', 'external-files-in-media-library' ) . '</p>' );
					return;
				}

				// bail if the external source is not usable, as the credentials of its service are defined via constants for another server.
				if ( Services::get_instance()->is_source_blocked_by_constants( $term_id ) ) {
					Services::get_instance()->log_blocked_source( $term_id );
					$this->show_error( '<p><strong>' . esc_html( Services::get_instance()->get_blocked_source_hint( $term_id ) ) . '</strong></p>' );
					return;
				}

				// set term in the config.
				$config['term'] = $term_id;

				// get the URL to load.
				$url = get_term_meta( $term_id, 'path', true );

				// bail if URL is not a string.
				if ( ! is_string( $url ) ) {
					$this->show_error( '<p>' . __( 'URL of saved external source could not be loaded.', 'external-files-in-media-library' ) . '</p>' );
					return;
				}

				// update the directory to load.
				$config['directory'] = $url;

				// remove the action to save it, if it belongs to another user.
				$config = Source_Sharing::get_instance()->remove_save_action( $config, $term_id );
			}

			// log the used configuration in debug mode, but never with the values of the fields as they could contain credentials.
			$config_for_log = $config;
			if ( ! empty( $config_for_log['fields'] ) && is_array( $config_for_log['fields'] ) ) {
				foreach ( $config_for_log['fields'] as $field_name => $field ) {
					if ( is_array( $field ) && ! empty( $field['value'] ) ) {
						$config_for_log['fields'][ $field_name ]['value'] = '***';
					}
				}
			}
			unset( $config_for_log['nonce'] );
			Log::get_instance()->create( __( 'Used configuration for directory listing:', 'external-files-in-media-library' ) . ' <code>' . wp_strip_all_tags( Helper::get_json( $config_for_log ) ) . '</code>', '', 'info', 2 );

			// output.
			?>
		<div class="wrap">
			<h1 class="wp-heading-inline"><?php echo esc_html( $directory_listing_obj->get_title() ); ?></h1>
			<?php
			// load nothing if directory is not set on loading a concrete listing.
			if ( empty( $config['directory'] ) && isset( $config['term'] ) ) {
				?>
					<div class="eml_add_external_files_wrapper"><p><strong><?php echo esc_html__( 'The external source could not be loaded.', 'external-files-in-media-library' ); ?></strong></p></div>
					<?php
			} else {
				?>
					<div id="easy-directory-listing-for-wordpress" data-type="<?php echo esc_attr( $method ); ?>" data-config="<?php echo esc_attr( $this->get_config_json( $config ) ); ?>"><?php echo wp_kses_post( $this->get_error_help() ); ?></div>
				<?php
				// offer the connection test, which is only visible, if the external source could not be loaded.
				if ( $term_id > 0 && Connection_Test::get_instance()->is_available_for_source( $term_id ) ) {
					echo '<p class="efml-connection-test-offer">' . wp_kses_post( Connection_Test::get_instance()->get_link( $term_id, 'button button-primary' ) ) . '</p>';
				}
			}
			?>
		</div>
			<?php
		} catch ( Throwable $e ) {
			Log::get_instance()->create( __( 'Server-side error during initialization of directory listing:', 'external-files-in-media-library' ) . ' <code>' . $e->getMessage() . '</code>', '', 'error' );
			/* translators: %1$s will be replaced by a URL. */
			echo '<div class="wrap"><div class="eml_add_external_files_wrapper"><p>' . wp_kses_post( sprintf( __( 'The external source could not be loaded. See <a href="%1$s">log</a> for details.', 'external-files-in-media-library' ), Settings::get_instance()->get_url( 'eml_logs' ) ) ) . '</p></div></div>';
		}
	}

	/**
	 * Return the configuration of a directory listing as JSON for the attribute "data-config".
	 *
	 * "&", quotes, apostrophes and tags are written as unicode escapes, as esc_attr() does not encode existing
	 * entities again: e.g. "&quot;" in a text of the configuration (like the escaped IAM policy in the help for
	 * AWS S3) would otherwise become a quote in the browser and break the JSON.
	 *
	 * @param array<string,mixed> $config The configuration.
	 *
	 * @return string
	 */
	public function get_config_json( array $config ): string {
		return Helper::get_json( $config, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT );
	}

	/**
	 * Return the nonce name.
	 *
	 * @return string
	 */
	private function get_nonce_name(): string {
		return $this->nonce_name;
	}

	/**
	 * Show the tile for the setup ("Quickstart").
	 *
	 * @return void
	 */
	private function show_setup_tile(): void {
		?>
		<li class="efml-setup-tile" data-efml-features=""><a href="<?php echo esc_url( Setup::get_instance()->get_url() ); ?>"><?php echo esc_html__( 'Quickstart', 'external-files-in-media-library' ); ?></a></li>
		<?php
	}

	/**
	 * Return the menu slug.
	 *
	 * @return non-falsy-string
	 */
	private function get_menu_slug(): string {
		return $this->menu_slug;
	}

	/**
	 * Return the translations for each text.
	 *
	 * @return array<string,mixed>
	 */
	private function get_translations(): array {
		$translations = array(
			'is_loading'                    => __( 'Directory is loading', 'external-files-in-media-library' ),
			'cancel'                        => __( 'Cancel', 'external-files-in-media-library' ),
			'please_wait'                   => __( 'Cancel loading, please wait', 'external-files-in-media-library' ),
			'loading_directory'             => __( 'one subdirectory remaining', 'external-files-in-media-library' ),
			/* translators: %1$d will be replaced by a number. */
			'loading_directories'           => __( '%1$d subdirectories remaining', 'external-files-in-media-library' ),
			'could_not_load'                => __( 'Directory could not be loaded.', 'external-files-in-media-library' ),
			'reload'                        => __( 'Reload', 'external-files-in-media-library' ),
			'import_directory'              => __( 'Import this directory', 'external-files-in-media-library' ),
			'actions'                       => __( 'Actions', 'external-files-in-media-library' ),
			'filename'                      => __( 'Filename', 'external-files-in-media-library' ),
			'filesize'                      => __( 'Size', 'external-files-in-media-library' ),
			'date'                          => __( 'Date', 'external-files-in-media-library' ),
			'config_missing'                => __( 'Configuration for Directory Listing missing!', 'external-files-in-media-library' ),
			'nonce_missing'                 => __( 'Secure token for Directory Listing missing!', 'external-files-in-media-library' ),
			'empty_directory'               => __( 'Loaded an empty directory. This could also mean the files in the directory cannot be imported into WordPress, e.g., because they have a non-approved file type.', 'external-files-in-media-library' ),
			'search_label'                  => __( 'Search for files in the loaded directories', 'external-files-in-media-library' ),
			'search_placeholder'            => __( 'Search files …', 'external-files-in-media-library' ),
			'search_clear'                  => __( 'Clear search', 'external-files-in-media-library' ),
			'search_end'                    => __( 'End search', 'external-files-in-media-library' ),
			'search_reset'                  => __( 'Reset search', 'external-files-in-media-library' ),
			/* translators: %1$d will be replaced by a number. */
			'search_min_chars'              => __( 'Please enter at least %1$d characters.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the search term. */
			'search_hit'                    => __( '1 hit for “%1$s”', 'external-files-in-media-library' ),
			/* translators: %1$d will be replaced by a number, %2$s by the search term. */
			'search_hits_dir'               => __( '%1$d hits in 1 directory for “%2$s”', 'external-files-in-media-library' ),
			/* translators: %1$d and %2$d will be replaced by numbers, %3$s by the search term. */
			'search_hits_dirs'              => __( '%1$d hits in %2$d directories for “%3$s”', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the search term. */
			'search_no_hits'                => __( 'No files found for “%1$s”', 'external-files-in-media-library' ),
			/* translators: %1$d and %2$d will be replaced by numbers. */
			'search_scope'                  => __( '%1$d files in %2$d directories have been searched.', 'external-files-in-media-library' ),
			/* translators: %1$s will be replaced by the path of a directory. */
			'search_in_directory'           => __( 'in %1$s', 'external-files-in-media-library' ),
			/* translators: %1$d and %2$d will be replaced by numbers. */
			'search_limited'                => __( 'Only the first %1$d of %2$d hits are shown. Refine your search to see the others.', 'external-files-in-media-library' ),
			'error_title'                   => __( 'The following error occurred:', 'external-files-in-media-library' ),
			'errors_title'                  => __( 'The following errors occurred:', 'external-files-in-media-library' ),
			'serverside_error'              => __( 'Incorrect response received from the server, possibly a server-side error.', 'external-files-in-media-library' ),
			'directory_could_not_be_loaded' => __( 'Directory Listing object could not be read!', 'external-files-in-media-library' ),
			'directory_archive'             => array(
				'connect_now'     => __( 'Open now', 'external-files-in-media-library' ),
				'labels'          => array(
					'name'          => _x( 'Your external sources', 'taxonomy general name', 'external-files-in-media-library' ),
					'singular_name' => _x( 'Your external source', 'taxonomy singular name', 'external-files-in-media-library' ),
					'search_items'  => __( 'Search your external sources', 'external-files-in-media-library' ),
					'edit_item'     => __( 'Edit your external source', 'external-files-in-media-library' ),
					'update_item'   => __( 'Update your external source', 'external-files-in-media-library' ),
					'menu_name'     => __( 'Your External Sources', 'external-files-in-media-library' ),
					'back_to_items' => __( 'Back to your external sources', 'external-files-in-media-library' ),
					/* translators: %1$s will be replaced by a URL. */
					'not_found'     => sprintf( __( 'No external sources found. Add them <a href="%1$s">here</a>.', 'external-files-in-media-library' ), $this->get_view_directory_url( false ) ),
				),
				'messages'        => array(
					'updated'          => __( 'An external source has been updated.', 'external-files-in-media-library' ),
					'deleted'          => __( 'An external source has been deleted.', 'external-files-in-media-library' ),
					'deleted_multiple' => __( 'The external sources have been deleted.', 'external-files-in-media-library' ),
				),
				'dataview'        => array(
					'cancel'         => __( 'Cancel', 'external-files-in-media-library' ),
					'delete'         => __( 'Delete', 'external-files-in-media-library' ),
					/* translators: %s will be replaced by the name of an external source. */
					'delete_one'     => __( 'Do you really want to delete “%s” with its saved access data?', 'external-files-in-media-library' ),
					/* translators: %d will be replaced by a number (2 or more). */
					'delete_several' => __( 'Do you really want to delete %d external sources with their saved access data?', 'external-files-in-media-library' ),
					'delete_title'   => __( 'Delete external source', 'external-files-in-media-library' ),
					'error'          => __( 'Error', 'external-files-in-media-library' ),
					'logo'           => __( 'Logo', 'external-files-in-media-library' ),
					'name'           => __( 'Name', 'external-files-in-media-library' ),
					'not_saved'      => __( 'The change could not be saved. Please reload the page and try again.', 'external-files-in-media-library' ),
					'ok'             => __( 'OK', 'external-files-in-media-library' ),
					'request_failed' => __( 'The request failed. Please reload the page and try again.', 'external-files-in-media-library' ),
					'search'         => __( 'Search your external sources', 'external-files-in-media-library' ),
				),
				'type'            => __( 'Type', 'external-files-in-media-library' ),
				'connect'         => __( 'Connect', 'external-files-in-media-library' ),
				'type_not_loaded' => __( 'Type could not be loaded!', 'external-files-in-media-library' ),
				'login'           => __( 'Login', 'external-files-in-media-library' ),
				'password'        => __( 'Password', 'external-files-in-media-library' ),
				'api_key'         => __( 'API Key', 'external-files-in-media-library' ),
			),
			'form_login'                    => array(
				'title'            => __( 'Enter your credentials', 'external-files-in-media-library' ),
				'url'              => array(
					'label' => __( 'Server-IP or -name (starting with ftp:// or ftps://)', 'external-files-in-media-library' ),
				),
				'login'            => array(
					'label' => __( 'Login', 'external-files-in-media-library' ),
				),
				'password'         => array(
					'label' => __( 'Password', 'external-files-in-media-library' ),
				),
				'save_credentials' => array(
					'label' => __( 'Save these credentials as external source', 'external-files-in-media-library' ),
				),
				'button'           => array(
					'label' => __( 'Show directory', 'external-files-in-media-library' ),
				),
			),
			'services'                      => array(
				'local' => array(
					'label' => __( 'Local server directory', 'external-files-in-media-library' ),
					'title' => __( 'Choose file(s) from local server directory', 'external-files-in-media-library' ),
				),
			),
		);

		// get all registered directory listings and get their translation-additions.
		foreach ( Directory_Listings::get_instance()->get_directory_listings_objects() as $obj ) {
			$translations = $obj->get_translations( $translations );
		}

		/**
		 * Filter the translations to use for directory listings.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array<string,mixed> $translations List of translations.
		 */
		return apply_filters( 'efml_directory_translations', $translations );
	}

	/**
	 * Prevent the edit of archive terms.
	 *
	 * @param string $location The generated URL for editing the term.
	 * @param int    $term_id The term ID.
	 * @param string $taxonomy The used taxonomy.
	 *
	 * @return string
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function prevent_edit_of_archive_terms( string $location, int $term_id, string $taxonomy ): string {
		// bail if this is not our archive taxonomy.
		if ( Taxonomy::get_instance()->get_name() !== $taxonomy ) {
			return $location;
		}

		// return empty string to prevent the link usage.
		return '';
	}

	/**
	 * Remove the edit action for archive terms.
	 *
	 * @param array<string,string> $actions List of actions.
	 *
	 * @return array<string,string>
	 */
	public function remove_edit_action_for_archive_terms( array $actions ): array {
		// bail if edit option is not set.
		if ( ! isset( $actions['edit'] ) ) {
			return $actions;
		}

		// remove the edit entry.
		unset( $actions['edit'] );

		// bail if "inline hide-if-no-js" option is not set.
		if ( ! isset( $actions['inline hide-if-no-js'] ) ) {
			return $actions;
		}

		// remove the "inline hide-if-no-js" entry.
		unset( $actions['inline hide-if-no-js'] );

		// return resulting list of actions.
		return $actions;
	}

	/**
	 * Show taxonomy for archives in the media menu.
	 *
	 * @return void
	 */
	public function show_taxonomy_in_media_menu(): void {
		register_taxonomy_for_object_type( Taxonomy::get_instance()->get_name(), 'attachment' );
	}

	/**
	 * Add help for the settings of this plugin.
	 *
	 * @param array<array<string,string>> $help_list List of help tabs.
	 *
	 * @return array<array<string,string>>
	 */
	public function add_help( array $help_list ): array {
		$content  = '<h1>' . __( 'External sources', 'external-files-in-media-library' ) . '</h1>';
		$content .= '<p>' . __( 'With your external sources, you can easily save your frequently used connections to external directories and reuse them at any time. You can also use them to automatically synchronize the files with your media library.', 'external-files-in-media-library' ) . '</p>';

		// add help for the settings of this plugin.
		$help_list[] = array(
			'id'      => 'eml-directory-archives',
			'title'   => __( 'External sources', 'external-files-in-media-library' ),
			'content' => $content,
		);

		// return list of help.
		return $help_list;
	}

	/**
	 * Return the URL to the directory listings in the backend.
	 *
	 * @return string
	 */
	public function get_url(): string {
		return add_query_arg(
			array(
				'post_type' => 'attachment',
			),
			Directory_Listings::get_instance()->get_directory_archive_url()
		);
	}

	/**
	 * Add external source via AJAX-request.
	 *
	 * @return void
	 */
	public function add_archive_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'eml-add-archive-nonce', 'nonce' );

		// check capability.
		if ( ! current_user_can( Init::get_instance()->get_capabilities()['manage_terms'] ) ) {
			wp_send_json( array() );
		}

		// create initial response dialog.
		$result_dialog = array(
			'detail' =>
				array(
					'className' => 'efml',
					'title'     => __( 'Error', 'external-files-in-media-library' ),
					'texts'     => array(),
					'buttons'   => array(
						array(
							'action'  => 'closeDialog();',
							'variant' => 'primary',
							'text'    => __( 'OK', 'external-files-in-media-library' ),
						),
					),
				),
		);

		// get the url.
		$url = Request::get( INPUT_POST, 'url', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// get the type.
		$type = Request::get( INPUT_POST, 'type', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// get the fields.
		$fields = isset( $_POST['fields'] ) ? map_deep( wp_unslash( $_POST['fields'] ), 'sanitize_text_field' ) : array();

		// bail if type or URL is not given.
		if ( is_null( $type ) || is_null( $fields ) ) {
			$result_dialog['detail']['texts'][] = '<p>' . __( 'The directory could not be saved as external source.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// get the credentials from the used term.
		$term_id = absint( Request::get( INPUT_POST, 'term_id', FILTER_SANITIZE_NUMBER_INT ) );
		if ( $term_id > 0 ) {
			// bail if the actual user is not allowed to use this external source.
			if ( ! Source_Sharing::get_instance()->is_source_usable_for_current_user( $term_id ) ) {
				$result_dialog['detail']['texts'][] = '<p><strong>' . __( 'Access not allowed!', 'external-files-in-media-library' ) . '</strong> ' . __( 'This entry has been saved by another user.', 'external-files-in-media-library' ) . '</p>';
				wp_send_json( $result_dialog );
			}

			// bail if it is the external source of another user: a copy would contain their credentials, also for other servers.
			if ( ! Source_Sharing::get_instance()->is_owner( $term_id ) ) {
				$result_dialog['detail']['texts'][] = '<p>' . __( 'This external source has been saved by another user. You could use it, but not save it as your own external source.', 'external-files-in-media-library' ) . '</p>';
				wp_send_json( $result_dialog );
			}

			// get the term.
			$term_data = Taxonomy::get_instance()->get_entry( $term_id );

			// get the term data.
			if ( ! empty( $term_data ) ) {
				$fields = $term_data['fields'];
			}
		}

		// convert to array.
		if ( ! is_array( $fields ) ) {
			$fields = array();
		}

		// get service by type.
		$service_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( $type );

		// bail if type is unknown.
		if ( ! $service_obj instanceof Directory_Listing_Base ) {
			$result_dialog['detail']['texts'][] = '<p>' . __( 'The external source is unknown.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// bail if this configuration could not be saved as external source (e.g., an uploaded file).
		$service_obj->set_fields( $fields );
		if ( ! $service_obj->is_archive_allowed() ) {
			$result_dialog['detail']['texts'][] = '<p>' . __( 'This configuration could not be saved as external source.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// add the archive.
		$term_id = Taxonomy::get_instance()->add( $type, $url, $fields );

		// bail if entry could not be saved.
		if ( 0 === $term_id ) {
			$result_dialog['detail']['texts'][] = '<p>' . __( 'Entry could not be saved.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// bail if this directory is already available as external source of another user.
		if ( ! $this->is_source_allowed_for_current_user( $term_id ) ) {
			$result_dialog['detail']['texts'][] = '<p>' . ( Source_Sharing::get_instance()->is_source_usable_for_current_user( $term_id ) ? __( 'This directory is already shared with you as external source.', 'external-files-in-media-library' ) : __( 'This directory has already been saved as external source by another user.', 'external-files-in-media-library' ) ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// get the term.
		$term = get_term( $term_id, Taxonomy::get_instance()->get_name() );

		// bail if term could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			$result_dialog['detail']['texts'][] = '<p>' . __( 'Entry saved, but its term could not be loaded.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// return OK.
		$result_dialog['detail']['title']              = __( 'The external source has been saved', 'external-files-in-media-library' );
		$result_dialog['detail']['texts']              = array(
			'<p><strong>' . __( 'The directory has been saved as your external source.', 'external-files-in-media-library' ) . '</strong></p>',
			/* translators: %1$s will be replaced by a URL, %2$s by a title. */
			'<p>' . sprintf( __( 'You can find and use it <a href="%1$s">in your external sources</a> with the name %2$s.', 'external-files-in-media-library' ), self::get_instance()->get_url(), '<em>' . $term->name . '</em>' ) . '</p>',
		);
		$result_dialog['detail']['buttons'][0]['text'] = __( 'Close dialog', 'external-files-in-media-library' );
		$result_dialog['detail']['buttons'][]          = array(
			'action'  => 'efml_delete_directory(' . $term_id . ');',
			'variant' => 'secondary',
			'text'    => __( 'Undo', 'external-files-in-media-library' ),
		);
		$result_dialog['detail']['buttons'][]          = array(
			'action'  => 'location.href="' . self::get_instance()->get_url() . '"',
			'variant' => 'secondary',
			'text'    => __( 'Show external sources', 'external-files-in-media-library' ),
		);
		wp_send_json( $result_dialog );
	}

	/**
	 * Delete single archive via AJAX-request.
	 *
	 * @return void
	 */
	public function delete_archive_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'eml-delete-archive-nonce', 'nonce' );

		// check capability.
		if ( ! current_user_can( Init::get_instance()->get_capabilities()['delete_terms'] ) ) {
			wp_send_json( array() );
		}

		// create initial response dialog.
		$result_dialog = array(
			'detail' =>
				array(
					'className' => 'efml',
					'title'     => __( 'Error', 'external-files-in-media-library' ),
					'texts'     => array(),
					'buttons'   => array(
						array(
							'action'  => 'closeDialog();',
							'variant' => 'primary',
							'text'    => __( 'OK', 'external-files-in-media-library' ),
						),
					),
				),
		);

		// get the term ID.
		$term_id = absint( Request::get( INPUT_POST, 'term_id', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if term ID is not given.
		if ( 0 === $term_id ) {
			$result_dialog['detail']['texts'][] = '<p>' . __( 'No entry given.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// bail if the actual user is not allowed to use this external source.
		if ( ! $this->is_source_allowed_for_current_user( $term_id ) ) {
			$result_dialog['detail']['texts'][] = '<p><strong>' . __( 'Access not allowed!', 'external-files-in-media-library' ) . '</strong> ' . __( 'This entry has been saved by another user.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// bail if the external source could not be deleted (e.g. files have been exported to it).
		$problem = \ExternalFilesInMediaLibrary\ExternalFiles\Export::get_instance()->get_source_deletion_problem( $term_id );
		if ( '' !== $problem ) {
			$result_dialog['detail']['texts'][] = '<p>' . esc_html( $problem ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// delete the term.
		$delete_result = Taxonomy::get_instance()->delete( $term_id );

		// bail if entry could not be saved.
		if ( ! $delete_result ) {
			$result_dialog['detail']['texts'][] = '<p>' . __( 'Entry could not be deleted.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( $result_dialog );
		}

		// return OK.
		$result_dialog['detail']['title'] = __( 'The external source has been deleted', 'external-files-in-media-library' );
		$result_dialog['detail']['texts'] = array(
			'<p><strong>' . __( 'The directory has been deleted from your external sources.', 'external-files-in-media-library' ) . '</strong></p>',
		);
		wp_send_json( $result_dialog );
	}

	/**
	 * Return whether the actual user is allowed to use the given external source.
	 *
	 * This is the case if:
	 * - the user is an administrator
	 * - or the setting to show all external sources to all users is enabled
	 * - or the user has saved this external source.
	 *
	 * This is checked in each request handler of this plugin, where an external source (and with it
	 * its saved credentials) is requested by its ID.
	 *
	 * @param int $term_id The term ID of the external source.
	 *
	 * @return bool
	 */
	public function is_source_allowed_for_current_user( int $term_id ): bool {
		// bail if no ID is given.
		if ( $term_id <= 0 ) {
			return false;
		}

		// bail if the given ID is not an external source of this plugin.
		if ( ! get_term( $term_id, Taxonomy::get_instance()->get_name() ) instanceof WP_Term ) {
			return false;
		}

		// administrators are allowed to use every external source.
		if ( Helper::has_current_user_role( 'administrator' ) || is_super_admin() ) {
			return true;
		}

		// every user is allowed, if this is enabled in the settings.
		if ( 1 === absint( get_option( 'eml_show_all_external_sources' ) ) ) {
			return true;
		}

		// get the user_ids which saved this entry.
		$user_ids = get_term_meta( $term_id, 'user_id', false );

		// bail if they could not be loaded.
		if ( ! is_array( $user_ids ) ) {
			return false;
		}
		$user_ids = array_map( 'absint', $user_ids );

		// return whether the actual user is one of them.
		return in_array( get_current_user_id(), $user_ids, true );
	}

	/**
	 * Return whether the actual user is allowed to use the service of the given external source.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_service_of_source_allowed_for_current_user( int $term_id ): bool {
		// administrators are allowed to use every external source.
		if ( Helper::has_current_user_role( 'administrator' ) || is_super_admin() ) {
			return true;
		}

		// return whether the user has the capability for the service.
		return current_user_can( 'efml_cap_' . get_term_meta( $term_id, 'type', true ) );
	}

	/**
	 * Return whether the actual user is allowed to open the given external source in the directory listing.
	 *
	 * The directory listing loads the saved source incl. its credentials, if its ID is given. Sources of other
	 * users could only be used by administrators (or if this is enabled in the settings).
	 *
	 * @param bool $allowed True if the source could be used.
	 * @param int  $term_id The ID of the external source.
	 *
	 * @return bool
	 */
	public function is_term_allowed_in_listing( bool $allowed, int $term_id ): bool {
		// bail if it could not be used.
		if ( ! $allowed || ! Source_Sharing::get_instance()->is_source_usable_for_current_user( $term_id ) ) {
			return false;
		}

		// remember it, as services could need the connection of its owner.
		Source_Sharing::get_instance()->set_used_term_id( $term_id );
		return true;
	}

	/**
	 * Return the service of the given external source, if the actual user could use it in the directory listing.
	 *
	 * Checks the same as the page of the directory listing: the external source must be allowed for the user, its
	 * service must exist and be allowed for the user and its credentials must not be blocked by constants.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return Directory_Listing_Base|WP_Error
	 */
	public function check_source_for_listing( int $term_id ): Directory_Listing_Base|WP_Error {
		// bail if the actual user is not allowed to use this external source.
		if ( ! Source_Sharing::get_instance()->is_source_usable_for_current_user( $term_id ) ) {
			return new WP_Error( 'efml_source_not_allowed', __( 'Access not allowed!', 'external-files-in-media-library' ) . ' ' . __( 'This entry has been saved by another user.', 'external-files-in-media-library' ) );
		}

		// get its service.
		$listing_obj = Services::get_instance()->get_service_by_name( (string) get_term_meta( $term_id, 'type', true ) );

		// bail if the service does not exist or is a plugin, which is not active.
		if ( ! $listing_obj instanceof Directory_Listing_Base || ( method_exists( $listing_obj, 'is_plugin' ) && $listing_obj->is_plugin() ) ) {
			return new WP_Error( 'efml_source_without_service', __( 'Requested service for external files could not be found!', 'external-files-in-media-library' ) );
		}

		// bail if the user is not allowed to use the service.
		if ( ! current_user_can( 'efml_cap_' . $listing_obj->get_name() ) ) {
			return new WP_Error( 'efml_service_not_allowed', __( 'Missing permission to use this service for external files! Contact your administrator for clarification.', 'external-files-in-media-library' ) );
		}

		// bail if the credentials of its service are defined via constants for another server.
		if ( Services::get_instance()->is_source_blocked_by_constants( $term_id ) ) {
			return new WP_Error( 'efml_source_blocked_by_constants', Services::get_instance()->get_blocked_source_hint( $term_id ) );
		}

		// return the service.
		return $listing_obj;
	}

	/**
	 * Return the card of a saved external source: the logo and the name of its service, its name and its path.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param WP_Term                                $term        The external source.
	 * @param Directory_Listing_Base                 $listing_obj Its service.
	 * @param string                                 $url         The URL the card links to.
	 * @param array{target?: string, class?: string} $args        Further settings for the card (see Helper::get_card()).
	 *
	 * @return string
	 */
	public function get_source_card( WP_Term $term, Directory_Listing_Base $listing_obj, string $url, array $args = array() ): string {
		// show the path, if the name of the external source differs from it.
		$description = wp_strip_all_tags( $listing_obj->get_label() );
		$path        = get_term_meta( $term->term_id, 'path', true );
		if ( is_string( $path ) && '' !== $path && $path !== $term->name ) {
			$description .= ' · ' . $path;
		}

		// return the card.
		return Helper::get_card( $url, Helper::get_service_icon( $listing_obj->get_name() ), $term->name, $description, $args );
	}

	/**
	 * Return the configuration of the directory listing for the given external source and its service, if the actual
	 * user could use it.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param int $term_id The ID of the external source.
	 *
	 * @return array{listing: Directory_Listing_Base, config: array<string,mixed>}|WP_Error
	 */
	public function get_listing_config_for_source( int $term_id ): array|WP_Error {
		// check the external source.
		$listing_obj = $this->check_source_for_listing( $term_id );

		// bail if it could not be used.
		if ( $listing_obj instanceof WP_Error ) {
			return $listing_obj;
		}

		// get its path.
		$url = get_term_meta( $term_id, 'path', true );

		// bail if it is not usable.
		if ( ! is_string( $url ) || '' === $url ) {
			return new WP_Error( 'efml_source_without_path', __( 'URL of saved external source could not be loaded.', 'external-files-in-media-library' ) );
		}

		// create the configuration.
		$config              = $listing_obj->get_config();
		$config['nonce']     = wp_create_nonce( $this->get_nonce_name() );
		$config['term']      = $term_id;
		$config['directory'] = $url;

		// return the service and the configuration.
		return array(
			'listing' => $listing_obj,
			'config'  => $config,
		);
	}

	/**
	 * Show an error.
	 *
	 * @param string $error The error text.
	 *
	 * @return void
	 */
	private function show_error( string $error ): void {
		// output.
		?>
			<div class="wrap">
				<h1 class="wp-heading-inline"><?php echo esc_html__( 'Error loading external source', 'external-files-in-media-library' ); ?></h1>
				<div class="notice error">
					<?php echo wp_kses_post( $error ); ?>
				</div>
			</div>
		<?php
	}

	/**
	 * Add user mark if new listing entry is added.
	 *
	 * @param int $term_id The term ID added.
	 *
	 * @return void
	 */
	public function add_user_mark( int $term_id ): void {
		add_term_meta( $term_id, 'user_id', get_current_user_id() );
	}

	/**
	 * Add user mark if new listing entry is added.
	 *
	 * @param int $term_id The term ID added.
	 *
	 * @return void
	 */
	public function add_date( int $term_id ): void {
		add_term_meta( $term_id, 'date', time() );
	}

	/**
	 * Add option to set name for this entry via dialog.
	 *
	 * @param array<string,string> $new_actions List of actions.
	 * @param WP_Term              $term The used term.
	 *
	 * @return array<string,string>
	 */
	public function add_option_to_set_name( array $new_actions, WP_Term $term ): array {
		// create the form.
		$form  = '<div><label for="name">' . __( 'Name:', 'external-files-in-media-library' ) . '</label><input type="text" name="name" id="name" value="' . esc_attr( $term->name ) . '" placeholder="' . __( 'Source for gallery images', 'external-files-in-media-library' ) . '"></div>';
		$form .= '<input type="hidden" name="term_id" value="' . $term->term_id . '">';

		// create the dialog.
		$dialog = array(
			'className' => 'efml efml-term-change-name',
			'title'     => __( 'Change name', 'external-files-in-media-library' ),
			'texts'     => array(
				$form,
			),
			'buttons'   => array(
				array(
					'action'  => 'efml_change_term_name();',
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

		// add the action.
		$new_actions['rename'] = '<a href="#" class="easy-dialog-for-wordpress" data-dialog="' . esc_attr( Helper::get_json( $dialog ) ) . '">' . __( 'Rename', 'external-files-in-media-library' ) . '</a>';

		// return list of actions.
		return $new_actions;
	}

	/**
	 * Add the setting to choose the additional actions of external sources to the options for handling files.
	 *
	 * @param Page $settings_page The settings page.
	 *
	 * @return void
	 */
	private function add_actions_setting( Page $settings_page ): void {
		// get the section.
		$general_tab = $settings_page->get_tab( 'eml_general' );
		$section     = $general_tab instanceof Tab ? $general_tab->get_section( 'settings_section_availability' ) : false;

		// bail if section could not be found.
		if ( ! $section instanceof Section ) {
			return;
		}

		// add setting.
		$settings_obj = Settings::get_instance()->get_settings_obj();
		$setting      = $settings_obj->add_setting( self::OPTION_ACTIONS );
		$setting->set_section( $section );
		$setting->set_type( 'array' );
		$setting->set_default( array() );
		$field = new Checkboxes( $settings_obj );
		$field->set_title( __( 'Additional actions for external sources', 'external-files-in-media-library' ) );
		$field->set_description( __( 'Choose which actions are shown in the menu of your external sources. Hiding an action does not end existing sharings or restrictions.', 'external-files-in-media-library' ) );
		$field->set_options( $this->get_additional_actions() );
		$setting->set_field( $field );
		$setting->set_help( '<p>' . $field->get_description() . '</p>' );
	}

	/**
	 * Return the additional actions of external sources, which are only shown if they are enabled in the settings.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @return array<string,array<string,string>>
	 */
	public function get_additional_actions(): array {
		return array(
			'share'  => array(
				'label'       => __( 'Share', 'external-files-in-media-library' ),
				'description' => __( 'Let other users or roles open an external source and import files from it. They do not see its access data.', 'external-files-in-media-library' ),
			),
			'access' => array(
				'label'       => Access_Dialog::get_instance()->get_action_label(),
				'description' => __( 'Choose who can load the files of an external source via your website, e.g. only logged-in users.', 'external-files-in-media-library' ),
			),
			'export' => array(
				'label'       => __( 'Export as JSON', 'external-files-in-media-library' ),
				'description' => __( 'Download the configuration of an external source as a file, e.g. to use it on another website. The file may contain access data.', 'external-files-in-media-library' ),
			),
		);
	}

	/**
	 * Remove the additional actions of external sources, which are not enabled in the settings.
	 *
	 * @since 7.0.0 Available since 7.0.0.
	 *
	 * @param array<string,string> $actions The list of actions.
	 *
	 * @return array<string,string>
	 */
	public function remove_disabled_actions( array $actions ): array {
		$enabled = (array) get_option( self::OPTION_ACTIONS, array() );
		foreach ( array_keys( $this->get_additional_actions() ) as $name ) {
			if ( empty( $enabled[ $name ] ) ) {
				unset( $actions[ $name ] );
			}
		}
		return $actions;
	}

	/**
	 * Add the link to the platform of the service (e.g. the website of DropBox) to the actions of an external source.
	 *
	 * @since 6.1.0 Available since 6.1.0.
	 *
	 * @param array<string,string> $new_actions The list of actions.
	 * @param WP_Term              $term        The external source.
	 *
	 * @return array<string,string>
	 */
	public function add_platform_action( array $new_actions, WP_Term $term ): array {
		// get the service of this external source.
		$service_obj  = Services::get_instance()->get_service_by_name( (string) get_term_meta( $term->term_id, 'type', true ) );
		$platform_url = $service_obj instanceof \ExternalFilesInMediaLibrary\Services\Service_Base ? $service_obj->get_platform_url() : '';

		/**
		 * Filter the URL of the platform of an external source (e.g. the website of DropBox).
		 *
		 * @since 6.1.0 Available since 6.1.0.
		 * @param string $platform_url The URL (empty, if not available).
		 * @param WP_Term $term The external source.
		 */
		$platform_url = (string) apply_filters( 'efml_source_platform_url', $platform_url, $term );

		// bail if no URL is available.
		if ( '' === $platform_url || ! $service_obj ) {
			return $new_actions;
		}

		// add the action.
		/* translators: %1$s will be replaced by the name of the platform (e.g. DropBox). */
		$new_actions['platform'] = '<a href="' . esc_url( $platform_url ) . '" target="_blank">' . esc_html( sprintf( __( 'Go to %1$s', 'external-files-in-media-library' ), $service_obj->get_label() ) ) . '</a>';

		// return the list of actions.
		return $new_actions;
	}

	/**
	 * Save the new listing name via AJAX.
	 *
	 * @return void
	 */
	public function save_new_listing_name_via_ajax(): void {
		// check nonce.
		check_ajax_referer( 'efml-change-term-name', 'nonce' );

		// check capability.
		if ( ! current_user_can( Init::get_instance()->get_capabilities()['manage_terms'] ) ) {
			wp_send_json( array() );
		}

		// create the dialog for response.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Error', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'The new name could not be saved!', 'external-files-in-media-library' ) . '</strong></p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'closeDialog();',
					'variant' => 'primary',
					'text'    => __( 'OK', 'external-files-in-media-library' ),
				),
			),
		);

		// get the term ID.
		$term_id = absint( Request::get( INPUT_POST, 'term_id', FILTER_SANITIZE_NUMBER_INT ) );

		// bail if no term ID is given.
		if ( 0 === $term_id ) {
			$dialog['texts'][] = __( 'Term is missing!', 'external-files-in-media-library' );
			wp_send_json( array( 'detail' => $dialog ) );
			exit; // @phpstan-ignore deadCode.unreachable
		}

		// bail if the actual user is not allowed to use this external source.
		if ( ! $this->is_source_allowed_for_current_user( $term_id ) ) {
			$dialog['texts'][] = '<p>' . __( 'This entry has been saved by another user.', 'external-files-in-media-library' ) . '</p>';
			wp_send_json( array( 'detail' => $dialog ) );
			exit; // @phpstan-ignore deadCode.unreachable
		}

		// get the new name.
		$name = Request::get( INPUT_POST, 'name', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// bail if no name is given.
		if ( empty( $name ) ) {
			$dialog['texts'][] = __( 'A new name is missing!', 'external-files-in-media-library' );
			wp_send_json( array( 'detail' => $dialog ) );
			exit; // @phpstan-ignore deadCode.unreachable
		}

		// save the new name.
		wp_update_term(
			$term_id,
			Taxonomy::get_instance()->get_name(),
			array(
				'name' => $name,
			)
		);

		// return OK-message.
		$dialog['title']                = __( 'Name has been changed', 'external-files-in-media-library' );
		$dialog['texts']                = array(
			'<p><strong>' . __( 'The new name has been saved!', 'external-files-in-media-library' ) . '</strong></p>',
		);
		$dialog['buttons'][0]['action'] = 'location.reload();';
		wp_send_json( array( 'detail' => $dialog ) );
	}

	/**
	 * Hide some columns in the taxonomy-table for archives.
	 *
	 * @param array<int,string> $hidden List of columns to hide.
	 * @param WP_Screen         $screen Actual screen-object.
	 * @param bool              $use_defaults If defaults should be used.
	 *
	 * @return array<int,string>
	 */
	public function hide_columns( array $hidden, WP_Screen $screen, bool $use_defaults ): array {
		if ( ! $use_defaults ) {
			return $hidden;
		}

		// bail if this is not our own taxonomy.
		if ( Taxonomy::get_instance()->get_name() !== $screen->taxonomy ) {
			return $hidden;
		}

		// hide the connect column.
		$hidden[] = 'connect';

		// return resulting list.
		return $hidden;
	}

	/**
	 * Return the listing URL.
	 *
	 * @return string
	 */
	public function get_listing_url(): string {
		return add_query_arg(
			array(
				'taxonomy'  => Taxonomy::get_instance()->get_name(),
				'post_type' => 'attachment',
			),
			get_admin_url() . 'edit-tags.php'
		);
	}

	/**
	 * Add plugins, which add support for directory listings with other platforms as simple objects.
	 *
	 * @param array<int,Directory_Listing_Base> $directory_listings The list of directory listing object.
	 *
	 * @return array<int,Directory_Listing_Base>
	 */
	public function add_directory_listing_plugins( array $directory_listings ): array {
		// loop through the list and add them, if their plugins are not active.
		foreach ( $this->get_list_of_service_plugins() as $service_obj ) {
			// bail if plugin is active.
			if ( Helper::is_plugin_active( $service_obj->get_plugin_main_file() ) ) {
				continue;
			}

			// add this object to the list.
			$directory_listings[] = $service_obj;
		}

		// return the resulting list.
		return $directory_listings;
	}

	/**
	 * Return the list of possible service plugins.
	 *
	 * Array index should be the slug of the real plugin.
	 *
	 * @return array<string,Service_Plugin_Base>
	 */
	private function get_list_of_service_plugins(): array {
		// bail if user do not want to show plugin hints.
		if ( 1 === absint( get_option( 'eml_disable_plugin_hints' ) ) ) {
			return array();
		}

		// return the list.
		return $this->get_service_plugins();
	}

	/**
	 * Return the list of possible service plugins, also if their hints are disabled.
	 *
	 * Array index should be the slug of the real plugin.
	 *
	 * @return array<string,Service_Plugin_Base>
	 */
	public function get_service_plugins(): array {
		// create the list.
		$list = array(
			'external-files-from-aws-s3'               => AwsS3::get_instance(),
			'external-files-from-google-cloud-storage' => GoogleCloudStorage::get_instance(),
			'external-files-from-google-drive'         => GoogleDrive::get_instance(),
			'external-files-from-webdav'               => WebDav::get_instance(),
		);

		// add "Hello Dolly" as example (although it is not a service plugin) only if dev mode is enabled.
		if ( Helper::is_development_mode() ) {
			$list['hello-dolly'] = HelloDolly::get_instance();
		}

		/**
		 * Filter the list of available service plugins.
		 *
		 * @since 5.0.0 Available since 5.0.0.
		 * @param array<string,Service_Plugin_Base> $list The list.
		 */
		return apply_filters( 'efml_service_plugins', $list );
	}

	/**
	 * Sort the list of directory listings by its name, but "URL" at first place.
	 *
	 * @param array<int,Directory_Listing_Base> $directory_listings List of directory listings.
	 *
	 * @return array<int,Directory_Listing_Base>
	 */
	public function sort_list( array $directory_listings ): array {
		// get the first two entries (the "import" and "local" objects).
		$import_obj = $directory_listings[0];
		$local_obj  = $directory_listings[1];
		unset( $directory_listings[0], $directory_listings[1] );

		// sort the list.
		usort( $directory_listings, array( $this, 'sort' ) );

		// move the both objects at the beginning.
		array_unshift( $directory_listings, $local_obj );
		array_unshift( $directory_listings, $import_obj );

		// return the resulting list of directory listing objects.
		return $directory_listings;
	}

	/**
	 * Compare to objects from the list and sort them.
	 *
	 * @param Directory_Listing_Base $a First object to compare.
	 * @param Directory_Listing_Base $b Second object to compare.
	 *
	 * @return int
	 */
	public function sort( Directory_Listing_Base $a, Directory_Listing_Base $b ): int {
		return strcmp( $a->get_name(), $b->get_name() );
	}

	/**
	 * Set the capabilities for external sources for the given roles.
	 *
	 * @param array<int,string>|null $roles_to_set The roles to set.
	 * @param array<int,string>      $old_value The old value.
	 * @param string                 $option The used option.
	 *
	 * @return array<int,string>
	 * @noinspection PhpUnusedParameterInspection
	 */
	public function set_capabilities( array|null $roles_to_set, array $old_value, string $option ): array {
		// bail if null.
		if ( is_null( $roles_to_set ) ) {
			return array();
		}

		// get the service name from option name.
		$service = str_replace( 'eml_sources_', '', $option );

		// check the service.
		if ( 'manage' === $service ) {
			$service = '';
		}

		// prepare the sub-capability (like read or write).
		$capability_suffix = '_' . $service;
		if ( empty( $service ) ) {
			$capability_suffix = '';
		}

		// create the capability name.
		$capability = EFML_CAP_NAME . $capability_suffix;

		// set the capability to the roles.
		Roles::get_instance()->set( $roles_to_set, $capability );

		// return the settings.
		return $roles_to_set;
	}

	/**
	 * Show a hint, and the list of capability-sets we use.
	 *
	 * @return void
	 */
	public function head_of_permission_section(): void {
		// show simple text hint.
		echo '<p>' . esc_html__( 'Define, which roles should be able to change the external sources.', 'external-files-in-media-library' ) . '</p>';
	}

	/**
	 * Add a custom endpoint for site health for each external source term.
	 *
	 * @param array<int,array<string,mixed>> $endpoints List of endpoints.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function add_site_health_endpoints( array $endpoints ): array {
		// loop through each term.
		foreach ( $this->get_external_sources() as $term ) {
			// add the endpoint.
			$endpoints[] = array(
				'label'     => __( 'External source', 'external-files-in-media-library' ) . ': ' . $term->name,
				'namespace' => 'efml/v1',
				'route'     => '/external_source/' . $term->term_id,
				'callback'  => array( $this, 'check_cron' ),
				'args'      => array(),
			);
		}

		// return the resulting list of endpoints.
		return $endpoints;
	}

	/**
	 * Check a single external source if login is possible.
	 *
	 * We do not check if files are available as it could be empty.
	 *
	 * @param WP_REST_Request $data The REST request object.
	 *
	 * @return array<string,mixed>
	 * @noinspection PhpUnused
	 */
	public function check_cron( WP_REST_Request $data ): array {
		// get term ID from request.
		$term_id = absint( str_replace( '/efml/v1/external_source/', '', $data->get_route() ) );

		// bail if no term ID is given.
		if ( 0 === $term_id ) {
			return array();
		}

		// get the term data.
		$term = get_term( $term_id, Taxonomy::get_instance()->get_name() );

		// bail if term data could not be loaded.
		if ( ! $term instanceof WP_Term ) {
			return array();
		}

		// get the term configuration.
		$term_data = Taxonomy::get_instance()->get_entry( $term_id );

		// define default results.
		$result = array(
			'label'       => __( 'External source:', 'external-files-in-media-library' ) . ' ' . $term_data['title'],
			'status'      => 'good',
			'badge'       => array(
				'label' => __( 'External Files in Media Library', 'external-files-in-media-library' ),
				'color' => 'gray',
			),
			'description' => __( 'Your external sources should be reachable to be used.<br><strong>This external source is reachable - all ok!</strong>', 'external-files-in-media-library' ),
			'actions'     => '',
			'test'        => 'efml_test_term_' . $term_id . '_cron',
		);

		// create URL to show the external source in list.
		$url = add_query_arg(
			array(
				'taxonomy'  => Taxonomy::get_instance()->get_name(),
				'post_type' => 'attachment',
				's'         => $term->name,
			),
			get_admin_url() . 'edit-tags.php'
		);

		// get the type name.
		$type = get_term_meta( $term_id, 'type', true );

		// get the listing object by this name.
		$listing_obj = Directory_Listings::get_instance()->get_directory_listing_object_by_name( $type );

		// bail if no listing object could be found.
		if ( ! $listing_obj instanceof Directory_Listing_Base ) {
			$result['status'] = 'recommended';
			/* translators: %1$s will be replaced by a URL. */
			$result['description'] = sprintf( __( '<strong>Could not load external source!</strong><br>Please check the configuration <a href="%1$s">for this external source</a>.', 'external-files-in-media-library' ), $url );

			// return this result.
			return $result;
		}

		// set the configuration.
		$listing_obj->set_fields( $term_data['fields'] );

		// test the login.
		$login_test = $listing_obj->do_login( $term_data['directory'] );

		// return warning of login failed.
		if ( ! $login_test ) {
			$result['status'] = 'recommended';
			/* translators: %1$s will be replaced by a URL. */
			$result['description'] = sprintf( __( '<strong>Login failed!</strong><br>Please check the credentials <a href="%1$s">for this external source</a>.', 'external-files-in-media-library' ), $url );

			// return this result.
			return $result;
		}

		// return result.
		return $result;
	}

	/**
	 * Return list of external sources.
	 *
	 * @return array<int,WP_Term>
	 */
	public function get_external_sources(): array {
		$terms = get_terms(
			array(
				'taxonomy'   => Taxonomy::get_instance()->get_name(),
				'hide_empty' => false,
				'count'      => false,
			)
		);

		// bail if result is not an array.
		if ( ! is_array( $terms ) ) {
			return array();
		}

		// return the list of terms.
		return $terms;
	}

	/**
	 * Return the error helper if Directory Listing is not loading.
	 *
	 * @return string
	 */
	private function get_error_help(): string {
		return '<div class="efml-transient notice notice-success"><h3>' . wp_kses_post( Helper::get_logo_img() ) . ' ' . esc_html( Helper::get_plugin_name() ) . '</h3><p><strong>' . __( 'Listing is loading', 'external-files-in-media-library' ) . '</strong><br>' . __( 'Please wait while we load the listing.', 'external-files-in-media-library' ) . '<br>' . __( 'This should not take long time.', 'external-files-in-media-library' ) . '</p></div>';
	}
}
