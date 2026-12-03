<?php
/**
 * Optional Elementor integration and version notice.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary\Builder;

use Elementor\Core\DynamicTags\Manager;
use Elementor\Widgets_Manager;

final class Integration {

	public const MINIMUM        = '3.18.0';
	public const HANDLE         = 'cl-case-grid';
	public const VERSION        = '1.0.1';
	public const DISMISSED_META = 'cl_case_library_elementor_notice';
	private const NOTICE_ACTION = 'cl_dismiss_elementor_notice';

	public static function boot( string $file ): void {
		if ( ! defined( 'ELEMENTOR_VERSION' ) || ! did_action( 'elementor/loaded' ) ) {
			return;
		}

		if ( version_compare( ELEMENTOR_VERSION, self::MINIMUM, '<' ) ) {
			add_action( 'admin_notices', array( self::class, 'notice' ) );
			add_action( 'admin_post_' . self::NOTICE_ACTION, array( self::class, 'dismiss_notice' ) );
			return;
		}

		add_action( 'elementor/widgets/register', array( self::class, 'register_widget' ) );
		add_action( 'elementor/dynamic_tags/register', array( self::class, 'register_tags' ) );
		add_action(
			'elementor/frontend/after_register_styles',
			static function () use ( $file ): void {
				wp_register_style( self::HANDLE, plugins_url( 'assets/grid.css', $file ), array(), self::VERSION );
			}
		);
		add_action(
			'elementor/frontend/after_register_scripts',
			static function () use ( $file ): void {
				wp_register_script( self::HANDLE, plugins_url( 'assets/grid.js', $file ), array(), self::VERSION, true );
			}
		);

		DisplayRules::hooks();
	}

	public static function register_widget( Widgets_Manager $manager ): void {
		$manager->register( new CaseGrid() );
	}

	public static function register_tags( Manager $manager ): void {
		$manager->register_group( 'case-library', array( 'title' => __( 'Case Library', 'wp-case-library-elementor' ) ) );
		$manager->register( new MetricTag() );
	}

	public static function notice(): void {
		if ( ! current_user_can( 'manage_options' )
			|| ELEMENTOR_VERSION === get_user_meta( get_current_user_id(), self::DISMISSED_META, true ) ) {
			return;
		}
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . self::NOTICE_ACTION ), self::NOTICE_ACTION );
		?>
		<div class="notice notice-warning">
			<p>
			<?php
				printf(
					/* translators: %s: Minimum supported Elementor version. */
					esc_html__( 'Case Library widgets and display rules require Elementor %s or later.', 'wp-case-library-elementor' ),
					esc_html( self::MINIMUM )
				);
			?>
			<a href="<?php echo esc_url( $url ); ?>"><?php esc_html_e( 'Dismiss', 'wp-case-library-elementor' ); ?></a></p>
		</div>
		<?php
	}

	public static function dismiss_notice(): void {
		check_admin_referer( self::NOTICE_ACTION );
		if ( current_user_can( 'manage_options' ) ) {
			update_user_meta( get_current_user_id(), self::DISMISSED_META, ELEMENTOR_VERSION );
		}
		wp_safe_redirect( admin_url( 'plugins.php' ) );
		exit;
	}
}
