<?php
/**
 * This file contains a logs-view for this plugin, using WP_List_Table.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Tables;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Knowledge_Base;
use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\Plugin\Admin\Admin;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Log;
use ExternalFilesInMediaLibrary\Plugin\Request;
use WP_List_Table;

/**
 * Initialize the log viewer.
 */
class Logs extends WP_List_Table {
	/**
	 * The categories of the log with their labels.
	 *
	 * @var array<string,string>|null
	 */
	private ?array $categories = null;

	/**
	 * Override the parent columns method. Defines the columns to use in your listing table.
	 *
	 * @return array<string,string>
	 */
	public function get_columns(): array {
		return array(
			'options'  => __( 'Options', 'external-files-in-media-library' ),
			'state'    => __( 'State', 'external-files-in-media-library' ),
			'date'     => __( 'Date', 'external-files-in-media-library' ),
			'url'      => __( 'URL', 'external-files-in-media-library' ),
			'log'      => __( 'Log', 'external-files-in-media-library' ),
			'category' => __( 'Category', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Get the log-table for the table-view.
	 *
	 * @return void
	 */
	public function prepare_items(): void {
		$columns  = $this->get_columns();
		$hidden   = $this->get_hidden_columns();
		$sortable = $this->get_sortable_columns();

		$per_page     = 50;
		$current_page = $this->get_pagenum();

		// build the filter arguments from the request.
		$args = Log::get_instance()->get_filter_args_from_request();

		// get the total amount for the pagination.
		$total_items = Log::get_instance()->get_entry_count( $args );

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
			)
		);

		// load only the entries of the actual page.
		$args['limit']  = $per_page;
		$args['offset'] = ( $current_page - 1 ) * $per_page;

		$this->_column_headers = array( $columns, $hidden, $sortable );
		$this->items           = Log::get_instance()->get_entries( $args );
	}

	/**
	 * Define, which columns are hidden
	 *
	 * @return array<string>
	 */
	public function get_hidden_columns(): array {
		return array();
	}

	/**
	 * Define the sortable columns
	 *
	 * @return array<string, array<int, string|false>>
	 */
	public function get_sortable_columns(): array {
		return array( 'date' => array( 'date', false ) );
	}

	/**
	 * Define what data to show on each column of the table
	 *
	 * @param  array<string> $item        Data for single column.
	 * @param  String        $column_name - Current iterated column name.
	 *
	 * @return string
	 */
	public function column_default( $item, $column_name ): string {
		return match ( $column_name ) {
			'options' => $this->get_item_options( $item ),
			'date' => Helper::get_format_date_time( $item[ $column_name ] ),
			'state' => $this->get_state( $item[ $column_name ] ),
			'url' => $this->get_url( $item[ $column_name ] ),
			'log' => Helper::kses_log( (string) $item[ $column_name ] ) . ( 'success' !== ( $item['state'] ?? '' ) ? Knowledge_Base::get_instance()->get_hint( (string) $item[ $column_name ] ) : '' ),
			'category' => $this->get_category( $item ),
			default => '',
		};
	}

	/**
	 * Add delete-button on top of table.
	 *
	 * @param string $which The position.
	 * @return void
	 */
	public function extra_tablenav( $which ): void {
		if ( 'top' === $which ) {
			// define empty-URL.
			$empty_url = add_query_arg(
				array(
					'action' => 'eml_empty_log',
					'nonce'  => wp_create_nonce( 'eml-empty-log' ),
				),
				get_admin_url() . 'admin.php'
			);

			// create empty-dialog.
			$empty_dialog = array(
				'className' => 'efml',
				'title'     => __( 'Empty log entries', 'external-files-in-media-library' ),
				'texts'     => array(
					'<p><strong>' . __( 'Are you sure you want to empty the log?', 'external-files-in-media-library' ) . '</strong></p>',
					'<p>' . __( 'You will lose any log until now.', 'external-files-in-media-library' ) . '</p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'location.href="' . esc_url( $empty_url ) . '";',
						'variant' => 'primary',
						'text'    => __( 'Yes, empty the log', 'external-files-in-media-library' ),
					),
					array(
						'action'  => 'closeDialog();',
						'variant' => 'secondary',
						'text'    => __( 'Cancel', 'external-files-in-media-library' ),
					),
				),
			);

			// format the dialog configuration.
			$dialog = wp_json_encode( $empty_dialog );
			if ( ! $dialog ) {
				$dialog = '';
			}

			?>
			<a href="<?php echo esc_url( $empty_url ); ?>" class="button button-secondary easy-dialog-for-wordpress<?php echo ( 0 === count( $this->items ) ? ' disabled' : '' ); ?>" data-dialog="<?php echo esc_attr( $dialog ); ?>"><?php echo esc_html__( 'Empty the log', 'external-files-in-media-library' ); ?></a>
			<?php
			// show the download only for users, who are allowed to use it.
			if ( Admin::get_instance()->can_see_log() ) {
				?>
				<a href="<?php echo esc_url( $this->get_export_url() ); ?>" class="button button-secondary<?php echo ( 0 === count( $this->items ) ? ' disabled' : '' ); ?>"><?php echo esc_html__( 'Download as CSV', 'external-files-in-media-library' ); ?></a>
				<?php
			}
		}
	}

