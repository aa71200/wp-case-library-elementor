<?php
/**
 * Elementor contracts exercised by the WP integration tests.
 *
 * @package CaseLibrary
 */

namespace Elementor {
	// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Contracts use Elementor's names.
	class Element_Base {

		private array $settings;
		public array $controls = array();

		public function __construct( array $settings = array() ) {
			$this->settings = $settings;
		}

		public function get_settings(): array {
			return $this->settings;
		}

		public function start_controls_section( string $id, array $settings ): void {
			$this->controls[ $id ] = $settings;
		}

		public function add_control( string $id, array $settings ): void {
			$this->controls[ $id ] = $settings;
		}

		public function end_controls_section(): void {}
	}

	class Controls_Manager {
		public const TAB_ADVANCED = 'advanced';
		public const SELECT       = 'select';
		public const SELECT2      = 'select2';
		public const DATE_TIME    = 'date_time';
	}

	class Plugin {
		public static $instance;
	}

	abstract class Widget_Base extends Element_Base {}
}

namespace Elementor\Core\DynamicTags {
	abstract class Tag {

		private array $settings;

		public function __construct( array $settings = array() ) {
			$this->settings = $settings;
		}

		public function get_settings( string $key ): string {
			return $this->settings[ $key ] ?? '';
		}
	}
}

namespace Elementor\Modules\DynamicTags {
	class Module {
		public const TEXT_CATEGORY = 'text';
	}
	// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals
}
