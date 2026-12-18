<?php
/** Main plugin class. @package WP_Card_Transfer */
defined( 'ABSPATH' ) || exit;
class WPCT_Plugin {
	protected $loader;
	public function __construct() {
		$this->loader = new WPCT_Loader();
		require_once WPCT_PLUGIN_DIR . 'includes/class-wpct-bank-accounts.php';
		$bank_accounts = new WPCT_Bank_Accounts();
		$bank_accounts->hooks();
		$this->loader->add_action( 'admin_notices', $this, 'woocommerce_missing_notice' );
		if ( class_exists( 'WooCommerce' ) ) {
			require_once WPCT_PLUGIN_DIR . 'includes/class-wpct-gateway.php';
		}
	}
	public function run() { $this->loader->run(); }
	public static function is_woocommerce_active() { return class_exists( 'WooCommerce' ) || function_exists( 'WC' ); }
	public function woocommerce_missing_notice() {
		if ( self::is_woocommerce_active() || ! current_user_can( 'activate_plugins' ) ) { return; }
		$message = sprintf( esc_html__( 'افزونه WP Card Transfer برای عملکرد کامل به افزونه %s نیاز دارد. لطفاً ووکامرس را نصب و فعال کنید.', 'wp-card-transfer' ), '<strong>WooCommerce</strong>' );
		echo '<div class="notice notice-warning"><p>' . wp_kses_post( $message ) . '</p></div>';
	}
}
