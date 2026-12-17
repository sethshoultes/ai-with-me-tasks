<?php
/**
 * The tasks' field rules, words and time, ported from ai-with-me-cloud: src/tasks/fields.ts (TASK_FIELDS, taskProblem,
 * isDue, isRepeat, isLink, readTask, orderFields, writeFields), src/tasks/time.ts (isZone with Task 2's offset refusal,
 * instantOf, dueInstant, overdueAt, nextDue, bucket), src/tasks/caps.ts and src/render.ts's NOT_ONE_LINE. A rule
 * changed there changes here, in the same words.
 *
 * @package AIWithMeTasks
 */

namespace AIWithMeTasks;

use AIWithMe\Store\Record;
use DateTimeImmutable;
use DateTimeZone;

defined( 'ABSPATH' ) || exit;

final class Rules {

	/** The order of record (TASK_FIELDS): a writer writes them in this order, so files match byte for byte across homes. */
	public const FIELDS = array(
		'title'     => 'string',
		'list'      => 'string',
		'due'       => 'string',
		'timezone'  => 'string',
		'remind'    => 'bool',
		'repeat'    => 'string',
		'done'      => 'bool',
		'done_at'   => 'string',
		'rev'       => 'int',
		'source'    => 'string',
		'link'      => 'string',
		'level'     => 'string',
		'source_id' => 'string',
	);

	public const NOTES_MAX = 2000;
	public const TITLE_MAX = 191;
	public const LIST_MAX  = 60;
	public const LINK_MAX  = 191;

	public const DEFAULT_LIST = 'Tasks';

	/** The cloud's highest plan's cap (caps.ts TASK_CAPS twenty_*): WordPress has no plans. Open and done, per owner. */
	public const CAP = 900;

	/** src/render.ts NOT_ONE_LINE. */
	private const NOT_ONE_LINE = '/[\x{0000}-\x{001f}\x{007f}-\x{009f}\x{2028}\x{2029}\x{200e}\x{200f}\x{061c}\x{202a}-\x{202e}\x{2066}-\x{2069}]/u';

	private const MIN = 60;
	private const DAY = 86400;

	public static function title_words(): string {
		return __( 'A task needs a title of 1 to 191 characters, on one line.', 'ai-with-me-tasks' );
	}

	public static function list_words(): string {
		return __( 'A list name is 1 to 60 characters, on one line.', 'ai-with-me-tasks' );
	}

	public static function due_words(): string {
		return __( 'A due date is YYYY-MM-DD, or YYYY-MM-DD HH:MM with a 24-hour time.', 'ai-with-me-tasks' );
	}

	public static function repeat_words(): string {
		return __( 'Repeat is day, weekday, week, month:<1-31> or year:<MM-DD>.', 'ai-with-me-tasks' );
	}

	public static function link_words(): string {
		return __( 'A link must be a full https address of at most 191 characters, with no user name or password.', 'ai-with-me-tasks' );
	}

	public static function notes_words(): string {
		return __( "A task's notes can be up to 2,000 characters.", 'ai-with-me-tasks' );
	}

	public static function level_words(): string {
		return __( "A task's level is private or public.", 'ai-with-me-tasks' );
	}

	public static function remind_words(): string {
		return __( 'remind is true or false.', 'ai-with-me-tasks' );
	}

	/** time.ts ZONE_UNKNOWN. */
	public static function zone_unknown(): string {
		return __( "That time zone isn't one I know. Use an IANA name, like America/Denver.", 'ai-with-me-tasks' );
	}

	/** time.ts NO_ZONE, naming WordPress's setting: a site has no account zone, and an offset is never one (plan). */
	public static function no_zone(): string {
		return __( "Set this site's time zone to a city (Settings > General), or include a time zone.", 'ai-with-me-tasks' );
	}

	/** caps.ts capWords, without its plan clause: WordPress has no plan to move to. */
	public static function cap_words(): string {
		/* translators: %d: the most tasks one person may keep. */
		return sprintf( __( 'You have %d tasks, the most one person may keep on this site, counting done ones. Delete done tasks to make room.', 'ai-with-me-tasks' ), self::CAP );
	}

