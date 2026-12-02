<?php
/**
 * Delete the library data owned by each site.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

final class Uninstall {

	public static function run(): void {
		Sites::each( array( self::class, 'site' ) );
		delete_metadata( 'user', 0, Builder\Integration::DISMISSED_META, '', true );
	}

	public static function site(): void {
		if ( Settings::get()['delete_on_exit'] ) {
			if ( ! post_type_exists( Content::POST_TYPE ) ) {
				Content::register();
			}

			self::delete_posts();
			foreach ( Content::TAXONOMIES as $taxonomy ) {
				$terms = get_terms(
					array(
						'taxonomy'   => $taxonomy,
						'fields'     => 'ids',
						'hide_empty' => false,
					)
				);
				if ( is_array( $terms ) ) {
					foreach ( $terms as $term_id ) {
						wp_delete_term( (int) $term_id, $taxonomy );
					}
				}
			}
		}

		delete_option( Settings::OPTION );
		QueryCache::clear();
		delete_option( 'rewrite_rules' );
	}

	private static function delete_posts(): void {
		global $wpdb;

		$after = 0;
		do {
			// A cursor covers every post status and advances even if a delete hook vetoes one row.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND ID > %d ORDER BY ID ASC LIMIT 100", Content::POST_TYPE, $after ) );
			foreach ( $ids as $id ) {
				$after = (int) $id;
				wp_delete_post( $after, true );
			}
			$count = count( $ids );
		} while ( 100 === $count );
	}
}
