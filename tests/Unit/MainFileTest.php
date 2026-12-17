<?php
/**
 * The tools file is the cloud's, the shared fixtures are the cloud's, and the feature asks for contract 4.
 *
 * @package AIWithMeTasks
 */

use AIWithMeTasks\Plugin;
use AIWithMeTasks\Rules;
use AIWithMeTasks\Tools;

class MainFileTest extends WP_UnitTestCase {

	/**
	 * sha256 of ai-with-me-cloud's tools/tasks.tools.json, the one file both homes serve: a change on either side fails
	 * this until the copy is taken again and this line moves with it.
	 */
	private const CLOUD_TOOLS_SHA256 = 'f6438ba59eee52f31b20dccffb17e3a630e77b303c3fca001d98554ea5f2476d';

	private const ROOT = __DIR__ . '/../..';

	public function test_the_tools_file_is_the_clouds_byte_for_byte(): void {
		$this->assertSame( self::CLOUD_TOOLS_SHA256, hash( 'sha256', (string) file_get_contents( self::ROOT . '/tools/tasks.tools.json' ) ) );
	}

	public function test_the_handlers_are_the_tools_files_five(): void {
		$file  = json_decode( (string) file_get_contents( self::ROOT . '/tools/tasks.tools.json' ), true );
		$names = array_column( $file['tools'], 'name' );
		sort( $names );
		$handlers = array_keys( Tools::handlers() );
		sort( $handlers );
		$this->assertSame( $names, $handlers );
		$this->assertCount( 5, $handlers );
	}

	public function test_the_store_has_the_clouds_13_fields_in_their_order(): void {
		$this->assertSame(
			array( 'title', 'list', 'due', 'timezone', 'remind', 'repeat', 'done', 'done_at', 'rev', 'source', 'link', 'level', 'source_id' ),
			array_keys( Rules::FIELDS )
		);
	}

	public function test_a_core_before_contract_4_is_named_and_gets_nothing(): void {
		$this->assertStringContainsString( 'feature contract version 4', (string) Plugin::problem( 3 ) );
		$this->assertNotNull( Plugin::problem( null ) );
		$this->assertNull( Plugin::problem( 4 ) );
	}

	public function test_the_main_file_names_its_text_domain_and_needs_core(): void {
		$head = get_file_data(
			self::ROOT . '/ai-with-me-tasks.php',
			array(
				'domain'   => 'Text Domain',
				'requires' => 'Requires Plugins',
				'php'      => 'Requires PHP',
			)
		);
		$this->assertSame(
			array(
				'domain'   => 'ai-with-me-tasks',
				'requires' => 'ai-with-me',
				'php'      => '8.1',
			),
			$head
		);
	}
}
