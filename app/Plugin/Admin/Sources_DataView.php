<?php
/**
 * File to describe the external sources for their DataView.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin\Admin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Helper;
use WP_Term;

/**
 * Object to describe the external sources for their DataView.
 *
 * The list itself is part of the package "easy-directory-listing-for-wordpress", which knows nothing about
 * synchronization and export. It is used since WordPress 7.0, older versions show the table with the same columns.
 */
class Sources_DataView {
	/**
	 * Instance of actual object.
	 *
	 * @var ?Sources_DataView
	 */
	private static ?Sources_DataView $instance = null;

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
	 * @return Sources_DataView
	 */
	public static function get_instance(): Sources_DataView {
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
		add_filter( 'efml_directory_listing_dataview_columns', array( $this, 'change_columns' ) );
		add_filter( 'efml_directory_listing_dataview_item', array( $this, 'change_item' ), 10, 2 );
		add_filter( 'efml_directory_listing_dataview_scope', array( $this, 'get_preferences_scope' ), 10, 0 );
		add_action( 'efml_directory_listing_dataview_scripts', array( Helper::class, 'enqueue_components_style' ) );
	}

	/**
	 * Return the tools with options for each external source.
	 *
	 * The columns are the same as in the table: a user, who is not allowed to use a tool, does not get its columns.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	private function get_tools(): array {
		return array(
			'synchronization' => array(
				'object'         => Synchronization::get_instance(),
				'files_column'   => 'synced_files',
				'hint_column'    => 'efml_sync_hint',
				'settings_label' => __( 'Synchronization settings', 'external-files-in-media-library' ),
				'files_label'    => __( 'Synchronized files', 'external-files-in-media-library' ),
			),
			'efml_export'     => array(
				'object'         => Export::get_instance(),
				'files_column'   => 'efml_export_files',
				'hint_column'    => 'efml_export_hint',
				'settings_label' => __( 'Export settings', 'external-files-in-media-library' ),
				'files_label'    => __( 'Exported files', 'external-files-in-media-library' ),
			),
		);
	}

	/**
	 * Return the positions of the actions: use it, manage it, check and open it, delete something.
	 *
	 * All other actions, e.g. from other plugins, are shown before the deletion (position 50). The deletion of the external source is always the last one.
	 *
	 * @return array<string,int>
	 */
	private function get_action_positions(): array {
		return array(
			'synchronize'              => 10,
			'synchronization_settings' => 20,
			'efml_export_settings'     => 21,
			'rename'                   => 22,
			'share'                    => 23,
			'access'                   => 24,
			'connection_test'          => 30,
			'platform'                 => 31,
			'export'                   => 32,
			'delete_files'             => 90,
		);
	}

	/**
	 * Use the same scope for the settings of the users as for the list of the services: it is removed during uninstallation.
	 *
	 * @return string
	 */
	public function get_preferences_scope(): string {
		return Services_DataView::PREFERENCES_SCOPE;
	}

	/**
	 * Change the columns: the options first, the number of files is shown together with them.
	 *
	 * @param array<string,array<string,mixed>> $columns The columns.
	 *
	 * @return array<string,array<string,mixed>>
	 */
	public function change_columns( array $columns ): array {
		$first = array();
		foreach ( $this->get_tools() as $column => $tool ) {
			// remove the column with the number of files.
			unset( $columns[ $tool['files_column'] ] );

			// add the possible states to filter the list.
			if ( isset( $columns[ $column ] ) ) {
				$columns[ $column ]['options'] = array(
					'on'          => __( 'On', 'external-files-in-media-library' ),
					'off'         => __( 'Off', 'external-files-in-media-library' ),
					'unavailable' => __( 'Not available', 'external-files-in-media-library' ),
				);
			}

			// move the columns to the beginning.
			$first += array_intersect_key( $columns, array_flip( array( $column, $tool['hint_column'] ) ) );
		}

		// return the resulting columns.
		return $first + $columns;
	}

