<?php
/**
 * This file contains an object to handle statistics for this plugin.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easySettingsForWordPress\Fields\Button;
use easySettingsForWordPress\Fields\TextInfo;
use easySettingsForWordPress\Page;
use ExternalFilesInMediaLibrary\Dependencies\easyTransientsForWordPress\Transients;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Services\Service_Base;
use ExternalFilesInMediaLibrary\Services\Services;
use WP_Post;
use WP_Query;

/**
 * Object to handle statistics.
 */
class Statistics {
	/**
	 * The cache key.
	 */
	public const CACHE_KEY = 'efml_sizes_per_service';

	/**
	 * Name of the cache for the number and the size of all external files.
	 */
	public const TOTALS_CACHE_KEY = 'efml_statistics_totals';

	/**
	 * Number of files, which are loaded at once for the statistics.
	 */
	private const BATCH_SIZE = 500;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Statistics
	 */
	private static ?Statistics $instance = null;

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
	 * @return Statistics
	 */
	public static function get_instance(): Statistics {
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
		// add settings.
		add_action( 'init', array( $this, 'init_statistics' ), 30 );

		// use our own hooks.
		add_action( 'efml_after_file_save', array( $this, 'add_file_sizes' ) );
		add_action( 'efml_file_delete', array( $this, 'sub_file_sizes' ) );
		add_action( 'efml_real_import_local', array( $this, 'sub_file_sizes' ) );
		add_action( 'efml_switch_to_local_after', array( $this, 'clear_sizes_per_service_cache' ), 10, 0 );
		add_action( 'efml_switch_to_external_after', array( $this, 'clear_sizes_per_service_cache' ), 10, 0 );

		// add actions.
		add_action( 'admin_action_eml_recalc_files', array( $this, 'recalc_files_by_request' ) );
	}

