<?php
/**
 * Tests for the connection to Dropbox via OAuth.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\Services;

use ExternalFilesInMediaLibrary\Services\DropBox;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;
use WP_Error;

/**
 * Object to test the connection to Dropbox via OAuth.
 */
class DropboxOAuth extends externalFilesTests {
	/**
	 * The requests to the OAuth server (their body).
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $requests = array();

	/**
	 * The answer of the OAuth server.
	 *
	 * @var string|WP_Error
	 */
	private string|WP_Error $answer = '';

	/**
	 * Prepare each test.
	 *
	 * @return void
	 */
	public function set_up(): void {
		parent::set_up();
		$this->requests = array();
		$this->answer   = '{"access_token":"new-token","refresh_token":"refresh","expires_in":14400}';
		$this->replace_http_mock( array( $this, 'answer_request' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		update_option( 'eml_dropbox_credentials_vault', 'global' );
		update_option( 'efml_dropbox_access_tokens', '' );
	}

	/**
	 * Cleanup after each test.
	 *
	 * @return void
	 */
	public function tear_down(): void {
		$this->restore_http_mock( array( $this, 'answer_request' ) );
		set_query_var( 'efml-' . DropBox::get_instance()->get_name() . '-oauth', '' );
		parent::tear_down();
	}

	/**
	 * Answer the requests to the OAuth server.
	 *
	 * @param mixed               $response The response.
	 * @param array<string,mixed> $args     The arguments.
	 * @param string              $url      The URL.
	 *
	 * @return array<string,mixed>|WP_Error
	 */
	public function answer_request( mixed $response, array $args, string $url ): array|WP_Error {
		$this->assertSame( 'https://api.dropbox.com/oauth2/token', $url );
		$this->requests[] = $args['body'];
		return $this->answer instanceof WP_Error ? $this->answer : self::get_http_response( $url, 200, array(), $this->answer );
	}

	/**
	 * Start the connection via the dialog and return the response.
	 *
	 * @param array<string,string> $request The values of the dialog.
	 *
	 * @return array<string,mixed>
	 */
	private function connect( array $request = array( 'api_key' => 'my-key', 'api_secret' => 'my-secret' ) ): array {
		$request['nonce'] = wp_create_nonce( 'efml-dropbox-save-access-token' );
		return (array) $this->call_ajax( array( DropBox::get_instance(), 'add_connection_by_ajax' ), $request )['json'];
	}

	/**
	 * Return from Dropbox with the given parameters. Returns the redirect (empty, if there is none).
	 *
	 * @param array<string,string> $get The parameters.
	 *
	 * @return string
	 */
	private function return_from_dropbox( array $get ): string {
		set_query_var( 'efml-' . DropBox::get_instance()->get_name() . '-oauth', '1' );
		$template = 'original-template';
		$redirect = $this->call_request(
			static function () use ( &$template ): void {
				$template = DropBox::get_instance()->check_for_oauth_return_url( 'original-template' );
			},
			$get
		)['redirect'];

		// without redirect the request ends with a 404 page.
		if ( is_null( $redirect ) ) {
			$this->assertNotSame( 'original-template', $template );
			$this->assertTrue( is_404() );
		}
		return (string) $redirect;
	}

	/**
	 * The complete connection: the dialog, the way via Dropbox and the saved token.
	 *
	 * @return void
	 */
	public function test_connection(): void {
		// start it.
		$response = $this->connect();
		$this->assertTrue( $response['success'] );
		$this->assertStringStartsWith( 'https://www.dropbox.com/oauth2/authorize?', $response['data']['url'] );
		parse_str( (string) wp_parse_url( $response['data']['url'], PHP_URL_QUERY ), $query );
		$this->assertSame( 'my-key', $query['client_id'] );
		$this->assertSame( 'offline', $query['token_access_type'] );
		$this->assertSame( 32, strlen( (string) $query['state'] ) );
		$this->assertStringNotContainsString( 'my-secret', $response['data']['url'] );

		// return from Dropbox.
		$this->assertNotSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => (string) $query['state'] ) ) );
		$this->assertCount( 1, $this->requests );
		$this->assertSame( 'abc', $this->requests[0]['code'] );
		$this->assertSame( 'my-key', $this->requests[0]['client_id'] );
		$this->assertSame( 'my-secret', $this->requests[0]['client_secret'] );
		$this->assertSame( $query['redirect_uri'], $this->requests[0]['redirect_uri'] );

