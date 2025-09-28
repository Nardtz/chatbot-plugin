<?php
/**
 * Sends mobile push notifications for new visitor messages.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Notifier {
	private $settings;
	private $registry;

	const EXPO_PUSH_URL = 'https://exp.host/--/api/v2/push/send';
	const CHUNK_SIZE    = 90; // Expo recommends batches under 100 tokens.

	public function __construct( WPCH_Settings $settings, WPCH_Device_Registry $registry ) {
		$this->settings = $settings;
		$this->registry = $registry;

		add_action( 'wpch_conversation_message_stored', [ $this, 'maybe_notify_new_message' ], 10, 3 );
	}

	/**
	 * Dispatch notifications when a visitor message comes in.
	 */
	public function maybe_notify_new_message( array $conversation, array $message, bool $was_new_conversation = false ) : void {
		$sender = strtolower( $message['sender'] ?? '' );

		if ( 'visitor' !== $sender ) {
			return;
		}

		$tokens = $this->registry->list_tokens();

		if ( empty( $tokens ) ) {
			return;
		}

		$conversation_uuid = $conversation['uuid'] ?? '';
		$visitor_name      = $conversation['visitor_name'] ?? '';
		$display_name      = $visitor_name ? $visitor_name : __( 'Website visitor', 'wp-chatbot-handoff' );
		$body_text         = wp_strip_all_tags( (string) $message['message'] );
		$body_text         = function_exists( 'mb_substr' ) ? mb_substr( $body_text, 0, 140 ) : substr( $body_text, 0, 140 );

		$title = sprintf(
			/* translators: %s: visitor name */
			__( 'New chat from %s', 'wp-chatbot-handoff' ),
			$display_name
		);

		$payload = [
			'conversationUuid'   => $conversation_uuid,
			'wasNewConversation' => $was_new_conversation,
		];

		$batched = array_chunk( $tokens, self::CHUNK_SIZE );

		foreach ( $batched as $batch ) {
			$messages = [];

			foreach ( $batch as $token_info ) {
				$messages[] = [
					'to'    => $token_info['token'],
					'sound' => 'default',
					'title' => $title,
					'body'  => $body_text,
					'data'  => $payload,
				];
			}

			$response = wp_remote_post(
				self::EXPO_PUSH_URL,
				[
					'headers' => [
						'Content-Type' => 'application/json',
					],
					'body'    => wp_json_encode( $messages ),
					'timeout' => 10,
				]
			);

			if ( is_wp_error( $response ) ) {
				error_log( 'WPCH notifier error: ' . $response->get_error_message() );
				continue;
			}

			$status = (int) wp_remote_retrieve_response_code( $response );

			if ( $status < 200 || $status >= 300 ) {
				error_log( 'WPCH notifier HTTP error: ' . $status . ' ' . wp_remote_retrieve_body( $response ) );
				continue;
			}

			foreach ( $batch as $token_info ) {
				$this->registry->touch_token( $token_info['token'] );
			}
		}
	}
}
