<?php
/**
 * Tests of src/Security (included by tests/run.php).
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Security\OutboundPolicy;

$dns = array(
	'hooks.example.com'  => array( '93.184.216.34' ),
	'rebind.example.com' => array( '93.184.216.34', '10.0.0.5' ),
	'n8n.lan'            => array( '192.168.1.20' ),
	'meta.example.com'   => array( '169.254.169.254' ),
	'v6.example.com'     => array( '2606:4700::6810:84e5' ),
	'v6local.example'    => array( 'fd12::1' ),
);
$policy = new OutboundPolicy( fn( $h ) => $dns[ $h ] ?? array() );
$deny   = static fn( string $url, string $reason, array $ex = array() ) => $policy->check( $url, $ex )['reason'] === $reason;

check( 'SEC-01 public https target allowed', $policy->check( 'https://hooks.example.com/x' )['ok'] );
check( 'SEC-01 public IPv6 target allowed', $policy->check( 'https://v6.example.com/x' )['ok'] );
check( 'SEC-01 plain http to public target refused', $deny( 'http://hooks.example.com/x', 'https_required' ) );
check( 'SEC-01 other scheme refused', $deny( 'file:///etc/passwd', 'invalid_url' ) || $deny( 'file:///etc/passwd', 'scheme_not_allowed' ) );
check( 'SEC-01 gopher refused', $deny( 'gopher://hooks.example.com/', 'scheme_not_allowed' ) );
check( 'SEC-01 credentials in URL refused', $deny( 'https://u:p@hooks.example.com/', 'credentials_in_url' ) );
check( 'SEC-01 loopback refused', $deny( 'https://127.0.0.1/', 'private_address' ) );
check( 'SEC-01 localhost name without DNS refused', $deny( 'https://localhost/', 'unresolvable' ) );
check( 'SEC-01 private network refused', $deny( 'https://n8n.lan/', 'private_address' ) );
check( 'SEC-01 IPv6 unique local refused', $deny( 'https://v6local.example/', 'private_address' ) );
check( 'SEC-01 IPv6 loopback refused', $deny( 'https://[::1]/', 'private_address' ) );
check( 'SEC-01 decimal IP form refused', $deny( 'https://2130706433/', 'private_address' ) );
check( 'SEC-01 hex IP form refused', $deny( 'https://0x7f000001/', 'private_address' ) );
check( 'SEC-01 octal IP form refused', $deny( 'https://0177.0.0.1/', 'private_address' ) );
check( 'SEC-01 short IP form refused', $deny( 'https://127.1/', 'private_address' ) );
check( 'SEC-01 IPv4-mapped IPv6 refused', $deny( 'https://[::ffff:127.0.0.1]/', 'private_address' ) );
check( 'SEC-01 DNS answer with one private address refused (rebinding)', $deny( 'https://rebind.example.com/', 'private_address' ) );
check( 'SEC-01 metadata address refused', $deny( 'https://169.254.169.254/latest/', 'metadata_address' ) );
check( 'SEC-01 metadata by name refused', $deny( 'https://meta.example.com/', 'metadata_address' ) );
$ex = array( 'allow_private' => true, 'host' => 'n8n.lan', 'port' => 5678, 'cidr' => array( '192.168.1.0/24' ) );
check( 'SEC-01 local n8n with exception allowed, also over http', $policy->check( 'http://n8n.lan:5678/webhook/x', $ex )['ok'] );
check( 'SEC-01 exception is bound to the port', $deny( 'http://n8n.lan:8080/', 'exception_not_for_this_target', $ex ) );
check( 'SEC-01 exception is bound to the host', $deny( 'http://127.0.0.1:5678/', 'exception_not_for_this_target', $ex ) );
check( 'SEC-01 exception is bound to the CIDR', $deny( 'http://n8n.lan:5678/', 'address_outside_exception', array( 'cidr' => array( '10.0.0.0/8' ) ) + $ex ) );
check( 'SEC-01 metadata stays blocked with an exception', $deny( 'http://169.254.169.254:80/', 'metadata_address', array( 'allow_private' => true, 'host' => '169.254.169.254', 'port' => 80, 'cidr' => array( '0.0.0.0/0' ) ) ) );
// WF-AUD-K-10: NAT64 for local use, and IPv4 addresses embedded in NAT64, 6to4, Teredo and IPv4-compatible IPv6.
check( 'K-10 NAT64 local-use prefix 64:ff9b:1::/48 is not public', $deny( 'https://[64:ff9b:1::1]/', 'private_address' ) );
check( 'K-10 metadata through NAT64 is refused as metadata, also with an exception', $deny( 'https://[64:ff9b::a9fe:a9fe]/', 'metadata_address' ) && $deny( 'http://[64:ff9b::a9fe:a9fe]:80/', 'metadata_address', array( 'allow_private' => true, 'host' => '64:ff9b::a9fe:a9fe', 'port' => 80, 'cidr' => array( '::/0' ) ) ) );
check( 'K-10 metadata through the local NAT64 prefix (/48 and /96 layout) stays blocked with an exception', $deny( 'http://[64:ff9b:1:a9fe:a9:fe00::]:80/', 'metadata_address', array( 'allow_private' => true, 'host' => '64:ff9b:1:a9fe:a9:fe00::', 'port' => 80, 'cidr' => array( '::/0' ) ) ) && $deny( 'http://[64:ff9b:1::a9fe:a9fe]:80/', 'metadata_address', array( 'allow_private' => true, 'host' => '64:ff9b:1::a9fe:a9fe', 'port' => 80, 'cidr' => array( '::/0' ) ) ) );
check( 'K-10 6to4 with a metadata or private IPv4 refused, with a public one allowed', $deny( 'https://[2002:a9fe:a9fe::1]/', 'metadata_address' ) && $deny( 'https://[2002:7f00:1::1]/', 'private_address' ) && $policy->check( 'https://[2002:5db8:d822::1]/' )['ok'] );
check( 'K-10 Teredo with an obscured private client refused', $deny( 'https://[2001:0:5db8:d822::80ff:fefe]/', 'private_address' ) && $deny( 'https://[2001:0:5db8:d822:0:0:5601:5601]/', 'metadata_address' ) );
check( 'K-10 IPv4-compatible IPv6 carrying loopback refused', $deny( 'https://[::7f00:1]/', 'private_address' ) );
check( 'K-10 embedded IPv4 read correctly', array( '169.254.169.254' ) === OutboundPolicy::embedded_ipv4( '64:ff9b::a9fe:a9fe' ) && array( '93.184.216.34' ) === OutboundPolicy::embedded_ipv4( '2002:5db8:d822::1' ) && array( '93.184.216.34', '127.0.1.1' ) === OutboundPolicy::embedded_ipv4( '2001:0:5db8:d822::80ff:fefe' ) && array() === OutboundPolicy::embedded_ipv4( '2606:4700::6810:84e5' ) && array() === OutboundPolicy::embedded_ipv4( '10.0.0.1' ) );
check( 'SEC-01 CIDR match IPv6', OutboundPolicy::in_cidr( 'fe80::1', 'fe80::/10' ) && ! OutboundPolicy::in_cidr( '2001:db9::1', '2001:db8::/32' ) );
check( 'SEC-01 checked IPs are returned for pinning', array( '93.184.216.34' ) === $policy->check( 'https://hooks.example.com/' )['ips'] );

// ----- Vault (WF-SEC-02) ---------------------------------------------------------------------------------------

use WorkflowCaptain\Security\Redact;
use WorkflowCaptain\Security\Vault;

$vault  = new Vault( str_repeat( 'ab', 32 ) );
$stored = $vault->encrypt( 'geheimes-token-123', 'connection:1:7:token' );
check( 'SEC-02 vault available with a key', $vault->available() );
check( 'SEC-02 ciphertext has the format and hides the value', str_starts_with( $stored, 'wcv1:' ) && ! str_contains( $stored, 'geheim' ) );
check( 'SEC-02 decrypts in the same context', 'geheimes-token-123' === $vault->decrypt( $stored, 'connection:1:7:token' ) );
check( 'SEC-02 other connection cannot decrypt', null === $vault->decrypt( $stored, 'connection:1:8:token' ) );
check( 'SEC-02 other site cannot decrypt', null === $vault->decrypt( $stored, 'connection:2:7:token' ) );
check( 'SEC-02 other key cannot decrypt (key lost or changed)', null === ( new Vault( 'other' ) )->decrypt( $stored, 'connection:1:7:token' ) );
check( 'SEC-02 tampered value is refused', null === $vault->decrypt( substr( $stored, 0, -2 ) . 'AA', 'connection:1:7:token' ) );
$rotated = new Vault( 'new-key', str_repeat( 'ab', 32 ) );
check( 'SEC-02 rotation: old values readable with the previous key', 'geheimes-token-123' === $rotated->decrypt( $stored, 'connection:1:7:token' ) );
$re = $rotated->reencrypt( $stored, 'connection:1:7:token' );
check( 'SEC-02 rotation: re-encrypted with the new key', null !== $re && 'geheimes-token-123' === ( new Vault( 'new-key' ) )->decrypt( $re, 'connection:1:7:token' ) );
check( 'SEC-02 rotation: current values need no re-encryption', null === $rotated->reencrypt( $re, 'connection:1:7:token' ) );
check( 'SEC-02 no key means not available', ! ( new Vault( '' ) )->available() );
check( 'SEC-02 decrypted values are scrubbed from text', 'Fehler bei [redacted] beim Senden' === Redact::scrub( 'Fehler bei geheimes-token-123 beim Senden' ) );
Redact::reset();

// ----- Adapter kit self-test (WF-SPEC-13) ----------------------------------------------------------------------

require __DIR__ . '/adapter-kit/AdapterConformance.php';
use WorkflowCaptain\AdapterKit\AdapterConformance as Kit;

$kit_adapter = new TestAdapter();
$good        = array( 'type' => 'pass.ticket.checked_in', 'subject' => array( 'type' => 'ticket', 'id' => '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'id_kind' => 'public' ), 'data' => array( 'checkin_source' => 'scanner', 'device_id' => 4 ), 'actor_user_id' => 17, 'discriminator' => 'scan-1' );
check( 'kit: a clean event passes', array() === Kit::check_event( $kit_adapter, $good ) );
$leak = $good;
$leak['data']['checkin_source'] = 'Grund: ' . Kit::MARKERS['freetext'];
check( 'kit: A-3 finds a marker hidden in another string', array() !== Kit::check_event( $kit_adapter, $leak ) );
$extra = $good;
$extra['data']['seat'] = 'A12';
check( 'kit: R-5.2 finds a field outside the allow-list', in_array( 'R-5.2: field not on the allow-list of pass.ticket.checked_in: seat', Kit::check_event( $kit_adapter, $extra ), true ) );
$aff = array( 'type' => 'affiliate.commission.approved', 'subject' => array( 'type' => 'commission', 'id' => '1', 'id_kind' => 'record' ), 'data' => array(), 'actor_user_id' => 3, 'discriminator' => 'x' );
check( 'kit: actor_user_id refused where the catalog says none', array() !== Kit::check_event( new TestAdapter( 'affiliate-captain', '1.4.0' ), $aff ) );
check( 'kit: A-7 detects equal keys for two real events', array() !== Kit::check_idempotency( $good, $good, $good ) && array() === Kit::check_idempotency( $good, $good, array( 'discriminator' => 'scan-2' ) + $good ) );
check( 'kit: A-5 detects an escaping exception', array() !== Kit::check_callback_isolated( function () { throw new RuntimeException( 'x' ); }, array() ) );
check( 'kit: A-4 detects excluded and foreign hooks', 2 === count( Kit::check_hooks( 'wp-license', array( 'wplc/license_issued', 'wplc/license_owner_changed', 'wplc/license_status_changed' ), array( 'wplc/license_issued' ) ) ) );
$gate = static fn( ?string $v ) => null !== $v && version_compare( $v, '1.1.0', '>=' ) && (int) $v < 2;
check( 'kit: A-8 accepts a correct contract gate', array() === Kit::check_contract_gate( $gate, '1.1.0', 1 ) );
check( 'kit: A-8 detects a gate that ignores the MAJOR', array() !== Kit::check_contract_gate( static fn( $v ) => null !== $v, '1.1.0', 1 ) );
check( 'kit: A-9 detects forbidden commands', array( 'A-9: forbidden command offered: affiliate.payout.complete' ) === Kit::check_commands( array( 'notify.admin', 'voucher.void', 'affiliate.payout.complete' ) ) );

// ----- WF-BUILDER-09: contrast of the builder colours (WCAG 2.1) -----------------------------------------------

function wfc_luminance( string $hex ): float {
	$hex = ltrim( $hex, '#' );
	if ( 3 === strlen( $hex ) ) {
		$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
	}
	$c = array_map( static function ( $v ) {
		$v = hexdec( $v ) / 255;
		return $v <= 0.03928 ? $v / 12.92 : ( ( $v + 0.055 ) / 1.055 ) ** 2.4;
	}, str_split( $hex, 2 ) );
	return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}
function wfc_contrast( string $a, string $b ): float {
	$l = array( wfc_luminance( $a ), wfc_luminance( $b ) );
	return ( max( $l ) + 0.05 ) / ( min( $l ) + 0.05 );
}
$css = file_get_contents( WORKFLOW_CAPTAIN_PATH . 'assets/css/builder.css' );
preg_match_all( '/\.wfc-node(?:-(\w+))? rect \{ fill: (#[0-9a-f]{3,6}); stroke: (#[0-9a-f]{3,6})/', $css, $nodes, PREG_SET_ORDER );
$text   = array( 'title' => '#1d2327', 'id' => '#50575e' );
preg_match( '/\.wfc-node-title \{[^}]*fill: (#[0-9a-f]{6})/', $css, $m );
$text['title'] = $m[1];
preg_match( '/\.wfc-node-id \{[^}]*fill: (#[0-9a-f]{6})/', $css, $m );
$text['id'] = $m[1];
preg_match( '/\.wfc-canvas-wrap \{[^}]*background: (#[0-9a-f]{6})/', $css, $m );
$canvas = $m[1];
check( 'contrast: node styles found in builder.css', count( $nodes ) >= 6 );
$low = array();
foreach ( $nodes as $n ) {
	foreach ( $text as $what => $colour ) {
		if ( wfc_contrast( $colour, $n[2] ) < 4.5 ) {
			$low[] = $what . ' on ' . ( $n[1] ?: 'node' ) . ' ' . round( wfc_contrast( $colour, $n[2] ), 2 );
		}
	}
	if ( wfc_contrast( $n[3], $canvas ) < 3 ) {
		$low[] = 'border of ' . ( $n[1] ?: 'node' ) . ' ' . round( wfc_contrast( $n[3], $canvas ), 2 );
	}
}
foreach ( array( 'wfc-edge-then' => null, 'wfc-edge-else' => null ) as $class => $unused ) {
	preg_match( '/\.' . $class . ' \{ stroke: (#[0-9a-f]{6})/', $css, $m );
	if ( wfc_contrast( $m[1], $canvas ) < 3 ) {
		$low[] = $class . ' ' . round( wfc_contrast( $m[1], $canvas ), 2 );
	}
}
check( 'contrast: text at least 4.5:1, borders and edges at least 3:1' . ( $low ? ' (' . implode( '; ', $low ) . ')' : '' ), array() === $low );

// ----- WF-SEO-03 / WF-SEO-02: no front-end output, no public data surface -------------------------------------

$frontend = array(
	'wp_head', 'wp_footer', 'template_redirect', 'the_content', 'the_title', 'wp_enqueue_scripts', 'wp_robots', 'robots_txt',
	'wp_sitemaps', 'document_title_parts', 'pre_get_document_title', 'body_class', 'init_rewrite', 'rewrite_rules_array',
	'query_vars', 'parse_request', 'rest_api_init', 'wp_ajax_nopriv_',
);
$calls = array( 'register_rest_route', 'add_shortcode', 'add_rewrite_rule', 'add_rewrite_endpoint', 'register_post_type', 'wp_register_sitemap_provider' );
$hits  = array();
$it    = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WORKFLOW_CAPTAIN_PATH . 'src', FilesystemIterator::SKIP_DOTS ) );
foreach ( array_merge( iterator_to_array( $it ), array( new SplFileInfo( WORKFLOW_CAPTAIN_PATH . 'workflow-captain.php' ) ) ) as $file ) {
	$code = file_get_contents( $file->getPathname() );
	foreach ( $frontend as $hook ) {
		if ( preg_match( "/add_(action|filter)\\(\\s*'" . preg_quote( $hook, '/' ) . '/', $code ) ) {
			$hits[] = basename( $file ) . ': ' . $hook;
		}
	}
	foreach ( $calls as $call ) {
		if ( preg_match( '/\b' . $call . '\s*\(/', $code ) ) {
			$hits[] = basename( $file ) . ': ' . $call;
		}
	}
}
check( 'SEO-03 no front-end hooks, REST routes, shortcodes, rewrites, post types or sitemaps' . ( $hits ? ' (' . implode( '; ', $hits ) . ')' : '' ), array() === $hits );
// S11 / SET-WC-04: the one public address is the unsubscribe action of src/Unsubscribe.php; nothing else is open to visitors.
$nopriv = array();
foreach ( array_merge( iterator_to_array( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WORKFLOW_CAPTAIN_PATH . 'src', FilesystemIterator::SKIP_DOTS ) ) ), array( new SplFileInfo( WORKFLOW_CAPTAIN_PATH . 'workflow-captain.php' ) ) ) as $file ) {
	$nopriv[ basename( $file ) ] = preg_match_all( '/admin_post_nopriv_/', (string) file_get_contents( $file->getPathname() ) );
}
$nopriv = array_filter( $nopriv );
check( 'S11 only the signed unsubscribe link is reachable without login', array( 'Unsubscribe.php' => 1 ) === $nopriv && 'workflow_captain_unsubscribe' === \WorkflowCaptain\Unsubscribe::ACTION );

// ----- WF-SEO-04 / WF-SEO-05: no direct post writes, no coupling to Yoast internals ------------------------------

$seo_hits = array();
$it       = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( WORKFLOW_CAPTAIN_PATH . 'src', FilesystemIterator::SKIP_DOTS ) );
foreach ( $it as $file ) {
	$code = file_get_contents( $file->getPathname() );
	// Yoast internals: indexables, internal classes and undocumented meta keys (WF-SEO-05).
	if ( preg_match( '/_yoast_wpseo_|Yoast\\\\WP\\\\SEO|WPSEO_|wpseo_|yoast_indexable/i', $code ) ) {
		$seo_hits[] = basename( $file ) . ': Yoast internals';
	}
	// Posts are written only through the WordPress API, never with SQL on the posts tables (WF-SEO-04).
	if ( preg_match( '/\$wpdb->(posts|postmeta|term_relationships)\b/', $code ) && preg_match( '/\b(INSERT|UPDATE|DELETE)\b/', $code ) ) {
		$seo_hits[] = basename( $file ) . ': SQL on posts';
	}
	if ( preg_match( '/\b(wp_insert_post|wp_update_post|update_post_meta|wp_set_object_terms)\s*\(/', $code ) ) {
		$seo_hits[] = basename( $file ) . ': post write (needs a reviewed post action, WF-SEO-04)';
	}
}
check( 'SEO-04/05 no Yoast internals, no SQL on posts, no post writes without a reviewed action' . ( $seo_hits ? ' (' . implode( '; ', $seo_hits ) . ')' : '' ), array() === $seo_hits );

// ----- WF-SEC-01 / WF-N8N-07 / WF-N8N-15: safe outbound HTTP with profiles, pinning and redirect checks ----------

use WorkflowCaptain\Security\SafeHttp;
$dns2   = array( 'hooks.example.com' => array( '93.184.216.34' ), 'evil.example.com' => array( '10.0.0.5' ), 'n8n' => array( '172.18.0.4' ), 'meta.example.com' => array( '169.254.169.254' ) );
$sent   = array();
$replies = array();
$fake   = function ( string $url, array $args ) use ( &$sent, &$replies ) {
	$sent[] = array( $url, $args );
	return array_shift( $replies ) ?? array( 'code' => 200, 'headers' => array(), 'body' => 'ok' );
};
$http   = new SafeHttp( new OutboundPolicy( fn( $h ) => $dns2[ $h ] ?? array() ), $fake );
check( 'SafeHttp webhook: public HTTPS allowed, pinned to the checked IP, no automatic redirects', true === $http->request( 'webhook', 'POST', 'https://hooks.example.com/x', array(), '{}' )['ok'] && array( '93.184.216.34' ) === $sent[0][1]['pin'] && 0 === $sent[0][1]['redirection'] && SafeHttp::MAX_BYTES === $sent[0][1]['limit_response_size'] );
check( 'SafeHttp webhook: plain HTTP refused', 'target:https_required' === $http->request( 'webhook', 'POST', 'http://hooks.example.com/x' )['error'] );
check( 'SafeHttp webhook: private target refused even with an exception', 'target:not_public' === ( $r = $http->request( 'webhook', 'POST', 'https://evil.example.com/x', array(), '', array( 'allow_private' => true, 'host' => 'evil.example.com', 'port' => 443 ) ) )['error'] || str_starts_with( $r['error'], 'target:' ) );
$sent    = array();
$replies = array( array( 'code' => 302, 'headers' => array( 'location' => 'https://evil.example.com/steal' ), 'body' => '' ) );
$r       = $http->request( 'webhook', 'POST', 'https://hooks.example.com/x' );
check( 'SafeHttp: redirect to a private address is refused, nothing sent there', ! $r['ok'] && str_starts_with( $r['error'], 'redirect:' ) && 1 === count( $sent ) );
$replies = array( array( 'code' => 302, 'headers' => array( 'location' => '/y' ) ), array( 'code' => 302, 'headers' => array( 'location' => '/y' ) ), array( 'code' => 302, 'headers' => array( 'location' => '/y' ) ), array( 'code' => 302, 'headers' => array( 'location' => '/y' ) ) );
check( 'SafeHttp: at most 3 redirects', 'redirect:too_many' === $http->request( 'webhook', 'GET', 'https://hooks.example.com/x' )['error'] );
// WF-AUD-K-09: several Location headers (an array from wp_remote_retrieve_header) are not followed, no "Array" URL.
$sent    = array();
$replies = array( array( 'code' => 302, 'headers' => array( 'location' => array( '/a', 'https://evil.example.com/b' ) ), 'body' => '' ) );
$r       = $http->request( 'webhook', 'GET', 'https://hooks.example.com/x' );
check( 'K-09 several Location headers: redirect:no_location, nothing followed', 'redirect:no_location' === $r['error'] && 1 === count( $sent ) );
check( 'K-09 the WordPress transport passes several Location headers on as an array', str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Security/SafeHttp.php' ), "'location' => is_array( \$location ) ? array_values(" ) );
$exc = array( 'allow_private' => true, 'host' => 'n8n', 'port' => 5678, 'cidr' => array( '172.18.0.0/16' ), 'allow_http' => true );
check( 'SafeHttp n8n: local Docker target allowed with the exception of this connection', true === $http->allowed( 'n8n', 'http://n8n:5678/webhook/abc', $exc )['ok'] );
check( 'SafeHttp n8n: without exception refused, HTTP needs allow_http', ! $http->allowed( 'n8n', 'https://n8n:5678/webhook/abc' )['ok'] && 'https_required' === $http->allowed( 'n8n', 'http://n8n:5678/webhook/abc', array( 'allow_private' => true, 'host' => 'n8n', 'port' => 5678, 'cidr' => array( '172.18.0.0/16' ) ) )['reason'] );
check( 'SafeHttp n8n: cloud metadata blocked even with an exception', ! $http->allowed( 'n8n', 'http://meta.example.com/', array( 'allow_private' => true, 'host' => 'meta.example.com', 'port' => 80, 'cidr' => array( '169.254.0.0/16' ), 'allow_http' => true ) )['ok'] );
$replies = array( array( 'error' => 'http_request_failed: https://hooks.example.com/secret?token=abc' ) );
$r       = $http->request( 'webhook', 'POST', 'https://hooks.example.com/x' );
check( 'SafeHttp: transport errors become fixed codes without URL or token', ! str_contains( $r['error'], 'token' ) && ! str_contains( $r['error'], 'example' ) );
// P4-2 (final review): a redirect to another origin drops secret headers; 301/302 after POST continue as GET without body.
$dns2['attacker.example.net'] = array( '93.184.216.99' );
$http    = new SafeHttp( new OutboundPolicy( fn( $h ) => $dns2[ $h ] ?? array() ), $fake );
$secrets = array( 'Authorization' => 'Bearer SECRET-TOKEN', 'Cookie' => 'a=b', 'Proxy-Authorization' => 'Basic x', 'X-WFC-Signature' => 'sig', 'X-Api-Key' => 'k', 'X-Auth-Token' => 't', 'Content-Type' => 'application/json', 'X-Request-Id' => 'r1' );
$sent    = array();
$replies = array( array( 'code' => 307, 'headers' => array( 'location' => 'https://attacker.example.net/collect' ), 'body' => '' ) );
$r       = $http->request( 'webhook', 'POST', 'https://hooks.example.com/x', $secrets, '{"order":1}' );
check( 'Owner 30.11.2026: a webhook 307 to another host is refused (redirect:cross_origin), nothing is sent there', false === $r['ok'] && 'redirect:cross_origin' === $r['error'] && 1 === count( $sent ) );
$sent    = array();
$replies = array( array( 'code' => 307, 'headers' => array( 'location' => 'https://attacker.example.net/collect' ), 'body' => '' ) );
$r       = $http->request( 'n8n', 'POST', 'https://hooks.example.com/x', $secrets, '{"order":1}' );
check( 'P4-2 SafeHttp: profile n8n, 307 to another host keeps method and body but keeps only harmless headers (allowlist)', $r['ok'] && 2 === count( $sent ) && 'https://attacker.example.net/collect' === $sent[1][0] && 'POST' === $sent[1][1]['method'] && '{"order":1}' === $sent[1][1]['body'] && array( 'Content-Type' => 'application/json' ) === $sent[1][1]['headers'] && $secrets === $sent[0][1]['headers'] );
$sent    = array();
$replies = array( array( 'code' => 308, 'headers' => array( 'location' => '/v2/x' ), 'body' => '' ) );
$http->request( 'webhook', 'POST', 'https://hooks.example.com/x', $secrets, '{"order":1}' );
check( 'P4-2 SafeHttp: a redirect on the same origin keeps the headers', 2 === count( $sent ) && $secrets === $sent[1][1]['headers'] && 'https://hooks.example.com/v2/x' === $sent[1][0] );
$sent    = array();
$replies = array( array( 'code' => 308, 'headers' => array( 'location' => 'https://hooks.example.com:8443/x' ), 'body' => '' ) );
$wfc_port = $http->request( 'webhook', 'POST', 'https://hooks.example.com/x', $secrets, '{}' );
check( 'Owner 30.11.2026: a webhook 308 to another port is another origin and refused', 'redirect:cross_origin' === $wfc_port['error'] && 1 === count( $sent ) );
check( 'Contract 0.4.2: SafeHttp::permanent() names the permanent errors, also with a prefix; other errors are not permanent', SafeHttp::permanent( 'redirect:cross_origin' ) && SafeHttp::permanent( 'webhook:transport:no_curl' ) && SafeHttp::permanent( 'transport:no_pin' ) && ! SafeHttp::permanent( 'transport:http_request_failed' ) && ! SafeHttp::permanent( 'http:500' ) && ! SafeHttp::permanent( 'redirect:too_many' ) );
$sent    = array();
$replies = array( array( 'code' => 308, 'headers' => array( 'location' => 'https://hooks.example.com:8443/x' ), 'body' => '' ) );
$http->request( 'n8n', 'POST', 'https://hooks.example.com/x', $secrets, '{}' );
check( 'P4-2 SafeHttp: another port is another origin, secrets dropped (profile n8n)', 2 === count( $sent ) && ! isset( $sent[1][1]['headers']['Authorization'] ) && ! isset( $sent[1][1]['headers']['X-WFC-Signature'] ) );
foreach ( array( 301, 302 ) as $wfc_code ) {
	$sent    = array();
	$replies = array( array( 'code' => $wfc_code, 'headers' => array( 'location' => '/done' ), 'body' => '' ) );
	$http->request( 'webhook', 'POST', 'https://hooks.example.com/x', $secrets, '{"order":1}' );
	check( "P4-2 SafeHttp: {$wfc_code} after POST continues as GET without body and without Content-Type", 2 === count( $sent ) && 'GET' === $sent[1][1]['method'] && '' === $sent[1][1]['body'] && ! isset( $sent[1][1]['headers']['Content-Type'] ) && 'Bearer SECRET-TOKEN' === $sent[1][1]['headers']['Authorization'] );
}
$sent    = array();
$replies = array( array( 'code' => 302, 'headers' => array( 'location' => '/done' ), 'body' => '' ), array( 'code' => 307, 'headers' => array( 'location' => '/again' ), 'body' => '' ) );
$http->request( 'webhook', 'PUT', 'https://hooks.example.com/x', array(), 'x' );
check( 'P4-2 SafeHttp: 302 after PUT becomes GET, a later 307 keeps GET', 3 === count( $sent ) && 'GET' === $sent[1][1]['method'] && 'GET' === $sent[2][1]['method'] );
$sent    = array();
$replies = array( array( 'code' => 307, 'headers' => array( 'location' => '/again' ), 'body' => '' ) );
$http->request( 'webhook', 'PUT', 'https://hooks.example.com/x', array(), 'x' );
check( 'P4-2 SafeHttp: 307 keeps method and body', 'PUT' === $sent[1][1]['method'] && 'x' === $sent[1][1]['body'] );
check( 'P4-2 SafeHttp: secret header names are recognized case-insensitively', array( 'accept' => 'x' ) === SafeHttp::without_secrets( array( 'authorization' => 'a', 'COOKIE' => 'b', 'x-hub-signature-256' => 'c', 'X-Webhook-Secret' => 'd', 'x-session-id' => 'e', 'accept' => 'x', 'x-request-id' => 'r' ) ) );
check( 'Recheck P4 B SafeHttp: across origins only harmless headers pass (HMAC and short signature names too)', array( 'Accept' => 'x', 'content-type' => 'y', 'User-Agent' => 'z' ) === SafeHttp::without_secrets( array( 'Accept' => 'x', 'X-Webhook-Hmac' => 'h', 'X-Hub-Sig' => 's', 'X-Access' => 'a', 'content-type' => 'y', 'User-Agent' => 'z', 'X-Shopify-Hmac-Sha256' => 'q' ) ) );
$sent    = array();
$replies = array( array( 'code' => 307, 'headers' => array( 'location' => '//attacker.example.net/x' ), 'body' => '' ) );
$http->request( 'n8n', 'POST', 'https://hooks.example.com/x', array( 'X-Webhook-Hmac' => 'h' ), '{}' );
check( 'Recheck P4 C SafeHttp: a scheme-relative Location goes to the other host with the base scheme, without secrets', 2 === count( $sent ) && str_starts_with( (string) $sent[1][0], 'https://attacker.example.net/x' ) && ! isset( $sent[1][1]['headers']['X-Webhook-Hmac'] ) );
// P4-6 (final review): pinning needs cURL; without it the default transport refuses instead of resolving again.
check( 'P4-6 SafeHttp: without cURL functions pinning is not possible', false === SafeHttp::can_pin( true, fn( $f ) => false ) && false === SafeHttp::can_pin( false, fn( $f ) => 'curl_init' !== $f ) && ( ! function_exists( 'curl_init' ) || true === SafeHttp::can_pin( false ) ) );
$wfc_sh = (string) file_get_contents( __DIR__ . '/../src/Security/SafeHttp.php' );
check( 'P4-6 SafeHttp: the default transport checks for cURL before it sends and stops fsockopen with no_curl', str_contains( $wfc_sh, "if ( ! self::can_pin( \$https ) ) {\n\t\t\treturn array( 'error' => 'no_curl' );" ) && strpos( $wfc_sh, 'self::can_pin( $https )' ) < strpos( $wfc_sh, 'wp_remote_request(' ) && str_contains( $wfc_sh, "'requests-fsockopen.before_request'" ) );
$replies = array( array( 'error' => 'no_curl' ) );
check( 'P4-6 SafeHttp: the refusal comes back as transport:no_curl', 'transport:no_curl' === $http->request( 'webhook', 'POST', 'https://hooks.example.com/x' )['error'] );
check( 'SafeHttp: hint for localhost explains it is the WordPress server', str_contains( SafeHttp::local_hint( 'http://localhost:5678' ), 'WordPress server' ) && '' === SafeHttp::local_hint( 'https://hooks.example.com' ) );

// ----- WF-SEC-03: inbound guard (HMAC, window, replay, rate limit, allowlist) ----------------------------------

use WorkflowCaptain\Security\InboundGuard;
$conns = array( 'n8n-main' => array( 'secret' => 's3cr3t-value', 'active' => true, 'triggers' => array( 'order.export' ), 'rate' => 3 ), 'old' => array( 'secret' => 'x', 'active' => false, 'triggers' => array() ) );
$seen  = array();
$cnt   = array();
$guard = new InboundGuard(
	fn( $k ) => $conns[ $k ] ?? null,
	function ( $k, $ttl ) use ( &$seen ) { if ( isset( $seen[ $k ] ) ) { return false; } $seen[ $k ] = 1; return true; },
	function ( $k, $ttl ) use ( &$cnt ) { return $cnt[ $k ] = ( $cnt[ $k ] ?? 0 ) + 1; }
);
$now   = 1763287200;
$body  = '{"order":5}';
$req   = fn( array $over = array() ) => array_merge( array( 'connection' => 'n8n-main', 'timestamp' => (string) $now, 'nonce' => 'abcdefghijklmnop', 'signature' => InboundGuard::sign( 's3cr3t-value', $now, 'abcdefghijklmnop', $body ), 'trigger' => 'order.export' ), $over );
check( 'SEC-03 inbound: valid signed request accepted', true === $guard->check( $req(), $body, $now )['ok'] );
check( 'SEC-03 inbound: same nonce again is a replay', 'replay' === $guard->check( $req(), $body, $now )['reason'] );
check( 'SEC-03 inbound: wrong signature refused (constant-time compare)', 'bad_signature' === $guard->check( $req( array( 'nonce' => 'qrstuvwxyzabcdef' ) ), $body . ' ', $now )['reason'] );
$signed = fn( string $nonce, array $over = array() ) => $req( array_merge( array( 'nonce' => $nonce, 'signature' => InboundGuard::sign( 's3cr3t-value', $now, $nonce, $body ) ), $over ) );
check( 'SEC-03 inbound: the wrong signature did not use up the quota (third signed request accepted)', true === $guard->check( $signed( 'zzzzzzzzzzzzzzz1' ), $body, $now )['ok'] );
check( 'Recheck P4 A inbound: replays of a valid request do not use up the quota (third new signed request accepted)', 'replay' === $guard->check( $signed( 'zzzzzzzzzzzzzzz1' ), $body, $now )['reason'] && 'replay' === $guard->check( $signed( 'zzzzzzzzzzzzzzz1' ), $body, $now )['reason'] && true === $guard->check( $signed( 'zzzzzzzzzzzzzzz2' ), $body, $now )['ok'] );
check( 'SEC-03 inbound: rate limit per connection', array( 'ok' => false, 'reason' => 'rate_limited', 'status' => 429 ) === $guard->check( $signed( 'zzzzzzzzzzzzzzzz' ), $body, $now ) );
$cnt = array();
// P4-4 (final review): failed checks are counted apart; a stranger without the secret cannot lock out the sender.
$wfc_bad = array();
for ( $wfc_i = 0; $wfc_i < 70; $wfc_i++ ) {
	$wfc_bad[] = $guard->check( $req( array( 'nonce' => 'bad-' . str_pad( (string) $wfc_i, 12, '0', STR_PAD_LEFT ), 'signature' => str_repeat( 'f', 64 ), 'ip' => '203.0.113.9' ) ), $body, $now )['reason'];
}
check( 'P4-4 inbound: 70 requests with a wrong signature are refused, past the limit with too_many_failures (429)', 'bad_signature' === $wfc_bad[0] && 'bad_signature' === $wfc_bad[2] && 'too_many_failures' === $wfc_bad[3] && 'too_many_failures' === $wfc_bad[69] && 429 === $guard->check( $req( array( 'nonce' => 'bad-zzzzzzzzzzzz', 'signature' => 'x', 'ip' => '203.0.113.9' ) ), $body, $now )['status'] );
check( 'P4-4 inbound: after that the correctly signed request of the sender is accepted', true === $guard->check( $signed( 'after-attack-0001', array( 'ip' => '203.0.113.9' ) ), $body, $now )['ok'] && true === $guard->check( $signed( 'after-attack-0002' ), $body, $now )['ok'] );
check( 'P4-4 inbound: failures are counted per client IP when the route passes it', 'bad_signature' === $guard->check( $req( array( 'nonce' => 'other-ip-0000001', 'signature' => 'x', 'ip' => '198.51.100.7' ) ), $body, $now )['reason'] );
check( 'P4-4 inbound: a stale timestamp counts as a failure, not against the quota', 'too_many_failures' === $guard->check( $req( array( 'nonce' => 'stale-0000000001', 'timestamp' => (string) ( $now - 301 ), 'ip' => '203.0.113.9' ) ), $body, $now )['reason'] && 2 === $cnt[ 'rate:n8n-main:' . intdiv( $now, 60 ) ] );
$cnt = array();
check( 'SEC-03 inbound: timestamp outside the window refused', 'stale_timestamp' === $guard->check( $req( array( 'nonce' => 'yyyyyyyyyyyyyyyy' ) ), $body, $now + 301 )['reason'] );
$sig = InboundGuard::sign( 's3cr3t-value', $now, 'wwwwwwwwwwwwwwww', $body );
check( 'SEC-03 inbound: trigger not on the allowlist refused', 'trigger_not_allowed' === $guard->check( $req( array( 'nonce' => 'wwwwwwwwwwwwwwww', 'signature' => $sig, 'trigger' => 'user.delete' ) ), $body, $now )['reason'] );
// P4-5 (final review): the WordPress store of nonces is atomic; P1-7: its names carry the plugin prefix.
if ( ! function_exists( 'wp_using_ext_object_cache' ) ) {
	function wp_using_ext_object_cache() { return ! empty( $GLOBALS['wfc_test_ext_cache'] ); }
	function wp_cache_add( $k, $v, $g = '', $ttl = 0 ) { if ( isset( $GLOBALS['wfc_test_cache'][ $g ][ $k ] ) ) { return false; } $GLOBALS['wfc_test_cache'][ $g ][ $k ] = $v; return true; }
	function wp_cache_incr( $k, $n = 1, $g = '' ) { if ( ! isset( $GLOBALS['wfc_test_cache'][ $g ][ $k ] ) ) { return false; } return $GLOBALS['wfc_test_cache'][ $g ][ $k ] += $n; }
}
if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( $k ) { return $GLOBALS['wfc_test_transients'][ $k ] ?? false; }
	function set_transient( $k, $v, $ttl = 0 ) { $GLOBALS['wfc_test_transients'][ $k ] = $v; return true; }
}
$wfc_prev_wpdb = $GLOBALS['wpdb'] ?? null;
$wfc_pdo       = FakeWpdb::memory();
$GLOBALS['wpdb'] = new FakeWpdb( $wfc_pdo, 'wp_' );
$wfc_pdo->exec( 'CREATE TABLE wp_options ( option_id INTEGER PRIMARY KEY AUTOINCREMENT, option_name TEXT NOT NULL UNIQUE, option_value TEXT NOT NULL, autoload TEXT NOT NULL )' );
$wfc_first  = InboundGuard::wp_remember( 'nonce:n8n-main:abcdefghijklmnop', 600 );
$wfc_second = InboundGuard::wp_remember( 'nonce:n8n-main:abcdefghijklmnop', 600 );
$wfc_names  = $wfc_pdo->query( 'SELECT option_name FROM wp_options ORDER BY option_name' )->fetchAll( PDO::FETCH_COLUMN );
check( 'P4-5 inbound store: the first request takes the nonce, the same nonce again is refused (unique row, no read-then-write)', true === $wfc_first && false === $wfc_second && 2 === count( $wfc_names ) );
check( 'P1-7 inbound store: the rows are transients with the plugin prefix, so uninstall removes them', array( '_transient_timeout_workflow_captain_in_' . md5( 'nonce:n8n-main:abcdefghijklmnop' ), '_transient_workflow_captain_in_' . md5( 'nonce:n8n-main:abcdefghijklmnop' ) ) === $wfc_names && 'off' === $wfc_pdo->query( "SELECT DISTINCT autoload FROM wp_options" )->fetchColumn() );
$wfc_pdo->exec( "UPDATE wp_options SET option_value = '1000' WHERE option_name LIKE '_transient_timeout_%'" );
check( 'P4-5 inbound store: an expired nonce can be taken again', true === InboundGuard::wp_remember( 'nonce:n8n-main:abcdefghijklmnop', 600 ) && false === InboundGuard::wp_remember( 'nonce:n8n-main:abcdefghijklmnop', 600 ) && 2 === (int) $wfc_pdo->query( 'SELECT COUNT(*) FROM wp_options' )->fetchColumn() );
$GLOBALS['wfc_test_ext_cache'] = true;
check( 'P4-5 inbound store: with a persistent object cache wp_cache_add decides', true === InboundGuard::wp_remember( 'nonce:x:1234567890abcdef', 600 ) && false === InboundGuard::wp_remember( 'nonce:x:1234567890abcdef', 600 ) && isset( $GLOBALS['wfc_test_cache']['workflow_captain'][ 'workflow_captain_in_' . md5( 'nonce:x:1234567890abcdef' ) ] ) && 2 === (int) $wfc_pdo->query( 'SELECT COUNT(*) FROM wp_options' )->fetchColumn() );
check( 'P4-5 inbound counter: with a persistent object cache wp_cache_incr counts', 1 === InboundGuard::wp_count( 'rate:x:1', 60 ) && 2 === InboundGuard::wp_count( 'rate:x:1', 60 ) );
$GLOBALS['wfc_test_ext_cache'] = false;
check( 'P1-7 inbound counter: transient with the plugin prefix', 1 === InboundGuard::wp_count( 'rate:x:1', 60 ) && 2 === InboundGuard::wp_count( 'rate:x:1', 60 ) && array( 'workflow_captain_rl_' . md5( 'rate:x:1' ) ) === array_keys( $GLOBALS['wfc_test_transients'] ) );
$wfc_install = (string) file_get_contents( __DIR__ . '/../src/Install.php' );
check( 'P1-7 uninstall removes the transients of InboundGuard, also under their earlier names', str_contains( $wfc_install, "'\\\\_transient\\\\_workflow\\\\_captain\\\\_%'" ) && str_contains( $wfc_install, "'\\\\_transient\\\\_timeout\\\\_wfc\\\\_in\\\\_%'" ) && str_contains( $wfc_install, "'\\\\_transient\\\\_wfc\\\\_rl\\\\_%'" ) && ! str_contains( (string) file_get_contents( __DIR__ . '/../src/Security/InboundGuard.php' ), "'wfc_" ) );
preg_match( '/foreach \( array\( self::DB_OPTION, Migrator::LOCK_OPTION, (.*?) \) as \$option \)/', $wfc_install, $wfc_m );
$wfc_uninstall_options = array_merge( array( 'workflow_captain_db_version', 'workflow_captain_upgrade_lock' ), array_map( static fn( $o ) => trim( $o, " '" ), explode( ',', $wfc_m[1] ?? '' ) ) );
$wfc_options_md        = (string) file_get_contents( __DIR__ . '/../docs/OPTIONS.md' );
check( 'P1-7 docs/OPTIONS.md lists every option the uninstall deletes', count( $wfc_uninstall_options ) > 15 && array() === array_filter( $wfc_uninstall_options, static fn( $o ) => ! str_contains( $wfc_options_md, '| `' . $o . '` |' ) ) );
// WF-AUD-K-05: create-once options (unsubscribe key, upgrade lock) through a plain INSERT, not add_option().
$wfc_k05_a = \WorkflowCaptain\AtomicOption::add( 'workflow_captain_unsubscribe_key', str_repeat( 'a', 64 ) );
$wfc_k05_b = \WorkflowCaptain\AtomicOption::add( 'workflow_captain_unsubscribe_key', str_repeat( 'b', 64 ) ); // The slower parallel request.
check( 'K-05 the second insert of a create-once option fails and keeps the first value', true === $wfc_k05_a && false === $wfc_k05_b && str_repeat( 'a', 64 ) === \WorkflowCaptain\AtomicOption::read( 'workflow_captain_unsubscribe_key' ) && 'off' === $wfc_pdo->query( "SELECT autoload FROM wp_options WHERE option_name = 'workflow_captain_unsubscribe_key'" )->fetchColumn() );
check( 'K-05 compare and set replaces only the expected value', false === \WorkflowCaptain\AtomicOption::swap( 'workflow_captain_unsubscribe_key', 'stale', 'x' ) && true === \WorkflowCaptain\AtomicOption::swap( 'workflow_captain_unsubscribe_key', str_repeat( 'a', 64 ), 'x' ) && 'x' === \WorkflowCaptain\AtomicOption::read( 'workflow_captain_unsubscribe_key' ) && null === \WorkflowCaptain\AtomicOption::read( 'nope' ) );
$wfc_k05_code = static fn( string $src ): string => implode( '', array_map( static fn( $t ) => is_array( $t ) ? ( in_array( $t[0], array( T_COMMENT, T_DOC_COMMENT ), true ) ? '' : $t[1] ) : $t, token_get_all( $src ) ) );
$wfc_k05_src  = $wfc_k05_code( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Unsubscribe.php' ) ) . $wfc_k05_code( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Migrator.php' ) ) . (string) preg_replace( '/.*public static function upgrade\(\): array \{(.*?)\n\t\}.*/s', '$1', $wfc_k05_code( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Install.php' ) ) );
check( 'K-05 neither the unsubscribe key nor the upgrade lock uses add_option()', ! str_contains( $wfc_k05_src, 'add_option(' ) && str_contains( $wfc_k05_src, 'AtomicOption::add( self::KEY_OPTION' ) && str_contains( $wfc_k05_src, 'AtomicOption::add( $name' ) );
$GLOBALS['wpdb'] = $wfc_prev_wpdb;
unset( $GLOBALS['wfc_test_transients'], $GLOBALS['wfc_test_cache'], $GLOBALS['wfc_test_ext_cache'] );
check( 'SEC-03 inbound: revoked or unknown connection refused, oversized body refused first', 'unknown_connection' === $guard->check( $req( array( 'connection' => 'old' ) ), $body, $now )['reason'] && 'unknown_connection' === $guard->check( $req( array( 'connection' => 'nope' ) ), $body, $now )['reason'] && 413 === $guard->check( $req(), str_repeat( 'a', InboundGuard::MAX_BYTES + 1 ), $now )['status'] );

