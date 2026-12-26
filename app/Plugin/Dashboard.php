<?php
/**
 * This file contains an object to show the state of this plugin as widget in the dashboard.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Plugin;

// prevent direct access.
defined( 'ABSPATH' ) || exit;

use easyDirectoryListingForWordPress\Directory_Listings;
use easyDirectoryListingForWordPress\Taxonomy;
use ExternalFilesInMediaLibrary\ExternalFiles\Export;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Queue;
use ExternalFilesInMediaLibrary\ExternalFiles\Extensions\Sync_Changed_Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import_Runs;
use ExternalFilesInMediaLibrary\ExternalFiles\Sync_Preview;
use ExternalFilesInMediaLibrary\ExternalFiles\Synchronization;
use ExternalFilesInMediaLibrary\Plugin\Admin\Directory_Listing;
use WP_Term;

/**
 * Object to show the state of this plugin as widget in the dashboard: what has to be done, what is running at the
 * moment, the synchronizations and the amount of files.
 *
 * It uses only saved values: no external source is requested to show the dashboard.
 */
class Dashboard {
	/**
	 * The ID of the widget.
	 *
	 * @var string
	 */
	public const WIDGET_ID = 'efml_dashboard_widget';

	/**
	 * The maximum number of synchronizations to show.
	 *
	 * @var int
	 */
	private const SYNC_LIMIT = 3;

	/**
	 * The maximum number of files, for which the sizes are calculated, if they are not cached.
	 *
	 * @var int
	 */
	private const SIZE_LIMIT = 1000;

	/**
	 * The data to show, collected before the widget is added.
	 *
	 * @var array{quickstart: bool, problems: array<int,array{text: string, url: string, label: string}>, notice: string, progress: array{percentage: int, text: string, waiting: int}, syncs: array<int,array{name: string, last: int, next: int, running: bool, paused: bool}>, sync_count: int, files: int, size: int|null}|null
	 */
	private ?array $data = null;

