<?php
/**
 * Public REST results, argument validation, and cache consistency.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Tests;

use CaseLibrary\CasesController;
use CaseLibrary\Content;
use CaseLibrary\QueryCache;
use CaseLibrary\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_UnitTestCase;

final class DirectoryTest extends WP_UnitTestCase {

	public function test_public_filters_sort_and_pagination(): void {
		$energy   = self::factory()->term->create( array( 'taxonomy' => Content::INDUSTRY ) );
		$transit  = self::factory()->term->create( array( 'taxonomy' => Content::INDUSTRY ) );
		$research = self::factory()->term->create( array( 'taxonomy' => Content::SERVICE ) );
		$design   = self::factory()->term->create( array( 'taxonomy' => Content::SERVICE ) );
		$first    = $this->fixture( 'Atlas Research', $energy, $research );
		$second   = $this->fixture( 'Compass Research', $transit, $research );
		$this->fixture( 'Harbor Research', $energy, $design );
		$this->fixture( 'Hidden Research', $energy, $research, array( 'post_password' => 'protected' ) );
		$this->fixture( 'Draft Research', $energy, $research, array( 'post_status' => 'draft' ) );
		$this->fixture( 'Private Research', $energy, $research, array( 'post_status' => 'private' ) );

		$filters = array(
			'industry' => array( (string) $transit, $energy ),
			'service'  => array( $research ),
			'orderby'  => 'title',
			'order'    => 'ASC',
			'search'   => 'Research',
			'per_page' => '1',
		);

		$response = $this->request( $filters );
		self::assertSame( 200, $response->get_status() );
		self::assertSame( array( $first ), array_column( $response->get_data()['items'], 'id' ) );
		self::assertSame( '2', $response->get_headers()['X-WP-Total'] );
		self::assertSame( '2', $response->get_headers()['X-WP-TotalPages'] );

		$response = $this->request( $filters + array( 'page' => '2' ) );
		self::assertSame( array( $second ), array_column( $response->get_data()['items'], 'id' ) );
		self::assertSame( 400, $this->request( $filters + array( 'page' => 3 ) )->get_status() );
		$empty = $this->request( array( 'search' => 'No case matches this phrase' ) );
		self::assertSame( array(), $empty->get_data()['items'] );
		self::assertSame( 0, $empty->get_data()['pagination']['total_pages'] );
	}

	public function test_rejects_invalid_collection_parameters(): void {
		foreach (
			array(
				array( 'industry' => '1,2' ),
				array( 'service' => array( 'id' => 1 ) ),
				array( 'service' => array( true ) ),
				array( 'industry' => array( '3.5' ) ),
				array( 'industry' => array_fill( 0, 101, 1 ) ),
				array( 'search' => array( 'text' ) ),
				array( 'search' => str_repeat( 'a', 201 ) ),
				array( 'page' => '1e2' ),
				array( 'page' => '-1' ),
				array( 'page' => (string) PHP_INT_MAX . '0' ),
				array( 'per_page' => 51 ),
				array( 'orderby' => 'rand' ),
				array( 'order' => 'neither' ),
			) as $params
		) {
			$response = $this->request( $params );
			self::assertSame( 400, $response->get_status(), wp_json_encode( $params ) );
			self::assertSame( 'rest_invalid_param', $response->get_data()['code'] );
		}
	}

	public function test_cache_reuses_queries_and_invalidates_on_content_changes(): void {
		$industry = self::factory()->term->create( array( 'taxonomy' => Content::INDUSTRY ) );
		$service  = self::factory()->term->create( array( 'taxonomy' => Content::SERVICE ) );
		$id       = $this->fixture( 'Atlas Research', $industry, $service );
		$version  = get_option( QueryCache::VERSION );
		$calls    = 0;

		$args  = array( 's' => 'Atlas' );
		$query = static function () use ( &$calls, $id ): array {
			++$calls;
			return array(
				'ids'   => array( $id ),
				'total' => 1,
			);
		};

		QueryCache::remember( $args, 300, $query );
		QueryCache::remember( $args, 300, $query );
		self::assertSame( 1, $calls );

		wp_update_post(
			array(
				'ID'         => $id,
				'post_title' => 'Atlas Updated',
			)
		);
		self::assertNotSame( $version, get_option( QueryCache::VERSION ) );
		QueryCache::remember( $args, 300, $query );
		self::assertSame( 2, $calls );

		$version = get_option( QueryCache::VERSION );
		wp_update_term( $industry, Content::INDUSTRY, array( 'name' => 'Energy' ) );
		self::assertNotSame( $version, get_option( QueryCache::VERSION ) );
		$version = get_option( QueryCache::VERSION );
		wp_remove_object_terms( $id, $industry, Content::INDUSTRY );
		self::assertNotSame( $version, get_option( QueryCache::VERSION ) );
		$version = get_option( QueryCache::VERSION );
		wp_delete_post( $id, true );
		self::assertNotSame( $version, get_option( QueryCache::VERSION ) );
		$version = get_option( QueryCache::VERSION );
		update_option( Settings::OPTION, array( 'cache_ttl' => 0 ) );
		self::assertNotSame( $version, get_option( QueryCache::VERSION ) );
		QueryCache::remember( $args, 0, $query );
		QueryCache::remember( $args, 0, $query );
		self::assertSame( 4, $calls );
	}

	public function test_old_query_cannot_become_current_during_invalidation(): void {
		$args = array( 's' => 'in-flight' );
		QueryCache::remember(
			$args,
			300,
			static function (): array {
				QueryCache::invalidate();
				return array(
					'ids'   => array( 111 ),
					'total' => 1,
				);
			}
		);
		$fresh = QueryCache::remember(
			$args,
			300,
			static fn (): array => array(
				'ids'   => array( 222 ),
				'total' => 1,
			)
		);
		self::assertSame( array( 222 ), $fresh['ids'] );
	}

	/** @param array<string, mixed> $extra Post overrides. */
	private function fixture( string $title, int $industry, int $service, array $extra = array() ): int {
		$id = self::factory()->post->create(
			$extra + array(
				'post_type'   => Content::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => $title,
			)
		);
		wp_set_object_terms( $id, $industry, Content::INDUSTRY );
		wp_set_object_terms( $id, $service, Content::SERVICE );
		return $id;
	}

	/** @param array<string, mixed> $params Collection arguments. */
	private function request( array $params ): WP_REST_Response {
		$request = new WP_REST_Request( 'GET', '/' . CasesController::ROUTE );
		$request->set_query_params( $params );
		return rest_do_request( $request );
	}
}
