<?php
/**
 * Case studies and their taxonomies.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

use WP_Post;
use WP_Query;

final class Content {

	public const POST_TYPE = 'cl_case';
	public const INDUSTRY  = 'cl_industry';
	public const SERVICE   = 'cl_service';

	public const TAXONOMIES = array( self::INDUSTRY, self::SERVICE );

	public static function register(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Case Studies', 'wp-case-library-elementor' ),
					'singular_name' => __( 'Case Study', 'wp-case-library-elementor' ),
					'add_new_item'  => __( 'Add Case Study', 'wp-case-library-elementor' ),
					'edit_item'     => __( 'Edit Case Study', 'wp-case-library-elementor' ),
					'new_item'      => __( 'New Case Study', 'wp-case-library-elementor' ),
					'view_item'     => __( 'View Case Study', 'wp-case-library-elementor' ),
					'search_items'  => __( 'Search Case Studies', 'wp-case-library-elementor' ),
				),
				'public'       => true,
				'show_in_rest' => true,
				'has_archive'  => Settings::get()['archive_slug'],
				'rewrite'      => array(
					'slug'       => 'case-study',
					'with_front' => false,
				),
				'menu_icon'    => 'dashicons-portfolio',
				'supports'     => array( 'title', 'editor', 'thumbnail', 'excerpt', 'custom-fields', 'revisions' ),
			)
		);

		register_taxonomy(
			self::INDUSTRY,
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Industries', 'wp-case-library-elementor' ),
					'singular_name' => __( 'Industry', 'wp-case-library-elementor' ),
					'search_items'  => __( 'Search Industries', 'wp-case-library-elementor' ),
					'edit_item'     => __( 'Edit Industry', 'wp-case-library-elementor' ),
					'add_new_item'  => __( 'Add Industry', 'wp-case-library-elementor' ),
				),
				'public'       => true,
				'hierarchical' => true,
				'show_in_rest' => true,
				'rewrite'      => array(
					'slug'       => 'case-industry',
					'with_front' => false,
				),
			)
		);

		register_taxonomy(
			self::SERVICE,
			self::POST_TYPE,
			array(
				'labels'       => array(
					'name'          => __( 'Services', 'wp-case-library-elementor' ),
					'singular_name' => __( 'Service', 'wp-case-library-elementor' ),
					'search_items'  => __( 'Search Services', 'wp-case-library-elementor' ),
					'edit_item'     => __( 'Edit Service', 'wp-case-library-elementor' ),
					'add_new_item'  => __( 'Add Service', 'wp-case-library-elementor' ),
				),
				'public'       => true,
				'hierarchical' => false,
				'show_in_rest' => true,
				'rewrite'      => array(
					'slug'       => 'case-service',
					'with_front' => false,
				),
			)
		);
	}

	public static function is_public( ?WP_Post $post ): bool {
		return $post && self::POST_TYPE === $post->post_type
			&& 'publish' === $post->post_status && '' === $post->post_password;
	}

	public static function archive_query( WP_Query $query ): void {
		if ( is_admin() || ! $query->is_main_query() ) {
			return;
		}

		if ( $query->is_post_type_archive( self::POST_TYPE ) || $query->is_tax( self::TAXONOMIES ) ) {
			$query->set( 'posts_per_page', Settings::get()['per_page'] );
			$query->set( 'has_password', false );
		}
	}
}
