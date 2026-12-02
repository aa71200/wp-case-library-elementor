<?php
/**
 * Case Library settings and archive rewrite invalidation.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

final class Settings {

	public const OPTION = 'cl_case_library_settings';
	private const GROUP = 'cl_case_library';

	public const DEFAULTS = array(
		'archive_slug'   => 'case-studies',
		'cache_ttl'      => 300,
		'per_page'       => 12,
		'delete_on_exit' => false,
	);

	/** @return array{archive_slug: string, cache_ttl: int, per_page: int, delete_on_exit: bool} */
	public static function get(): array {
		$value = get_option( self::OPTION, array() );
		return self::normalize( $value, self::DEFAULTS );
	}

	public static function hooks(): void {
		add_action( 'admin_menu', array( self::class, 'add_menu' ) );
		add_action( 'admin_init', array( self::class, 'register' ) );
		add_action( 'update_option_' . self::OPTION, array( self::class, 'updated' ), 10, 2 );
		add_action( 'add_option_' . self::OPTION, array( self::class, 'added' ), 10, 2 );
		add_action( 'deleted_option', array( self::class, 'deleted' ) );
	}

	public static function add_menu(): void {
		add_submenu_page(
			'edit.php?post_type=' . Content::POST_TYPE,
			__( 'Case Library Settings', 'wp-case-library-elementor' ),
			__( 'Settings', 'wp-case-library-elementor' ),
			'manage_options',
			self::GROUP,
			array( self::class, 'render' )
		);
	}

	public static function register(): void {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( self::class, 'sanitize' ),
			)
		);
		add_settings_section(
			'cl_directory',
			__( 'Directory', 'wp-case-library-elementor' ),
			static function (): void {
				echo '<p>' . esc_html__( 'The page size applies to the archive, the REST directory and grids that inherit the default.', 'wp-case-library-elementor' ) . '</p>';
			},
			self::GROUP
		);

		$fields = array(
			'archive_slug'   => __( 'Archive slug', 'wp-case-library-elementor' ),
			'cache_ttl'      => __( 'Cache lifetime (seconds)', 'wp-case-library-elementor' ),
			'per_page'       => __( 'Default cases per page', 'wp-case-library-elementor' ),
			'delete_on_exit' => __( 'Delete plugin data on uninstall', 'wp-case-library-elementor' ),
		);
		foreach ( $fields as $key => $label ) {
			add_settings_field(
				'cl_' . $key,
				$label,
				array( self::class, 'field' ),
				self::GROUP,
				'cl_directory',
				array(
					'key'       => $key,
					'label_for' => 'cl_' . $key,
				)
			);
		}
	}

	public static function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Case Library Settings', 'wp-case-library-elementor' ); ?></h1>
			<form action="options.php" method="post">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( self::GROUP );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/** @param array{key: string, label_for: string} $args Field registration arguments. */
	public static function field( array $args ): void {
		$key   = $args['key'];
		$value = self::get()[ $key ];
		$name  = self::OPTION . '[' . $key . ']';

		if ( 'delete_on_exit' === $key ) {
			?>
			<input type="checkbox" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( $value ); ?> />
			<p class="description"><?php esc_html_e( 'Delete case studies and the industries and services assigned to this library when the plugin is uninstalled.', 'wp-case-library-elementor' ); ?></p>
			<?php
			return;
		}

		if ( 'archive_slug' === $key ) {
			?>
			<input class="regular-text" type="text" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" required />
			<?php
			return;
		}

		$ttl = 'cache_ttl' === $key;
		?>
		<input type="number" id="<?php echo esc_attr( $args['label_for'] ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( (string) $value ); ?>" min="<?php echo $ttl ? '0' : '1'; ?>" max="<?php echo $ttl ? '86400' : '50'; ?>" required />
		<?php if ( $ttl ) : ?>
			<p class="description"><?php esc_html_e( 'Use 0 to disable the directory query cache.', 'wp-case-library-elementor' ); ?></p>
		<?php endif; ?>
		<?php
	}

	/**
	 * @param mixed $input Settings API value.
	 * @return array{archive_slug: string, cache_ttl: int, per_page: int, delete_on_exit: bool}
	 */
	public static function sanitize( $input ): array {
		$previous = self::get();
		if ( ! is_array( $input ) ) {
			return $previous;
		}

		$clean = self::normalize( $input, $previous );
		if ( isset( $input['archive_slug'] ) && ! self::valid_slug( $input['archive_slug'] ) ) {
			add_settings_error( self::OPTION, 'cl_archive_slug', __( 'Enter an archive slug that is available for the case study archive.', 'wp-case-library-elementor' ) );
		}

		return $clean;
	}

	/**
	 * @param mixed                                                                            $input Saved or submitted settings.
	 * @param array{archive_slug: string, cache_ttl: int, per_page: int, delete_on_exit: bool} $fallback Defaults for invalid entries.
	 * @return array{archive_slug: string, cache_ttl: int, per_page: int, delete_on_exit: bool}
	 */
	private static function normalize( $input, array $fallback ): array {
		if ( ! is_array( $input ) ) {
			return $fallback;
		}

		$slug = $input['archive_slug'] ?? '';
		return array(
			'archive_slug'   => self::valid_slug( $slug ) ? sanitize_title( $slug ) : $fallback['archive_slug'],
			'cache_ttl'      => self::number( $input['cache_ttl'] ?? null, 0, DAY_IN_SECONDS, $fallback['cache_ttl'] ),
			'per_page'       => self::number( $input['per_page'] ?? null, 1, 50, $fallback['per_page'] ),
			'delete_on_exit' => in_array( $input['delete_on_exit'] ?? false, array( true, 1, '1' ), true ),
		);
	}

	/** @param mixed $value Submitted archive slug. */
	private static function valid_slug( $value ): bool {
		if ( ! is_string( $value ) ) {
			return false;
		}
		$slug = sanitize_title( $value );
		return '' !== $slug && strlen( $slug ) <= 100 && ! ctype_digit( $slug )
			&& ! in_array( $slug, array( 'case-study', 'case-industry', 'case-service', 'wp-json', 'feed', 'page', 'author', 'search', 'category', 'tag', 'embed' ), true )
			&& rest_get_url_prefix() !== $slug;
	}

	/** @param mixed $value Submitted numeric setting. */
	private static function number( $value, int $min, int $max, int $fallback ): int {
		if ( ! is_int( $value ) && ( ! is_string( $value ) || ! ctype_digit( $value ) ) ) {
			return $fallback;
		}

		return min( $max, max( $min, (int) $value ) );
	}

	/**
	 * @param mixed $old Previous settings.
	 * @param mixed $saved Saved settings.
	 */
	public static function updated( $old, $saved ): void {
		QueryCache::invalidate();
		$old_slug   = self::normalize( $old, self::DEFAULTS )['archive_slug'];
		$saved_slug = self::normalize( $saved, self::DEFAULTS )['archive_slug'];
		if ( $old_slug !== $saved_slug ) {
			delete_option( 'rewrite_rules' );
		}
	}

	/** @param mixed $value First saved settings. */
	public static function added( string $option, $value ): void {
		self::updated( self::DEFAULTS, $value );
	}

	public static function deleted( string $option ): void {
		if ( self::OPTION === $option ) {
			QueryCache::invalidate();
			delete_option( 'rewrite_rules' );
		}
	}
}