// ----- WF-SEC-02: re-encryption after a key change
use WorkflowCaptain\Security\SecretStores;
$old_vault = new Vault( 'old-key-for-test' );
$saved     = array( 'a' => $old_vault->encrypt( 'token-a', 'webhook' ), 'b' => 'wcv1:garbage', 'c' => ( new Vault( 'new-key-for-test' ) )->encrypt( 'token-c', 'webhook' ) );
$store     = array( 'webhooks' => array( 'context' => 'webhook', 'load' => function () use ( &$saved ) { return $saved; }, 'save' => function ( $id, $v ) use ( &$saved ) { $saved[ $id ] = $v; } ) );
$rot       = new Vault( 'new-key-for-test', 'old-key-for-test' );
$dry       = SecretStores::rekey( $rot, $store, true );
check( 'SEC-02 rekey dry run counts and changes nothing', array( 'current' => 1, 'rekeyed' => 1, 'unreadable' => 1 ) === $dry['webhooks'] && null !== $old_vault->decrypt( $saved['a'], 'webhook' ) );
SecretStores::rekey( $rot, $store );
check( 'SEC-02 rekey: old values readable with the new key only afterwards', 'token-a' === ( new Vault( 'new-key-for-test' ) )->decrypt( $saved['a'], 'webhook' ) && null === $old_vault->decrypt( $saved['a'], 'webhook' ) );
check( 'SEC-02 rekey result carries no secret', ! str_contains( (string) json_encode( SecretStores::rekey( $rot, $store, true ) ), 'token' ) );

