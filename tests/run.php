<?php
/**
 * Tests of the consumer without WordPress: envelope, store (real SQL on SQLite), consumer and privacy, labelled with
 * the conformance numbers of docs/SPEC-suite-events.md, section 14.3.
 *
 *   php tests/run.php
 *
 * @package WorkflowCaptain
 */

require __DIR__ . '/support/bootstrap.php';

use WorkflowCaptain\Adapter\AdapterRegistry;
use WorkflowCaptain\Consumer\Causation;
use WorkflowCaptain\Consumer\Consumer;
use WorkflowCaptain\Consumer\PermanentFailure;
use WorkflowCaptain\Consumer\RetryPlan;
use WorkflowCaptain\Envelope\IdempotencyKey;
use WorkflowCaptain\Envelope\Validator;
use WorkflowCaptain\Privacy\Privacy;
use WorkflowCaptain\Store\EventStore;
use WorkflowCaptain\Store\WpdbEventStore;

$failures = 0;
$passed   = 0;

function check( string $label, bool $ok ): void {
	global $failures, $passed;
	if ( $ok ) {
		++$passed;
		echo "ok   {$label}\n";
	} else {
		++$failures;
		echo "FAIL {$label}\n";
	}
}

/** A fresh site: store, registry with the test adapter, recording dispatcher, fixed clock, consumer. */
function site( ?PDO $pdo = null, string $prefix = 'wp_', int $blog_id = 1 ): object {
	$pdo = $pdo ?? FakeWpdb::memory();
	$db  = new FakeWpdb( $pdo, $prefix );
	$db->create_tables();
	$s             = new stdClass();
	$s->db         = $db;
	$s->store      = new WpdbEventStore( $db );
	$s->adapter    = new TestAdapter();
	$s->registry   = new AdapterRegistry();
	$s->registry->add( $s->adapter );
	$s->dispatcher = new RecordingDispatcher();
	$s->clock      = new FixedClock();
	$s->rejected   = array();
	$s->consumer   = new Consumer(
		$s->store,
		$s->registry,
		$s->dispatcher,
		$s->clock,
		$blog_id,
		function ( array $codes ) use ( $s ): void {
			$s->rejected[] = $codes;
		}
	);
	return $s;
}

function checkin( string $ticket = '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', string $key = 'scan-1', array $data = array() ): array {
	return array(
		'type'          => 'pass.ticket.checked_in',
		'subject'       => array( 'type' => 'ticket', 'id' => $ticket, 'id_kind' => 'public' ),
		'data'          => $data + array( 'checkin_source' => 'scanner', 'device_id' => 4, 'area_id' => 0 ),
		'actor_user_id' => 17,
		'discriminator' => $key,
	);
}

function only_row( object $s ): array {
	$rows = $s->store->find( array(), 10, 0 );
	return $rows[0] ?? array();
}

// ---------------------------------------------------------------------------------------------------------------
// Envelope validator against the examples and counter-examples of docs/ (same set as bin/validate-spec-examples.py).

$examples = glob( WORKFLOW_CAPTAIN_PATH . 'docs/examples/*.json' );
check( 'examples found (' . count( $examples ) . ')', count( $examples ) >= 30 );
foreach ( $examples as $file ) {
	$doc = json_decode( file_get_contents( $file ), true );
	check( 'validator accepts ' . basename( $file ), Validator::is_valid( $doc ) );
}
$base   = json_decode( file_get_contents( WORKFLOW_CAPTAIN_PATH . 'docs/examples/pass.ticket.checked_in.json' ), true );
$caused = json_decode( file_get_contents( WORKFLOW_CAPTAIN_PATH . 'docs/examples/voucher.voucher.issued_standalone.json' ), true );
$mut    = static function ( array $doc, array $path, $value = '__delete__' ): array {
	$node = &$doc;
	foreach ( array_slice( $path, 0, -1 ) as $part ) {
		$node = &$node[ $part ];
	}
	if ( '__delete__' === $value ) {
		unset( $node[ end( $path ) ] );
	} else {
		$node[ end( $path ) ] = $value;
	}
	return $doc;
};
$counter = array(
	'missing id'                       => $mut( $base, array( 'id' ) ),
	'id is not a UUID v4'              => $mut( $base, array( 'id' ), 'b81bb38e-5237-5cc6-9883-f1d39783f237' ),
	'unknown top-level field'          => $mut( $base, array( 'payload' ), array( 'x' => 1 ) ),
	'unknown product prefix in type'   => $mut( $base, array( 'type' ), 'shop.order.paid' ),
	'local time instead of UTC'        => $mut( $base, array( 'occurred_at' ), '2026-11-16 18:02:11' ),
	'e-mail address as subject'        => $mut( $base, array( 'subject', 'id' ), 'kunde@example.com' ),
	'data carries a code'              => $mut( $base, array( 'data', 'code' ), 'ABCD-1234' ),
	'data carries a voucher code'      => $mut( $base, array( 'data', 'voucher_code' ), 'ABCD-1234' ),
	'partner code under another name'  => $mut( $base, array( 'data', 'partner_code_secret' ), 'x' ),
	'data carries a ticket code'       => $mut( $base, array( 'data', 'ticket_code' ), 'ABCD-1234' ),
	'data carries an e-mail'           => $mut( $base, array( 'data', 'customer_email' ), 'kunde@example.com' ),
	'data carries a license key'       => $mut( $base, array( 'data', 'license_key' ), 'WPLC-XXXX' ),
	'data carries a name'              => $mut( $base, array( 'data', 'attendee_name' ), 'Erika Muster' ),
	'nested data'                      => $mut( $base, array( 'data', 'order' ), array( 'id' => 1 ) ),
	'actor is not a user ID'           => $mut( $base, array( 'actor_user_id' ), 'erika' ),
	'actor 0'                          => $mut( $base, array( 'actor_user_id' ), 0 ),
	'causation without workflow'       => $mut( $caused, array( 'caused_by_workflow_id' ) ),
	'causation with depth 0'           => $mut( $caused, array( 'chain_depth' ), 0 ),
	'workflow without causation'       => $mut( $base, array( 'caused_by_workflow_id' ), 12 ),
	'depth without causation'          => $mut( $base, array( 'chain_depth' ), 2 ),
	'spec version of another major'    => $mut( $base, array( 'spec_version' ), '2.0' ),
	'depth over 8'                     => $mut( $caused, array( 'chain_depth' ), 9 ),
	'25 data fields'                   => $mut( $base, array( 'data' ), array_combine( array_map( fn( $i ) => 'f' . $i, range( 1, 25 ) ), range( 1, 25 ) ) ),
	'data value longer than 191'       => $mut( $base, array( 'data', 'checkin_source' ), str_repeat( 'a', 192 ) ),
);
foreach ( $counter as $label => $doc ) {
	check( 'validator rejects: ' . $label, ! Validator::is_valid( $doc ) );
}
check( 'violation codes carry no value', ! str_contains( implode( ',', Validator::violations( $counter['data carries an e-mail'] ) ), 'example.com' ) );
check( 'partner_code is allowed (D8b)', Validator::is_valid( $mut( $base, array( 'data', 'partner_code' ), 'MARIA10' ) ) );
// F-20 and F-22: WordPress, WooCommerce and own connectors (4.7, 4.8)
$woo = $mut( $mut( $base, array( 'type' ), 'woocommerce.order.paid' ), array( 'source', 'product' ), 'woocommerce' );
check( 'F-20 woocommerce.* with source.product woocommerce is valid', Validator::is_valid( $woo ) );
$x = $mut( $mut( $base, array( 'type' ), 'xlearnboatingconnector.entitlement.changed' ), array( 'source', 'product' ), 'learnboating-connector' );
check( 'F-22 connector type x<key> with its key as product is valid', Validator::is_valid( $x ) );
check( 'F-22 connector type with another connector key is rejected', in_array( 'type:product_mismatch', Validator::violations( $mut( $x, array( 'source', 'product' ), 'other-connector' ) ), true ) );
check( 'F-22 connector type from a Captain product is rejected', in_array( 'type:product_mismatch', Validator::violations( $mut( $x, array( 'source', 'product' ), 'pass-captain' ) ), true ) );
check( 'F-22 Captain type from a connector key is rejected', in_array( 'type:product_mismatch', Validator::violations( $mut( $base, array( 'source', 'product' ), 'learnboating-connector' ) ), true ) );
check( 'F-22 connector key rules: no upper case, no leading hyphen, not a suite product', ! Validator::is_connector( 'Shop' ) && ! Validator::is_connector( '-shop' ) && ! Validator::is_connector( 'pass-captain' ) && Validator::is_connector( 'shop' ) );