		// the token is saved encrypted.
		$this->assertSame( 'new-token', DropBox::get_instance()->get_access_token()['access_token'] );
		$this->assertStringNotContainsString( 'new-token', (string) get_option( 'efml_dropbox_access_tokens' ) );

		// the state is only valid once.
		$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => (string) $query['state'] ) ) );
		$this->assertCount( 1, $this->requests );
	}

	/**
	 * Foreign or incomplete answers are ignored: nobody could connect the website with a foreign account.
	 *
	 * @return void
	 */
	public function test_foreign_answers(): void {
		// other pages are not changed.
		$this->assertSame( 'page', DropBox::get_instance()->check_for_oauth_return_url( 'page' ) );

		// without a started connection.
		$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => '' ) ) );
		$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc' ) ) );

		// with a wrong state or without code.
		parse_str( (string) wp_parse_url( $this->connect()['data']['url'], PHP_URL_QUERY ), $query );
		$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => 'wrong' ) ) );
		$this->assertSame( '', $this->return_from_dropbox( array( 'state' => (string) $query['state'] ) ) );

		// as another user.
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => (string) $query['state'] ) ) );
		wp_set_current_user( 0 );
		$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => (string) $query['state'] ) ) );

		$this->assertSame( array(), $this->requests );
		$this->assertSame( array(), DropBox::get_instance()->get_access_token() );
	}

	/**
	 * Errors of the OAuth server do not save a token.
	 *
	 * @return void
	 */
	public function test_errors_of_server(): void {
		foreach ( array( new WP_Error( 'http', 'Not reachable' ), '', '{"error":"invalid_grant"}' ) as $answer ) {
			$this->answer = $answer;
			parse_str( (string) wp_parse_url( $this->connect()['data']['url'], PHP_URL_QUERY ), $query );
			$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => (string) $query['state'] ) ) );
			$this->assertSame( array(), DropBox::get_instance()->get_access_token() );
		}
		$this->assertCount( 3, $this->requests );
	}

	/**
	 * The connection of the website could only be changed by administrators, with both values of the app.
	 *
	 * @return void
	 */
	public function test_permissions(): void {
		foreach ( array( array(), array( 'api_key' => 'my-key' ), array( 'api_secret' => 'my-secret' ) ) as $request ) {
			$response = $this->connect( $request );
			$this->assertFalse( $response['success'] );
			$this->assertStringContainsString( 'API credentials', $response['data']['detail']['texts'][0] );
		}

		// as editor, who could use external files.
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$editor->add_cap( EFML_CAP_NAME );
		wp_set_current_user( $editor->ID );
		$response = $this->connect();
		$this->assertFalse( $response['success'] );
		$this->assertStringContainsString( 'administrator', $response['data']['detail']['texts'][0] );
		$response = (array) $this->call_ajax( array( DropBox::get_instance(), 'remove_access_token_by_ajax' ), array( 'nonce' => wp_create_nonce( 'efml-dropbox-remove-access-token' ) ) )['json'];
		$this->assertFalse( $response['success'] );
		update_user_meta( $editor->ID, 'efml_dropbox_oauth_state', 'state' );
		$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => 'state' ) ) );
		$this->assertSame( array(), $this->requests );
	}

	/**
	 * With own connections of the users, each user has its own encrypted values. They are not used by others.
	 *
	 * @return void
	 */
	public function test_connection_of_user(): void {
		update_option( 'eml_dropbox_credentials_vault', 'user' );
		$editor = self::factory()->user->create_and_get( array( 'role' => 'editor' ) );
		$editor->add_cap( EFML_CAP_NAME );
		$admin_id = get_current_user_id();
		wp_set_current_user( $editor->ID );

		parse_str( (string) wp_parse_url( $this->connect()['data']['url'], PHP_URL_QUERY ), $query );
		$this->assertNotSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => (string) $query['state'] ) ) );
		$this->assertSame( 'new-token', DropBox::get_instance()->get_access_token()['access_token'] );
		$this->assertSame( 'my-key', DropBox::get_instance()->get_api_key( $editor->ID ) );
		$this->assertSame( 'my-secret', DropBox::get_instance()->get_api_secret( $editor->ID ) );
		foreach ( array( 'efml_dropbox_api_key', 'efml_dropbox_api_secret', 'efml_dropbox_access_tokens' ) as $name ) {
			$this->assertNotEmpty( get_user_meta( $editor->ID, $name, true ), $name );
			$this->assertDoesNotMatchRegularExpression( '/my-key|my-secret|new-token/', (string) get_user_meta( $editor->ID, $name, true ), $name );
		}

		// others do not use it, unknown users have none.
		wp_set_current_user( $admin_id );
		$this->assertSame( array(), DropBox::get_instance()->get_access_token() );
		$this->assertSame( '', DropBox::get_instance()->get_api_key() );
		$this->assertSame( '', DropBox::get_instance()->get_api_key( 999999 ) );
		$this->assertSame( '', DropBox::get_instance()->get_api_secret( 999999 ) );

		// the user removes it.
		wp_set_current_user( $editor->ID );
		$response = (array) $this->call_ajax( array( DropBox::get_instance(), 'remove_access_token_by_ajax' ), array( 'nonce' => wp_create_nonce( 'efml-dropbox-remove-access-token' ) ) )['json'];
		$this->assertTrue( $response['success'] );
		$this->assertSame( array(), DropBox::get_instance()->get_access_token() );
	}

	/**
	 * After the removal of the connection of the website no token of it remains, also not for users. Own connections of
	 * users are kept.
	 *
	 * @return void
	 */
	public function test_removal(): void {
		$crypt   = \easyDirectoryListingForWordPress\Crypt::get_instance();
		$admin   = get_current_user_id();
		$connect = function ( string $token ): void {
			$this->answer = (string) wp_json_encode( array( 'access_token' => $token, 'refresh_token' => 'refresh-' . $token, 'expires_in' => 14400 ) );
			parse_str( (string) wp_parse_url( $this->connect()['data']['url'], PHP_URL_QUERY ), $query );
			$this->return_from_dropbox( array( 'code' => 'abc', 'state' => (string) $query['state'] ) );
		};

		// a user with an own connection.
		$own = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $own );
		update_option( 'eml_dropbox_credentials_vault', 'user' );
		$connect( 'own' );
		update_option( 'eml_dropbox_credentials_vault', 'global' );

		// the connection of the website.
		wp_set_current_user( $admin );
		$connect( 'website' );

		// the token is refreshed during the request of another user.
		$other = self::factory()->user->create( array( 'role' => 'administrator' ) );
		wp_set_current_user( $other );
		$token            = DropBox::get_instance()->get_access_token();
		$token['expires'] = time() - 10;
		update_option( 'efml_dropbox_access_tokens', $crypt->encrypt( (string) wp_json_encode( $token ), DropBox::ACCESS_TOKENS_OPTION_CONTEXT ) );
		$this->answer = '{"access_token":"refreshed","expires_in":14400}';
		$this->assertSame( 'refreshed', DropBox::get_instance()->get_access_token()['access_token'] );
		foreach ( array( $own, $admin, $other ) as $user_id ) {
			$this->assertNotEmpty( get_user_meta( $user_id, 'efml_dropbox_access_tokens', true ) );
		}

		// this user removes the connection.
		$response = (array) $this->call_ajax( array( DropBox::get_instance(), 'remove_access_token_by_ajax' ), array( 'nonce' => wp_create_nonce( 'efml-dropbox-remove-access-token' ) ) )['json'];
		$this->assertTrue( $response['success'] );
		$this->assertSame( array(), DropBox::get_instance()->get_access_token() );
		$this->assertSame( '', get_user_meta( $admin, 'efml_dropbox_access_tokens', true ) );
		$this->assertSame( '', get_user_meta( $other, 'efml_dropbox_access_tokens', true ) );

		// the own connection still exists.
		update_option( 'eml_dropbox_credentials_vault', 'user' );
		wp_set_current_user( $own );
		$this->assertSame( 'own', DropBox::get_instance()->get_access_token()['access_token'] );
	}

	/**
	 * An expired token is refreshed and saved. If this fails, there is no token.
	 *
	 * @return void
	 */
	public function test_refresh(): void {
		$save = static function (): void {
			update_option( 'efml_dropbox_access_tokens', \easyDirectoryListingForWordPress\Crypt::get_instance()->encrypt( (string) wp_json_encode( array( 'access_token' => 'old-token', 'refresh_token' => 'refresh', 'expires' => time() - 10 ) ), DropBox::ACCESS_TOKENS_OPTION_CONTEXT ) );
		};
		$save();
		$this->answer = '{"access_token":"new-token","expires_in":14400}';
		$this->assertSame( 'new-token', DropBox::get_instance()->get_access_token()['access_token'] );
		$this->assertSame( 'refresh_token', $this->requests[0]['grant_type'] );
		$this->assertSame( 'refresh', $this->requests[0]['refresh_token'] );

		// the new one is used without a further request and keeps the token for the next refresh.
		$token = DropBox::get_instance()->get_access_token();
		$this->assertSame( 'new-token', $token['access_token'] );
		$this->assertSame( 'refresh', $token['refresh_token'] );
		$this->assertCount( 1, $this->requests );

		// errors.
		foreach ( array( new WP_Error( 'http', 'Not reachable' ), '', '{"error":"invalid_grant"}' ) as $answer ) {
			$save();
			$this->answer = $answer;
			$this->assertSame( array(), DropBox::get_instance()->get_access_token() );
		}
	}

	/**
	 * The return URL is available, also if the rewrite rules are created during the activation or by the request of a
	 * visitor. A missing rule is added with the start of the connection.
	 *
	 * @return void
	 */
	public function test_return_url_is_available(): void {
		global $wp_rewrite;
		$slug = 'efml-' . DropBox::get_instance()->get_name() . '-oauth';
		$this->set_permalink_structure( '/%postname%/' );

		// the rules are created without the capability for DropBox.
		unset( $wp_rewrite->extra_rules_top[ $slug . '?$' ] );
		$admin_id = get_current_user_id();
		wp_set_current_user( 0 );
		DropBox::get_instance()->init();
		flush_rewrite_rules( false );
		$this->assertArrayHasKey( $slug . '?$', get_option( 'rewrite_rules' ) );

		// visitors get a 404 page.
		$this->go_to( home_url( '/' . $slug . '/' ) );
		$this->assertSame( '1', get_query_var( $slug ) );
		$this->assertSame( '', $this->return_from_dropbox( array( 'code' => 'abc', 'state' => 'state' ) ) );

		// the missing rule is added, if the connection is started.
		wp_set_current_user( $admin_id );
		update_option( 'rewrite_rules', array( 'other' => 'index.php?other=1' ) );
		$this->assertTrue( $this->connect()['success'] );
		$this->assertArrayHasKey( $slug . '?$', get_option( 'rewrite_rules' ) );
		$this->set_permalink_structure( '' );
	}
}
