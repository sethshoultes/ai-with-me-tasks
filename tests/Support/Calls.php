<?php
/**
 * In-process calls as a connected app makes them: core's sign-in sets BearerAuth's connection (Connection::current()
 * and memory_levels() read it), so a test sets the same, for one user, one app and the levels its grant holds.
 *
 * @package AIWithMeTasks
 */

use AIWithMe\Features;
use AIWithMe\Mcp\BearerAuth;
use AIWithMe\Store\Record;
use AIWithMe\Store\Stores;

trait Aiwm_Tasks_Calls {

	/**
	 * Signs $user in through an app's connection.
	 *
	 * @param string[] $levels The levels the grant holds.
	 */
	private function connect( int $user, array $levels = array( 'private', 'public' ), string $client_name = 'Example App', string $client_id = 'cl_example' ): void {
		wp_set_current_user( $user );
		( new ReflectionProperty( BearerAuth::class, 'connection' ) )->setValue(
			null,
			array(
				'grant_id'      => 7,
				'client_name'   => $client_name,
				'client_id'     => $client_id,
				'memory_levels' => $levels,
			)
		);
	}

	private function disconnect(): void {
		( new ReflectionProperty( BearerAuth::class, 'connection' ) )->setValue( null, null );
	}

	private static function tasks_on( bool $on = true ): void {
		update_option( Features::OPTION, array( Features::switch_key( 'tasks' ) => $on ) );
	}

	/** Calls a tool through its ability, as core serves it: input schema, then the permission check, then the handler. */
	private static function run_tool( string $verb, array $input ): mixed {
		return wp_get_ability( 'ai-with-me-tasks/task-' . $verb )->execute( $input );
	}

	private function stored( string $id ): ?Record {
		$r = Stores::for( 'tasks' )->get( $id );
		$this->assertNotWPError( $r );
		return $r;
	}

	private function count_for( int $owner ): int {
		return Stores::for( 'tasks' )->count( array( 'owner' => $owner ) );
	}

	/**
	 * Puts $n tasks for $owner straight into the store, each with `$fields`.
	 *
	 * @param array<string,mixed> $fields The fields each gets.
	 */
	private function seed( int $owner, int $n, array $fields = array() ): void {
		$now     = gmdate( 'Y-m-d H:i:s' );
		$records = array();
		for ( $i = 0; $i < $n; $i++ ) {
			$records[] = new Record( wp_generate_uuid4(), $owner, $fields + array( 'title' => 'Seeded' ), '', $now, $now );
		}
		$done = Stores::for( 'tasks' )->import( $records );
		$this->assertNotWPError( $done );
		$this->assertSame( $n, $done['added'] );
	}

	/** The words of a WP_Error, failing when $r is not one. */
	private function words( mixed $r ): string {
		$this->assertWPError( $r );
		return $r->get_error_message();
	}
}
