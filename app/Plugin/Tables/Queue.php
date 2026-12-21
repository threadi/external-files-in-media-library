<?php
/**
 * This file contains the list of the queue of files, which will be imported, using WP_List_Table.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Tables;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\Plugin\Helper;
use ExternalFilesInMediaLibrary\Plugin\Request;
use ExternalFilesInMediaLibrary\Plugin\Settings;
use WP_List_Table;

/**
 * Initialize the log viewer.
 */
class Queue extends WP_List_Table {
	/**
	 * Override the parent columns method. Defines the columns to use in your listing table.
	 *
	 * @return array<string,string>
	 */
	public function get_columns(): array {
		return array(
			'options' => __( 'Options', 'external-files-in-media-library' ),
			'state'   => __( 'State', 'external-files-in-media-library' ),
			'date'    => __( 'Date', 'external-files-in-media-library' ),
			'type'    => __( 'Task', 'external-files-in-media-library' ),
			'url'     => __( 'URL', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return the state to filter the entries (empty for all).
	 *
	 * @return string
	 */
	private function get_state_filter(): string {
		return 1 === absint( Request::get( INPUT_GET, 'errors', FILTER_SANITIZE_NUMBER_INT ) ) ? 'error' : '';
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

		// get the queue object.
		$queue = \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue::get_instance();

		$per_page     = 50;
		$current_page = $this->get_pagenum();
		$total_items  = $queue->count_urls( $this->get_state_filter() );

		$this->set_pagination_args(
			array(
				'total_items' => $total_items,
				'per_page'    => $per_page,
			)
		);

		// get only the entries of the actual page, as the queue could contain many entries of import runs.
		$data = $queue->get_urls_page( $this->get_state_filter(), ( $current_page - 1 ) * $per_page, $per_page );

		$this->_column_headers = array( $columns, $hidden, $sortable );
		$this->items           = $data;
	}

	/**
	 * Define, which columns are hidden
	 *
	 * @return array<string,array<string,bool>>
	 */
	public function get_hidden_columns(): array {
		return array();
	}

	/**
	 * Define the sortable columns
	 *
	 * @return array<string,array<int,string|false>>
	 */
	public function get_sortable_columns(): array {
		return array( 'date' => array( 'date', false ) );
	}

	/**
	 * Define what data to show on each column of the table
	 *
	 * @param  array<string, string> $item        Data for single column.
	 * @param  string                $column_name - Current iterated column name.
	 *
	 * @return string
	 */
	public function column_default( $item, $column_name ): string {
		return match ( $column_name ) {
			'options' => $this->get_options( $item ),
			'date' => Helper::get_format_date_time( $item[ $column_name ] ),
			'state' => $this->get_state( $item[ $column_name ] ),
			'type' => $this->get_type( $item ),
			'url' => '<a href="' . esc_url( $item[ $column_name ] ) . '" target="_blank">' . esc_url( $item[ $column_name ] ) . '</a>',
			default => '',
		};
	}

	/**
	 * Add process-button on top of table.
	 *
	 * @param string $which The position.
	 * @return void
	 */
	public function extra_tablenav( $which ): void {
		if ( 'top' === $which ) {
			// define process-URL.
			$process_url = add_query_arg(
				array(
					'action' => 'eml_queue_process',
					'nonce'  => wp_create_nonce( 'eml-queue-process' ),
				),
				get_admin_url() . 'admin.php'
			);

			// create empty-dialog.
			$process_dialog = array(
				'className' => 'efml',
				'title'     => __( 'Process the queue now', 'external-files-in-media-library' ),
				'texts'     => array(
					'<p><strong>' . __( 'Are you sure you want to process the queue now?', 'external-files-in-media-library' ) . '</strong></p>',
					/* translators: %1$s will be replaced by a number, %2$s by a URL. */
					'<p>' . sprintf( __( 'Only max. %1$d entries will be processed according <a href="%2$s">to your setting</a>.', 'external-files-in-media-library' ), absint( get_option( 'eml_queue_limit' ) ), esc_url( Settings::get_instance()->get_url( 'eml_general' ) ) ) . '</p>',
					'<p>' . __( 'This might take some time. You have to be patient.', 'external-files-in-media-library' ) . '</p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'location.href="' . esc_url( $process_url ) . '";',
						'variant' => 'primary',
						'text'    => __( 'Yes, process the queue', 'external-files-in-media-library' ),
					),
					array(
						'action'  => 'closeDialog();',
						'variant' => 'secondary',
						'text'    => __( 'Cancel', 'external-files-in-media-library' ),
					),
				),
			);

			// format the dialog configuration.
			$dialog = wp_json_encode( $process_dialog );
			if ( ! $dialog ) {
				$dialog = '';
			}

			?>
			<a href="<?php echo esc_url( $process_url ); ?>" class="button button-secondary easy-dialog-for-wordpress<?php echo ( 0 === count( $this->items ) ? ' disabled' : '' ); ?>" data-dialog="<?php echo esc_attr( $dialog ); ?>"><?php echo esc_html__( 'Process queue', 'external-files-in-media-library' ); ?></a>
			<?php

			// define clear-URL.
			$clear_url = add_query_arg(
				array(
					'action' => 'eml_queue_clear',
					'nonce'  => wp_create_nonce( 'eml-queue-clear' ),
				),
				get_admin_url() . 'admin.php'
			);

			// create clear-dialog.
			$clear_dialog = array(
				'className' => 'efml',
				'title'     => __( 'Clear the queue now', 'external-files-in-media-library' ),
				'texts'     => array(
					'<p><strong>' . __( 'Are you sure you want to clear the queue now?', 'external-files-in-media-library' ) . '</strong></p>',
					'<p>' . __( 'Every entry in the queue will be deleted.', 'external-files-in-media-library' ) . '</p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'location.href="' . esc_url( $clear_url ) . '";',
						'variant' => 'primary',
						'text'    => __( 'Yes, clear the queue', 'external-files-in-media-library' ),
					),
					array(
						'action'  => 'closeDialog();',
						'variant' => 'secondary',
						'text'    => __( 'Cancel', 'external-files-in-media-library' ),
					),
				),
			);

			// format the dialog configuration.
			$dialog = wp_json_encode( $clear_dialog );
			if ( ! $dialog ) {
				$dialog = '';
			}

			?>
			<a href="<?php echo esc_url( $clear_url ); ?>" class="button button-secondary easy-dialog-for-wordpress<?php echo ( 0 === count( $this->items ) ? ' disabled' : '' ); ?>" data-dialog="<?php echo esc_attr( $dialog ); ?>"><?php echo esc_html__( 'Clear queue', 'external-files-in-media-library' ); ?></a>
			<?php

			// get all error entries.
			$errors = \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue::get_instance()->count_urls( 'error' );

			// define clear error URL.
			$clear_errors_url = add_query_arg(
				array(
					'action' => 'eml_queue_clear_errors',
					'nonce'  => wp_create_nonce( 'eml-queue-clear-errors' ),
				),
				get_admin_url() . 'admin.php'
			);

			// create clear error dialog.
			$clear_errors_dialog = array(
				'className' => 'efml',
				'title'     => __( 'Delete error entries in the queue now', 'external-files-in-media-library' ),
				'texts'     => array(
					'<p><strong>' . __( 'Are you sure you want to delete error entries in the queue now?', 'external-files-in-media-library' ) . '</strong></p>',
					'<p>' . __( 'Every entry with state "error" in the queue will be deleted.', 'external-files-in-media-library' ) . '</p>',
				),
				'buttons'   => array(
					array(
						'action'  => 'location.href="' . esc_url( $clear_errors_url ) . '";',
						'variant' => 'primary',
						'text'    => __( 'Yes, delete them', 'external-files-in-media-library' ),
					),
					array(
						'action'  => 'closeDialog();',
						'variant' => 'secondary',
						'text'    => __( 'Cancel', 'external-files-in-media-library' ),
					),
				),
			);

			// format the dialog configuration.
			$dialog = wp_json_encode( $clear_errors_dialog );
			if ( ! $dialog ) {
				$dialog = '';
			}

			?>
			<a href="<?php echo esc_url( $clear_errors_url ); ?>" class="button button-secondary easy-dialog-for-wordpress<?php echo ( 0 === $errors ? ' disabled' : '' ); ?>" data-dialog="<?php echo esc_attr( $dialog ); ?>"><?php echo esc_html__( 'Delete error entries', 'external-files-in-media-library' ); ?></a>
			<?php
		}
	}

	/**
	 * Message to be displayed when no items are available.
	 */
	public function no_items(): void {
		echo esc_html__( 'The queue for import external files in your media library is empty.', 'external-files-in-media-library' );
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
			default => '<span class="dashicons dashicons-admin-generic" title="' . esc_attr__( 'Will be processed', 'external-files-in-media-library' ) . '"></span>',
		};
	}

