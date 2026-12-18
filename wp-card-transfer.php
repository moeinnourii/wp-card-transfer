<?php
/**
Plugin Name: WP Card Transfer
Plugin URI:  https://github.com/moeinnouri/wp-card-transfer
Description: درگاه پرداخت کارت به کارت ووکامرس با مدیریت حساب‌های بانکی.
Version:     1.3.1
Author:      Moein Nouri
Author URI:  https://linkedin.com/in/moeinnouri/
Text Domain: wp-card-transfer
Domain Path: /languages
Requires at least: 6.2
Requires PHP: 7.4
WC requires at least: 7.0
WC tested up to: 10.4
@package WP_Card_Transfer
*/
defined( 'ABSPATH' ) || exit;
define( 'WPCT_VERSION', '1.3.1' );
define( 'WPCT_PLUGIN_FILE', __FILE__ );
define( 'WPCT_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPCT_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'WPCT_PLUGIN_BASENAME', plugin_basename( __FILE__ ) );
function wpct_declare_woocommerce_compatibility() {
	if ( class_exists( '\\Automattic\\WooCommerce\\Utilities\\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', WPCT_PLUGIN_FILE, true );
	}
}
add_action( 'before_woocommerce_init', 'wpct_declare_woocommerce_compatibility' );
require_once WPCT_PLUGIN_DIR . 'includes/class-wpct-loader.php';
require_once WPCT_PLUGIN_DIR . 'includes/class-wpct-activator.php';
require_once WPCT_PLUGIN_DIR . 'includes/class-wpct-deactivator.php';
require_once WPCT_PLUGIN_DIR . 'includes/class-wpct-plugin.php';
register_activation_hook( WPCT_PLUGIN_FILE, array( 'WPCT_Activator', 'activate' ) );
register_deactivation_hook( WPCT_PLUGIN_FILE, array( 'WPCT_Deactivator', 'deactivate' ) );
function wpct_run_plugin() { $plugin = new WPCT_Plugin(); $plugin->run(); }
add_action( 'plugins_loaded', 'wpct_run_plugin', 20 );
