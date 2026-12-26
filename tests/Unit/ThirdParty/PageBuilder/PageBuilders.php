<?php
/**
 * Tests for the support of editors and page builders.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ThirdParty\PageBuilder;

use ExternalFilesInMediaLibrary\ExternalFiles\Content_Files;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Index;
use ExternalFilesInMediaLibrary\ExternalFiles\Content_Urls;
use ExternalFilesInMediaLibrary\Tests\ContentFilesTrait;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\ThirdParty\PageBuilder\Elementor;
use ExternalFilesInMediaLibrary\ThirdParty\PageBuilder\Page_Builder_Base;
use ExternalFilesInMediaLibrary\ThirdParty\PageBuilder\ZionBuilder;
use ExternalFilesInMediaLibrary\ThirdParty\ThirdPartySupport;
use ReflectionProperty;

/**
 * Object to test the page builders. None of them is active during these tests, as their data must be readable anyway.
 */
class PageBuilders extends externalFilesTests {
	use ContentFilesTrait;

	/**
	 * Test that the names of the moved classes are still usable.
	 *
	 * @return void
	 */
	public function test_former_class_names(): void {
		foreach ( array( 'BlockEditor', 'Brizy', 'Elementor' ) as $name ) {
			$former_name = 'ExternalFilesInMediaLibrary\ThirdParty\\' . $name;
			$new_name    = 'ExternalFilesInMediaLibrary\ThirdParty\PageBuilder\\' . $name;
			$this->assertTrue( class_exists( $new_name ) );
			$this->assertTrue( class_exists( $former_name, false ) );
			$this->assertSame( $new_name::get_instance(), $former_name::get_instance() );
		}
	}

	/**
	 * Test the list of page builders.
	 *
	 * @return void
	 */
	public function test_list(): void {
		$builders = ThirdPartySupport::get_instance()->get_page_builders();
		$this->assertCount( 23, $builders );
		$this->assertArrayHasKey( 'block-editor', $builders );
		foreach ( $builders as $name => $builder ) {
			$this->assertInstanceOf( Page_Builder_Base::class, $builder );
			$this->assertNotSame( '', $builder->get_label() );
			$this->assertSame( $name, sanitize_key( $name ) );
		}

		// the defaults must be enough for page builders of other plugins.
		$builder = new class() extends Page_Builder_Base {};
		$post    = self::factory()->post->create_and_get();
		$this->assertFalse( $builder->is_used_by( $post ) );
		$this->assertFalse( $builder->is_active() );
		$this->assertSame( 'x', $builder->decode( 'x', 'y' ) );
		$this->assertSame( $post->ID, $builder->get_related_post_id( $post ) );
	}