	/**
	 * Define filter for log table.
	 *
	 * @return array<string,string>
	 */
	protected function get_views(): array {
		// get main URL without the filter.
		$url = remove_query_arg( array( 'errors' ) );

		// get called error-parameter.
		$errors = absint( Request::get( INPUT_GET, 'errors', FILTER_SANITIZE_NUMBER_INT ) );

		// define initial list.
		$list = array(
			'all' => '<a href="' . esc_url( $url ) . '"' . ( 0 === $errors ? ' class="current"' : '' ) . '>' . esc_html__( 'All', 'external-files-in-media-library' ) . '</a>',
		);

		// add the filter for errors.
		$url            = add_query_arg( array( 'errors' => 1 ) );
		$list['errors'] = '<a href="' . esc_url( $url ) . '"' . ( 1 === $errors ? ' class="current"' : '' ) . '>' . esc_html__( 'Errors', 'external-files-in-media-library' ) . '</a>';

		// show deprecated warning for the old hook name.
		$list = apply_filters_deprecated( 'eml_queue_table_filter', array( $list ), '5.0.0', 'efml_queue_table_filter' );

		/**
		 * Filter the list before output.
		 *
		 * @since 2.0.0 Available since 2.0.0.
		 * @param array<string,string> $list List of filter.
		 */
		return apply_filters( 'efml_queue_table_filter', $list );
	}

