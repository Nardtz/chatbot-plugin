<?php
/**
 * Registers REST API routes for the chatbot.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPCH_REST_Controller extends WP_REST_Controller {
	const REST_NAMESPACE = 'wpch/v1';

	/** @var WPCH_Conversation_Manager */
	private $conversation_manager;

	/** @var WPCH_AI_Service */
	private $ai_service;

	/** @var WPCH_Device_Registry */
	private $device_registry;

	public function __construct( WPCH_Conversation_Manager $conversation_manager, WPCH_AI_Service $ai_service, WPCH_Device_Registry $device_registry ) {
		$this->conversation_manager = $conversation_manager;
		$this->ai_service           = $ai_service;
		$this->device_registry      = $device_registry;
		add_action( 'rest_api_init', [ $this, 'register_routes' ] );
	}

	public function register_routes() {
		register_rest_route(
			self::REST_NAMESPACE,
			'/conversations',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => [ $this, 'ensure_manage_options' ],
					'args'                => [
						'limit' => [
							'sanitize_callback' => 'absint',
							'default'           => 20,
						],
					],
					'callback'            => [ $this, 'get_conversations' ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => '__return_true',
					'args'                => [
						'visitor_name'  => [ 'sanitize_callback' => 'sanitize_text_field', 'required' => false ],
						'visitor_email' => [ 'sanitize_callback' => 'sanitize_email', 'required' => false ],
					],
					'callback'            => [ $this, 'create_conversation' ],
				],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/conversations/(?P<uuid>[a-f0-9\-]+)/messages',
			[
				[
					'methods'             => WP_REST_Server::READABLE,
					'permission_callback' => '__return_true',
					'callback'            => [ $this, 'get_messages' ],
				],
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => '__return_true',
					'args'                => [
						'sender'  => [ 'sanitize_callback' => 'sanitize_text_field', 'required' => true ],
						'message' => [ 'sanitize_callback' => 'wp_kses_post', 'required' => true ],
					],
					'callback'            => [ $this, 'post_message' ],
				],
			]
		);

		register_rest_route(
			self::REST_NAMESPACE,
			'/devices',
			[
				[
					'methods'             => WP_REST_Server::CREATABLE,
					'permission_callback' => '__return_true',
					'args'                => [
						'token'    => [
							'required'          => true,
							'sanitize_callback' => [ $this, 'sanitize_device_token' ],
						],
						'platform' => [
							'sanitize_callback' => 'sanitize_text_field',
						],
						'label'    => [
							'sanitize_callback' => 'sanitize_text_field',
						],
					],
					'callback'            => [ $this, 'register_device' ],
				],
				[
					'methods'             => WP_REST_Server::DELETABLE,
					'permission_callback' => '__return_true',
					'args'                => [
						'token' => [
							'required'          => true,
							'sanitize_callback' => [ $this, 'sanitize_device_token' ],
						],
					],
					'callback'            => [ $this, 'unregister_device' ],
				],
			]
		);
	}

	public function create_conversation( WP_REST_Request $request ) {
		$result = $this->conversation_manager->create_conversation([
			'visitor_name'  => $request->get_param( 'visitor_name' ),
			'visitor_email' => $request->get_param( 'visitor_email' ),
			'initial_meta'  => [
				'ip'        => $request->get_header( 'X-Forwarded-For' ) ?: ( $_SERVER['REMOTE_ADDR'] ?? '' ),
				'user_agent' => $request->get_header( 'User-Agent' ),
			],
		]);

		if ( is_wp_error( $result ) ) {
			return $this->prepare_error_response( $result );
		}

		return rest_ensure_response([
			'conversation' => $result,
		]);
	}

	public function get_conversations( WP_REST_Request $request ) {
		$result = $this->conversation_manager->get_conversations([
			'limit' => $request->get_param( 'limit' ),
		]);

		return rest_ensure_response([
			'conversations' => $result,
		]);
	}

	public function post_message( WP_REST_Request $request ) {
		$sender = $request->get_param( 'sender' );

		if ( in_array( $sender, [ 'agent', 'admin', 'human' ], true ) && ! current_user_can( 'manage_options' ) ) {
			return new WP_REST_Response(
				[
					'code'    => 'wpch_forbidden',
					'message' => __( 'You are not allowed to post agent messages.', 'wp-chatbot-handoff' ),
				],
				403
			);
		}

		$result = $this->conversation_manager->add_message(
			$request['uuid'],
			[
				'sender'  => $sender,
				'message' => $request->get_param( 'message' ),
				'payload' => $request->get_param( 'payload' ) ?: [],
			]
		);

		if ( is_wp_error( $result ) ) {
			return $this->prepare_error_response( $result );
		}

		$assistant_reply = null;

		if ( 'visitor' === $sender ) {
			$assistant_reply = $this->ai_service->generate_reply( $request['uuid'] );
			if ( is_wp_error( $assistant_reply ) ) {
				error_log( 'WPCH AI error: ' . $assistant_reply->get_error_message() );
				$assistant_reply = null;
			}
		}

		$response = [
			'message' => __( 'Message stored.', 'wp-chatbot-handoff' ),
			'data'    => $result,
		];

		if ( $assistant_reply ) {
			$response['assistant'] = $assistant_reply;
		}

		return rest_ensure_response( $response );
	}

	public function get_messages( WP_REST_Request $request ) {
		$result = $this->conversation_manager->get_messages( $request['uuid'] );

		if ( is_wp_error( $result ) ) {
			return $this->prepare_error_response( $result );
		}

		return rest_ensure_response( $result );
	}

	public function register_device( WP_REST_Request $request ) {
		$token = $request->get_param( 'token' );

		if ( '' === $token ) {
			return $this->prepare_error_response( new WP_Error( 'wpch_invalid_token', __( 'A valid push token is required.', 'wp-chatbot-handoff' ) ) );
		}

		$result = $this->device_registry->register_token(
			$token,
			[
				'platform' => $request->get_param( 'platform' ),
				'label'    => $request->get_param( 'label' ),
			]
		);

		if ( is_wp_error( $result ) ) {
			return $this->prepare_error_response( $result );
		}

		return rest_ensure_response([
			'device' => $result,
		]);
	}

	public function unregister_device( WP_REST_Request $request ) {
		$token  = $request->get_param( 'token' );
		$result = $this->device_registry->remove_token( $token );

		if ( is_wp_error( $result ) ) {
			return $this->prepare_error_response( $result );
		}

		return rest_ensure_response([
			'removed' => true,
		]);
	}

	public function sanitize_device_token( $value ) {
		return trim( sanitize_text_field( (string) $value ) );
	}

	private function prepare_error_response( WP_Error $error ) {
		$status = $error->get_error_data( 'status' );
		$status = $status ? (int) $status : 400;

		return new WP_REST_Response(
			[
				'code'    => $error->get_error_code(),
				'message' => $error->get_error_message(),
			],
			$status
		);
	}

	public function ensure_manage_options() {
		return current_user_can( 'manage_options' );
	}
}