	/**
	 * Initiate the statistics settings tab.
	 *
	 * @return void
	 */
	public function init_statistics(): void {
		// get the settings object.
		$settings_obj = Settings::get_instance()->get_settings_obj();

		// get the settings page.
		$settings_page = $settings_obj->get_page( Settings::get_instance()->get_menu_slug() );

		// bail if page does not exist.
		if ( ! $settings_page instanceof Page ) {
			return;
		}

		// add a tab as sub-tab of the status tab.
		$tab = Settings::get_instance()->add_sub_tab( 'eml_status', 'eml_statistics', 30 );

		// bail if tab could not be added.
		if ( ! $tab instanceof \easySettingsForWordPress\Tab ) {
			return;
		}
		$tab->set_title( __( 'Statistics', 'external-files-in-media-library' ) );
		$tab->set_hide_save( true );

		// add a section for file statistics.
		$section_files = $tab->add_section( 'section_file_statistics', 10 );
		$section_files->set_title( __( 'Files', 'external-files-in-media-library' ) );

		// show the values calculated from the external files instead of the saved ones (only in the statistics, as it
		// needs queries).
		if ( $this->is_statistics_request() ) {
			add_filter( 'pre_option_eml_file_count', array( $this, 'get_file_count' ) );
			add_filter( 'pre_option_eml_file_sizes', array( $this, 'get_file_sizes' ) );
		}

		// add setting for file count.
		$file_count_setting = $settings_obj->add_setting( 'eml_file_count' );
		$file_count_setting->set_section( $section_files );
		$file_count_setting->set_type( 'integer' );
		$file_count_setting->set_default( 0 );
		$file_count_setting->prevent_export( true );
		$file_count_setting->set_field(
			array(
				'type'  => 'Value',
				'title' => __( 'External file counter', 'external-files-in-media-library' ),
			)
		);

		// add setting for file sizes.
		$file_size_setting = $settings_obj->add_setting( 'eml_file_sizes' );
		$file_size_setting->set_section( $section_files );
		$file_size_setting->set_type( 'integer' );
		$file_size_setting->set_default( 0 );
		$file_size_setting->set_autoload( false );
		$file_size_setting->prevent_export( true );
		$file_size_setting->set_read_callback( array( $this, 'format_file_sizes' ) );
		$file_size_setting->set_field(
			array(
				'type'        => 'Value',
				'title'       => __( 'External file sizes', 'external-files-in-media-library' ),
				'description' => __( 'The value is in bytes.', 'external-files-in-media-library' ),
			)
		);

		// add setting to list the file sizes per external service.
		$service_sizes_setting = $settings_obj->add_setting( 'eml_file_sizes_per_service' );
		$service_sizes_setting->set_section( $section_files );
		$service_sizes_setting->set_type( 'string' );
		$service_sizes_setting->set_autoload( false );
		$service_sizes_setting->prevent_export( true );
		$service_sizes_field = new TextInfo( $settings_obj );
		$service_sizes_field->set_title( __( 'External file sizes per service', 'external-files-in-media-library' ) );
		$service_sizes_field->set_description( $this->is_statistics_request() ? $this->get_sizes_per_service_as_html() : '' ); // only shown in the statistics, it needs queries.
		$service_sizes_setting->set_field( $service_sizes_field );

		// create re-calc URL.
		$url = add_query_arg(
			array(
				'action' => 'eml_recalc_files',
				'nonce'  => wp_create_nonce( 'eml-recalc-files' ),
			),
			get_admin_url() . 'admin.php'
		);

		// create import dialog.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Reset file statistics', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'Click on the button below to reset the file statistics for external files.', 'external-files-in-media-library' ) . '</strong></p>',
			),
			'buttons'   => array(
				array(
					'action'  => 'location.href="' . $url . '";',
					'variant' => 'primary',
					'text'    => __( 'Reset now', 'external-files-in-media-library' ),
				),
				array(
					'action'  => 'closeDialog();',
					'variant' => 'secondary',
					'text'    => __( 'Cancel', 'external-files-in-media-library' ),
				),
			),
		);

		// add re-calc button.
		$setting = $settings_obj->add_setting( 'eml_file_re_calc' );
		$setting->set_section( $section_files );
		$setting->set_type( 'integer' );
		$setting->set_default( 0 );
		$setting->set_autoload( false );
		$setting->prevent_export( true );
		$field = new Button( $settings_obj );
		$field->set_title( __( 'Reset file statistics', 'external-files-in-media-library' ) );
		$field->set_button_title( __( 'Reset now', 'external-files-in-media-library' ) );
		$field->add_class( 'easy-dialog-for-wordpress' );
		$field->add_data( 'dialog', Helper::get_json( $dialog ) );
		$setting->set_field( $field );
	}

	/**
	 * Return whether the actual request shows the statistics in the settings.
	 *
	 * @return bool
	 */
	private function is_statistics_request(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only routing.
		$sub_tab = isset( $_GET['subtab'] ) ? sanitize_text_field( wp_unslash( $_GET['subtab'] ) ) : '';
		return 'eml_statistics' === $sub_tab && Settings::get_instance()->is_settings_request();
	}

	/**
	 * Return the number and the size of all external files and the sizes per service in one array.
	 *
	 * They are calculated from the external files and cached until a file is added or deleted. Counters, which are
	 * changed on each addition and deletion, could miss changes of parallel requests (e.g. imports in the background
	 * and in the dialog at the same time). The files are loaded in batches, with the data of each batch in one query,
	 * so a large media library is not loaded at once.
	 *
	 * @return array{count: int, sizes: int, services: array<string,int>}
	 */
	private function get_data(): array {
		// get the values from cache.
		$data = get_transient( self::TOTALS_CACHE_KEY );
		if ( is_array( $data ) && isset( $data['count'], $data['sizes'], $data['services'] ) && is_array( $data['services'] ) ) {
			return array(
				'count'    => absint( $data['count'] ),
				'sizes'    => absint( $data['sizes'] ),
				'services' => array_map( 'absint', $data['services'] ),
			);
		}

		// collect the values.
		$data       = array(
			'count'    => 0,
			'sizes'    => 0,
			'services' => array(),
		);
		$batch_size = $this->get_batch_size();
		$page       = 1;
		do {
			// get the next batch of IDs.
			$attachment_ids = $this->get_file_ids( $page, $batch_size );
			$batch_count    = count( $attachment_ids );

			// bail if no files are left.
			if ( 0 === $batch_count ) {
				break;
			}

			// load the posts and their meta data of this batch with one query each.
			_prime_post_caches( $attachment_ids, false, false );
			update_meta_cache( 'post', $attachment_ids );

			foreach ( $attachment_ids as $attachment_id ) {
				// get the external file object.
				$external_file_obj = Files::get_instance()->get_file( $attachment_id );

				// bail if object is not an external file.
				if ( ! $external_file_obj->is_valid() ) {
					continue;
				}

				// count it.
				$filesize = absint( $external_file_obj->get_filesize() );
				++$data['count'];
				$data['sizes'] += $filesize;

				// bail if this file is locally saved - it is not really hosted external (anymore).
				if ( $external_file_obj->is_locally_saved() ) {
					continue;
				}

				// add up the file size for its service.
				$service_label                      = $this->get_service_label( $external_file_obj );
				$data['services'][ $service_label ] = ( $data['services'][ $service_label ] ?? 0 ) + $filesize;
			}

			++$page;
		} while ( $batch_size === $batch_count );

		// save them in cache.
		set_transient( self::TOTALS_CACHE_KEY, $data, WEEK_IN_SECONDS );

		// return the values.
		return $data;
	}

	/**
	 * Return the number of files, which are loaded at once for the statistics.
	 *
	 * @return int
	 */
	private function get_batch_size(): int {
		/**
		 * Filter the number of files, which are loaded at once for the statistics (e.g. less for a low memory limit).
		 *
		 * @since 6.2.0 Available since 6.2.0.
		 * @param int $batch_size The number of files.
		 */
		return max( 1, absint( apply_filters( 'efml_statistics_batch_size', self::BATCH_SIZE ) ) );
	}

	/**
	 * Return the IDs of a batch of external files.
	 *
	 * Uses the query of Files::get_files() with its filter "efml_files_query".
	 *
	 * @param int $page       The number of the batch, starting with 1.
	 * @param int $batch_size The number of files in a batch.
	 *
	 * @return array<int,int>
	 */
	private function get_file_ids( int $page, int $batch_size ): array {
		$query = array(
			'post_type'   => 'attachment',
			'post_status' => array( 'inherit', 'trash' ),
			'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Filter for additional data.
				array(
					'key'     => EFML_POST_META_URL,
					'compare' => 'EXISTS',
				),
			),
		);

		/** This filter is documented in app/ExternalFiles/Files.php */
		$query = (array) apply_filters( 'efml_files_query', $query );

		// load only the IDs of this batch in a fixed order.
		$query['fields']         = 'ids';
		$query['posts_per_page'] = $batch_size;
		$query['paged']          = $page;
		$query['orderby']        = 'ID';
		$query['order']          = 'ASC';
		$query['no_found_rows']  = true;

		// run the query.
		$result = new WP_Query( $query );

		// return the IDs.
		$attachment_ids = array();
		foreach ( $result->get_posts() as $post ) {
			$attachment_ids[] = $post instanceof WP_Post ? $post->ID : absint( $post );
		}
		return $attachment_ids;
	}

	/**
	 * Return the label of the service of the given external file.
	 *
	 * @param File $external_file_obj The external file.
	 *
	 * @return string
	 */
	private function get_service_label( File $external_file_obj ): string {
		// get the name of the used service, use a fallback if it is unknown.
		$service_name = $external_file_obj->get_service_name();
		if ( empty( $service_name ) ) {
			return __( 'Unknown', 'external-files-in-media-library' );
		}

		// return the label of the service, if it is known.
		$service_obj = Services::get_instance()->get_service_by_name( $service_name );
		if ( $service_obj instanceof Service_Base ) {
			return $service_obj->get_label();
		}
		return $service_name;
	}

	/**
	 * Return the number of external files and the size of the files, which are hosted externally.
	 *
	 * The size is only calculated, if it is cached or if there are not more than the given number of files, as each file
	 * must be loaded for it.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @param int $max_files The maximum number of files to calculate the size.
	 *
	 * @return array{count: int, external_size: int|null} The size is null, if it is unknown.
	 */
	public function get_totals( int $max_files ): array {
		global $wpdb;

		// count the files, if the values are not cached.
		if ( ! is_array( get_transient( self::TOTALS_CACHE_KEY ) ) ) {
			$count = absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT p.`ID`) FROM %i AS u INNER JOIN %i AS p ON p.`ID` = u.`post_id` AND p.`post_type` = %s WHERE u.`meta_key` = %s AND u.`meta_value` != %s', $wpdb->postmeta, $wpdb->posts, 'attachment', EFML_POST_META_URL, '' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery

			// return only the number, if there are too many files.
			if ( $count > $max_files ) {
				return array(
					'count'         => $count,
					'external_size' => null,
				);
			}
		}

		// return the values.
		$data = $this->get_data();
		return array(
			'count'         => $data['count'],
			'external_size' => array_sum( $data['services'] ),
		);
	}

	/**
	 * Return the number of external files.
	 *
	 * @return int
	 */
	public function get_file_count(): int {
		return $this->get_data()['count'];
	}

	/**
	 * Return the size of all external files in bytes.
	 *
	 * @return int
	 */
	public function get_file_sizes(): int {
		return $this->get_data()['sizes'];
	}

	/**
	 * Mark the number of files as changed after a file has been added.
	 *
	 * The number is calculated from the external files (see get_data()).
	 *
	 * @return void
	 */
	public function add_file_count(): void {
		$this->clear_sizes_per_service_cache();
	}

	/**
	 * Mark the number of files as changed after a file has been deleted.
	 *
	 * The number is calculated from the external files (see get_data()).
	 *
	 * @return void
	 */
	public function sub_file_count(): void {
		$this->clear_sizes_per_service_cache();
	}

	/**
	 * Mark the sizes as changed after a file has been added.
	 *
	 * The sizes are calculated from the external files (see get_data()).
	 *
	 * @param File $external_file_obj The external file as object.
	 *
	 * @return void
	 */
	public function add_file_sizes( File $external_file_obj ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$this->clear_sizes_per_service_cache();
	}

	/**
	 * Mark the sizes as changed after a file has been deleted.
	 *
	 * The sizes are calculated from the external files (see get_data()).
	 *
	 * @param File $external_file_obj The external file as object.
	 *
	 * @return void
	 */
	public function sub_file_sizes( File $external_file_obj ): void { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
		$this->clear_sizes_per_service_cache();
	}

	/**
	 * Recalc the file statistic by request.
	 *
	 * @return void
	 */
	public function recalc_files_by_request(): void {
		// check nonce.
		check_admin_referer( 'eml-recalc-files', 'nonce' );

		// bail if user has not the capability.
		if ( ! current_user_can( Settings::get_instance()->get_settings_obj()->get_capability() ) ) {
			return;
		}

		// get referer.
		$referer = wp_get_referer();

		// if referer is false, set empty string.
		if ( ! $referer ) {
			$referer = '';
		}

		// clear the cache, so the values are calculated again from the external files.
		$this->clear_sizes_per_service_cache();

		// trigger ok message.
		$transients_obj = Transients::get_instance();
		$transient_obj  = $transients_obj->add();
		$transient_obj->set_name( 'eml_recalc_ok' );
		if ( 0 === $this->get_file_count() ) {
			$transient_obj->set_message( __( '<strong>The statistics has been reset.</strong> No external files have been found.', 'external-files-in-media-library' ) );
		} else {
			$transient_obj->set_message( __( 'The statistics has been reset.', 'external-files-in-media-library' ) );
		}
		$transient_obj->set_type( 'success' );
		$transient_obj->save();

		// forward user.
		wp_safe_redirect( $referer );
		exit;
	}

	/**
	 * Format the file size in KB or MB with 2 decimals.
	 *
	 * @param int $value The value to format.
	 *
	 * @return string
	 */
	public function format_file_sizes( int $value ): string {
		return (string) size_format( $value, 2 );
	}

	/**
	 * Return the total file size, in bytes, per external service currently in use.
	 *
	 * Only files which are actually hosted on the external platform are counted:
	 * files which have been switched to local hosting keep their URL-meta (and
	 * therefore still show up in Files::get_files()) but no longer occupy space
	 * on the external service, so they are excluded here.
	 *
	 * @return array<string,int> List of service name => size in bytes, sorted descending by size.
	 */
	private function get_sizes_per_service(): array {
		$sizes = $this->get_data()['services'];

		// sort the list by size, biggest first.
		arsort( $sizes );

		/**
		 * Filter the resulting list of file sizes per service.
		 *
		 * @since 5.5.0 Available since 5.5.0.
		 * @param array<string,int> $sizes List of service name => size in bytes.
		 */
		return apply_filters( 'efml_sizes_per_service', $sizes );
	}

	/**
	 * Return the list of file sizes per external service, rendered as an HTML table.
	 *
	 * @return string
	 */
	public function get_sizes_per_service_as_html(): string {
		// get the content from cache.
		$html = get_transient( self::CACHE_KEY );

		// if cache is empty, create it.
		if ( false === $html ) {

			// get the sizes per service.
			$sizes = $this->get_sizes_per_service();

			// bail if list is empty.
			if ( empty( $sizes ) ) {
				// create the hint.
				$html = '<p>' . esc_html__( 'No external hosted files found.', 'external-files-in-media-library' ) . '</p>';

				// save also this result in cache to prevent the calculation on every request.
				set_transient( self::CACHE_KEY, $html, WEEK_IN_SECONDS );

				// return the hint.
				return $html;
			}

			// build the table.
			$html  = '<table class="widefat striped">';
			$html .= '<thead><tr><th>' . esc_html__( 'Service', 'external-files-in-media-library' ) . '</th><th>' . esc_html__( 'Size', 'external-files-in-media-library' ) . '</th></tr></thead>';
			$html .= '<tbody>';
			foreach ( $sizes as $service_name => $size ) {
				$html .= '<tr><td>' . esc_html( $service_name ) . '</td><td>' . esc_html( (string) size_format( $size, 2 ) ) . '</td></tr>';
			}
			$html .= '</tbody>';
			$html .= '</table>';

			// save this in cache.
			set_transient( self::CACHE_KEY, $html, WEEK_IN_SECONDS );
		}

		// return the resulting HTML code.
		return $html;
	}

	/**
	 * Delete the cached list of file sizes per service and the cached number and size of all files.
	 *
	 * @return void
	 */
	public function clear_sizes_per_service_cache(): void {
		delete_transient( self::CACHE_KEY );
		delete_transient( self::TOTALS_CACHE_KEY );
	}
}