	/**
	 * Return the task of a single entry (import or export).
	 *
	 * @param array<string,string> $item The item data.
	 *
	 * @return string
	 */
	private function get_type( array $item ): string {
		// get whether this is an export entry.
		$is_export = ! empty( $item['type'] ) && 'export' === $item['type'];

		// show the restore run or the sizes run of the entry.
		if ( ! empty( $item['type'] ) && in_array( $item['type'], array( 'localize', 'sizes', 'delete_local', 'working_copy', 'working_finish' ), true ) ) {
			$labels    = array(
				'localize'       => esc_html__( 'Restore', 'external-files-in-media-library' ),
				'sizes'          => esc_html__( 'Sizes', 'external-files-in-media-library' ),
				'delete_local'   => esc_html__( 'Local copies', 'external-files-in-media-library' ),
				'working_copy'   => esc_html__( 'Working copy', 'external-files-in-media-library' ),
				'working_finish' => esc_html__( 'Working copy', 'external-files-in-media-library' ),
			);
			$output    = $labels[ $item['type'] ] . '<br>' . \ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs::get_instance()->get_description( absint( $item['run_id'] ) );
			$edit_link = get_edit_post_link( absint( $item['attachment_id'] ) );
			if ( is_string( $edit_link ) ) {
				$output .= '<br><a href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Edit file', 'external-files-in-media-library' ) . '</a>';
			}
			return $output;
		}

		// show the deletion of exported files.
		if ( ! empty( $item['type'] ) && 'delete' === $item['type'] ) {
			$options = json_decode( (string) ( $item['options'] ?? '' ), true );
			$output  = esc_html__( 'Delete on external source', 'external-files-in-media-library' );
			if ( is_array( $options ) && ! empty( $options['files'] ) && is_array( $options['files'] ) ) {
				/* translators: %1$d will be replaced by a number. */
				$output .= '<br>' . esc_html( sprintf( _n( '%1$d file', '%1$d files', count( $options['files'] ), 'external-files-in-media-library' ), count( $options['files'] ) ) );
			}
			if ( is_array( $options ) && ! empty( $options['term_id'] ) ) {
				$term = get_term( absint( $options['term_id'] ), \easyDirectoryListingForWordPress\Taxonomy::get_instance()->get_name() );
				if ( $term instanceof \WP_Term ) {
					$output .= '<br>' . esc_html( $term->name );
				}
			}
			if ( ! empty( $item['attempts'] ) ) {
				/* translators: %1$d will be replaced by a number. */
				$output .= '<br>' . esc_html( sprintf( _n( '%1$d failed attempt', '%1$d failed attempts', (int) $item['attempts'], 'external-files-in-media-library' ), (int) $item['attempts'] ) );
			}
			return $output . $this->get_next_attempt( $item );
		}

		// show the import run of the entry.
		if ( ! empty( $item['run_id'] ) && ! $is_export ) {
			return esc_html__( 'Import', 'external-files-in-media-library' ) . '<br>' . \ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs::get_instance()->get_description( absint( $item['run_id'] ) );
		}

		// bail if this is not an export entry.
		if ( ! $is_export ) {
			return esc_html__( 'Import', 'external-files-in-media-library' );
		}

		// create the output for the export.
		$output = esc_html__( 'Export', 'external-files-in-media-library' );

