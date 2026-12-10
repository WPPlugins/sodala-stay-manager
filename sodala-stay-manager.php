<?php
/**
 * Plugin Name: Sodala Stay Manager
 * Plugin URI: https://sodala.app/stay-manager/
 * Description: Self-hosted booking and reservation system for vacation rentals, holiday apartments and small hotels. Availability calendar in the frontend, reservation timeline in the backend.
 * Version: 1.3.4
 * Requires at least: 5.8
 * Requires PHP: 7.4
 * Author: Melanie Wassermann
 * Author URI: https://sodala.app/
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: sodala-stay-manager
 * Domain Path: /languages
 *
 * @package Sodastma
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SODASTMA_VERSION', '1.3.4' );
define( 'SODASTMA_PLUGIN_FILE', __FILE__ );
define( 'SODASTMA_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'SODASTMA_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once SODASTMA_PLUGIN_DIR . 'includes/class-install.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-i18n.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-translation.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-resource.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-reservation.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-rate-rule.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-rate-calculator.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-email.php';
// class-invoice-template.php/class-invoice.php/class-zugferd.php wurden mit dem SSM Core/Addon-
// Split (Schritt 5, siehe Projekthandbuch.md) ins Addon Sodala Stay Manager Pro verschoben --
// Core referenziert diese Klassen nur noch über class_exists()-Guards (siehe class-email.php).
require_once SODASTMA_PLUGIN_DIR . 'includes/class-payment.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-custom-field.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-form-template.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-settings-backup.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-reservation-export.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-full-backup.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-ajax.php';
require_once SODASTMA_PLUGIN_DIR . 'includes/class-shortcodes.php';

register_activation_hook( SODASTMA_PLUGIN_FILE, array( 'Sodastma_Install', 'activate' ) );

add_action( 'init', array( 'Sodastma_Install', 'register_post_type' ) );
add_action( 'init', array( 'Sodastma_Install', 'maybe_upgrade' ) );

Sodastma_I18n::init();
Sodastma_Email::init();
Sodastma_Ajax::init();
Sodastma_Shortcodes::init();

/**
 * Service-Worker-Fallback: Falls im Browser noch ein alter Service Worker aktiv ist,
 * wird dieser sauber deregistriert, um veraltete Caches zu bereinigen.
 */
add_action(
	'init',
	function () {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public query parameter to serve dynamic service worker.
		if ( ! isset( $_GET['sodastma_sw'] ) ) {
			return;
		}
		nocache_headers();
		header( 'Content-Type: application/javascript' );
		echo "self.addEventListener('install',()=>self.skipWaiting());"
			. "self.addEventListener('activate',e=>{e.waitUntil(self.registration.unregister()"
			. '.then(()=>caches.keys()).then(ks=>Promise.all(ks.map(k=>caches.delete(k)))));});';
		exit;
	},
	20
);

if ( is_admin() ) {
	require_once SODASTMA_PLUGIN_DIR . 'admin/class-admin.php';
	Sodastma_Admin::init();

	add_filter(
		'plugin_action_links_' . plugin_basename( SODASTMA_PLUGIN_FILE ),
		static function ( $links ) {
			$settings_link = '<a href="' . esc_url( admin_url( 'admin.php?page=sodastma-settings' ) ) . '">' . esc_html__( 'Einstellungen', 'sodala-stay-manager' ) . '</a>';
			array_unshift( $links, $settings_link );
			return $links;
		}
	);
} else {
	add_action(
		'admin_bar_menu',
		function ( $wp_admin_bar ) {
			require_once SODASTMA_PLUGIN_DIR . 'admin/class-admin.php';
			Sodastma_Admin::add_admin_bar_node( $wp_admin_bar );
		},
		80
	);
}