	/**
	 * Return a content for each page builder: the post, its meta and the expected name.
	 *
	 * @return array<string,array{0:string,1:array<string,mixed>,2:array<string,mixed>}>
	 */
	public static function get_contents(): array {
		$url    = 'https://builder.example.net/image.jpg';
		$html   = '<p><img src="' . $url . '" alt=""></p>';
		$json   = (string) wp_json_encode( array( array( 'settings' => array( 'url' => $url ) ) ) );
		$nested = (string) wp_json_encode( array( 'tree_json_string' => $json ) );
		return array(
			'block editor'          => array( 'block-editor', array( 'post_content' => '<!-- wp:image -->' . $html . '<!-- /wp:image -->' ), array() ),
			'akash'                 => array( 'akash-visual-layout-builder', array(), array( '_akash_visual_layout_builder_enabled' => '1', '_akash_visual_layout_builder_html' => $html ) ),
			'avada'                 => array( 'avada-builder', array( 'post_content' => '[fusion_imageframe]' . $url . '[/fusion_imageframe]' ), array( 'fusion_builder_status' => 'active' ) ),
			'beaver builder'        => array( 'beaver-builder', array(), array( '_fl_builder_enabled' => '1', '_fl_builder_data' => array( 'm1' => (object) array( 'settings' => (object) array( 'photo_url' => $url ) ) ) ) ),
			'bold builder'          => array( 'bold-page-builder', array( 'post_content' => '[bt_bb_section background_image="' . $url . '"][/bt_bb_section]' ), array() ),
			'breakdance'            => array( 'breakdance', array(), array( '_breakdance_data' => $nested ) ),
			'bricks'                => array( 'bricks', array(), array( '_bricks_page_content_2' => array( array( 'settings' => array( 'image' => array( 'url' => $url ) ) ) ) ) ),
			'brizy'                 => array( 'brizy', array(), array( 'brizy_enabled' => '1', 'brizy' => array( 'brizy-post' => array( 'editor_data' => base64_encode( (string) wp_json_encode( array( 'bgImageSrc' => $url ) ) ) ) ) ) ),
			'divi 4'                => array( 'divi', array( 'post_content' => '[et_pb_section background_image="' . $url . '"][/et_pb_section]' ), array() ),
			'divi 5'                => array( 'divi', array( 'post_content' => '<!-- wp:divi/section {"image":{"url":"' . $url . '"}} --><!-- /wp:divi/section -->' ), array() ),
			'elementor'             => array( 'elementor', array(), array( '_elementor_edit_mode' => 'builder', '_elementor_data' => $json ) ),
			'enfold'                => array( 'enfold-layout-builder', array(), array( '_aviaLayoutBuilder_active' => 'active', '_aviaLayoutBuilderCleanData' => "[av_image src='" . $url . "'][/av_image]" ) ),
			'kubio'                 => array( 'kubio', array( 'post_content' => '<!-- wp:kubio/image {"url":"' . $url . '"} /-->' ), array() ),
			'live composer'         => array( 'live-composer', array(), array( 'dslc_code' => $json ) ),
			'nimble'                => array( 'nimble-page-builder', array( 'post_type' => 'nimble_post_type', 'post_title' => 'nimble___skp__post_page_1', 'post_content' => serialize( array( 'img' => $url ) ) ), array() ),
			'oxygen'                => array( 'oxygen', array(), array( '_oxygen_data' => $nested ) ),
			'post and page builder' => array( 'post-and-page-builder', array( 'post_content' => '<div class="boldgrid-section">' . $html . '</div>' ), array() ),
			'seedprod'              => array( 'seedprod', array( 'post_content_filtered' => $json ), array( '_seedprod_page' => '1' ) ),
			'siteorigin'            => array( 'page-builder-by-siteorigin', array(), array( 'panels_data' => array( 'widgets' => array( array( 'content' => $html ) ) ) ) ),
			'themify'               => array( 'themify-builder', array(), array( '_themify_builder_settings_json' => $json ) ),
			'visual composer'       => array( 'visual-composer', array(), array( 'vcv-pageContent' => rawurlencode( $json ) ) ),
			'wpbakery'              => array( 'wpbakery-page-builder', array( 'post_content' => '[vc_row][vc_raw_html]' . base64_encode( rawurlencode( $html ) ) . '[/vc_raw_html][/vc_row]' ), array() ),
			'wp page builder'       => array( 'wp-page-builder', array(), array( '_wppb_current_post_editor' => 'wppb_builder_activated', '_wppb_content' => $json ) ),
			'zion'                  => array( 'zion-builder', array(), array( '_zionbuilder_page_elements' => $json ) ),
		);
	}

	/**
	 * Test that files are found in the data of each page builder.
	 *
	 * @dataProvider get_contents
	 *
	 * @param string              $name The name of the page builder.
	 * @param array<string,mixed> $post The data of the post.
	 * @param array<string,mixed> $meta The post meta.
	 *
	 * @return void
	 */
	public function test_search( string $name, array $post, array $meta ): void {
		$post_id = self::factory()->post->create(
			wp_slash(
				array_merge(
					array(
						'post_type'    => 'page',
						'post_content' => '',
					),
					$post
				)
			)
		);
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		$this->scan_contents();
		$row = $this->get_entry( 'https://builder.example.net/image.jpg' );
		$this->assertIsArray( $row );
		$usage = Content_Index::get_instance()->get_usage( array( absint( $row['id'] ) ) )[ absint( $row['id'] ) ];
		$this->assertSame( $post_id, $usage[0]['object_id'] );
		$this->assertSame( $name, $usage[0]['builder'] );

		// the editor of WordPress is used, if the page builder is not active.
		wp_set_current_user( 1 );
		$post_obj = get_post( $post_id );
		if ( 'page' === $post_obj->post_type ) {
			$this->assertSame( get_edit_post_link( $post_id, 'raw' ), ThirdPartySupport::get_instance()->get_page_builders()[ $name ]->get_edit_url( $post_obj ) );
		}
	}