		// add the export run of the entry.
		if ( ! empty( $item['run_id'] ) ) {
			$output .= '<br>' . \ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs::get_instance()->get_description( absint( $item['run_id'] ) );
		}

		// add the number of failed attempts and the time of the next attempt.
		if ( ! empty( $item['attempts'] ) ) {
			/* translators: %1$d will be replaced by a number. */
			$output .= '<br>' . esc_html( sprintf( _n( '%1$d failed attempt', '%1$d failed attempts', absint( $item['attempts'] ), 'external-files-in-media-library' ), absint( $item['attempts'] ) ) );
			$output .= $this->get_next_attempt( $item );
		}

		// add link to the attachment.
		$edit_link = get_edit_post_link( absint( $item['attachment_id'] ) );
		if ( is_string( $edit_link ) ) {
			$output .= '<br><a href="' . esc_url( $edit_link ) . '">' . esc_html__( 'Edit file', 'external-files-in-media-library' ) . '</a>';
		}

		// return the resulting output.
		return $output;
	}

	/**
	 * Return the time of the next attempt of a waiting export or deletion for the given entry.
	 *
	 * @param array<string,string> $item The item data.
	 *
	 * @return string
	 */
	private function get_next_attempt( array $item ): string {
		// bail if the entry does not wait for a further attempt.
		if ( empty( $item['attempts'] ) || 'new' !== ( $item['state'] ?? '' ) || ! empty( $item['run_id'] ) ) {
			return '';
		}

		// get the time.
		$time = \ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue::get_instance()->get_next_attempt_of_entry( absint( $item['id'] ) );

		// bail if it is due.
		if ( $time <= time() ) {
			return '';
		}

		/* translators: %1$s will be replaced by a date and time. */
		return '<br>' . esc_html( sprintf( __( 'Next attempt: %1$s', 'external-files-in-media-library' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $time ) ) );
	}

	/**
	 * Return list of options for a single entry.
	 *
	 * @param array<string,string> $item The item data.
	 *
	 * @return string
	 */
	private function get_options( array $item ): string {
		// collect the output.
		$output = '';

		// create delete-URL.
		$url = add_query_arg(
			array(
				'action' => 'eml_queue_delete_entry',
				'id'     => $item['id'],
				'nonce'  => wp_create_nonce( 'eml-queue-delete-entry' ),
			),
			get_admin_url() . 'admin.php'
		);

		// create the dialog.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Delete queue entry', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'Are you sure you want to delete this queue entry?', 'external-files-in-media-library' ) . '</strong><br>' . ( ! empty( $item['type'] ) && 'export' === $item['type'] ? __( 'The file will not be exported and stays a local file. You can export it any time again in the media library.', 'external-files-in-media-library' ) : ( ! empty( $item['type'] ) && 'localize' === $item['type'] ? __( 'The file will not be restored and stays an exported file. You can restore it any time again in the export settings.', 'external-files-in-media-library' ) : ( ! empty( $item['type'] ) && 'delete' === $item['type'] ? __( 'The files will not be deleted on the external source. Delete them there by hand.', 'external-files-in-media-library' ) : __( 'The URL will not be imported. You can add the URL any time again.', 'external-files-in-media-library' ) ) ) ) . '</p>',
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

		// add output for delete link.
		$output .= '<a class="dashicons dashicons-trash easy-dialog-for-wordpress" data-dialog="' . esc_attr( $dialog ) . '" href="' . esc_url( $url ) . '" title="' . esc_attr__( 'Delete entry', 'external-files-in-media-library' ) . '"></a>';

		// create delete-URL.
		$url = add_query_arg(
			array(
				'action' => 'eml_queue_process_entry',
				'id'     => $item['id'],
				'nonce'  => wp_create_nonce( 'eml-queue-process-entry' ),
			),
			get_admin_url() . 'admin.php'
		);

		// create the dialog.
		$dialog = array(
			'className' => 'efml',
			'title'     => __( 'Process queue entry', 'external-files-in-media-library' ),
			'texts'     => array(
				'<p><strong>' . __( 'Are you sure you want to process this queue entry now?', 'external-files-in-media-library' ) . '</strong><br>' . __( 'The URL will be imported as external file. You may be want to import this URL through the automatic import of the queue.', 'external-files-in-media-library' ) . '</p>',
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

		// add output for process now link.
		$output .= '<a class="dashicons dashicons-controls-play easy-dialog-for-wordpress" data-dialog="' . esc_attr( $dialog ) . '" href="' . esc_url( $url ) . '" title="' . esc_attr__( 'Process entry', 'external-files-in-media-library' ) . '"></a>';

		// return the list of options.
		return $output;
	}
}