// Idempotency key (R-7.8)
check( 'idempotency key matches R-7.8', hash( 'sha256', '1|1|pass.order.paid|order|abc|once' ) === IdempotencyKey::make( 1, 1, 'pass.order.paid', 'order', 'abc', IdempotencyKey::ONCE ) );
check( 'status change discriminator cuts to the second', 'a>b@2026-11-16T10:00:00' === IdempotencyKey::status_change( 'a', 'b', '2026-11-16T10:00:00.123Z' ) );

// ---------------------------------------------------------------------------------------------------------------
// C-1, C-11, C-12: guard over the shipped files, and its self-test with planted code.

exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/license-guard.php' ) . ' 2>&1', $out, $code );
check( 'C-1 license guard passes on the shipped files', 0 === $code );
$tmp = sys_get_temp_dir() . '/wfc-guard-' . bin2hex( random_bytes( 4 ) );
mkdir( $tmp . '/src', 0777, true );
file_put_contents( $tmp . '/workflow-captain.php', "<?php\n" );
foreach ( array(
	"\$c = new LicenseClient();"                 => 'license client',
	"if ( allows_entitlement( 'x' ) ) {}"        => 'entitlement',
	"\$k = 'voucher-captain-pro';"               => 'product key',
	"wp_set_current_user( 1 );"                  => 'wp_set_current_user',
	"add_filter( 'pre_wp_mail', '__return_true' );" => 'mail filter',
	"\$r = 'workflow.advanced_logic';"          => 'Pro right in a hint (E-S8: grey line without function code)',
	"\$r = 'workflow.branding';"                => 'reserved Pro right workflow.branding (E-S8)',
	"\$r = 'workflow.webhooks';"                => 'Pro right workflow.webhooks',
) as $line => $what ) {
	file_put_contents( $tmp . '/src/Planted.php', "<?php\n{$line}\n" );
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/license-guard.php' ) . ' ' . escapeshellarg( $tmp ) . ' 2>&1', $o, $c );
	check( 'guard self-test finds planted ' . $what, 1 === $c );
}
array_map( 'unlink', glob( $tmp . '/src/*' ) );
unlink( $tmp . '/workflow-captain.php' );
rmdir( $tmp . '/src' );
rmdir( $tmp );

// ---------------------------------------------------------------------------------------------------------------
// Uninstall runs without the plugin's autoloader (WordPress includes only uninstall.php). Found in the E2E run
// (docs/E2E-RESULTS.md): Install::deactivate() needed the Scheduler class, which uninstall.php did not load.

$wfc_uninstall = static function ( string $settings ): array {
	$stub = sys_get_temp_dir() . '/wfc-uninstall-' . bin2hex( random_bytes( 4 ) ) . '.php';
	file_put_contents(
		$stub,
		'<?php
define( "ABSPATH", "/" );
define( "WP_UNINSTALL_PLUGIN", "workflow-captain/workflow-captain.php" );
$GLOBALS["log"] = array();
final class Stub_Db { public $prefix = "wp_"; public $options = "wp_options"; public $usermeta = "wp_usermeta"; public function query( $q ) { $GLOBALS["log"][] = $q; return true; } public function get_blog_prefix() { return $this->prefix; } public function delete( $t, $w ) { $GLOBALS["log"][] = "delete:" . $t . ":" . implode( ",", $w ); return 1; } }
final class Stub_Role { public function remove_cap( $c ) { $GLOBALS["log"][] = "cap:" . $c; } }
$wpdb = new Stub_Db();
function is_multisite() { return false; }
function get_option( $o, $d = false ) { return "workflow_captain_settings" === $o ? ' . $settings . ' : $d; }
function delete_option( $o ) { $GLOBALS["log"][] = "option:" . $o; return true; }
function wp_roles() { return (object) array( "role_objects" => array( "administrator" => new Stub_Role() ) ); }
function wp_clear_scheduled_hook( $h ) { $GLOBALS["log"][] = "cron:" . $h; return 0; }
function as_unschedule_all_actions( $h, $a = array(), $g = "" ) { $GLOBALS["log"][] = "as:" . $h . ":" . $g; }
require ' . var_export( dirname( __DIR__ ) . '/uninstall.php', true ) . ';
echo json_encode( $GLOBALS["log"] );
'
	);
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $stub ) . ' 2>&1', $out, $code );
	unlink( $stub );
	return array( $code, json_decode( (string) end( $out ), true ) );
};
list( $wfc_code, $wfc_log ) = $wfc_uninstall( 'array( "delete_data_on_uninstall" => 1 )' );
check( 'uninstall.php runs without the plugin autoloader (drops tables, options, caps, clears both worker plans when chosen)', 0 === $wfc_code && is_array( $wfc_log ) && in_array( 'DROP TABLE IF EXISTS wp_workflow_captain_events', $wfc_log, true ) && in_array( 'option:workflow_captain_settings', $wfc_log, true ) && in_array( 'cap:manage_workflow_captain', $wfc_log, true ) && in_array( 'delete:wp_usermeta:wp_workflow_captain_unsubscribed', $wfc_log, true ) && in_array( 'as:workflow_captain_process_events:workflow-captain', $wfc_log, true ) && in_array( 'cron:workflow_captain_daily_maintenance', $wfc_log, true ) );
check( 'P4 uninstall removes the settings backup (addresses) and the plugin transients (import preview per user)', is_array( $wfc_log ) && in_array( 'option:workflow_captain_settings_backup', $wfc_log, true ) && array() !== array_filter( $wfc_log, static fn( $q ): bool => str_starts_with( $q, 'DELETE FROM wp_options' ) && str_contains( $q, '\\_transient\\_workflow\\_captain\\_%' ) && str_contains( $q, '\\_transient\\_timeout\\_workflow\\_captain\\_%' ) ) );
list( $wfc_code, $wfc_log ) = $wfc_uninstall( 'array( "batch" => 25 )' );
check( 'SET-WC-05 uninstall keeps tables, options and caps by default (E-S6), clears only the worker plan', 0 === $wfc_code && is_array( $wfc_log ) && array() === array_filter( $wfc_log, static fn( $l ) => str_starts_with( $l, 'DROP' ) || str_starts_with( $l, 'delete:' ) || str_starts_with( $l, 'option:' ) || str_starts_with( $l, 'cap:' ) ) && in_array( 'cron:workflow_captain_daily_maintenance', $wfc_log, true ) );
list( $wfc_code, $wfc_log ) = $wfc_uninstall( 'false' );
check( 'SET-WC-05 uninstall without any stored settings keeps the data too', 0 === $wfc_code && array() === array_filter( (array) $wfc_log, static fn( $l ) => str_starts_with( $l, 'DROP' ) ) );

// ---------------------------------------------------------------------------------------------------------------
// Multisite: a site created while the plugin is network-active gets its tables at once (wp_initialize_site). Found in
// the E2E run (docs/E2E-RESULTS.md): until then the new site had no tables before its first admin/cron/CLI request.