	/** Code points, as fields.ts's cp(). */
	private static function cp( string $s ): int {
		return mb_strlen( $s, 'UTF-8' );
	}

	private static function days_in( int $y, int $m ): int {
		return (int) gmdate( 't', gmmktime( 0, 0, 0, $m, 1, $y ) );
	}

	/** `YYYY-MM-DD` or `YYYY-MM-DD HH:MM`, a real day and a 24-hour time. */
	public static function is_due( string $s ): bool {
		if ( 1 !== preg_match( '/^(\d{4})-(\d{2})-(\d{2})(?: (\d{2}):(\d{2}))?$/D', $s, $m ) ) {
			return false;
		}
		$y  = (int) $m[1];
		$mo = (int) $m[2];
		$d  = (int) $m[3];
		if ( $mo < 1 || $mo > 12 || $d < 1 || $d > self::days_in( $y, $mo ) ) {
			return false;
		}
		return ! isset( $m[4] ) || ( (int) $m[4] < 24 && (int) $m[5] < 60 );
	}

	/** `day`, `weekday`, `week`, `month:<1-31>` or `year:<MM-DD>` (any day a leap year has). */
	public static function is_repeat( string $s ): bool {
		if ( in_array( $s, array( 'day', 'weekday', 'week' ), true ) || 1 === preg_match( '/^month:([1-9]|[12]\d|3[01])$/D', $s ) ) {
			return true;
		}
		return 1 === preg_match( '/^year:(\d{2})-(\d{2})$/D', $s, $y )
			&& (int) $y[1] >= 1 && (int) $y[1] <= 12 && (int) $y[2] >= 1 && (int) $y[2] <= self::days_in( 2028, (int) $y[1] );
	}

