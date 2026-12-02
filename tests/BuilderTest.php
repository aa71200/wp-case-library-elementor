<?php
/**
 * Visibility and Dynamic Tag tests against Elementor's public contracts.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Tests;

use CaseLibrary\Builder\DisplayRules;
use CaseLibrary\Builder\MetricTag;
use CaseLibrary\Builder\Visibility;
use CaseLibrary\CaseMeta;
use CaseLibrary\Content;
use DateTimeImmutable;
use DateTimeZone;
use Elementor\Element_Base;
use Elementor\Plugin;
use WP_UnitTestCase;

final class BuilderTest extends WP_UnitTestCase {

	public function test_role_and_site_timezone_boundaries(): void {
		$timezone = new DateTimeZone( 'Asia/Tehran' );
		$start    = new DateTimeImmutable( '2026-08-20 10:00', $timezone );
		$rules    = array(
			'audience' => 'member',
			'roles'    => array( 'editor', 'author' ),
			'start'    => '2026-08-20 10:00',
			'end'      => '2026-08-20 11:00',
		);

		self::assertFalse( Visibility::allows( $rules, false, array(), $start ) );
		self::assertFalse( Visibility::allows( $rules, true, array( 'subscriber' ), $start ) );
		self::assertTrue( Visibility::allows( $rules, true, array( 'subscriber', 'author' ), $start ) );
		self::assertFalse( Visibility::allows( $rules, true, array( 'editor' ), $start->modify( '-1 second' ) ) );
		self::assertFalse( Visibility::allows( $rules, true, array( 'editor' ), $start->modify( '+1 hour' ) ) );

		$rules['end'] = '2026-08-20 09:00';
		self::assertFalse( Visibility::allows( $rules, true, array( 'editor' ), $start ) );
		$rules['end'] = '2026-02-31 18:00';
		self::assertFalse( Visibility::allows( $rules, true, array( 'editor' ), $start ) );
		$rules['end'] = "2026-08-20\x00 11:00";
		self::assertFalse( Visibility::allows( $rules, true, array( 'editor' ), $start ) );

		$rules = array(
			'audience' => 'guest',
			'roles'    => array(),
			'start'    => '',
			'end'      => '',
		);
		self::assertTrue( Visibility::allows( $rules, false, array(), $start ) );
		self::assertFalse( Visibility::allows( $rules, true, array(), $start ) );
	}

	public function test_elementor_contract_and_cached_parent(): void {
		Plugin::$instance = (object) array(
			'editor'  => new class() {
				public function get_post_id(): int {
					return 0;
				}
			},
			'preview' => new class() {
				public function is_preview_mode( int $id ): bool {
					return false;
				}
			},
		);

		$settings = array(
			'cl_visibility_audience' => 'member',
			'cl_visibility_roles'    => array( 'editor' ),
		);
		$element  = new Element_Base( $settings );
		DisplayRules::controls( $element );
		self::assertSame( 'advanced', $element->controls['cl_display_rules']['tab'] );
		self::assertSame( 'date_time', $element->controls['cl_visibility_start']['type'] );

		wp_set_current_user( 0 );
		self::assertFalse( DisplayRules::filter( true, $element ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		self::assertTrue( DisplayRules::filter( true, $element ) );
		self::assertFalse( DisplayRules::filter( false, $element ) );
		self::assertTrue( DisplayRules::dynamic( false, array( 'elements' => array( array( 'settings' => $settings ) ) ) ) );
		self::assertFalse( DisplayRules::dynamic( false, array( 'settings' => array() ) ) );
		wp_set_current_user( 0 );
		Plugin::$instance = null;
	}

	public function test_dynamic_tag_formats_and_escapes_case_data(): void {
		$id = self::factory()->post->create(
			array(
				'post_type'   => Content::POST_TYPE,
				'post_status' => 'publish',
			)
		);
		update_post_meta( $id, CaseMeta::KEYS['metric_value'], '3.2×' );
		update_post_meta( $id, CaseMeta::KEYS['metric_label'], 'Capacity & reliability' );

		$tag = new MetricTag(
			array(
				'source'  => 'by_id',
				'case_id' => (string) $id,
				'field'   => 'metric',
			)
		);
		self::assertSame( array( 'text' ), $tag->get_categories() );
		self::assertSame( 'case-library', $tag->get_group() );
		self::assertSame( '3.2× Capacity & reliability', MetricTag::format( CaseMeta::read( $id ), 'metric' ) );
		self::assertSame( '3.2×', MetricTag::format( CaseMeta::read( $id ), 'metric_value' ) );
		self::assertSame( '', MetricTag::format( CaseMeta::read( $id ), 'invalid' ) );

		ob_start();
		$tag->render();
		self::assertSame( '3.2× Capacity &amp; reliability', ob_get_clean() );

		wp_update_post(
			array(
				'ID'            => $id,
				'post_password' => 'fixture',
			)
		);
		ob_start();
		$tag->render();
		self::assertSame( '', ob_get_clean() );
	}
}
