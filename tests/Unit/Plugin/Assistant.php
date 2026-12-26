<?php
/**
 * Tests for class ExternalFilesInMediaLibrary\Plugin\Assistant.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Plugin;

use ExternalFilesInMediaLibrary\Plugin\Commands;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use ExternalFilesInMediaLibrary\Tests\Fakes\AI_Provider;
use WordPress\AiClient\AiClient;
use WP_REST_Request;

/**
 * Object to test functions in class ExternalFilesInMediaLibrary\Plugin\Assistant.
 */
class Assistant extends externalFilesTests {
	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		remove_all_filters( 'efml_assistant_use_ai' );
		remove_all_filters( 'efml_assistant_limit' );
		remove_all_filters( 'efml_assistant_models' );
		$_GET = array();
		parent::tear_down();
	}

	/**
	 * Return the object to test.
	 *
	 * @return \ExternalFilesInMediaLibrary\Plugin\Assistant
	 */
	private function get_object(): \ExternalFilesInMediaLibrary\Plugin\Assistant {
		return \ExternalFilesInMediaLibrary\Plugin\Assistant::get_instance();
	}

	/**
	 * Use an AI, which returns the given answer.
	 *
	 * @param string $answer The answer.
	 *
	 * @return void
	 */
	private function use_ai( string $answer ): void {
		if ( ! function_exists( 'wp_ai_client_prompt' ) ) {
			$this->markTestSkipped( 'AI is available since WordPress 7.0.' );
		}
		require_once trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Fakes/AI_Provider.php';
		if ( ! AiClient::defaultRegistry()->hasProvider( 'efml-test' ) ) {
			AiClient::defaultRegistry()->registerProvider( AI_Provider::class );
		}
		AI_Provider::$answer = $answer;
		AI_Provider::$prompt = '';
		add_filter( 'efml_assistant_use_ai', '__return_true' );
		add_filter( 'efml_assistant_models', static fn(): array => array( array( 'efml-test', 'efml-test-model' ) ) );
	}

	/**
	 * Test the search without AI.
	 *
	 * @return void
	 */
	public function test_without_ai(): void {
		$this->assertFalse( $this->get_object()->is_ai_available() );
		$result = $this->get_object()->ask( 'timeout' );
		$this->assertFalse( $result['ai'] );
		$this->assertSame( '', $result['answer'] );
		$this->assertSame( 'timeout', $result['entries'][0]->get_name() );
		$this->assertStringContainsString( 'eml_timeout', implode( '', array_column( $result['links'], 'url' ) ) );
	}

	/**
	 * Test an answer of the AI: only known entries and links are used, HTML is removed.
	 *
	 * @return void
	 */
	public function test_with_ai(): void {
		$this->use_ai( (string) wp_json_encode( array( 'answer' => 'Use the <script>alert(1)</script>export.', 'help' => array( 'offload', 'unknown' ), 'links' => array( 'https://example.com', 'setting-eml_export' ) ) ) );
		$result = $this->get_object()->ask( 'How do I move my files to the cloud?' );
		$this->assertTrue( $result['ai'], $result['notice'] );
		$this->assertSame( 'Use the export.', $result['answer'] );
		$this->assertCount( 1, $result['entries'] );
		$this->assertSame( 'offload', $result['entries'][0]->get_name() );
		$this->assertCount( 1, $result['links'] );
		$this->assertStringContainsString( 'esfw_highlight=eml_export', $result['links'][0]['url'] );

		// the AI gets the question and the knowledge, but no addresses of the website.
		$this->assertStringContainsString( 'How do I move my files to the cloud?', AI_Provider::$prompt );
		$this->assertStringContainsString( 'offload', AI_Provider::$prompt );
		$this->assertStringNotContainsString( (string) wp_parse_url( home_url(), PHP_URL_HOST ), AI_Provider::$prompt );
		$this->assertStringNotContainsString( (string) get_option( 'admin_email' ), AI_Provider::$prompt );
	}

	/**
	 * Test answers, which could not be read: the search is used instead.
	 *
	 * @return void
	 */
	public function test_with_broken_answer(): void {
		$this->use_ai( 'no JSON' );
		$result = $this->get_object()->ask( 'timeout' );
		$this->assertFalse( $result['ai'] );
		$this->assertNotEmpty( $result['notice'] );
		$this->assertSame( 'timeout', $result['entries'][0]->get_name() );
	}

	/**
	 * Test the limit of questions per hour.
	 *
	 * @return void
	 */
	public function test_limit(): void {
		$this->use_ai( '{"answer":"Yes.","help":[],"links":[]}' );
		add_filter( 'efml_assistant_limit', static fn(): int => 1 );
		$this->assertTrue( $this->get_object()->ask( 'Does it work?' )['ai'] );
		$this->assertFalse( $this->get_object()->ask( 'Does it work?' )['ai'] );
	}

	/**
	 * Test the REST endpoint and its permission.
	 *
	 * @return void
	 */
	public function test_rest(): void {
		$request = new WP_REST_Request( 'POST', '/external-files-in-media-library/v1/ask' );
		$request->set_param( 'question', 'timeout' );
		$response = rest_do_request( $request );
		$this->assertSame( 200, $response->get_status() );
		$this->assertStringContainsString( 'The server does not answer in time', $response->get_data()['html'] );

		// too short questions are not allowed.
		$request->set_param( 'question', 'a' );
		$this->assertSame( 400, rest_do_request( $request )->get_status() );

		// users without permission could not ask.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		$request->set_param( 'question', 'timeout' );
		$this->assertSame( 403, rest_do_request( $request )->get_status() );
	}

	/**
	 * Test the command palette: it offers to ask the help and only lists some help texts.
	 *
	 * @return void
	 */
	public function test_command_palette(): void {
		$request = new WP_REST_Request( 'GET', '/external-files-in-media-library/v1/pages' );
		$request->set_param( 'search', 'how do I export' );
		$result = Commands::get_instance()->get_pages_via_rest( $request );
		$entry  = end( $result );
		$this->assertSame( 'ask', $entry['value'] );
		$this->assertStringContainsString( 'efml_question=how%20do%20I%20export', $entry['url'] );
		$this->assertStringContainsString( 'efml_nonce=', $entry['url'] );

		$request->set_param( 'search', 'external files help' );
		$values = array_filter( array_column( Commands::get_instance()->get_pages_via_rest( $request ), 'value' ), static fn( string $value ): bool => str_starts_with( $value, 'help-' ) );
		$this->assertCount( 5, $values );
	}
}