$wfc_dir = sys_get_temp_dir() . '/wfc-newsite-' . bin2hex( random_bytes( 4 ) );
mkdir( $wfc_dir . '/wp-admin/includes', 0777, true );
file_put_contents( $wfc_dir . '/wp-admin/includes/upgrade.php', '<?php function dbDelta( $q ) { preg_match( "/CREATE TABLE (\\S+)/", $q, $m ); $GLOBALS["log"][] = "table:" . $m[1]; }' );
file_put_contents(
	$wfc_dir . '/run.php',
	'<?php
define( "ABSPATH", ' . var_export( $wfc_dir . '/', true ) . ' );
define( "WORKFLOW_CAPTAIN_FILE", "/plugins/workflow-captain/workflow-captain.php" );
define( "WORKFLOW_CAPTAIN_DB_VERSION", "4" );
define( "HOUR_IN_SECONDS", 3600 ); define( "MINUTE_IN_SECONDS", 60 );
spl_autoload_register( static function ( $c ) { $f = ' . var_export( dirname( __DIR__ ) . '/src/', true ) . ' . str_replace( "\\\\", "/", substr( $c, 16 ) ) . ".php"; if ( str_starts_with( $c, "WorkflowCaptain\\\\" ) && is_readable( $f ) ) { require_once $f; } } );
$GLOBALS["log"] = array(); $GLOBALS["blog"] = 1; $GLOBALS["network"] = array( "workflow-captain/workflow-captain.php" => 1 );
final class Stub_Db { public $prefix = "wp_"; public $options = "wp_options"; public function get_charset_collate() { return ""; } public function suppress_errors( $s = true ) { return false; } public function insert( $t, $d ) { $GLOBALS["log"][] = "insert:" . $d["option_name"] . "@" . $GLOBALS["blog"]; return 1; } public function prepare( $q, ...$a ) { return $q; } public function get_var( $q ) { return null; } public function query( $q ) { return 0; } }
final class Stub_Role { public function has_cap( $c ) { return false; } public function add_cap( $c ) { $GLOBALS["log"][] = "cap:" . $c; } }
$wpdb = new Stub_Db();
function is_multisite() { return true; }
function plugin_basename( $f ) { return "workflow-captain/workflow-captain.php"; }
function get_site_option( $o, $d = false ) { return $GLOBALS["network"]; }
function switch_to_blog( $id ) { $GLOBALS["blog"] = $id; $GLOBALS["wpdb"]->prefix = "wp_" . $id . "_"; }
function restore_current_blog() { $GLOBALS["blog"] = 1; $GLOBALS["wpdb"]->prefix = "wp_"; }
function update_option( $o, $v, $a = null ) { $GLOBALS["log"][] = "option:" . $o . "@" . $GLOBALS["blog"]; }
function get_option( $o, $d = false ) { return $d; } function add_option( $o, $v = "", $x = "", $a = null ) { return true; } function delete_option( $o ) { return true; }
function get_role( $r ) { return new Stub_Role(); }
function add_filter( ...$a ) {} function did_action( $h ) { return 1; } function doing_action( $h ) { return false; }
function wp_next_scheduled( $h ) { return false; }
function wp_schedule_event( $t, $r, $h ) { $GLOBALS["log"][] = "cron:" . $h . "@" . $GLOBALS["blog"]; }
function wp_clear_scheduled_hook( $h ) {}
\WorkflowCaptain\Install::initialize_site( (object) array( "blog_id" => 7 ) );
$GLOBALS["network"] = array();
$GLOBALS["log"][] = "--";
\WorkflowCaptain\Install::initialize_site( (object) array( "blog_id" => 8 ) );
echo json_encode( $GLOBALS["log"] );
'
);
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $wfc_dir . '/run.php' ) . ' 2>&1', $wfc_out2, $wfc_code2 );
unlink( $wfc_dir . '/run.php' );
unlink( $wfc_dir . '/wp-admin/includes/upgrade.php' );
rmdir( $wfc_dir . '/wp-admin/includes' );
rmdir( $wfc_dir . '/wp-admin' );
rmdir( $wfc_dir );
$wfc_log2 = json_decode( (string) end( $wfc_out2 ), true );
$wfc_cut  = is_array( $wfc_log2 ) ? array_search( '--', $wfc_log2, true ) : false;
check( 'WF-MS new site while network-active: tables, schema option, caps and worker plan on that site; nothing when not network-active', 0 === $wfc_code2 && false !== $wfc_cut && in_array( 'table:wp_7_workflow_captain_events', $wfc_log2, true ) && in_array( 'option:workflow_captain_db_version@7', $wfc_log2, true ) && in_array( 'cap:manage_workflow_captain', $wfc_log2, true ) && in_array( 'cron:workflow_captain_daily_maintenance@7', $wfc_log2, true ) && count( $wfc_log2 ) - 1 === $wfc_cut && str_contains( (string) file_get_contents( dirname( __DIR__ ) . '/workflow-captain.php' ), "add_action( 'wp_initialize_site', array( '\\WorkflowCaptain\\Install', 'initialize_site' )" ) );

// WF-AUD-K-06: network-wide deactivation clears worker plan and maintenance on every site, a single one only its own.
$wfc_k06 = sys_get_temp_dir() . '/wfc-netdeact-' . bin2hex( random_bytes( 4 ) ) . '.php';
file_put_contents(
	$wfc_k06,
	'<?php
define( "ABSPATH", "/" );
spl_autoload_register( static function ( $c ) { $f = ' . var_export( dirname( __DIR__ ) . '/src/', true ) . ' . str_replace( "\\\\", "/", substr( $c, 16 ) ) . ".php"; if ( str_starts_with( $c, "WorkflowCaptain\\\\" ) && is_readable( $f ) ) { require_once $f; } } );
$GLOBALS["log"] = array(); $GLOBALS["blog"] = 1;
function is_multisite() { return true; }
function get_sites( $a ) { return array( 1, 2, 5 ); }
function switch_to_blog( $id ) { $GLOBALS["blog"] = $id; }
function restore_current_blog() { $GLOBALS["blog"] = 1; }
function wp_clear_scheduled_hook( $h ) { $GLOBALS["log"][] = $h . "@" . $GLOBALS["blog"]; return 0; }
function as_unschedule_all_actions( $h, $a = array(), $g = "" ) { $GLOBALS["log"][] = "as:" . $h . "@" . $GLOBALS["blog"]; }
\\WorkflowCaptain\\Install::deactivate( true );
$GLOBALS["log"][] = "--";
\\WorkflowCaptain\\Install::deactivate( false );
echo json_encode( $GLOBALS["log"] );
'
);
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $wfc_k06 ) . ' 2>&1', $wfc_out6, $wfc_code6 );
unlink( $wfc_k06 );
$wfc_log6 = json_decode( (string) end( $wfc_out6 ), true );
$wfc_cut6 = is_array( $wfc_log6 ) ? array_search( '--', $wfc_log6, true ) : false;
$wfc_net6 = false === $wfc_cut6 ? array() : array_slice( $wfc_log6, 0, $wfc_cut6 );
check(
	'K-06 network-wide deactivation clears worker (WP-Cron and Action Scheduler) and maintenance on every site; single deactivation only the current one' . ( 0 === $wfc_code6 ? '' : ': ' . implode( ' ', $wfc_out6 ) ),
	0 === $wfc_code6 && array() === array_diff( array( 'workflow_captain_process_events@2', 'as:workflow_captain_process_events@5', 'workflow_captain_daily_maintenance@5', 'workflow_captain_daily_maintenance@1' ), $wfc_net6 ) && 9 === count( $wfc_net6 )
	&& array( 'workflow_captain_process_events@1', 'as:workflow_captain_process_events@1', 'workflow_captain_daily_maintenance@1' ) === array_slice( $wfc_log6, $wfc_cut6 + 1 )
	&& str_contains( (string) file_get_contents( dirname( __DIR__ ) . '/workflow-captain.php' ), "register_deactivation_hook( __FILE__, array( '\\WorkflowCaptain\\Install', 'deactivate' ) );" )
);

// WF-CORE-07: "wp workflow-captain migrate" reports what the upgrade did, although boot() already ran it while WP-CLI
// loaded the plugin. Found in the E2E third run (docs/E2E-RESULTS.md): a resumed upgrade (stale lock) and the upgrade
// from an older schema were done silently; migrate only said "Schema 4 in place".
$wfc_dir = sys_get_temp_dir() . '/wfc-migrate-' . bin2hex( random_bytes( 4 ) );
mkdir( $wfc_dir . '/wp-admin/includes', 0777, true );
file_put_contents( $wfc_dir . '/wp-admin/includes/upgrade.php', '<?php function dbDelta( $q ) {}' );
file_put_contents(
	$wfc_dir . '/run.php',
	'<?php
define( "ABSPATH", ' . var_export( $wfc_dir . '/', true ) . ' );
define( "WP_CLI", true );
define( "WORKFLOW_CAPTAIN_DB_VERSION", "4" );
spl_autoload_register( static function ( $c ) { $f = ' . var_export( dirname( __DIR__ ) . '/src/', true ) . ' . str_replace( "\\\\", "/", substr( $c, 16 ) ) . ".php"; if ( str_starts_with( $c, "WorkflowCaptain\\\\" ) && is_readable( $f ) ) { require_once $f; } } );
$GLOBALS["opt"] = array( "workflow_captain_db_version" => "3", "workflow_captain_upgrade_lock" => (string) ( time() - 700 ) );
$GLOBALS["cli"] = array();
// Options table of the upgrade lock (AtomicOption, WF-AUD-K-05): INSERT fails on an existing name, UPDATE compares.
final class Stub_Db { public $prefix = "wp_"; public $options = "wp_options"; public function get_charset_collate() { return ""; } public function suppress_errors( $s = true ) { return false; } public function insert( $t, $d ) { if ( isset( $GLOBALS["opt"][ $d["option_name"] ] ) ) { return false; } $GLOBALS["opt"][ $d["option_name"] ] = $d["option_value"]; return 1; } public function prepare( $q, ...$a ) { return array( $q, $a ); } public function get_var( $p ) { return $GLOBALS["opt"][ $p[1][0] ] ?? null; } public function query( $p ) { list( $v, $n, $e ) = $p[1]; if ( ( $GLOBALS["opt"][ $n ] ?? null ) !== $e ) { return 0; } $GLOBALS["opt"][ $n ] = $v; return 1; } }
final class WP_CLI { public static function line( $m ) { $GLOBALS["cli"][] = "line:" . $m; } public static function warning( $m ) { $GLOBALS["cli"][] = "warning:" . $m; } public static function success( $m ) { $GLOBALS["cli"][] = "success:" . $m; } public static function error( $m ) { $GLOBALS["cli"][] = "error:" . $m; throw new RuntimeException( $m ); } }
$wpdb = new Stub_Db();
function get_option( $o, $d = false ) { return $GLOBALS["opt"][ $o ] ?? $d; }
function add_option( $o, $v = "", $x = "", $a = null ) { if ( isset( $GLOBALS["opt"][ $o ] ) ) { return false; } $GLOBALS["opt"][ $o ] = $v; return true; }
function update_option( $o, $v, $a = null ) { $GLOBALS["opt"][ $o ] = $v; return true; }
function delete_option( $o ) { unset( $GLOBALS["opt"][ $o ] ); return true; }
function get_current_user_id() { return 0; }
function get_role( $r ) { return null; }
\WorkflowCaptain\Install::maybe_upgrade(); // What boot() does in every WP-CLI process.
( new \WorkflowCaptain\Cli\Command() )->migrate();
echo json_encode( array( "cli" => $GLOBALS["cli"], "version" => $GLOBALS["opt"]["workflow_captain_db_version"], "lock" => isset( $GLOBALS["opt"]["workflow_captain_upgrade_lock"] ) ) );
'
);
exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( $wfc_dir . '/run.php' ) . ' 2>&1', $wfc_out3, $wfc_code3 );
unlink( $wfc_dir . '/run.php' );
unlink( $wfc_dir . '/wp-admin/includes/upgrade.php' );
rmdir( $wfc_dir . '/wp-admin/includes' );
rmdir( $wfc_dir . '/wp-admin' );
rmdir( $wfc_dir );
$wfc_r3 = json_decode( (string) end( $wfc_out3 ), true );
$wfc_c3 = is_array( $wfc_r3 ) ? implode( "\n", $wfc_r3['cli'] ) : implode( "\n", $wfc_out3 );
check( 'WF-CORE-07 migrate reports the upgrade that boot() ran in the same WP-CLI process (from 3 to 4, resumed after a stale lock)', 0 === $wfc_code3 && '4' === ( $wfc_r3['version'] ?? '' ) && false === ( $wfc_r3['lock'] ?? true ) && str_contains( $wfc_c3, 'line:Upgraded from schema 3 to 4.' ) && str_contains( $wfc_c3, 'warning:An earlier upgrade had stopped half-way' ) && str_contains( $wfc_c3, 'success:Schema 4 in place.' ) );

