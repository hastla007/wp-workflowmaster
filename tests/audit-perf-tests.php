<?php
/**
 * Tests of the review findings of 01.12.2026 on performance and operation in the admin (WF-AUD-O-04 to -24, part):
 * GROUP BY counts in both stores (real SQL on SQLite), claims and finishes without extra reads, batched retention,
 * the indexes of schema 6 and translated texts of the admin pages. Included by tests/run.php, uses its check(),
 * site(), checkin(), engine_site(), publish(), sample_graph() and drain().
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Admin\Diagnostics;
use WorkflowCaptain\Admin\EventsPage;
use WorkflowCaptain\Admin\OverviewPage;
use WorkflowCaptain\Admin\ProvidersPage;
use WorkflowCaptain\Admin\SiteHealth;
use WorkflowCaptain\Admin\WorkflowsPage;
use WorkflowCaptain\Engine\EngineStore;
use WorkflowCaptain\Engine\WpdbEngineStore;
use WorkflowCaptain\Install;
use WorkflowCaptain\Store\EventStore;
use WorkflowCaptain\Store\WpdbEventStore;

echo "\n# Review findings 01.12.2026: performance and operation\n";

/** Stand-in for $wpdb that counts the calls per method and hands them on (number of queries of a store method). */
final class CountingWpdb {
	/** @var array<string,int> */
	public array $calls = array();
	/** @var string[] */
	public array $sql = array();

	public function __construct( private FakeWpdb $db ) {}

	public function __get( $name ) {
		return $this->db->$name;
	}

	public function __call( $name, $args ) {
		if ( in_array( $name, array( 'query', 'get_var', 'get_col', 'get_row', 'get_results', 'insert', 'update' ), true ) ) {
			$this->calls[ $name ] = ( $this->calls[ $name ] ?? 0 ) + 1;
			$this->sql[]          = is_string( $args[0] ?? null ) ? $args[0] : $name;
		}
		return $this->db->$name( ...$args );
	}

	public function reset(): void {
		$this->calls = array();
		$this->sql   = array();
	}
}

// ----- O-08: event counts per state with the filter of the list, in one query ------------------------------------

$s = site();
for ( $i = 1; $i <= 5; $i++ ) {
	$s->consumer->capture( $s->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'o8-' . $i ) );
}
$all  = $s->store->find( array(), 10, 0 );
$corr = (string) $all[1]['envelope']['correlation_id'];
$s->db->query( "UPDATE wp_workflow_captain_events SET state = 'dead_letter' WHERE id = " . (int) $all[0]['id'] );
$by   = $s->store->count_by_state();
check( 'O-08 count_by_state without filter: every state present, numbers per state', EventStore::STATES === array_keys( $by ) && 4 === $by[ EventStore::RECEIVED ] && 1 === $by[ EventStore::DEAD_LETTER ] && 0 === $by[ EventStore::DONE ] );
$f = $s->store->count_by_state( array( 'correlation_id' => $corr ) );
check( 'O-08 count_by_state with correlation filter equals count() per state', 1 === $f[ EventStore::RECEIVED ] && 0 === $f[ EventStore::DEAD_LETTER ] && 1 === array_sum( $f ) && $s->store->count( array( 'correlation_id' => $corr, 'state' => EventStore::RECEIVED ) ) === $f[ EventStore::RECEIVED ] );
check( 'O-08 count_by_state ignores the state of the filter (the links show every state)', $s->store->count_by_state( array( 'state' => EventStore::DONE, 'product' => 'pass-captain' ) ) === $s->store->count_by_state( array( 'product' => 'pass-captain' ) ) && 5 === array_sum( $s->store->count_by_state( array( 'product' => 'pass-captain' ) ) ) && 0 === array_sum( $s->store->count_by_state( array( 'product' => 'voucher-captain' ) ) ) );
check( 'O-08 an invalid correlation matches nothing here either', 0 === array_sum( $s->store->count_by_state( array( 'correlation_id' => "x' OR 1=1 --" ) ) ) );
$cw            = new CountingWpdb( $s->db );
$counted_store = new WpdbEventStore( $cw );
$counted_store->count_by_state( array( 'product' => 'pass-captain', 'correlation_id' => $corr ) );
check( 'O-08 count_by_state is one query', array( 'get_results' => 1 ) === $cw->calls && str_contains( $cw->sql[0], 'GROUP BY state' ) );
$events_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/EventsPage.php' );
check( 'O-08 the event list counts with count_by_state( $filter ), not with count() per state', str_contains( $events_src, '$store->count_by_state( $filter )' ) && ! str_contains( $events_src, '$store->count(' ) );