	/**
	 * Test that the parameter, which WPBakery adds to URLs, does not lead to a second entry.
	 *
	 * @return void
	 */
	public function test_wpbakery_parameter(): void {
		self::factory()->post->create( array( 'post_content' => '[vc_row css=".x{background-image: url(https://builder.example.net/a.jpg?id=12) !important;}"][vc_single_image custom_src="https://builder.example.net/a.jpg"][/vc_row]' ) );
		$this->scan_contents();
		$this->assertSame( array( 'https://builder.example.net/a.jpg' ), $this->get_urls() );
	}

	/**
	 * Test that data of a former page builder are not used.
	 *
	 * @return void
	 */
	public function test_former_page_builder(): void {
		$post_id = self::factory()->post->create( array( 'post_content' => 'text' ) );
		update_post_meta( $post_id, '_elementor_data', '[{"url":"https:\/\/builder.example.net\/former.jpg"}]' );
		$this->scan_contents();
		$this->assertSame( array(), $this->get_urls() );
	}

	/**
	 * Test the related post of Nimble.
	 *
	 * @return void
	 */
	public function test_nimble_related_post(): void {
		$post = self::factory()->post->create_and_get( array( 'post_title' => 'nimble___skp__post_page_39' ) );
		$this->assertSame( 39, ThirdPartySupport::get_instance()->get_page_builders()['nimble-page-builder']->get_related_post_id( $post ) );
	}

	/**
	 * Mark plugins as active.
	 *
	 * @param array<int,string> $plugin_files The files of the plugins.
	 *
	 * @return void
	 */
	private function activate_plugins( array $plugin_files ): void {
		add_filter( 'option_active_plugins', static fn( $plugins ) => array_merge( (array) $plugins, $plugin_files ) );
	}

	/**
	 * Return the names of all page builders.
	 *
	 * @return array<string,array{0:string}>
	 */
	public static function get_names(): array {
		$names = array_unique( array_column( self::get_contents(), 0 ) );
		return array_combine( $names, array_map( static fn( string $name ) => array( $name ), $names ) );
	}

	/**
	 * Test that each page builder has its own test data.
	 *
	 * @return void
	 */
	public function test_all_page_builders_are_tested(): void {
		$this->assertEqualsCanonicalizing( array_keys( ThirdPartySupport::get_instance()->get_page_builders() ), array_keys( self::get_names() ) );
	}

	/**
	 * Test that a page builder does not claim contents, which do not use it, and is detected as active by its plugin.
	 *
	 * @dataProvider get_names
	 *
	 * @param string $name The name of the page builder.
	 *
	 * @return void
	 */
	public function test_detection( string $name ): void {
		$builder = ThirdPartySupport::get_instance()->get_page_builders()[ $name ];
		$this->assertFalse( $builder->is_used_by( self::factory()->post->create_and_get( array( 'post_content' => '<p>Text about Elementor, Divi and [gallery].</p>' ) ) ) );
		$this->assertFalse( $builder->is_active() );

		// check each of its plugins, e.g. the free and the pro version.
		foreach ( $builder->get_plugin_files() as $plugin_file ) {
			$this->activate_plugins( array( $plugin_file ) );
			$this->assertTrue( $builder->is_active(), $plugin_file );
			remove_all_filters( 'option_active_plugins' );
		}
	}

