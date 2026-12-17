<?php
/**
 * Tasks joins core's signed update check, as Memory and Case Studies do: a site
 * that installs 0.1.0 by hand gets every later version through AI With Me.
 *
 * @package AIWithMeTasks
 */

class PluginTest extends WP_UnitTestCase {

	public function test_tasks_registered_its_update_checker(): void {
		$this->assertTrue( method_exists( '\AIWithMe\Updates\Checker', 'register_for' ), 'the pinned core has the registration method' );
		$this->assertSame( 'ai-with-me-tasks/ai-with-me-tasks.php', plugin_basename( AIWM_TASKS_FILE ) );
		// Core registers a slug once, so a refusal here means Tasks already holds it.
		$this->assertFalse(
			\AIWithMe\Updates\Checker::register_for( AIWM_TASKS_FILE, 'ai-with-me-tasks', 'https://ai-with-me.com/updates/ai-with-me-tasks.json' ),
			'Tasks registered itself on plugins_loaded'
		);
		// What it registered: core keeps the checker private, so it is read as core holds it.
		$checkers = new \ReflectionProperty( '\AIWithMe\Updates\Checker', 'checkers' );
		$checkers->setAccessible( true );
		$ours = $checkers->getValue()['ai-with-me-tasks'] ?? null;
		$this->assertNotNull( $ours );
		$url = new \ReflectionProperty( $ours, 'manifest_url' );
		$url->setAccessible( true );
		$this->assertSame( 'https://ai-with-me.com/updates/ai-with-me-tasks.json', $url->getValue( $ours ), 'the manifest it checks is its own' );
	}
}
