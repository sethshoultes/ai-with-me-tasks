<?php
/**
 * The field rules both ways, in the cloud's words, and the time rules. Every expected answer below is the cloud's own:
 * the words are copied from ai-with-me-cloud src/tasks/fields.ts and time.ts, and the isLink, isZone, nextDue and
 * dueInstant answers were produced by running those files (cloud commit efa88b9, Task 2's isZone) on the same inputs.
 *
 * @package AIWithMeTasks
 */

use AIWithMe\Store\Record;
use AIWithMeTasks\Rules;

class RulesTest extends WP_UnitTestCase {

	private const TITLE  = 'A task needs a title of 1 to 191 characters, on one line.';
	private const LIST   = 'A list name is 1 to 60 characters, on one line.';
	private const DUE    = 'A due date is YYYY-MM-DD, or YYYY-MM-DD HH:MM with a 24-hour time.';
	private const REPEAT = 'Repeat is day, weekday, week, month:<1-31> or year:<MM-DD>.';
	private const LINK   = 'A link must be a full https address of at most 191 characters, with no user name or password.';
	private const NOTES  = "A task's notes can be up to 2,000 characters.";
	private const LEVEL  = "A task's level is private or public.";
	private const REMIND = 'remind is true or false.';
	private const ZONE   = "That time zone isn't one I know. Use an IANA name, like America/Denver.";

	/** @return array<string,array{0: array<string,mixed>, 1: string|null}> Input on add, and the cloud's answer. */
	public static function add_cases(): array {
		return array(
			'title given'                => array( array( 'title' => 'Call Sam' ), null ),
			'no title'                   => array( array(), self::TITLE ),
			'empty title'                => array( array( 'title' => '' ), self::TITLE ),
			'title 191 code points'      => array( array( 'title' => str_repeat( '漢', 191 ) ), null ),
			'title 192 code points'      => array( array( 'title' => str_repeat( '漢', 192 ) ), self::TITLE ),
			'title with a newline'       => array( array( 'title' => "a\nb" ), self::TITLE ),
			'title with a bidi override' => array( array( 'title' => "a\u{202e}b" ), self::TITLE ),
			'title with U+2028'          => array( array( 'title' => "a\u{2028}b" ), self::TITLE ),
			'title not a string'         => array( array( 'title' => 5 ), self::TITLE ),
			'list 60'                    => array( array( 'title' => 'x', 'list' => str_repeat( 'l', 60 ) ), null ),
			'list 61'                    => array( array( 'title' => 'x', 'list' => str_repeat( 'l', 61 ) ), self::LIST ),
			'list empty'                 => array( array( 'title' => 'x', 'list' => '' ), self::LIST ),
			'list with a tab'            => array( array( 'title' => 'x', 'list' => "a\tb" ), self::LIST ),
			'due a day'                  => array( array( 'title' => 'x', 'due' => '2028-02-29' ), null ),
			'due a time'                 => array( array( 'title' => 'x', 'due' => '2026-12-15 23:59' ), null ),
			'due not a day'              => array( array( 'title' => 'x', 'due' => '2026-02-29' ), self::DUE ),
			'due hour 24'                => array( array( 'title' => 'x', 'due' => '2026-12-15 24:00' ), self::DUE ),
			'due with seconds'           => array( array( 'title' => 'x', 'due' => '2026-12-15 09:30:00' ), self::DUE ),
			'due with a trailing line'   => array( array( 'title' => 'x', 'due' => "2026-12-15\n" ), self::DUE ),
			'due a word'                 => array( array( 'title' => 'x', 'due' => 'tomorrow' ), self::DUE ),
			'zone a city'                => array( array( 'title' => 'x', 'timezone' => 'America/Denver' ), null ),
			'zone UTC'                   => array( array( 'title' => 'x', 'timezone' => 'UTC' ), null ),
			'zone an offset'             => array( array( 'title' => 'x', 'timezone' => '+05:30' ), self::ZONE ),
			'zone unknown'               => array( array( 'title' => 'x', 'timezone' => 'Mars/Olympus' ), self::ZONE ),
			'repeat day'                 => array( array( 'title' => 'x', 'repeat' => 'day' ), null ),
			'repeat month:31'            => array( array( 'title' => 'x', 'repeat' => 'month:31' ), null ),
			'repeat month:32'            => array( array( 'title' => 'x', 'repeat' => 'month:32' ), self::REPEAT ),
			'repeat month:0'             => array( array( 'title' => 'x', 'repeat' => 'month:0' ), self::REPEAT ),
			'repeat year:02-29'          => array( array( 'title' => 'x', 'repeat' => 'year:02-29' ), null ),
			'repeat year:02-30'          => array( array( 'title' => 'x', 'repeat' => 'year:02-30' ), self::REPEAT ),
			'repeat year:13-01'          => array( array( 'title' => 'x', 'repeat' => 'year:13-01' ), self::REPEAT ),
			'repeat hourly'              => array( array( 'title' => 'x', 'repeat' => 'hour' ), self::REPEAT ),
			'link https'                 => array( array( 'title' => 'x', 'link' => 'https://example.com/a?q=1#f' ), null ),
			'link http'                  => array( array( 'title' => 'x', 'link' => 'http://example.com/' ), self::LINK ),
			'link with a password'       => array( array( 'title' => 'x', 'link' => 'https://u:p@example.com/' ), self::LINK ),
			'notes 2000'                 => array( array( 'title' => 'x', 'notes' => str_repeat( 'é', 2000 ) ), null ),
			'notes 2001'                 => array( array( 'title' => 'x', 'notes' => str_repeat( 'é', 2001 ) ), self::NOTES ),
			'notes many lines'           => array( array( 'title' => 'x', 'notes' => "one\ntwo" ), null ),
			'level private'              => array( array( 'title' => 'x', 'level' => 'private' ), null ),
			'level public'               => array( array( 'title' => 'x', 'level' => 'public' ), null ),
			'level team'                 => array( array( 'title' => 'x', 'level' => 'team' ), self::LEVEL ),
			'remind true'                => array( array( 'title' => 'x', 'remind' => true ), null ),
			'remind a string'            => array( array( 'title' => 'x', 'remind' => 'yes' ), self::REMIND ),
		);
	}