// WF-BUILDER-09 / WF-SET-15: every visible form control the admin pages print has an accessible name. Found by axe-core in
// the E2E run (docs/E2E-RESULTS.md): the import file field of the workflow list had no label.
$wfc_unlabelled = array();
foreach ( glob( __DIR__ . '/../src/Admin/*.php' ) as $wfc_file ) {
	$wfc_src = (string) file_get_contents( $wfc_file );
	foreach ( explode( "\n", $wfc_src ) as $wfc_line ) {
		if ( ! preg_match( '/<(input|select|textarea)\b/', $wfc_line ) || preg_match( '/<input type="(hidden|submit|button)"/', $wfc_line ) ) {
			continue;
		}
		$wfc_id = preg_match( '/<(?:input|select|textarea)\b[^\n]*?\bid="([^"\']+)"/', $wfc_line, $wfc_i ) ? $wfc_i[1] : null;
		$wfc_ok = str_contains( $wfc_line, '<label' ) || str_contains( $wfc_line, 'aria-label' ) || str_contains( $wfc_line, 'aria-labelledby' )
			|| ( null !== $wfc_id && str_contains( $wfc_src, 'for="' . $wfc_id . '"' ) )
			|| preg_match( '/\bid="\' \. esc_attr\( \$id \)/', $wfc_line ); // Settings fields: label for="$id" printed by the same helper.
		if ( ! $wfc_ok ) {
			$wfc_unlabelled[] = basename( $wfc_file ) . ': ' . trim( substr( trim( $wfc_line ), 0, 80 ) );
		}
	}
}
check( 'WF-BUILDER-09 admin form controls have a label (wrapped, for=id or aria-label)' . ( $wfc_unlabelled ? ': ' . implode( '; ', $wfc_unlabelled ) : '' ), array() === $wfc_unlabelled );

// P5 (settings transfer review, browser run at 1280 and 375 px):
$wfc_sp = (string) file_get_contents( __DIR__ . '/../src/Admin/SettingsPage.php' );
// - a capability key is no accessible name: the role checkboxes said "view_workflow_logs" and not which role.
check( 'P5 role checkboxes are named by right and role, not by the capability key', ! str_contains( $wfc_sp, "aria-label=\"' . esc_attr( \$cap ) . '\"" ) && str_contains( $wfc_sp, "sprintf( __( '%1\$s – %2\$s', 'workflow-captain' ), \$label, \$name )" ) );
// - a save through options.php reports as setting "general"; only the plugin's own setting was printed (no feedback).
check( 'P5 settings page prints the "saved" message of options.php', str_contains( $wfc_sp, "settings_errors( 'general' );" ) );
// - every button printed with submit_button() on one tab had id="submit" (status tab: four times).
preg_match_all( "/submit_button\(([^;]*)\);/", $wfc_sp, $wfc_sb );
$wfc_noid = array_filter( $wfc_sb[1], static fn( $b ) => ! str_contains( $b, "'id'" ) );
check( 'P5 submit buttons of the settings page carry their own id (no duplicate id="submit")' . ( $wfc_noid ? ': ' . count( $wfc_noid ) . ' without' : '' ), array() === $wfc_noid );
// - the irreversible undo had no confirmation, the reset had one.
check( 'P5 undo of the settings asks for confirmation like the reset', 1 === preg_match( "/'id'\s*=>\s*'wfc-undo-submit'.*?'onclick'\s*=>\s*'return confirm\(/s", $wfc_sp ) );
// - the error of a field is read before its help text, and the recipients field shows its own error.
check( 'P5 a field error comes first in aria-describedby and the recipients field can show one', str_contains( $wfc_sp, "self::described( isset( \$errors[ \$id ] ) ? \$id . '-error' : '', '' !== \$help ? \$id . '-help' : ''" ) && str_contains( $wfc_sp, 'id="wfc-recipients-error"' ) && str_contains( (string) file_get_contents( __DIR__ . '/../src/Admin/SettingsPage.php' ), "array( Notifications::class, 'sanitize_and_report' )" ) );

// Found in the E2E third run with the wp-admin styles (docs/E2E-RESULTS.md, "Dritter Lauf"):
// - WF-SET-13: every audit entry the core writes has a readable label on the status tab ("run_export" showed its key).
$wfc_settings = (string) file_get_contents( __DIR__ . '/../src/Admin/SettingsPage.php' );
$wfc_nolabel  = array();
foreach ( glob( __DIR__ . '/../src/{,*/}*.php', GLOB_BRACE ) as $wfc_file ) {
	preg_match_all( "/Audit::record\\(\\s*'([a-z_]+)'\\s*,/", (string) file_get_contents( $wfc_file ), $wfc_m );
	foreach ( $wfc_m[1] as $wfc_key ) {
		if ( ! preg_match( "/'" . $wfc_key . "'\\s*=>\\s*__\\(/", $wfc_settings ) ) {
			$wfc_nolabel[] = $wfc_key;
		}
	}
}
check( 'WF-SET-13 every audit entry written by the core has a label on the status tab' . ( $wfc_nolabel ? ': ' . implode( ', ', array_unique( $wfc_nolabel ) ) : '' ), array() === $wfc_nolabel );
// - WCAG 2.1.1: below 782 px every data table scrolls in its own box, so each one must be focusable (axe
//   "scrollable-region-focusable" on the status tab: status and audit tables had no focusable content).
$wfc_notab = array();
foreach ( glob( __DIR__ . '/../src/Admin/*.php' ) as $wfc_file ) {
	preg_match_all( '/<table class="widefat[^>]*>/', (string) file_get_contents( $wfc_file ), $wfc_m );
	foreach ( $wfc_m[0] as $wfc_tag ) {
		if ( ! str_contains( $wfc_tag, 'tabindex="0"' ) ) {
			$wfc_notab[] = basename( $wfc_file );
		}
	}
}
check( 'WF-BUILDER-09 data tables of the admin pages are focusable scroll regions (tabindex="0")' . ( $wfc_notab ? ': ' . implode( ', ', $wfc_notab ) : '' ), array() === $wfc_notab );
// - WCAG 2.5.8: the small text buttons of the builder (× of a rule) are targets of at least 24 x 24 px.
check( 'WF-BUILDER-09 small text buttons of the builder are at least 24 x 24 px', 1 === preg_match( '/\.wfc-builder \.button-link \{[^}]*min-height: 24px;[^}]*min-width: 24px;/', (string) file_get_contents( __DIR__ . '/../assets/css/builder.css' ) ) );

