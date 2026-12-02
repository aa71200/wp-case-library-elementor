<?php
/**
 * Elementor query, badge, and style controls for the case directory.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Builder;

use CaseLibrary\Cases;
use CaseLibrary\Content;
use Elementor\Controls_Manager;
use Elementor\Group_Control_Border;
use Elementor\Group_Control_Box_Shadow;
use Elementor\Group_Control_Typography;
use Elementor\Repeater;
use Elementor\Widget_Base;

final class CaseGrid extends Widget_Base {

	public function get_name(): string {
		return 'cl-case-grid';
	}

	public function get_title(): string {
		return __( 'Filterable Case Grid', 'wp-case-library-elementor' );
	}

	public function get_icon(): string {
		return 'eicon-posts-grid';
	}

	/** @return string[] */
	public function get_style_depends(): array {
		return array( Integration::HANDLE );
	}

	/** @return string[] */
	public function get_script_depends(): array {
		return array( Integration::HANDLE );
	}

	protected function is_dynamic_content(): bool {
		return true;
	}

	protected function register_controls(): void {
		$industries = self::term_options( Content::INDUSTRY );
		$services   = self::term_options( Content::SERVICE );

		$this->start_controls_section( 'cl_query', array( 'label' => __( 'Case Study Query', 'wp-case-library-elementor' ) ) );
		foreach ( array(
			'industry' => $industries,
			'service'  => $services,
		) as $key => $options ) {
			$this->add_control(
				$key,
				array(
					'label'    => 'industry' === $key ? __( 'Industries', 'wp-case-library-elementor' ) : __( 'Services', 'wp-case-library-elementor' ),
					'type'     => Controls_Manager::SELECT2,
					'options'  => $options,
					'multiple' => true,
				)
			);
		}
		$this->add_control(
			'per_page',
			array(
				'label'       => __( 'Cases per page', 'wp-case-library-elementor' ),
				'type'        => Controls_Manager::NUMBER,
				'min'         => 1,
				'max'         => Cases::MAX_PER_PAGE,
				'step'        => 1,
				'description' => __( 'Leave empty to use the directory setting.', 'wp-case-library-elementor' ),
			)
		);
		$this->add_control(
			'orderby',
			array(
				'label'   => __( 'Sort by', 'wp-case-library-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'date',
				'options' => array(
					'date'     => __( 'Published date', 'wp-case-library-elementor' ),
					'modified' => __( 'Last updated', 'wp-case-library-elementor' ),
					'title'    => __( 'Title', 'wp-case-library-elementor' ),
				),
			)
		);
		$this->add_control(
			'order',
			array(
				'label'   => __( 'Sort direction', 'wp-case-library-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'DESC',
				'options' => array(
					'DESC' => __( 'Descending', 'wp-case-library-elementor' ),
					'ASC'  => __( 'Ascending', 'wp-case-library-elementor' ),
				),
			)
		);
		$this->add_control(
			'show_filters',
			array(
				'label'   => __( 'Show filter bar', 'wp-case-library-elementor' ),
				'type'    => Controls_Manager::SWITCHER,
				'default' => 'yes',
			)
		);
		$this->end_controls_section();

		$this->badge_controls( $industries, $services );
		$this->style_controls();
	}

	/**
	 * @param array<int, string> $industries Industry choices.
	 * @param array<int, string> $services Service choices.
	 */
	private function badge_controls( array $industries, array $services ): void {
		$this->start_controls_section( 'cl_badges', array( 'label' => __( 'Card Badges', 'wp-case-library-elementor' ) ) );
		$rule = new Repeater();
		$rule->add_control(
			'taxonomy',
			array(
				'label'   => __( 'Match by', 'wp-case-library-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'default' => 'industry',
				'options' => array(
					'industry' => __( 'Industry', 'wp-case-library-elementor' ),
					'service'  => __( 'Service', 'wp-case-library-elementor' ),
				),
			)
		);
		foreach ( array(
			'industry' => $industries,
			'service'  => $services,
		) as $key => $options ) {
			$rule->add_control(
				$key,
				array(
					'label'     => __( 'Match term', 'wp-case-library-elementor' ),
					'type'      => Controls_Manager::SELECT2,
					'options'   => $options,
					'condition' => array( 'taxonomy' => $key ),
				)
			);
		}
		$rule->add_control(
			'badge',
			array(
				'label' => __( 'Badge text', 'wp-case-library-elementor' ),
				'type'  => Controls_Manager::TEXT,
			)
		);
		$rule->add_control(
			'highlight',
			array(
				'label' => __( 'Highlight card', 'wp-case-library-elementor' ),
				'type'  => Controls_Manager::SWITCHER,
			)
		);
		$this->add_control(
			'badge_rules',
			array(
				'label'       => __( 'Badge rules', 'wp-case-library-elementor' ),
				'type'        => Controls_Manager::REPEATER,
				'fields'      => $rule->get_controls(),
				'title_field' => '{{ badge }}',
				'description' => __( 'The first matching rule applies to each card.', 'wp-case-library-elementor' ),
			)
		);
		$this->end_controls_section();
	}

	private function style_controls(): void {
		$this->start_controls_section(
			'cl_grid_style',
			array(
				'label' => __( 'Grid and Cards', 'wp-case-library-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$this->add_responsive_control(
			'columns',
			array(
				'label'          => __( 'Columns', 'wp-case-library-elementor' ),
				'type'           => Controls_Manager::NUMBER,
				'min'            => 1,
				'max'            => 6,
				'default'        => 3,
				'tablet_default' => 2,
				'mobile_default' => 1,
				'selectors'      => array( '{{WRAPPER}} .cl-grid__cards' => '--cl-columns: {{VALUE}};' ),
			)
		);
		$this->add_responsive_control(
			'gap',
			array(
				'label'     => __( 'Gap', 'wp-case-library-elementor' ),
				'type'      => Controls_Manager::SLIDER,
				'range'     => array(
					'px' => array(
						'min' => 0,
						'max' => 80,
					),
				),
				'selectors' => array( '{{WRAPPER}} .cl-grid__cards' => 'gap: {{SIZE}}{{UNIT}};' ),
			)
		);
		$this->add_control(
			'card_background',
			array(
				'label'     => __( 'Card background', 'wp-case-library-elementor' ),
				'type'      => Controls_Manager::COLOR,
				'selectors' => array( '{{WRAPPER}} .cl-grid__card' => 'background-color: {{VALUE}};' ),
			)
		);
		$this->add_group_control(
			Group_Control_Typography::get_type(),
			array(
				'name'     => 'title_typography',
				'selector' => '{{WRAPPER}} .cl-grid__title',
			)
		);
		$this->add_group_control(
			Group_Control_Border::get_type(),
			array(
				'name'     => 'card_border',
				'selector' => '{{WRAPPER}} .cl-grid__card',
			)
		);
		$this->add_group_control(
			Group_Control_Box_Shadow::get_type(),
			array(
				'name'     => 'card_shadow',
				'selector' => '{{WRAPPER}} .cl-grid__card',
			)
		);
		$this->end_controls_section();

		$this->start_controls_section(
			'cl_filter_style',
			array(
				'label' => __( 'Filter Pills', 'wp-case-library-elementor' ),
				'tab'   => Controls_Manager::TAB_STYLE,
			)
		);
		$states = array(
			'hover'  => array( __( 'Hover text', 'wp-case-library-elementor' ), __( 'Hover background', 'wp-case-library-elementor' ), ':hover' ),
			'active' => array( __( 'Active text', 'wp-case-library-elementor' ), __( 'Active background', 'wp-case-library-elementor' ), '[aria-pressed="true"]' ),
		);
		foreach ( $states as $state => list( $text, $background, $pseudo ) ) {
			$selector = '{{WRAPPER}} .cl-grid__pill' . $pseudo;
			$this->add_control(
				$state . '_text',
				array(
					'label'     => $text,
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $selector => 'color: {{VALUE}};' ),
				)
			);
			$this->add_control(
				$state . '_background',
				array(
					'label'     => $background,
					'type'      => Controls_Manager::COLOR,
					'selectors' => array( $selector => 'background-color: {{VALUE}};' ),
				)
			);
		}
		$this->end_controls_section();
	}

	protected function render(): void {
		$settings = $this->get_settings_for_display();
		$filters  = array(
			'industry' => self::selected_ids( $settings['industry'] ?? array() ),
			'service'  => self::selected_ids( $settings['service'] ?? array() ),
			'orderby'  => in_array( $settings['orderby'] ?? '', Cases::SORTS, true ) ? $settings['orderby'] : 'date',
			'order'    => 'ASC' === ( $settings['order'] ?? '' ) ? 'ASC' : 'DESC',
		);
		$per_page = (int) ( $settings['per_page'] ?? 0 );
		if ( $per_page > 0 ) {
			$filters['per_page'] = min( Cases::MAX_PER_PAGE, $per_page );
		}

		$badges = array();
		foreach ( (array) ( $settings['badge_rules'] ?? array() ) as $rule ) {
			$type = $rule['taxonomy'] ?? '';
			if ( ! in_array( $type, array( 'industry', 'service' ), true ) || empty( $rule[ $type ] ) ) {
				continue;
			}
			$badges[] = array(
				'taxonomy'  => $type,
				'id'        => (int) $rule[ $type ],
				'text'      => sanitize_text_field( $rule['badge'] ?? '' ),
				'highlight' => 'yes' === ( $rule['highlight'] ?? '' ),
			);
		}

		GridView::render(
			$this->get_id(),
			( new Cases() )->search( $filters ),
			$filters,
			$badges,
			( $settings['show_filters'] ?? 'yes' ) === 'yes'
		);
	}

	/** @return array<int, string> */
	public static function term_options( string $taxonomy, bool $hide_empty = false ): array {
		$terms   = get_terms(
			array(
				'taxonomy'   => $taxonomy,
				'hide_empty' => $hide_empty,
			)
		);
		$options = array();
		if ( is_array( $terms ) ) {
			foreach ( $terms as $term ) {
				$options[ $term->term_id ] = html_entity_decode( $term->name, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			}
		}
		return $options;
	}

	/**
	 * @param mixed $value Elementor multi-select value.
	 * @return int[]
	 */
	private static function selected_ids( $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		return array_slice( array_values( array_filter( wp_parse_id_list( $value ) ) ), 0, 100 );
	}
}
