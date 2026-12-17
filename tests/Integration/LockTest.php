<?php
/**
 * Races, driven through core's Stores::locked with a second database connection, which is how another request (another
 * app's call) meets the lock. While one call reads and writes, the other connection must not get the scope's lock; the
 * second call then reads what the first wrote. And a lock held elsewhere for 5 s refuses every write, writing nothing.
 *
 * @package AIWithMeTasks
 */

use AIWithMe\Features;
use AIWithMe\Schema;
use AIWithMe\Store\Stores;
use AIWithMeTasks\Tools;

class LockTest extends WP_UnitTestCase {

	use Aiwm_Tasks_Calls;

	private int $alice;

	/** Another connection to the same database: another request. */
	private wpdb $other;

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		wp_get_abilities();
		$this->alice = self::factory()->user->create( array( 'role' => 'author' ) );
		self::tasks_on();
		$this->connect( $this->alice );
		$this->other = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	}

	public function tear_down(): void {
		$this->other->query( $this->other->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock() ) );
		$this->other->close();
		$this->disconnect();
		parent::tear_down();
	}

	private static function lock(): string {
		return Stores::lock_name( Features::switch_key( 'tasks' ) );
	}

	/**
	 * Runs $call, and at its first read of the store asks the other connection for the scope's lock without waiting:
	 * what the other request would get at that moment. Returns the call's answer and that try's result.
	 *
	 * @return array{0: mixed, 1: string|null}
	 */
	private function while_other_tries( callable $call ): array {
		$tried = null;
		$probe = function ( $sql ) use ( &$tried ) {
			if ( null === $tried && str_contains( $sql, 'aiwm_record' ) ) {
				$tried = (string) $this->other->get_var( $this->other->prepare( 'SELECT GET_LOCK(%s, 0)', self::lock() ) );
				if ( '1' === $tried ) {
					$this->other->query( $this->other->prepare( 'SELECT RELEASE_LOCK(%s)', self::lock() ) );
				}
			}
			return $sql;
		};
		add_filter( 'query', $probe );
		try {
			$answer = $call();
		} finally {
			remove_filter( 'query', $probe );
		}
		$this->assertNotNull( $tried, 'the call read the store' );
		return array( $answer, $tried );
	}

	public function test_two_updates_at_one_rev_give_one_write_and_one_stale(): void {
		$id = Tools::task_add( array( 'title' => 'first' ) )['id'];
		list( $a, $tried ) = $this->while_other_tries( static fn() => Tools::task_update( array( 'id' => $id, 'rev' => 1, 'title' => 'from app A' ) ) );
		$this->assertSame( '0', $tried, 'app B could not get in while app A read and wrote' );
		$this->assertSame( array( 'id' => $id, 'rev' => 2 ), $a );
		$b = Tools::task_update( array( 'id' => $id, 'rev' => 1, 'title' => 'from app B' ) );
		$this->assertSame( 'This task changed since you read it. Read it again, then make your change.', $this->words( $b ) );
		$this->assertSame( array( 'from app A', 2 ), array( $this->stored( $id )->fields['title'], $this->stored( $id )->fields['rev'] ) );
	}

	public function test_two_check_offs_roll_a_daily_task_forward_once(): void {
		update_option( 'timezone_string', 'UTC' );
		$today = gmdate( 'Y-m-d' );
		$id    = Tools::task_add( array( 'title' => 'daily', 'due' => $today, 'repeat' => 'day' ) )['id'];
		list( $a, $tried ) = $this->while_other_tries( static fn() => Tools::task_done( array( 'id' => $id, 'rev' => 1 ) ) );
		$this->assertSame( '0', $tried );
		$this->assertSame( array( 'id' => $id, 'rev' => 2 ), $a );
		$after = $this->stored( $id )->fields['due'];
		$this->assertSame( 'This task changed since you read it. Read it again, then make your change.', $this->words( Tools::task_done( array( 'id' => $id, 'rev' => 1 ) ) ) );
		$this->assertSame( array( $after, 2 ), array( $this->stored( $id )->fields['due'], $this->stored( $id )->fields['rev'] ), 'rolled once' );
		$this->assertSame( gmdate( 'Y-m-d', strtotime( $today . ' +1 day' ) ), $after );
	}

	public function test_two_adds_at_899_give_one_task_and_one_cap_refusal(): void {
		$this->seed( $this->alice, 899 );
		list( $a, $tried ) = $this->while_other_tries( static fn() => Tools::task_add( array( 'title' => 'from app A' ) ) );
		$this->assertSame( '0', $tried, 'app B could not count while app A counted and put' );
		$this->assertNotWPError( $a );
		$this->assertSame( 'You have 900 tasks, the most one person may keep on this site, counting done ones. Delete done tasks to make room.', $this->words( Tools::task_add( array( 'title' => 'from app B' ) ) ) );
		$this->assertSame( 900, $this->count_for( $this->alice ) );
	}

	public function test_a_lock_held_elsewhere_refuses_every_write_and_writes_nothing(): void {
		$id = Tools::task_add( array( 'title' => 'kept' ) )['id'];
		$this->assertSame( '1', (string) $this->other->get_var( $this->other->prepare( 'SELECT GET_LOCK(%s, 0)', self::lock() ) ) );
		$writes = array(
			'add'    => static fn() => Tools::task_add( array( 'title' => 'new' ) ),
			'update' => static fn() => Tools::task_update( array( 'id' => $id, 'rev' => 1, 'title' => 'changed' ) ),
			'done'   => static fn() => Tools::task_done( array( 'id' => $id, 'rev' => 1 ) ),
			'delete' => static fn() => Tools::task_delete( array( 'id' => $id, 'person_agreed' => true ) ),
		);
		foreach ( $writes as $verb => $write ) {
			$r = $write();
			$this->assertWPError( $r, $verb );
			$this->assertSame( 'aiwm_store_busy', $r->get_error_code(), $verb );
		}
		$this->assertSame( 1, $this->count_for( $this->alice ) );
		$this->assertSame( array( 'kept', 1, false ), array( $this->stored( $id )->fields['title'], $this->stored( $id )->fields['rev'], $this->stored( $id )->fields['done'] ) );
	}
}
