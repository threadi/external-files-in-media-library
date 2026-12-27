<?php
/**
 * Replacement of the cURL functions for the class ExternalFilesInMediaLibrary\Services\DropBox\Export.
 *
 * The upload to Dropbox uses cURL directly, so its requests could not be answered via the hooks of WordPress. PHP uses
 * functions in the namespace of the class before the global ones: so the requests are answered here, if a test has set
 * an answer. Otherwise, the original functions are used.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Services\DropBox;

/**
 * The simulated answers and the requests, which have been sent.
 */
class Curl_Mock {
	/**
	 * The function, which answers a request: gets the URL, the argument of the API and the body.
	 *
	 * @var ?callable
	 */
	public static $answer = null;

	/**
	 * The URL of the actual request.
	 *
	 * @var string
	 */
	public static string $url = '';

	/**
	 * The options of the actual request.
	 *
	 * @var array<int,mixed>
	 */
	public static array $options = array();

	/**
	 * The answer of the actual request.
	 *
	 * @var array{status: int, body: string, error: string}
	 */
	public static array $response = array(
		'status' => 0,
		'body'   => '',
		'error'  => '',
	);
}

/**
 * Start a request.
 *
 * @param string|null $url The URL.
 *
 * @return \CurlHandle|false
 */
function curl_init( ?string $url = null ): \CurlHandle|false {
	Curl_Mock::$url = (string) $url;
	return \curl_init( $url );
}

/**
 * Set the options.
 *
 * @param \CurlHandle      $handle  The handle.
 * @param array<int,mixed> $options The options.
 *
 * @return bool
 */
function curl_setopt_array( \CurlHandle $handle, array $options ): bool {
	Curl_Mock::$options = $options;
	return \curl_setopt_array( $handle, $options );
}

/**
 * Send the request.
 *
 * @param \CurlHandle $handle The handle.
 *
 * @return string|bool
 */
function curl_exec( \CurlHandle $handle ): string|bool {
	if ( is_null( Curl_Mock::$answer ) ) {
		return \curl_exec( $handle );
	}

	// get the argument of the API and the token from the headers.
	$headers = array();
	foreach ( Curl_Mock::$options[ CURLOPT_HTTPHEADER ] as $header ) {
		list( $name, $value ) = explode( ': ', $header, 2 );
		$headers[ $name ]     = $value;
	}
	Curl_Mock::$response = array_merge(
		array(
			'status' => 200,
			'body'   => '',
			'error'  => '',
		),
		( Curl_Mock::$answer )( Curl_Mock::$url, $headers, (string) Curl_Mock::$options[ CURLOPT_POSTFIELDS ] )
	);
	return '' !== Curl_Mock::$response['error'] ? false : Curl_Mock::$response['body'];
}

/**
 * Return the error of the request.
 *
 * @param \CurlHandle $handle The handle.
 *
 * @return string
 */
function curl_error( \CurlHandle $handle ): string {
	return is_null( Curl_Mock::$answer ) ? \curl_error( $handle ) : Curl_Mock::$response['error'];
}

/**
 * Return an info about the request.
 *
 * @param \CurlHandle $handle The handle.
 * @param int|null    $option The info.
 *
 * @return mixed
 */
function curl_getinfo( \CurlHandle $handle, ?int $option = null ): mixed {
	return is_null( Curl_Mock::$answer ) || CURLINFO_HTTP_CODE !== $option ? \curl_getinfo( $handle, $option ) : Curl_Mock::$response['status'];
}