	/**
	 * Change the data of an external source.
	 *
	 * @param array<string,mixed> $item The data.
	 * @param WP_Term             $term The external source.
	 *
	 * @return array<string,mixed>
	 */
	public function change_item( array $item, WP_Term $term ): array {
		// add the logo of the service.
		$item['icon'] = 'efml-service-icon efml-' . sanitize_html_class( (string) get_term_meta( $term->term_id, 'type', true ) );

		// filter by the service only, without the infos about the sharing and the access.
		$infos = array_filter( array( Source_Sharing::get_instance()->get_info_html( $term->term_id ), Access_Dialog::get_instance()->get_info_html( $term->term_id ) ) );
		if ( ! empty( $infos ) && isset( $item['cells']['type'] ) ) {
			$item['cells']['type']['value'] = trim( wp_strip_all_tags( str_replace( $infos, '', (string) $item['cells']['type']['html'] ) ) );
		}

		// load the dialog to share it.
		if ( isset( $item['actions']['share'] ) ) {
			$item['actions']['share'] = array(
				'label'   => __( 'Share', 'external-files-in-media-library' ),
				'request' => $this->get_request( 'efml_get_sharing_dialog', 'efml-sharing', $term->term_id ),
				'loading' => $this->get_loading_texts(),
			);
		}

		// load the dialog to set the access to its files.
		if ( isset( $item['actions']['access'] ) ) {
			$item['actions']['access'] = array(
				'label'   => Access_Dialog::get_instance()->get_action_label(),
				'request' => $this->get_request( 'efml_get_access_dialog', Access_Dialog::NONCE, $term->term_id ),
				'loading' => $this->get_loading_texts(),
			);
		}

		// sort by the timestamp instead of the formatted date.
		if ( isset( $item['cells']['date'] ) ) {
			$item['cells']['date']['value'] = absint( get_term_meta( $term->term_id, 'date', true ) );
		}

		// the name of the external source is already the link to open it.
		if ( ! empty( $item['url'] ) ) {
			unset( $item['actions']['connect'] );
		}

		// use a unique name, as there is also a column "Export".
		if ( isset( $item['actions']['export'] ) ) {
			$item['actions']['export']['label'] = __( 'Export as JSON', 'external-files-in-media-library' );
		}

		// show no options and files, if it is only shared with the user: only its owner could change them.
		if ( ! Directory_Listing::get_instance()->is_source_allowed_for_current_user( $term->term_id ) ) {
			foreach ( $this->get_tools() as $column => $tool ) {
				unset( $item['cells'][ $tool['files_column'] ] );
				foreach ( array( $column, $tool['hint_column'] ) as $name ) {
					if ( isset( $item['cells'][ $name ] ) ) {
						$item['cells'][ $name ] = $this->get_hint();
					}
				}
			}
			return $this->sort_actions( $item );
		}

		// add the state and the options of each tool, which the user is allowed to use.
		$deletions = array();
		foreach ( $this->get_tools() as $column => $tool ) {
			foreach ( array( $column, $tool['hint_column'] ) as $name ) {
				if ( ! isset( $item['cells'][ $name ] ) ) {
					continue;
				}

				// get the state and move its actions to the other actions.
				$cell             = $tool['object']->get_dataview_cell( $term->term_id );
				$item['actions'] += $cell['actions'] ?? array();
				unset( $cell['actions'] );
				$item['cells'][ $name ] = $cell;

				// add the settings also as action, as the user could hide the column.
				if ( isset( $cell['state']['request'] ) ) {
					$item['actions'][ $column . '_settings' ] = array_merge( $cell['state'], array( 'label' => $tool['settings_label'] ) );
				}
			}

			// bail if the number of files is not requested.
			if ( ! isset( $item['cells'][ $column ], $item['cells'][ $tool['files_column'] ] ) ) {
				continue;
			}
			unset( $item['cells'][ $tool['files_column'] ] );

			// add the files: the first link shows them, the second deletes them, others are added via hook.
			foreach ( $tool['object']->get_dataview_files( $term->term_id ) as $index => $html ) {
				if ( 0 === $index ) {
					$count                               = absint( wp_strip_all_tags( $html ) );
					$item['cells'][ $column ]['links'][] = array(
						'html'  => $html,
						/* translators: %1$s will be replaced by a number. */
						'label' => sprintf( _n( '%1$s file', '%1$s files', $count, 'external-files-in-media-library' ), number_format_i18n( $count ) ),
					);
					continue;
				}
				if ( 1 === $index ) {
					$deletions[ $tool['files_label'] ] = $html;
					continue;
				}
				$item['actions'][ $tool['files_column'] . '_' . $index ] = $html;
			}
		}

		// add a single action to delete files.
		if ( ! empty( $deletions ) ) {
			$item['actions']['delete_files'] = $this->get_delete_files_action( $deletions );
		}

		// return the resulting data.
		return $this->sort_actions( $item );
	}

