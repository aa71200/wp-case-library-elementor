<?php
/**
 * Public case directory endpoint.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

use WP_Error;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

final class CasesController extends WP_REST_Controller {

	public const ROUTE = 'case-library/v1/cases';

	private Cases $cases;

	public function __construct( Cases $cases ) {
		$this->namespace = 'case-library/v1';
		$this->rest_base = 'cases';
		$this->cases     = $cases;
	}

	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_items' ),
				'permission_callback' => '__return_true',
				'args'                => $this->get_collection_params(),
			)
		);
	}

	/** @return array<string, array<string, mixed>> */
	public function get_collection_params(): array {
		$terms = array(
			'type'              => 'array',
			'default'           => array(),
			'items'             => array(
				'type'    => 'integer',
				'minimum' => 1,
			),
			'maxItems'          => 100,
			'validate_callback' => array( self::class, 'valid_term_ids' ),
		);

		return array(
			'industry' => $terms,
			'service'  => $terms,
			'search'   => array(
				'type'              => 'string',
				'default'           => '',
				'maxLength'         => 200,
				'validate_callback' => 'rest_validate_request_arg',
				'sanitize_callback' => 'sanitize_text_field',
			),
			'orderby'  => array(
				'type'    => 'string',
				'enum'    => Cases::SORTS,
				'default' => 'date',
			),
			'order'    => array(
				'type'    => 'string',
				'enum'    => array( 'ASC', 'DESC' ),
				'default' => 'DESC',
			),
			'page'     => array(
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => intdiv( PHP_INT_MAX, Cases::MAX_PER_PAGE ),
				'default'           => 1,
				'validate_callback' => array( self::class, 'valid_integer' ),
			),
			'per_page' => array(
				'type'              => 'integer',
				'minimum'           => 1,
				'maximum'           => Cases::MAX_PER_PAGE,
				'default'           => Settings::get()['per_page'],
				'validate_callback' => array( self::class, 'valid_integer' ),
			),
		);
	}

	/** @param mixed $value Untrusted taxonomy filter. */
	public static function valid_term_ids( $value ): bool {
		if ( ! is_array( $value ) || array_values( $value ) !== $value || count( $value ) > 100 ) {
			return false;
		}
		foreach ( $value as $id ) {
			if ( ! self::integer_in_range( $id, PHP_INT_MAX ) ) {
				return false;
			}
		}
		return true;
	}

	/** @param mixed $value Untrusted pagination value. */
	public static function valid_integer( $value, WP_REST_Request $request, string $param ): bool {
		$args = $request->get_attributes()['args'];
		return self::integer_in_range( $value, $args[ $param ]['maximum'] );
	}

	/** @param mixed $value Untrusted positive integer. */
	private static function integer_in_range( $value, int $max ): bool {
		return ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) )
			&& false !== filter_var(
				$value,
				FILTER_VALIDATE_INT,
				array(
					'options' => array(
						'min_range' => 1,
						'max_range' => $max,
					),
				)
			);
	}

	/**
	 * @param WP_REST_Request $request Validated directory request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_items( $request ) {
		$result = $this->cases->search(
			array(
				'industry' => wp_parse_id_list( $request->get_param( 'industry' ) ),
				'service'  => wp_parse_id_list( $request->get_param( 'service' ) ),
				'search'   => (string) $request->get_param( 'search' ),
				'orderby'  => (string) $request->get_param( 'orderby' ),
				'order'    => (string) $request->get_param( 'order' ),
				'page'     => (int) $request->get_param( 'page' ),
				'per_page' => (int) $request->get_param( 'per_page' ),
			)
		);

		$pagination = $result['pagination'];
		if ( $pagination['page'] > max( 1, $pagination['total_pages'] ) ) {
			return new WP_Error(
				'cl_invalid_page',
				__( 'That page of case studies does not exist.', 'wp-case-library-elementor' ),
				array( 'status' => 400 )
			);
		}

		$response = new WP_REST_Response( $result );
		$response->header( 'X-WP-Total', (string) $pagination['total'] );
		$response->header( 'X-WP-TotalPages', (string) $pagination['total_pages'] );
		return $response;
	}
}
