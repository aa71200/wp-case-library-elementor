<?php
/**
 * Load the WordPress test suite with an isolated database.
 *
 * @package CaseLibrary
 */

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$case_library_tests_dir = getenv( 'CASE_LIBRARY_WP_TESTS_DIR' );
if ( ! $case_library_tests_dir || ! is_file( $case_library_tests_dir . '/includes/functions.php' ) ) {
	echo "Set CASE_LIBRARY_WP_TESTS_DIR to the WordPress tests/phpunit directory.\n";
	exit( 1 );
}

define( 'WP_TESTS_CONFIG_FILE_PATH', __DIR__ . '/wp-tests-config.php' );
define( 'WP_TESTS_PHPUNIT_POLYFILLS_PATH', dirname( __DIR__ ) . '/vendor/yoast/phpunit-polyfills' );

require_once $case_library_tests_dir . '/includes/functions.php';

tests_add_filter(
	'muplugins_loaded',
	static function (): void {
		require dirname( __DIR__ ) . '/wp-case-library-elementor.php';
	}
);

require $case_library_tests_dir . '/includes/bootstrap.php';
require __DIR__ . '/elementor-contract.php';
