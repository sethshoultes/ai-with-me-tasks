<?php
/**
 * Serves MCP requests through the REST server as a real HTTP request would, as core's McpServerTest does: WordPress
 * decides the user from the bearer token, and core's sign-in sets the connection.
 *
 * @package AIWithMeTasks
 */

use AIWithMe\Mcp\BearerAuth;
use AIWithMe\Mcp\Server;
use AIWithMe\Plugin;

trait Aiwm_Tasks_Mcp_Requests {

	private const MCP_SERVER_KEYS = array( 'REQUEST_METHOD', 'REQUEST_URI', 'HTTP_AUTHORIZATION', 'HTTP_MCP_PROTOCOL_VERSION', 'HTTP_MCP_SESSION_ID', 'HTTP_ACCEPT', 'CONTENT_TYPE' );

	/** @var array<string,mixed>|null $_SERVER before the first request. */
	private ?array $mcp_server_before = null;

	/** Calls an ability as an MCP client would, after initialize, in the session it started. */
	private function mcp_call( string $token, string $ability, array $arguments ): array {
		$route = '/' . Plugin::REST_NS . '/' . Server::ROUTE;
		$init  = $this->mcp_serve(
			$route,
			array(
				'protocolVersion' => '2025-06-18',
				'capabilities'    => (object) array(),
				'clientInfo'      => array(
					'name'    => 'Test',
					'version' => '1',
				),
			),
			'initialize',
			$token,
			null
		);
		$this->assertSame( 200, $init['status'], (string) wp_json_encode( $init['body'] ) );
		$reply = $this->mcp_serve(
			$route,
			array(
				'name'      => str_replace( '/', '-', $ability ),
				'arguments' => (object) $arguments,
			),
			'tools/call',
			$token,
			$init['headers']['Mcp-Session-Id']
		);
		$this->assertSame( 200, $reply['status'], (string) wp_json_encode( $reply['body'] ) );
		return $reply['body']['result'];
	}

	private function mcp_serve( string $route, array $params, string $method, string $token, ?string $session ): array {
		$this->mcp_server_before ??= $_SERVER;
		add_filter( 'wp_rest_server_class', static fn() => 'Spy_REST_Server' );
		foreach ( self::MCP_SERVER_KEYS as $key ) {
			unset( $_SERVER[ $key ] );
		}
		$_SERVER['REQUEST_METHOD']            = 'POST';
		$_SERVER['REQUEST_URI']               = '/wp-json' . $route;
		$_SERVER['HTTP_MCP_PROTOCOL_VERSION'] = '2025-06-18';
		$_SERVER['HTTP_ACCEPT']               = 'application/json, text/event-stream';
		$_SERVER['CONTENT_TYPE']              = 'application/json';
		$_SERVER['HTTP_AUTHORIZATION']        = 'Bearer ' . $token;
		if ( null !== $session ) {
			$_SERVER['HTTP_MCP_SESSION_ID'] = $session;
		}
		$GLOBALS['HTTP_RAW_POST_DATA'] = (string) wp_json_encode(
			array(
				'jsonrpc' => '2.0',
				'id'      => 1,
				'method'  => $method,
				'params'  => (object) $params,
			)
		);
		wp_set_current_user( (int) apply_filters( 'determine_current_user', false ) );
		self::mcp_reset_adapter();
		$GLOBALS['wp_rest_server'] = null;
		$rest                      = rest_get_server();
		$rest->serve_request( $route );
		return array(
			'status'  => (int) $rest->status,
			'headers' => $rest->sent_headers,
			'body'    => json_decode( $rest->sent_body, true ),
		);
	}

	/** The adapter builds its servers once per process; a test process serves many requests. */
	private static function mcp_reset_adapter(): void {
		$adapter = \WP\MCP\Core\McpAdapter::instance();
		$init    = new ReflectionProperty( $adapter, 'initialized' );
		$init->setAccessible( true );
		$init->setValue( null, false );
		$servers = new ReflectionProperty( $adapter, 'servers' );
		$servers->setAccessible( true );
		$servers->setValue( $adapter, array() );
		global $wp_filter;
		foreach ( $wp_filter['rest_api_init']->callbacks[16] ?? array() as $callback ) {
			if ( is_array( $callback['function'] ) && $callback['function'][0] instanceof \WP\MCP\Transport\HttpTransport ) {
				remove_action( 'rest_api_init', $callback['function'], 16 );
			}
		}
	}

	/**
	 * Each real request starts with no connection; call between requests and from tear_down.
	 */
	private function mcp_tear_down(): void {
		( new ReflectionProperty( BearerAuth::class, 'connection' ) )->setValue( null, null );
		if ( null !== $this->mcp_server_before ) {
			$_SERVER                 = $this->mcp_server_before;
			$this->mcp_server_before = null;
		}
		unset( $GLOBALS['HTTP_RAW_POST_DATA'] );
		$GLOBALS['wp_rest_server'] = null;
		self::mcp_reset_adapter();
	}
}
