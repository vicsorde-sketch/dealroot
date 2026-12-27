<?php
/**
 * MCP server for AI assistants.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * A Model Context Protocol endpoint, so Claude, ChatGPT and other assistants can answer
 * questions about the leads and channels of the site, with no further plugin.
 *
 * It speaks JSON-RPC over HTTP POST, the "streamable HTTP" transport without streaming, and
 * offers Dealroot's abilities as tools. The assistant connects with OAuth (see Oauth) or signs in
 * with an application password of a WordPress user, and sees and does what that user may on the
 * Dealroot screens.
 */
class Mcp {

	const ROUTE = '/mcp';

	const VERSIONS = array( '2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05' );

	/**
	 * Hooks.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Address of the endpoint.
	 *
	 * @return string
	 */
	public static function url() {
		return rest_url( Rest_Api::NAMESPACE_V1 . self::ROUTE );
	}

	/**
	 * Whether the endpoint can work: the Abilities API is there.
	 *
	 * @return bool
	 */
	public static function available() {
		return function_exists( 'wp_get_abilities' );
	}

	/**
	 * Route.
	 */
	public function routes() {
		register_rest_route(
			Rest_Api::NAMESPACE_V1,
			self::ROUTE,
			array(
				array(
					'methods'             => 'POST',
					'callback'            => array( $this, 'handle' ),
					'permission_callback' => array( $this, 'allowed' ),
				),
				array(
					// No stream of messages from the server: the client then uses POST only.
					'methods'             => 'GET',
					'callback'            => static function () {
						return new \WP_REST_Response( null, 405, array( 'Allow' => 'POST' ) );
					},
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Only signed-in users who may see the leads, e.g. with an application password.
	 *
	 * @return true|\WP_Error
	 */
	public function allowed() {
		if ( ! self::available() ) {
			return new \WP_Error( 'dealroot_mcp_unavailable', __( 'This WordPress version has no Abilities API.', 'dealroot' ), array( 'status' => 501 ) );
		}

		if ( ! is_user_logged_in() ) {
			return new \WP_Error( 'rest_not_logged_in', __( 'Connect with OAuth or sign in with an application password.', 'dealroot' ), array( 'status' => 401 ) );
		}

		return current_user_can( Admin\Admin::capability() ) ? true : new \WP_Error( 'rest_forbidden', __( 'This user may not see the leads.', 'dealroot' ), array( 'status' => 403 ) );
	}

	/**
	 * One JSON-RPC message, or a batch of them.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function handle( $request ) {
		$message = json_decode( (string) $request->get_body(), true );

		if ( ! is_array( $message ) ) {
			return new \WP_REST_Response( self::error( null, -32700, 'Parse error' ), 400 );
		}

		$batch   = $message && self::is_list( $message );
		$answers = array();

		foreach ( $batch ? $message : array( $message ) as $item ) {
			$answer = is_array( $item ) ? $this->answer( $item ) : self::error( null, -32600, 'Invalid request' );

			if ( null !== $answer ) {
				$answers[] = $answer;
			}
		}

		// Notifications and responses of the client get no answer.
		if ( ! $answers ) {
			return new \WP_REST_Response( null, 202 );
		}

		return new \WP_REST_Response( $batch ? $answers : $answers[0], 200 );
	}

	/**
	 * Answer to one message.
	 *
	 * @param array $message JSON-RPC message.
	 * @return array|null Null for a notification.
	 */
	private function answer( array $message ) {
		$id     = $message['id'] ?? null;
		$method = (string) ( $message['method'] ?? '' );
		$params = isset( $message['params'] ) && is_array( $message['params'] ) ? $message['params'] : array();

		if ( ! array_key_exists( 'id', $message ) || '' === $method ) {
			return null;
		}

		switch ( $method ) {
			case 'initialize':
				return self::result( $id, $this->initialize( $params ) );
			case 'ping':
				return self::result( $id, new \stdClass() );
			case 'tools/list':
				return self::result( $id, array( 'tools' => $this->tools() ) );
			case 'tools/call':
				return $this->call( $id, $params );
			case 'resources/list':
				return self::result( $id, array( 'resources' => array() ) );
			case 'prompts/list':
				return self::result( $id, array( 'prompts' => array() ) );
		}

		return self::error( $id, -32601, 'Method not found' );
	}

	/**
	 * Handshake.
	 *
	 * @param array $params Parameters.
	 * @return array
	 */
	private function initialize( array $params ) {
		$asked = (string) ( $params['protocolVersion'] ?? '' );

		return array(
			'protocolVersion' => in_array( $asked, self::VERSIONS, true ) ? $asked : self::VERSIONS[0],
			'capabilities'    => array(
				'tools' => array( 'listChanged' => false ),
			),
			'serverInfo'      => array(
				'name'    => 'dealroot',
				'title'   => 'Dealroot',
				'version' => DEALROOT_VERSION,
			),
			'instructions'    => sprintf(
				'Leads of the website %1$s: enquiries from its forms, where each visitor came from (ads, search, social, other websites) and whether they became customers. Money is in %2$s. Use dealroot-get-report for questions about channels and campaigns, dealroot-list-leads and dealroot-get-lead for single enquiries.',
				home_url(),
				(string) Settings::get( 'currency' )
			),
		);
	}

	/**
	 * Dealroot's abilities the user may use, as tools.
	 *
	 * @return array
	 */
	private function tools() {
		$tools = array();

		foreach ( self::abilities() as $ability ) {
			$schema      = $ability->get_input_schema();
			$annotations = (array) $ability->get_meta_item( 'annotations', array() );
			$tool        = array(
				'name'        => self::tool_name( $ability->get_name() ),
				'title'       => $ability->get_label(),
				'description' => $ability->get_description(),
				'inputSchema' => $schema ? $schema : array(
					'type'       => 'object',
					'properties' => new \stdClass(),
				),
				'annotations' => array(
					'title'           => $ability->get_label(),
					'readOnlyHint'    => ! empty( $annotations['readonly'] ),
					'destructiveHint' => ! empty( $annotations['destructive'] ),
					'idempotentHint'  => ! empty( $annotations['idempotent'] ),
					'openWorldHint'   => false,
				),
			);

			if ( isset( $tool['inputSchema']['properties'] ) && array() === $tool['inputSchema']['properties'] ) {
				$tool['inputSchema']['properties'] = new \stdClass();
			}

			$tools[] = $tool;
		}

		return $tools;
	}

	/**
	 * Runs a tool.
	 *
	 * @param mixed $id     Message ID.
	 * @param array $params Parameters.
	 * @return array
	 */
	private function call( $id, array $params ) {
		$name    = (string) ( $params['name'] ?? '' );
		$ability = null;

		foreach ( self::abilities() as $candidate ) {
			if ( self::tool_name( $candidate->get_name() ) === $name ) {
				$ability = $candidate;
				break;
			}
		}

		if ( ! $ability ) {
			return self::error( $id, -32602, 'Unknown tool: ' . $name );
		}

		$input  = isset( $params['arguments'] ) && is_array( $params['arguments'] ) ? $params['arguments'] : array();
		$output = $ability->execute( $ability->get_input_schema() ? $input : null );

		// A failed tool is a result the assistant can read and correct, not a protocol error.
		if ( is_wp_error( $output ) ) {
			return self::result(
				$id,
				array(
					'content' => array(
						array(
							'type' => 'text',
							'text' => $output->get_error_message(),
						),
					),
					'isError' => true,
				)
			);
		}

		$result = array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => (string) wp_json_encode( $output, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
				),
			),
		);

		if ( is_array( $output ) && $output && ! self::is_list( $output ) ) {
			$result['structuredContent'] = $output;
		}

		return self::result( $id, $result );
	}

	/**
	 * Dealroot's abilities the current user may use.
	 *
	 * @return \WP_Ability[]
	 */
	private static function abilities() {
		return array_filter(
			wp_get_abilities( array( 'namespace' => 'dealroot' ) ),
			static function ( $ability ) {
				return true === $ability->check_permissions( null );
			}
		);
	}

	/**
	 * Whether an array is a list, as JSON-RPC batches and JSON arrays are.
	 *
	 * @param array $items Array.
	 * @return bool
	 */
	private static function is_list( array $items ) {
		return array_keys( $items ) === range( 0, count( $items ) - 1 );
	}

	/**
	 * Tool name of an ability: letters, digits, dashes and underscores only.
	 *
	 * @param string $ability Ability name, e.g. dealroot/get-report.
	 * @return string
	 */
	private static function tool_name( $ability ) {
		return (string) preg_replace( '/[^A-Za-z0-9_-]/', '-', $ability );
	}

	/**
	 * JSON-RPC result.
	 *
	 * @param mixed $id     Message ID.
	 * @param mixed $result Result.
	 * @return array
	 */
	private static function result( $id, $result ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result,
		);
	}

	/**
	 * JSON-RPC error.
	 *
	 * @param mixed  $id      Message ID.
	 * @param int    $code    Code.
	 * @param string $message Message.
	 * @return array
	 */
	private static function error( $id, $code, $message ) {
		return array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => $code,
				'message' => $message,
			),
		);
	}
}