// SET-WC-24: "only with an own key" blocks new secrets while the key comes from the salts.
if ( ! defined( 'AUTH_KEY' ) ) {
	define( 'AUTH_KEY', 'test-auth-key' );
	define( 'SECURE_AUTH_KEY', 'test-secure-auth-key' );
}
$wfc_salted = new Vault();
$wfc_stored = $wfc_salted->encrypt( 'geheim', 'connection:1:9:token' );
add_filter( 'workflow_captain_setting_require_own_key', static fn( $v ) => 1 );
$wfc_refused = '';
try {
	$wfc_salted->encrypt( 'neu', 'connection:1:9:token' );
} catch ( \RuntimeException $e ) {
	$wfc_refused = $e->getMessage();
}
$wfc_own_ok = str_starts_with( ( new Vault( str_repeat( 'cd', 32 ) ) )->encrypt( 'neu', 'connection:1:9:token' ), Vault::PREFIX );
$wfc_read   = $wfc_salted->decrypt( $wfc_stored, 'connection:1:9:token' );
unset( $GLOBALS['wfc_test_filters']['workflow_captain_setting_require_own_key'] );
check( 'SET-WC-24 with "only own key" on, a key from the salts stores nothing new (own_key_required)', 'own_key_required' === $wfc_refused );
check( 'SET-WC-24 an own key still stores, stored secrets stay readable', $wfc_own_ok && 'geheim' === $wfc_read );
check( 'SET-WC-24 off by default: the salts key stores', str_starts_with( $wfc_salted->encrypt( 'x', 'connection:1:9:token' ), Vault::PREFIX ) );

