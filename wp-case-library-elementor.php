<?php
/**
 * Plugin Name: Case Library for Elementor
 * Description: Manage structured case studies and display them in Elementor.
 * Version: 1.0.0
 * Requires at least: 6.8
 * Requires PHP: 7.4
 * License: GPL-2.0-or-later
 * Text Domain: wp-case-library-elementor
 * Domain Path: /languages
 *
 * @package CaseLibrary
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/vendor/autoload.php';

register_activation_hook( __FILE__, array( CaseLibrary\Plugin::class, 'activate' ) );
register_deactivation_hook( __FILE__, array( CaseLibrary\Plugin::class, 'deactivate' ) );
CaseLibrary\Plugin::boot( __FILE__ );
