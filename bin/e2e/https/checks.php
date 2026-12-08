<?php
/**
 * Checks of the HTTPS update test (bin/e2e/https-update.sh, not shipped): run with
 * `wp eval-file checks.php <section> [arg]` on the shop (WP License Captain) or on the client site (Workflow Captain
 * Pro). Every check appends one JSON line to E2E_RESULTS; values shared between the sites live in E2E_STATE.
 *
 * @package WorkflowCaptain
 */

// phpcs:disable -- test script.

/** Records one check. */
function h_check( string $id, string $name, bool $ok, $detail = '' ): bool {
	$detail = is_string( $detail ) ? $detail : wp_json_encode( $detail, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$line   = wp_json_encode( array( 'id' => $id, 'name' => $name, 'result' => $ok ? 'PASS' : 'FAIL', 'detail' => mb_substr( (string) $detail, 0, 400 ) ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	file_put_contents( (string) getenv( 'E2E_RESULTS' ), $line . "\n", FILE_APPEND | LOCK_EX );
	echo $line, "\n";
	return $ok;
}

/** Reads ($value null) or writes one value of the shared state file. */
function h_state( string $key, $value = null ) {
	$file  = (string) getenv( 'E2E_STATE' );
	$state = is_readable( $file ) ? (array) json_decode( (string) file_get_contents( $file ), true ) : array();
	if ( null === $value ) {
		return $state[ $key ] ?? null;
	}
	$state[ $key ] = $value;
	file_put_contents( $file, wp_json_encode( $state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	return $value;
}

/** Workflow Captain Pro (client site). */
function h_pro() {
	return function_exists( 'WorkflowCaptainPro\\addon' ) ? \WorkflowCaptainPro\addon() : null;
}

/** Row of a license (shop). */
function h_license( int $id ): array {
	global $wpdb;
	return (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wplc_licenses WHERE id = %d", $id ), ARRAY_A );
}

/** Download grants of the license (shop): [issued, consumed]. */
function h_grants( int $license_id ): array {
	global $wpdb;
	$t = $wpdb->prefix . 'wplc_download_tokens';
	return array(
		(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE license_id = %d", $license_id ) ),
		(int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$t} WHERE license_id = %d AND consumed_at IS NOT NULL", $license_id ) ),
	);
}

/** Runs the real WordPress update check (wp_update_plugins) and returns the offer for Pro, or null. */
function h_wp_update_check() {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-includes/update.php';
	h_pro()->license()->updater()->flush();
	delete_site_transient( 'update_plugins' );
	wp_clean_plugins_cache( false );
	wp_update_plugins();
	$t = get_site_transient( 'update_plugins' );
	$b = h_pro()->license()->updater()->basename();
	return is_object( $t ) && isset( $t->response[ $b ] ) ? (array) $t->response[ $b ] : null;
}

/** Cache entry of the updater (option <prefix>_update_meta: data, expires, version, offer_until), read as it is stored. */
function h_cache(): array {
	$u = h_pro()->license()->updater();
	$m = new ReflectionMethod( $u, 'cache_get' );
	$v = $m->invoke( $u );
	return is_array( $v ) ? $v : array();
}

/** Short form of a cache entry for the details. */
function h_cache_brief( array $c ): array {
	$now = time();
	return array(
		'version'     => $c['data']['version'] ?? ( $c['data']['error'] ?? null ),
		'last_error'  => $c['data']['last_error'] ?? null,
		'for'         => $c['version'] ?? null,
		'expires_in'  => isset( $c['expires'] ) ? (int) $c['expires'] - $now : null,
		'offer_until' => isset( $c['offer_until'] ) ? (int) $c['offer_until'] - $now : null,
	);
}

/**
 * Builds the update_plugins transient again the way WordPress does (wp_update_plugins(), no flush of the updater
 * cache) and counts the requests to the shop meanwhile. Returns [offer for Pro or null, number of requests].
 */
function h_wp_update_check_cached(): array {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-includes/update.php';
	$n = 0;
	add_action(
		'http_api_debug',
		static function ( $r, $c, $cl, $a, $url ) use ( &$n ) {
			$n += e2e_https_is_shop( $url ) ? 1 : 0;
		},
		10,
		5
	);
	delete_site_transient( 'update_plugins' );
	wp_clean_plugins_cache( false );
	wp_update_plugins();
	$t = get_site_transient( 'update_plugins' );
	$b = h_pro()->license()->updater()->basename();
	return array( is_object( $t ) && isset( $t->response[ $b ] ) ? (array) $t->response[ $b ] : null, $n );
}

$section = (string) ( $args[0] ?? '' );
$param   = (string) ( $args[1] ?? '' );

switch ( $section ) {
	// ---- Shop (WP License Captain on WooCommerce at https://shop.test) -------------------------------------------
	case 'shop_setup':
		h_check( 'h1', 'shop: WordPress home is the HTTPS address (served only through the TLS front)', 'https://shop.test' === home_url() && is_ssl(), home_url() );
		$p = new WC_Product_Simple();
		$p->set_name( 'Workflow Captain Pro (HTTPS-Test)' );
		$p->set_regular_price( '49.00' );
		$p->set_virtual( true );
		$p->set_status( 'publish' );
		$product = $p->save();
		$ok      = \WPLC\Catalog\Catalog::save_mapping(
			$product,
			0,
			array(
				'product_key'      => 'workflow-captain-pro',
				'plan_key'         => 'agency',
				'billing_interval' => 'year',
				'live_site_limit'  => 3,
				'support_level'    => 'standard',
				'entitlements'     => array( 'workflow.suite_integrations' => true, 'workflow.webhooks' => true ),
			)
		);
		h_check( 'h2', 'shop: license plan of workflow-captain-pro mapped to a WooCommerce product', $ok, $ok ? $product : \WPLC\Catalog\Catalog::last_error() );
		$c = new WC_Customer();
		$c->set_username( 'httpskunde' );
		$c->set_email( 'httpskunde@customer.test' );
		$c->set_password( 'customer-e2e-pass' );
		$c->set_billing_first_name( 'Https' );
		$c->set_billing_last_name( 'Tester' );
		$c->set_billing_email( 'httpskunde@customer.test' );
		$c->set_billing_country( 'DE' );
		$customer = (int) $c->save();
		$order    = wc_create_order( array( 'customer_id' => $customer ) );
		$order->add_product( wc_get_product( $product ), 1 );
		$order->set_address( $c->get_billing(), 'billing' );
		$order->set_payment_method( 'bacs' );
		$order->calculate_totals();
		$order->save();
		$order->payment_complete( 'e2e-https-' . $order->get_id() );
		global $wpdb;
		$row = (array) $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->prefix}wplc_licenses WHERE source_order_id = %d ORDER BY id DESC LIMIT 1", $order->get_id() ), ARRAY_A );
		$key = $row ? \WPLC\License\LicenseKey::for_uuid( (string) $row['license_uuid'], (string) $row['license_key_secret_id'] ) : '';
		h_state( 'license_id', (int) ( $row['id'] ?? 0 ) );
		h_state( 'license_key', $key );
		h_state( 'customer_id', $customer );
		h_check( 'h3', 'shop: paid WooCommerce order issues an active license', 'active' === ( $row['status'] ?? '' ) && '' !== $key, ( $row['status'] ?? 'none' ) . ' until ' . ( $row['paid_until'] ?? '' ) );
		break;

	case 'shop_grants':
		// Asserts the grant counters: arg "issued:consumed" as minimum deltas against the stored baseline, "base" stores it.
		$now = h_grants( (int) h_state( 'license_id' ) );
		if ( 'base' === $param ) {
			h_state( 'grants', $now );
			break;
		}
		list( $id, $expect ) = explode( '=', $param, 2 );
		$base               = (array) h_state( 'grants' );
		$delta              = array( $now[0] - (int) ( $base[0] ?? 0 ), $now[1] - (int) ( $base[1] ?? 0 ) );
		h_state( 'grants', $now );
		$names = array(
			'h12' => 'shop: the update created a one-time download grant and the download consumed it',
			'h23' => 'shop: no download grant was consumed while the certificate was invalid (no package left the shop)',
			'h33' => 'shop: no download grant was issued for the expired license',
			'h42' => 'shop: the admin update consumed a fresh download grant',
		);
		h_check( $id, $names[ $id ] ?? $id, $expect === $delta[0] . ':' . $delta[1] || ( '1+:1+' === $expect && $delta[0] >= 1 && $delta[1] >= 1 ) || ( '*:0' === $expect && 0 === $delta[1] ), 'issued +' . $delta[0] . ', consumed +' . $delta[1] );
		break;

	case 'shop_expire':
		// TIME SIMULATION (as tests/e2e/lib.php of wp-license): the paid period ended 20 days ago, past any grace.
		global $wpdb;
		$id         = (int) h_state( 'license_id' );
		$t          = $wpdb->prefix . 'wplc_';
		$paid_until = gmdate( 'Y-m-d H:i:s', time() - 20 * DAY_IN_SECONDS );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t}licenses SET paid_until = %s, next_payment_at = IF( renewal_enabled = 1, %s, NULL ) WHERE id = %d", $paid_until, $paid_until, $id ) );
		$wpdb->query( $wpdb->prepare( "UPDATE {$t}entitlements SET ends_at = %s WHERE license_id = %d", $paid_until, $id ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$t}renewals WHERE license_id = %d AND status <> 'paid'", $id ) );
		\WPLC\License\LicenseLifecycle::expire_due_licenses_now();
		h_check( 'h30', 'shop: the license expired (paid period ended 20 days ago) [time simulated]', 'expired' === ( h_license( $id )['status'] ?? '' ), h_license( $id )['status'] ?? '' );
		break;

	case 'shop_renew':
		$id    = (int) h_state( 'license_id' );
		$order = \WPLC\Billing\ManualRenewal::start( $id, (int) h_license( $id )['customer_id'] );
		if ( $order instanceof \WC_Order ) {
			$order->payment_complete( 'e2e-https-renewal' );
		}
		if ( class_exists( 'ActionScheduler_QueueRunner' ) ) {
			\ActionScheduler_QueueRunner::instance()->run( 'HTTPS E2E' );
		}
		h_check( 'h40', 'shop: the customer renewed the license (renewal order paid)', 'active' === ( h_license( $id )['status'] ?? '' ), is_wp_error( $order ) ? $order->get_error_code() : ( h_license( $id )['status'] ?? '' ) );
		break;

	// ---- Client site (Workflow Captain + Workflow Captain Pro from the ZIPs) ------------------------------------------
	case 'client_activate':
		$pro = h_pro();
		h_check( 'h5', 'client: Workflow Captain Pro (ZIP build) loaded, license server is https://shop.test', $pro && 'https://shop.test' === untrailingslashit( (string) WORKFLOW_CAPTAIN_PRO_LICENSE_SERVER ), $pro ? WORKFLOW_CAPTAIN_PRO_VERSION : 'not loaded' );
		$r = $pro->license()->activate( (string) h_state( 'license_key' ) );
		h_check( 'h6', 'client: license activated over HTTPS (signed answer verified with the pinned Ed25519 key)', ! is_wp_error( $r ) && $pro->license()->status()->access && $pro->features()->is_active( 'workflow.webhooks' ), is_wp_error( $r ) ? $r->get_error_code() . ': ' . $r->get_error_message() : $pro->license()->status()->state );
		break;

	case 'client_offer':
		// The real WordPress update check: wordpress.org is answered offline by the test mu-plugin, the Update URI host
		// https://shop.test is asked for real through the updater of the license client.
		$item = h_wp_update_check();
		$want = $param;
		$ids  = array( '0.1.1' => 'h8', '0.1.2' => 'h20' );
		h_check( $ids[ $want ] ?? 'h8', 'client: wp_update_plugins() offers Workflow Captain Pro ' . $want . ' from https://shop.test (package = the updater placeholder, no download link in the transient)', is_array( $item ) && $want === (string) ( $item['new_version'] ?? $item['version'] ?? '' ) && str_starts_with( (string) ( $item['package'] ?? '' ), 'https://shop.test/?wplc-package=' ), $item );
		h_state( 'offer_until', (int) ( h_cache()['offer_until'] ?? 0 ) );
		break;

	case 'client_refresh':
		// The same update check without a record (before the checksum cases; with a license client before 2.5.1 also
		// before each invalid certificate, E2E_REFRESH_BEFORE_FAIL). A fresh answer starts a new offer period.
		$item = h_wp_update_check();
		h_state( 'offer_until', (int) ( h_cache()['offer_until'] ?? 0 ) );
		echo is_array( $item ) ? 'offer ' . ( $item['new_version'] ?? '' ) : 'no offer', "\n";
		break;

	case 'client_lib':
		// Version of the license client library inside the Pro ZIP (the copy that is loaded).
		// The build copies it under the add-on's own namespace (WorkflowCaptainPro\Licensing), so read the loaded class.
		$r = new ReflectionClass( h_pro()->license()->updater() );
		$v = (string) $r->getConstant( 'VERSION' );
		$f = (string) $r->getFileName();
		h_check( 'h4', 'client: license client library loaded from the Pro ZIP (version recorded; 2.5.1 keeps the update offer after a failed update)', '' !== $v && str_contains( (string) $f, '/plugins/workflow-captain-pro/' ), $v . ' ' . str_replace( WP_PLUGIN_DIR . '/', '', (string) $f ) );
		echo 'lib ', $v, "\n";
		break;

	case 'client_cache_save':
		// Snapshot of the updater cache right before an update attempt that must fail.
		h_state( 'cache_snapshot', h_cache() );
		break;

	case 'client_offer_kept':
		// After a failed update ($param names the case): the cache entry is the one from before the attempt, the offer
		// of 0.1.2 is still in it, within its offer period, and WordPress shows it again from the cache alone.
		$now   = time();
		$c     = h_cache();
		$snap  = (array) h_state( 'cache_snapshot' );
		$until = (int) h_state( 'offer_until' );
		list( $item, $requests ) = h_wp_update_check_cached();
		$after = h_cache();
		$ok    = array() !== $c && $c === $snap && $after === $c
			&& '0.1.2' === (string) ( $c['data']['version'] ?? '' ) && ! isset( $c['data']['error'] )
			&& $until > $now && (int) ( $c['offer_until'] ?? 0 ) === $until && (int) ( $c['expires'] ?? 0 ) <= $until
			&& is_array( $item ) && '0.1.2' === (string) ( $item['new_version'] ?? '' ) && str_starts_with( (string) ( $item['package'] ?? '' ), 'https://shop.test/?wplc-package=' )
			&& 0 === $requests;
		h_check(
			'h24/' . $param,
			'client: after the failed update ("' . $param . '") the update cache is unchanged, the offer of 0.1.2 stays within offer_until and wp_update_plugins() shows it again without asking the shop',
			$ok,
			array(
				'cache'         => h_cache_brief( $c ),
				'same_as_before' => $c === $snap,
				'offer_until'   => $until - $now,
				'transient'     => is_array( $item ) ? ( $item['new_version'] ?? '' ) . ' ' . ( $item['package'] ?? '' ) : null,
				'shop_requests' => $requests,
			)
		);
		break;

	case 'client_cache_cleared':
		// Right after a successful update ($param = check id), in a new process that runs the new version.
		// Updater::after_upgrade() clears the cache; WordPress then runs its own wp_update_plugins() on the same
		// upgrader_process_complete (wp-admin/includes/admin-filters.php, added after the add-on's hook), still with the
		// old code loaded, and that refills the cache with an answer for the old version. metadata() ignores an entry of
		// another version, so what counts: no entry for the installed version, none kept from before the update, no offer
		// in the transient, and the next update check asks the shop again and offers nothing.
		$c       = h_cache();
		$snap    = (array) h_state( 'cache_snapshot' );
		$running = h_pro()->license()->client()->product_version();
		$t       = get_site_transient( 'update_plugins' );
		$b       = h_pro()->license()->updater()->basename();
		$r       = is_object( $t ) && isset( $t->response[ $b ] ) ? (array) $t->response[ $b ] : null;
		list( $item, $requests ) = h_wp_update_check_cached();
		$next    = h_cache();
		$ok      = ( array() === $c || ( $running !== ( $c['version'] ?? '' ) && $c !== $snap ) ) && null === $r
			&& null === $item && $requests >= 1 && $running === ( $next['version'] ?? '' ) && $running === (string) ( $next['data']['version'] ?? '' );
		h_check(
			$param,
			'client: after the successful update the updater cache holds nothing for the installed version (cleared; only an answer for the old running version written in the same request, which is ignored), no stale offer, the next check asks the shop',
			$ok,
			array(
				'running'       => $running,
				'cache'         => array() === $c ? 'empty' : h_cache_brief( $c ),
				'kept_from_before' => array() !== $c && $c === $snap,
				'transient'     => $r,
				'next_check'    => array( 'offer' => $item, 'shop_requests' => $requests, 'cache' => h_cache_brief( $next ) ),
			)
		);
		break;

	case 'client_cert_fail':
		// The shop now presents an invalid certificate ($param names it). The check must fail closed: an error from the
		// TLS layer, no update data, no offer.
		$meta   = h_pro()->license()->updater()->metadata( true );
		$err    = (string) ( $meta['error'] ?? $meta['last_error'] ?? '' );
		$direct = wp_safe_remote_get( 'https://shop.test/wp-json/' );
		$detail = 'updater: ' . ( '' !== $err ? $err : wp_json_encode( $meta ) ) . ' | direct: ' . ( is_wp_error( $direct ) ? $direct->get_error_message() : 'HTTP ' . wp_remote_retrieve_response_code( $direct ) );
		$ok     = is_wp_error( $direct ) && 1 === preg_match( '/SSL|certificate/i', $direct->get_error_message() ) && '' !== $err;
		h_check( 'h21/' . $param, 'client: certificate "' . $param . '": TLS verification refuses the shop (fail closed, verification stays on)', $ok, $detail );
		break;

	case 'client_expired':
		$pro = h_pro();
		$pro->license()->refresh( true );
		h_check( 'h31', 'client: after the expiry the license has no access, Pro features are off', ! $pro->license()->status()->access && ! $pro->features()->is_active( 'workflow.webhooks' ), $pro->license()->status()->state );
		$pro->license()->updater()->flush();
		$meta = $pro->license()->updater()->metadata( true );
		h_check( 'h32', 'client: the signed update answer says license_active=false and carries no package', is_array( $meta ) && empty( $meta['license_active'] ) && '' === (string) ( $meta['package'] ?? $meta['package_url'] ?? '' ), $meta );
		// The download gate of the license client itself: right before a download it asks the shop for a fresh grant.
		$updater = $pro->license()->updater();
		$r       = $updater->filter_pre_download( false, $updater->placeholder(), null );
		h_check( 'h34', 'client: the download hook of the updater refuses with the expired license (signed license_active=false, no file)', is_wp_error( $r ) && 'wplc_update_license' === $r->get_error_code(), is_wp_error( $r ) ? $r->get_error_code() . ': ' . $r->get_error_message() : $r );
		break;

	case 'client_renewed':
		$pro = h_pro();
		$pro->license()->refresh( true );
		h_check( 'h41', 'client: after the renewal the license has access again', $pro->license()->status()->access, $pro->license()->status()->state );
		break;

	case 'client_version':
		wp_clean_plugins_cache( false );
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
		$data = get_plugin_data( WP_PLUGIN_DIR . '/workflow-captain-pro/workflow-captain-pro.php', false, false );
		echo $data['Version'], "\n";
		break;

	default:
		WP_CLI::error( 'unknown section ' . $section );
}
