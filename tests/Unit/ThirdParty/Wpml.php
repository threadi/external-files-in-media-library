<?php
/**
 * Tests for the support of WPML.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ThirdParty;

use ExternalFilesInMediaLibrary\ExternalFiles\File;
use ExternalFilesInMediaLibrary\ExternalFiles\Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Import;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\SynchronizationTrait;
use ExternalFilesInMediaLibrary\Tests\TestServers;
use easyDirectoryListingForWordPress\Taxonomy;

/**
 * Object to test the support of WPML.
 *
 * WPML is simulated like it works in version 4.8.6 with its default settings ("Duplicate texts (alt, caption, title)
 * for all media to all languages" enabled for new content): while WordPress adds an attachment (action
 * "add_attachment"), it copies the attachment for each other language with the post meta "_wp_attachment_metadata", "_wp_attached_file" and "_wp_attachment_image_alt"
 * (see WPML_Media_Attachments_Duplication::create_duplicate_attachment() and
 * WPML_Model_Attachments::duplicate_post_meta_data()). The translations are returned via its API (the filters
 * "wpml_element_trid" and "wpml_get_element_translations").
 */
class Wpml extends externalFilesTests {
	use SynchronizationTrait;

	/**
	 * The translations of the simulated WPML: trid => language => attachment ID.
	 *
	 * @var array<int,array<string,int>>
	 */
	private array $translations = array();

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->translations = array();
		add_action( 'add_attachment', array( $this, 'duplicate_like_wpml' ) );
		add_filter( 'wpml_element_trid', array( $this, 'get_trid' ), 10, 2 );
		add_filter( 'wpml_get_element_translations', array( $this, 'get_translations' ), 10, 2 );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_action( 'add_attachment', array( $this, 'duplicate_like_wpml' ) );
		remove_filter( 'wpml_element_trid', array( $this, 'get_trid' ) );
		remove_filter( 'wpml_get_element_translations', array( $this, 'get_translations' ) );
		update_option( 'active_plugins', array() );
		parent::tear_down();
	}

	/**
	 * Enable the support of WPML like an active WPML does it.
	 *
	 * @return void
	 */
	private function enable_wpml(): void {
		update_option( 'active_plugins', array( 'sitepress-multilingual-cms/sitepress.php' ) );
		\ExternalFilesInMediaLibrary\ThirdParty\Wpml::get_instance()->init();
	}

	/**
	 * Copy a new attachment for the language "en" like WPML does it.
	 *
	 * @param int $attachment_id The ID of the new attachment.
	 *
	 * @return void
	 */
	public function duplicate_like_wpml( int $attachment_id ): void {
		// WPML removes all actions of "add_attachment" while it inserts its copy.
		$actions = $GLOBALS['wp_filter']['add_attachment'];
		unset( $GLOBALS['wp_filter']['add_attachment'] );
		$post = get_post( $attachment_id, ARRAY_A );
		$this->assertIsArray( $post );
		unset( $post['ID'] );
		$copy_id = wp_insert_post( $post );
		$GLOBALS['wp_filter']['add_attachment'] = $actions;
		$this->assertIsInt( $copy_id );

		// copy the post meta like WPML.
		foreach ( array( '_wp_attachment_metadata', '_wp_attached_file', '_wp_attachment_image_alt' ) as $meta_key ) {
			$value = get_post_meta( $attachment_id, $meta_key, true );
			if ( ! empty( $value ) ) {
				update_post_meta( $copy_id, $meta_key, $value );
			}
		}
		update_post_meta( $copy_id, 'wpml_media_processed', 1 );

		// save the translation.
		$this->translations[ $attachment_id ] = array(
			'de' => $attachment_id,
			'en' => $copy_id,
		);

		do_action( 'wpml_media_create_duplicate_attachment', $attachment_id, $copy_id );
	}

	/**
	 * Return the trid of the given attachment like the API of WPML.
	 *
	 * @param mixed $trid          The trid.
	 * @param mixed $attachment_id The attachment ID.
	 *
	 * @return mixed
	 */
	public function get_trid( mixed $trid, mixed $attachment_id ): mixed {
		foreach ( $this->translations as $group_id => $languages ) {
			if ( in_array( absint( $attachment_id ), $languages, true ) ) {
				return $group_id;
			}
		}
		return $trid;
	}

	/**
	 * Return the translations of the given trid like the API of WPML.
	 *
	 * @param mixed $translations The translations.
	 * @param mixed $trid         The trid.
	 *
	 * @return mixed
	 */
	public function get_translations( mixed $translations, mixed $trid ): mixed {
		if ( ! isset( $this->translations[ absint( $trid ) ] ) ) {
			return $translations;
		}
		$list = array();
		foreach ( $this->translations[ absint( $trid ) ] as $language => $attachment_id ) {
			$list[ $language ] = (object) array(
				'element_id'    => $attachment_id,
				'language_code' => $language,
				'original'      => 'de' === $language ? 1 : 0,
			);
		}
		return $list;
	}

	/**
	 * Import an external image and return it with its translation.
	 *
	 * @return array{0:File,1:int}
	 */
	private function import(): array {
		$server = TestServers::get( 'http', $this );
		$url    = TestServers::get_url( $server, '/files/example-red.jpg' );
		$this->assertTrue( Import::get_instance()->add_url( $url ) );
		$external_file_obj = Files::get_instance()->get_file_by_url( $url );
		$this->assertInstanceOf( File::class, $external_file_obj );
		$this->assertArrayHasKey( $external_file_obj->get_id(), $this->translations );
		return array( $external_file_obj, $this->translations[ $external_file_obj->get_id() ]['en'] );
	}

	/**
	 * Test that the translation of an imported file is the same external file.
	 *
	 * @return void
	 */
	public function test_translation_is_external_file(): void {
		$this->enable_wpml();
		list( $external_file_obj, $copy_id ) = $this->import();

		// the translation uses the external file.
		$copy = Files::get_instance()->get_file( $copy_id );
		$this->assertTrue( $copy->is_valid() );
		$this->assertSame( $external_file_obj->get_url( true ), $copy->get_url( true ) );
		$this->assertSame( wp_get_attachment_url( $external_file_obj->get_id() ), wp_get_attachment_url( $copy_id ) );
		$this->assertSame( wp_get_attachment_metadata( $external_file_obj->get_id() ), wp_get_attachment_metadata( $copy_id ) );

		// the URL leads to the original.
		$found = Files::get_instance()->get_file_by_url( $external_file_obj->get_url( true ) );
		$this->assertInstanceOf( File::class, $found );
		$this->assertSame( $external_file_obj->get_id(), $found->get_id() );
	}

	/**
	 * Test that the translation gets the texts of the original, if it has none, and keeps its own texts.
	 *
	 * @return void
	 */
	public function test_texts_of_translation(): void {
		$this->enable_wpml();
		$set_caption = static function ( File $external_file_obj ): void {
			wp_update_post(
				array(
					'ID'           => $external_file_obj->get_id(),
					'post_excerpt' => 'Beschriftung',
				)
			);
		};
		add_action( 'efml_after_file_save', $set_caption, 1 );
		try {
			list( $external_file_obj, $copy_id ) = $this->import();
		} finally {
			remove_action( 'efml_after_file_save', $set_caption, 1 );
		}
		$this->assertSame( 'Beschriftung', get_post( $copy_id )->post_excerpt ?? '' );

		// the translated caption stays, if the original is saved again (e.g. by a synchronization).
		wp_update_post(
			array(
				'ID'           => $copy_id,
				'post_excerpt' => 'Caption',
			)
		);
		do_action( 'efml_after_file_save', $external_file_obj, array(), $external_file_obj->get_url( true ) );
		$this->assertSame( 'Caption', get_post( $copy_id )->post_excerpt ?? '' );
	}

	/**
	 * Test that the translation is deleted with the original.
	 *
	 * @return void
	 */
	public function test_translation_is_deleted_with_original(): void {
		$this->enable_wpml();
		list( $external_file_obj, $copy_id ) = $this->import();
		wp_delete_attachment( $external_file_obj->get_id(), true );
		$this->assertNull( get_post( $copy_id ) );
	}

	/**
	 * Test that a translation with an own file stays, if the original is deleted.
	 *
	 * @return void
	 */
	public function test_translation_with_own_file_stays(): void {
		$this->enable_wpml();
		list( $external_file_obj, $copy_id ) = $this->import();
		update_post_meta( $copy_id, '_wp_attached_file', '2026/12/own-file.jpg' );
		delete_post_meta( $copy_id, EFML_POST_META_URL );
		do_action( 'efml_after_file_save', $external_file_obj, array(), $external_file_obj->get_url( true ) );
		$this->assertFalse( Files::get_instance()->get_file( $copy_id )->is_valid() );
		wp_delete_attachment( $external_file_obj->get_id(), true );
		$this->assertInstanceOf( \WP_Post::class, get_post( $copy_id ) );
	}

	/**
	 * Test that a translation, which WPML adds later (e.g. for a new language), is the same external file.
	 *
	 * @return void
	 */
	public function test_later_translation_is_external_file(): void {
		list( $external_file_obj ) = $this->import();
		$this->enable_wpml();

		// WPML adds the translation of an existing attachment.
		$this->duplicate_like_wpml( $external_file_obj->get_id() );
		$copy_id = $this->translations[ $external_file_obj->get_id() ]['en'];
		$this->assertTrue( Files::get_instance()->get_file( $copy_id )->is_valid() );
	}

	/**
	 * Test that synchronizations update the external file and its translation, and delete both, if the file has been
	 * deleted on the external source.
	 *
	 * @return void
	 */
	public function test_synchronization(): void {
		$this->enable_wpml();
		$server    = TestServers::get( 'ftp', $this );
		$directory = TestServers::create_directory( $server );
		$url       = TestServers::get_url( $server, $directory );
		$this->enable_synchronization();
		$term_id = Taxonomy::get_instance()->add( 'ftp', $url, TestServers::get_fields( $server ) );

		// first synchronization: the file and its translation.
		$this->run_sync( 'cron', $url, $term_id );
		$red = Files::get_instance()->get_file_by_url( $url . 'example-red.jpg' );
		$this->assertInstanceOf( File::class, $red );
		$copy_id = $this->translations[ $red->get_id() ]['en'];
		$this->assertTrue( Files::get_instance()->get_file( $copy_id )->is_valid() );
		$count = absint( wp_count_posts( 'attachment' )->inherit );

		// the changed file is updated, also its translation, no further attachments are added.
		touch( $server['root'] . $directory . 'example-red.jpg', time() + HOUR_IN_SECONDS );
		$this->run_sync( 'cron', $url, $term_id );
		$found = Files::get_instance()->get_file_by_url( $url . 'example-red.jpg' );
		$this->assertInstanceOf( File::class, $found );
		$this->assertSame( $red->get_id(), $found->get_id() );
		$this->assertTrue( Files::get_instance()->get_file( $copy_id )->is_valid() );
		$this->assertSame( $count, absint( wp_count_posts( 'attachment' )->inherit ) );

		// the deleted file is deleted with its translation.
		unlink( $server['root'] . $directory . 'example-red.jpg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink
		$this->run_sync( 'cron', $url, $term_id );
		$this->assertNull( get_post( $red->get_id() ) );
		$this->assertNull( get_post( $copy_id ) );
	}

	/**
	 * Test that the URL leads to the external file itself, also if the queries are filtered by the actual language
	 * (like WPML and Polylang do it) and if a translation has the URL in the index too (like the copies of Polylang).
	 *
	 * @return void
	 */
	public function test_url_leads_to_original(): void {
		$this->enable_wpml();
		list( $external_file_obj, $copy_id ) = $this->import();
		$url = $external_file_obj->get_url( true );

		// the translation has the URL in the index too.
		update_post_meta( $copy_id, \ExternalFilesInMediaLibrary\ExternalFiles\Url_Index::get_instance()->get_key( $url ), 1 );

		// the queries show only the translation, like in its language.
		$filter = static function ( string $where ) use ( $external_file_obj ): string {
			global $wpdb;
			return $where . $wpdb->prepare( " AND {$wpdb->posts}.ID != %d", $external_file_obj->get_id() );
		};
		add_filter( 'posts_where', $filter );
		try {
			$found = Files::get_instance()->get_file_by_url( $url );
		} finally {
			remove_filter( 'posts_where', $filter );
		}
		$this->assertInstanceOf( File::class, $found );
		$this->assertSame( $external_file_obj->get_id(), $found->get_id() );
	}
}
