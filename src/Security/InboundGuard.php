<?php
/**
 * Check of inbound requests for webhooks and n8n (WF-SEC-03, WF-CONNECTOR-06, WF-N8N-05/06). One order for every
 * entry point, so no route forgets a step:
 *
 *   1. size of the raw body (before anything is parsed)
 *   2. connection exists, is active and not revoked
 *   3. timestamp within the window (default ±300 s)
 *   4. HMAC-SHA256 over "timestamp.nonce.raw body" with the secret of the connection, compared in constant time
 *   5. rate limit per connection (fixed window), counted only for correctly signed requests
 *   6. nonce not seen before within the window (replay)
 *   7. trigger on the allowlist of the connection
 *
 * Failed checks 3 and 4 are counted on their own (per connection and, when the route passes it, per client IP):
 * past the limit they are answered with "too_many_failures" (429). They never use up the quota of the real sender,
 * so a stranger without the secret cannot lock a connection out.
 *
 * Every refusal is a fixed code; nothing of the request is echoed back or logged.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Security;

defined( 'ABSPATH' ) || exit;

final class InboundGuard {

	const MAX_BYTES = 65536;
	const WINDOW    = 300;
	const RATE      = 60;

	/**
	 * @param callable(string):?array $connection Connection by key: array{secret:string,active:bool,triggers:string[],rate?:int} or null.
	 * @param callable(string,int):bool $remember Stores a value for N seconds; returns false when it was already stored.
	 * @param callable(string,int):int  $count    Increments a counter that expires after N seconds; returns the new value.
	 */
	public function __construct( private $connection, private $remember, private $count ) {}

	/** Signature a sender sends in the header (lowercase hex). */
	public static function sign( string $secret, int $timestamp, string $nonce, string $body ): string {
		return hash_hmac( 'sha256', $timestamp . '.' . $nonce . '.' . $body, $secret );
	}

	/**
	 * @param array{connection:string,timestamp:string,nonce:string,signature:string,trigger:string,ip?:string} $h Values of the request headers; `ip` (optional) is the client address for counting failures.
	 * @return array{ok:bool,reason:string,status:int}
	 */
	public function check( array $h, string $raw_body, int $now ): array {
		if ( strlen( $raw_body ) > self::MAX_BYTES ) {
			return self::deny( 'too_large', 413 );
		}
		$key = (string) ( $h['connection'] ?? '' );
		$c   = preg_match( '/^[a-z0-9-]{3,64}$/', $key ) ? ( $this->connection )( $key ) : null;
		if ( ! is_array( $c ) || empty( $c['active'] ) || ! is_string( $c['secret'] ?? null ) || '' === $c['secret'] ) {
			return self::deny( 'unknown_connection', 401 );
		}
		$limit = (int) ( $c['rate'] ?? self::RATE );
		$ts    = (string) ( $h['timestamp'] ?? '' );
		if ( ! ctype_digit( $ts ) || abs( $now - (int) $ts ) > self::WINDOW ) {
			return $this->failed( $key, $h, $now, $limit, 'stale_timestamp' );
		}
		$nonce = (string) ( $h['nonce'] ?? '' );
		if ( ! preg_match( '/^[A-Za-z0-9_-]{16,64}$/', $nonce ) ) {
			return $this->failed( $key, $h, $now, $limit, 'invalid_nonce' );
		}
		if ( ! hash_equals( self::sign( $c['secret'], (int) $ts, $nonce, $raw_body ), strtolower( (string) ( $h['signature'] ?? '' ) ) ) ) {
			return $this->failed( $key, $h, $now, $limit, 'bad_signature' );
		}
		// Only after a valid signature, so a stranger cannot burn nonces of the sender; before the quota, so the replay
		// of one captured request cannot use the quota up either (recheck after the final review, P4 A).
		if ( ! ( $this->remember )( 'nonce:' . $key . ':' . $nonce, 2 * self::WINDOW ) ) {
			return self::deny( 'replay', 409 );
		}
		// The quota of the connection counts only new, correctly signed requests: strangers cannot use it up.
		if ( ( $this->count )( 'rate:' . $key . ':' . intdiv( $now, 60 ), 60 ) > $limit ) {
			return self::deny( 'rate_limited', 429 );
		}
		if ( ! in_array( (string) ( $h['trigger'] ?? '' ), (array) ( $c['triggers'] ?? array() ), true ) ) {
			return self::deny( 'trigger_not_allowed', 403 );
		}
		return array(
			'ok'     => true,
			'reason' => '',
			'status' => 202,
		);
	}

	/** A failed timestamp or signature check: counted apart from the quota of the sender, 429 past the limit. */
	private function failed( string $key, array $h, int $now, int $limit, string $reason ): array {
		$ip = is_string( $h['ip'] ?? null ) ? substr( $h['ip'], 0, 64 ) : '';
		if ( ( $this->count )( 'fail:' . $key . ':' . $ip . ':' . intdiv( $now, 60 ), 60 ) > $limit ) {
			return self::deny( 'too_many_failures', 429 );
		}
		return self::deny( $reason, 401 );
	}

	private static function deny( string $reason, int $status ): array {
		return array(
			'ok'     => false,
			'reason' => $reason,
			'status' => $status,
		);
	}

	/**
	 * Remembers a nonce for WordPress, atomically (two equal requests at the same time: only one gets true).
	 * With a persistent object cache wp_cache_add(); else one insert into the options table, whose unique
	 * option_name decides. The rows are stored like a transient (`_transient_workflow_captain_in_*` with its
	 * timeout), so WordPress removes them when they have expired and the uninstall removes them with the plugin's
	 * other transients.
	 */
	public static function wp_remember( string $key, int $ttl ): bool {
		$name = 'workflow_captain_in_' . md5( $key );
		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			return (bool) wp_cache_add( $name, 1, 'workflow_captain', $ttl );
		}
		global $wpdb;
		$now     = time();
		$timeout = '_transient_timeout_' . $name;
		// An expired entry may be taken again; the condition on the value keeps a fresh entry of a parallel request.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND CAST(option_value AS SIGNED) < %d", $timeout, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- atomic replay check, no cache by design.
		$errors = $wpdb->suppress_errors( true );
		$added  = $wpdb->insert(
			$wpdb->options,
			array(
				'option_name'  => $timeout,
				'option_value' => (string) ( $now + $ttl ),
				'autoload'     => 'off',
			)
		); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- the unique option_name makes this the atomic test.
		if ( false !== $added ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", '_transient_' . $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- value row of an expired entry.
			$wpdb->insert(
				$wpdb->options,
				array(
					'option_name'  => '_transient_' . $name,
					'option_value' => '1',
					'autoload'     => 'off',
				)
			); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- value row, so WordPress' cleanup of expired transients finds the pair.
		}
		$wpdb->suppress_errors( $errors );
		return false !== $added;
	}

	/** Counter for WordPress (fixed window): wp_cache_incr() with a persistent object cache, else a transient. */
	public static function wp_count( string $key, int $ttl ): int {
		$name = 'workflow_captain_rl_' . md5( $key );
		if ( function_exists( 'wp_using_ext_object_cache' ) && wp_using_ext_object_cache() ) {
			wp_cache_add( $name, 0, 'workflow_captain', $ttl );
			return (int) wp_cache_incr( $name, 1, 'workflow_captain' );
		}
		$n = (int) get_transient( $name ) + 1;
		set_transient( $name, $n, $ttl );
		return $n;
	}
}
