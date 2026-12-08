<?php
/**
 * Outbound HTTP for webhooks and n8n (WF-SEC-01, WF-N8N-07): every target and every redirect target goes through
 * OutboundPolicy, the connection is pinned to the checked IPs (cURL CURLOPT_RESOLVE), redirects are followed by hand
 * (at most 3), there is a timeout and a limit on the response size, and errors come back as fixed codes without
 * URLs, headers or bodies.
 *
 * Redirects: a redirect to another origin (scheme, host or port) drops every header that may carry a secret
 * (Authorization, Proxy-Authorization, Cookie and any name with auth, token, key, secret, signature, session or
 * password in it). 301, 302 and 303 after a method other than GET or HEAD continue as GET without body.
 *
 * Pinning needs cURL. Without a cURL transport that can pin (for example only fsockopen), the default transport
 * refuses the request with "transport:no_curl" instead of letting WordPress resolve the name again (DNS rebinding).
 *
 * Profiles per kind of connection:
 * - "webhook": public HTTPS only.
 * - "n8n": HTTPS by default; a private or local target (localhost, LAN, Docker, VPN) and plain HTTP only with the
 *   exception of that one connection (host, port, CIDR), never cloud metadata addresses.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Security;

defined( 'ABSPATH' ) || exit;

final class SafeHttp {

	const MAX_REDIRECTS = 3;
	const TIMEOUT       = 10;
	const MAX_BYTES     = 262144;

	/** @var callable(string,array):array Transport: (url, args) → array{code:int,headers:array,body:string}|array{error:string}. */
	private $transport;

	public function __construct( private OutboundPolicy $policy, ?callable $transport = null ) {
		$this->transport = $transport ?? array( self::class, 'wp_transport' );
	}

	/**
	 * Whether a URL may be used for a profile, before any request (shown when saving a connection).
	 *
	 * @param array{allow_private?:bool,host?:string,port?:int,cidr?:string[],allow_http?:bool} $exception
	 * @return array{ok:bool,reason:string,ips:string[]}
	 */
	public function allowed( string $profile, string $url, array $exception = array() ): array {
		$scheme = strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		if ( 'webhook' === $profile ) {
			$exception = array();
		} elseif ( 'n8n' !== $profile ) {
			return array(
				'ok'     => false,
				'reason' => 'unknown_profile',
				'ips'    => array(),
			);
		}
		if ( 'https' !== $scheme && ! ( 'n8n' === $profile && 'http' === $scheme && ! empty( $exception['allow_http'] ) ) ) {
			return array(
				'ok'     => false,
				'reason' => 'https_required',
				'ips'    => array(),
			);
		}
		return $this->policy->check( $url, $exception );
	}

	/**
	 * Sends a request. Returns code and body (cut to MAX_BYTES), or a fixed error code.
	 *
	 * @param array<string,string> $headers
	 * @return array{ok:bool,code:int,body:string,error:string}
	 */
	public function request( string $profile, string $method, string $url, array $headers = array(), string $body = '', array $exception = array() ): array {
		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			$check = $this->allowed( $profile, $url, $exception );
			if ( ! $check['ok'] ) {
				return self::fail( 0 === $hop ? 'target:' . $check['reason'] : 'redirect:' . $check['reason'] );
			}
			$response = ( $this->transport )(
				$url,
				array(
					'method'              => $method,
					'headers'             => $headers,
					'body'                => $body,
					'timeout'             => self::TIMEOUT,
					'redirection'         => 0,
					'limit_response_size' => self::MAX_BYTES,
					'pin'                 => $check['ips'],
				)
			);
			if ( isset( $response['error'] ) ) {
				// Only the leading code (for example "http_request_failed"), never a message with URL or token.
				return self::fail( 'transport:' . ( preg_match( '/^[a-z0-9_]{1,40}/', strtolower( (string) $response['error'] ), $m ) ? $m[0] : 'error' ) );
			}
			$code = (int) ( $response['code'] ?? 0 );
			if ( $code >= 300 && $code < 400 ) {
				$location = $response['headers']['location'] ?? '';
				// Several Location headers arrive as an array (WF-AUD-K-09): which one counts is unclear, so none is
				// followed; "(string)" made "Array" of it and followed "/Array".
				if ( ! is_string( $location ) || '' === $location ) {
					return self::fail( 'redirect:no_location' );
				}
				$next = self::absolute( $url, $location );
				if ( self::origin( $next ) !== self::origin( $url ) ) {
					if ( 'webhook' === $profile && in_array( $code, array( 307, 308 ), true ) ) {
						// Decision of the owner 30.11.2026: a webhook body (order data) never follows a 307/308 to another
						// origin. Permanent: the target address must be entered directly. Callers do not retry it.
						return self::fail( 'redirect:cross_origin' );
					}
					$headers = self::without_secrets( $headers );
				}
				$url = $next;
				if ( in_array( $code, array( 301, 302, 303 ), true ) && ! in_array( strtoupper( $method ), array( 'GET', 'HEAD' ), true ) ) {
					// Like browsers and RFC 9110 15.4.2/15.4.3: after POST the redirect is followed with GET, without body.
					$method  = 'GET';
					$body    = '';
					$headers = array_filter( $headers, static fn( $name ) => ! in_array( strtolower( (string) $name ), array( 'content-type', 'content-length', 'content-encoding' ), true ), ARRAY_FILTER_USE_KEY );
				}
				continue;
			}
			return array(
				'ok'    => $code >= 200 && $code < 300,
				'code'  => $code,
				'body'  => substr( (string) ( $response['body'] ?? '' ), 0, self::MAX_BYTES ),
				'error' => $code >= 200 && $code < 300 ? '' : 'http:' . $code,
			);
		}
		return self::fail( 'redirect:too_many' );
	}

	/** Hint for local n8n URLs (WF-N8N-15): the request starts on the WordPress server, not in the browser. */
	public static function local_hint( string $url ): string {
		$host = strtolower( trim( (string) wp_parse_url( $url, PHP_URL_HOST ), '[]' ) );
		if ( in_array( $host, array( 'localhost', '127.0.0.1', '::1' ), true ) ) {
			return __( '“localhost” is the WordPress server itself, not your computer. If n8n runs in a different container or on a different device, enter its name or network address (for example, the Docker service name).', 'workflow-captain' );
		}
		$ip = OutboundPolicy::normalize_ip( $host );
		if ( null !== $ip || ! str_contains( $host, '.' ) ) {
			return __( 'Private address or internal name: the connection needs an exception for exactly this host and port. The test runs from the WordPress server; the firewall, Docker network or reverse proxy must let it through.', 'workflow-captain' );
		}
		return '';
	}

	/** Error codes that a retry cannot change (environment, call or a refused redirect); callers do not retry them. */
	const PERMANENT_ERRORS = array( 'redirect:cross_origin', 'transport:no_curl', 'transport:no_pin' );

	/**
	 * Whether an error code of request() is permanent (contract 0.4.2), so add-ons keep no own list. Also true for a code
	 * with a prefix of the caller, e.g. "webhook:redirect:cross_origin".
	 */
	public static function permanent( string $error ): bool {
		foreach ( self::PERMANENT_ERRORS as $code ) {
			if ( $error === $code || str_ends_with( $error, ':' . $code ) ) {
				return true;
			}
		}
		return false;
	}

	/** Headers that carry no secret and may follow a redirect to another origin (everything else is dropped). */
	const CROSS_ORIGIN_HEADERS = array( 'accept', 'accept-language', 'content-type', 'content-length', 'content-encoding', 'user-agent' );

	/**
	 * Headers for a redirect to another origin: only the harmless ones of CROSS_ORIGIN_HEADERS. An allowlist, because
	 * signatures and keys come under many names (X-Webhook-Hmac, X-Hub-Sig, X-Access …; recheck after the final review).
	 *
	 * @param array<string,string> $headers
	 * @return array<string,string>
	 */
	public static function without_secrets( array $headers ): array {
		return array_filter( $headers, static fn( $name ) => in_array( strtolower( (string) $name ), self::CROSS_ORIGIN_HEADERS, true ), ARRAY_FILTER_USE_KEY );
	}

	/** Scheme, host and port of a URL (default port filled in), for the same-origin test of redirects. */
	private static function origin( string $url ): string {
		$p      = wp_parse_url( $url );
		$scheme = strtolower( (string) ( $p['scheme'] ?? '' ) );
		$port   = (int) ( $p['port'] ?? ( 'https' === $scheme ? 443 : 80 ) );
		return $scheme . '://' . strtolower( (string) ( $p['host'] ?? '' ) ) . ':' . $port;
	}

	private static function absolute( string $base, string $location ): string {
		if ( preg_match( '#^https?://#i', $location ) ) {
			return $location;
		}
		$b = wp_parse_url( $base );
		if ( str_starts_with( $location, '//' ) ) {
			// Scheme-relative ("//host/path", RFC 3986 4.2): another host with the scheme of the base.
			return $b['scheme'] . ':' . $location;
		}
		$origin = $b['scheme'] . '://' . $b['host'] . ( isset( $b['port'] ) ? ':' . $b['port'] : '' );
		return str_starts_with( $location, '/' ) ? $origin . $location : $origin . '/' . ltrim( $location, '/' );
	}

	private static function fail( string $error ): array {
		return array(
			'ok'    => false,
			'code'  => 0,
			'body'  => '',
			'error' => $error,
		);
	}

	/**
	 * Whether this PHP can pin a request to the checked IPs: cURL with CURLOPT_RESOLVE (and SSL for HTTPS).
	 *
	 * @param callable(string):bool|null $exists function_exists, replaceable in tests.
	 */
	public static function can_pin( bool $https, ?callable $exists = null ): bool {
		$exists = $exists ?? 'function_exists';
		if ( ! $exists( 'curl_init' ) || ! $exists( 'curl_exec' ) || ! $exists( 'curl_version' ) || ! defined( 'CURLOPT_RESOLVE' ) ) {
			return false;
		}
		if ( $https ) {
			$version = curl_version();
			return is_array( $version ) && ( (int) ( $version['features'] ?? 0 ) & CURL_VERSION_SSL ) > 0;
		}
		return true;
	}

	/**
	 * Default transport: WordPress HTTP API, pinned to the checked IPs. Without cURL the request is refused
	 * ("no_curl"): the fsockopen transport would resolve the name again, so the checked IP would not be the one used.
	 */
	public static function wp_transport( string $url, array $args ): array {
		$host  = (string) wp_parse_url( $url, PHP_URL_HOST );
		$https = 'https' === strtolower( (string) wp_parse_url( $url, PHP_URL_SCHEME ) );
		$port  = (int) ( wp_parse_url( $url, PHP_URL_PORT ) ?: ( $https ? 443 : 80 ) ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- no port, false or 0 in the URL all mean the default port.
		if ( array() === (array) ( $args['pin'] ?? array() ) ) {
			return array( 'error' => 'no_pin' );
		}
		if ( ! self::can_pin( $https ) ) {
			return array( 'error' => 'no_curl' );
		}
		$pinned = false;
		$pin    = static function ( $handle ) use ( $host, $port, $args, &$pinned ): void {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- inside http_api_curl of the WordPress HTTP API: pins the IP that was checked (SSRF).
			curl_setopt( $handle, CURLOPT_RESOLVE, array_map( static fn( $ip ) => $host . ':' . $port . ':' . ( str_contains( $ip, ':' ) ? '[' . $ip . ']' : $ip ), $args['pin'] ) );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- inside http_api_curl: no proxy, the pinned IP is the checked one.
			curl_setopt( $handle, CURLOPT_PROXY, '' ); // No proxy: the pinned IP is the one that was checked.
			$pinned = true;
		};
		// Should another transport be chosen after all (a filter, a changed Requests), stop it before it connects.
		$refused = false;
		$refuse  = static function () use ( &$refused ): void {
			$refused = true;
			throw new \WpOrg\Requests\Exception( 'no_curl', 'no_curl' );
		};
		add_action( 'http_api_curl', $pin );
		add_action( 'requests-fsockopen.before_request', $refuse );
		try {
			$response = wp_remote_request( $url, array_diff_key( $args, array( 'pin' => 1 ) ) + array( 'sslverify' => true ) );
		} finally {
			remove_action( 'http_api_curl', $pin );
			remove_action( 'requests-fsockopen.before_request', $refuse );
		}
		if ( $refused || ( ! $pinned && ! is_wp_error( $response ) ) ) {
			// Nothing pinned: the answer may come from a host that was never checked; it is not used.
			return array( 'error' => 'no_curl' );
		}
		if ( is_wp_error( $response ) ) {
			return array( 'error' => (string) $response->get_error_code() );
		}
		$location = wp_remote_retrieve_header( $response, 'location' );
		return array(
			'code'    => (int) wp_remote_retrieve_response_code( $response ),
			// An array when the answer has several Location headers; request() follows none of them (WF-AUD-K-09).
			'headers' => array( 'location' => is_array( $location ) ? array_values( array_map( 'strval', $location ) ) : (string) $location ),
			'body'    => (string) wp_remote_retrieve_body( $response ),
		);
	}
}
