<?php

namespace Plover\Form\Utils;

/**
 * Helper class for datetime.
 *
 * @since 1.0.0
 */
class DateRangeResolver {
	/**
	 * Resolve a value into a [start_timestamp, end_timestamp] interval.
	 *
	 * Accepted inputs:
	 *  - \DateTimeInterface                     : both endpoints equal its timestamp.
	 *  - int                                    : treated as a Unix timestamp (seconds).
	 *  - relative keywords                      : see parseRelativeKeywordRange().
	 *  - "Y-m-d" date string                    : expanded to 00:00:00 ~ 23:59:59 of that day.
	 *  - any DateTimeImmutable-parsable string  : a single-point interval.
	 *
	 * @param mixed $value
	 * @param \DateTimeZone|null $timezone Timezone used to interpret strings.
	 *                                     Defaults to the PHP default timezone.
	 *
	 * @return array{0:int,1:int}|null Null when the value cannot be parsed.
	 */
	public static function toTimestampRange( $value, ?\DateTimeZone $timezone = null ): ?array {
		if ( $value instanceof \DateTimeInterface ) {
			$ts = $value->getTimestamp();

			return [ $ts, $ts ];
		}

		// Treat int value as a Unix timestamp (seconds).
		if ( is_int( $value ) ) {
			return [ $value, $value ];
		}

		// Only strings are handled below.
		if ( ! is_string( $value ) ) {
			return null;
		}

		$raw = trim( $value );
		if ( $raw === '' ) {
			return null;
		}

		// Parse relative time keywords
		$range = self::parseRelativeKeywordRange( strtolower( $raw ), $timezone );
		if ( $range !== null ) {
			return [ $range[0]->getTimestamp(), $range[1]->getTimestamp() ];
		}

		// If only a date format is provided (such as Y-m-d),
		// it is automatically expanded to cover the hours from 00:00:00 to 23:59:59 on that day.
		if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $raw ) ) {
			$start = strtotime( $raw . ' 00:00:00' );
			$end   = strtotime( $raw . ' 23:59:59' );

			return [ $start, $end ];
		}

		try {
			$dt = new \DateTimeImmutable( $raw, $timezone );
		} catch ( \Exception $e ) {
			return null;
		}

		$ts = $dt->getTimestamp();

		return [ $ts, $ts ];
	}

	/**
	 * Parse a relative time keyword into a [start, end] DateTimeImmutable interval.
	 *
	 * Supported keywords:
	 *  today, yesterday, tomorrow,
	 *  this-week, last-week, next-week,
	 *  this-month, last-month, next-month,
	 *  this-year, last-year, next-year.
	 *
	 * Weeks start on Monday.
	 *
	 * @param string $keyword
	 * @param \DateTimeZone|null $timezone Timezone used when $now is not provided.
	 * @param \DateTimeImmutable|null $now Injectable "current time" for testing.
	 *
	 * @return array{0:\DateTimeImmutable,1:\DateTimeImmutable}|null
	 */
	private static function parseRelativeKeywordRange( string $keyword, ?\DateTimeZone $timezone = null, ?\DateTimeImmutable $now = null ): ?array {
		$keyword = strtolower( trim( $keyword ) );
		$now     = $now ?? new \DateTimeImmutable( 'now', $timezone );

		switch ( $keyword ) {
			case 'today':
				return [ $now->setTime( 0, 0, 0 ), $now->setTime( 23, 59, 59 ) ];
			case 'yesterday':
				$y = $now->modify( '-1 day' );

				return [ $y->setTime( 0, 0, 0 ), $y->setTime( 23, 59, 59 ) ];
			case 'tomorrow':
				$t = $now->modify( '+1 day' );

				return [ $t->setTime( 0, 0, 0 ), $t->setTime( 23, 59, 59 ) ];
			case 'this-week':
				return [
					$now->modify( 'monday this week' )->setTime( 0, 0, 0 ),
					$now->modify( 'sunday this week' )->setTime( 23, 59, 59 )
				];
			case 'last-week':
				return [
					$now->modify( 'monday last week' )->setTime( 0, 0, 0 ),
					$now->modify( 'sunday last week' )->setTime( 23, 59, 59 )
				];
			case 'next-week':
				return [
					$now->modify( 'monday next week' )->setTime( 0, 0, 0 ),
					$now->modify( 'sunday next week' )->setTime( 23, 59, 59 )
				];
			case 'this-month':
				return [
					$now->modify( 'first day of this month' )->setTime( 0, 0, 0 ),
					$now->modify( 'last day of this month' )->setTime( 23, 59, 59 )
				];
			case 'last-month':
				return [
					$now->modify( 'first day of last month' )->setTime( 0, 0, 0 ),
					$now->modify( 'last day of last month' )->setTime( 23, 59, 59 )
				];
			case 'next-month':
				return [
					$now->modify( 'first day of next month' )->setTime( 0, 0, 0 ),
					$now->modify( 'last day of next month' )->setTime( 23, 59, 59 )
				];
			case 'this-year':
				return [
					$now->setDate( (int) $now->format( 'Y' ), 1, 1 )->setTime( 0, 0, 0 ),
					$now->setDate( (int) $now->format( 'Y' ), 12, 31 )->setTime( 23, 59, 59 )
				];
			case 'last-year':
				$year = (int) $now->format( 'Y' ) - 1;

				return [
					$now->setDate( $year, 1, 1 )->setTime( 0, 0, 0 ),
					$now->setDate( $year, 12, 31 )->setTime( 23, 59, 59 )
				];
			case 'next-year':
				$year = (int) $now->format( 'Y' ) + 1;

				return [
					$now->setDate( $year, 1, 1 )->setTime( 0, 0, 0 ),
					$now->setDate( $year, 12, 31 )->setTime( 23, 59, 59 )
				];
			default:
				return null;
		}
	}
}