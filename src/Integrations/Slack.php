<?php

namespace Plover\Form\Integrations;

use Plover\Form\Flows\Queue\Queue;
use Plover\Form\Nest\Nest;
use Plover\Form\Nest\Router\Auth;
use Plover\Form\Nest\Router\Exception\EndpointExistedException;
use Plover\Form\Nest\Router\Router;
use Plover\Form\Utils\Crypto;
use Plover\Form\Utils\Sanitizer;

/**
 * Slack integration
 *
 * @since 1.0.0
 */
class Slack extends AbstractIntegration {

	const NAME = 'slack';
	const SETTING_GROUP = 'slack_integration';
	private const STATE_PREFIX = 'plover_form_slack_oauth_state_';
	private const SLACK_SCOPE = 'chat:write,chat:write.public,channels:read,groups:read';
	private const CHANNELS_CACHE_KEY = 'plover_form_slack_channels_cache';

	/**
	 * Register integration settings
	 *
	 * @param Queue $queue
	 *
	 * @return void
	 * @throws EndpointExistedException
	 */
	public function register( Queue $queue ) {
		$this->settings->add_group( self::SETTING_GROUP, array(
			'fields' => array(
				'client_id'     => array(
					'default'  => '',
					'sanitize' => 'sanitize_text_field',
				),
				'client_secret' => array(
					'default'   => '',
					'sanitize'  => array( Sanitizer::class, 'sanitize_secret' ),
					'transform' => array( Sanitizer::class, 'secret_transformer' ),
				),
				'access_token'  => array(
					'default'   => '',
					'sanitize'  => array( Sanitizer::class, 'sanitize_secret' ),
					'transform' => array( Sanitizer::class, 'secret_transformer' ),
				),
			)
		) );

		$queue->register( 'send-slack-message', [ $this, 'send' ] );

		add_action( 'rest_api_init', fn() => $this->register_reset_api() );
	}

	/**
	 * Register slack REST API
	 *
	 * @return void
	 * @throws EndpointExistedException
	 */
	private function register_reset_api() {
		$router = new Router( 'plover-form/v1' );
		$router->read( '/integrations/slack/status', fn( $request ) => $this->get_status( $request ) )
		       ->use( [ Auth::class, 'can_manage_options' ] );
		$router->create( '/integrations/slack/authorize', fn( $request ) => $this->create_authorize_url( $request ) )
		       ->use( [ Auth::class, 'can_manage_options' ] );
		$router->read( '/integrations/slack/callback', fn( $request ) => $this->handle_callback( $request ) );
		$router->create( '/integrations/slack/revoke', fn( $request ) => $this->revoke_auth( $request ) )
		       ->use( [ Auth::class, 'can_manage_options' ] );
		$router->read( '/integrations/slack/channels', fn( $request ) => $this->get_channels( $request ) )
		       ->use( [ Auth::class, 'can_manage_options' ] );
		$router->create( '/integrations/slack/send', fn( $request ) => $this->send_test( $request ), [
			'channel' => [
				'type'     => 'string',
				'required' => false,
			],
		] )->use( [ Auth::class, 'can_manage_options' ] );
		$router->register();
	}

	public function send( array $message ) {
		$message = wp_parse_args( $message, array(
			'method'  => 'oauth',
			'text'    => '',
			'format'  => 'html',
			'blocks'  => array(),
			'channel' => '',
			'webhook' => '',
		) );

		if ( $message['format'] === 'html' ) {
			$converter = new \Plover\Form\Utils\HtmlToMrkdwn();
			$converted = $converter->convert( $message['text'] );

			$text   = $converted['text'] !== '' ? $converted['text'] : __( 'New message from Plover Form', 'plover-form' );
			$blocks = [];

			if ( $converted['text'] !== '' ) {
				$blocks[] = [
					'type' => 'section',
					'text' => [
						'type' => 'mrkdwn',
						'text' => $converted['text'],
					],
				];
			}

			if ( ! empty( $converted['image'] ) ) {
				$blocks[] = [
					'type'      => 'image',
					'image_url' => $converted['image'],
					'alt_text'  => ''
				];
			}

			$message['text']   = $text;
			$message['blocks'] = array_merge( $message['blocks'], $blocks );
		}

		if ( $message['method'] === 'oauth' ) {
			$token = $this->settings->get( self::SETTING_GROUP, 'access_token' );

			return $this->post_chat_message( $token, $message['channel'], $message['text'], $message['blocks'] );
		}

		return $this->post_webhook_message( $message['webhook'], $message['text'], $message['blocks'] );
	}

