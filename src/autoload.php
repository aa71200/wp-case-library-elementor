<?php
/**
 * Load Composer's autoloader or register a PSR-4 fallback for source checkouts.
 *
 * @package CaseLibrary
 */

namespace CaseLibrary;

defined( 'ABSPATH' ) || exit;

$case_library_vendor_autoload = dirname( __DIR__ ) . '/vendor/autoload.php';
if ( file_exists( $case_library_vendor_autoload ) ) {
	require_once $case_library_vendor_autoload;
	return;
}

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}
		$relative = substr( $class_name, strlen( $prefix ) );
		$path     = __DIR__ . '/' . str_replace( '\\', '/', $relative ) . '.php';
		if ( is_file( $path ) ) {
			require_once $path;
		}
	}
);