// ----- O-11: claim and finish without extra reads -----------------------------------------------------------------

$s  = site();
$cw = new CountingWpdb( $s->db );
$st = new WpdbEventStore( $cw );
for ( $i = 1; $i <= 3; $i++ ) {
	$s->consumer->capture( $s->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'o11-' . $i ) );
}
$cw->reset();
$claimed = $st->claim_due( 10, '2030-01-01 00:00:00', 'worker-a', '2030-01-01 00:05:00' );
check( 'O-11 claim_due reads the candidates once and claims each with one UPDATE, no SELECT per row', 3 === count( $claimed ) && array( 'get_results' => 1, 'query' => 3 ) === $cw->calls );
check( 'O-11 claimed rows carry the lease and their content', EventStore::PROCESSING === $claimed[0]['state'] && 'pass.ticket.checked_in' === $claimed[0]['type'] && 17 === $claimed[0]['actor_user_id'] && array() !== $claimed[0]['envelope']['data'] && '2030-01-01 00:00:00' === $claimed[0]['updated_at'] );
check( 'O-11 the stored rows are claimed by this worker', 3 === (int) $s->db->get_var( "SELECT COUNT(*) FROM wp_workflow_captain_events WHERE state = 'processing' AND lease_owner = 'worker-a' AND lease_until = '2030-01-01 00:05:00'" ) );
check( 'O-11 a second worker gets nothing while the lease holds', array() === $st->claim_due( 10, '2030-01-01 00:01:00', 'worker-b', '2030-01-01 00:06:00' ) );
$cw->reset();
$ok = $st->finish(
	$claimed[0]['id'],
	'worker-a',
	array(
		'state'    => EventStore::DONE,
		'minimize' => true,
		'envelope' => $claimed[0]['envelope'],
	),
	'2030-01-01 00:00:05'
);
$row = $s->store->get( $claimed[0]['id'] );
check( 'O-11 finish with the claimed envelope minimises without reading the row', $ok && array( 'update' => 1 ) === $cw->calls && array() === $row['envelope']['data'] && ! isset( $row['envelope']['actor_user_id'] ) && null === $row['actor_user_id'] && EventStore::DONE === $row['state'] );
$cw->reset();
$ok  = $st->finish( $claimed[1]['id'], 'worker-a', array( 'state' => EventStore::LOOP_BLOCKED, 'minimize' => true ), '2030-01-01 00:00:05' );
$row = $s->store->get( $claimed[1]['id'] );
check( 'O-11 finish without the envelope still minimises (reads the row once)', $ok && 1 === ( $cw->calls['get_row'] ?? 0 ) && array() === $row['envelope']['data'] && null === $row['actor_user_id'] );
// A row changed between reading and claiming (requeue, erasure: updated_at moves) is left for the next round.
$s->db->query( "UPDATE wp_workflow_captain_events SET state = 'received', lease_owner = NULL, lease_until = NULL, updated_at = '2030-01-01 00:00:09' WHERE id = " . (int) $claimed[2]['id'] );
check( 'O-11 the requeued row is claimed again with its current content', 1 === count( $st->claim_due( 10, '2030-01-01 00:00:10', 'worker-c', '2030-01-01 00:05:10' ) ) );
// The consumer hands the claimed envelope to finish(): a whole round reads no row by ID.
$s2       = site();
$cw2      = new CountingWpdb( $s2->db );
$s2->consumer->capture( $s2->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'o11-consumer' ) );
$consumer = new \WorkflowCaptain\Consumer\Consumer( new WpdbEventStore( $cw2 ), $s2->registry, $s2->dispatcher, $s2->clock, 1, null );
$cw2->reset();
$consumer->process( 10 );
$done = only_row( $s2 );
check( 'O-11 the consumer processes and minimises without an extra read', 0 === ( $cw2->calls['get_row'] ?? 0 ) && EventStore::DONE === $done['state'] && array() === $done['envelope']['data'] && null === $done['actor_user_id'] );