	/**
	 * Test page builders, which are part of a theme: detected by the theme itself and by a child theme.
	 *
	 * @return void
	 */
	public function test_detection_of_themes(): void {
		$directory = trailingslashit( get_temp_dir() ) . 'efml-themes-' . wp_generate_password( 6, false );
		$names     = array();
		foreach ( ThirdPartySupport::get_instance()->get_page_builders() as $name => $builder ) {
			foreach ( $builder->get_theme_names() as $theme_name ) {
				$slug           = 'efml-' . sanitize_key( $theme_name );
				$names[ $slug ] = $name;
				wp_mkdir_p( $directory . '/' . $slug );
				wp_mkdir_p( $directory . '/' . $slug . '-child' );
				file_put_contents( $directory . '/' . $slug . '/style.css', "/*\nTheme Name: " . $theme_name . "\n*/" );
				file_put_contents( $directory . '/' . $slug . '/index.php', '<?php' );
				file_put_contents( $directory . '/' . $slug . '-child/style.css', "/*\nTheme Name: My Website\nTemplate: " . $slug . "\n*/" );
			}
		}
		$this->assertCount( 5, $names );
		$directories = $GLOBALS['wp_theme_directories'];
		register_theme_directory( $directory );
		wp_clean_themes_cache();

		foreach ( $names as $slug => $name ) {
			$builder = ThirdPartySupport::get_instance()->get_page_builders()[ $name ];
			foreach ( array( $slug, $slug . '-child' ) as $theme ) {
				$filter = static fn() => $theme;
				add_filter( 'stylesheet', $filter );
				$this->assertTrue( $builder->is_active(), $theme );
				remove_filter( 'stylesheet', $filter );
			}
			$this->assertFalse( $builder->is_active() );
		}

		// clean up.
		$GLOBALS['wp_theme_directories'] = $directories; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
		wp_clean_themes_cache();
		\ExternalFilesInMediaLibrary\Plugin\Helper::delete_directory_recursively( $directory . '/' );
	}

	/**
	 * Test the links to the editors of active page builders.
	 *
	 * @return void
	 */
	public function test_editor_links(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$post     = self::factory()->post->create_and_get();
		$builders = ThirdPartySupport::get_instance()->get_page_builders();
		$this->activate_plugins( array_merge( ...array_values( array_map( static fn( Page_Builder_Base $builder ) => $builder->get_plugin_files(), $builders ) ) ) );
		$this->assertSame( admin_url( 'post.php?post=' . $post->ID . '&action=elementor' ), $builders['elementor']->get_edit_url( $post ) );
		$this->assertSame( admin_url( 'post.php?post_id=' . $post->ID . '&action=zion_builder_active' ), $builders['zion-builder']->get_edit_url( $post ) );
		$this->assertSame( add_query_arg( 'fl_builder', '', get_permalink( $post ) ), $builders['beaver-builder']->get_edit_url( $post ) );
		$this->assertStringContainsString( 'et_fb=1', $builders['divi']->get_edit_url( $post ) );
		$this->assertStringContainsString( 'bricks=run', $builders['bricks']->get_builder_url( $post ) );

		// others use the link of WordPress.
		$this->assertSame( get_edit_post_link( $post->ID, 'raw' ), $builders['kubio']->get_edit_url( $post ) );
	}

	/**
	 * Test that files are found in all fields, own post types and global data of a page builder.
	 *
	 * @dataProvider get_contents
	 *
	 * @param string              $name The name of the page builder.
	 * @param array<string,mixed> $post The data of the post.
	 * @param array<string,mixed> $meta The post meta.
	 *
	 * @return void
	 */
	public function test_all_data( string $name, array $post, array $meta ): void {
		$builder  = ThirdPartySupport::get_instance()->get_page_builders()[ $name ];
		$expected = array( 'https://builder.example.net/image.jpg' );

		// add the other fields.
		$post_id = self::factory()->post->create( wp_slash( $post ) );
		foreach ( $meta as $key => $value ) {
			update_post_meta( $post_id, $key, wp_slash( $value ) );
		}
		foreach ( array_diff( $builder->get_meta_keys(), array_keys( $meta ) ) as $key ) {
			$expected[] = $url = 'https://builder.example.net/meta' . sanitize_key( $key ) . '.jpg';
			update_post_meta( $post_id, $key, array( 'css' => 'a{background:url(' . $url . ')}' ) );
		}

		// add a content in each of its post types.
		foreach ( array_diff( $builder->get_post_types(), array( 'wp_global_styles' ) ) as $post_type ) {
			$expected[] = $url = 'https://builder.example.net/type-' . $post_type . '.jpg';
			self::factory()->post->create(
				array(
					'post_type'    => $post_type,
					'post_content' => '<img src="' . $url . '">',
				)
			);
		}

		// add the global data.
		foreach ( $builder->get_option_names() as $option ) {
			$expected[] = $url = 'https://builder.example.net/option' . sanitize_key( $option ) . '.jpg';
			update_option( $option, array( 'background' => $url ) );
		}

		$this->scan_contents();
		sort( $expected );
		$this->assertSame( $expected, $this->get_urls() );

		// the global data are assigned to the page builder.
		foreach ( $builder->get_option_names() as $option ) {
			$row   = $this->get_entry( 'https://builder.example.net/option' . sanitize_key( $option ) . '.jpg' );
			$usage = Content_Index::get_instance()->get_usage( array( absint( $row['id'] ) ) )[ absint( $row['id'] ) ][0];
			$this->assertSame( array( 'option', $name, $option ), array( $usage['object_type'], $usage['builder'], $usage['source'] ) );
		}
	}

