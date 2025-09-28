<?php
/**
 * Provides persistence helpers for chatbot conversations.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_Conversation_Manager {
	const STATUS_OPEN   = 'open';
	const STATUS_PENDING = 'pending_handoff';
	const STATUS_CLOSED = 'closed';

	/**
	 * Create a new conversation record.
	 *
	 * @param array $args Data for the conversation.
	 * @return array|
	 */
	public function create_conversation( array $args = [] ) {
		global $wpdb;

		$defaults = [
			'visitor_name'  => '',
			'visitor_email' => '',
			'initial_meta'  => [],
		];
		$data = wp_parse_args( $args, $defaults );

		$uuid   = wp_generate_uuid4();
		$table  = $wpdb->prefix . 'wpch_conversations';
		$now    = current_time( 'mysql' );
		$insert = $wpdb->insert(
			$table,
			[
				'uuid'          => $uuid,
				'visitor_name'  => sanitize_text_field( $data['visitor_name'] ),
				'visitor_email' => sanitize_email( $data['visitor_email'] ),
				'status'        => self::STATUS_OPEN,
				'created_at'    => $now,
				'updated_at'    => $now,
				'metadata'      => wp_json_encode( $data['initial_meta'] ),
			],
			[
				'%s', '%s', '%s', '%s', '%s', '%s', '%s',
			]
		);

		if ( false === $insert ) {
			return new WP_Error( 'wpch_conversation_create_failed', __( 'Unable to create conversation.', 'wp-chatbot-handoff' ) );
		}

		$conversation_id = (int) $wpdb->insert_id;

		return [
			'id'   => $conversation_id,
			'uuid' => $uuid,
			'status' => self::STATUS_OPEN,
		];
	}

	/**
	 * Fetch a conversation row by UUID.
	 */
	public function get_conversation_by_uuid( string $uuid ) {
		global $wpdb;

		$table = $wpdb->prefix . 'wpch_conversations';

		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE uuid = %s", $uuid ), ARRAY_A );
	}

	/**
	 * Insert a message linked to a conversation.
	 */
	public function add_message( string $uuid, array $args ) {
		global $wpdb;

		$conversation = $this->get_conversation_by_uuid( $uuid );

		if ( empty( $conversation ) ) {
			return new WP_Error( 'wpch_conversation_not_found', __( 'Conversation not found.', 'wp-chatbot-handoff' ) );
		}

		$defaults = [
			'sender'  => 'visitor',
			'message' => '',
			'payload' => [],
		];

		$data       = wp_parse_args( $args, $defaults );
		$table      = $wpdb->prefix . 'wpch_messages';
		$message_count = (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT COUNT(*) FROM {$table} WHERE conversation_id = %d",
				(int) $conversation['id']
			)
		);
		$created_at     = current_time( 'mysql' );
		$insert     = $wpdb->insert(
			$table,
			[
				'conversation_id' => (int) $conversation['id'],
				'sender'          => sanitize_text_field( $data['sender'] ),
				'message'         => wp_kses_post( $data['message'] ),
				'payload'         => wp_json_encode( $data['payload'] ),
				'created_at'      => $created_at,
			],
			[
				'%d', '%s', '%s', '%s', '%s',
			]
			);

		if ( false === $insert ) {
			return new WP_Error( 'wpch_message_create_failed', __( 'Unable to store message.', 'wp-chatbot-handoff' ) );
		}

		$this->touch_conversation( (int) $conversation['id'] );

		$message_record = [
			'id'         => (int) $wpdb->insert_id,
			'status'     => 'stored',
			'sender'     => sanitize_text_field( $data['sender'] ),
			'message'    => wp_kses_post( $data['message'] ),
			'created_at' => $created_at,
			'payload'    => $data['payload'],
		];

		if ( isset( $conversation['metadata'] ) && is_string( $conversation['metadata'] ) ) {
			$decoded = json_decode( $conversation['metadata'], true );
			$conversation['metadata'] = is_array( $decoded ) ? $decoded : [];
		}

		do_action( 'wpch_conversation_message_stored', $conversation, $message_record, 0 === $message_count );

		return $message_record;
	}

	/**
	 * Update the updated_at timestamp for a conversation.
	 */
	private function touch_conversation( int $conversation_id ) {
		global $wpdb;

		$table = $wpdb->prefix . 'wpch_conversations';

		$wpdb->update(
			$table,
			[
				'updated_at' => current_time( 'mysql' ),
			],
			[ 'id' => $conversation_id ],
			[ '%s' ],
			[ '%d' ]
		);
	}

	/**
	 * Return recent conversations for admin console.
	 */
	public function get_conversations( array $args = [] ) {
		global $wpdb;

		$defaults = [
			'limit' => 20,
		];

		$args  = wp_parse_args( $args, $defaults );
		$limit = absint( $args['limit'] );
		$limit = max( 1, min( 100, $limit ) );

		$table = $wpdb->prefix . 'wpch_conversations';

		return $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, uuid, visitor_name, visitor_email, status, assigned_user, created_at, updated_at
				FROM {$table}
				ORDER BY updated_at DESC
				LIMIT %d",
				$limit
			),
			ARRAY_A
		);
	}

	/**
	 * Fetch messages for a conversation.
	 */
	public function get_messages( string $uuid ) {
		global $wpdb;

		$conversation = $this->get_conversation_by_uuid( $uuid );

		if ( empty( $conversation ) ) {
			return new WP_Error( 'wpch_conversation_not_found', __( 'Conversation not found.', 'wp-chatbot-handoff' ) );
		}

		$table = $wpdb->prefix . 'wpch_messages';

		$messages = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT id, sender, message, payload, created_at
				FROM {$table}
				WHERE conversation_id = %d
				ORDER BY id ASC",
				(int) $conversation['id']
			),
			ARRAY_A
		);

		if ( isset( $conversation['metadata'] ) ) {
			$decoded = json_decode( (string) $conversation['metadata'], true );
			$conversation['metadata'] = is_array( $decoded ) ? $decoded : [];
		}

		return [
			'conversation' => $conversation,
			'messages'     => array_map(
				static function ( $row ) {
					$row['payload'] = $row['payload'] ? json_decode( $row['payload'], true ) : [];
					return $row;
				},
				$messages
			),
		];
	}

	/**
	 * Fetch the latest messages for AI context.
	 */
	public function get_messages_for_ai( string $uuid, int $limit = 12 ) {
		global $wpdb;

		$conversation = $this->get_conversation_by_uuid( $uuid );

		if ( empty( $conversation ) ) {
			return new WP_Error( 'wpch_conversation_not_found', __( 'Conversation not found.', 'wp-chatbot-handoff' ) );
		}

		$table = $wpdb->prefix . 'wpch_messages';
		$limit = max( 1, min( 50, absint( $limit ) ) );

		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT sender, message
				FROM {$table}
				WHERE conversation_id = %d
				ORDER BY id DESC
				LIMIT %d",
				(int) $conversation['id'],
				$limit
			),
			ARRAY_A
		);

		return array_reverse( $rows );
	}
}