// ----- O-12: batched retention --------------------------------------------------------------------------------

$s   = site();
$pdo = ( new ReflectionProperty( FakeWpdb::class, 'pdo' ) )->getValue( $s->db );
$pdo->beginTransaction();
$ins = $pdo->prepare( "INSERT INTO wp_workflow_captain_events (event_id, blog_id, idempotency_key, type, product, subject_type, subject_id, envelope, state, next_attempt_at, created_at, updated_at) VALUES ('e', 1, ?, 'pass.ticket.checked_in', 'pass-captain', 'ticket', '1', '{}', ?, '2026-01-01 00:00:00', '2026-01-01 00:00:00', ?)" );
for ( $i = 1; $i <= 1203; $i++ ) {
	$ins->execute( array( 'old-' . $i, 'done', '2026-01-01 00:00:00' ) );
}
$ins->execute( array( 'old-dead', 'dead_letter', '2026-01-01 00:00:00' ) );
$ins->execute( array( 'new-done', 'done', '2026-06-01 00:00:00' ) );
$pdo->commit();
$cw = new CountingWpdb( $s->db );
$n  = ( new WpdbEventStore( $cw ) )->delete_older( array( EventStore::DONE ), '2026-03-01 00:00:00' );
$deletes = count( array_filter( $cw->sql, static fn( $q ) => str_starts_with( ltrim( $q ), 'DELETE' ) ) );
check( 'O-12 delete_older removes every old row in batches of 500 (3 DELETEs for 1203 rows)', 1203 === $n && 3 === $deletes && 2 === (int) $s->db->get_var( 'SELECT COUNT(*) FROM wp_workflow_captain_events' ) );
check( 'O-12 other states and newer rows stay', 1 === $s->store->count( array( 'state' => EventStore::DEAD_LETTER ) ) && 1 === $s->store->count( array( 'state' => EventStore::DONE ) ) );
check( 'O-12 no batch query loads more than 500 IDs', array() === array_filter( $cw->sql, static fn( $q ) => str_starts_with( ltrim( $q ), 'SELECT id' ) && ! str_contains( $q, 'LIMIT 500' ) ) );

$e   = engine_site();
$pdo = $e->pdo;
$pdo->beginTransaction();
$ins = $pdo->prepare( "INSERT INTO wp_workflow_captain_runs (workflow_id, version_id, event_row_id, event_key, context, state, created_at, updated_at) VALUES (1, 1, 1, ?, '{}', ?, '2026-01-01 00:00:00', ?)" );
$stp = $pdo->prepare( "INSERT INTO wp_workflow_captain_steps (run_id, node_id, step_key, state, due_at, created_at, updated_at) VALUES (?, 'n', ?, 'succeeded', '2026-01-01 00:00:00', '2026-01-01 00:00:00', '2026-01-01 00:00:00')" );
for ( $i = 1; $i <= 1001; $i++ ) {
	$ins->execute( array( 'k' . $i, 'succeeded', '2026-01-01 00:00:00' ) );
	$stp->execute( array( (int) $pdo->lastInsertId(), 's' . $i ) );
}
$ins->execute( array( 'open', 'running', '2026-01-01 00:00:00' ) );
$pdo->commit();
$cw = new CountingWpdb( new FakeWpdb( $pdo ) );
$n  = ( new WpdbEngineStore( $cw ) )->delete_runs_older( array( EngineStore::RUN_SUCCEEDED ), '2026-03-01 00:00:00' );
check( 'O-12 delete_runs_older deletes runs and steps in batches of 500 (3 ID reads for 1001 runs)', 1001 === $n && 3 === ( $cw->calls['get_col'] ?? 0 ) && 1 === $e->store->count_runs( array() ) && 0 === (int) $pdo->query( 'SELECT COUNT(*) FROM wp_workflow_captain_steps' )->fetchColumn() );

