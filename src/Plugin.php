<?php
/**
 * WordPress lifecycle and service registration.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

final class Plugin {

	public static function boot( string $file ): void {
		add_action(
			'init',
			static function () use ( $file ): void {
				load_plugin_textdomain( 'wp-case-library-elementor', false, dirname( plugin_basename( $file ) ) . '/languages' );
			},
			0
		);
		add_action( 'init', array( Content::class, 'register' ) );
		add_action( 'init', array( CaseMeta::class, 'register' ) );
		add_action( 'pre_get_posts', array( Content::class, 'archive_query' ) );
		add_action( 'rest_api_init', array( self::class, 'register_rest' ) );
		add_filter( 'rest_prepare_cl_case', array( CaseMeta::class, 'prepare_rest' ), 10, 3 );
		QueryCache::hooks();
		Settings::hooks();

		if ( is_admin() ) {
			Admin::hooks();
		}

		add_action(
			'plugins_loaded',
			static function () use ( $file ): void {
				Builder\Integration::boot( $file );
			},
			20
		);
	}

	public static function register_rest(): void {
		( new CasesController( new Cases() ) )->register_routes();
	}

	public static function activate( bool $network_wide ): void {
		Content::register();
		flush_rewrite_rules( false );
		if ( $network_wide && is_multisite() ) {
			Sites::each(
				static function (): void {
					delete_option( 'rewrite_rules' );
				},
				get_current_network_id()
			);
		}
	}

	public static function deactivate( bool $network_wide ): void {
		foreach ( Content::TAXONOMIES as $taxonomy ) {
			unregister_taxonomy( $taxonomy );
		}
		unregister_post_type( Content::POST_TYPE );
		flush_rewrite_rules( false );

		if ( $network_wide && is_multisite() ) {
			Sites::each(
				static function (): void {
					delete_option( 'rewrite_rules' );
				},
				get_current_network_id()
			);
		}
	}
}