	/**
	 * https, no user name or password, already canonical, at most LINK_MAX code points. Never fetched. PHP has no WHATWG
	 * URL parser, so "already canonical" is a shape every canonical href has: a lowercase ASCII host, no port 443, a path
	 * from `/` with no dot segment, and no character the parser would encode. It refuses some links the cloud takes (an
	 * IPv6 host, a non-ASCII one), never one the cloud refuses.
	 */
	public static function is_link( string $s ): bool {
		if ( self::cp( $s ) > self::LINK_MAX ) {
			return false;
		}
		$host  = '(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)(?:\.[a-z0-9](?:[a-z0-9-]*[a-z0-9])?)*\.?';
		$port  = '(?::(?:[1-9]\d{0,4}))?';
		$path  = '\/[!$%&\'()*+,\-.\/0-9:;=@A-Z\[\]\\\\^_a-z|~]*';
		$query = '(?:\?[!$%&()*+,\-.\/0-9:;=?@A-Z\[\]\\\\^_`a-z{|}~]*)?';
		$frag  = '(?:#[!#$%&\'()*+,\-.\/0-9:;=?@A-Z\[\]\\\\^_a-z{|}~]*)?';
		if ( 1 !== preg_match( '/^https:\/\/(' . $host . ')(' . $port . ')(' . $path . ')' . $query . $frag . '$/D', $s, $m ) ) {
			return false;
		}
		if ( ':443' === $m[2] || ( '' !== $m[2] && (int) substr( $m[2], 1 ) > 65535 ) || str_contains( $m[3], '\\' ) ) {
			return false;
		}
		// A host whose last label starts with a digit is an IPv4 address to the WHATWG parser, which rewrites any but a
		// plain dotted quad (short, decimal, hex, a trailing dot) or refuses it (an octet over 255, `example.1`).
		$labels = explode( '.', rtrim( $m[1], '.' ) );
		$octet  = '(?:25[0-5]|2[0-4]\d|1\d\d|[1-9]?\d)';
		if ( ctype_digit( end( $labels )[0] ) && 1 !== preg_match( '/^' . $octet . '(?:\.' . $octet . '){3}$/D', $m[1] ) ) {
			return false;
		}
		foreach ( explode( '/', $m[3] ) as $segment ) {
			if ( in_array( strtolower( $segment ), array( '.', '..', '%2e', '.%2e', '%2e.', '%2e%2e' ), true ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether `$z` is an IANA zone this runtime knows, or "UTC". An offset ("+05:30") never is, though PHP takes one: it
	 * has no place, so it would move the person's time without saying so. Names match without regard to case, as Intl's do.
	 */
	public static function is_zone( string $z ): bool {
		if ( '' === $z || 1 === preg_match( '/^[+\-\x{2212}]/u', $z ) ) {
			return false;
		}
		static $known = null;
		$known      ??= array_flip( array_map( 'strtolower', DateTimeZone::listIdentifiers( DateTimeZone::ALL_WITH_BC ) ) );
		return isset( $known[ strtolower( $z ) ] );
	}

	private static function one_line_of( mixed $v, int $max ): bool {
		return is_string( $v ) && self::cp( $v ) >= 1 && self::cp( $v ) <= $max && 0 === preg_match( self::NOT_ONE_LINE, $v );
	}

	/**
	 * The first rule `$input` breaks, in the person's words, or null (taskProblem). `add` needs a title; `update` checks
	 * only what is present. Whether a `due` has a zone is Tools'.
	 *
	 * @param array<string,mixed> $input The tool input.
	 * @param string              $mode  `add` or `update`.
	 */
	public static function problem( array $input, string $mode ): ?string {
		$has = static fn( string $k ) => array_key_exists( $k, $input ); // Present, as `!== undefined` is: a null is checked.
		if ( ( 'add' === $mode || $has( 'title' ) ) && ! self::one_line_of( $input['title'] ?? null, self::TITLE_MAX ) ) {
			return self::title_words();
		}
		if ( $has( 'list' ) && ! self::one_line_of( $input['list'], self::LIST_MAX ) ) {
			return self::list_words();
		}
		if ( $has( 'due' ) && ! ( is_string( $input['due'] ) && self::is_due( $input['due'] ) ) ) {
			return self::due_words();
		}
		if ( $has( 'timezone' ) && ! ( is_string( $input['timezone'] ) && self::is_zone( $input['timezone'] ) ) ) {
			return self::zone_unknown();
		}
		if ( $has( 'repeat' ) && ! ( is_string( $input['repeat'] ) && self::is_repeat( $input['repeat'] ) ) ) {
			return self::repeat_words();
		}
		if ( $has( 'link' ) && ! ( is_string( $input['link'] ) && self::is_link( $input['link'] ) ) ) {
			return self::link_words();
		}
		if ( $has( 'notes' ) && ! ( is_string( $input['notes'] ) && self::cp( $input['notes'] ) <= self::NOTES_MAX && mb_check_encoding( $input['notes'], 'UTF-8' ) ) ) {
			return self::notes_words();
		}
		if ( $has( 'level' ) && 'private' !== $input['level'] && 'public' !== $input['level'] ) {
			return self::level_words();
		}
		if ( $has( 'remind' ) && ! is_bool( $input['remind'] ) ) {
			return self::remind_words();
		}
		return null;
	}

	private static function str( mixed $v ): ?string {
		return is_string( $v ) ? $v : null;
	}

	/**
	 * A stored record as a task (readTask). A missing `done` is open, a missing `rev` is 0 (a file made by hand), a missing
	 * `list` is DEFAULT_LIST. A `due`, `repeat` or `timezone` breaking the rules reads as `date_broken`, with no due and no
	 * repeat, and every other field kept: it is still listed and counted.
	 *
	 * @return array{id: string, title: string, list: string, due: ?string, timezone: ?string, date_broken: bool, repeat: ?string, remind: bool, done: bool, done_at: ?string, rev: int, source: ?string, source_id: ?string, link: ?string, level: string, notes: string, created: string, updated: string}
	 */
	public static function read_task( Record $r ): array {
		$f           = $r->fields;
		$due         = self::str( $f['due'] ?? null );
		$timezone    = self::str( $f['timezone'] ?? null );
		$repeat      = self::str( $f['repeat'] ?? null );
		$date_broken = ( null !== $due && ( ! self::is_due( $due ) || null === $timezone || ! self::is_zone( $timezone ) ) ) || ( null !== $repeat && ! self::is_repeat( $repeat ) );
		$list        = self::str( $f['list'] ?? null );
		$rev         = $f['rev'] ?? null;
		return array(
			'id'          => $r->id,
			'title'       => self::str( $f['title'] ?? null ) ?? '',
			'list'        => null === $list || '' === $list ? self::DEFAULT_LIST : $list,
			'due'         => $date_broken ? null : $due,
			'timezone'    => $timezone,
			'date_broken' => $date_broken,
			'repeat'      => $date_broken ? null : $repeat,
			'remind'      => true === ( $f['remind'] ?? null ),
			'done'        => true === ( $f['done'] ?? null ),
			'done_at'     => self::str( $f['done_at'] ?? null ),
			'rev'         => is_int( $rev ) && $rev >= 0 ? $rev : 0,
			'source'      => self::str( $f['source'] ?? null ),
			'source_id'   => self::str( $f['source_id'] ?? null ),
			'link'        => self::str( $f['link'] ?? null ),
			'level'       => 'public' === ( $f['level'] ?? null ) ? 'public' : 'private',
			'notes'       => $r->body,
			'created'     => $r->created,
			'updated'     => $r->updated,
		);
	}

	/**
	 * `$f` in the order of record, keeping only declared names, with `done` always written (orderFields). Update and
	 * check-off write from the stored fields this way, so a field they don't touch (a hand-made value included) is kept.
	 *
	 * @param array<string,mixed> $f Fields.
	 * @return array<string,mixed>
	 */
	public static function order_fields( array $f ): array {
		$out = array();
		foreach ( array_keys( self::FIELDS ) as $name ) {
			if ( 'done' === $name ) {
				$out['done'] = true === ( $f['done'] ?? null );
			} elseif ( isset( $f[ $name ] ) ) {
				$out[ $name ] = $f[ $name ];
			}
		}
		return $out;
	}

	/**
	 * The fields a writer writes for a new task, in the order of record: `done` always, `remind` only when on (writeFields).
	 *
	 * @param array<string,mixed> $t A task, as read_task() gives one.
	 * @return array<string,mixed>
	 */
	public static function write_fields( array $t ): array {
		$out = array(
			'title' => $t['title'],
			'list'  => $t['list'],
		);
		foreach ( array( 'due', 'timezone' ) as $k ) {
			if ( null !== $t[ $k ] ) {
				$out[ $k ] = $t[ $k ];
			}
		}
		if ( $t['remind'] ) {
			$out['remind'] = true;
		}
		if ( null !== $t['repeat'] ) {
			$out['repeat'] = $t['repeat'];
		}
		$out['done'] = $t['done'];
		if ( null !== $t['done_at'] ) {
			$out['done_at'] = $t['done_at'];
		}
		$out['rev'] = $t['rev'];
		foreach ( array( 'source', 'link' ) as $k ) {
			if ( null !== $t[ $k ] ) {
				$out[ $k ] = $t[ $k ];
			}
		}
		$out['level'] = $t['level'];
		if ( null !== $t['source_id'] ) {
			$out['source_id'] = $t['source_id'];
		}
		return $out;
	}

	/**
	 * The zone's wall clock at unix second `$t` (wallAt).
	 *
	 * @return array{y: int, m: int, d: int, h: int, mi: int}
	 */
	public static function wall_at( int $t, string $zone ): array {
		$p = array_map( 'intval', explode( ' ', ( new DateTimeImmutable( '@' . $t ) )->setTimezone( new DateTimeZone( $zone ) )->format( 'Y n j G i' ) ) );
		return array(
			'y'  => $p[0],
			'm'  => $p[1],
			'd'  => $p[2],
			'h'  => $p[3],
			'mi' => $p[4],
		);
	}

	/** @param array{y: int, m: int, d: int, h: int, mi: int} $w A wall time. */
	private static function as_utc( array $w ): int {
		return gmmktime( $w['h'], $w['mi'], 0, $w['m'], $w['d'], $w['y'] );
	}

	/**
	 * The instant a wall time happens in `$zone` (instantOf): the first, when it happens twice; and when DST skips it,
	 * the first minute that does.
	 *
	 * @param array{y: int, m: int, d: int, h: int, mi: int} $w A wall time.
	 */
	public static function instant_of( array $w, string $zone ): int {
		$guess   = self::as_utc( $w );
		$offsets = array_values( array_unique( array_map( static fn( int $g ) => self::as_utc( self::wall_at( $g, $zone ) ) - $g, array( $guess - self::DAY, $guess, $guess + self::DAY ) ) ) );
		$exact   = array_values( array_filter( array_map( static fn( int $o ) => $guess - $o, $offsets ), static fn( int $t ) => self::as_utc( self::wall_at( $t, $zone ) ) === $guess ) );
		if ( array() !== $exact ) {
			return min( $exact );
		}
		$candidates = array_map( static fn( int $o ) => $guess - $o, $offsets );
		$lo         = min( $candidates );
		$hi         = max( $candidates );
		while ( $hi - $lo > self::MIN ) {
			$mid = $lo + (int) floor( ( $hi - $lo ) / 2 / self::MIN ) * self::MIN;
			if ( self::as_utc( self::wall_at( $mid, $zone ) ) >= $guess ) {
				$hi = $mid;
			} else {
				$lo = $mid;
			}
		}
		return $hi;
	}

	/** @return array{0: array{y: int, m: int, d: int, h: int, mi: int}, 1: bool} The wall time of a due, and whether it has a time. */
	private static function parse( string $due ): array {
		$parts = explode( ' ', $due );
		$day   = array_map( 'intval', explode( '-', $parts[0] ) );
		$time  = isset( $parts[1] ) ? array_map( 'intval', explode( ':', $parts[1] ) ) : array( 0, 0 );
		return array(
			array(
				'y'  => $day[0],
				'm'  => $day[1],
				'd'  => $day[2],
				'h'  => $time[0],
				'mi' => $time[1],
			),
			isset( $parts[1] ),
		);
	}

	/** @param array{y: int, m: int, d: int, h: int, mi: int} $w A wall time. */
	private static function format( array $w, bool $timed ): string {
		return sprintf( '%04d-%02d-%02d', $w['y'], $w['m'], $w['d'] ) . ( $timed ? sprintf( ' %02d:%02d', $w['h'], $w['mi'] ) : '' );
	}

	/**
	 * @param array{y: int, m: int, d: int, h: int, mi: int} $w A wall time.
	 * @return array{y: int, m: int, d: int, h: int, mi: int}
	 */
	private static function add_days( array $w, int $n ): array {
		$t = gmmktime( 0, 0, 0, $w['m'], $w['d'] + $n, $w['y'] );
		return array(
			'y' => (int) gmdate( 'Y', $t ),
			'm' => (int) gmdate( 'n', $t ),
			'd' => (int) gmdate( 'j', $t ),
		) + $w;
	}

	/**
	 * @param array{y: int, m: int, d: int, h: int, mi: int} $w A wall time.
	 * @return array{y: int, m: int, d: int, h: int, mi: int} That day at 00:00.
	 */
	private static function at_midnight( array $w ): array {
		return array_merge(
			$w,
			array(
				'h'  => 0,
				'mi' => 0,
			)
		);
	}

	/** When `$due` falls in `$zone`, in unix seconds: a day-only due is that day's midnight there (dueInstant). */
	public static function due_instant( string $due, string $zone ): int {
		return self::instant_of( self::parse( $due )[0], $zone );
	}

	/** When a task becomes overdue: a day-only one at the next midnight there, a timed one at its instant (overdueAt). */
	public static function overdue_at( string $due, string $zone ): int {
		list( $w, $timed ) = self::parse( $due );
		return $timed ? self::instant_of( $w, $zone ) : self::instant_of(
			self::add_days(
				self::at_midnight( $w ),
				1
			),
			$zone
		);
	}

	/**
	 * A repeating task's next due: the first slot strictly after `$now`, in `$zone`, in `$due`'s own form (nextDue). The
	 * month and year forms keep their anchor, landing on the month's last day when it doesn't exist.
	 *
	 * @throws \RuntimeException When `$repeat` is no repeat, or no slot comes within 400 years.
	 */
	public static function next_due( string $due, string $repeat, string $zone, int $now ): string {
		list( $w, $timed ) = self::parse( $due );
		$after             = static fn( array $c ): bool => self::instant_of( $c, $zone ) > $now;
		$anchor_month      = 1 === preg_match( '/^month:(\d+)$/D', $repeat, $am ) ? (int) $am[1] : null;
		$anchor_year       = 1 === preg_match( '/^year:(\d{2})-(\d{2})$/D', $repeat, $ay ) ? array( (int) $ay[1], (int) $ay[2] ) : null;
		$today             = self::wall_at( $now, $zone );
		$midnight          = static fn( array $x ) => self::as_utc(
			self::at_midnight( $x )
		);
		$days              = (int) floor( ( $midnight( $today ) - $midnight( $w ) ) / self::DAY );
		$months            = ( $today['y'] - $w['y'] ) * 12 + ( $today['m'] - $w['m'] );
		if ( 'week' === $repeat ) {
			$steps = (int) floor( $days / 7 );
		} elseif ( null !== $anchor_month ) {
			$steps = $months;
		} elseif ( null !== $anchor_year ) {
			$steps = $today['y'] - $w['y'];
		} else {
			$steps = $days;
		}
		$start = max( 1, $steps - 1 );
		for ( $i = $start; $i <= $start + 400 * 366; $i++ ) {
			if ( 'day' === $repeat ) {
				$c = self::add_days( $w, $i );
			} elseif ( 'week' === $repeat ) {
				$c = self::add_days( $w, 7 * $i );
			} elseif ( 'weekday' === $repeat ) {
				$c   = self::add_days( $w, $i );
				$dow = (int) gmdate( 'w', gmmktime( 0, 0, 0, $c['m'], $c['d'], $c['y'] ) );
				if ( 0 === $dow || 6 === $dow ) {
					continue;
				}
			} elseif ( null !== $anchor_month ) {
				$n = $w['m'] - 1 + $i;
				$y = $w['y'] + intdiv( $n, 12 );
				$m = ( $n % 12 ) + 1;
				$c = array_merge(
					$w,
					array(
						'y' => $y,
						'm' => $m,
						'd' => min( $anchor_month, self::days_in( $y, $m ) ),
					)
				);
			} elseif ( null !== $anchor_year ) {
				$y = $w['y'] + $i;
				$m = $anchor_year[0];
				$c = array_merge(
					$w,
					array(
						'y' => $y,
						'm' => $m,
						'd' => min( $anchor_year[1], self::days_in( $y, $m ) ),
					)
				);
				// The anchor's own year may come first, when the due sat before it that year.
				$same = array_merge(
					$w,
					array(
						'm' => $m,
						'd' => min( $anchor_year[1], self::days_in( $w['y'], $m ) ),
					)
				);
				if ( $i === $start && self::as_utc( $same ) > self::as_utc( $w ) && $after( $same ) ) {
					return self::format( $same, $timed );
				}
			} else {
				throw new \RuntimeException( 'not a repeat' );
			}
			if ( $after( $c ) ) {
				return self::format( $c, $timed );
			}
		}
		throw new \RuntimeException( 'no slot within 400 years' );
	}

	/**
	 * Which part of the list a task sits in, in its own zone: overdue, today, the next 7 days, later, or no date (bucket).
	 *
	 * @param array<string,mixed> $t A task, as read_task() gives one.
	 */
	public static function bucket( array $t, int $now ): string {
		if ( null === $t['due'] || null === $t['timezone'] ) {
			return 'none';
		}
		if ( $now >= self::overdue_at( $t['due'], $t['timezone'] ) ) {
			return 'overdue';
		}
		$today = self::wall_at( $now, $t['timezone'] );
		$w     = self::parse( $t['due'] )[0];
		$days  = ( gmmktime( 0, 0, 0, $w['m'], $w['d'], $w['y'] ) - gmmktime( 0, 0, 0, $today['m'], $today['d'], $today['y'] ) ) / self::DAY;
		if ( $days <= 0 ) {
			return 'today';
		}
		return $days <= 7 ? 'week' : 'later';
	}
}
