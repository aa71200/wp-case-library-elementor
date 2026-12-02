<?php
/**
 * Accessible initial markup for the directory widget.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Builder;

use CaseLibrary\CaseMeta;
use CaseLibrary\Cases;
use CaseLibrary\CasesController;
use CaseLibrary\Content;

/**
 * @phpstan-import-type CaseCard from Cases
 * @phpstan-import-type CaseResults from Cases
 * @phpstan-type Badge array{taxonomy: 'industry'|'service', id: int, text: string, highlight: bool}
 */
final class GridView {

	/**
	 * @param CaseResults                                                                            $results First page of cases.
	 * @param array{industry: int[], service: int[], orderby: string, order: string, per_page?: int} $filters Query bounds.
	 * @param list<Badge>                                                                            $badges Widget badge rules.
	 */
	public static function render( string $widget_id, array $results, array $filters, array $badges, bool $show_filters ): void {
		$pagination = $results['pagination'];
		$config     = array(
			'endpoint'   => rest_url( CasesController::ROUTE ),
			'filters'    => $filters,
			'badges'     => $badges,
			'pagination' => $pagination,
			'messages'   => array(
				'loading' => __( 'Loading case studies…', 'wp-case-library-elementor' ),
				'error'   => __( 'Could not load case studies. Try again.', 'wp-case-library-elementor' ),
				'empty'   => __( 'No case studies match these filters.', 'wp-case-library-elementor' ),
				/* translators: %s: Total number of matching cases. */
				'results' => __( 'Matching case studies: %s', 'wp-case-library-elementor' ),
			),
		);
		$id         = wp_unique_id( 'cl-directory-' . $widget_id . '-' );
		?>
		<div class="cl-grid" data-cl-grid="<?php echo esc_attr( (string) wp_json_encode( $config ) ); ?>">
			<?php if ( $show_filters ) : ?>
				<form class="cl-grid__filters" hidden>
					<div class="cl-grid__search">
						<label for="<?php echo esc_attr( $id . '-search' ); ?>"><?php esc_html_e( 'Search case studies', 'wp-case-library-elementor' ); ?></label>
						<div class="cl-grid__search-input">
							<input id="<?php echo esc_attr( $id . '-search' ); ?>" name="search" type="search" maxlength="200" />
							<button type="submit"><?php esc_html_e( 'Search', 'wp-case-library-elementor' ); ?></button>
						</div>
					</div>
					<?php
					self::filter_group( 'industry', Content::INDUSTRY, __( 'Industry', 'wp-case-library-elementor' ), $filters['industry'] );
					self::filter_group( 'service', Content::SERVICE, __( 'Service', 'wp-case-library-elementor' ), $filters['service'] );
					?>
				</form>
			<?php endif; ?>
			<p class="cl-grid__status" role="status" aria-live="polite" aria-atomic="true"></p>
			<div class="cl-grid__results" aria-busy="false">
				<div class="cl-grid__cards" id="<?php echo esc_attr( $id . '-results' ); ?>">
					<?php
					foreach ( $results['items'] as $item ) {
						self::card( $item, $badges );
					}
					?>
				</div>
				<p class="cl-grid__empty" <?php echo $results['items'] ? 'hidden' : ''; ?>><?php echo esc_html( $config['messages']['empty'] ); ?></p>
			</div>
			<nav class="cl-grid__pagination" aria-label="<?php esc_attr_e( 'Case study pages', 'wp-case-library-elementor' ); ?>" hidden>
				<button type="button" data-cl-page="-1" aria-controls="<?php echo esc_attr( $id . '-results' ); ?>"><?php esc_html_e( 'Previous', 'wp-case-library-elementor' ); ?></button>
				<span class="cl-grid__page-number" dir="ltr"></span>
				<button type="button" data-cl-page="1" aria-controls="<?php echo esc_attr( $id . '-results' ); ?>"><?php esc_html_e( 'Next', 'wp-case-library-elementor' ); ?></button>
			</nav>
		</div>
		<?php
	}

	/** @param int[] $limit Terms permitted by the widget query. */
	private static function filter_group( string $key, string $taxonomy, string $label, array $limit ): void {
		$options = CaseGrid::term_options( $taxonomy, true );
		if ( $limit ) {
			$options = array_intersect_key( $options, array_flip( $limit ) );
		}
		if ( ! $options ) {
			return;
		}

		$options = array( 0 => __( 'All', 'wp-case-library-elementor' ) ) + $options;
		?>
		<fieldset class="cl-grid__filter-group">
			<legend><?php echo esc_html( $label ); ?></legend>
			<?php foreach ( $options as $term => $name ) : ?>
				<button class="cl-grid__pill" type="button" data-cl-filter="<?php echo esc_attr( $key ); ?>" data-cl-term="<?php echo esc_attr( (string) $term ); ?>" aria-pressed="<?php echo 0 === $term ? 'true' : 'false'; ?>"><?php echo esc_html( $name ); ?></button>
			<?php endforeach; ?>
		</fieldset>
		<?php
	}

	/**
	 * @param CaseCard    $item Display fields for one case.
	 * @param list<Badge> $badges Widget badge rules.
	 */
	private static function card( array $item, array $badges ): void {
		$badge = null;
		foreach ( $badges as $rule ) {
			if ( in_array( $rule['id'], array_column( $item[ $rule['taxonomy'] ], 'id' ), true ) ) {
				$badge = $rule;
				break;
			}
		}

		$metric = CaseMeta::metric( $item['meta'] );
		?>
		<article class="cl-grid__card<?php echo $badge['highlight'] ?? false ? ' cl-grid__card--highlight' : ''; ?>">
			<?php if ( ! empty( $item['image']['url'] ) ) : ?>
				<img class="cl-grid__image" src="<?php echo esc_url( $item['image']['url'] ); ?>" alt="<?php echo esc_attr( $item['image']['alt'] ); ?>" loading="lazy" decoding="async" />
			<?php endif; ?>
			<div class="cl-grid__card-body">
				<?php if ( ! empty( $badge['text'] ) || '0' === ( $badge['text'] ?? '' ) ) : ?>
					<span class="cl-grid__badge"><?php echo esc_html( $badge['text'] ); ?></span>
				<?php endif; ?>
				<h3 class="cl-grid__title">
					<?php if ( '' !== $item['permalink'] ) : ?>
						<a href="<?php echo esc_url( $item['permalink'] ); ?>"><?php echo esc_html( $item['title'] ); ?></a>
					<?php else : ?>
						<?php echo esc_html( $item['title'] ); ?>
					<?php endif; ?>
				</h3>
				<?php if ( '' !== $item['meta']['client_name'] ) : ?>
					<p class="cl-grid__client"><?php echo esc_html( $item['meta']['client_name'] ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $metric ) : ?>
					<p class="cl-grid__metric"><?php echo esc_html( $metric ); ?></p>
				<?php endif; ?>
				<?php if ( '' !== $item['excerpt'] ) : ?>
					<p class="cl-grid__excerpt"><?php echo esc_html( $item['excerpt'] ); ?></p>
				<?php endif; ?>
			</div>
		</article>
		<?php
	}
}
