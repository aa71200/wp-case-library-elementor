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

	private const INDEX      = 'cl_case_library_cache_keys';
	private const KEY_PREFIX = 'cl_case_query_';
	private const MAX_KEYS   = 128;

	public static function hooks(): void {
		add_action( 'save_post_cl_case', array( self::class, 'post_saved' ), 20 );
		add_action( 'deleted_post', array( self::class, 'post_deleted' ), 10, 2 );
		add_action( 'edited_term', array( self::class, 'term_changed' ), 10, 3 );
		add_action( 'delete_term', array( self::class, 'term_changed' ), 10, 3 );
		add_action( 'set_object_terms', array( self::class, 'relationships_set' ), 10, 6 );
		add_action( 'deleted_term_relationships', array( self::class, 'relationships_deleted' ), 10, 3 );
		add_action( 'rest_after_insert_cl_case', array( self::class, 'invalidate' ) );
	}

	public static function post_saved( int $post_id ): void {
		if ( wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}
		self::invalidate();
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
		$key         = self::KEY_PREFIX . $fingerprint;
		$version     = (string) get_option( self::VERSION, '0' );
		$entry       = get_transient( $key );
		if ( is_array( $entry ) && isset( $entry['version'], $entry['fingerprint'], $entry['result'] )
			&& $entry['version'] === $version && $entry['fingerprint'] === $fingerprint ) {
			/** @var array{ids: int[], total: int} $result */
			$result = $entry['result'];
			return $result;
		}

		$result = $query();
		if ( (string) get_option( self::VERSION, '0' ) === $version ) {
			set_transient(
				$key,
				array(
					'version'     => $version,
					'fingerprint' => $fingerprint,
					'result'      => $result,
				),
				$ttl
			);
			self::track_key( $key );
		}
		return $result;
	}

	private static function track_key( string $key ): void {
		$raw  = get_option( self::INDEX, array() );
		$keys = is_array( $raw ) ? array_values( array_filter( $raw, 'is_string' ) ) : array();
		$keys = array_values( array_diff( $keys, array( $key ) ) );
		array_push( $keys, $key );

		$overflow = count( $keys ) - self::MAX_KEYS;
		for ( $index = 0; $index < $overflow; ++$index ) {
			$evicted = array_shift( $keys );
			if ( is_string( $evicted ) && '' !== $evicted ) {
				delete_transient( $evicted );
			}
		}

		update_option( self::INDEX, $keys, false );
	}

	public static function clear(): void {
		global $wpdb;

		$keys = get_option( self::INDEX, array() );
		if ( is_array( $keys ) ) {
			foreach ( $keys as $key ) {
				if ( is_string( $key ) && '' !== $key ) {
					delete_transient( $key );
				}
			}
		}

		$transient = $wpdb->esc_like( '_transient_' . self::KEY_PREFIX ) . '%';
		$timeout   = $wpdb->esc_like( '_transient_timeout_' . self::KEY_PREFIX ) . '%';
		// Uninstall removes any orphaned database transient rows missed by bounded tracking.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $transient, $timeout ) );

		delete_option( self::INDEX );
		delete_option( self::VERSION );
	}
}
