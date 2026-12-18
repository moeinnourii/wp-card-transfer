<?php
/**
 * Activation routines.
 *
 * @package WP_Card_Transfer
 */

defined( 'ABSPATH' ) || exit;

class WPCT_Activator {

	/**
	 * Run on plugin activation.
	 *
	 * Does not require WooCommerce to be active; the plugin can be activated
	 * first and will display an admin notice until WooCommerce is available.
	 */
	public static function activate() {
		if ( false === get_option( 'wpct_settings', false ) ) {
			add_option(
				'wpct_settings',
				array(
					'enabled'              => 'no',
					'title'                => 'کارت به کارت',
					'description'          => 'پرداخت از طریق کارت به کارت',
					'payment_timeout'      => 30,
					'unstarted_timeout'    => 24,
					'max_resubmissions'    => 3,
					'receipt_required'     => 'yes',
					'bank_accounts'        => array(),
				),
				'',
				false
			);
		}

		update_option( 'wpct_version', WPCT_VERSION );
	}
}
