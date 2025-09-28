<?php
/**
 * Handles plugin settings registration.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Settings {
	private $option_name = 'wpch_settings';

	public function __construct() {
		add_action( 'admin_menu', [ $this, 'register_settings_page' ] );
		add_action( 'admin_init', [ $this, 'register_settings' ] );
	}

	public function register_settings_page() {
		add_menu_page(
			__( 'Chatbot Handoff', 'wp-chatbot-handoff' ),
			__( 'Chatbot Handoff', 'wp-chatbot-handoff' ),
			'manage_options',
			'wpch-console',
			[ $this, 'render_live_console_page' ],
			'dashicons-format-chat'
		);

		add_submenu_page(
			'wpch-console',
			__( 'Live Chat Console', 'wp-chatbot-handoff' ),
			__( 'Live Console', 'wp-chatbot-handoff' ),
			'manage_options',
			'wpch-console',
			[ $this, 'render_live_console_page' ]
		);

		add_submenu_page(
			'wpch-console',
			__( 'Settings', 'wp-chatbot-handoff' ),
			__( 'Settings', 'wp-chatbot-handoff' ),
			'manage_options',
			'wpch-settings',
			[ $this, 'render_settings_page' ]
		);
	}

	public function register_settings() {
		register_setting(
			'wpch_settings_group',
			$this->option_name,
			[
				'sanitize_callback' => [ $this, 'sanitize_settings' ],
			]
		);

		add_settings_section(
			'wpch_gateway_section',
			__( 'Gateway Configuration', 'wp-chatbot-handoff' ),
			'__return_null',
			'wpch-settings'
		);

		add_settings_field(
			'license_token',
			__( 'License Token', 'wp-chatbot-handoff' ),
			[ $this, 'render_license_token_field' ],
			'wpch-settings',
			'wpch_gateway_section'
		);

		add_settings_field(
			'api_base_url',
			__( 'Gateway Endpoint', 'wp-chatbot-handoff' ),
			[ $this, 'render_api_base_url_field' ],
			'wpch-settings',
			'wpch_gateway_section'
		);

		add_settings_section(
			'wpch_voice_section',
			__( 'Mobile Voice Hand-off', 'wp-chatbot-handoff' ),
			'__return_null',
			'wpch-settings'
		);

		add_settings_field(
			'voice_cta_label',
			__( 'Voice Button Label', 'wp-chatbot-handoff' ),
			[ $this, 'render_voice_cta_label_field' ],
			'wpch-settings',
			'wpch_voice_section'
		);

		add_settings_field(
			'voice_cta_url',
			__( 'Voice App URL', 'wp-chatbot-handoff' ),
			[ $this, 'render_voice_cta_url_field' ],
			'wpch-settings',
			'wpch_voice_section'
		);

		add_settings_field(
			'bot_label',
			__( 'Bot Display Name', 'wp-chatbot-handoff' ),
			[ $this, 'render_bot_label_field' ],
			'wpch-settings',
			'wpch_voice_section'
		);
	}

	public function sanitize_settings( $settings ) {
		$settings = is_array( $settings ) ? $settings : [];

		return [
			'license_token'   => sanitize_text_field( $settings['license_token'] ?? '' ),
			'api_base_url'    => esc_url_raw( $settings['api_base_url'] ?? '' ),
			'voice_cta_label' => sanitize_text_field( $settings['voice_cta_label'] ?? '' ),
			'voice_cta_url'   => esc_url_raw( $settings['voice_cta_url'] ?? '' ),
			'bot_label'       => sanitize_text_field( $settings['bot_label'] ?? '' ),
		];
	}

	public function get_settings() {
		$defaults = [
			'license_token'   => '',
			'api_base_url'    => 'https://highleveladmin.com/api/chat.php',
			'voice_cta_label' => __( 'Speak to our assistant', 'wp-chatbot-handoff' ),
			'voice_cta_url'   => '',
			'bot_label'       => __( 'Support Bot', 'wp-chatbot-handoff' ),
		];

		return wp_parse_args( get_option( $this->option_name, [] ), $defaults );
	}

	public function render_settings_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$settings = $this->get_settings();
		?>
		<div class="wrap">
			<h1><?php esc_html_e( 'Chatbot Handoff Settings', 'wp-chatbot-handoff' ); ?></h1>
			<form method="post" action="options.php">
				<?php settings_fields( 'wpch_settings_group' ); ?>
				<?php do_settings_sections( 'wpch-settings' ); ?>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	}

	public function render_live_console_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		?>
		<div class="wrap wpch-live-console">
			<h1><?php esc_html_e( 'Live Chat Console', 'wp-chatbot-handoff' ); ?></h1>
			<p class="description"><?php esc_html_e( 'Monitor active conversations and reply as a human agent.', 'wp-chatbot-handoff' ); ?></p>
			<div id="wpch-admin-app" class="wpch-admin-app" data-poll="<?php echo esc_attr( 5000 ); ?>">
				<div class="wpch-admin-loading"><?php esc_html_e( 'Loading conversations…', 'wp-chatbot-handoff' ); ?></div>
			</div>
		</div>
		<?php
	}

	public function render_license_token_field() {
		$settings = $this->get_settings();
		printf(
			'<input type="text" name="%1$s[license_token]" class="regular-text" value="%2$s" autocomplete="off" />',
			esc_attr( $this->option_name ),
			esc_attr( $settings['license_token'] )
		);
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Provided by the gateway vendor for this site.', 'wp-chatbot-handoff' )
		);
	}

	public function render_api_base_url_field() {
		$settings = $this->get_settings();
		printf(
			'<input type="url" name="%1$s[api_base_url]" class="regular-text" value="%2$s" placeholder="https://">',
			esc_attr( $this->option_name ),
			esc_attr( $settings['api_base_url'] )
		);
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Defaults to your managed gateway endpoint.', 'wp-chatbot-handoff' )
		);
	}

	public function render_voice_cta_label_field() {
		$settings = $this->get_settings();
		printf(
			'<input type="text" name="%1$s[voice_cta_label]" class="regular-text" value="%2$s" />',
			esc_attr( $this->option_name ),
			esc_attr( $settings['voice_cta_label'] )
		);
	}

	public function render_voice_cta_url_field() {
		$settings = $this->get_settings();
		printf(
			'<input type="url" name="%1$s[voice_cta_url]" class="regular-text" value="%2$s" placeholder="https://">',
			esc_attr( $this->option_name ),
			esc_attr( $settings['voice_cta_url'] )
		);
		printf(
			'<p class="description">%s</p>',
			esc_html__( 'Destination for mobile visitors (e.g., your voice app deep link).', 'wp-chatbot-handoff' )
		);
	}

	public function render_bot_label_field() {
		$settings = $this->get_settings();
		printf(
			'<input type="text" name="%1$s[bot_label]" class="regular-text" value="%2$s" />',
			esc_attr( $this->option_name ),
			esc_attr( $settings['bot_label'] )
		);
	}
}
