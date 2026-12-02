<?php
/**
 * Evaluate display rules without Elementor or WordPress state.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Builder;

use DateTimeImmutable;

final class Visibility {

	/**
	 * @param array{audience: string, roles: string[], start: string, end: string} $rules Saved conditions.
	 * @param string[]                                                             $roles Current user's roles.
	 */
	public static function allows( array $rules, bool $logged_in, array $roles, DateTimeImmutable $now ): bool {
		switch ( $rules['audience'] ) {
			case 'guest':
				if ( $logged_in ) {
					return false;
				}
				break;
			case 'member':
				if ( ! $logged_in || ( $rules['roles'] && ! array_intersect( $roles, $rules['roles'] ) ) ) {
					return false;
				}
				break;
			case 'everyone':
				break;
			default:
				return false;
		}

		$start = self::boundary( $rules['start'], $now );
		$end   = self::boundary( $rules['end'], $now );
		if ( false === $start || false === $end || ( $start && $end && $start >= $end ) ) {
			return false;
		}

		return ( ! $start || $start <= $now ) && ( ! $end || $now < $end );
	}

	/** @return DateTimeImmutable|null|false No boundary, parsed boundary, or invalid input. */
	private static function boundary( string $value, DateTimeImmutable $now ) {
		if ( '' === $value ) {
			return null;
		}
		if ( ! preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}(?::[0-9]{2})?$/D', $value ) ) {
			return false;
		}

		$format = strlen( $value ) === 16 ? 'Y-m-d H:i' : 'Y-m-d H:i:s';
		$date   = DateTimeImmutable::createFromFormat( '!' . $format, $value, $now->getTimezone() );
		return $date && $date->format( $format ) === $value ? $date : false;
	}
}