	/**
	 * Return the URL to download the actual shown entries as CSV-file.
	 *
	 * The filters of the actual request are used for the download.
	 *
	 * @return string
	 */
	private function get_export_url(): string {
		// collect the filters of the actual request.
		$filters = array();
		foreach ( array( 'errors', 's', 'identifier', 'category', 'service', 'orderby', 'order' ) as $name ) {
			$value = Request::get( INPUT_GET, $name, FILTER_SANITIZE_FULL_SPECIAL_CHARS );
			if ( is_string( $value ) && '' !== $value ) {
				// decode the entities of the sanitizing, as add_query_arg() encodes the value again.
				$filters[ $name ] = rawurlencode( html_entity_decode( $value, ENT_QUOTES | ENT_HTML5 ) );
			}
		}

		// return the URL with the action and the filters.
		return add_query_arg(
			array_merge(
				array(
					'action' => 'efml_log_export_csv',
					'nonce'  => wp_create_nonce( 'efml-log-export-csv' ),
				),
				$filters
			),
			get_admin_url() . 'admin.php'
		);
	}

	/**
	 * Message to be displayed when no items are available.
	 */
	public function no_items(): void {
		echo esc_html__( 'No log entries found.', 'external-files-in-media-library' );
	}

	/**
	 * Get icon for the state.
	 *
	 * @param string $state The state.
	 *
	 * @return string
	 */
	private function get_state( string $state ): string {
		return match ( $state ) {
			'error' => '<span class="dashicons dashicons-no" title="' . esc_attr__( 'Error', 'external-files-in-media-library' ) . '"></span>',
			'success' => '<span class="dashicons dashicons-yes" title="' . esc_attr__( 'Success', 'external-files-in-media-library' ) . '"></span>',
			default => '<span class="dashicons dashicons-info-outline" title="' . esc_attr__( 'Info', 'external-files-in-media-library' ) . '"></span>',
		};
	}