	/**
	 * Check if we're connected to the Slack app
	 *
	 * @return bool
	 */
	public function is_connected() {
		$access_token = $this->settings->get( self::SETTING_GROUP, 'access_token' );

		return ! empty( $access_token );
	}

	/**
	 * Get slack channels
	 *
	 * @param $force set true to refresh channels cache
	 *
	 * @return array
	 */
	public function channels( $force = false ) {
		if ( ! $force ) {
			$cached = get_transient( self::CHANNELS_CACHE_KEY );
			if ( is_array( $cached ) ) {
				return $cached;
			}
		}

		delete_transient( self::CHANNELS_CACHE_KEY );

		$fetched = $this->fetch_channels();
		if ( ! empty( $fetched['ok'] ) && ! empty( $fetched['channels'] ) ) {
			set_transient( self::CHANNELS_CACHE_KEY, $fetched['channels'], 1 * HOUR_IN_SECONDS );

			return $fetched['channels'];
		}

		return [];
	}

	/**
	 * Post a chat message
	 *
	 * @param string $token
	 * @param string $channel_id
	 * @param string $text
	 * @param array $blocks
	 *
	 * @return bool|\WP_Error
	 */
	private function post_chat_message( string $token, string $channel_id, string $text, array $blocks = [] ) {
		if ( empty( $token ) ) {
			return new \WP_Error( 'not_connected', __( 'Slack is not yet connected.', 'plover-form' ) );
		}

		$channel_id = sanitize_text_field( $channel_id );

		if ( empty( $channel_id ) ) {
			return new \WP_Error( 'invalid_channel', __( 'Please select a channel first.', 'plover-form' ) );
		}

		$payload = [
			'channel' => $channel_id,
			'text'    => $text,
		];

		if ( ! empty( $blocks ) ) {
			$payload['blocks'] = $blocks;
		}

		$res = wp_remote_post(
			'https://slack.com/api/chat.postMessage',
			[
				'timeout' => 10,
				'headers' => [
					'Authorization' => 'Bearer ' . $token,
					'Content-Type'  => 'application/json; charset=utf-8',
				],
				'body'    => wp_json_encode( $payload ),
			]
		);

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$decoded = json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $decoded ) ) {
			if ( empty( $decoded['ok'] ) ) {
				$reason = empty( $decoded['errors'] ) ? ( (string) ( $decoded['error'] ?? 'unknown_error' ) ) : $decoded['errors'][0];

				return new \WP_Error( 'api_error', $reason );
			}

			return true;
		}

		return new \WP_Error( 'invalid_json', __( 'Invalid response.', 'plover-form' ) );
	}

	/**
	 * Post a message using Incoming Webhook
	 *
	 * @param string $webhook_url
	 * @param string $text
	 * @param array $blocks
	 *
	 * @return bool|\WP_Error
	 */
	private function post_webhook_message( string $webhook_url, string $text, array $blocks = [] ) {
		$webhook_url = $this->sanitize_slack_webhook_url( $webhook_url );
		if ( empty( $webhook_url ) ) {
			return new \WP_Error( 'invalid_webhook_url', __( 'Please enter a valid webhook URL.', 'plover-form' ) );
		}

		$payload = [
			'text' => $text,
		];

		if ( ! empty( $blocks ) ) {
			$payload['blocks'] = $blocks;
		}

		$res = wp_remote_post( $webhook_url, [
			'timeout'     => 15,
			'headers'     => [
				'Content-Type' => 'application/json; charset=utf-8',
			],
			'body'        => wp_json_encode( $payload ),
			'data_format' => 'body',
		] );

		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$code = (int) wp_remote_retrieve_response_code( $res );
		$body = trim( (string) wp_remote_retrieve_body( $res ) );

		if ( $code >= 200 && $code < 300 && 'ok' === strtolower( $body ) ) {
			return true;
		}

		return new \WP_Error( $code, '' !== $body ? $body : 'http_' . $code );
	}

	/**
	 * Verify Whether the Slack Incoming Webhook URL Is Valid
	 *
	 * @param $value
	 *
	 * @return string
	 */
	private function sanitize_slack_webhook_url( $value ) {
		if ( Crypto::is_encrypted( $value ) ) {
			$value = Crypto::decrypt( $value );
		}

		$url = esc_url_raw( trim( $value ), [ 'https' ] );
		if ( '' === $url ) {
			return '';
		}

		$parts = wp_parse_url( $url );
		$host  = strtolower( (string) ( $parts['host'] ?? '' ) );
		$path  = (string) ( $parts['path'] ?? '' );

		if ( 'hooks.slack.com' !== $host || 0 !== strpos( $path, '/services/' ) ) {
			return '';
		}

		return $url;
	}

	/**
	 * @return array
	 */
	private function fetch_channels(): array {
		$token = $this->settings->get( self::SETTING_GROUP, 'access_token' );
		if ( '' === $token ) {
			return [ 'ok' => false, 'error' => 'missing_access_token' ];
		}

		$channels = [];
		$cursor   = '';

		do {
			$query = [
				'types'            => 'public_channel,private_channel',
				'exclude_archived' => 'true',
				'limit'            => 200,
			];
			if ( '' !== $cursor ) {
				$query['cursor'] = $cursor;
			}

			$res = wp_remote_get(
				add_query_arg( $query, 'https://slack.com/api/conversations.list' ),
				[
					'timeout' => 15,
					'headers' => [ 'Authorization' => 'Bearer ' . $token ],
				]
			);

			if ( is_wp_error( $res ) ) {
				return [ 'ok' => false, 'error' => $res->get_error_message() ];
			}

			$body = json_decode( wp_remote_retrieve_body( $res ), true );
			if ( ! is_array( $body ) || empty( $body['ok'] ) ) {
				return [ 'ok' => false, 'error' => (string) ( $body['error'] ?? 'invalid_response' ) ];
			}

			foreach ( (array) ( $body['channels'] ?? [] ) as $ch ) {
				if ( ! is_array( $ch ) || empty( $ch['id'] ) ) {
					continue;
				}
				$channels[] = [
					'id'         => esc_html( (string) $ch['id'] ),
					'name'       => esc_html( (string) ( $ch['name'] ?? $ch['id'] ) ),
					'is_private' => ! empty( $ch['is_private'] ),
					'is_member'  => ! empty( $ch['is_member'] ),
				];
			}

			$cursor = (string) ( $body['response_metadata']['next_cursor'] ?? '' );
		} while ( '' !== $cursor );

		usort(
			$channels,
			static function ( array $a, array $b ): int {
				return strcmp( (string) $a['name'], (string) $b['name'] );
			}
		);

		return [ 'ok' => true, 'channels' => $channels ];
	}

	/**
	 * Get slack oauth callback url
	 *
	 * @return string
	 */
	private function get_callback_url() {
		return rest_url( 'plover-form/v1/integrations/slack/callback' );
	}

	/**
	 * Get settings page url
	 *
	 * @param $query
	 *
	 * @return string|null
	 */
	private function get_settings_url( $query = array() ) {
		$base = admin_url( 'admin.php?page=plover-form-integrations#/integrations/slack' );

		return empty( $query ) ? $base : add_query_arg( $query, $base );
	}

	/**
	 * Get slack OAuth status
	 *
	 * @param $request
	 *
	 * @return \WP_REST_Response
	 */
	private function get_status( $request ) {
		$refresh = rest_sanitize_boolean( $request->get_param( 'refresh' ) );

		return rest_ensure_response( [
			'connected'    => $this->is_connected(),
			'callback_url' => $this->get_callback_url(),
			'channels'     => $this->channels( $refresh ),
		] );
	}

	/**
	 * Handle create slack authorize url request
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response
	 */
	private function create_authorize_url( \WP_REST_Request $request ) {
		$client_id = $this->settings->get( self::SETTING_GROUP, 'client_id' );
		if ( empty( $client_id ) ) {
			return rest_ensure_response( new \WP_Error( 400, __( 'Please provide your Slack Client ID.', 'plover-form' ) ) );
		}

		$client_secret = $this->settings->get( self::SETTING_GROUP, 'client_secret' );
		if ( empty( $client_secret ) ) {
			return rest_ensure_response( new \WP_Error( 400, __( 'Please provide your Slack Client Secret.', 'plover-form' ) ) );
		}

		$state   = wp_generate_password( 40, false );
		$user_id = get_current_user_id();

		set_transient( self::STATE_PREFIX . $state, [
			'user_id' => $user_id,
			'time'    => time()
		], 10 * MINUTE_IN_SECONDS );

		$authorize_url = add_query_arg(
			[
				'client_id'    => $client_id,
				'scope'        => self::SLACK_SCOPE,
				'redirect_uri' => $this->get_callback_url(),
				'state'        => $state,
			],
			'https://slack.com/oauth/v2/authorize'
		);

		return rest_ensure_response( [
			'authorize_url' => $authorize_url
		] );
	}

	/**
	 * Handle slack authorize callback
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return void
	 */
	private function handle_callback( \WP_REST_Request $request ) {
		$state = sanitize_text_field( (string) $request->get_param( 'state' ) );
		$error = sanitize_text_field( (string) $request->get_param( 'error' ) );
		$code  = sanitize_text_field( (string) $request->get_param( 'code' ) );

		if ( '' === $state ) {
			$this->rest_redirect( $this->get_settings_url( [
				'slack_auth'  => 'error',
				'slack_error' => 'missing_state',
			] ) );
		}

		$transient_key = self::STATE_PREFIX . $state;
		$state_data    = get_transient( $transient_key );
		delete_transient( $transient_key );

		if ( ! is_array( $state_data ) || empty( $state_data['user_id'] ) ) {
			$this->rest_redirect( $this->get_settings_url( [
				'slack_auth'  => 'error',
				'slack_error' => 'invalid_or_expired_state',
			] ) );
		}

		$current_user = get_current_user_id();
		if ( $current_user > 0 && (int) $state_data['user_id'] !== $current_user ) {
			$this->rest_redirect( $this->get_settings_url( [
				'slack_auth'  => 'error',
				'slack_error' => 'state_user_mismatch',
			] ) );
		}

		if ( '' !== $error ) {
			$this->rest_redirect( $this->get_settings_url( [
				'slack_auth'  => 'error',
				'slack_error' => $error,
			] ) );
		}

		if ( '' === $code ) {
			$this->rest_redirect( $this->get_settings_url( [
				'slack_auth'  => 'error',
				'slack_error' => 'missing_code',
			] ) );
		}

		$client_id     = $this->settings->get( self::SETTING_GROUP, 'client_id' );
		$client_secret = $this->settings->get( self::SETTING_GROUP, 'client_secret' );

		$response = wp_remote_post(
			'https://slack.com/api/oauth.v2.access',
			[
				'timeout' => 15,
				'body'    => [
					'client_id'     => $client_id,
					'client_secret' => $client_secret,
					'code'          => $code,
					'redirect_uri'  => $this->get_callback_url(),
				],
			]
		);

		if ( is_wp_error( $response ) ) {
			$this->rest_redirect( $this->get_settings_url( [
				'slack_auth'  => 'error',
				'slack_error' => $response->get_error_code(),
			] ) );
		}

		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || empty( $body['ok'] ) || empty( $body['access_token'] ) ) {
			$err = (string) ( $body['error'] ?? 'oauth_exchange_failed' );
			$this->rest_redirect( $this->get_settings_url( [
				'slack_auth'  => 'error',
				'slack_error' => esc_html( $err ),
			] ) );
		}

		$access_token = sanitize_text_field( (string) $body['access_token'] );
		$this->settings->update( self::SETTING_GROUP, 'access_token', $access_token );

		$this->channels( true );

		$this->rest_redirect( $this->get_settings_url( [
			'slack_auth' => 'success',
		] ) );
	}

	/**
	 * Revoke slack authorization
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response
	 */
	private function revoke_auth( \WP_REST_Request $request ) {
		$access_token = $this->settings->get( self::SETTING_GROUP, 'access_token' );
		$warning      = '';

		if ( ! empty( $access_token ) ) {
			$res = wp_remote_post(
				'https://slack.com/api/auth.revoke',
				[
					'timeout' => 10,
					'headers' => [
						'Authorization' => 'Bearer ' . $access_token,
					],
				]
			);

			// Even if the token has expired, resulting in a “token_revoked” or “invalid_auth” response,
			// the local state should still be cleared.
			if ( ! is_wp_error( $res ) ) {
				$body = json_decode( wp_remote_retrieve_body( $res ), true );
				if ( is_array( $body ) && empty( $body['ok'] ) && 'token_revoked' !== ( $body['error'] ?? '' ) && 'invalid_auth' !== ( $body['error'] ?? '' ) ) {
					$warning = (string) ( $body['error'] ?? 'unknown_error' );
				}
			} else {
				$warning = $res->get_error_message();
			}
		}

		$this->settings->update( self::SETTING_GROUP, 'access_token', '' );

		delete_transient( self::CHANNELS_CACHE_KEY );

		return new \WP_REST_Response( [
			'revoked'   => true,
			'connected' => false,
			'channels'  => [],
			'warning'   => $warning,
		], 200 );
	}

	/**
	 * Get channels with REST Api
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_Error|\WP_HTTP_Response|\WP_REST_Response
	 */
	private function get_channels( \WP_REST_Request $request ) {
		$force = rest_sanitize_boolean( $request->get_param( 'force' ) );
		if ( $force ) {
			delete_transient( self::CHANNELS_CACHE_KEY );
			$fetched = $this->fetch_channels();
			if ( empty( $fetched['ok'] ) ) {
				return new \WP_REST_Response(
					[
						'code'    => 'fetch_channels_failed',
						'message' => (string) ( $fetched['error'] ?? 'unknown_error' ),
					],
					400
				);
			}
		}

		return rest_ensure_response( [
			'channels' => $this->channels(),
		] );
	}

	/**
	 * Send test Slack message
	 *
	 * @param \WP_REST_Request $request
	 *
	 * @return \WP_REST_Response
	 */
	private function send_test( \WP_REST_Request $request ) {
		$params     = $request->get_json_params();
		$channel_id = sanitize_text_field( (string) ( $params['channel'] ?? $request->get_param( 'channel' ) ?? get_option( self::OPT_CHANNEL_ID, '' ) ) );

		if ( '' === $channel_id ) {
			return new \WP_REST_Response(
				[
					'code'    => 'missing_channel',
					'message' => __( 'Please select a channel first.', 'plover-form' ),
				],
				400
			);
		}

		$token = $this->settings->get( self::SETTING_GROUP, 'access_token' );
		$res   = $this->post_chat_message( $token, $channel_id, __( 'Slack test notifications from Plover Form plugin.', 'plover-form' ) );

		if ( is_wp_error( $res ) ) {
			return new \WP_REST_Response( [
				'code'    => $res->get_error_code(),
				'message' => $res->get_error_message(),
			], 400 );
		}

		return new \WP_REST_Response( [
			'sent'       => true,
			'channel_id' => $channel_id,
		], 200 );
	}

	/**
	 * Create redirect response
	 *
	 * @param $url
	 *
	 * @return void
	 */
	private function rest_redirect( $url ) {
		wp_safe_redirect( esc_url_raw( $url ), 302 );
		exit;
	}
}
