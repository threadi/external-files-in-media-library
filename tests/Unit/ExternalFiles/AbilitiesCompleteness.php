<?php
/**
 * Tests to notice missing abilities and missing tests for them.
 *
 * @package external-files-in-media-library
 */

namespace ExternalFilesInMediaLibrary\Tests\Unit\ExternalFiles;

use ExternalFilesInMediaLibrary\ExternalFiles\Abilities;
use ExternalFilesInMediaLibrary\Tests\externalFilesTests;

/**
 * Object to check whether each ability is tested and documented and whether each WP-CLI command has an ability.
 */
class AbilitiesCompleteness extends externalFilesTests {
	/**
	 * The WP-CLI commands with their abilities.
	 *
	 * An entry is a list of abilities or, if there is none by intention, the reason for it as text.
	 *
	 * @var array<string,array<int,string>|string>
	 */
	private const COMMANDS = array(
		'eml import'                     => array( 'add', 'import' ),
		'eml delete'                     => array( 'delete' ),
		'eml clear_log'                  => 'An AI agent must not remove the traces of its own work.',
		'eml check'                      => array( 'check-availability' ),
		'eml reset_plugin'               => 'Deletes all settings and files, this is only a task for developers.',
		'eml switch_to_external'         => array( 'switch-to-external' ),
		'eml switch_to_local'            => array( 'switch-to-local' ),
		'eml ask'                        => array( 'get-help' ),
		'eml process_queue'              => array( 'queue-process' ),
		'eml clear_queue'                => array( 'queue-cleanup' ),
		'eml cleanup_queue'              => array( 'queue-cleanup' ),
		'eml cleanup_lists'              => 'Removes entries, which only exist after changes of the plugin settings in the backend.',
		'eml add_external_source'        => array( 'add-source' ),
		'eml delete_external_source'     => array( 'delete-source' ),
		'eml sync'                       => array( 'sync-source' ),
		'eml delete_synced_files'        => array( 'delete-synced-files' ),
		'eml change_export_state'        => array( 'set-export-state' ),
		'eml export'                     => 'Exports all files, which takes long and affects the complete media library. "export-file" exports a single one.',
		'eml export_sizes'               => 'Affects the complete media library, it is only necessary after a change of the settings.',
		'eml localize'                   => 'Restores all files, which takes long and affects the complete media library. "convert-to-real-file" does it for a single one.',
		'eml delete_local_copies'        => 'Deletes files of the complete media library.',
		'eml content_scan'               => array( 'scan-content' ),
		'eml content_files'              => array( 'list-content-files', 'handle-content-file' ),
		'eml working_copies'             => 'Only for the maintenance of the server.',
		'eml site'                       => 'Whether a website is a copy could only be decided by its administrator.',
		'eml migration'                  => 'A migration affects the complete media library and needs the decisions of the wizard in the backend.',
		'eml migrate_exmage'             => 'A migration affects the complete media library.',
		'eml network status'             => array( 'network-status' ),
		'eml network join'               => 'Changes the structure of the network.',
		'eml network visibility'         => array( 'network-set-visibility' ),
		'eml network usage'              => array( 'network-file-usage' ),
		'eml network sync'               => 'Affects all websites of a group.',
		'eml network run'                => 'Only for the cron of the server.',
		'eml network transfer_local'     => 'Affects the complete media library of a website.',
		'eml network unused'             => 'Deletes files for all websites of a group.',
		'eml network duplicates'         => 'Merges files for all websites of a group.',
		'eml network move'               => 'Changes the structure of the network.',
		'eml network fix_addresses'      => 'Only for the maintenance after a change of the domain.',
		'eml network digest'             => 'Only for the cron of the server.',
	);

	/**
	 * Return the names of all abilities, incl. those which only exist with a central media library.
	 *
	 * @return array<int,string>
	 */
	private function get_names(): array {
		preg_match_all( "/\\\$abilities\['([a-z-]+)'\]/", $this->get_content( 'app/Plugin/Network/Api.php' ), $matches );
		$this->assertCount( 3, array_unique( $matches[1] ) );
		return array_values( array_unique( array_merge( array_keys( Abilities::get_instance()->get_abilities() ), $matches[1] ) ) );
	}

	/**
	 * Return the content of a file of this plugin.
	 *
	 * @param string $path The path in the directory of the plugin.
	 *
	 * @return string
	 */
	private function get_content( string $path ): string {
		return (string) file_get_contents( trailingslashit( TESTS_PLUGIN_DIR ) . $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Each ability is run by a test like an AI agent does it (see tests/AbilitiesTrait.php), not only its method.
	 *
	 * @return void
	 */
	public function test_each_ability_is_tested(): void {
		// collect the calls in all tests.
		$tested = array();
		$files  = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( trailingslashit( TESTS_PLUGIN_DIR ) . 'tests/Unit', \FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' === $file->getExtension() ) {
				preg_match_all( "/->run_ability\(\s*'([a-z-]+)'/", (string) file_get_contents( $file->getPathname() ), $matches ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
				$tested = array_merge( $tested, $matches[1] );
			}
		}

		// check them.
		$this->assertSame( array(), array_values( array_diff( $this->get_names(), $tested ) ), 'These abilities have no test with run_ability().' );
		$this->assertSame( array(), array_values( array_diff( array_unique( $tested ), $this->get_names() ) ), 'These abilities do not exist.' );
	}

	/**
	 * Each ability is documented in both languages.
	 *
	 * @return void
	 */
	public function test_each_ability_is_documented(): void {
		foreach ( array( 'docs/abilities.md', 'docs/abilities_de.md' ) as $path ) {
			preg_match_all( '/^\| `([a-z-]+)` \|/m', $this->get_content( $path ), $matches );
			$this->assertEqualsCanonicalizing( $this->get_names(), $matches[1], $path );
		}
	}

	/**
	 * Each WP-CLI command has an ability or a reason, why it has none.
	 *
	 * @return void
	 */
	public function test_each_command_has_an_ability(): void {
		// collect the commands: the public methods of these classes.
		$commands = array();
		$classes  = array(
			\ExternalFilesInMediaLibrary\Plugin\Cli::class => 'eml ',
			\ExternalFilesInMediaLibrary\ThirdParty\Cli\Exmage::class => 'eml ',
			\ExternalFilesInMediaLibrary\Plugin\Network\Cli::class => 'eml network ',
		);
		foreach ( $classes as $class_name => $prefix ) {
			foreach ( ( new \ReflectionClass( $class_name ) )->getMethods( \ReflectionMethod::IS_PUBLIC ) as $method ) {
				if ( ! str_starts_with( $method->getName(), '__' ) ) {
					$commands[] = $prefix . $method->getName();
				}
			}
		}

		// each command must be in the list, and only these.
		$this->assertSame( array(), array_values( array_diff( $commands, array_keys( self::COMMANDS ) ) ), 'Add an ability for these commands or the reason, why there is none, to the list COMMANDS.' );
		$this->assertSame( array(), array_values( array_diff( array_keys( self::COMMANDS ), $commands ) ), 'These commands do not exist.' );

		// the abilities must exist.
		$names = $this->get_names();
		foreach ( self::COMMANDS as $command => $abilities ) {
			$this->assertNotEmpty( $abilities, $command );
			$this->assertSame( array(), array_diff( (array) $abilities, is_array( $abilities ) ? $names : (array) $abilities ), $command );
		}
	}
}
