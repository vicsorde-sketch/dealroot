<?php
/**
 * Sign-in for AI assistants with OAuth.
 *
 * @package Dealroot
 */

namespace Dealroot;

defined( 'ABSPATH' ) || exit;

/**
 * An OAuth 2.1 authorization server for the MCP endpoint, as the Model Context Protocol asks
 * for it, so claude.ai, ChatGPT and other assistants connect with an address alone: the user
 * signs in to WordPress, allows the assistant, and it gets a token for the MCP endpoint only.
 *
 * Assistants make themselves known with a client ID metadata document (an https address of
 * their own) or register themselves. Codes need PKCE with S256, access tokens live an hour,
 * refresh tokens change with each use. Only hashes of the tokens are stored.
 */
class Oauth {

	const SCOPE          = 'dealroot';
	const ACCESS_TTL     = HOUR_IN_SECONDS;
	const REFRESH_TTL    = 60 * DAY_IN_SECONDS;
	const CODE_TTL       = 10 * MINUTE_IN_SECONDS;
	const ACTION         = 'dealroot_authorize';
	const REVOKE_ACTION  = 'dealroot_oauth_disconnect';
	const MAX_CLIENTS    = 1000;
	const REGISTER_LIMIT = 20;

	/**
	 * Why a token sent with a request was refused, for the answer of the MCP endpoint.
	 *
	 * @var string
	 */
	private static $refused = '';

	/**
	 * Hooks.
	 */
	public function register() {
		if ( ! Mcp::available() ) {
			return;
		}

		add_action( 'rest_api_init', array( $this, 'routes' ) );
		add_action( 'parse_request', array( $this, 'well_known' ), 0 );
		add_filter( 'determine_current_user', array( $this, 'user_of_token' ), 30 );
		add_filter( 'rest_post_dispatch', array( $this, 'challenge' ), 10, 3 );
		add_filter( 'application_password_is_api_request', array( $this, 'not_for_application_passwords' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'authorize' ) );
		add_action( 'admin_post_nopriv_' . self::ACTION, array( $this, 'sign_in_first' ) );
		add_action( 'admin_post_' . self::REVOKE_ACTION, array( $this, 'disconnect' ) );
		add_action( 'deleted_user', array( __CLASS__, 'forget_user' ) );
		add_action( Installer::CLEANUP_HOOK, array( __CLASS__, 'clean_up' ) );
	}

	/**
	 * Table of the tokens.
	 *
	 * @return string
	 */
	public static function tokens_table() {
		global $wpdb;

		return $wpdb->prefix . 'dealroot_oauth_tokens';
	}

	/**
	 * Table of the assistants that registered themselves.
	 *
	 * @return string
	 */
	public static function clients_table() {
		global $wpdb;

		return $wpdb->prefix . 'dealroot_oauth_clients';
	}

	/**
	 * The authorization server: the REST namespace of Dealroot, so its metadata is also found
	 * below it, where WordPress answers in any folder.
	 *
	 * @return string
	 */
	public static function issuer() {
		$rest = untrailingslashit( rest_url( Rest_Api::NAMESPACE_V1 ) );

		// An issuer has no query, so with plain permalinks it is the site itself.
		return false === strpos( $rest, '?' ) ? $rest : untrailingslashit( home_url() );
	}

	/**
	 * Address of the metadata of the MCP endpoint as a protected resource.
	 *
	 * @return string
	 */
	public static function resource_metadata_url() {
		return rest_url( Rest_Api::NAMESPACE_V1 . '/oauth-protected-resource' );
	}