// ----- Schema 6: indexes of O-12, O-20, O-21 ---------------------------------------------------------------------

$install = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Install.php' );
$ok      = true;
foreach ( Install::INDEXES_6 as $table => $keys ) {
	$create = 'events' === $table ? 'CREATE TABLE {$events} (' : "CREATE TABLE {\$t( '{$table}' )} (";
	$start  = strpos( $install, $create );
	$def    = false === $start ? '' : substr( $install, $start, strpos( $install, ') {$charset};', $start ) - $start );
	foreach ( $keys as $key => $columns ) {
		$ok = $ok && str_contains( $def, "  KEY {$key} ({$columns})" );
	}
}
check( 'schema 6: every index of the step stands in the dbDelta definition of its table', $ok && 4 === count( Install::INDEXES_6 ) );
check( 'schema 6: events by state and age, runs by start, tags and notes by object and age', array( 'state_updated' => 'state,updated_at' ) === Install::INDEXES_6['events'] && array( 'created' => 'created_at' ) === Install::INDEXES_6['runs'] && array( 'subj', 'created' ) === array_keys( Install::INDEXES_6['tags'] ) && Install::INDEXES_6['tags'] === Install::INDEXES_6['notes'] );
check( 'schema 6: one data step leads to version 6, the plugin expects at least 6 (7: causes product, WF-AUD-K-11)', array( Install::class, 'to_6' ) === Install::migrations()[6] && 1 === preg_match( "/define\( 'WORKFLOW_CAPTAIN_DB_VERSION', '([0-9]+)' \)/", (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'workflow-captain.php' ), $wfc_perf_dbv ) && (int) $wfc_perf_dbv[1] >= 6 );
check( 'schema 6: an upgrade from 5 runs step 6 once after the tables', array( 6 ) === \WorkflowCaptain\Migrator::pending_steps( 5, 6, array_keys( Install::migrations() ) ) && array() === \WorkflowCaptain\Migrator::pending_steps( 6, 6, array_keys( Install::migrations() ) ) );
$plan = $s->db->get_results( "EXPLAIN QUERY PLAN SELECT id FROM wp_workflow_captain_events WHERE state IN ('done') AND updated_at < '2026-03-01 00:00:00' ORDER BY id ASC LIMIT 500", ARRAY_A );
check( 'schema 6: the retention query of events uses the index (SQLite plan of the test tables)', str_contains( implode( ' ', array_column( $plan, 'detail' ) ), 'events_state_updated' ) );

// ----- O-05, O-06, O-17, O-19: GROUP BY counts and lists of the engine store ---------------------------------------

