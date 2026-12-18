<?php
/**
 * Deactivation routines.
 *
 * @package WP_Card_Transfer
 */

defined( 'ABSPATH' ) || exit;

class WPCT_Deactivator {

	/**
	 * Run on plugin deactivation.
	 *
	 * Preserve settings and order metadata. Deactivation must not delete
	 * customer payment records or uploaded receipt files.
	 */
	public static function deactivate() {
		// Reserved for clearing scheduled events when background tasks are added.
	}
}