	/**
	 * Test that the original URLs are used in the editors of all page builders, but only for users with an editor.
	 *
	 * @return void
	 */
	public function test_editor_parameters(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$url = 'https://builder.example.net/editor.jpg';
		$this->deliver( $url );
		$parameters = array();
		foreach ( ThirdPartySupport::get_instance()->get_page_builders() as $builder ) {
			$parameters = array_merge( $parameters, $builder->get_editor_parameters() );
		}
		$this->assertGreaterThan( 20, count( $parameters ) );
		foreach ( $parameters as $parameter ) {
			$_GET = array( $parameter => '' );
			$this->assertSame( $url, Content_Urls::get_instance()->replace_in_page( $url ), $parameter );
		}

		// visitors with the same URL.
		wp_set_current_user( 0 );
		$this->assertNotSame( $url, Content_Urls::get_instance()->replace_in_page( $url ) );
		$_GET = array();
	}

	/**
	 * Test the decoding: only encoded values are changed.
	 *
	 * @return void
	 */
	public function test_decode(): void {
		$builders = ThirdPartySupport::get_instance()->get_page_builders();

		// Brizy: text, which only looks like base64, is kept.
		$text = str_repeat( 'abcd', 15 );
		$this->assertSame( $text, $builders['brizy']->decode( $text, 'brizy' ) );
		$this->assertSame( '{"a":"' . str_repeat( 'x', 40 ) . '"}', $builders['brizy']->decode( base64_encode( '{"a":"' . str_repeat( 'x', 40 ) . '"}' ), 'brizy' ) );

		// WPBakery: only the own code is encoded, and only in the content.
		$code    = base64_encode( rawurlencode( '<b>ü</b>' ) );
		$content = '[vc_raw_js]' . $code . '[/vc_raw_js][vc_column_text]' . $code . '[/vc_column_text]';
		$this->assertSame( '[vc_raw_js]<b>ü</b>[/vc_raw_js][vc_column_text]' . $code . '[/vc_column_text]', $builders['wpbakery-page-builder']->decode( $content, 'post_content' ) );
		$this->assertSame( $content, $builders['wpbakery-page-builder']->decode( $content, '_wpb_shortcodes_custom_css' ) );
		$this->assertSame( 'a.jpg?id=x b.jpg?id=5&w=3', $builders['wpbakery-page-builder']->decode( 'a.jpg?id=x b.jpg?id=5&w=3', 'x' ) );

		// Visual Composer: only its own field is encoded.
		$this->assertSame( 'a b', $builders['visual-composer']->decode( 'a%20b', 'vcv-pageContent' ) );
		$this->assertSame( 'a%20b', $builders['visual-composer']->decode( 'a%20b', 'post_content' ) );
	}

