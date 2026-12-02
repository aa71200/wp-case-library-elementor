<?php
/**
 * Iterate sites for network lifecycle operations.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

final class Sites {

	public static function each( callable $callback, int $network_id = 0 ): void {
		if ( ! is_multisite() ) {
			$callback();
			return;
		}

		$offset = 0;
		do {
			$sites = get_sites(
				array(
					'fields'     => 'ids',
					'number'     => 100,
					'offset'     => $offset,
					'network_id' => $network_id,
				)
			);
			foreach ( $sites as $site_id ) {
				switch_to_blog( (int) $site_id );
				try {
					$callback();
				} finally {
					restore_current_blog();
				}
			}
			$count   = count( $sites );
			$offset += $count;
		} while ( 100 === $count );
	}
}
