<?php
/**
 * Shared field definitions for the case editor, REST, and Elementor.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

use WP_Post;
use WP_REST_Request;
use WP_REST_Response;

final class CaseMeta {

	public const KEYS = array(
		'client_name'  => '_cl_client_name',
		'metric_value' => '_cl_metric_value',
		'metric_label' => '_cl_metric_label',
		'duration'     => '_cl_duration',
		'external_url' => '_cl_external_url',
	);

	/** @return array<string, string> */
	public static function labels(): array {
		return array(
			'client_name'  => __( 'Client name', 'wp-case-library-elementor' ),
			'metric_value' => __( 'Primary metric value', 'wp-case-library-elementor' ),
			'metric_label' => __( 'Metric label', 'wp-case-library-elementor' ),
			'duration'     => __( 'Project duration', 'wp-case-library-elementor' ),
			'external_url' => __( 'External URL', 'wp-case-library-elementor' ),
		);
	}

	public static function register(): void {
		foreach ( self::KEYS as $field => $key ) {
			register_post_meta(
				Content::POST_TYPE,
				$key,
				array(
					'type'              => 'string',
					'single'            => true,
					'show_in_rest'      => true,
					'default'           => '',
					'sanitize_callback' => static function ( $value ) use ( $field ): string {
						return self::sanitize( $field, $value );
					},
					'auth_callback'     => array( self::class, 'can_edit' ),
				)
			);
		}
	}

	public static function can_edit( bool $allowed, string $key, int $post_id, int $user_id ): bool {
		return user_can( $user_id, 'edit_post', $post_id );
	}

	/** @param mixed $value Submitted field value. */
	public static function sanitize( string $field, $value ): string {
		if ( ! is_string( $value ) || ! isset( self::KEYS[ $field ] ) ) {
			return '';
		}

		if ( 'external_url' !== $field ) {
			return sanitize_text_field( $value );
		}

		$value = trim( $value );
		$parts = wp_parse_url( $value );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || empty( $parts['scheme'] )
			|| ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true )
			|| isset( $parts['user'] ) || isset( $parts['pass'] ) || preg_match( '/[\x00-\x20\x7f]/', $value ) ) {
			return '';
		}

		return esc_url_raw( $value, array( 'http', 'https' ) );
	}

	/** @return array{client_name: string, metric_value: string, metric_label: string, duration: string, external_url: string} */
	public static function read( int $post_id ): array {
		$fields = array();
		foreach ( self::KEYS as $field => $key ) {
			$value            = get_post_meta( $post_id, $key, true );
			$fields[ $field ] = self::sanitize( $field, $value );
		}
		return $fields;
	}

	public static function prepare_rest( WP_REST_Response $response, WP_Post $post, WP_REST_Request $request ): WP_REST_Response {
		if ( '' !== $post->post_password && 'edit' !== $request->get_param( 'context' ) ) {
			$data = $response->get_data();
			unset( $data['meta'] );
			$response->set_data( $data );
		}
		return $response;
	}

	/** @param array{metric_value: string, metric_label: string} $meta Case metric fields. */
	public static function metric( array $meta ): string {
		return trim( $meta['metric_value'] . ' ' . $meta['metric_label'] );
	}
}
