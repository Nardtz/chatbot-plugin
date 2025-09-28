<?php
/**
 * Handles plugin deactivation routines.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Deactivator {
	/**
	 * Run once on plugin deactivation.
	 */
	public static function deactivate() {
		self::maybe_flush_rewrite_rules();
	}

	private static function maybe_flush_rewrite_rules() {
		if ( function_exists( 'flush_rewrite_rules' ) ) {
			flush_rewrite_rules();
		}
	}
}
