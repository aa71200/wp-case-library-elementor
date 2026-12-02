<?php
/**
 * Visibility controls for classic Elementor sections and containers.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Builder;

use Elementor\Controls_Manager;
use Elementor\Element_Base;
use Elementor\Plugin;

final class DisplayRules {

	private const AUDIENCE = 'cl_visibility_audience';
	private const ROLES    = 'cl_visibility_roles';
	private const START    = 'cl_visibility_start';
	private const END      = 'cl_visibility_end';

	public static function hooks(): void {
		foreach ( array( 'container', 'section' ) as $type ) {
			add_action( "elementor/element/{$type}/section_layout/after_section_end", array( self::class, 'controls' ) );
			add_filter( "elementor/frontend/{$type}/should_render", array( self::class, 'filter' ), 10, 2 );
		}
		add_filter( 'elementor/element/is_dynamic_content', array( self::class, 'dynamic' ), 10, 2 );
	}

	public static function controls( Element_Base $element ): void {
		$roles = array();
		foreach ( wp_roles()->get_names() as $slug => $label ) {
			$roles[ $slug ] = translate_user_role( $label );
		}

		$element->start_controls_section(
			'cl_display_rules',
			array(
				'label' => __( 'Display Rules', 'wp-case-library-elementor' ),
				'tab'   => Controls_Manager::TAB_ADVANCED,
			)
		);

		$element->add_control(
			self::AUDIENCE,
			array(
				'label'   => __( 'Audience', 'wp-case-library-elementor' ),
				'type'    => Controls_Manager::SELECT,
				'options' => array(
					'everyone' => __( 'Everyone', 'wp-case-library-elementor' ),
					'guest'    => __( 'Logged-out visitors', 'wp-case-library-elementor' ),
					'member'   => __( 'Logged-in users', 'wp-case-library-elementor' ),
				),
				'default' => 'everyone',
			)
		);
		$element->add_control(
			self::ROLES,
			array(
				'label'     => __( 'Allowed roles', 'wp-case-library-elementor' ),
				'type'      => Controls_Manager::SELECT2,
				'multiple'  => true,
				'options'   => $roles,
				'condition' => array( self::AUDIENCE => 'member' ),
			)
		);
		$dates = array(
			self::START => __( 'Starts at', 'wp-case-library-elementor' ),
			self::END   => __( 'Ends at', 'wp-case-library-elementor' ),
		);
		foreach ( $dates as $key => $label ) {
			$element->add_control(
				$key,
				array(
					'label'          => $label,
					'type'           => Controls_Manager::DATE_TIME,
					'picker_options' => array( 'dateFormat' => 'Y-m-d H:i' ),
					'description'    => __( 'Uses the WordPress site timezone.', 'wp-case-library-elementor' ),
				)
			);
		}
		$element->end_controls_section();
	}

	public static function filter( bool $should_render, Element_Base $element ): bool {
		if ( ! $should_render ) {
			return false;
		}

		$settings = $element->get_settings();
		if ( ! self::has_rule( $settings ) ) {
			return true;
		}

		$builder   = Plugin::$instance;
		$editor_id = (int) $builder->editor->get_post_id();
		if ( $editor_id > 0 && $builder->editor->is_edit_mode( $editor_id ) && current_user_can( 'edit_post', $editor_id ) ) {
			return true;
		}

		$page_id = (int) get_queried_object_id();
		if ( $page_id > 0 && $builder->preview->is_preview_mode( $page_id ) && current_user_can( 'edit_post', $page_id ) ) {
			return true;
		}

		$audience = $settings[ self::AUDIENCE ] ?? 'everyone';
		$start    = $settings[ self::START ] ?? '';
		$end      = $settings[ self::END ] ?? '';
		if ( ! is_string( $audience ) || ! is_string( $start ) || ! is_string( $end ) ) {
			return false;
		}

		$user  = wp_get_current_user();
		$roles = $settings[ self::ROLES ] ?? array();
		if ( 'member' === $audience && '' !== $roles && ( ! is_array( $roles ) || array_filter( $roles, 'is_string' ) !== $roles ) ) {
			return false;
		}

		return Visibility::allows(
			array(
				'audience' => '' === $audience ? 'everyone' : $audience,
				'roles'    => is_array( $roles ) ? array_values( array_filter( $roles, 'is_string' ) ) : array(),
				'start'    => $start,
				'end'      => $end,
			),
			$user->exists(),
			$user->roles,
			current_datetime()
		);
	}

	/** @param array<string, mixed> $raw Elementor element data, including nested elements. */
	public static function dynamic( bool $dynamic, array $raw ): bool {
		$settings = $raw['settings'] ?? array();
		if ( $dynamic || ( is_array( $settings ) && self::has_rule( $settings ) ) ) {
			return true;
		}

		// A cached parent can otherwise capture the output of a conditional descendant.
		foreach ( (array) ( $raw['elements'] ?? array() ) as $child ) {
			if ( is_array( $child ) && self::dynamic( false, $child ) ) {
				return true;
			}
		}
		return false;
	}

	/** @param array<string, mixed> $settings Elementor element controls. */
	private static function has_rule( array $settings ): bool {
		$audience = $settings[ self::AUDIENCE ] ?? 'everyone';
		return ! in_array( $audience, array( '', 'everyone' ), true )
			|| '' !== ( $settings[ self::START ] ?? '' ) || '' !== ( $settings[ self::END ] ?? '' );
	}
}
