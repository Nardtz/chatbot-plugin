<?php
/**
 * Plugin Name:       WP Chatbot Handoff
 * Description:       Gateway-powered GPT chatbot for WordPress with seamless human handoff handled inside the dashboard.
 * Version:           0.3.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            Your Name
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wp-chatbot-handoff
 * Domain Path:       /languages
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// Plugin constants.
define( 'WPCH_PLUGIN_VERSION', '0.3.0' );
define( 'WPCH_PLUGIN_FILE', __FILE__ );
define( 'WPCH_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPCH_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-install.php';
require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-activator.php';
require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-deactivator.php';
require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-plugin.php';

register_activation_hook( WPCH_PLUGIN_FILE, [ 'WPCH_Activator', 'activate' ] );
register_deactivation_hook( WPCH_PLUGIN_FILE, [ 'WPCH_Deactivator', 'deactivate' ] );

add_action( 'plugins_loaded', [ 'WPCH_Plugin', 'instance' ] );