$e    = engine_site();
$wf_a = publish( $e, sample_graph(), 'A' );
$wf_b = publish( $e, sample_graph(), 'B' );
$wf_c = publish( $e, sample_graph( 'pass.order.paid' ), 'C' );
$e->store->set_workflow_status( $wf_c, EngineStore::WF_PAUSED, '2026-11-16 00:00:00' );
list( $wf_d ) = $e->workflows->save( null, 'Entwurf', sample_graph() );
$e->store->ensure_anchor( 'network:2', 'Netzwerk', '2026-11-16 10:00:00' );
for ( $i = 1; $i <= 3; $i++ ) {
	$e->consumer->capture( $e->adapter, checkin( '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d', 'o5-' . $i, array( 'checkin_source' => 'scanner' ) ) );
}
drain( $e );
$runs = $e->store->find_runs( array(), 100, 0 );
$e->store->set_run_state( $runs[0]['id'], EngineStore::RUN_ACTION_REQUIRED, 'mail_failed', '2026-11-16 10:00:00' );
$e->store->set_run_state( $runs[1]['id'], EngineStore::RUN_ACTION_REQUIRED, 'mail_failed', '2026-11-16 10:00:00' );
$e->store->set_run_state( $runs[2]['id'], EngineStore::RUN_PAUSED, 'action_unavailable', '2026-11-16 10:00:00' );
$e->store->set_run_state( $runs[3]['id'], EngineStore::RUN_ACTION_REQUIRED, null, '2026-11-16 10:00:00' );
$by_state = $e->store->count_runs_by_state( array() );
$same     = true;
foreach ( array( EngineStore::RUN_SUCCEEDED, EngineStore::RUN_ACTION_REQUIRED, EngineStore::RUN_PAUSED, EngineStore::RUN_FAILED ) as $st_key ) {
	$same = $same && $e->store->count_runs( array( 'state' => $st_key ) ) === (int) ( $by_state[ $st_key ] ?? 0 );
}
check( 'O-05 count_runs_by_state equals count_runs() per state', $same && 6 === array_sum( $by_state ) && 3 === $by_state[ EngineStore::RUN_ACTION_REQUIRED ] && 1 === $by_state[ EngineStore::RUN_PAUSED ] );
check( 'O-08 count_runs_by_state narrows by workflow and ignores the state of the filter', $e->store->count_runs( array( 'workflow_id' => $wf_a ) ) === array_sum( $e->store->count_runs_by_state( array( 'workflow_id' => $wf_a, 'state' => EngineStore::RUN_FAILED ) ) ) );
check( 'O-05 count_runs_by_error: reasons of action_required runs, "" for none', array( '' => 1, 'mail_failed' => 2 ) === ( static function ( $a ) { ksort( $a ); return $a; } )( $e->store->count_runs_by_error( EngineStore::RUN_ACTION_REQUIRED ) ) );
check( 'O-05 count_workflows_by_status leaves network anchors out', array( 'active' => 2, 'draft' => 1, 'paused' => 1 ) === ( static function ( $a ) { ksort( $a ); return $a; } )( $e->store->count_workflows_by_status() ) && 4 === array_sum( $e->store->count_workflows_by_status() ) && $e->store->count_workflows() === array_sum( $e->store->count_workflows_by_status() ) );
check( 'O-06 active_counts_by_trigger: active workflows per trigger, paused and drafts left out', array( 'pass.ticket.checked_in' => 2 ) === $e->store->active_counts_by_trigger() && count( $e->store->active_versions_for_trigger( 'pass.ticket.checked_in' ) ) === $e->store->active_counts_by_trigger()['pass.ticket.checked_in'] );
check( 'O-19 the filter "states" keeps runs in any of these states, an empty list none', 4 === $e->store->count_runs( array( 'states' => WorkflowsPage::DECISION_STATES ) ) && 4 === count( $e->store->find_runs( array( 'states' => WorkflowsPage::DECISION_STATES ), 10, 0 ) ) && 0 === $e->store->count_runs( array( 'states' => array() ) ) && 1 === $e->store->count_runs( array( 'states' => array( "paused' OR '1'='1" , EngineStore::RUN_PAUSED ) ) ) );
$list = array_column( $e->store->list_workflows( 10, 0 ), null, 'id' );
check( 'O-17 list_workflows brings the number of the published version, null for a draft', 1 === $list[ $wf_a ]['published_version'] && null === $list[ $wf_d ]['published_version'] && 4 === count( $list ) );
$e->workflows->publish( $wf_a, 1 );
check( 'O-17 after publishing again the list shows version 2', 2 === array_column( $e->store->list_workflows( 10, 0 ), null, 'id' )[ $wf_a ]['published_version'] );
$names = $e->store->workflow_names( array( $wf_a, $wf_c, $wf_a, 0, 999 ) );
check( 'O-17 workflow_names: name and status of each known ID, no graph', array( $wf_a, $wf_c ) === array_keys( $names ) && array( 'id' => $wf_c, 'name' => 'C', 'status' => EngineStore::WF_PAUSED ) === $names[ $wf_c ] && array() === $e->store->workflow_names( array() ) );
$cw = new CountingWpdb( new FakeWpdb( $e->pdo ) );
( new WpdbEngineStore( $cw ) )->list_workflows( 50, 0 );
( new WpdbEngineStore( $cw ) )->workflow_names( array( $wf_a, $wf_b, $wf_c ) );
check( 'O-17 the workflow list and the names of a run page are one query each', array( 'get_results' => 2 ) === $cw->calls && str_contains( $cw->sql[0], 'LEFT JOIN' ) && str_contains( $cw->sql[1], 'IN (' ) );
$wf_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/WorkflowsPage.php' );
check( 'O-17/O-08 the lists no longer query per row or per state', ! str_contains( $wf_src, "null === \$wf['published_version_id'] ? null : \$store->get_version(" ) && ! str_contains( $wf_src, "\$store->get_workflow( \$r['workflow_id'] )" ) && ! str_contains( $wf_src, "\$store->count_runs( \$base + array( 'state' => \$key ) )" ) && str_contains( $wf_src, '$store->count_runs_by_state( $base )' ) );

