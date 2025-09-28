<?php
/**
 * Connects conversations to the managed gateway.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_AI_Service {
	/** @var WPCH_Settings */
	private $settings;

	/** @var WPCH_Conversation_Manager */
	private $conversation_manager;

	public function __construct( WPCH_Settings $settings, WPCH_Conversation_Manager $conversation_manager ) {
		$this->settings             = $settings;
		$this->conversation_manager = $conversation_manager;
	}

	/**
	 * Generate and persist an assistant reply for the provided conversation.
	 *
	 * @param string $conversation_uuid Conversation identifier.
	 *
	 * @return array|WP_Error
	 */
	public function generate_reply( $conversation_uuid ) {
		$settings   = $this->settings->get_settings();
		$license    = $settings['license_token'] ?? '';
		$gatewayUrl = $settings['api_base_url'] ?? '';

		if ( empty( $license ) || empty( $gatewayUrl ) ) {
			return new WP_Error( 'wpch_gateway_not_configured', __( 'Gateway license token or endpoint is missing.', 'wp-chatbot-handoff' ), [ 'status' => 500 ] );
		}

		$history = $this->conversation_manager->get_messages_for_ai( $conversation_uuid, 12 );

		if ( is_wp_error( $history ) ) {
			return $history;
		}

		$messages = [];

		foreach ( $history as $entry ) {
			$content = $this->normalise_content( $entry['message'] );
			if ( '' === $content ) {
				continue;
			}

			$messages[] = [
				'sender' => $entry['sender'],
				'message' => $content,
			];
		}

		$request_payload = [
			'conversation_id' => $conversation_uuid,
			'messages'        => $messages,
		];

		$response = wp_remote_post(
			$gatewayUrl,
			[
				'headers' => [
					'Content-Type' => 'application/json',
					'X-WER-Key'    => $license,
				],
				'body'    => wp_json_encode( $request_payload ),
				'timeout' => 20,
			]
		);

		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'wpch_gateway_request_failed', $response->get_error_message(), [ 'status' => 502 ] );
		}

		$status = wp_remote_retrieve_response_code( $response );
		$body   = wp_remote_retrieve_body( $response );
		$data   = json_decode( $body, true );

		if ( $status >= 400 || ! is_array( $data ) ) {
			$message = is_array( $data ) ? ( $data['message'] ?? __( 'Gateway error.', 'wp-chatbot-handoff' ) ) : __( 'Gateway error.', 'wp-chatbot-handoff' );
			return new WP_Error( 'wpch_gateway_response_error', $message, [ 'status' => $status ] );
		}

		$reply = isset( $data['reply'] ) ? trim( (string) $data['reply'] ) : '';

		if ( '' === $reply ) {
			return new WP_Error( 'wpch_gateway_empty_reply', __( 'Gateway returned an empty reply.', 'wp-chatbot-handoff' ) );
		}

		$stored = $this->conversation_manager->add_message(
			$conversation_uuid,
			[
				'sender'  => 'assistant',
				'message' => $reply,
				'payload' => [ 'provider' => 'weradmin_gateway' ],
			]
		);

		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		return $stored;
	}

	private function normalise_content( $content ) {
		$content = wp_strip_all_tags( (string) $content );
		$content = html_entity_decode( $content, ENT_QUOTES | ENT_HTML5 );

		return trim( $content );
	}
}