	/** @dataProvider add_cases */
	public function test_each_rule_on_add_in_the_clouds_words( array $input, ?string $words ): void {
		$this->assertSame( $words, Rules::problem( $input, 'add' ) );
	}

	public function test_update_checks_only_what_is_present(): void {
		$this->assertNull( Rules::problem( array(), 'update' ) );
		$this->assertNull( Rules::problem( array( 'list' => 'Home' ), 'update' ) );
		$this->assertSame( self::TITLE, Rules::problem( array( 'title' => '' ), 'update' ) );
		$this->assertSame( self::TITLE, Rules::problem( array( 'title' => null ), 'update' ), 'present as null is checked, as `!== undefined` is' );
		$this->assertSame( self::DUE, Rules::problem( array( 'due' => '2026-13-01' ), 'update' ) );
	}

	public function test_is_link_matches_the_clouds_answer_or_refuses(): void {
		$cloud = array(
			'https://example.com/dentist'  => true,
			'https://example.com'          => false,
			'https://Example.com/'         => false,
			'http://example.com/'          => false,
			'https://u:p@example.com/'     => false,
			'https://example.com:443/'     => false,
			'https://example.com:8443/a'   => true,
			'https://example.com/a b'      => false,
			'https://example.com/a/../b'   => false,
			'https://example.com/a/./b'    => false,
			'https://example.com/a?q=1#f'  => true,
			'https://example.com/%7Euser'  => true,
			'https://example.com/a\\b'     => false,
			'https://bücher.de/'           => false,
			'https://xn--bcher-kva.de/'    => true,
			"https://example.com/?q=a'b"   => false,
			'https://example.com/#a`b'     => false,
			'https://example.com/{x}'      => false,
			'https://example.com/a|b'      => true,
			'https://example.com./'        => true,
			'https://example.com/' . str_repeat( 'a', 171 ) => true,
			'https://example.com/' . str_repeat( 'a', 172 ) => false,
		);
		foreach ( $cloud as $link => $ok ) {
			$this->assertSame( $ok, Rules::is_link( $link ), $link );
		}
		// A numeric host is taken only as the cloud's parser leaves it: a dotted quad of 0-255 with no leading zero. Each
		// of these the WHATWG parser rewrites (short, decimal, hex, a trailing dot) or refuses, so its href differs.
		$this->assertTrue( Rules::is_link( 'https://192.0.2.1/' ) );
		foreach ( array( 'https://192.0.2/', 'https://3221225985/', 'https://0xc0000201/', 'https://192.0.2.256/', 'https://example.1/', 'https://192.0.2.01/', 'https://192.0.2.1./' ) as $link ) {
			$this->assertFalse( Rules::is_link( $link ), $link );
		}
		// The cloud takes these, and PHP, with no WHATWG parser, refuses them: a refusal only, never a wider rule.
		foreach ( array( 'https://exa_mple.com/', 'https://[::1]/', 'https://example.com:0/' ) as $link ) {
			$this->assertFalse( Rules::is_link( $link ), $link );
		}
	}