// WF-AUD-K-03: after setting WORKFLOW_CAPTAIN_SECRET_KEY, secrets stored with the salts key stay readable and are re-encrypted.
$wfc_own    = new Vault( str_repeat( 'ef', 32 ) );
$wfc_re     = $wfc_own->reencrypt( $wfc_stored, 'connection:1:9:token' );
$wfc_saved3 = array( 's' => $wfc_stored );
$wfc_rk     = SecretStores::rekey( $wfc_own, array( 'k03' => array( 'context' => 'connection:1:9:token', 'load' => function () use ( &$wfc_saved3 ) { return $wfc_saved3; }, 'save' => function ( $id, $v ) use ( &$wfc_saved3 ) { $wfc_saved3[ $id ] = $v; } ) ) );
check( 'K-03 an own key without _PREVIOUS still reads secrets stored with the salts key', 'geheim' === $wfc_own->decrypt( $wfc_stored, 'connection:1:9:token' ) );
check( 'K-03 the salts value is re-encrypted with the own key (readable without salts fallback afterwards)', null !== $wfc_re && 'geheim' === ( new Vault( str_repeat( 'ef', 32 ), 'unrelated' ) )->decrypt( $wfc_re, 'connection:1:9:token' ) && 1 === $wfc_rk['k03']['rekeyed'] );
check( 'K-03 an explicit previous key replaces the salts fallback', null === ( new Vault( str_repeat( 'ef', 32 ), 'unrelated' ) )->decrypt( $wfc_stored, 'connection:1:9:token' ) );
check( 'K-03 the salts key itself has no fallback (nothing to re-encrypt)', null === $wfc_salted->reencrypt( $wfc_stored, 'connection:1:9:token' ) );