	/**
	 * Define filter for log table.
	 *
	 * @return array<string,string>
	 */
	protected function get_views(): array {
		// get main URL without the filter.
		$url = remove_query_arg( array( 'errors', 'url', 'identifier', 'category', 'service', 'paged' ) );

		// get called error-parameter.
		$errors = absint( Request::get( INPUT_GET, 'errors', FILTER_SANITIZE_NUMBER_INT ) );

		// get requested URL to show filter for.
		$requested_url = Request::get( INPUT_GET, 'url', FILTER_SANITIZE_FULL_SPECIAL_CHARS );

		// get the requested category (a service requested by a link in the list is used with the prefix of services).
		$actual_category = $this->get_requested_category();

		// define initial list.
		$list = array(
			'all' => '<a href="' . esc_url( $url ) . '"' . ( 0 === $errors && is_null( $requested_url ) && empty( $actual_category ) ? ' class="current"' : '' ) . '>' . esc_html__( 'All', 'external-files-in-media-library' ) . '</a>',
		);

		// add the filter for errors.
		$url            = add_query_arg( array( 'errors' => 1 ) );
		$list['errors'] = '<a href="' . esc_url( $url ) . '"' . ( 1 === $errors ? ' class="current"' : '' ) . '>' . esc_html__( 'Errors', 'external-files-in-media-library' ) . '</a>';

		// show filter for requested URL.
		if ( ! is_null( $requested_url ) ) {
			$list['url'] = '<span class="current">' . esc_html( Helper::shorten_url( $requested_url ) ) . '</span>';
		}

		// show the filter for a requested import.
		if ( ! empty( Request::get( INPUT_GET, 'identifier', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) ) ) {
			$list['identifier'] = '<span class="current">' . esc_html__( 'This import', 'external-files-in-media-library' ) . '</span>';
		}

		// add a filter for each category and service, which is used in the log. The filter for errors is kept.
		foreach ( $this->get_category_options() as $key => $label ) {
			$category_url               = add_query_arg( array( 'category' => $key ), remove_query_arg( array( 'category', 'service', 'paged' ) ) );
			$list[ 'category_' . $key ] = '<a href="' . esc_url( $category_url ) . '"' . ( $actual_category === $key ? ' class="current"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}

		// show a requested category, which is not used anymore.
		if ( ! empty( $actual_category ) && ! isset( $list[ 'category_' . $actual_category ] ) ) {
			$list[ 'category_' . $actual_category ] = '<span class="current">' . esc_html( $this->get_category_label( $actual_category ) ) . '</span>';
		}

		// show deprecated warning for the old hook name.
		$list = apply_filters_deprecated( 'eml_log_table_filter', array( $list ), '5.0.0', 'efml_log_table_filter' );

		/**
		 * Filter the list before output.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 * @param array $list List of filter.
		 */
		return apply_filters( 'efml_log_table_filter', $list );
	}

	/**
	 * Return the requested category: a service is returned with the prefix of services.
	 *
	 * @return string
	 */
	private function get_requested_category(): string {
		// get the category.
		$category = sanitize_key( (string) Request::get( INPUT_GET, 'category', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		if ( ! empty( $category ) ) {
			return $category;
		}

		// get the service.
		$service = sanitize_key( (string) Request::get( INPUT_GET, 'service', FILTER_SANITIZE_FULL_SPECIAL_CHARS ) );
		if ( ! empty( $service ) ) {
			return Log::SERVICE_PREFIX . $service;
		}

		// return nothing.
		return '';
	}

	/**
	 * Return the categories and services, which are used in the log, with their labels.
	 *
	 * The processes come first, then the services, in the order of the list of categories. Entries of older versions
	 * have no category, so they are only listed in "All".
	 *
	 * @return array<string,string>
	 */
	private function get_category_options(): array {
		// get the categories used in the log.
		$used_categories = Log::get_instance()->get_used_categories();

		// collect the used categories in the order of the list of categories.
		$options = array();
		foreach ( $this->get_categories() as $key => $label ) {
			if ( in_array( $key, $used_categories, true ) ) {
				$options[ $key ] = $label;
			}
		}

		// add used categories, which are not in the list (e.g. protocols or a removed extension).
		foreach ( $used_categories as $key ) {
			if ( ! isset( $options[ $key ] ) ) {
				$options[ $key ] = $this->get_category_label( $key );
			}
		}

		// return the list.
		return $options;
	}

	/**
	 * Return the categories of the log with their labels.
	 *
	 * @return array<string,string>
	 */
	private function get_categories(): array {
		// load them one time.
		if ( is_null( $this->categories ) ) {
			$this->categories = Log::get_instance()->get_categories();
		}

		// return the list.
		return $this->categories;
	}

	/**
	 * Return the label of a category or service (with the prefix of services).
	 *
	 * Protocols (e.g. "file" for local files) and services of removed extensions are not in the list of categories,
	 * so their name is used.
	 *
	 * @param string $key The key of the category.
	 *
	 * @return string
	 */
	private function get_category_label( string $key ): string {
		return Log::get_instance()->get_category_label( $key, $this->get_categories() );
	}

	/**
	 * Return the categories and the service of an entry, each linked to filter the log by it.
	 *
	 * @param array<string> $item The item.
	 *
	 * @return string
	 */
	private function get_category( array $item ): string {
		// collect the links.
		$links = array();

		// add the categories.
		foreach ( array_filter( explode( ',', (string) ( $item['category'] ?? '' ) ) ) as $category ) {
			$links[] = '<a href="' . esc_url( add_query_arg( array( 'category' => $category ), remove_query_arg( array( 'category', 'service', 'paged' ) ) ) ) . '">' . esc_html( $this->get_category_label( $category ) ) . '</a>';
		}

		// add the service.
		$service = (string) ( $item['service'] ?? '' );
		if ( ! empty( $service ) ) {
			$links[] = '<a href="' . esc_url( add_query_arg( array( 'category' => Log::SERVICE_PREFIX . $service ), remove_query_arg( array( 'category', 'service', 'paged' ) ) ) ) . '">' . esc_html( $this->get_category_label( Log::SERVICE_PREFIX . $service ) ) . '</a>';
		}

		// return the list.
		return implode( ', ', $links );
	}

	/**
	 * Show options on entry depending on its entities.
	 *
	 * @param array<string> $item The item.
	 *
	 * @return string
	 */
	private function get_item_options( array $item ): string {
		// add copy option.
		$output = '<a class="dashicons dashicons-admin-page copy-text-attr" href="#" data-text="' . esc_attr( $item['url'] . ' => ' . $item['log'] ) . '" data-copied-label="' . esc_attr__( 'Copied', 'external-files-in-media-library' ) . '" title="' . esc_attr__( 'Copy this entry in your clipboard', 'external-files-in-media-library' ) . '"></a>';

		// add delete option.
		if ( current_user_can( 'manage_options' ) ) {
			// create delete-URL.
			$url = add_query_arg(
				array(
					'action' => 'eml_log_delete_entry',
					'id'     => $item['id'],
					'nonce'  => wp_create_nonce( 'eml-log-delete-entry' ),
				),
				get_admin_url() . 'admin.php'
			);

			// create the dialog.
			$dialog = array(
				'className' => 'efml',
				'title'     => __( 'Delete log entry', 'external-files-in-media-library' ),
				'texts'     => array(
					'<p><strong>' . __( 'Are you sure you want to delete this log entry?', 'external-files-in-media-library' ) . '</strong></p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'location.href="' . $url . '";',
						'variant' => 'primary',
						'text'    => __( 'Yes', 'external-files-in-media-library' ),
					),
					array(
						'action'  => 'closeDialog();',
						'variant' => 'secondary',
						'text'    => __( 'No', 'external-files-in-media-library' ),
					),
				),
			);

			// format the dialog configuration.
			$dialog = wp_json_encode( $dialog );
			if ( ! $dialog ) {
				$dialog = '';
			}

			// add output.
			$output .= '<a class="dashicons dashicons-trash easy-dialog-for-wordpress" data-dialog="' . esc_attr( $dialog ) . '" href="' . esc_url( $url ) . '" title="' . esc_attr__( 'Delete entry', 'external-files-in-media-library' ) . '"></a>';
		}

		// get the corresponding external file object.
		if ( ! empty( $item['url'] ) ) {
			$external_file_obj = Files::get_instance()->get_file_by_url( $item['url'] );
			if ( $external_file_obj instanceof File ) {
				// get the edit URL.
				$edit_url = get_edit_post_link( $external_file_obj->get_id() );

				// only add if "edit_url" is set.
				if ( is_string( $edit_url ) ) {
					// link to the attachment edit page.
					$output .= '<a class="dashicons dashicons-edit" href="' . esc_url( $edit_url ) . '" title="' . esc_attr__( 'Edit this file', 'external-files-in-media-library' ) . '"></a>';
				}
			}
		}

		// return the output.
		return $output;
	}

	/**
	 * Show URL:
	 * - linked if it is a valid URL.
	 * - otherwise just show it.
	 *
	 * @param string $url The URL.
	 *
	 * @return string
	 */
	private function get_url( string $url ): string {
		// if string is not a valid URL just show it.
		if ( ! filter_var( $url, FILTER_VALIDATE_URL ) ) {
			return '<span title="' . esc_attr( $url ) . '">' . esc_html( url_shorten( $url, 50 ) ) . '</span>';
		}

		// if string starts with "file://" show also only this path.
		if ( str_starts_with( $url, 'file://' ) ) {
			return '<span title="' . esc_attr( $url ) . '">' . esc_html( url_shorten( $url, 50 ) ) . '</span>';
		}

		// return the linked, but shortened URL.
		return '<a href="' . esc_url( $url ) . '" target="_blank" title="' . esc_attr( $url ) . '">' . esc_html( url_shorten( $url, 50 ) ) . '</a>';
	}
}