	/**
	 * Routes.
	 */
	public function routes() {
		$open = '__return_true';

		register_rest_route(
			Rest_Api::NAMESPACE_V1,
			'/oauth-protected-resource',
			array(
				'methods'             => 'GET',
				'callback'            => static function () {
					return self::json( self::resource_metadata() );
				},
				'permission_callback' => $open,
			)
		);

		foreach ( array( '/.well-known/oauth-authorization-server', '/.well-known/openid-configuration' ) as $route ) {
			register_rest_route(
				Rest_Api::NAMESPACE_V1,
				$route,
				array(
					'methods'             => 'GET',
					'callback'            => static function () {
						return self::json( self::server_metadata() );
					},
					'permission_callback' => $open,
				)
			);
		}

		register_rest_route(
			Rest_Api::NAMESPACE_V1,
			'/oauth/authorize',
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'to_consent' ),
				'permission_callback' => $open,
			)
		);

		register_rest_route(
			Rest_Api::NAMESPACE_V1,
			'/oauth/register',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'register_client' ),
				'permission_callback' => $open,
			)
		);

		register_rest_route(
			Rest_Api::NAMESPACE_V1,
			'/oauth/token',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'token' ),
				'permission_callback' => $open,
			)
		);

		register_rest_route(
			Rest_Api::NAMESPACE_V1,
			'/oauth/revoke',
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'revoke' ),
				'permission_callback' => $open,
			)
		);
	}

	/**
	 * Metadata of the MCP endpoint (RFC 9728).
	 *
	 * @return array
	 */
	public static function resource_metadata() {
		return array(
			'resource'                 => Mcp::url(),
			'authorization_servers'    => array( self::issuer() ),
			'scopes_supported'         => array( self::SCOPE ),
			'bearer_methods_supported' => array( 'header' ),
			/* translators: %s: name of the website */
			'resource_name'            => sprintf( __( 'Dealroot leads of %s', 'dealroot' ), wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) ),
			'resource_documentation'   => 'https://dealroot.net/docs/ai-assistants/',
		);
	}

	/**
	 * Metadata of the authorization server (RFC 8414).
	 *
	 * @return array
	 */
	public static function server_metadata() {
		return array(
			'issuer'                                => self::issuer(),
			'authorization_endpoint'                => rest_url( Rest_Api::NAMESPACE_V1 . '/oauth/authorize' ),
			'token_endpoint'                        => rest_url( Rest_Api::NAMESPACE_V1 . '/oauth/token' ),
			'registration_endpoint'                 => rest_url( Rest_Api::NAMESPACE_V1 . '/oauth/register' ),
			'revocation_endpoint'                   => rest_url( Rest_Api::NAMESPACE_V1 . '/oauth/revoke' ),
			'scopes_supported'                      => array( self::SCOPE ),
			'response_types_supported'              => array( 'code' ),
			'response_modes_supported'              => array( 'query' ),
			'grant_types_supported'                 => array( 'authorization_code', 'refresh_token' ),
			'code_challenge_methods_supported'      => array( 'S256' ),
			'token_endpoint_auth_methods_supported' => array( 'none', 'client_secret_post', 'client_secret_basic' ),
			'client_id_metadata_document_supported' => true,
			'authorization_response_iss_parameter_supported' => true,
			'service_documentation'                 => 'https://dealroot.net/docs/ai-assistants/',
		);
	}

	/**
	 * The authorization endpoint has an address without a query, as some assistants add their
	 * parameters with a question mark of their own. It passes them on to the screen where the
	 * user allows the assistant, which needs the sign-in of the admin area.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function to_consent( \WP_REST_Request $request ) {
		$params = array();

		foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'state', 'scope', 'code_challenge', 'code_challenge_method', 'resource' ) as $name ) {
			$value = $request->get_param( $name );

			if ( is_string( $value ) && '' !== $value ) {
				$params[ $name ] = rawurlencode( $value );
			}
		}

		$response = new \WP_REST_Response( null, 302 );
		$response->header( 'Location', add_query_arg( $params, self::authorize_url() ) );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * Where the user allows an assistant.
	 *
	 * @return string
	 */
	public static function authorize_url() {
		return admin_url( 'admin-post.php?action=' . self::ACTION );
	}

	/**
	 * The well-known addresses at the root of the site, for assistants that look there first:
	 * /.well-known/oauth-protected-resource, /.well-known/oauth-authorization-server and
	 * /.well-known/openid-configuration, each also with the path of the resource or server.
	 *
	 * @param \WP $wp Request.
	 */
	public function well_known( $wp ) {
		$path = '/' . ltrim( (string) $wp->request, '/' );

		if ( 0 !== strpos( $path, '/.well-known/' ) ) {
			return;
		}

		if ( 0 === strpos( $path, '/.well-known/oauth-protected-resource' ) ) {
			$document = self::resource_metadata();
		} elseif ( 0 === strpos( $path, '/.well-known/oauth-authorization-server' ) || 0 === strpos( $path, '/.well-known/openid-configuration' ) ) {
			$document = self::server_metadata();
		} else {
			return;
		}

		header( 'Access-Control-Allow-Origin: *' );
		header( 'Cache-Control: public, max-age=3600' );
		wp_send_json( $document, 200 );
	}

	/**
	 * A JSON answer anyone may read, also from a browser on another site.
	 *
	 * @param array $data   Data.
	 * @param int   $status Status.
	 * @return \WP_REST_Response
	 */
	private static function json( array $data, $status = 200 ) {
		$response = new \WP_REST_Response( $data, $status );
		$response->header( 'Access-Control-Allow-Origin', '*' );
		$response->header( 'Cache-Control', 'no-store' );

		return $response;
	}

	/**
	 * An OAuth error.
	 *
	 * @param string $error       Error code.
	 * @param string $description What went wrong.
	 * @param int    $status      Status.
	 * @return \WP_REST_Response
	 */
	private static function error( $error, $description, $status = 400 ) {
		return self::json(
			array(
				'error'             => $error,
				'error_description' => $description,
			),
			$status
		);
	}

	/**
	 * Dynamic client registration (RFC 7591).
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function register_client( \WP_REST_Request $request ) {
		$key   = 'dealroot_oreg_' . md5( self::ip() . wp_salt( 'nonce' ) . '|' . floor( time() / HOUR_IN_SECONDS ) );
		$count = (int) get_transient( $key );

		if ( $count >= self::REGISTER_LIMIT || self::count_clients() >= self::MAX_CLIENTS ) {
			return self::error( 'temporarily_unavailable', 'Too many registrations, try again later.', 429 );
		}

		set_transient( $key, $count + 1, HOUR_IN_SECONDS );

		$data      = (array) $request->get_json_params();
		$redirects = array_values( array_filter( array_map( 'strval', (array) ( $data['redirect_uris'] ?? array() ) ) ) );

		if ( ! $redirects || count( $redirects ) > 10 ) {
			return self::error( 'invalid_redirect_uri', 'Between one and ten redirect_uris are needed.' );
		}

		foreach ( $redirects as $uri ) {
			if ( ! self::valid_redirect( $uri ) ) {
				return self::error( 'invalid_redirect_uri', 'Each redirect URI must use https, a loopback address or an app scheme.' );
			}
		}

		$method = (string) ( $data['token_endpoint_auth_method'] ?? 'none' );
		if ( ! in_array( $method, array( 'none', 'client_secret_post', 'client_secret_basic' ), true ) ) {
			$method = 'none';
		}

		$grants = array_values( array_intersect( (array) ( $data['grant_types'] ?? array( 'authorization_code', 'refresh_token' ) ), array( 'authorization_code', 'refresh_token' ) ) );
		if ( ! in_array( 'authorization_code', $grants, true ) ) {
			return self::error( 'invalid_client_metadata', 'The authorization_code grant is needed.' );
		}

		$id     = 'drc_' . self::random( 18 );
		$secret = 'none' === $method ? '' : self::random( 32 );
		$name   = mb_substr( sanitize_text_field( (string) ( $data['client_name'] ?? '' ) ), 0, 100 );
		$uri    = esc_url_raw( (string) ( $data['client_uri'] ?? '' ), array( 'https' ) );

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$saved = $wpdb->insert(
			self::clients_table(),
			array(
				'id'            => $id,
				'name'          => '' !== $name ? $name : __( 'An AI assistant', 'dealroot' ),
				'uri'           => mb_substr( $uri, 0, 191 ),
				'redirect_uris' => wp_json_encode( $redirects ),
				'auth_method'   => $method,
				'secret_hash'   => '' !== $secret ? hash( 'sha256', $secret ) : '',
				'created'       => current_time( 'mysql', true ),
			)
		);

		if ( ! $saved ) {
			return self::error( 'server_error', 'The registration could not be saved.', 500 );
		}

		$answer = array(
			'client_id'                  => $id,
			'client_id_issued_at'        => time(),
			'client_name'                => '' !== $name ? $name : __( 'An AI assistant', 'dealroot' ),
			'redirect_uris'              => $redirects,
			'grant_types'                => $grants,
			'response_types'             => array( 'code' ),
			'token_endpoint_auth_method' => $method,
			'scope'                      => self::SCOPE,
		);

		if ( '' !== $secret ) {
			$answer['client_secret']            = $secret;
			$answer['client_secret_expires_at'] = 0;
		}

		return self::json( $answer, 201 );
	}

	/**
	 * Whether an address may receive the code: https, a loopback address over http, or the
	 * scheme of an app such as cursor://. Never one that runs script or reads files.
	 *
	 * @param string $uri Address.
	 * @return bool
	 */
	private static function valid_redirect( $uri ) {
		$parts = wp_parse_url( $uri );

		if ( ! $parts || empty( $parts['scheme'] ) || isset( $parts['fragment'] ) || strlen( $uri ) > 500 ) {
			return false;
		}

		$scheme = strtolower( $parts['scheme'] );

		if ( 'https' === $scheme ) {
			return ! empty( $parts['host'] );
		}

		if ( 'http' === $scheme ) {
			return self::is_loopback( $parts['host'] ?? '' );
		}

		return (bool) preg_match( '/^[a-z][a-z0-9+.\-]{1,40}$/', $scheme ) && ! in_array( $scheme, array( 'javascript', 'data', 'file', 'vbscript', 'about', 'blob', 'ws', 'wss', 'ftp' ), true );
	}

	/**
	 * Whether a host is this computer.
	 *
	 * @param string $host Host.
	 * @return bool
	 */
	private static function is_loopback( $host ) {
		return in_array( strtolower( trim( (string) $host, '[]' ) ), array( 'localhost', '127.0.0.1', '::1' ), true );
	}

	/**
	 * An assistant by its client ID: a registered one, or one with a metadata document at an
	 * https address, fetched and kept for an hour.
	 *
	 * @param string $id Client ID.
	 * @return array|null Name, address, redirect URIs, way to authenticate and hash of the secret.
	 */
	private static function client( $id ) {
		$id = (string) $id;

		if ( 0 === strpos( $id, 'https://' ) ) {
			return self::metadata_client( $id );
		}

		if ( ! preg_match( '/^drc_[A-Za-z0-9_\-]{10,40}$/', $id ) ) {
			return null;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %s', self::clients_table(), $id ) );

		if ( ! $row ) {
			return null;
		}

		return array(
			'name'          => (string) $row->name,
			'uri'           => (string) $row->uri,
			'redirect_uris' => (array) json_decode( (string) $row->redirect_uris, true ),
			'auth_method'   => (string) $row->auth_method,
			'secret_hash'   => (string) $row->secret_hash,
		);
	}

	/**
	 * An assistant known by a client ID metadata document.
	 *
	 * @param string $url Client ID, the address of the document.
	 * @return array|null
	 */
	private static function metadata_client( $url ) {
		$parts = wp_parse_url( $url );

		if ( ! $parts || empty( $parts['host'] ) || empty( $parts['path'] ) || '/' === $parts['path'] || isset( $parts['fragment'] ) || strlen( $url ) > 255 ) {
			return null;
		}

		$key    = 'dealroot_ocid_' . md5( $url );
		$client = get_transient( $key );

		if ( is_array( $client ) ) {
			return $client ? $client : null;
		}

		// The safe request refuses addresses inside the network of the server.
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 20000,
				'headers'             => array( 'Accept' => 'application/json' ),
			)
		);

		$data   = 200 === (int) wp_remote_retrieve_response_code( $response ) ? json_decode( (string) wp_remote_retrieve_body( $response ), true ) : null;
		$client = array();

		if ( is_array( $data ) && ( $data['client_id'] ?? '' ) === $url && ! empty( $data['redirect_uris'] ) && is_array( $data['redirect_uris'] ) ) {
			$redirects = array_values( array_filter( array_map( 'strval', $data['redirect_uris'] ), array( __CLASS__, 'valid_redirect' ) ) );

			if ( $redirects ) {
				$client = array(
					'name'          => mb_substr( sanitize_text_field( (string) ( $data['client_name'] ?? $parts['host'] ) ), 0, 100 ),
					'uri'           => esc_url_raw( (string) ( $data['client_uri'] ?? '' ), array( 'https' ) ),
					'redirect_uris' => array_slice( $redirects, 0, 20 ),
					'auth_method'   => 'none',
					'secret_hash'   => '',
				);
			}
		}

		// A document that could not be read is tried again after a few minutes.
		set_transient( $key, $client, $client ? HOUR_IN_SECONDS : 5 * MINUTE_IN_SECONDS );

		return $client ? $client : null;
	}

	/**
	 * Whether the redirect URI was registered. A loopback address may use any port (RFC 8252).
	 *
	 * @param array  $client Client.
	 * @param string $uri    Redirect URI of the request.
	 * @return bool
	 */
	private static function redirect_allowed( array $client, $uri ) {
		if ( in_array( $uri, $client['redirect_uris'], true ) ) {
			return true;
		}

		$asked = wp_parse_url( $uri );

		if ( ! $asked || 'http' !== strtolower( $asked['scheme'] ?? '' ) || ! self::is_loopback( $asked['host'] ?? '' ) ) {
			return false;
		}

		foreach ( $client['redirect_uris'] as $registered ) {
			$known = wp_parse_url( $registered );

			if ( $known && 'http' === strtolower( $known['scheme'] ?? '' ) && strtolower( $known['host'] ?? '' ) === strtolower( $asked['host'] ?? '' ) && ( $known['path'] ?? '' ) === ( $asked['path'] ?? '' ) && ( $known['query'] ?? '' ) === ( $asked['query'] ?? '' ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Visitors who are not signed in sign in first and come back to the same request.
	 */
	public function sign_in_first() {
		auth_redirect();
	}

	/**
	 * The authorization endpoint: checks the request, asks the user, and sends the assistant
	 * back with a code or with the refusal.
	 */
	public function authorize() {
		// phpcs:disable WordPress.Security.NonceVerification -- The request comes from the assistant; the answer of the user is checked with a nonce below.
		$post   = isset( $_SERVER['REQUEST_METHOD'] ) && 'POST' === $_SERVER['REQUEST_METHOD'];
		$source = $post ? $_POST : $_GET;
		$params = array();

		foreach ( array( 'response_type', 'client_id', 'redirect_uri', 'state', 'scope', 'code_challenge', 'code_challenge_method', 'resource' ) as $name ) {
			$params[ $name ] = isset( $source[ $name ] ) && is_string( $source[ $name ] ) ? trim( wp_unslash( $source[ $name ] ) ) : '';
		}
		// phpcs:enable WordPress.Security.NonceVerification

		$client = self::client( $params['client_id'] );

		if ( ! $client ) {
			self::stop( __( 'This assistant is unknown. Start the connection again from the assistant.', 'dealroot' ) );
		}

		if ( '' === $params['redirect_uri'] || ! self::redirect_allowed( $client, $params['redirect_uri'] ) ) {
			self::stop( __( 'The assistant asked to return to an address it did not register. Nothing was allowed.', 'dealroot' ) );
		}

		// From here on, errors go back to the assistant.
		if ( 'code' !== $params['response_type'] ) {
			self::send_back( $params, array( 'error' => 'unsupported_response_type' ) );
		}

		if ( ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $params['code_challenge'] ) || 'S256' !== $params['code_challenge_method'] ) {
			self::send_back(
				$params,
				array(
					'error'             => 'invalid_request',
					'error_description' => 'PKCE with S256 is required.',
				)
			);
		}

		if ( '' !== $params['resource'] && ! self::is_our_resource( $params['resource'] ) ) {
			self::send_back( $params, array( 'error' => 'invalid_target' ) );
		}

		if ( '' !== $params['scope'] && ! in_array( self::SCOPE, explode( ' ', $params['scope'] ), true ) ) {
			self::send_back( $params, array( 'error' => 'invalid_scope' ) );
		}

		if ( ! current_user_can( Admin\Admin::capability() ) ) {
			self::stop( __( 'Your user may not see the leads, so it cannot connect an assistant to them. Sign in with a user who manages the leads.', 'dealroot' ) );
		}

		if ( ! $post ) {
			self::consent( $client, $params );
		}

		check_admin_referer( self::ACTION );

		if ( empty( $_POST['allow'] ) ) {
			self::send_back( $params, array( 'error' => 'access_denied' ) );
		}

		$code = self::random( 32 );

		set_transient(
			'dealroot_ocode_' . hash( 'sha256', $code ),
			array(
				'client_id'    => $params['client_id'],
				'client_name'  => $client['name'],
				'redirect_uri' => $params['redirect_uri'],
				'challenge'    => $params['code_challenge'],
				'resource'     => '' !== $params['resource'] ? $params['resource'] : Mcp::url(),
				'user_id'      => get_current_user_id(),
			),
			self::CODE_TTL
		);

		self::send_back( $params, array( 'code' => $code ) );
	}

	/**
	 * The page where the user allows the assistant.
	 *
	 * @param array $client Assistant.
	 * @param array $params Request.
	 */
	private static function consent( array $client, array $params ) {
		$target = wp_parse_url( $params['redirect_uri'] );
		$host   = ! empty( $target['host'] ) ? $target['host'] : ( $target['scheme'] ?? '' ) . '://';
		$local  = self::is_loopback( $target['host'] ?? '' );
		$user   = wp_get_current_user();
		$site   = wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES );

		nocache_headers();
		header( 'X-Frame-Options: DENY' );
		header( "Content-Security-Policy: frame-ancestors 'none'" );
		?>
<!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?php esc_html_e( 'Connect an AI assistant', 'dealroot' ); ?></title>
<style>
body { margin: 0; background: #f3f2ee; color: #1c2a24; font: 16px/1.5 -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
main { box-sizing: border-box; width: calc(100% - 2rem); max-width: 30rem; margin: 10vh auto; padding: 2rem; background: #fff; border: 1px solid #dcdcd5; border-radius: 12px; }
h1 { margin: 0 0 1rem; font-size: 1.35rem; line-height: 1.3; }
p { margin: 0 0 1rem; }
.note { color: #5b6b63; font-size: .9rem; }
.warn { padding: .75rem 1rem; background: #fdf3e7; border-radius: 8px; font-size: .9rem; }
.actions { display: flex; gap: .75rem; margin-top: 1.5rem; }
button { font: inherit; padding: .6rem 1.2rem; border-radius: 8px; border: 1px solid #1b4d3e; cursor: pointer; }
.allow { background: #1b4d3e; color: #fff; }
.deny { background: #fff; color: #1b4d3e; }
button:focus-visible { outline: 3px solid #e0b84a; outline-offset: 2px; }
</style>
</head>
<body>
<main>
	<h1>
		<?php
		/* translators: 1: name of the AI assistant, 2: name of the website */
		echo esc_html( sprintf( __( '%1$s wants to read your leads on %2$s', 'dealroot' ), $client['name'], $site ) );
		?>
	</h1>
	<p>
		<?php
		/* translators: %s: name of the WordPress user */
		echo esc_html( sprintf( __( 'It can see your leads, reports and the sources of your visitors, and do in Dealroot what your user %s may do there. It cannot change anything else in WordPress.', 'dealroot' ), $user->display_name ) );
		?>
	</p>
	<p class="note">
		<?php
		/* translators: %s: host name, e.g. claude.ai */
		echo esc_html( sprintf( __( 'After you allow it, you go back to %s.', 'dealroot' ), $host ) );
		?>
	</p>
		<?php if ( $local ) : ?>
		<p class="warn"><?php esc_html_e( 'This assistant runs on a computer (localhost). Allow it only if you started the connection yourself just now.', 'dealroot' ); ?></p>
		<?php endif; ?>
	<p class="note"><?php esc_html_e( 'You can disconnect it at any time under Dealroot → Settings → AI assistant.', 'dealroot' ); ?></p>
	<form method="post" action="<?php echo esc_url( self::authorize_url() ); ?>">
		<?php wp_nonce_field( self::ACTION ); ?>
		<?php foreach ( $params as $name => $value ) : ?>
			<input type="hidden" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>">
		<?php endforeach; ?>
		<div class="actions">
			<button class="allow" type="submit" name="allow" value="1"><?php esc_html_e( 'Allow', 'dealroot' ); ?></button>
			<button class="deny" type="submit" name="deny" value="1"><?php esc_html_e( 'Cancel', 'dealroot' ); ?></button>
		</div>
	</form>
</main>
</body>
</html>
		<?php
		exit;
	}

	/**
	 * An error the assistant cannot be told about, because its address is not known to be safe.
	 *
	 * @param string $message Message.
	 */
	private static function stop( $message ) {
		wp_die( esc_html( $message ), esc_html__( 'Connect an AI assistant', 'dealroot' ), array( 'response' => 400 ) );
	}

	/**
	 * Back to the assistant, with the code or the error, its state and who answered.
	 *
	 * @param array $params Request.
	 * @param array $answer Code or error.
	 */
	private static function send_back( array $params, array $answer ) {
		$answer['iss'] = self::issuer();

		if ( '' !== $params['state'] ) {
			$answer['state'] = $params['state'];
		}

		$url = add_query_arg( array_map( 'rawurlencode', $answer ), $params['redirect_uri'] );

		// The address was registered by the assistant and checked above; it is often on another
		// site or an app, so the safe redirect, which keeps to this site, does not fit.
		wp_redirect( $url, 302, 'Dealroot' ); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect
		exit;
	}

	/**
	 * Whether a resource indicator names the MCP endpoint of this site.
	 *
	 * @param string $target Resource indicator.
	 * @return bool
	 */
	private static function is_our_resource( $target ) {
		return self::canonical( $target ) === self::canonical( Mcp::url() ) || self::canonical( $target ) === self::canonical( home_url() );
	}

	/**
	 * An address with its scheme and host in lower case and without a slash at the end.
	 *
	 * @param string $url Address.
	 * @return string
	 */
	private static function canonical( $url ) {
		$parts = wp_parse_url( (string) $url );

		if ( ! $parts || empty( $parts['host'] ) ) {
			return '';
		}

		return strtolower( ( $parts['scheme'] ?? 'https' ) . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' ) . untrailingslashit( $parts['path'] ?? '' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * The token endpoint: a code or a refresh token for new tokens.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function token( \WP_REST_Request $request ) {
		$client_id = (string) $request->get_param( 'client_id' );
		$secret    = (string) $request->get_param( 'client_secret' );
		$basic     = self::basic_credentials( $request );

		if ( $basic ) {
			list( $client_id, $secret ) = $basic;
		}

		$client = self::client( $client_id );

		if ( ! $client ) {
			return self::error( 'invalid_client', 'Unknown client.', 401 );
		}

		if ( '' !== $client['secret_hash'] && ! hash_equals( $client['secret_hash'], hash( 'sha256', $secret ) ) ) {
			return self::error( 'invalid_client', 'Wrong client secret.', 401 );
		}

		$grant = (string) $request->get_param( 'grant_type' );

		if ( 'authorization_code' === $grant ) {
			return $this->exchange_code( $request, $client_id, $client );
		}

		if ( 'refresh_token' === $grant ) {
			return $this->refresh( $request, $client_id );
		}

		return self::error( 'unsupported_grant_type', 'Use authorization_code or refresh_token.' );
	}

	/**
	 * Tokens for a code.
	 *
	 * @param \WP_REST_Request $request   Request.
	 * @param string           $client_id Client ID.
	 * @param array            $client    Client.
	 * @return \WP_REST_Response
	 */
	private function exchange_code( \WP_REST_Request $request, $client_id, array $client ) {
		$code = (string) $request->get_param( 'code' );
		$key  = 'dealroot_ocode_' . hash( 'sha256', $code );
		$data = '' !== $code ? get_transient( $key ) : false;

		// A code counts once, also when the request fails.
		delete_transient( $key );

		if ( ! is_array( $data ) || $data['client_id'] !== $client_id || (string) $request->get_param( 'redirect_uri' ) !== $data['redirect_uri'] ) {
			return self::error( 'invalid_grant', 'The code is unknown, used or expired.' );
		}

		$verifier = (string) $request->get_param( 'code_verifier' );
		$computed = rtrim( strtr( base64_encode( hash( 'sha256', $verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE uses base64url.

		if ( ! preg_match( '/^[A-Za-z0-9\-._~]{43,128}$/', $verifier ) || ! hash_equals( $data['challenge'], $computed ) ) {
			return self::error( 'invalid_grant', 'The code verifier does not match.' );
		}

		$resource = (string) $request->get_param( 'resource' );
		if ( '' !== $resource && ! self::is_our_resource( $resource ) ) {
			return self::error( 'invalid_target', 'Tokens are only issued for the MCP endpoint of this site.' );
		}

		$user = get_userdata( (int) $data['user_id'] );
		if ( ! $user || ! user_can( $user, Admin\Admin::capability() ) ) {
			return self::error( 'invalid_grant', 'The user may no longer see the leads.' );
		}

		return self::issue( (int) $user->ID, $client_id, $client['name'] );
	}

	/**
	 * New tokens for a refresh token, which is used up by it.
	 *
	 * @param \WP_REST_Request $request   Request.
	 * @param string           $client_id Client ID.
	 * @return \WP_REST_Response
	 */
	private function refresh( \WP_REST_Request $request, $client_id ) {
		global $wpdb;

		$refresh = (string) $request->get_param( 'refresh_token' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = '' !== $refresh ? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE refresh_hash = %s', self::tokens_table(), hash( 'sha256', $refresh ) ) ) : null;

		if ( ! $row || $row->client_id !== $client_id || strtotime( $row->refresh_expires . ' UTC' ) < time() ) {
			return self::error( 'invalid_grant', 'The refresh token is unknown or expired.' );
		}

		if ( ! user_can( (int) $row->user_id, Admin\Admin::capability() ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( self::tokens_table(), array( 'id' => (int) $row->id ) );

			return self::error( 'invalid_grant', 'The user may no longer see the leads.' );
		}

		return self::issue( (int) $row->user_id, $client_id, (string) $row->client_name, (int) $row->id );
	}

	/**
	 * Stores and returns a new pair of tokens.
	 *
	 * @param int    $user_id     User.
	 * @param string $client_id   Client ID.
	 * @param string $client_name Name of the assistant.
	 * @param int    $replaces    Row of the pair it replaces, 0 for a new connection.
	 * @return \WP_REST_Response
	 */
	private static function issue( $user_id, $client_id, $client_name, $replaces = 0 ) {
		global $wpdb;

		$access  = 'dra_' . self::random( 32 );
		$refresh = 'drr_' . self::random( 32 );
		$now     = time();
		$row     = array(
			'access_hash'     => hash( 'sha256', $access ),
			'access_expires'  => gmdate( 'Y-m-d H:i:s', $now + self::ACCESS_TTL ),
			'refresh_hash'    => hash( 'sha256', $refresh ),
			'refresh_expires' => gmdate( 'Y-m-d H:i:s', $now + self::REFRESH_TTL ),
		);

		if ( $replaces ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$saved = $wpdb->update( self::tokens_table(), $row, array( 'id' => $replaces ) );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
			$saved = $wpdb->insert(
				self::tokens_table(),
				$row + array(
					'user_id'     => $user_id,
					'client_id'   => mb_substr( $client_id, 0, 255 ),
					'client_name' => mb_substr( $client_name, 0, 100 ),
					'scope'       => self::SCOPE,
					'created'     => gmdate( 'Y-m-d H:i:s', $now ),
					'used'        => gmdate( 'Y-m-d H:i:s', $now ),
				)
			);
		}

		if ( ! $saved ) {
			return self::error( 'server_error', 'The tokens could not be saved.', 500 );
		}

		return self::json(
			array(
				'access_token'  => $access,
				'token_type'    => 'Bearer',
				'expires_in'    => self::ACCESS_TTL,
				'refresh_token' => $refresh,
				'scope'         => self::SCOPE,
			)
		);
	}

	/**
	 * Token revocation (RFC 7009): ends the connection the token belongs to.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function revoke( \WP_REST_Request $request ) {
		global $wpdb;

		$token = (string) $request->get_param( 'token' );

		if ( '' !== $token ) {
			$hash = hash( 'sha256', $token );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE access_hash = %s OR refresh_hash = %s', self::tokens_table(), $hash, $hash ) );
		}

		return self::json( array() );
	}

	/**
	 * Client ID and secret from a Basic header, for client_secret_basic.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return array|null
	 */
	private static function basic_credentials( \WP_REST_Request $request ) {
		$header = (string) $request->get_header( 'authorization' );

		if ( 0 !== stripos( $header, 'Basic ' ) ) {
			return null;
		}

		$pair = base64_decode( substr( $header, 6 ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- HTTP Basic credentials.

		if ( false === $pair || false === strpos( $pair, ':' ) ) {
			return null;
		}

		list( $id, $secret ) = explode( ':', $pair, 2 );

		return array( rawurldecode( $id ), rawurldecode( $secret ) );
	}

	/**
	 * The user of a bearer token sent to the MCP endpoint. Tokens count nowhere else.
	 *
	 * @param int|false $user_id User found so far.
	 * @return int|false
	 */
	public function user_of_token( $user_id ) {
		if ( $user_id ) {
			return $user_id;
		}

		$token = self::bearer();

		if ( '' === $token || ! self::is_mcp_request() ) {
			return $user_id;
		}

		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT id, user_id, access_expires, used FROM %i WHERE access_hash = %s', self::tokens_table(), hash( 'sha256', $token ) ) );

		if ( ! $row || strtotime( $row->access_expires . ' UTC' ) < time() ) {
			self::$refused = 'invalid_token';
			return $user_id;
		}

		// When it was last used, at most once an hour, for the list of connections.
		if ( strtotime( $row->used . ' UTC' ) < time() - HOUR_IN_SECONDS ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->update( self::tokens_table(), array( 'used' => current_time( 'mysql', true ) ), array( 'id' => (int) $row->id ) );
		}

		return (int) $row->user_id;
	}

	/**
	 * The bearer token of the request, if any.
	 *
	 * @return string
	 */
	private static function bearer() {
		foreach ( array( 'HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION' ) as $key ) {
			$header = isset( $_SERVER[ $key ] ) ? sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) ) : '';

			if ( preg_match( '/^Bearer\s+(dra_[A-Za-z0-9_\-]{20,80})$/i', $header, $match ) ) {
				return $match[1];
			}
		}

		return '';
	}

	/**
	 * The Basic header of an assistant at the token endpoint holds its client ID and secret, not
	 * a WordPress user, so WordPress must not try it as an application password.
	 *
	 * @param bool $api Whether the request is to an API.
	 * @return bool
	 */
	public function not_for_application_passwords( $api ) {
		return $api && ! self::is_request_to( array( '/oauth/token', '/oauth/revoke', '/oauth/register' ) );
	}

	/**
	 * Whether the request goes to one of these routes of Dealroot.
	 *
	 * @param string[] $routes Routes below the namespace.
	 * @return bool
	 */
	private static function is_request_to( array $routes ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Only the route is read.
		$query = isset( $_GET['rest_route'] ) ? untrailingslashit( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ) ) : '';
		$path  = isset( $_SERVER['REQUEST_URI'] ) ? untrailingslashit( (string) wp_parse_url( sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) ) : '';
		$base  = untrailingslashit( (string) wp_parse_url( rest_url( Rest_Api::NAMESPACE_V1 ), PHP_URL_PATH ) );

		foreach ( $routes as $route ) {
			if ( '/' . Rest_Api::NAMESPACE_V1 . $route === $query || ( '' === $query && $base . $route === $path ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Whether the request goes to the MCP endpoint.
	 *
	 * @return bool
	 */
	private static function is_mcp_request() {
		return self::is_request_to( array( Mcp::ROUTE ) );
	}

	/**
	 * Tells an assistant without a valid token where to sign in (RFC 9728, section 5.1).
	 *
	 * @param \WP_REST_Response $response Response.
	 * @param \WP_REST_Server   $server   Server.
	 * @param \WP_REST_Request  $request  Request.
	 * @return \WP_REST_Response
	 */
	public function challenge( $response, $server, $request ) {
		if ( ! $response instanceof \WP_REST_Response || 401 !== $response->get_status() || '/' . Rest_Api::NAMESPACE_V1 . Mcp::ROUTE !== $request->get_route() ) {
			return $response;
		}

		$value = 'Bearer resource_metadata="' . self::resource_metadata_url() . '", scope="' . self::SCOPE . '"';

		if ( '' !== self::$refused ) {
			$value .= ', error="' . self::$refused . '"';
		}

		$response->header( 'WWW-Authenticate', $value );
		$response->header( 'Access-Control-Expose-Headers', 'WWW-Authenticate' );

		return $response;
	}

	/**
	 * Assistants connected to the leads, newest first.
	 *
	 * @return array
	 */
	public static function connections() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, user_id, client_name, created, used FROM %i WHERE refresh_expires > %s ORDER BY used DESC LIMIT 50', self::tokens_table(), current_time( 'mysql', true ) ) );
	}

	/**
	 * Disconnects an assistant from the settings screen.
	 */
	public function disconnect() {
		check_admin_referer( self::REVOKE_ACTION );

		if ( ! current_user_can( Admin\Admin::capability() ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'dealroot' ), 403 );
		}

		global $wpdb;

		$id = isset( $_GET['connection'] ) ? absint( $_GET['connection'] ) : 0;

		if ( $id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			$wpdb->delete( self::tokens_table(), array( 'id' => $id ) );
		}

		wp_safe_redirect( add_query_arg( 'dealroot_disconnected', 1, wp_get_referer() ? wp_get_referer() : admin_url() ) );
		exit;
	}

	/**
	 * Address that disconnects an assistant.
	 *
	 * @param int $id Connection.
	 * @return string
	 */
	public static function disconnect_url( $id ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::REVOKE_ACTION . '&connection=' . (int) $id ), self::REVOKE_ACTION );
	}

	/**
	 * Connections of a deleted user end with it.
	 *
	 * @param int $user_id User.
	 */
	public static function forget_user( $user_id ) {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->delete( self::tokens_table(), array( 'user_id' => (int) $user_id ) );
	}

	/**
	 * Daily: removes expired connections, and registrations never used after a week.
	 */
	public static function clean_up() {
		global $wpdb;

		$now = current_time( 'mysql', true );

		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE refresh_expires < %s', self::tokens_table(), $now ) );
		$wpdb->query(
			$wpdb->prepare(
				'DELETE c FROM %i c LEFT JOIN %i t ON t.client_id = c.id WHERE t.id IS NULL AND c.created < %s',
				self::clients_table(),
				self::tokens_table(),
				gmdate( 'Y-m-d H:i:s', time() - WEEK_IN_SECONDS )
			)
		);
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Number of registered assistants.
	 *
	 * @return int
	 */
	private static function count_clients() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::clients_table() ) );
	}

	/**
	 * A random string for URLs.
	 *
	 * @param int $bytes Number of random bytes.
	 * @return string
	 */
	private static function random( $bytes ) {
		return rtrim( strtr( base64_encode( random_bytes( $bytes ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Random token for URLs.
	}

	/**
	 * Address of the visitor.
	 *
	 * @return string
	 */
	private static function ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}
}
