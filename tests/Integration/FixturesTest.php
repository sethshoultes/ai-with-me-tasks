<?php
/**
 * The cloud's shared task fixtures (tests/fixtures/tasks, copied by bin/copy-task-fixtures.sh with their sha256 checked)
 * on this site's store. Each `<id>.json` is the Record the cloud's readNote makes of `<id>.md`; it goes into the tasks
 * store and comes back the same Record, field order included, so this home writes back what the other home wrote.
 * The byte-for-byte NoteFile read and write of the `.md` files is the GitHub store plugin's (ai-with-me-cloud's
 * bin/notefile-check.php runs it on these files): that plugin is not installed here.
 *
 * @package AIWithMeTasks
 */

use AIWithMe\Schema;
use AIWithMe\Store\Record;
use AIWithMe\Store\Stores;
use AIWithMeTasks\Tools;

class FixturesTest extends WP_UnitTestCase {

	use Aiwm_Tasks_Calls;

	private int $alice;

	public function set_up(): void {
		parent::set_up();
		Schema::install();
		wp_get_abilities();
		$this->alice = self::factory()->user->create( array( 'role' => 'author' ) );
		self::tasks_on();
	}

	public function tear_down(): void {
		$this->disconnect();
		parent::tear_down();
	}

	/** @return array<string,Record> The fixtures by id, each owned by $owner. */
	private static function fixtures( int $owner ): array {
		$out = array();
		foreach ( glob( dirname( __DIR__ ) . '/fixtures/tasks/*.json' ) as $file ) {
			$j               = json_decode( (string) file_get_contents( $file ), true, 512, JSON_THROW_ON_ERROR );
			$out[ $j['id'] ] = new Record( $j['id'], $owner, $j['fields'], $j['body'], $j['created'], $j['updated'] );
		}
		return $out;
	}

	public function test_six_fixtures_each_with_its_md(): void {
		$dir = dirname( __DIR__ ) . '/fixtures/tasks/';
		$this->assertCount( 6, glob( $dir . '*.json' ) );
		foreach ( glob( $dir . '*.json' ) as $file ) {
			$this->assertFileExists( substr( $file, 0, -5 ) . '.md' );
		}
	}

	public function test_each_fixture_goes_into_the_store_and_comes_back_unchanged(): void {
		$store = Stores::for( 'tasks' );
		foreach ( self::fixtures( $this->alice ) as $id => $record ) {
			$this->assertTrue( $store->put( $record ), $id );
			$back = $store->get( $id );
			$this->assertInstanceOf( Record::class, $back, $id );
			$this->assertSame( $record->fields, $back->fields, "$id: every field, in the order of record" );
			$this->assertSame( array( $record->body, $record->created, $record->updated, $this->alice ), array( $back->body, $back->created, $back->updated, $back->owner ), $id );
		}
	}

	public function test_the_cloud_written_tasks_list_here_with_their_id_rev_and_source_id(): void {
		$store = Stores::for( 'tasks' );
		foreach ( self::fixtures( $this->alice ) as $record ) {
			$store->put( $record );
		}
		$this->connect( $this->alice );
		$open = Tools::task_list( array( 'limit' => 50 ) );
		$done = Tools::task_list(
			array(
				'limit' => 50,
				'done'  => true,
			)
		);
		$ids  = array_column( array_merge( $open['tasks'], $done['tasks'] ), 'rev', 'id' );
		ksort( $ids );
		$this->assertSame(
			array(
				'a2000000-0000-4000-8000-000000000001' => 3,
				'a2000000-0000-4000-8000-000000000002' => 0,
				'a2000000-0000-4000-8000-000000000003' => 5,
				'a2000000-0000-4000-8000-000000000004' => 0,
				'a2000000-0000-4000-8000-000000000005' => 0,
				'a2000000-0000-4000-8000-000000000006' => 1,
			),
			$ids,
			'the hand-made ones, the offset one (date broken) and the done ones all list'
		);
		$this->assertSame( 'cl_example', $store->get( 'a2000000-0000-4000-8000-000000000001' )->fields['source_id'] );
	}

	public function test_a_change_here_keeps_what_the_cloud_wrote_and_writes_in_the_order_of_record(): void {
		$records = self::fixtures( $this->alice );
		$full    = $records['a2000000-0000-4000-8000-000000000001'];
		Stores::for( 'tasks' )->put( $full );
		$this->connect( $this->alice, array( 'private', 'public' ), 'Here', 'cl_here' );
		$this->assertSame(
			array(
				'id'  => $full->id,
				'rev' => 4,
			),
			Tools::task_update(
				array(
					'id'    => $full->id,
					'rev'   => 3,
					'title' => 'Book the dentist, early',
				)
			)
		);
		$back = Stores::for( 'tasks' )->get( $full->id );
		$this->assertSame( array_keys( $full->fields ), array_keys( $back->fields ) );
		$this->assertSame( array_merge( $full->fields, array( 'title' => 'Book the dentist, early', 'rev' => 4 ) ), $back->fields );
		$this->assertSame( $full->body, $back->body );
	}
}