	/**
	 * Test the output of Elementor, which disables the output buffer of WordPress.
	 *
	 * @return void
	 */
	public function test_output_of_elementor(): void {
		$elementor = Elementor::get_instance();
		remove_action( 'wp_before_include_template', array( $elementor, 'enable_output_buffer' ), 1 );
		add_filter( 'wp_should_output_buffer_template_for_enhancement', '__return_false', 1 );

		// not without Elementor.
		$elementor->init();
		$this->assertFalse( has_action( 'wp_before_include_template', array( $elementor, 'enable_output_buffer' ) ) );

		// not without files to replace.
		$this->activate_plugins( array( 'elementor/elementor.php' ) );
		$elementor->init();
		$this->assertSame( 1, has_action( 'wp_before_include_template', array( $elementor, 'enable_output_buffer' ) ) );
		$elementor->enable_output_buffer();
		$this->assertFalse( apply_filters( 'wp_should_output_buffer_template_for_enhancement', true ) );

		// with a file.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->deliver( 'https://builder.example.net/elementor.jpg' );
		$elementor->enable_output_buffer();
		$this->assertTrue( apply_filters( 'wp_should_output_buffer_template_for_enhancement', true ) );
	}

	/**
	 * Test the output of Zion Builder, which does not use the output buffer of WordPress.
	 *
	 * @return void
	 */
	public function test_output_of_zion(): void {
		$zion = ZionBuilder::get_instance();
		remove_all_filters( 'zionbuilder/renderer/page_content' );
		$zion->init();
		$this->assertFalse( has_filter( 'zionbuilder/renderer/page_content' ) );

		$this->activate_plugins( array( 'zionbuilder/zionbuilder.php' ) );
		$zion->init();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$url = 'https://builder.example.net/zion.jpg';
		$id  = $this->deliver( $url );
		$this->assertSame( '<img src="' . Content_Urls::get_instance()->get_target( $id ) . '">', apply_filters( 'zionbuilder/renderer/page_content', '<img src="' . $url . '">' ) );
		$this->assertNull( apply_filters( 'zionbuilder/renderer/page_content', null ) );
	}

	/**
	 * Test that the page with the content of Nimble is used for caches, as visitors never see its own post.
	 *
	 * @return void
	 */
	public function test_changed_page_of_nimble(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$page_id = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$url     = 'https://builder.example.net/nimble.jpg';
		$this->create_external_image( $url );
		self::factory()->post->create(
			array(
				'post_type'    => 'nimble_post_type',
				'post_title'   => 'nimble___skp__post_page_' . $page_id,
				'post_content' => $url,
			)
		);
		$this->scan_contents();
		$changed = array();
		add_action(
			'efml_content_url_changed',
			static function ( array $post_ids, bool $is_global ) use ( &$changed ) {
				$changed = array( $post_ids, $is_global );
			},
			10,
			2
		);
		$this->assertTrue( Content_Files::get_instance()->run_action( absint( $this->get_entry( $url )['id'] ), Content_Files::ACTION_DELIVER ) );
		$this->assertSame( array( array( $page_id ), false ), $changed );
	}

	/**
	 * Test a page builder, which another plugin adds.
	 *
	 * @return void
	 */
	public function test_own_page_builder(): void {
		$builder = new class() extends Page_Builder_Base {
			/**
			 * The instance.
			 *
			 * @var self|null
			 */
			private static ?self $instance = null;

			/**
			 * Return the instance.
			 *
			 * @return self
			 */
			public static function get_instance(): self {
				self::$instance = self::$instance ?? new self();
				return self::$instance;
			}

			/**
			 * Return the label.
			 *
			 * @return string
			 */
			public function get_label(): string {
				return 'My Builder';
			}

			/**
			 * Return the fields.
			 *
			 * @return array<int,string>
			 */
			public function get_meta_keys(): array {
				return array( '_my_builder' );
			}
		};
		add_filter( 'efml_third_party_support', static fn( array $list ) => array_merge( $list, array( get_class( $builder ) ) ) );
		$property = new ReflectionProperty( ThirdPartySupport::class, 'page_builders' );
		$property->setValue( ThirdPartySupport::get_instance(), null );

		$post_id = self::factory()->post->create();
		update_post_meta( $post_id, '_my_builder', '<img src="https://builder.example.net/own.jpg">' );
		$this->scan_contents();
		$used = Content_Index::get_instance()->get_used_builders();

		// use the default list again before any assertion could end the test.
		$property->setValue( ThirdPartySupport::get_instance(), null );
		$this->assertSame( array( 'my-builder' ), $used );
		$this->assertSame( array( 'https://builder.example.net/own.jpg' ), $this->get_urls() );
	}
}
