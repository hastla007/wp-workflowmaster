<?php
/**
 * Plugin Name: E2E HTTPS client helpers (test site only, never ship)
 * Client site of bin/e2e/https-update.sh. Lets the site talk to the local test shop https://shop.test over real TLS:
 *
 * - Trust: requests to shop.test verify the server certificate against the test CA only (E2E_HTTPS_CA, created by the
 *   script with openssl). `sslverify` is never touched; every other host keeps the WordPress CA bundle.
 * - shop.test resolves to 127.0.0.1 (line in /etc/hosts, set and removed by the script). wp_safe_remote_*() refuses
 *   loopback addresses; only this one host is let through `http_request_host_is_external`. A real shop has a public
 *   address and needs neither.
 * - wordpress.org is not reachable from the test container. WordPress asks the "Update URI" hosts only after a
 *   successful answer from api.wordpress.org (wp_update_plugins() stops otherwise), so the plugin update check of
 *   wordpress.org gets an empty offline answer ("nothing to update"). Nothing else is faked: the request to
 *   https://shop.test is real.
 */

defined( 'ABSPATH' ) || exit;

/** Whether a URL addresses the test shop. */
function e2e_https_is_shop( $url ): bool {
	return 'shop.test' === strtolower( (string) wp_parse_url( (string) $url, PHP_URL_HOST ) );
}

add_filter(
	'http_request_args',
	static function ( $args, $url ) {
		if ( e2e_https_is_shop( $url ) && defined( 'E2E_HTTPS_CA' ) ) {
			$args['sslcertificates'] = E2E_HTTPS_CA; // The test CA only (not appended to the system bundle).
		}
		return $args;
	},
	PHP_INT_MAX,
	2
);

add_filter(
	'http_request_host_is_external',
	static function ( $external, $host ) {
		return $external || 'shop.test' === strtolower( (string) $host );
	},
	10,
	2
);

add_filter(
	'pre_http_request',
	static function ( $pre, $args, $url ) {
		if ( 1 === preg_match( '#^https?://api\.wordpress\.org/plugins/update-check/#', (string) $url ) ) {
			return array(
				'headers'  => array(),
				'body'     => wp_json_encode( array( 'plugins' => array(), 'translations' => array(), 'no_update' => array() ) ),
				'response' => array( 'code' => 200, 'message' => 'OK' ),
				'cookies'  => array(),
				'filename' => null,
			);
		}
		if ( 1 === preg_match( '#^https?://(api|downloads)\.wordpress\.org/#', (string) $url ) ) {
			return new WP_Error( 'e2e_offline', 'wordpress.org is not reachable from the test site' );
		}
		return $pre;
	},
	10,
	3
);

// Checksum test (option e2e_https_tamper): one byte is appended to a package the shop streamed, after the verified TLS
// transfer, so the SHA-256 check of the license client must refuse it.
add_filter(
	'http_response',
	static function ( $response, $args, $url ) {
		if ( e2e_https_is_shop( $url ) && get_option( 'e2e_https_tamper' ) && ! empty( $args['stream'] ) && ! empty( $args['filename'] ) && str_contains( (string) $url, '/packages/' ) && 200 === wp_remote_retrieve_response_code( $response ) ) {
			file_put_contents( $args['filename'], 'x', FILE_APPEND );
		}
		return $response;
	},
	10,
	3
);

// Records every request to the test shop with its TLS settings, so the run can show what was verified.
add_action(
	'http_api_debug',
	static function ( $response, $context, $class, $args, $url ) {
		if ( ! e2e_https_is_shop( $url ) || ! defined( 'E2E_HTTPS_LOG' ) ) {
			return;
		}
		$row = array(
			'time'       => gmdate( 'c' ),
			'url'        => preg_replace( '#(/download/|/packages/|token=)[^/?&]+#', '$1…', (string) $url ),
			'method'     => $args['method'] ?? 'GET',
			'sslverify'  => $args['sslverify'] ?? null,
			'ca'         => basename( (string) ( $args['sslcertificates'] ?? '' ) ),
			'stream'     => ! empty( $args['stream'] ),
			'result'     => is_wp_error( $response ) ? 'error: ' . $response->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $response ),
		);
		file_put_contents( E2E_HTTPS_LOG, wp_json_encode( $row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n", FILE_APPEND | LOCK_EX );
	},
	10,
	5
);
