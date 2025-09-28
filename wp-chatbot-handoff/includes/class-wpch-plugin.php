<?php
/**
 * Core plugin bootstrap.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Plugin {
	/**
	 * Single instance of the plugin.
	 *
	 * @var WPCH_Plugin|null
	 */
	private static $instance = null;

	/** @var WPCH_Settings */
	private $settings;

	/** @var WPCH_REST_Controller */
	private $rest_controller;

	/** @var WPCH_Assets */
	private $assets;

	/** @var WPCH_Conversation_Manager */
	private $conversation_manager;

	/** @var WPCH_AI_Service */
	private $ai_service;

	/** @var WPCH_Device_Registry */
	private $device_registry;

	/** @var WPCH_Notifier */
	private $notifier;

	/**
	 * Singleton bootstrap.
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	private function __construct() {
		$this->include_files();
		$this->boot_components();
		add_action( 'init', [ $this, 'load_textdomain' ] );
	}

	private function include_files() {
		require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-settings.php';
		require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-rest-controller.php';
		require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-assets.php';
		require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-conversation-manager.php';
		require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-ai-service.php';
		require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-device-registry.php';
		require_once WPCH_PLUGIN_DIR . 'includes/class-wpch-notifier.php';
	}

	private function boot_components() {
		$this->settings             = new WPCH_Settings();
		$this->conversation_manager = new WPCH_Conversation_Manager();
		$this->device_registry      = new WPCH_Device_Registry();
		$this->ai_service           = new WPCH_AI_Service( $this->settings, $this->conversation_manager );
		$this->notifier             = new WPCH_Notifier( $this->settings, $this->device_registry );
		$this->rest_controller      = new WPCH_REST_Controller( $this->conversation_manager, $this->ai_service, $this->device_registry );
		$this->assets               = new WPCH_Assets( $this->settings );
	}

	public function load_textdomain() {
		load_plugin_textdomain( 'wp-chatbot-handoff', false, dirname( plugin_basename( WPCH_PLUGIN_FILE ) ) . '/languages' );
	}
}
