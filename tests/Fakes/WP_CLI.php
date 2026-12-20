<?php
/**
 * Minimal version of WP-CLI for the tests (only in separate processes).
 *
 * It contains only the functions, which are used by this plugin, with the same signatures. The messages are collected,
 * so the tests could check them. WP_CLI::error() ends the command with an exception, like the real one ends the
 * process.
 *
 * The constant WP_CLI is not defined, as it changes the behavior of WordPress and this plugin for the whole process.
 *
 * @package external-files-in-media-library
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Exception, which ends a command via WP_CLI::error() in the tests.
 */
class WP_CLI_Fake_Error extends Exception {}

/**
 * Minimal version of \WP_CLI.
 */
class WP_CLI {
	/**
	 * The collected messages as list of [type, message].
	 *
	 * @var array<int,array{0: string, 1: string}>
	 */
	public static array $messages = array();

	/**
	 * The answer for WP_CLI::confirm(): true for "yes".
	 *
	 * @var bool
	 */
	public static bool $confirm = true;

	/**
	 * The registered commands (name => callable).
	 *
	 * @var array<string,mixed>
	 */
	public static array $commands = array();

	/**
	 * Return the messages of the given type.
	 *
	 * @param string $type The type (success, warning, error, log, line, confirm).
	 *
	 * @return array<int,string>
	 */
	public static function get_messages( string $type ): array {
		$list = array();
		foreach ( self::$messages as $message ) {
			if ( $type === $message[0] ) {
				$list[] = $message[1];
			}
		}
		return $list;
	}

	/**
	 * Forget the messages and use the default answer.
	 *
	 * @return void
	 */
	public static function reset(): void {
		self::$messages = array();
		self::$confirm  = true;
	}

	/**
	 * Register a command.
	 *
	 * @param string $name     The name.
	 * @param mixed  $callable The command.
	 * @param array  $args     The arguments.
	 *
	 * @return bool
	 */
	public static function add_command( string $name, mixed $callable, array $args = array() ): bool {
		self::$commands[ $name ] = $callable;
		return true;
	}

	/**
	 * Show a success.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	public static function success( string $message ): void {
		self::$messages[] = array( 'success', $message );
	}

	/**
	 * Show a warning.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	public static function warning( string $message ): void {
		self::$messages[] = array( 'warning', $message );
	}

	/**
	 * Show a message.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	public static function log( string $message ): void {
		self::$messages[] = array( 'log', $message );
	}

	/**
	 * Show a line.
	 *
	 * @param string $message The message.
	 *
	 * @return void
	 */
	public static function line( string $message = '' ): void {
		self::$messages[] = array( 'line', $message );
	}

	/**
	 * Show an error and end the command.
	 *
	 * @param string|WP_Error $message The message.
	 * @param bool|int        $exit    Whether to end the command.
	 *
	 * @return void
	 * @throws WP_CLI_Fake_Error To end the command.
	 */
	public static function error( string|WP_Error $message, bool|int $exit = true ): void {
		$text             = $message instanceof WP_Error ? $message->get_error_message() : $message;
		self::$messages[] = array( 'error', $text );
		if ( false !== $exit ) {
			throw new WP_CLI_Fake_Error( $text ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped
		}
	}

	/**
	 * Ask for a confirmation and end the command, if it is not given.
	 *
	 * @param string $question The question.
	 * @param array  $assoc    The arguments.
	 *
	 * @return void
	 * @throws WP_CLI_Fake_Error To end the command.
	 */
	public static function confirm( string $question, array $assoc = array() ): void {
		self::$messages[] = array( 'confirm', $question );
		if ( ! self::$confirm && empty( $assoc['yes'] ) ) {
			throw new WP_CLI_Fake_Error( 'not confirmed' );
		}
	}
}