// Diagnostics from the GROUP BY counts (O-05), the report keeps its shape.
$cw   = new CountingWpdb( new FakeWpdb( $e->pdo ) );
$diag = Diagnostics::report( new WpdbEventStore( $cw ), new WpdbEngineStore( $cw ), $e->registry, array( 'plugin' => 'x' ) );
check( 'O-05 report: runs per state, reasons and workflow counts from the GROUP BY queries', 3 === $diag['runs'][ EngineStore::RUN_ACTION_REQUIRED ] && 1 === $diag['runs'][ EngineStore::RUN_PAUSED ] && 0 === $diag['runs'][ EngineStore::RUN_CANCELLED ] && 8 === count( $diag['runs'] ) && 2 === $diag['action_required_reasons']['mail_failed'] && array( 'total' => 4, 'active' => 2, 'paused' => 1 ) === $diag['workflows'] );
check( 'O-05 report: 11 queries (4 counts, stuck 2, consistency 5), no run contexts, no workflow graphs', ! in_array( true, array_map( static fn( $q ) => str_contains( $q, 'SELECT *' ), $cw->sql ), true ) && 11 === count( $cw->sql ) );

// ----- O-06: provider page from one count ------------------------------------------------------------------------

$cw   = new CountingWpdb( new FakeWpdb( $e->pdo ) );
$rows = ProvidersPage::rows( $e->registry, new WpdbEventStore( $cw ), new WpdbEngineStore( $cw ) );
$pass = array_column( $rows, null, 'product' )['pass-captain'] ?? array();
check( 'O-06 provider rows: active workflows per type from one GROUP BY, two queries for all products', array( 'pass.ticket.checked_in' => 2 ) === ( $pass['active_workflows'] ?? null ) && 2 === count( $cw->sql ) );

// ----- O-04: diagnostics once per request -----------------------------------------------------------------------

$plugin = \WorkflowCaptain\Plugin::instance();
$prop   = new ReflectionProperty( \WorkflowCaptain\Plugin::class, 'diagnostics' );
$prop->setValue( $plugin, array( 'cached' => true ) );
check( 'O-04 Plugin::diagnostics() reuses the report built earlier in the request', array( 'cached' => true ) === $plugin->diagnostics() && array( 'cached' => true ) === $plugin->diagnostics() );
$prop->setValue( $plugin, null );
$plugin_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Plugin.php' );
check( 'O-04/O-05 next_run() is read once per report; download and digest build anew', 1 === substr_count( $plugin_src, 'Scheduler::next_run()' ) && str_contains( $plugin_src, '$this->diagnostics( true ), JSON_PRETTY_PRINT' ) && str_contains( $plugin_src, 'Notifications::digest( $this->diagnostics( true )' ) );

// ----- O-10: errors of the event list in words --------------------------------------------------------------------

