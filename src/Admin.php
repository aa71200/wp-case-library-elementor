<?php
/**
 * Case editor and list-table hooks.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

use WP_Post;

final class Admin {

	private const NONCE     = 'cl_case_details_nonce';
	private const ACTION    = 'cl_save_case_details';
	private const FORM_NAME = 'cl_case_details';

	public static function hooks(): void {
		add_action( 'add_meta_boxes_cl_case', array( self::class, 'add_box' ) );
		add_action( 'save_post_cl_case', array( self::class, 'save' ) );
		add_filter( 'manage_cl_case_posts_columns', array( self::class, 'columns' ) );
		add_action( 'manage_cl_case_posts_custom_column', array( self::class, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( self::class, 'filters' ), 10, 2 );
	}

	public static function add_box(): void {
		add_meta_box(
			'cl_case_details',
			__( 'Case Study Details', 'wp-case-library-elementor' ),
			array( self::class, 'render_box' ),
			Content::POST_TYPE,
			'normal',
			'high',
			array( '__block_editor_compatible_meta_box' => true )
		);
	}

	public static function render_box( WP_Post $post ): void {
		wp_nonce_field( self::ACTION, self::NONCE );
		$values = CaseMeta::read( $post->ID );
		foreach ( CaseMeta::labels() as $key => $label ) {
			$id = 'cl_case_' . $key;
			?>
			<p>
				<label for="<?php echo esc_attr( $id ); ?>"><strong><?php echo esc_html( $label ); ?></strong></label>
				<input class="widefat" type="<?php echo 'external_url' === $key ? 'url' : 'text'; ?>" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( self::FORM_NAME . '[' . $key . ']' ); ?>" value="<?php echo esc_attr( $values[ $key ] ); ?>" />
			</p>
			<?php
		}
	}

	public static function save( int $post_id ): void {
		$nonce = isset( $_POST[ self::NONCE ] ) && is_string( $_POST[ self::NONCE ] )
			? sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) )
			: '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, self::ACTION ) || ! current_user_can( 'edit_post', $post_id )
			|| wp_is_post_autosave( $post_id ) || wp_is_post_revision( $post_id ) ) {
			return;
		}

		foreach ( CaseMeta::KEYS as $field => $key ) {
			if ( ! isset( $_POST[ self::FORM_NAME ][ $field ] ) || ! is_string( $_POST[ self::FORM_NAME ][ $field ] ) ) {
				continue;
			}

			// The same sanitizer runs through register_post_meta() for REST writes.
			$value = CaseMeta::sanitize( $field, wp_unslash( $_POST[ self::FORM_NAME ][ $field ] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The field-specific sanitizer runs here.
			if ( '' === $value ) {
				delete_post_meta( $post_id, $key );
			} else {
				update_post_meta( $post_id, $key, wp_slash( $value ) );
			}
		}
	}

	/**
	 * @param array<string, string> $columns Case list-table columns.
	 * @return array<string, string>
	 */
	public static function columns( array $columns ): array {
		$columns['cl_industry'] = __( 'Industry', 'wp-case-library-elementor' );
		$columns['cl_metric']   = __( 'Metric', 'wp-case-library-elementor' );
		$columns['cl_updated']  = __( 'Last Updated', 'wp-case-library-elementor' );
		return $columns;
	}

	public static function column( string $column, int $post_id ): void {
		switch ( $column ) {
			case 'cl_industry':
				$terms = get_the_term_list( $post_id, Content::INDUSTRY, '', ', ' );
				echo is_string( $terms ) ? wp_kses_post( $terms ) : '&mdash;';
				break;
			case 'cl_metric':
				$metric = CaseMeta::metric( CaseMeta::read( $post_id ) );
				echo '' === $metric ? '&mdash;' : esc_html( $metric );
				break;
			case 'cl_updated':
				$modified = get_post_modified_time( (string) get_option( 'date_format' ), false, $post_id, true );
				echo $modified ? esc_html( $modified ) : '&mdash;';
				break;
		}
	}

	public static function filters( string $post_type, string $which ): void {
		if ( Content::POST_TYPE !== $post_type || 'top' !== $which ) {
			return;
		}

		$labels = array(
			Content::INDUSTRY => __( 'All industries', 'wp-case-library-elementor' ),
			Content::SERVICE  => __( 'All services', 'wp-case-library-elementor' ),
		);
		foreach ( $labels as $taxonomy => $label ) {
			// Read-only filters for this list table do not change saved data.
			// phpcs:disable WordPress.Security.NonceVerification.Recommended
			$selected = isset( $_GET[ $taxonomy ] ) && is_string( $_GET[ $taxonomy ] ) ? sanitize_title( wp_unslash( $_GET[ $taxonomy ] ) ) : '';
			// phpcs:enable WordPress.Security.NonceVerification.Recommended
			?>
			<label class="screen-reader-text" for="<?php echo esc_attr( $taxonomy ); ?>"><?php echo esc_html( $label ); ?></label>
			<?php
			wp_dropdown_categories(
				array(
					'taxonomy'        => $taxonomy,
					'name'            => $taxonomy,
					'value_field'     => 'slug',
					'selected'        => $selected,
					'show_option_all' => $label,
					'hide_empty'      => false,
					'hierarchical'    => is_taxonomy_hierarchical( $taxonomy ),
				)
			);
		}
	}
}
