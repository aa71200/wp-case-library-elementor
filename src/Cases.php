<?php
/**
 * Query and public card data shared by REST and the server-rendered grid.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

use WP_Post;
use WP_Query;

/**
 * @phpstan-type CaseCard array{id: int, title: string, excerpt: string, permalink: string, image: array{url: string, alt: string}|null, industry: list<array{id: int, name: string}>, service: list<array{id: int, name: string}>, meta: array{client_name: string, metric_value: string, metric_label: string, duration: string, external_url: string}}
 * @phpstan-type CaseResults array{items: list<CaseCard>, pagination: array{page: int, per_page: int, total: int, total_pages: int}}
 */
final class Cases {

	public const MAX_PER_PAGE = 50;
	public const SORTS        = array( 'date', 'modified', 'title' );

	/**
	 * @param array{industry?: int[], service?: int[], search?: string, orderby?: string, order?: string, page?: int, per_page?: int} $filters Directory filters.
	 * @return CaseResults
	 */
	public function search( array $filters ): array {
		$settings = Settings::get();
		$page     = $filters['page'] ?? 1;
		$per_page = $filters['per_page'] ?? $settings['per_page'];
		$sort     = $filters['orderby'] ?? 'date';
		$order    = $filters['order'] ?? 'DESC';

		$args = array(
			'post_type'           => Content::POST_TYPE,
			'post_status'         => 'publish',
			'has_password'        => false,
			'fields'              => 'ids',
			'paged'               => $page,
			'posts_per_page'      => $per_page,
			'orderby'             => array(
				$sort => $order,
				'ID'  => $order,
			),
			's'                   => $filters['search'] ?? '',
			'ignore_sticky_posts' => true,
		);

		$tax_query = array( 'relation' => 'AND' );
		foreach ( array(
			'industry' => Content::INDUSTRY,
			'service'  => Content::SERVICE,
		) as $filter => $taxonomy ) {
			if ( empty( $filters[ $filter ] ) ) {
				continue;
			}
			$ids = array_values( array_unique( $filters[ $filter ] ) );
			sort( $ids, SORT_NUMERIC );

			$tax_query[] = array(
				'taxonomy'         => $taxonomy,
				'field'            => 'term_id',
				'terms'            => $ids,
				'include_children' => false,
			);
		}
		if ( count( $tax_query ) > 1 ) {
			$args['tax_query'] = $tax_query; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Uses the indexed term relationships.
		}

		$result = QueryCache::remember(
			$args,
			$settings['cache_ttl'],
			static function () use ( $args, $page ): array {
				$query = new WP_Query( $args );
				/** @var int[] $ids */
				$ids   = $query->posts;
				$total = (int) $query->found_posts;

				// WP_Query skips the found-posts calculation when an out-of-range page has no rows.
				if ( $page > 1 && ! $ids ) {
					$first_page                   = $args;
					$first_page['paged']          = 1;
					$first_page['posts_per_page'] = 1;
					$total                        = (int) ( new WP_Query( $first_page ) )->found_posts;
				}

				return array(
					'ids'   => $ids,
					'total' => $total,
				);
			}
		);

		$items = array();
		if ( $result['ids'] ) {
			update_meta_cache( 'post', $result['ids'] );
			update_object_term_cache( $result['ids'], Content::POST_TYPE );
			foreach ( $result['ids'] as $id ) {
				$post = get_post( $id );
				if ( $post instanceof WP_Post && Content::is_public( $post ) ) {
					$items[] = $this->card( $post );
				}
			}
		}

		return array(
			'items'      => $items,
			'pagination' => array(
				'page'        => $page,
				'per_page'    => $per_page,
				'total'       => $result['total'],
				'total_pages' => (int) ceil( $result['total'] / $per_page ),
			),
		);
	}

	/** @return CaseCard */
	private function card( WP_Post $post ): array {
		$image = null;
		$thumb = (int) get_post_thumbnail_id( $post );
		if ( $thumb ) {
			$url = wp_get_attachment_image_url( $thumb, 'medium_large' );
			if ( $url ) {
				$alt   = get_post_meta( $thumb, '_wp_attachment_image_alt', true );
				$image = array(
					'url' => esc_url_raw( $url, array( 'http', 'https' ) ),
					'alt' => is_string( $alt ) ? $alt : '',
				);
			}
		}

		$title = self::plain_text( $post->post_title );
		return array(
			'id'        => $post->ID,
			'title'     => '' !== $title ? $title : __( 'Untitled case study', 'wp-case-library-elementor' ),
			'excerpt'   => self::excerpt( $post ),
			'permalink' => esc_url_raw( (string) get_permalink( $post ), array( 'http', 'https' ) ),
			'image'     => $image,
			'industry'  => self::terms( $post->ID, Content::INDUSTRY ),
			'service'   => self::terms( $post->ID, Content::SERVICE ),
			'meta'      => CaseMeta::read( $post->ID ),
		);
	}

	private static function excerpt( WP_Post $post ): string {
		$raw = '' !== $post->post_excerpt ? $post->post_excerpt : excerpt_remove_blocks( $post->post_content );
		$raw = strip_shortcodes( $raw );
		// Insert spaces at block tag boundaries so stacked paragraphs/headings do not merge into single words.
		$spaced = preg_replace( '/<\/?(?:p|div|h[1-6]|li|blockquote|pre|tr|td|th|section|article|figcaption|br|hr)\b[^>]*>/i', ' ', $raw );
		$text   = self::plain_text( is_string( $spaced ) ? $spaced : $raw );
		$single = preg_replace( '/\s+/u', ' ', trim( $text ) );
		return wp_trim_words( is_string( $single ) ? $single : trim( $text ), 28 );
	}

	private static function plain_text( string $value ): string {
		return html_entity_decode( wp_strip_all_tags( $value ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/** @return list<array{id: int, name: string}> */
	private static function terms( int $post_id, string $taxonomy ): array {
		$terms = get_the_terms( $post_id, $taxonomy );
		if ( ! is_array( $terms ) ) {
			return array();
		}

		return array_values(
			array_map(
				static fn( $term ): array => array(
					'id'   => $term->term_id,
					'name' => self::plain_text( $term->name ),
				),
				$terms
			)
		);
	}
}