// WF-BUILDER-09 / WCAG 2.5.8: a confirmation checkbox (16 px) sits in a label of class wfc-confirm, which the admin style
// makes 24 px high; the E2E second run measured the pause box 10 px from the next button (docs/E2E-RESULTS.md).
$wfc_small = array();
foreach ( glob( __DIR__ . '/../src/Admin/*.php' ) as $wfc_file ) {
	foreach ( explode( "\n", (string) file_get_contents( $wfc_file ) ) as $wfc_line ) {
		if ( preg_match( '/<input type="checkbox" name="confirm"/', $wfc_line ) && ! str_contains( $wfc_line, '<label class="wfc-confirm">' ) ) {
			$wfc_small[] = basename( $wfc_file );
		}
	}
}
check( 'WF-BUILDER-09 confirmation boxes have a 24 px label target' . ( $wfc_small ? ': ' . implode( ', ', $wfc_small ) : '' ), array() === $wfc_small && str_contains( (string) file_get_contents( __DIR__ . '/../src/Plugin.php' ), 'label.wfc-confirm{display:inline-block;min-height:24px' ) );

// Automated a11y run of 30.11.2026 (axe-core WCAG 2.1/2.2 AA + best practice, keyboard; every admin page, every settings
// tab, run list and detail, setup steps, unsubscribe pages; 1280 and 390 px; en_US and de_DE):
// - WCAG 2.5.3: no link or button whose visible text is missing from its aria-label ("Show in editor" was named "Show
//   node mail in the editor", a time was named "View run 4"); the extra words are screen reader text after the visible text.
$wfc_mismatch = array();
foreach ( glob( __DIR__ . '/../src/Admin/*.php' ) as $wfc_file ) {
	$wfc_src = (string) file_get_contents( $wfc_file );
	foreach ( array( 'Show in editor' => 'Show node', 'self::time_html( $summary' => 'View run' ) as $wfc_visible => $wfc_label ) {
		foreach ( explode( "\n", $wfc_src ) as $wfc_line ) {
			if ( str_contains( $wfc_line, $wfc_visible ) && str_contains( $wfc_line, "aria-label=\"' . esc_attr( sprintf( __( '" . $wfc_label ) ) {
				$wfc_mismatch[] = basename( $wfc_file ) . ': ' . $wfc_visible;
			}
		}
	}
}
check( 'WF-BUILDER-09 links name their visible text first (WCAG 2.5.3)' . ( $wfc_mismatch ? ': ' . implode( ', ', $wfc_mismatch ) : '' ), array() === $wfc_mismatch && str_contains( (string) file_get_contents( __DIR__ . '/../src/Admin/WorkflowsPage.php' ), "esc_html__( 'Show in editor', 'workflow-captain' ) . '<span class=\"screen-reader-text\"> (" ) );
// - WF-SET-15: the tab row of the settings is a named navigation and marks the open tab for screen readers (only its
//   colour did); the redacted event data of a run is a named, focusable region (aria-label on a bare <pre> is ignored).
$wfc_sp = (string) file_get_contents( __DIR__ . '/../src/Admin/SettingsPage.php' );
check( 'WF-SET-15 settings tabs: named navigation, open tab with aria-current="page"', str_contains( $wfc_sp, '<nav class="nav-tab-wrapper" aria-label="\' . esc_attr__( \'Settings sections\'' ) && str_contains( $wfc_sp, "' nav-tab-active\" aria-current=\"page' : ''" ) );
check( 'WF-BUILDER-09 run detail: event data is a named region', str_contains( (string) file_get_contents( __DIR__ . '/../src/Admin/WorkflowsPage.php' ), '<pre tabindex="0" role="region" aria-label="' ) );
// - WCAG 2.4.2: every settings tab, run, workflow in the editor and setup step had the window title of its menu entry
//   ("Settings ‹ Site"), the first thing a screen reader says after loading; the part now comes first.
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $text ) {
		return trim( strip_tags( (string) $text ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- test stub.
	}
}
if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}
if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}
$wfc_get = $_GET;
$_GET    = array( 'page' => 'workflow-captain-settings' );
\WorkflowCaptain\Admin\PageTitle::register( 'workflow-captain-settings', static fn() => 'Execution' );
\WorkflowCaptain\Admin\PageTitle::register( 'workflow-captain-runs', static fn() => 'Run 4' );
$wfc_title = apply_filters( 'admin_title', 'Settings ‹ Site — WordPress', 'Settings' );
$_GET      = array( 'page' => 'workflow-captain-runs' );
$wfc_runs  = apply_filters( 'admin_title', 'Runs ‹ Site — WordPress', 'Runs' );
$_GET      = $wfc_get;
unset( $GLOBALS['wfc_test_filters']['admin_title'] );
$wfc_reg = array_filter( array( 'SettingsPage', 'WorkflowsPage', 'SetupWizard' ), static fn( $c ) => ! str_contains( (string) file_get_contents( __DIR__ . '/../src/Admin/' . $c . '.php' ), 'PageTitle::register( self::SLUG' ) );
check( 'WCAG 2.4.2 window title names the tab, run, workflow or setup step first' . ( $wfc_reg ? ': not in ' . implode( ', ', $wfc_reg ) : '' ), 'Execution ‹ Settings ‹ Site — WordPress' === $wfc_title && 'Run 4 ‹ Runs ‹ Site — WordPress' === $wfc_runs && 'Settings ‹ Site' === \WorkflowCaptain\Admin\PageTitle::prefix( 'Settings ‹ Site', '' ) && array() === $wfc_reg );
// - Unsubscribe pages (public, wp_die): content in a main landmark (axe landmark-one-main, region).
$wfc_unsub = (string) file_get_contents( __DIR__ . '/../src/Unsubscribe.php' );
check( 'WF-BUILDER-09 unsubscribe pages put their content in <main>', 2 === substr_count( $wfc_unsub, "'<main><h1>' . esc_html( \$title ) . '</h1>" ) && 2 === substr_count( $wfc_unsub, '</main>' ) );

// ---------------------------------------------------------------------------------------------------------------
// Capture

$s = site();
check( 'capture stores an event', Consumer::CAPTURED === $s->consumer->capture( $s->adapter, checkin() ) );
$row = only_row( $s );
check( 'C-2 stored envelope passes the schema check', Validator::is_valid( $row['envelope'] ) );
check( 'C-3 id is a UUID v4', 1 === preg_match( Validator::UUID4, $row['envelope']['id'] ) );
check( 'C-3 occurred_at is UTC with Z', '2025-11-16T10:00:00Z' === $row['envelope']['occurred_at'] || str_ends_with( $row['envelope']['occurred_at'], 'Z' ) );
check( 'R-6.1 consumer sets source, site and correlation', 'pass-captain' === $row['envelope']['source']['product'] && 1 === $row['envelope']['site']['blog_id'] && $row['envelope']['correlation_id'] === $row['envelope']['id'] );
check( 'state received', EventStore::RECEIVED === $row['state'] );

check( 'C-4 same idempotency key is not stored again', EventStore::DUPLICATE === $s->consumer->capture( $s->adapter, checkin() ) );
check( 'C-4 still one row', 1 === count( $s->store->find( array(), 10, 0 ) ) );
check( 'two real events get two rows', Consumer::CAPTURED === $s->consumer->capture( $s->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'scan-2' ) ) );

$s2 = site();
check( 'C-2 invalid envelope is rejected', Consumer::REJECTED === $s2->consumer->capture( $s2->adapter, checkin( 'x', 'k', array( 'customer_email' => 'secret-marker@example.com' ) ) ) );
check( 'C-2 rejected envelope is not stored', array() === $s2->store->find( array(), 10, 0 ) );
check( 'C-2 rejection is logged without values', ! str_contains( json_encode( $s2->rejected ), 'secret-marker' ) && array() !== $s2->rejected );

$s3 = site();
$s3->adapter->throw_on_product = true;
$result = 'none';
try {
	$result = $s3->consumer->capture( $s3->adapter, checkin() );
	$threw  = false;
} catch ( \Throwable $e ) {
	$threw = true;
}
check( 'R-7.6 capture never throws, even if the adapter does', ! $threw && EventStore::FAILED === $result );
check( 'R-7.6 exception text is not logged', ! str_contains( json_encode( $s3->rejected ), 'secret-marker' ) );

// ---------------------------------------------------------------------------------------------------------------
// Processing

$s = site();
$s->consumer->capture( $s->adapter, checkin() );
check( 'worker handles one event', 1 === $s->consumer->process() );
$row = only_row( $s );
check( 'event done after dispatch', EventStore::DONE === $row['state'] );
check( 'R-12.4 actor and data cleared when no run waits', ! isset( $row['envelope']['actor_user_id'] ) && array() === $row['envelope']['data'] && null === $row['actor_user_id'] );
check( 'minimized envelope still valid', Validator::is_valid( $row['envelope'] ) );
check( 'nothing left to do', 0 === $s->consumer->process() );

$s = site();
$s->dispatcher->waiting = true;
$s->consumer->capture( $s->adapter, checkin() );
$s->consumer->process();
check( 'data kept while a run waits', 17 === only_row( $s )['actor_user_id'] );

