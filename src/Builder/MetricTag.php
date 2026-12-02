<?php
/**
 * Case Study Metric for Elementor text controls.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Builder;

use CaseLibrary\CaseMeta;
use CaseLibrary\Content;
use Elementor\Controls_Manager;
use Elementor\Core\DynamicTags\Tag;
use Elementor\Modules\DynamicTags\Module;
use WP_Post;

final class MetricTag extends Tag {

	public function get_name(): string {
		return 'cl-case-study-metric';
	}

	public function get_title(): string {
		return __( 'Case Study Metric', 'wp-case-library-elementor' );
	}

	public function get_group(): string {
		return 'case-library';
	}

	/** @return string[] */
	public function get_categories(): array {
		return array( Module::TEXT_CATEGORY );
	}

	protected function register_controls(): void {
		$this->add_control(
			'source',
			array(
				'type'    => Controls_Manager::SELECT,
				'label'   => __( 'Case study source', 'wp-case-library-elementor' ),
				'default' => 'current',
				'options' => array(
					'current' => __( 'Current case study', 'wp-case-library-elementor' ),
					'by_id'   => __( 'Case study by ID', 'wp-case-library-elementor' ),
				),
			)
		);
		$this->add_control(
			'case_id',
			array(
				'type'      => Controls_Manager::NUMBER,
				'label'     => __( 'Case study ID', 'wp-case-library-elementor' ),
				'condition' => array( 'source' => 'by_id' ),
				'min'       => 1,
				'step'      => 1,
			)
		);
		$this->add_control(
			'field',
			array(
				'type'    => Controls_Manager::SELECT,
				'label'   => __( 'Display field', 'wp-case-library-elementor' ),
				'default' => 'metric',
				'options' => array( 'metric' => __( 'Metric value and label', 'wp-case-library-elementor' ) )
					+ array_diff_key( CaseMeta::labels(), array( 'external_url' => true ) ),
			)
		);
	}

	public function render(): void {
		$source = $this->get_settings( 'source' );
		$id     = (int) ( 'by_id' === $source ? $this->get_settings( 'case_id' ) : get_the_ID() );
		if ( $id < 1 ) {
			return;
		}

		$post = get_post( $id );
		if ( $post instanceof WP_Post && Content::is_public( $post ) ) {
			echo esc_html( self::format( CaseMeta::read( $id ), (string) $this->get_settings( 'field' ) ) );
		}
	}

	/** @param array{client_name: string, metric_value: string, metric_label: string, duration: string, external_url: string} $meta Case details. */
	public static function format( array $meta, string $field ): string {
		if ( 'metric' === $field || '' === $field ) {
			return CaseMeta::metric( $meta );
		}

		return 'external_url' === $field ? '' : ( $meta[ $field ] ?? '' );
	}
}