	/**
	 * Instance of actual object.
	 *
	 * @var ?Dashboard
	 */
	private static ?Dashboard $instance = null;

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
	 * @return Dashboard
	 */
	public static function get_instance(): Dashboard {
		if ( is_null( self::$instance ) ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Initialize this object.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function init(): void {
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
	}

	/**
	 * Add the widget to the dashboard, if there is something to show for the actual user.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function add_widget(): void {
		// bail if the user is not allowed to use external files.
		if ( ! current_user_can( EFML_CAP_NAME ) ) {
			return;
		}

		// collect the data.
		$this->data = $this->collect_data();

		$show = $this->is_useful( $this->data );
		/**
		 * Filter whether the widget of this plugin is shown in the dashboard for the actual user.
		 *
		 * By default, it is shown if the export or a synchronization is enabled, if something is running, if there is a
		 * problem or if there are no external files yet (for administrators, with the link to the quickstart).
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param bool $show True to show it.
		 */
		if ( ! apply_filters( 'efml_show_dashboard_widget', $show ) ) {
			return;
		}

		// add the styles.
		wp_enqueue_style(
			'efml-dashboard',
			Helper::get_plugin_url() . 'admin/dashboard.css',
			array(),
			Helper::get_file_version( Helper::get_plugin_dir() . 'admin/dashboard.css' )
		);

		// add the widget.
		wp_add_dashboard_widget( self::WIDGET_ID, __( 'External files', 'external-files-in-media-library' ), array( $this, 'render' ) );
	}

	/**
	 * Return whether the given data are worth to be shown.
	 *
	 * @param array{quickstart: bool, problems: array<int,array{text: string, url: string, label: string}>, notice: string, progress: array{percentage: int, text: string, waiting: int}, syncs: array<int,array{name: string, last: int, next: int, running: bool, paused: bool}>, sync_count: int, files: int, size: int|null} $data The data.
	 *
	 * @return bool
	 */
	private function is_useful( array $data ): bool {
		// show it, if the user has something to do, could start or if something is running.
		if ( $data['quickstart'] || ! empty( $data['problems'] ) || ! empty( $data['syncs'] ) || '' !== $data['progress']['text'] || $data['progress']['waiting'] > 0 ) {
			return true;
		}

		// otherwise only, if files are exported.
		return $this->is_export_used();
	}

	/**
	 * Return whether files are exported from this website to an external source.
	 *
	 * @return bool
	 */
	private function is_export_used(): bool {
		return Export::get_instance()->is_enabled() && ! empty( Export::get_instance()->get_export_terms() );
	}

	/**
	 * Return whether the actual user could manage the settings of this plugin.
	 *
	 * @return bool
	 */
	private function is_settings_user(): bool {
		return current_user_can( Settings::get_instance()->get_settings_obj()->get_capability() );
	}

	/**
	 * Collect the data for the actual user.
	 *
	 * @return array{quickstart: bool, problems: array<int,array{text: string, url: string, label: string}>, notice: string, progress: array{percentage: int, text: string, waiting: int}, syncs: array<int,array{name: string, last: int, next: int, running: bool, paused: bool}>, sync_count: int, files: int, size: int|null}
	 */
	private function collect_data(): array {
		$totals = Statistics::get_instance()->get_totals( self::SIZE_LIMIT );
		$terms  = $this->get_sync_terms();

		return array(
			'quickstart' => 0 === $totals['count'] && Setup::get_instance()->is_allowed() && ! $this->has_external_sources(),
			'problems'   => $this->get_problems( $terms ),
			'notice'     => Site_Copy::get_instance()->get_settings_hint(),
			'progress'   => $this->get_progress(),
			'syncs'      => $this->get_syncs( $terms ),
			'sync_count' => count( $terms ),
			'files'      => $totals['count'],
			'size'       => $totals['external_size'],
		);
	}

	/**
	 * Return whether at least one external source is saved.
	 *
	 * @return bool
	 */
	private function has_external_sources(): bool {
		return ! empty(
			get_terms(
				array(
					'taxonomy'   => Taxonomy::get_instance()->get_name(),
					'hide_empty' => false,
					'number'     => 1,
					'fields'     => 'ids',
				)
			)
		);
	}

	/**
	 * Return the external sources with enabled synchronization, which the actual user is allowed to use.
	 *
	 * @return array<int,WP_Term>
	 */
	private function get_sync_terms(): array {
		// bail if the synchronization is not enabled or the user is not allowed to use it.
		if ( 1 !== absint( get_option( 'eml_sync' ) ) || ! current_user_can( 'efml_cap_tools_sync' ) ) {
			return array();
		}

		// collect the allowed external sources.
		$list              = array();
		$directory_listing = Directory_Listing::get_instance();
		foreach ( Synchronization::get_instance()->get_sync_terms() as $term_id ) {
			$term = get_term( $term_id, Taxonomy::get_instance()->get_name() );
			if ( ! $term instanceof WP_Term || ! $directory_listing->is_source_allowed_for_current_user( $term_id ) || ! $directory_listing->is_service_of_source_allowed_for_current_user( $term_id ) ) {
				continue;
			}
			$list[] = $term;
		}

		// return the list.
		return $list;
	}

	/**
	 * Return the problems, which the actual user could solve.
	 *
	 * @param array<int,WP_Term> $sync_terms The external sources with enabled synchronization.
	 *
	 * @return array<int,array{text: string, url: string, label: string}>
	 */
	private function get_problems( array $sync_terms ): array {
		$problems = array();

		// new files could not be exported.
		if ( current_user_can( 'manage_options' ) && $this->is_export_used() ) {
			$problem = Export::get_instance()->get_export_sources_problem();
			if ( '' !== $problem ) {
				$problems[] = array(
					'text'  => __( 'New files in your media library are not exported at the moment.', 'external-files-in-media-library' ) . ' ' . $problem,
					'url'   => Directory_Listing::get_instance()->get_listing_url(),
					'label' => __( 'Check external sources', 'external-files-in-media-library' ),
				);
			}
		}

		// external sources, which could not be synchronized or not completely.
		foreach ( $sync_terms as $term ) {
			$name = '<em>' . esc_html( $term->name ) . '</em>';
			if ( false === Directory_Listings::get_instance()->get_directory_listing_object_by_name( (string) get_term_meta( $term->term_id, 'type', true ) ) ) {
				/* translators: %1$s will be replaced by the name of an external source. */
				$text = sprintf( __( '%1$s could not be synchronized, as the extension for its service is not active.', 'external-files-in-media-library' ), $name );
			} elseif ( ! empty( Synchronization::get_instance()->get_skipped_directories( $term->term_id ) ) ) {
				/* translators: %1$s will be replaced by the name of an external source. */
				$text = sprintf( __( 'Some subdirectories of %1$s could not be read during the last synchronization.', 'external-files-in-media-library' ), $name );
			} else {
				continue;
			}
			$is_testable = Connection_Test::get_instance()->is_available_for_source( $term->term_id );
			$problems[]  = array(
				'text'  => $text,
				'url'   => $is_testable ? Connection_Test::get_instance()->get_url( $term->term_id ) : Directory_Listing::get_instance()->get_listing_url(),
				'label' => $is_testable ? __( 'Check connection', 'external-files-in-media-library' ) : __( 'Check external sources', 'external-files-in-media-library' ),
			);
		}

		// changed files, which wait for the confirmation of a user.
		foreach ( $sync_terms as $term ) {
			$count = Sync_Preview::get_instance()->is_available( $term->term_id ) ? Sync_Changed_Files::get_instance()->count_unconfirmed( $term->term_id ) : 0;
			if ( $count > 0 ) {
				$problems[] = array(
					/* translators: %1$s will be replaced by a number, %2$s by the name of an external source. */
					'text'  => sprintf( _n( '%1$s changed file of %2$s must be confirmed.', '%1$s changed files of %2$s must be confirmed.', $count, 'external-files-in-media-library' ), number_format_i18n( $count ), '<em>' . esc_html( $term->name ) . '</em>' ),
					'url'   => Directory_Listing::get_instance()->get_listing_url(),
					'label' => __( 'Synchronize manually', 'external-files-in-media-library' ),
				);
			}
		}

		// the files of all users are only relevant for users, who could edit them.
		if ( current_user_can( 'upload_files' ) && current_user_can( 'edit_others_posts' ) ) {
			// files, whose export has failed.
			$count = current_user_can( 'efml_cap_tools_export' ) ? $this->count_failed_exports() : 0;
			if ( $count > 0 ) {
				$problems[] = array(
					/* translators: %1$s will be replaced by a number. */
					'text'  => sprintf( _n( '%1$s file could not be exported.', '%1$s files could not be exported.', $count, 'external-files-in-media-library' ), number_format_i18n( $count ) ),
					'url'   => $this->get_media_url( 'export-failed' ),
					'label' => __( 'Show files', 'external-files-in-media-library' ),
				);
			}

			// files, which are not available anymore.
			$count = $this->count_unavailable_files();
			if ( $count > 0 ) {
				$problems[] = array(
					/* translators: %1$s will be replaced by a number. */
					'text'  => sprintf( _n( '%1$s external file is not available on its external source.', '%1$s external files are not available on their external source.', $count, 'external-files-in-media-library' ), number_format_i18n( $count ) ),
					'url'   => $this->get_media_url( 'unavailable' ),
					'label' => __( 'Show files', 'external-files-in-media-library' ),
				);
			}
		}

		// new errors in the log.
		if ( $this->is_settings_user() ) {
			$count = Log::get_instance()->get_unseen_error_count();
			if ( $count > 0 ) {
				$problems[] = array(
					/* translators: %1$s will be replaced by a number. */
					'text'  => sprintf( _n( '%1$s new error in the log.', '%1$s new errors in the log.', $count, 'external-files-in-media-library' ), number_format_i18n( $count ) ),
					'url'   => add_query_arg( array( 'errors' => 1 ), Settings::get_instance()->get_url( 'eml_logs' ) ),
					'label' => __( 'Open log', 'external-files-in-media-library' ),
				);
			}
		}

		/**
		 * Filter the problems, which are shown in the widget in the dashboard.
		 *
		 * Do not request external sources here, as this would slow down the dashboard.
		 *
		 * @since 6.3.0 Available since 6.3.0.
		 * @param array<int,array{text: string, url: string, label: string}> $problems List of problems: the text (simple HTML is allowed), the URL to solve it (could be empty) and the label of its link.
		 */
		$filtered = apply_filters( 'efml_dashboard_problems', $problems );

		// return only complete entries.
		$list = array();
		foreach ( is_array( $filtered ) ? $filtered : array() as $problem ) { // @phpstan-ignore function.alreadyNarrowedType
			if ( is_array( $problem ) && ! empty( $problem['text'] ) ) { // @phpstan-ignore function.alreadyNarrowedType
				$list[] = array(
					'text'  => (string) $problem['text'],
					'url'   => (string) ( $problem['url'] ?? '' ), // @phpstan-ignore nullCoalesce.offset
					'label' => (string) ( $problem['label'] ?? '' ), // @phpstan-ignore nullCoalesce.offset
				);
			}
		}
		return $list;
	}

	/**
	 * Return the URL of the media library with the given filter for external files.
	 *
	 * @param string $filter The filter.
	 *
	 * @return string
	 */
	private function get_media_url( string $filter ): string {
		return add_query_arg(
			array(
				'mode'                              => 'list',
				'admin_filter_media_external_files' => $filter,
			),
			admin_url( 'upload.php' )
		);
	}

	/**
	 * Return the number of local files, whose export has failed.
	 *
	 * @return int
	 */
	private function count_failed_exports(): int {
		global $wpdb;
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT p.`ID`) FROM %i AS f INNER JOIN %i AS p ON p.`ID` = f.`post_id` AND p.`post_type` = %s AND p.`post_status` != %s LEFT JOIN %i AS u ON u.`post_id` = p.`ID` AND u.`meta_key` = %s WHERE f.`meta_key` = %s AND u.`post_id` IS NULL', $wpdb->postmeta, $wpdb->posts, 'attachment', 'trash', $wpdb->postmeta, EFML_POST_META_URL, 'efml_export_failed' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery
	}