// C-5: retry plan, then dead_letter
$s = site();
$s->dispatcher->fail_times = 100;
$s->consumer->capture( $s->adapter, checkin() );
$s->consumer->process();
$row = only_row( $s );
check( 'C-5 first failure: retry_wait after 60 s', EventStore::RETRY_WAIT === $row['state'] && $s->clock->mysql( $s->clock->now() + 60 ) === $row['next_attempt_at'] );
check( 'C-5 last_error is a code', 'db_timeout' === $row['last_error'] );
check( 'C-5 not due before the delay', 0 === $s->consumer->process() );
$seen = array();
foreach ( RetryPlan::DELAYS as $i => $delay ) {
	$s->clock->advance( $delay );
	$s->consumer->process();
	$seen[] = only_row( $s )['state'];
}
check( 'C-5 eight retries follow the plan, then dead_letter', array_fill( 0, 7, EventStore::RETRY_WAIT ) === array_slice( $seen, 0, 7 ) && EventStore::DEAD_LETTER === end( $seen ) );
check( 'C-5 nine attempts in total', 9 === only_row( $s )['attempts'] && 9 === count( $s->dispatcher->calls ) );
check( 'C-5 dead_letter is listed for the admin', 1 === count( $s->store->find( array( 'state' => EventStore::DEAD_LETTER ), 10, 0 ) ) );
check( 'C-10 retries started each workflow only once', 2 === count( $s->dispatcher->runs ) );
check( 'C-10 every retry got the same envelope', 1 === count( array_unique( array_map( fn( $c ) => $c[0]['id'], $s->dispatcher->calls ) ) ) );
$s->dispatcher->fail_times = 0;
check( 'requeue of dead_letter', $s->consumer->requeue( only_row( $s )['id'] ) );
$s->consumer->process();
check( 'requeued event is processed', EventStore::DONE === only_row( $s )['state'] );

// Permanent failure
$s = site();
$s->dispatcher = new class() implements \WorkflowCaptain\Consumer\Dispatcher {
	public function dispatch( array $envelope, ?int $exclude_workflow_id ): \WorkflowCaptain\Consumer\DispatchResult {
		throw new PermanentFailure( 'contract_unknown' );
	}
};
$c = new Consumer( $s->store, $s->registry, $s->dispatcher, $s->clock, 1 );
$c->capture( $s->adapter, checkin() );
$c->process();
check( 'permanent failure goes straight to dead_letter', EventStore::DEAD_LETTER === only_row( $s )['state'] && 1 === only_row( $s )['attempts'] );
check( 'P4-7 dead_letter keeps actor and data (it can be requeued)', 17 === only_row( $s )['actor_user_id'] && 'scanner' === only_row( $s )['envelope']['data']['checkin_source'] );

// C-6: a crashed worker leaves nothing in processing for good
$s = site();
$s->consumer->capture( $s->adapter, checkin() );
$claimed = $s->store->claim_due( 10, $s->clock->mysql(), 'crashed-worker', $s->clock->mysql( $s->clock->now() + 300 ) );
check( 'C-6 claim sets processing', 1 === count( $claimed ) && EventStore::PROCESSING === only_row( $s )['state'] );
check( 'C-6 a second worker cannot claim it during the lease', array() === $s->store->claim_due( 10, $s->clock->mysql(), 'other', $s->clock->mysql( $s->clock->now() + 300 ) ) );
$s->clock->advance( 301 );
check( 'C-6 after the lease the event is processed', 1 === $s->consumer->process() && EventStore::DONE === only_row( $s )['state'] );
check( 'C-6 stale owner cannot overwrite', false === $s->store->finish( only_row( $s )['id'], 'crashed-worker', array( 'state' => EventStore::RETRY_WAIT ), $s->clock->mysql() ) );

// Queue-Ausfall (TODO E2E-Matrix): the worker does not run for two days, events pile up; when it runs again the
// backlog drains in batches, oldest first, each event once, also when a worker crashes in the middle of the backlog.
$s     = site();
$total = 120;
for ( $i = 0; $i < $total; $i++ ) {
	$s->consumer->capture( $s->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'outage-' . $i ) );
	$s->clock->advance( 1440 ); // one event every 24 minutes, 48 hours in all.
}
$stored = $s->store->find( array(), 500, 0 );
check( 'queue outage: all events stored while no worker runs, none dispatched', $total === count( $stored ) && array() === $s->dispatcher->calls && array( EventStore::RECEIVED ) === array_values( array_unique( array_column( $stored, 'state' ) ) ) );
$crashed = $s->store->claim_due( 25, $s->clock->mysql(), 'crashed-worker', $s->clock->mysql( $s->clock->now() + 300 ) );
check( 'queue outage: a worker crashes after claiming the first batch of 25', 25 === count( $crashed ) );
$batches = 0;
while ( $s->consumer->process( 25 ) > 0 && $batches < 50 ) {
	++$batches;
}
$after_first = count( $s->dispatcher->calls );
check( 'queue outage: other workers drain the rest in batches of 25 while the crashed batch is leased', $total - 25 === $after_first && 4 === $batches );
$s->clock->advance( 301 );
while ( $s->consumer->process( 25 ) > 0 && $batches < 50 ) {
	++$batches;
}
$ids  = array_map( static fn( array $call ): string => $call[0]['id'], $s->dispatcher->calls );
$rows = $s->store->find( array(), 500, 0 );
check( 'queue outage: after the lease the crashed batch runs too; every event dispatched exactly once', $total === count( $ids ) && $total === count( array_unique( $ids ) ) );
check( 'queue outage: all events done, nothing left in processing', array( EventStore::DONE ) === array_values( array_unique( array_column( $rows, 'state' ) ) ) );
$by_id = array();
foreach ( $rows as $row ) {
	$by_id[ $row['envelope']['id'] ] = (int) $row['id'];
}
$order = array_map( static fn( string $event_id ): int => (int) $by_id[ $event_id ], $ids );
$later = array_slice( $order, 0, $total - 25 );
$sorted = $later;
sort( $sorted );
check( 'queue outage: backlog runs oldest first', $sorted === $later && range( 26, $total ) === $later );
check( 'queue outage: started runs once per event and workflow (no double start after the crash)', 2 * $total === count( $s->dispatcher->runs ) );
check( 'queue outage: an empty queue does nothing', 0 === $s->consumer->process( 25 ) && $total === count( $s->dispatcher->calls ) );

// C-7: re-read before start
$s = site();
$s->adapter->reread        = array( 'pass.ticket.checked_in' );
$s->adapter->reread_result = false;
$s->consumer->capture( $s->adapter, checkin() );
$s->consumer->process();
check( 'C-7 contradicting re-read discards the event', EventStore::DISCARDED === only_row( $s )['state'] && array() === $s->dispatcher->calls );
check( 'P4-7 a discarded event keeps no actor and no data', null === only_row( $s )['actor_user_id'] && array() === only_row( $s )['envelope']['data'] && ! isset( only_row( $s )['envelope']['actor_user_id'] ) );
$s = site();
$s->adapter->reread        = array( 'pass.ticket.checked_in' );
$s->adapter->reread_result = null;
$s->consumer->capture( $s->adapter, checkin() );
$s->consumer->process();
check( 'C-7 unreadable provider means retry', EventStore::RETRY_WAIT === only_row( $s )['state'] && 'provider_unreachable' === only_row( $s )['last_error'] );

// C-8, C-9: causation, self-start and depth
$s     = site();
$s->consumer->capture( $s->adapter, checkin() );
$root  = only_row( $s )['envelope'];
$cause = Consumer::cause_for( $root, 12 );
$s->consumer->run_command(
	$cause,
	function () use ( $s ) {
		$s->consumer->capture( $s->adapter, checkin( 'aaaabbbbccccddddeeeeffff00001111', 'scan-x' ) );
	}
);
$caused = $s->store->find( array(), 1, 0 )[0]['envelope'];
check( 'C-9 event inside a command carries causation', $cause->command_id === $caused['causation_id'] && 12 === $caused['caused_by_workflow_id'] && 1 === $caused['chain_depth'] && $root['correlation_id'] === $caused['correlation_id'] );
check( 'C-9 context ends with the command', Consumer::CAPTURED === $s->consumer->capture( $s->adapter, checkin( 'aaaabbbbccccddddeeeeffff00002222', 'k' ) ) && null === $s->store->find( array(), 1, 0 )[0]['envelope']['causation_id'] );
$s->consumer->remember_cause( 'ticket', 'cccc0000cccc0000cccc0000cccc0000', $cause );
$s->clock->advance( 3600 );
$s->consumer->capture( $s->adapter, checkin( 'cccc0000cccc0000cccc0000cccc0000', 'later' ) );
$later = $s->store->find( array(), 1, 0 )[0]['envelope'];
check( 'C-9 later event on a created object inherits the causation', $cause->command_id === $later['causation_id'] && 1 === $later['chain_depth'] );
$s->consumer->process( 100 );
$excluded = array_filter( $s->dispatcher->calls, fn( $c ) => 12 === $c[1] );
check( 'C-8 caused events are dispatched with their own workflow excluded', 2 === count( $excluded ) );
$own_keys = array( $caused['idempotency_key'] . '|12', $later['idempotency_key'] . '|12' );
check( 'C-8 workflow 12 never started by its own events', array() === array_intersect( $own_keys, array_keys( $s->dispatcher->runs ) ) );
check( 'C-8 other workflows still start on caused events', isset( $s->dispatcher->runs[ $caused['idempotency_key'] . '|13' ] ) );