check( 'O-10 event error in words with the next step, code in brackets', str_starts_with( EventsPage::error_html( 'adapter_unregistered' ), 'No adapter for this product is registered' ) && str_ends_with( EventsPage::error_html( 'adapter_unregistered' ), '(<code>adapter_unregistered</code>)' ) && str_contains( EventsPage::error_html( 'connector_not_enabled' ), 'Approve it' ) );
check( 'O-10 every error code of the consumer has a text', array() === array_filter( array( 'schema', 'chain_depth', 'adapter_unregistered', 'connector_not_enabled', 'unknown_type', 'reread_mismatch' ), static fn( $c ) => str_starts_with( EventsPage::error_html( $c ), '<code>' ) || str_starts_with( EventsPage::error_html( $c ), '(' ) ) );
check( 'O-10 codes of the engine come from reason_html(), exceptions in words, unknown codes as code only, empty stays empty', str_starts_with( EventsPage::error_html( 'run_insert_failed' ), 'The database could not store the run. (<code>run_insert_failed</code>)' ) && str_starts_with( EventsPage::error_html( 'exception:TypeError' ), 'Unexpected error' ) && '<code>made_up</code>' === EventsPage::error_html( 'made_up' ) && '' === EventsPage::error_html( null ) );
check( 'O-10 codes are escaped', ! str_contains( EventsPage::error_html( '<b>x' ), '<b>' ) );
check( 'O-10 the event list uses error_html()', str_contains( $events_src, "self::error_html( \$row['last_error'] )" ) );

// ----- O-18: test run and overview in words ----------------------------------------------------------------------

check( 'O-18 outcome of a test run in words with the code', 'The run reaches its end. (<code>succeeded</code>)' === WorkflowsPage::dry_outcome_html( 'succeeded' ) && str_contains( WorkflowsPage::dry_outcome_html( 'too_long' ), 'Stopped after 100 steps' ) && '(<code>new_code</code>)' === WorkflowsPage::dry_outcome_html( 'new_code' ) );
$all_outcomes = array( 'succeeded', 'stopped', 'no_trigger', 'node_missing', 'condition_field_missing', 'action_unavailable', 'too_long' );
check( 'O-18 every outcome of DryRun has a text', array() === array_filter( $all_outcomes, static fn( $o ) => str_starts_with( WorkflowsPage::dry_outcome_html( $o ), '(' ) ) );
$dry_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Engine/DryRun.php' );
preg_match_all( "/'outcome'\\s*=>\\s*(?:null === \\\$id \\? )?'([a-z_]+)'(?: : '([a-z_]+)')?/", $dry_src, $m );
check( 'O-18 the list of outcomes matches DryRun', array() === array_diff( array_filter( array_merge( $m[1], $m[2] ) ), $all_outcomes ) && count( $m[1] ) >= 6 );
check(
	'O-18 details of a step with labels instead of keys',
	array( 'Condition met' ) === WorkflowsPage::dry_entry_details( array( 'node' => 'c', 'type' => 'condition', 'outcome' => 'true' ) )
	&& array( 'Action: notify.admin', 'Subject → Hallo', 'Message → Text' ) === WorkflowsPage::dry_entry_details( array( 'action' => 'notify.admin', 'would' => array( 'subject' => 'Hallo', 'message' => 'Text' ) ) )
	&& array( 'Wait: 2 h' ) === WorkflowsPage::dry_entry_details( array( 'wait' => '2 hours' ) )
	&& 'If/else' === WorkflowsPage::node_type_label( 'condition' )
);
$providers_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/ProvidersPage.php' );
check( 'O-18 the test event of the provider page and the test run show the outcome in words', str_contains( $providers_src, "WorkflowsPage::dry_outcome_html( \$r['outcome'] )" ) && str_contains( $wf_src, "self::dry_outcome_html( (string) \$dry['result']['outcome'] )" ) && str_contains( $wf_src, 'self::dry_entry_details(' ) );
$overview_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/OverviewPage.php' );
check( 'O-18 "Runs that need a decision" shows the state and the reason in words', str_contains( $overview_src, "WorkflowsPage::reason_html( \$run['last_error'] )" ) && ! str_contains( $overview_src, '2: reason code' ) );

