<?php
/**
 * Handles asset loading for admin and public areas.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Assets {
	/** @var WPCH_Settings */
	private $settings;

	public function __construct( WPCH_Settings $settings ) {
		$this->settings = $settings;
		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_admin_assets' ] );
		add_action( 'wp_enqueue_scripts', [ $this, 'enqueue_public_assets' ] );
	}

	private function asset_version( $relative_path ) {
		$path = WPCH_PLUGIN_DIR . ltrim( $relative_path, '/' );

		if ( file_exists( $path ) ) {
			return filemtime( $path );
		}

		return WPCH_PLUGIN_VERSION;
	}

	public function enqueue_admin_assets( $hook ) {
		if ( strpos( $hook, 'wpch' ) === false ) {
			return;
		}

		wp_enqueue_style(
			'wpch-admin',
			WPCH_PLUGIN_URL . 'assets/css/admin.css',
			[],
			$this->asset_version( 'assets/css/admin.css' )
		);

		wp_enqueue_script(
			'wpch-admin',
			WPCH_PLUGIN_URL . 'assets/js/admin.js',
			[ 'wp-api-fetch' ],
			$this->asset_version( 'assets/js/admin.js' ),
			true
		);

		$settings = $this->settings->get_settings();

		wp_localize_script(
			'wpch-admin',
			'WPCHAdmin',
			[
				'pollInterval' => 5000,
				'botLabel'     => $settings['bot_label'] ?? __( 'Support Bot', 'wp-chatbot-handoff' ),
			]
		);
	}

	public function enqueue_public_assets() {
		$settings = $this->settings->get_settings();

		wp_enqueue_style(
			'wpch-widget',
			WPCH_PLUGIN_URL . 'public/css/widget.css',
			[],
			$this->asset_version( 'public/css/widget.css' )
		);

		wp_enqueue_script(
			'wpch-widget',
			WPCH_PLUGIN_URL . 'public/js/widget.js',
			[],
			$this->asset_version( 'public/js/widget.js' ),
			true
		);

		wp_localize_script(
			'wpch-widget',
			'WPCHWidget',
			[
				'root'          => esc_url_raw( rest_url( WPCH_REST_Controller::REST_NAMESPACE ) ),
				'nonce'         => wp_create_nonce( 'wp_rest' ),
				'isMobile'      => wp_is_mobile(),
				'voiceCtaUrl'   => esc_url_raw( $settings['voice_cta_url'] ?? '' ),
				'voiceCtaLabel' => $settings['voice_cta_label'] ?? __( 'Speak to our assistant', 'wp-chatbot-handoff' ),
				'botLabel'      => $settings['bot_label'] ?? __( 'Support Bot', 'wp-chatbot-handoff' ),
				'voiceUnavailableMessage' => __( 'Voice chat is available in our mobile app.', 'wp-chatbot-handoff' ),
			]
		);
	}
}