// WF-AUD-K-11: the remembered cause belongs to one product; the same subject type and ID of another product is unrelated.
$s = site();
$s->consumer->remember_cause( 'ticket', 'dddd0000dddd0000dddd0000dddd0000', $cause, 'voucher-captain' );
$s->consumer->capture( $s->adapter, checkin( 'dddd0000dddd0000dddd0000dddd0000', 'other-product' ) );
$k11_other = $s->store->find( array(), 1, 0 )[0]['envelope'];
$s->consumer->remember_cause( 'ticket', 'dddd0000dddd0000dddd0000dddd0000', $cause, 'pass-captain' );
$s->consumer->capture( $s->adapter, checkin( 'dddd0000dddd0000dddd0000dddd0000', 'same-product' ) );
$k11_same = $s->store->find( array(), 1, 0 )[0]['envelope'];
check( 'K-11 a cause remembered for another product does not mark the event (R-7.14)', null === ( $k11_other['causation_id'] ?? null ) && 0 === $k11_other['chain_depth'] );
check( 'K-11 a cause remembered for the event\'s product marks it; both entries are kept side by side', $cause->command_id === $k11_same['causation_id'] && 1 === $k11_same['chain_depth'] && 2 === (int) $s->db->get_var( "SELECT COUNT(*) FROM wp_workflow_captain_causes WHERE subject_id = 'dddd0000dddd0000dddd0000dddd0000'" ) );
$s->consumer->remember_cause( 'ticket', 'eeee0000eeee0000eeee0000eeee0000', $cause );
$s->consumer->capture( $s->adapter, checkin( 'eeee0000eeee0000eeee0000eeee0000', 'legacy' ) );
check( 'K-11 a cause remembered without product (older add-on) still matches every product', $cause->command_id === $s->store->find( array(), 1, 0 )[0]['envelope']['causation_id'] );

$deep = new Causation( \WorkflowCaptain\Envelope\Uuid::v4(), 13, $root['correlation_id'], 3 );
$s    = site();
$s->consumer->run_command(
	$deep,
	function () use ( $s ) {
		$s->consumer->capture( $s->adapter, checkin() );
	}
);
check( 'C-8 depth 4 is stored as loop_blocked', EventStore::LOOP_BLOCKED === only_row( $s )['state'] && 4 === only_row( $s )['envelope']['chain_depth'] );
check( 'P4-7 an event stored as loop_blocked keeps no actor and no data', null === only_row( $s )['actor_user_id'] && array() === only_row( $s )['envelope']['data'] && Validator::is_valid( only_row( $s )['envelope'] ) );
check( 'C-8 loop_blocked starts nothing', 0 === $s->consumer->process() && array() === $s->dispatcher->calls );

// R-13.3: unknown type is stored but starts nothing
$s = site();
$s->consumer->capture( $s->adapter, array( 'type' => 'pass.ticket.transferred', 'subject' => array( 'type' => 'ticket', 'id' => 't1', 'id_kind' => 'public' ), 'data' => array(), 'discriminator' => 'x' ) );
$s->consumer->process();
check( 'R-13.3 unknown type stored, done, nothing started', EventStore::DONE === only_row( $s )['state'] && 'unknown_type' === only_row( $s )['last_error'] && array() === $s->dispatcher->calls );
$s = site();
$s->adapter->types = array( 'pass.order.paid' );
$s->consumer->capture( $s->adapter, checkin() );
$s->consumer->process();
check( 'P4-7 an event of a type the adapter does not handle keeps no actor and no data', 'unknown_type' === only_row( $s )['last_error'] && null === only_row( $s )['actor_user_id'] && array() === only_row( $s )['envelope']['data'] );

// C-15: adapter gone
$s = site();
$s->consumer->capture( $s->adapter, checkin() );
$s->consumer->capture( $s->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'scan-2' ) );
check( 'C-15 open events of a product are paused', 2 === $s->consumer->pause_product( 'pass-captain' ) );
check( 'C-15 nothing deleted, nothing processed', 2 === count( $s->store->find( array( 'state' => EventStore::PAUSED ), 10, 0 ) ) && 0 === $s->consumer->process() );
$s = site();
$s->consumer->capture( $s->adapter, checkin() );
$s->registry->remove( 'pass-captain' );
$s->consumer->process();
check( 'C-15 event of an unregistered adapter is paused when processed', EventStore::PAUSED === only_row( $s )['state'] );

// Registry
$r = new AdapterRegistry();
check( 'registry refuses the consumer itself and unknown products', ! $r->add( new TestAdapter( 'workflow-captain' ) ) && ! $r->add( new TestAdapter( 'shop' ) ) );
check( 'registry: one adapter per product', $r->add( new TestAdapter() ) && ! $r->add( new TestAdapter() ) );
check( 'registry refuses an invalid contract version', ! ( new AdapterRegistry() )->add( new TestAdapter( 'pass-captain', 'v1' ) ) );

// C-13: export and erasure
$s = site();
$GLOBALS['wfc_test_users'] = array( 17 => 'person@example.com' );
$s->dispatcher->waiting    = true;
$s->consumer->capture( $s->adapter, checkin() );
$privacy = new Privacy( fn() => $s->store, $s->clock );
$export  = $privacy->export( 'person@example.com' );
check( 'C-13 export lists the events of the user', 1 === count( $export['data'] ) && $export['done'] );
check( 'C-13 export of an unknown address is empty', array() === $privacy->export( 'nobody@example.com' )['data'] );
// WF-AUD-K-12: an actor's export holds type, object and time, not the data of someone else's event.
$k12 = site();
$GLOBALS['wfc_test_users'] = array( 17 => 'person@example.com', 42 => 'customer@example.com' );
$k12->consumer->capture( $k12->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'k12', array( 'customer_user_id' => 42, 'author_user_id' => 99 ) ) );
$k12_p     = new Privacy( fn() => $k12->store, $k12->clock );
$k12_names = static fn( array $item ): array => array_column( $item['data'], 'name' );
$k12_actor = $k12_p->export( 'person@example.com' )['data'][0] ?? array( 'data' => array() );
$k12_cust  = $k12_p->export( 'customer@example.com' )['data'][0] ?? array( 'data' => array() );
check( 'K-12 the actor\'s export has type, object, time and state, no data fields of the event', array( 'Event', 'Object', 'Timestamp (UTC)', 'State' ) === $k12_names( $k12_actor ) );
check( 'K-12 the customer\'s export has the data, without the user ID fields of others', in_array( array( 'name' => 'customer_user_id', 'value' => '42' ), $k12_cust['data'], true ) && in_array( 'checkin_source', $k12_names( $k12_cust ), true ) && ! in_array( 'author_user_id', $k12_names( $k12_cust ), true ) );
$GLOBALS['wfc_test_users'] = array( 17 => 'person@example.com' );
$erased = $privacy->erase( 'person@example.com' );
check( 'C-13 erasure removes the user from every event', $erased['items_removed'] && array() === $s->store->by_user( 17, 10, 0 ) && ! isset( only_row( $s )['envelope']['actor_user_id'] ) );
check( 'C-13 erased envelope still valid', Validator::is_valid( only_row( $s )['envelope'] ) );