// ----- O-19: card "Need a decision" ------------------------------------------------------------------------------

$diag  = array( 'environment' => array( 'next_worker_run' => gmdate( 'Y-m-d\TH:i:s\Z', time() + 30 ), 'secret_key_own' => true ), 'workflows' => array(), 'runs' => array( 'action_required' => 2, 'paused' => 3 ), 'events' => array(), 'stuck' => array() );
$card  = array_column( OverviewPage::cards( $diag ), null, 'label' )['Need a decision'];
check( 'O-19 the card counts action_required and paused and links to exactly these runs', 5 === $card['value'] && array( 'state' => WorkflowsPage::STATE_DECISION ) === $card['args'] && array( EngineStore::RUN_ACTION_REQUIRED, EngineStore::RUN_PAUSED ) === WorkflowsPage::DECISION_STATES );
check( 'O-19 the run list accepts the filter and the list of the overview uses the same states', str_contains( $wf_src, "self::STATE_DECISION === \$state ? array( 'states' => self::DECISION_STATES )" ) && str_contains( $overview_src, "array( 'states' => WorkflowsPage::DECISION_STATES )" ) );

// ----- O-22: connector list -----------------------------------------------------------------------------------------

$conn_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/ConnectorsPage.php' );
check( 'O-22 connector table with caption, checkbox and button named with the connector', str_contains( $conn_src, "<caption class=\"screen-reader-text\">' . esc_html__( 'Registered connectors and their approval', 'workflow-captain' )" ) && str_contains( $conn_src, "sprintf( __( 'Approve connector %s', 'workflow-captain' ), \$name )" ) && str_contains( $conn_src, "sprintf( __( 'Save approval of %s', 'workflow-captain' ), \$name )" ) );

// ----- O-23: Site Health info ----------------------------------------------------------------------------------------

$fields = SiteHealth::debug_fields(
	array(
		'environment' => array(
			'plugin'             => '0.3.0',
			'multisite'          => false,
			'emergency_pause'    => true,
			'next_worker_run'    => null,
			'rejected_envelopes' => array( 'count' => 2 ),
		),
		'adapters'    => array( 'registered' => array( 'woocommerce', 'wordpress' ) ),
	)
);
check( 'O-23 Site Health info: translated labels, yes/no translated, raw values for the copied report', 'Version' === $fields['plugin']['label'] && 'Multisite' === $fields['multisite']['label'] && 'no' === $fields['multisite']['value'] && 'no' === $fields['multisite']['debug'] && 'yes' === $fields['emergency_pause']['value'] && 'Emergency pause' === $fields['emergency_pause']['label'] && 'Adapters' === $fields['adapters']['label'] && 'woocommerce, wordpress' === $fields['adapters']['value'] && ! isset( $fields['rejected_envelopes'] ) );
$sh_src = (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/SiteHealth.php' );
check( 'O-23 every environment key of the diagnostics has a label', array() === array_filter( array( 'plugin', 'schema', 'schema_expected', 'schema_state', 'upgrade_lock', 'adapter_interface', 'wordpress', 'php', 'database', 'multisite', 'wp_cron_disabled', 'next_worker_run', 'scheduler', 'secret_key_own', 'emergency_pause' ), static fn( $k ) => ! preg_match( "/'" . $k . "'\\s*=> __\\(/", $sh_src ) ) && ! str_contains( $sh_src, "'label' => \$key" ) );

// ----- O-24: sample event --------------------------------------------------------------------------------------------

$smp = ProvidersPage::sample_event( 'pass.ticket.checked_in', array( 'checkin_source' => 'string', 'other' => 'unknown' ) );
check( 'O-24 test event fills text fields with the neutral "sample", no German literal', 'sample' === $smp['data']['checkin_source'] && 'sample' === $smp['data']['other'] && ! str_contains( $providers_src, 'beispiel' ) );
