<?php
/**
 * WordPress test configuration supplied by environment variables.
 *
 * @package CaseLibrary
 */

$case_library_core = getenv( 'CASE_LIBRARY_WP_CORE_DIR' );
$case_library_db   = getenv( 'CASE_LIBRARY_TEST_DB' );

if ( ! $case_library_core || ! is_file( $case_library_core . '/wp-settings.php' ) || ! $case_library_db || ! preg_match( '/(?:^|_)tests(?:_|$)/', $case_library_db ) ) {
	echo "Set CASE_LIBRARY_WP_CORE_DIR and CASE_LIBRARY_TEST_DB. Use an isolated DB with 'tests' in its name.\n";
	exit( 1 );
}

define( 'ABSPATH', rtrim( $case_library_core, '/\\' ) . '/' );
define( 'DB_NAME', $case_library_db );
define( 'DB_USER', false === getenv( 'CASE_LIBRARY_TEST_DB_USER' ) ? 'root' : (string) getenv( 'CASE_LIBRARY_TEST_DB_USER' ) );
define( 'DB_PASSWORD', (string) getenv( 'CASE_LIBRARY_TEST_DB_PASSWORD' ) );
define( 'DB_HOST', false === getenv( 'CASE_LIBRARY_TEST_DB_HOST' ) ? '127.0.0.1' : (string) getenv( 'CASE_LIBRARY_TEST_DB_HOST' ) );
define( 'DB_CHARSET', 'utf8mb4' );
define( 'DB_COLLATE', '' );
define( 'WP_DEBUG', true );
define( 'WP_TESTS_DOMAIN', 'example.test' );
define( 'WP_TESTS_EMAIL', 'test@example.test' );
define( 'WP_TESTS_TITLE', 'Case Library Tests' );
define( 'WP_TESTS_MULTISITE', '1' === getenv( 'CASE_LIBRARY_TEST_MULTISITE' ) );
define( 'WP_PHP_BINARY', PHP_BINARY );

// WordPress reads this global when installing the test schema.
$table_prefix = 'cltest_'; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- WordPress test config contract.