	public function test_is_zone_takes_names_and_never_an_offset(): void {
		$cloud = array(
			'America/Denver' => true,
			'UTC'            => true,
			'GMT'            => true,
			'US/Eastern'     => true,
			'Etc/GMT+5'      => true,
			'america/denver' => true,
			'EST'            => true,
			'+05:30'         => false,
			'-07:00'         => false,
			"\u{2212}05:00"  => false,
			'UTC+5'          => false,
			'Mars/Olympus'   => false,
			''               => false,
			'Z'              => false,
		);
		foreach ( $cloud as $zone => $ok ) {
			$this->assertSame( $ok, Rules::is_zone( (string) $zone ), (string) $zone );
		}
	}

	public function test_next_due_rolls_as_the_cloud_does(): void {
		$now   = gmmktime( 15, 0, 0, 12, 8, 2026 );
		$cloud = array(
			array( '2026-12-09', 'day', 'UTC', '2026-12-10' ),
			array( '2026-12-08 09:00', 'day', 'America/Denver', '2026-12-09 09:00' ),
			array( '2026-12-05', 'weekday', 'UTC', '2026-12-09' ),
			array( '2026-12-01 08:00', 'week', 'Europe/London', '2026-12-15 08:00' ),
			array( '2026-01-31', 'month:31', 'UTC', '2026-12-31' ),
			array( '2026-12-15 09:30', 'month:15', 'America/Denver', '2027-01-15 09:30' ),
			array( '2024-02-29', 'year:02-29', 'UTC', '2027-02-28' ),
			array( '2026-03-01', 'year:12-25', 'UTC', '2026-12-25' ),
			array( '2020-01-01', 'day', 'Asia/Kolkata', '2026-12-09' ),
			array( '2026-03-07 02:30', 'day', 'America/Denver', '2026-12-09 02:30' ),
			array( '2026-10-31 01:30', 'week', 'America/Denver', '2026-12-12 01:30' ),
		);
		foreach ( $cloud as list( $due, $repeat, $zone, $next ) ) {
			$this->assertSame( $next, Rules::next_due( $due, $repeat, $zone, $now ), "$due $repeat $zone" );
		}
	}

	public function test_due_instant_takes_the_first_of_two_and_the_first_minute_after_a_gap(): void {
		$this->assertSame( 1772960400, Rules::due_instant( '2026-03-08 02:30', 'America/Denver' ), 'skipped by DST: 03:00 MDT' );
		$this->assertSame( 1793518200, Rules::due_instant( '2026-11-01 01:30', 'America/Denver' ), 'twice: the first, MDT' );
		$this->assertSame( 1797273000, Rules::due_instant( '2026-12-15', 'Asia/Kolkata' ) );
		$this->assertSame( 1797352200, Rules::due_instant( '2026-12-15 09:30', 'America/Denver' ) );
	}

	public function test_read_task_matches_the_clouds_read_of_each_shared_fixture(): void {
		$cloud = json_decode( (string) file_get_contents( dirname( __DIR__ ) . '/fixtures/read-task.json' ), true );
		$this->assertCount( 6, $cloud );
		foreach ( glob( dirname( __DIR__ ) . '/fixtures/tasks/*.json' ) as $file ) {
			$j    = json_decode( (string) file_get_contents( $file ), true );
			$task = Rules::read_task( new Record( $j['id'], 1, $j['fields'], $j['body'], $j['created'], $j['updated'] ) );
			$this->assertSame( $cloud[ $j['id'] ], array_intersect_key( $task, $cloud[ $j['id'] ] ), $j['id'] );
		}
	}

	public function test_an_offset_zone_written_by_hand_reads_date_broken_with_every_other_field_kept(): void {
		$t = Rules::read_task( new Record( wp_generate_uuid4(), 1, array( 'title' => 'Standup', 'due' => '2026-12-10 09:00', 'timezone' => '+05:30', 'rev' => 1 ), '', '2026-12-05 10:00:00', '2026-12-05 10:00:00' ) );
		$this->assertTrue( $t['date_broken'] );
		$this->assertNull( $t['due'] );
		$this->assertSame( '+05:30', $t['timezone'] );
		$this->assertSame( array( 'Standup', 1 ), array( $t['title'], $t['rev'] ) );
	}

	public function test_order_fields_writes_in_the_order_of_record_with_done_always(): void {
		$this->assertSame(
			array( 'title', 'list', 'due', 'done', 'rev', 'level', 'source_id' ),
			array_keys( Rules::order_fields( array( 'source_id' => 'c', 'level' => 'public', 'rev' => 2, 'due' => '2026-12-09', 'list' => 'L', 'title' => 'T', 'nope' => 1 ) ) )
		);
		$this->assertFalse( Rules::order_fields( array( 'title' => 'T' ) )['done'] );
	}
}
