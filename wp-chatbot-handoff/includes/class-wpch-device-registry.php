<?php
/**
 * Manages registration of mobile device push tokens.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Device_Registry {
	private $option_name = 'wpch_device_tokens';

	/**
	 * Register or update a device token.
	 */
	public function register_token( string $token, array $attributes = [] ) {
		$token = $this->sanitize_token( $token );

		if ( '' === $token ) {
			return new WP_Error( 'wpch_invalid_token', __( 'A valid push token is required.', 'wp-chatbot-handoff' ) );
		}

		$tokens = $this->get_tokens();

		$existing_created_at    = $tokens[ $token ]['created_at'] ?? current_time( 'mysql' );
		$existing_last_notified = $tokens[ $token ]['last_notified_at'] ?? null;

		$tokens[ $token ] = [
			'token'            => $token,
			'platform'         => sanitize_text_field( $attributes['platform'] ?? '' ),
			'label'            => sanitize_text_field( $attributes['label'] ?? '' ),
			'created_at'       => $existing_created_at,
			'last_notified_at' => $existing_last_notified,
		];

		$this->persist_tokens( $tokens );

		return $tokens[ $token ];
	}

	/**
	 * Remove a device token from the registry.
	 */
	public function remove_token( string $token ) {
		$token  = $this->sanitize_token( $token );
		$tokens = $this->get_tokens();

		if ( ! isset( $tokens[ $token ] ) ) {
			return new WP_Error( 'wpch_token_not_found', __( 'Device token not registered.', 'wp-chatbot-handoff' ) );
		}

		unset( $tokens[ $token ] );
		$this->persist_tokens( $tokens );

		return true;
	}

	/**
	 * Return all registered device tokens as an indexed array.
	 */
	public function list_tokens() : array {
		$tokens = $this->get_tokens();

		return array_values( $tokens );
	}

	/**
	 * Update notification metadata for a token.
	 */
	public function touch_token( string $token ) : void {
		$token  = $this->sanitize_token( $token );
		$tokens = $this->get_tokens();

		if ( ! isset( $tokens[ $token ] ) ) {
			return;
		}

		$tokens[ $token ]['last_notified_at'] = current_time( 'mysql' );
		$this->persist_tokens( $tokens );
	}

	private function sanitize_token( string $token ) : string {
		return trim( sanitize_text_field( $token ) );
	}

	private function get_tokens() : array {
		$tokens = get_option( $this->option_name, [] );

		return is_array( $tokens ) ? $tokens : [];
	}

	private function persist_tokens( array $tokens ) : void {
		update_option( $this->option_name, $tokens, false );
	}
}
