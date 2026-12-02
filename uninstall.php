<?php
/**
 * WordPress uninstall entry point.
 *
 * @package CaseLibrary
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

require_once __DIR__ . '/vendor/autoload.php';

CaseLibrary\Uninstall::run();
