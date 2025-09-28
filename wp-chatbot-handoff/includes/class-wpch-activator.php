<?php
/**
 * Handles plugin activation routines.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Activator {
	/**
	 * Run once on plugin activation.
	 */
	public static function activate() {
		WPCH_Install::create_tables();
		self::maybe_flush_rewrite_rules();
	}

	private static function maybe_flush_rewrite_rules() {
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
		}
	}
}