	/**
	 * Add the position to each action.
	 *
	 * @param array<string,mixed> $item The data of an external source.
	 *
	 * @return array<string,mixed>
	 */
	private function sort_actions( array $item ): array {
		foreach ( array_intersect_key( $this->get_action_positions(), $item['actions'] ) as $name => $position ) {
			$action                               = $item['actions'][ $name ];
			$item['actions'][ $name ]             = is_array( $action ) ? $action : array( 'html' => $action );
			$item['actions'][ $name ]['position'] = $position;
		}
		return $item;
	}

	/**
	 * Return the action to delete the files of an external source: the user chooses which, if there are synchronized and exported files.
	 *
	 * @param array<string,string> $deletions The links to delete them as HTML code with their labels as index.
	 *
	 * @return array<string,mixed>
	 */
	private function get_delete_files_action( array $deletions ): array {
		// use the only link, its dialog names the files.
		$label = __( 'Delete files', 'external-files-in-media-library' );
		if ( 1 === count( $deletions ) ) {
			return array(
				'html'  => (string) reset( $deletions ),
				'label' => $label,
			);
		}

		// let the user choose, each button opens the dialog to confirm it.
		$buttons = array();
		foreach ( $deletions as $files_label => $html ) {
			$link      = \easyDirectoryListingForWordPress\Sources_DataView::get_instance()->get_link( $html );
			$buttons[] = array(
				'action'  => 'efml_create_dialog(' . Helper::get_json( array( 'detail' => $link['dialog'] ) ) . ');',
				'variant' => 'secondary',
				'text'    => $files_label,
			);
		}
		$buttons[] = array(
			'action'  => 'closeDialog();',
			'variant' => 'tertiary',
			'text'    => __( 'Cancel', 'external-files-in-media-library' ),
		);
		return array(
			'label'  => $label,
			'dialog' => array(
				'className' => 'efml',
				'title'     => $label,
				'texts'     => array(
					'<p>' . __( 'Which files do you want to delete? You have to confirm it in the next step.', 'external-files-in-media-library' ) . '</p>',
				),
				'buttons'   => $buttons,
			),
		);
	}

	/**
	 * Return the data for a tool, which is not available for an external source.
	 *
	 * @param string              $label The state (empty, if nothing should be shown).
	 * @param array<string,mixed> $dialog The dialog, which explains it.
	 *
	 * @return array<string,mixed>
	 */
	public function get_hint( string $label = '', array $dialog = array() ): array {
		$cell = array(
			'html'  => '',
			'value' => 'unavailable',
		);
		if ( '' !== $label ) {
			$cell['hint'] = array(
				'label'  => $label,
				'dialog' => $dialog,
			);
		}
		return $cell;
	}

	/**
	 * Return the data for a tool, which could be switched on and off: its state opens its settings.
	 *
	 * @param bool   $enabled True if it is switched on.
	 * @param string $label The label for the state, if it is switched on (optional).
	 * @param string $action The name of the AJAX action, which returns the dialog with the settings.
	 * @param string $nonce The name of its nonce.
	 * @param int    $term_id The ID of the external source.
	 *
	 * @return array<string,mixed>
	 */
	public function get_state( bool $enabled, string $label, string $action, string $nonce, int $term_id ): array {
		$label = '' !== $label ? $label : __( 'On', 'external-files-in-media-library' );
		return array(
			'html'  => '',
			'value' => $enabled ? 'on' : 'off',
			'state' => array(
				'label'   => $enabled ? $label : __( 'Off', 'external-files-in-media-library' ),
				'request' => $this->get_request( $action, $nonce, $term_id ),
				'loading' => $this->get_loading_texts(),
			),
		);
	}

	/**
	 * Return the texts, which are shown until a dialog is loaded.
	 *
	 * @return array<string,string>
	 */
	private function get_loading_texts(): array {
		return array(
			'title' => __( 'Loading ..', 'external-files-in-media-library' ),
			'text'  => __( 'Please wait for a moment.', 'external-files-in-media-library' ),
		);
	}

	/**
	 * Return the parameters of an AJAX request for an external source.
	 *
	 * @param string $action The name of the AJAX action.
	 * @param string $nonce The name of its nonce.
	 * @param int    $term_id The ID of the external source.
	 *
	 * @return array<string,int|string>
	 */
	private function get_request( string $action, string $nonce, int $term_id ): array {
		return array(
			'action'  => $action,
			'nonce'   => wp_create_nonce( $nonce ),
			'term_id' => $term_id,
		);
	}
}
