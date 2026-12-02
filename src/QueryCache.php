<?php
/**
 * Bounded cache for public directory queries.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

use WP_Post;

final class QueryCache {

	public const VERSION = 'cl_case_library_cache_version';

	private const SLOT_PREFIX = 'cl_case_query_';
	private const SLOT_COUNT  = 128;

	public static function hooks(): void {
		add_action( 'save_post_cl_case', array( self::class, 'invalidate' ), 20 );
		add_action( 'deleted_post', array( self::class, 'post_deleted' ), 10, 2 );
		add_action( 'edited_term', array( self::class, 'term_changed' ), 10, 3 );
		add_action( 'delete_term', array( self::class, 'term_changed' ), 10, 3 );
		add_action( 'set_object_terms', array( self::class, 'relationships_set' ), 10, 6 );
		add_action( 'deleted_term_relationships', array( self::class, 'relationships_deleted' ), 10, 3 );
		add_action( 'rest_after_insert_cl_case', array( self::class, 'invalidate' ) );
	}

	public static function invalidate(): void {
		update_option( self::VERSION, wp_generate_uuid4(), false );
	}

	public static function post_deleted( int $post_id, WP_Post $post ): void {
		if ( Content::POST_TYPE === $post->post_type ) {
			self::invalidate();
		}
	}

	public static function term_changed( int $term_id, int $tt_id, string $taxonomy ): void {
		if ( in_array( $taxonomy, Content::TAXONOMIES, true ) ) {
			self::invalidate();
		}
	}

	/**
	 * @param int                          $object_id Related post ID.
	 * @param int|string|array<int|string> $terms Term input.
	 * @param string[]                     $tt_ids New term taxonomy IDs.
	 * @param string                       $taxonomy Taxonomy key.
	 * @param bool                         $append Whether this is an append operation.
	 * @param string[]                     $old_tt_ids Previous term taxonomy IDs.
	 */
	public static function relationships_set( int $object_id, $terms, array $tt_ids, string $taxonomy, bool $append, array $old_tt_ids ): void {
		if ( ( $append || array_diff( $tt_ids, $old_tt_ids ) )
			&& in_array( $taxonomy, Content::TAXONOMIES, true )
			&& Content::POST_TYPE === get_post_type( $object_id ) ) {
			self::invalidate();
		}
	}

	/** @param int[] $tt_ids Removed term taxonomy IDs. */
	public static function relationships_deleted( int $object_id, array $tt_ids, string $taxonomy ): void {
		if ( in_array( $taxonomy, Content::TAXONOMIES, true ) && Content::POST_TYPE === get_post_type( $object_id ) ) {
			self::invalidate();
		}
	}

	/**
	 * @param array<string, mixed>                      $args Normalized WP_Query arguments.
	 * @param callable(): array{ids: int[], total: int} $query Database query.
	 * @return array{ids: int[], total: int}
	 */
	public static function remember( array $args, int $ttl, callable $query ): array {
		if ( 0 === $ttl ) {
			return $query();
		}

		$json = wp_json_encode( $args );
		if ( false === $json ) {
			return $query();
		}
		$fingerprint = hash( 'sha256', $json );
		$slot        = self::SLOT_PREFIX . ( hexdec( substr( $fingerprint, 0, 2 ) ) % self::SLOT_COUNT );
		$version     = (string) get_option( self::VERSION, '0' );
		$entry       = get_transient( $slot );
		if ( is_array( $entry ) && isset( $entry['version'], $entry['fingerprint'], $entry['result'] )
			&& $entry['version'] === $version && $entry['fingerprint'] === $fingerprint ) {
			/** @var array{ids: int[], total: int} $result */
			$result = $entry['result'];
			return $result;
		}

		$result = $query();
		set_transient(
			$slot,
			array(
				'version'     => $version,
				'fingerprint' => $fingerprint,
				'result'      => $result,
			),
			$ttl
		);
		return $result;
	}

	public static function clear(): void {
		for ( $slot = 0; $slot < self::SLOT_COUNT; ++$slot ) {
			delete_transient( self::SLOT_PREFIX . $slot );
		}
		delete_option( self::VERSION );
	}
}
