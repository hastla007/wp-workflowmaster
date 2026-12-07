<?php
/**
 * The WordPress side of bin/e2e/n8n-remote-check.sh (WF-N8N-12): sends the same signed envelope through the real
 * Security\SafeHttp of Workflow Captain, from the server that will send in production. Not shipped (/bin is
 * export-ignore). Needs only the free core; Workflow Captain Pro sends through the same class.
 *
 *     wp eval-file bin/e2e/n8n-remote-safehttp.php
 *
 * Reads N8N_URL, N8N_WEBHOOK_PATH, N8N_HEADER_NAME, N8N_HEADER_VALUE, N8N_HMAC_SECRET, N8N_LOCAL and RESULTS from the
 * environment; secrets never appear in the output or the results file.
 *
 * @package WorkflowCaptain
 */

defined( 'ABSPATH' ) || exit;

use WorkflowCaptain\Security\OutboundPolicy;
use WorkflowCaptain\Security\SafeHttp;

$r_base    = rtrim( (string) getenv( 'N8N_URL' ), '/' );
$r_url     = $r_base . '/webhook/' . trim( (string) ( getenv( 'N8N_WEBHOOK_PATH' ) ?: 'workflow-captain-woocommerce-order-paid' ), '/' );
$r_value   = (string) getenv( 'N8N_HEADER_VALUE' );
$r_secret  = (string) ( getenv( 'N8N_HMAC_SECRET' ) ?: bin2hex( random_bytes( 32 ) ) );
$r_local   = '1' === getenv( 'N8N_LOCAL' );
$r_results = (string) ( getenv( 'RESULTS' ) ?: sys_get_temp_dir() . '/n8n-remote-results.jsonl' );

$r_rec = static function ( string $id, string $name, string $result, $detail = '' ) use ( $r_results, $r_value, $r_secret ): void {
	$detail = is_string( $detail ) ? $detail : (string) wp_json_encode( $detail, JSON_UNESCAPED_SLASHES );
	foreach ( array( $r_value, $r_secret ) as $s ) {
		if ( strlen( $s ) >= 4 ) {
			$detail = str_replace( $s, '***', $detail );
		}
	}
	$row = array( 'id' => $id, 'name' => $name, 'result' => $result, 'detail' => mb_substr( $detail, 0, 700 ) );
	file_put_contents( $r_results, wp_json_encode( $row, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) . "\n", FILE_APPEND );
	printf( "%-4s %s - %s%s\n", $result, $id, $name, '' !== $row['detail'] ? ' :: ' . $row['detail'] : '' );
};

if ( '' === $r_base || ! class_exists( SafeHttp::class ) ) {
	$r_rec( 'w0', 'WordPress side: needs N8N_URL and an active Workflow Captain', 'FAIL', class_exists( SafeHttp::class ) ? 'N8N_URL missing' : 'SafeHttp missing' );
	return;
}

$r_http  = new SafeHttp( new OutboundPolicy() );
$r_parts = wp_parse_url( $r_url );
$r_port  = (int) ( $r_parts['port'] ?? ( 'https' === ( $r_parts['scheme'] ?? '' ) ? 443 : 80 ) );
// Local run: the exception of one n8n connection (host, port, CIDR of the resolved addresses, HTTP allowed).
$r_exc = $r_local ? array(
	'allow_private' => true,
	'allow_http'    => true,
	'host'          => strtolower( (string) ( $r_parts['host'] ?? '' ) ),
	'port'          => $r_port,
	'cidr'          => array_map(
		static fn( $ip ) => $ip . ( str_contains( $ip, ':' ) ? '/128' : '/32' ),
		null !== OutboundPolicy::normalize_ip( (string) ( $r_parts['host'] ?? '' ) ) ? array( OutboundPolicy::normalize_ip( (string) $r_parts['host'] ) ) : OutboundPolicy::resolve( (string) ( $r_parts['host'] ?? '' ) )
	),
) : array();

$r_web = $r_http->allowed( 'webhook', $r_url );
$r_n8n = $r_http->allowed( 'n8n', $r_url, $r_exc );
if ( $r_local ) {
	$r_rec( 'w1', 'SafeHttp: n8n profile with the local exception accepts the target; webhook profile refuses it (expected for a local n8n)', $r_n8n['ok'] && ! $r_web['ok'] ? 'PASS' : 'FAIL', array( 'n8n' => $r_n8n['reason'], 'webhook' => $r_web['reason'] ) );
} else {
	$r_rec( 'w1', 'SafeHttp: target allowed without any exception (webhook profile: public HTTPS; n8n profile without private exception)', $r_web['ok'] && $r_n8n['ok'] ? 'PASS' : 'FAIL', array( 'webhook' => $r_web['reason'], 'n8n' => $r_n8n['reason'], 'ips' => $r_web['ips'] ) );
}

if ( '' === $r_value ) {
	$r_rec( 'w2', 'SafeHttp delivery needs N8N_HEADER_VALUE', 'SKIP' );
	return;
}
$r_env  = array(
	'specversion'    => '1.0',
	'id'             => wp_generate_uuid4(),
	'type'           => 'woocommerce.order.paid',
	'source'         => 'workflow-captain',
	'time'           => gmdate( 'Y-m-d\TH:i:s\Z' ),
	'correlation_id' => wp_generate_uuid4(),
	'subject'        => array( 'type' => 'order', 'id' => '1001' ),
	'data'           => array( 'currency' => 'EUR', 'total_minor' => 4900, 'payment_method' => 'bacs', 'item_count' => 2 ),
);
$r_body = (string) wp_json_encode( $r_env, JSON_UNESCAPED_SLASHES );
$r_ts   = (string) time();
$r_nc   = bin2hex( random_bytes( 16 ) );
$r_head = array(
	'Content-Type'                 => 'application/json',
	(string) ( getenv( 'N8N_HEADER_NAME' ) ?: 'X-WFC-Token' ) => $r_value,
	'X-Workflow-Captain-Event-Id'  => $r_env['id'],
	'X-Workflow-Captain-Timestamp' => $r_ts,
	'X-Workflow-Captain-Nonce'     => $r_nc,
	'X-Workflow-Captain-Signature' => hash_hmac( 'sha256', $r_ts . '.' . $r_nc . '.' . $r_body, $r_secret ),
);
$r_t0  = microtime( true );
$r_res = $r_http->request( 'n8n', 'POST', $r_url, $r_head, $r_body, $r_exc );
$r_s   = round( microtime( true ) - $r_t0, 2 );
$r_rec( 'w2', 'SafeHttp from this WordPress (pinned IP, 10 s limit, no redirect to another origin): delivery accepted by n8n (ok:200)', $r_res['ok'] && 200 === $r_res['code'] ? 'PASS' : 'FAIL', array( 'code' => $r_res['code'], 'error' => $r_res['error'], 'seconds' => $r_s ) );
$r_bad = $r_http->request( 'n8n', 'POST', $r_url, array( 'Content-Type' => 'application/json' ), $r_body, $r_exc );
$r_rec( 'w3', 'SafeHttp without the auth header: refused by n8n with a fixed code (http:401/403, permanent)', in_array( $r_bad['error'], array( 'http:401', 'http:403' ), true ) ? 'PASS' : 'FAIL', array( 'code' => $r_bad['code'], 'error' => $r_bad['error'] ) );