// ----- P4-3 (final review): entered values in settings errors are escaped (settings_errors() prints HTML) ----------
if ( ! function_exists( 'add_settings_error' ) ) {
	function add_settings_error( $setting, $code, $message, $type = 'error' ) { $GLOBALS['wfc_test_settings_errors'][] = array( 'setting' => $setting, 'code' => $code, 'message' => $message, 'type' => $type ); }
	function get_settings_errors( $setting = '' ) { return array_values( array_filter( $GLOBALS['wfc_test_settings_errors'] ?? array(), static fn( $e ) => '' === $setting || $setting === $e['setting'] ) ); }
}
if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $t ) { return htmlspecialchars( (string) $t, ENT_QUOTES ); }
}
$GLOBALS['wfc_test_settings_errors'] = array();
\WorkflowCaptain\Messages::sanitize_and_report( array( 'sender_email' => '<img src=x onerror=alert(document.domain)>', 'reply_to' => '"><script>alert(1)</script>' ) );
\WorkflowCaptain\Notifications::sanitize_and_report( array( 'recipients' => 'a@example.org, <svg, onload=alert(2)>' ) );
\WorkflowCaptain\Settings::sanitize_and_report( array( 'batch' => '<b onmouseover=alert(3)>' ) );
$wfc_msgs = implode( "\n", array_column( $GLOBALS['wfc_test_settings_errors'], 'message' ) );
check( 'P4-3 settings errors: entered sender, reply-to, recipients and numbers are escaped', 4 <= count( $GLOBALS['wfc_test_settings_errors'] ) && ! preg_match( '/<(img|svg|script|b)\b/i', $wfc_msgs ) && str_contains( $wfc_msgs, '&lt;img src=x' ) && str_contains( $wfc_msgs, '&lt;svg' ) && str_contains( $wfc_msgs, '&lt;b onmouseover' ) );
$GLOBALS['wfc_test_settings_errors'] = array();
// Final review P6-4 (Plugin Check): no bare strip_tags() in shipped code, Time::html() and the Deferred exceptions of
// Pacing carry a reasoned phpcs:ignore. The real Plugin Check runs on a test site (docs/RELEASE-CHECKLIST.md).
$wfc_pc_bad = array();
$wfc_pc_it  = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( dirname( __DIR__ ) . '/src', FilesystemIterator::SKIP_DOTS ) );
foreach ( $wfc_pc_it as $wfc_pc_file ) {
	foreach ( file( (string) $wfc_pc_file ) as $wfc_pc_no => $wfc_pc_line ) {
		if ( preg_match( '/(?<![\w:>])strip_tags\(/', $wfc_pc_line ) && ! str_contains( $wfc_pc_line, 'phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags --' ) ) {
			$wfc_pc_bad[] = basename( (string) $wfc_pc_file ) . ':' . ( $wfc_pc_no + 1 );
		}
	}
}
check( 'P6-4 shipped code uses wp_strip_all_tags() (fallback for the tests only, with reason)', array() === $wfc_pc_bad );
check( 'P6-4 strip_all_tags() drops tags and trims', 'a b' === \WorkflowCaptain\SettingsRegistry::strip_all_tags( ' a <b>b</b> ' ) );
$wfc_pc_pacing = (string) file_get_contents( dirname( __DIR__ ) . '/src/Engine/Pacing.php' );
check( 'P6-4 both Deferred exceptions of Pacing carry a reasoned phpcs:ignore', 2 === substr_count( $wfc_pc_pacing, 'throw new Deferred(' ) && 2 === substr_count( $wfc_pc_pacing, '// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped --' ) );
