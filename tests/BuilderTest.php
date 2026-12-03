<?php
/**
 * Visibility and Dynamic Tag tests against Elementor's public contracts.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Tests;

use CaseLibrary\Builder\DisplayRules;
use CaseLibrary\Builder\GridView;
use CaseLibrary\Builder\MetricTag;
use CaseLibrary\Builder\Visibility;
use CaseLibrary\CaseMeta;
use CaseLibrary\Cases;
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
		$edit_page    = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$preview_page = self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
			)
		);
		$edit_mode    = false;
		$editor_post  = 0;
		$preview_mode = false;

		Plugin::$instance = (object) array(
			'editor'  => new class( $editor_post, $edit_mode ) {
				/** @var int */
				public $post_id;
				/** @var bool */
				public $editing;

				public function __construct( int &$post_id, bool &$editing ) {
					$this->post_id = &$post_id;
					$this->editing = &$editing;
				}

				public function get_post_id(): int {
					return $this->post_id;
				}

				public function is_edit_mode( int $id ): bool {
					return $this->editing && $id === $this->post_id;
				}
			},
			'preview' => new class( $preview_mode, $preview_page ) {
				/** @var bool */
				public $previewing;
				/** @var int */
				public $target_id;

				public function __construct( bool &$previewing, int $target_id ) {
					$this->previewing = &$previewing;
					$this->target_id  = $target_id;
				}

				public function is_preview_mode( int $id ): bool {
					return $this->previewing && $id === $this->target_id;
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
		$editor_user     = self::factory()->user->create( array( 'role' => 'editor' ) );
		$subscriber_user = self::factory()->user->create( array( 'role' => 'subscriber' ) );

		// Edit mode bypass applies only when the user can edit the target Elementor document.
		$editor_post = $edit_page;
		$edit_mode   = true;
		wp_set_current_user( $subscriber_user );
		self::assertFalse( DisplayRules::filter( true, $element ) );
		wp_set_current_user( $editor_user );
		self::assertTrue( DisplayRules::filter( true, $element ) );

		// Preview mode bypass checks edit_post on the queried preview document.
		$editor_post  = 0;
		$edit_mode    = false;
		$preview_mode = true;
		$this->go_to( get_permalink( $preview_page ) );
		self::assertSame( $preview_page, get_queried_object_id() );
		$guest_element = new Element_Base( array( 'cl_visibility_audience' => 'guest' ) );
		wp_set_current_user( $subscriber_user );
		self::assertFalse( DisplayRules::filter( true, $guest_element ) );
		wp_set_current_user( $editor_user );
		self::assertTrue( DisplayRules::filter( true, $guest_element ) );

		$preview_mode = false;
		self::assertTrue( DisplayRules::filter( true, $element ) );
		self::assertFalse( DisplayRules::filter( false, $element ) );
		self::assertTrue( DisplayRules::dynamic( false, array( 'elements' => array( array( 'settings' => $settings ) ) ) ) );
		self::assertFalse( DisplayRules::dynamic( false, array( 'settings' => array() ) ) );
		wp_set_current_user( 0 );
		Plugin::$instance = null;
	}

	public function test_grid_view_renders_filters_badges_and_empty_state(): void {
		$industry = self::factory()->term->create(
			array(
				'taxonomy' => Content::INDUSTRY,
				'name'     => 'FinTech',
			)
		);
		$service  = self::factory()->term->create(
			array(
				'taxonomy' => Content::SERVICE,
				'name'     => 'Migration',
			)
		);
		$case_id  = self::factory()->post->create(
			array(
				'post_type'   => Content::POST_TYPE,
				'post_status' => 'publish',
				'post_title'  => 'Ledger Rebuild',
			)
		);
		wp_set_object_terms( $case_id, $industry, Content::INDUSTRY );
		wp_set_object_terms( $case_id, $service, Content::SERVICE );
		update_post_meta( $case_id, CaseMeta::KEYS['client_name'], 'Northline' );
		update_post_meta( $case_id, CaseMeta::KEYS['metric_value'], '42%' );
		update_post_meta( $case_id, CaseMeta::KEYS['metric_label'], 'faster' );

		$results = ( new Cases() )->search( array() );
		$filters = array(
			'industry' => array( $industry ),
			'service'  => array( $service ),
			'orderby'  => 'date',
			'order'    => 'DESC',
		);
		$badges  = array(
			array(
				'taxonomy'  => 'industry',
				'id'        => $industry,
				'text'      => 'Featured',
				'highlight' => true,
			),
		);

		ob_start();
		GridView::render( 'w1', $results, $filters, $badges, true );
		$html = (string) ob_get_clean();

		self::assertStringContainsString( 'data-cl-grid=', $html );
		self::assertStringContainsString( 'cl-grid__card--highlight', $html );
		self::assertStringContainsString( 'Featured', $html );
		self::assertStringContainsString( 'Ledger Rebuild', $html );
		self::assertStringContainsString( '42% faster', $html );
		self::assertStringContainsString( 'FinTech', $html );
		self::assertStringContainsString( 'Migration', $html );
		self::assertStringContainsString( '<p class="cl-grid__empty" hidden>', $html );

		ob_start();
		GridView::render(
			'w2',
			array(
				'items'      => array(),
				'pagination' => array(
					'page'        => 1,
					'per_page'    => 9,
					'total'       => 0,
					'total_pages' => 0,
				),
			),
			$filters,
			array(),
			false
		);
		$empty_html = (string) ob_get_clean();
		self::assertStringNotContainsString( 'cl-grid__filters', $empty_html );
		self::assertStringContainsString( '<p class="cl-grid__empty" >', $empty_html );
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
