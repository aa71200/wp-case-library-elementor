<?php
/**
 * Core WordPress registration, persistence, and cleanup tests.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Tests;

use CaseLibrary\Admin;
use CaseLibrary\CaseMeta;
use CaseLibrary\Content;
use CaseLibrary\Plugin;
use CaseLibrary\QueryCache;
use CaseLibrary\Settings;
use CaseLibrary\Uninstall;
use WP_REST_Request;
use WP_UnitTestCase;

final class CoreTest extends WP_UnitTestCase {

	public function test_registration_and_rewrites(): void {
		$type = get_post_type_object( Content::POST_TYPE );
		self::assertTrue( $type->show_in_rest );
		self::assertSame( 'case-studies', $type->has_archive );
		self::assertTrue( post_type_supports( Content::POST_TYPE, 'custom-fields' ) );
		foreach ( Content::TAXONOMIES as $taxonomy ) {
			self::assertTrue( get_taxonomy( $taxonomy )->show_in_rest );
			self::assertTrue( is_object_in_taxonomy( Content::POST_TYPE, $taxonomy ) );
		}

		$this->set_permalink_structure( '/%postname%/' );
		Plugin::activate( false );
		self::assertArrayHasKey( 'case-studies/?$', get_option( 'rewrite_rules' ) );

		update_option( Settings::OPTION, array( 'archive_slug' => 'client-work' ) );
		self::assertFalse( get_option( 'rewrite_rules' ) );
		Plugin::deactivate( false );
		self::assertArrayNotHasKey( 'case-studies/?$', get_option( 'rewrite_rules' ) );
		Plugin::activate( false );
		self::assertArrayHasKey( 'client-work/?$', get_option( 'rewrite_rules' ) );

		delete_option( Settings::OPTION );
		Plugin::deactivate( false );
		Plugin::activate( false );
	}

	public function test_settings_api_normalizes_fields(): void {
		Settings::register();
		update_option(
			Settings::OPTION,
			array(
				'archive_slug'   => 'Client Outcomes',
				'cache_ttl'      => '0',
				'per_page'       => '71',
				'delete_on_exit' => '1',
			)
		);

		self::assertSame(
			array(
				'archive_slug'   => 'client-outcomes',
				'cache_ttl'      => 0,
				'per_page'       => 50,
				'delete_on_exit' => true,
			),
			Settings::get()
		);

		$clean = Settings::sanitize(
			array(
				'archive_slug'   => 'wp-json',
				'cache_ttl'      => '2e2',
				'per_page'       => 0,
				'delete_on_exit' => array( 1 ),
			)
		);
		self::assertSame( 'client-outcomes', $clean['archive_slug'] );
		self::assertSame( 0, $clean['cache_ttl'] );
		self::assertSame( 1, $clean['per_page'] );
		self::assertFalse( $clean['delete_on_exit'] );
		self::assertNotEmpty( get_settings_errors( Settings::OPTION ) );
		unregister_setting( 'cl_case_library', Settings::OPTION );
	}

	public function test_meta_box_nonce_and_post_capability(): void {
		$id       = self::factory()->post->create( array( 'post_type' => Content::POST_TYPE ) );
		$key      = CaseMeta::KEYS['metric_value'];
		$previous = $_POST; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- Preserve the test runner's input.
		try {
			wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
			$_POST = array( 'cl_case_details' => array( 'metric_value' => '<b>32%</b>' ) );
			Admin::save( $id );
			self::assertSame( '', get_post_meta( $id, $key, true ) );

			$_POST['cl_case_details_nonce'] = wp_create_nonce( 'cl_save_case_details' );
			Admin::save( $id );
			self::assertSame( '32%', get_post_meta( $id, $key, true ) );

			wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
			$_POST['cl_case_details_nonce']           = wp_create_nonce( 'cl_save_case_details' );
			$_POST['cl_case_details']['metric_value'] = '99%';
			Admin::save( $id );
			self::assertSame( '32%', get_post_meta( $id, $key, true ) );
		} finally {
			wp_set_current_user( 0 );
			$_POST = $previous;
		}
	}

	public function test_registered_sanitizer_and_rest_metadata_permissions(): void {
		// The WordPress suite unregisters metadata between tests.
		CaseMeta::register();
		$id  = self::factory()->post->create(
			array(
				'post_type'   => Content::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		$url = CaseMeta::KEYS['external_url'];
		update_post_meta( $id, $url, 'javascript:alert(1)' );
		self::assertSame( '', CaseMeta::read( $id )['external_url'] );
		self::assertSame( '', CaseMeta::sanitize( 'external_url', '//example.test/path' ) );
		self::assertSame( '', CaseMeta::sanitize( 'external_url', 'https://user@example.test' ) );
		self::assertSame( '', CaseMeta::sanitize( 'client_name', array( 'Acme' ) ) );

		$route      = '/wp/v2/cl_case/' . $id;
		$wp_request = new WP_REST_Request( 'POST', $route );
		$wp_request->set_param(
			'meta',
			array(
				$url                          => 'https://example.test/results?a=b&c=d',
				CaseMeta::KEYS['client_name'] => '<em>Northline</em>',
			)
		);

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );
		self::assertSame( 403, rest_do_request( $wp_request )->get_status() );

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		self::assertSame( 200, rest_do_request( $wp_request )->get_status() );
		self::assertSame( 'https://example.test/results?a=b&c=d', CaseMeta::read( $id )['external_url'] );
		self::assertSame( 'Northline', CaseMeta::read( $id )['client_name'] );

		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'private-fixture',
			)
		);
		wp_set_current_user( 0 );
		$public = rest_do_request( new WP_REST_Request( 'GET', $route ) );
		self::assertSame( 200, $public->get_status() );
		self::assertArrayNotHasKey( 'meta', $public->get_data() );
	}

	public function test_uninstall_respects_opt_in_and_clears_owned_cache(): void {
		$id   = self::factory()->post->create(
			array(
				'post_type'   => Content::POST_TYPE,
				'post_status' => 'draft',
			)
		);
		$term = self::factory()->term->create( array( 'taxonomy' => Content::INDUSTRY ) );
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		update_post_meta( $id, CaseMeta::KEYS['client_name'], 'Northline' );

		QueryCache::remember(
			array( 'example' => true ),
			300,
			static fn (): array => array(
				'ids'   => array(),
				'total' => 0,
			)
		);
		Uninstall::site();
		self::assertFalse( get_option( Settings::OPTION ) );
		self::assertFalse( get_option( QueryCache::VERSION ) );
		self::assertNotNull( get_post( $id ) );
		self::assertNotNull( get_term( $term ) );

		update_option( Settings::OPTION, array( 'delete_on_exit' => true ) );
		Uninstall::site();
		self::assertNull( get_post( $id ) );
		self::assertNull( get_term( $term ) );
		self::assertSame( '', get_post_meta( $id, CaseMeta::KEYS['client_name'], true ) );
		self::assertNotNull( get_post( $page ) );
		self::assertFalse( get_option( Settings::OPTION ) );
		self::assertFalse( get_option( QueryCache::VERSION ) );

		if ( is_multisite() ) {
			$this->assert_network_uninstall_uses_local_settings();
		}
	}

	private function assert_network_uninstall_uses_local_settings(): void {
		$origin = get_current_blog_id();
		$first  = self::factory()->blog->create();
		$second = self::factory()->blog->create();

		switch_to_blog( $first );
		$retained = self::factory()->post->create( array( 'post_type' => Content::POST_TYPE ) );
		update_option( Settings::OPTION, array( 'delete_on_exit' => false ) );
		restore_current_blog();

		switch_to_blog( $second );
		$removed = self::factory()->post->create( array( 'post_type' => Content::POST_TYPE ) );
		update_option( Settings::OPTION, array( 'delete_on_exit' => true ) );
		restore_current_blog();

		Uninstall::run();
		self::assertSame( $origin, get_current_blog_id() );
		self::assertInstanceOf( \WP_Post::class, get_blog_post( $first, $retained ) );
		self::assertNull( get_blog_post( $second, $removed ) );
		self::assertFalse( get_blog_option( $first, Settings::OPTION ) );
		self::assertFalse( get_blog_option( $second, Settings::OPTION ) );
	}
}
