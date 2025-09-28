<?php
/**
 * Handles database setup and upgrade routines.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Install {
	/**
	 * Create or update database tables.
	 */
	public static function create_tables() {
		global $wpdb;

		$charset_collate = $wpdb->get_charset_collate();
		$conversation_table = $wpdb->prefix . 'wpch_conversations';
		$message_table = $wpdb->prefix . 'wpch_messages';

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$sql = [];

		$sql[] = "CREATE TABLE {$conversation_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			uuid char(36) NOT NULL,
			visitor_name varchar(191) DEFAULT '' NOT NULL,
			visitor_email varchar(191) DEFAULT '' NOT NULL,
			status varchar(20) DEFAULT 'open' NOT NULL,
			assigned_user bigint(20) unsigned DEFAULT NULL,
			metadata longtext DEFAULT NULL,
			created_at datetime NOT NULL,
			updated_at datetime NOT NULL,
			PRIMARY KEY  (id),
			UNIQUE KEY uuid (uuid),
			KEY status (status)
		) {$charset_collate};";

		$sql[] = "CREATE TABLE {$message_table} (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			conversation_id bigint(20) unsigned NOT NULL,
			sender varchar(20) NOT NULL,
			message longtext NOT NULL,
			payload longtext DEFAULT NULL,
			created_at datetime NOT NULL,
			PRIMARY KEY  (id),
			KEY conversation_id (conversation_id)
		) {$charset_collate};";

		foreach ( $sql as $statement ) {
			dbDelta( $statement );
		}
	}
}