	/**
	 * Return the number of external files, which have been marked as not available by the last check.
	 *
	 * @return int
	 */
	private function count_unavailable_files(): int {
		global $wpdb;
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT p.`ID`) FROM %i AS a INNER JOIN %i AS p ON p.`ID` = a.`post_id` AND p.`post_type` = %s AND p.`post_status` != %s INNER JOIN %i AS u ON u.`post_id` = p.`ID` AND u.`meta_key` = %s WHERE a.`meta_key` = %s AND a.`meta_value` != %s', $wpdb->postmeta, $wpdb->posts, 'attachment', 'trash', $wpdb->postmeta, EFML_POST_META_URL, EFML_POST_META_AVAILABILITY, '1' ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery
	}

	/**
	 * Return the progress of the running imports, exports etc. and the number of waiting entries in the queue.
	 *
	 * @return array{percentage: int, text: string, waiting: int}
	 */
	private function get_progress(): array {
		$import_runs_obj = Import_Runs::get_instance();
		$progress        = $import_runs_obj->get_progress();

		return array(
			'percentage' => $progress['total'] > 0 ? min( 100, (int) floor( $progress['done'] / $progress['total'] * 100 ) ) : 0,
			'text'       => $progress['runs'] > 0 ? $import_runs_obj->get_progress_text( $progress ) : '',
			'waiting'    => Queue::get_instance()->count_urls( 'new' ),
		);
	}

	/**
	 * Return the next synchronizations of the given external sources.
	 *
	 * @param array<int,WP_Term> $terms The external sources.
	 *
	 * @return array<int,array{name: string, last: int, next: int, running: bool, paused: bool}>
	 */
	private function get_syncs( array $terms ): array {
		// get the time of the next synchronization of each external source.
		$next = array();
		foreach ( empty( $terms ) ? array() : _get_cron_array() as $timestamp => $hooks ) {
			foreach ( $hooks['eml_sync'] ?? array() as $event ) {
				$term_id = absint( $event['args']['term_id'] ?? 0 );
				if ( ! isset( $next[ $term_id ] ) ) {
					$next[ $term_id ] = absint( $timestamp );
				}
			}
		}

		// sort them: the next ones first, then the ones without a planned synchronization.
		usort(
			$terms,
			static function ( WP_Term $a, WP_Term $b ) use ( $next ): int {
				return ( $next[ $a->term_id ] ?? PHP_INT_MAX ) <=> ( $next[ $b->term_id ] ?? PHP_INT_MAX );
			}
		);

		// collect the data of the first ones.
		$paused = Site_Copy::get_instance()->is_copy();
		$list   = array();
		foreach ( array_slice( $terms, 0, self::SYNC_LIMIT ) as $term ) {
			$list[] = array(
				'name'    => $term->name,
				'last'    => $this->get_last_sync( $term ),
				'next'    => $next[ $term->term_id ] ?? 0,
				'running' => '' !== Synchronization::get_instance()->get_running_problem( $term->term_id ),
				'paused'  => $paused,
			);
		}

		// return the list.
		return $list;
	}

	/**
	 * Return the time, when a file of the given external source has been synchronized last (0 if unknown).
	 *
	 * @param WP_Term $term The external source.
	 *
	 * @return int
	 */
	private function get_last_sync( WP_Term $term ): int {
		global $wpdb;
		return absint( $wpdb->get_var( $wpdb->prepare( 'SELECT MAX( CAST( m.`meta_value` AS UNSIGNED ) ) FROM %i AS r INNER JOIN %i AS m ON m.`post_id` = r.`object_id` AND m.`meta_key` = %s WHERE r.`term_taxonomy_id` = %d', $wpdb->term_relationships, $wpdb->postmeta, 'eml_synced_time', $term->term_taxonomy_id ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.SlowDBQuery
	}

	/**
	 * Show the widget.
	 *
	 * @since 6.3.0 Available since 6.3.0.
	 *
	 * @return void
	 */
	public function render(): void {
		// bail if no data are collected.
		if ( is_null( $this->data ) ) {
			return;
		}
		$data = $this->data;

		// show only the quickstart, if nothing is used yet.
		if ( $data['quickstart'] && empty( $data['problems'] ) ) {
			?>
			<p><?php echo esc_html__( 'You do not use any external files yet. The quickstart guides you step by step: import files, synchronize a directory or export your media files.', 'external-files-in-media-library' ); ?></p>
			<p><a class="button button-primary" href="<?php echo esc_url( Setup::get_instance()->get_url() ); ?>"><?php echo esc_html__( 'Open quickstart', 'external-files-in-media-library' ); ?></a></p>
			<?php
			return;
		}

		// show the parts.
		$this->render_notice( $data['notice'] );
		if ( '' === $data['notice'] || ! empty( $data['problems'] ) ) {
			$this->render_problems( $data['problems'] );
		}
		$this->render_progress( $data['progress'] );
		$this->render_syncs( $data['syncs'], $data['sync_count'] );
		$this->render_footer( $data['files'], $data['size'] );
	}

	/**
	 * Show the notice about a copy of the website.
	 *
	 * @param string $notice The notice.
	 *
	 * @return void
	 */
	private function render_notice( string $notice ): void {
		// bail if there is none.
		if ( '' === $notice ) {
			return;
		}

		?>
		<p class="efml-dashboard-state efml-dashboard-info"><span class="dashicons dashicons-info" aria-hidden="true"></span> <span><?php echo wp_kses_post( $notice ); ?></span></p>
		<?php
	}

	/**
	 * Show the problems or that everything is fine.
	 *
	 * @param array<int,array{text: string, url: string, label: string}> $problems The problems.
	 *
	 * @return void
	 */
	private function render_problems( array $problems ): void {
		// show that there is nothing to do.
		if ( empty( $problems ) ) {
			?>
			<p class="efml-dashboard-state efml-dashboard-ok"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span> <span><?php echo esc_html__( 'Everything is fine, there is nothing to do.', 'external-files-in-media-library' ); ?></span></p>
			<?php
			return;
		}

		?>
		<h3><?php echo esc_html__( 'To do', 'external-files-in-media-library' ); ?></h3>
		<ul>
			<?php
			foreach ( $problems as $problem ) {
				?>
				<li class="efml-dashboard-state efml-dashboard-problem"><span class="dashicons dashicons-warning" aria-hidden="true"></span> <span><?php echo wp_kses_post( $problem['text'] ); ?>
					<?php
					if ( '' !== $problem['url'] && '' !== $problem['label'] ) {
						?>
						<a href="<?php echo esc_url( $problem['url'] ); ?>"><?php echo esc_html( $problem['label'] ); ?></a>
						<?php
					}
					?>
				</span></li>
				<?php
			}
			?>
		</ul>
		<?php
	}

	/**
	 * Show what is running at the moment.
	 *
	 * @param array{percentage: int, text: string, waiting: int} $progress The progress.
	 *
	 * @return void
	 */
	private function render_progress( array $progress ): void {
		// bail if nothing is running.
		if ( '' === $progress['text'] && 0 === $progress['waiting'] ) {
			return;
		}

		?>
		<h3><?php echo esc_html__( 'Running at the moment', 'external-files-in-media-library' ); ?></h3>
		<?php

		// show the progress.
		if ( '' !== $progress['text'] ) {
			?>
			<p><progress value="<?php echo absint( $progress['percentage'] ); ?>" max="100" aria-label="<?php echo esc_attr__( 'Progress', 'external-files-in-media-library' ); ?>"></progress><?php echo esc_html( $progress['text'] ); ?></p>
			<?php
		}

		// show the queue.
		if ( $progress['waiting'] > 0 ) {
			/* translators: %1$s will be replaced by a number. */
			$text = sprintf( _n( '%1$s entry waits in the queue.', '%1$s entries wait in the queue.', $progress['waiting'], 'external-files-in-media-library' ), number_format_i18n( $progress['waiting'] ) );
			?>
			<p><?php echo esc_html( $text ); ?>
				<?php
				if ( $this->is_settings_user() ) {
					?>
					<a href="<?php echo esc_url( Settings::get_instance()->get_url( 'eml_queue_table' ) ); ?>"><?php echo esc_html__( 'Open queue', 'external-files-in-media-library' ); ?></a>
					<?php
				}
				?>
			</p>
			<?php
		}
	}

	/**
	 * Show the synchronizations.
	 *
	 * @param array<int,array{name: string, last: int, next: int, running: bool, paused: bool}> $syncs The synchronizations.
	 * @param int                                                                               $count The number of all synchronized external sources.
	 *
	 * @return void
	 */
	private function render_syncs( array $syncs, int $count ): void {
		// bail if there are none.
		if ( empty( $syncs ) ) {
			return;
		}

		?>
		<h3><?php echo esc_html__( 'Synchronizations', 'external-files-in-media-library' ); ?></h3>
		<table>
			<thead>
				<tr>
					<th scope="col"><?php echo esc_html__( 'External source', 'external-files-in-media-library' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Last', 'external-files-in-media-library' ); ?></th>
					<th scope="col"><?php echo esc_html__( 'Next', 'external-files-in-media-library' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				foreach ( $syncs as $sync ) {
					?>
					<tr>
						<th scope="row"><?php echo esc_html( $sync['name'] ); ?></th>
						<td><?php $this->render_time( $sync['last'], '-' ); ?></td>
						<td>
							<?php
							if ( $sync['running'] ) {
								echo esc_html__( 'is running', 'external-files-in-media-library' );
							} elseif ( $sync['paused'] ) {
								echo esc_html__( 'paused', 'external-files-in-media-library' );
							} else {
								$this->render_time( $sync['next'], __( 'not planned', 'external-files-in-media-library' ), true );
							}
							?>
						</td>
					</tr>
					<?php
				}
				?>
			</tbody>
		</table>
		<?php

		// show the link to the other external sources.
		if ( $count > count( $syncs ) ) {
			/* translators: %1$s will be replaced by a number. */
			$text = sprintf( __( 'Show all %1$s synchronized external sources', 'external-files-in-media-library' ), number_format_i18n( $count ) );
			?>
			<p><a href="<?php echo esc_url( Directory_Listing::get_instance()->get_listing_url() ); ?>"><?php echo esc_html( $text ); ?></a></p>
			<?php
		}
	}

	/**
	 * Show the given time relative to now, with the date and time as title.
	 *
	 * @param int    $time      The time (0 if it is unknown).
	 * @param string $unknown   The text to show, if it is unknown.
	 * @param bool   $is_future True, if the time is expected in the future.
	 *
	 * @return void
	 */
	private function render_time( int $time, string $unknown, bool $is_future = false ): void {
		// show the text, if the time is unknown.
		if ( 0 === $time ) {
			echo esc_html( $unknown );
			return;
		}

		// get the text.
		$difference = human_time_diff( $time );
		if ( ! $is_future ) {
			/* translators: %1$s will be replaced by a time difference, e.g. "5 minutes". */
			$text = sprintf( __( '%1$s ago', 'external-files-in-media-library' ), $difference );
		} elseif ( $time > time() ) {
			/* translators: %1$s will be replaced by a time difference, e.g. "5 minutes". */
			$text = sprintf( __( 'in %1$s', 'external-files-in-media-library' ), $difference );
		} elseif ( time() - $time < HOUR_IN_SECONDS ) {
			// the planned tasks of WordPress run with the next request.
			$text = __( 'now', 'external-files-in-media-library' );
		} else {
			/* translators: %1$s will be replaced by a time difference, e.g. "2 hours". */
			$text = sprintf( __( '%1$s overdue', 'external-files-in-media-library' ), $difference );
		}

		?>
		<time datetime="<?php echo esc_attr( gmdate( 'c', $time ) ); ?>" title="<?php echo esc_attr( Helper::get_format_date_time( gmdate( 'Y-m-d H:i:s', $time ) ) ); ?>"><?php echo esc_html( $text ); ?></time>
		<?php
	}

	/**
	 * Show the amount of files and the links.
	 *
	 * @param int      $files The number of external files.
	 * @param int|null $size  The size of the externally hosted files or null, if it is unknown.
	 *
	 * @return void
	 */
	private function render_footer( int $files, ?int $size ): void {
		/* translators: %1$s will be replaced by a number. */
		$text = sprintf( _n( '%1$s external file', '%1$s external files', $files, 'external-files-in-media-library' ), number_format_i18n( $files ) );

		// collect the links.
		$links = array(
			Directory_Listing::get_instance()->get_listing_url() => __( 'External sources', 'external-files-in-media-library' ),
		);
		if ( $this->is_settings_user() ) {
			$links[ Settings::get_instance()->get_url( 'eml_statistics' ) ] = __( 'Statistics', 'external-files-in-media-library' );
			$links[ Settings::get_instance()->get_url() ]                   = __( 'Settings', 'external-files-in-media-library' );
		}

		?>
		<div class="efml-dashboard-footer">
			<p>
				<?php
				if ( $files > 0 && current_user_can( 'upload_files' ) ) {
					?>
					<a href="<?php echo esc_url( $this->get_media_url( 'external' ) ); ?>"><?php echo esc_html( $text ); ?></a>
					<?php
				} else {
					echo esc_html( $text );
				}
				if ( ! is_null( $size ) && $size > 0 ) {
					/* translators: %1$s will be replaced by a file size, e.g. "8 GB". */
					echo esc_html( ' · ' . sprintf( __( '%1$s stored externally', 'external-files-in-media-library' ), (string) size_format( $size, 1 ) ) );
				}
				?>
			</p>
			<p>
				<?php
				$is_first = true;
				foreach ( $links as $url => $label ) {
					echo $is_first ? '' : ' | ';
					$is_first = false;
					?>
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?></a>
					<?php
				}
				?>
			</p>
		</div>
		<?php
	}
}