// C-13: a user named in data (…_user_id) or as object (subject type "user"), not as actor (R-12.5)
$s = site();
$GLOBALS['wfc_test_users'] = array( 17 => 'person@example.com', 5 => 'other@example.com' );
$s->dispatcher->waiting    = true;
$paid = static fn( string $key, array $data ) => array( 'type' => 'pass.order.paid', 'subject' => array( 'type' => 'order', 'id' => $key, 'id_kind' => 'record' ), 'data' => $data, 'discriminator' => $key );
$s->consumer->capture( $s->adapter, $paid( '81', array( 'customer_user_id' => 17, 'amount_minor' => 15000, 'currency' => 'EUR' ) ) );
$s->consumer->capture( $s->adapter, $paid( '82', array( 'customer_user_id' => 170, 'amount_minor' => 990, 'currency' => 'EUR' ) ) );
$s->consumer->capture( $s->adapter, $paid( '83', array( 'customer_user_id' => '17', 'amount_minor' => 100, 'currency' => 'EUR' ) ) );
$s->consumer->capture( $s->adapter, array( 'type' => 'pass.ticket.checked_in', 'subject' => array( 'type' => 'user', 'id' => '17', 'id_kind' => 'record' ), 'data' => array( 'checkin_source' => 'scanner' ), 'actor_user_id' => 5, 'discriminator' => 'u17' ) );
$privacy = new Privacy( fn() => $s->store, $s->clock );
$row_of  = static fn( string $subject_id ) => array_values( array_filter( $s->store->find( array(), 10, 0 ), fn( $r ) => $r['subject_id'] === $subject_id ) )[0];
check( 'C-13 an event with customer_user_id but no actor is found', 3 === count( $s->store->by_user( 17, 10, 0 ) ) && null === $row_of( '81' )['actor_user_id'] );
$export = $privacy->export( 'person@example.com' );
$values = array_merge( ...array_map( fn( $i ) => array_column( $i['data'], 'value' ), $export['data'] ) );
check( 'C-13 export lists events with the user in data or as object, with their data', 3 === count( $export['data'] ) && in_array( '15000', $values, true ) && in_array( 'user 17', $values, true ) );
check( 'C-13 a longer user ID with the same digits is not this user', array( '82' ) === array_column( $s->store->by_user( 170, 10, 0 ), 'subject_id' ) );
check( 'C-13 by_user pages over matching rows only', array( '83' ) === array_column( $s->store->by_user( 17, 1, 1 ), 'subject_id' ) );
$erased = $privacy->erase( 'person@example.com' );
check( 'C-13 erasure clears data of events with customer_user_id', $erased['items_removed'] && array() === $row_of( '81' )['envelope']['data'] && array() === $row_of( '83' )['envelope']['data'] );
check( 'C-13 erasure clears data and actor of an event with the user as object', array() === $row_of( '17' )['envelope']['data'] && null === $row_of( '17' )['actor_user_id'] && ! isset( $row_of( '17' )['envelope']['actor_user_id'] ) );
check( 'C-13 erasure leaves other users alone', 170 === $row_of( '82' )['envelope']['data']['customer_user_id'] );
check( 'C-13 erased events stay valid', Validator::is_valid( $row_of( '81' )['envelope'] ) && Validator::is_valid( $row_of( '17' )['envelope'] ) );
check( 'C-13 a second erasure removes nothing more', false === $privacy->erase( 'person@example.com' )['items_removed'] );
$s->consumer->capture( $s->adapter, $paid( '84', array( 'customer_user_id' => 17, 'amount_minor' => 5, 'currency' => 'EUR' ) ) );
$privacy->on_deleted_user( 17 );
check( 'C-13 deleting the user clears customer_user_id too', array() === $row_of( '84' )['envelope']['data'] );

// affiliate.affiliate.erased clears every event about the affiliate
$s = site();
$s->adapter->product = 'affiliate-captain';
$s->registry = new AdapterRegistry();
$s->registry->add( $s->adapter );
$s->dispatcher->waiting = true;
$c = new Consumer( $s->store, $s->registry, $s->dispatcher, $s->clock, 1 );
$c->capture( $s->adapter, array( 'type' => 'affiliate.commission.approved', 'subject' => array( 'type' => 'commission', 'id' => '433', 'id_kind' => 'record' ), 'data' => array( 'affiliate_id' => 57, 'amount_minor' => 990, 'currency' => 'EUR', 'kind' => 'sale' ), 'actor_user_id' => 3, 'discriminator' => 'x' ) );
$c->process();
$c->capture( $s->adapter, array( 'type' => 'affiliate.affiliate.erased', 'subject' => array( 'type' => 'affiliate', 'id' => '57', 'id_kind' => 'record' ), 'data' => array( 'deferred' => false ), 'discriminator' => IdempotencyKey::ONCE ) );
$c->process();
$commission = $s->store->find( array(), 10, 0 )[1];
check( 'R-12.5 affiliate erased clears data and actor of its events', array() === $commission['envelope']['data'] && null === $commission['actor_user_id'] );

// C-14: retention
$s = site();
$s->consumer->capture( $s->adapter, checkin() );
$s->consumer->process();
$s->consumer->capture( $s->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'open' ) );
$s->clock->advance( 31 * DAY_IN_SECONDS );
( new Privacy( fn() => $s->store, $s->clock ) )->apply_retention();
$left = $s->store->find( array(), 10, 0 );
check( 'C-14 finished event deleted after 30 days, open event kept', 1 === count( $left ) && EventStore::RECEIVED === $left[0]['state'] );
add_filter( 'workflow_captain_retention_days', fn( $days, $group ) => 1000 );
$s = site();
$s->consumer->capture( $s->adapter, checkin() );
$s->consumer->process();
$s->clock->advance( 31 * DAY_IN_SECONDS );
( new Privacy( fn() => $s->store, $s->clock ) )->apply_retention();
check( 'C-14 retention can be lengthened (E-S7 = F-04): kept after 31 days with 1000 asked', 1 === count( $s->store->find( array(), 10, 0 ) ) );
$s->clock->advance( 150 * DAY_IN_SECONDS );
( new Privacy( fn() => $s->store, $s->clock ) )->apply_retention();
check( 'C-14 retention cannot be extended beyond 180 days by filter', array() === $s->store->find( array(), 10, 0 ) );
unset( $GLOBALS['wfc_test_filters']['workflow_captain_retention_days'] );

// C-16: sites are separate
$pdo = FakeWpdb::memory();
$a   = site( $pdo, 'wp_', 1 );
$b   = site( $pdo, 'wp_2_', 2 );
$a->consumer->capture( $a->adapter, checkin() );
check( 'C-16 site B sees no event of site A', array() === $b->store->find( array(), 10, 0 ) && 1 === count( $a->store->find( array(), 10, 0 ) ) );
check( 'C-16 the same event on site B is not a duplicate', Consumer::CAPTURED === $b->consumer->capture( $b->adapter, checkin() ) );

// WF-AUD-K-04: one consumer for the request; after switch_to_blog() the store follows the prefix, so must site.blog_id.
$pdo     = FakeWpdb::memory();
$k04_db  = new FakeWpdb( $pdo, 'wp_' );
$k04_db->create_tables();
( new FakeWpdb( $pdo, 'wp_3_' ) )->create_tables();
$k04_blog = 1;
$k04_s    = site();
$k04_c    = new Consumer( new WpdbEventStore( $k04_db ), $k04_s->registry, $k04_s->dispatcher, $k04_s->clock, static function () use ( &$k04_blog ): int { return $k04_blog; } );
$k04_c->capture( $k04_s->adapter, checkin() );
$k04_db->prefix = 'wp_3_';
$k04_blog       = 3;
$k04_r          = $k04_c->capture( $k04_s->adapter, checkin() );
$k04_row        = ( new WpdbEventStore( $k04_db ) )->find( array(), 10, 0 )[0] ?? array();
$k04_db->prefix = 'wp_';
$k04_first      = ( new WpdbEventStore( $k04_db ) )->find( array(), 10, 0 )[0] ?? array();
check( 'K-04 after switch_to_blog the event names the switched site (row and envelope)', Consumer::CAPTURED === $k04_r && 3 === (int) ( $k04_row['envelope']['site']['blog_id'] ?? 0 ) && 1 === (int) ( $k04_first['envelope']['site']['blog_id'] ?? 0 ) );
check( 'K-04 the idempotency key is that of the switched site', isset( $k04_row['envelope'] ) && IdempotencyKey::make( 1, 3, 'pass.ticket.checked_in', 'ticket', '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'scan-1' ) === $k04_row['envelope']['idempotency_key'] );

require __DIR__ . '/engine-tests.php';
require __DIR__ . '/security-tests.php';
require __DIR__ . '/provider-tests.php';
require __DIR__ . '/connector-tests.php';
require __DIR__ . '/admin-list-tests.php';
require __DIR__ . '/settings-transfer-tests.php';
require __DIR__ . '/i18n-tests.php';
require __DIR__ . '/pacing-tests.php';
require __DIR__ . '/country-profile-tests.php';
require __DIR__ . '/settings-hints-tests.php';
require __DIR__ . '/setup-wizard-tests.php';
require __DIR__ . '/language-tests.php';
require __DIR__ . '/decisions-tests.php';
require __DIR__ . '/settings-round2-tests.php';
require __DIR__ . '/privacy-policy-tests.php';
require __DIR__ . '/waiting-tests.php';
require __DIR__ . '/n8n-template-tests.php';
require __DIR__ . '/editor-texts-tests.php';
require __DIR__ . '/final-settings-tests.php';
require __DIR__ . '/recheck-minor-tests.php';
require __DIR__ . '/screenreader-tests.php';
require __DIR__ . '/contract-050-tests.php';
require __DIR__ . '/engine-audit-tests.php';
require __DIR__ . '/editor-audit-tests.php';
require __DIR__ . '/audit-perf-tests.php';
require __DIR__ . '/support-captain-tests.php';

echo "\n{$passed} passed, {$failures} failed\n";
exit( $failures > 0 ? 1 : 0 );
