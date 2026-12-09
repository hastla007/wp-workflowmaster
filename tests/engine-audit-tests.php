<?php
/**
 * Tests of the engine findings of the audit of 01.12.2026 (WF-AUD-K-01, -K-02, -K-08, -O-09, -O-16). Included by
 * tests/run.php after tests/waiting-tests.php; uses engine_site(), hold_graph() and HoldAction from there.
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Engine\ActionContext;
use WorkflowCaptain\Engine\EngineStore;
use WorkflowCaptain\Engine\PermanentFailure;
use WorkflowCaptain\Engine\Suspend;
use WorkflowCaptain\Engine\Workflows;
use WorkflowCaptain\Engine\WpdbEngineStore;

echo "\n# Audit 01.12.2026: engine (K-01, K-02, K-08, O-09, O-16)\n";

/** A non-idempotent action that runs $during inside execute() and then returns or throws what it gives back. */
final class ProbeAction implements \WorkflowCaptain\Engine\Action {
	public int $calls = 0;
	public function __construct( private \Closure $during, private bool $idempotent = false ) {}
	public function key(): string { return 'test.hold'; }
	public function label(): string { return 'probe'; }
	public function capability(): ?string { return null; }
	public function idempotent(): bool { return $this->idempotent; }
	public function validate_config( array $config ): array { return array(); }
	public function execute( ActionContext $context ): array {
		++$this->calls;
		$out = ( $this->during )( $context, $this->calls );
		if ( $out instanceof \Throwable ) {
			throw $out;
		}
		return is_array( $out ) ? $out : array( 'sent' => 1 );
	}
}

$audit_ticket = '8f3a1c0d9e7b4a2f6c5d1e0b9a8f7c6d';

// ----- WF-AUD-K-01: creating the next step fails after a non-idempotent action -------------------------------------

$e       = engine_site();
$e->hold = new HoldAction( 'test.hold', fn() => $e->clock->now() );
$e->actions->add( $e->hold );
publish( $e, hold_graph() );
// The insert of the next step ("g") fails while the flag table has a row (database briefly unavailable).
$e->pdo->exec( 'CREATE TABLE audit_flag (x int)' );
$e->pdo->exec( 'INSERT INTO audit_flag VALUES (1)' );
$e->pdo->exec( "CREATE TRIGGER audit_fail_g BEFORE INSERT ON wp_workflow_captain_steps WHEN NEW.node_id = 'g' AND EXISTS (SELECT 1 FROM audit_flag) BEGIN SELECT RAISE(ABORT, 'down'); END" );
$e->consumer->capture( $e->adapter, checkin() );
drain( $e );
$h = steps_of( $e )[0];
check( 'WF-AUD-K-01 next step not created: the action step waits for a retry and keeps effect "done" and its result', EngineStore::STEP_RETRY_WAIT === $h['state'] && EngineStore::EFFECT_DONE === $h['effect'] && 'step_insert_failed' === $h['last_error'] && 1 === (int) ( $h['result']['released'] ?? 0 ) && 1 === count( steps_of( $e ) ) );
$e->pdo->exec( 'DELETE FROM audit_flag' );
$e->clock->advance( HOUR_IN_SECONDS );
drain( $e );
check( 'WF-AUD-K-01 the retry only books the next step: the non-idempotent action ran once, the run completes', 1 === count( $e->hold->calls ) && EngineStore::RUN_SUCCEEDED === run_of( $e )['state'] && array( 'freigegeben' ) === $e->store->tags_for( 'pass-captain', 'ticket', $audit_ticket ) );
check( 'WF-AUD-K-01 the action step keeps its result after the retry', 1 === (int) ( steps_of( $e )[0]['result']['released'] ?? 0 ) && EngineStore::STEP_SUCCEEDED === steps_of( $e )[0]['state'] );

// When the retries run out, a human decides; the step keeps "done", so continuing does not repeat the action.
$e       = engine_site();
$e->hold = new HoldAction( 'test.hold', fn() => $e->clock->now() );
$e->actions->add( $e->hold );
publish( $e, hold_graph() );
$e->pdo->exec( "CREATE TRIGGER audit_fail_g BEFORE INSERT ON wp_workflow_captain_steps WHEN NEW.node_id = 'g' BEGIN SELECT RAISE(ABORT, 'down'); END" );
$e->consumer->capture( $e->adapter, checkin() );
for ( $i = 0; $i < 10; $i++ ) {
	drain( $e );
	$e->clock->advance( DAY_IN_SECONDS );
}
$h = steps_of( $e )[0];
check( 'WF-AUD-K-01 after the last retry the step needs a decision, effect "done" kept, action ran once', EngineStore::STEP_ACTION_REQUIRED === $h['state'] && EngineStore::EFFECT_DONE === $h['effect'] && EngineStore::RUN_ACTION_REQUIRED === run_of( $e )['state'] && 1 === count( $e->hold->calls ) );
$e->pdo->exec( 'DROP TRIGGER audit_fail_g' );
$continued = $e->workflows->continue_step( (int) $h['id'], false );
drain( $e );
check( 'WF-AUD-K-01 continuing without confirmation completes the run without running the action again', $continued && EngineStore::RUN_SUCCEEDED === run_of( $e )['state'] && 1 === count( $e->hold->calls ) );

// ----- WF-AUD-K-02: a run cancelled while its step runs stays cancelled --------------------------------------------

$audit_cancel = static function ( object $e, \Closure $then ): ProbeAction {
	$probe = new ProbeAction(
		static function ( ActionContext $c, int $call ) use ( $e, $then ) {
			if ( 1 === $call ) {
				$e->workflows->cancel_run( $c->run_id ); // An admin cancels the run while the action runs.
			}
			return $then( $e );
		}
	);
	$e->actions->add( $probe );
	publish( $e, hold_graph() );
	$e->consumer->capture( $e->adapter, checkin() );
	drain( $e );
	return $probe;
};

$e     = engine_site();
$probe = $audit_cancel( $e, static fn( $e ) => new Suspend( 'needs_release', $e->clock->now() + 60 ) );
check( 'WF-AUD-K-02 cancel during a suspending action: run stays cancelled, the step ends cancelled (not waiting)', EngineStore::RUN_CANCELLED === run_of( $e )['state'] && EngineStore::STEP_CANCELLED === steps_of( $e )[0]['state'] );
$e->clock->advance( 120 );
drain( $e );
check( 'WF-AUD-K-02 later nothing continues: the action ran once, no tag, run still cancelled', 1 === $probe->calls && array() === $e->store->tags_for( 'pass-captain', 'ticket', $audit_ticket ) && EngineStore::RUN_CANCELLED === run_of( $e )['state'] );

$e     = engine_site();
$probe = $audit_cancel( $e, static fn( $e ) => array( 'sent' => 1 ) );
$steps = steps_of( $e );
check( 'WF-AUD-K-02 cancel during a successful action: effect "done" is kept, no next step, run stays cancelled', EngineStore::RUN_CANCELLED === run_of( $e )['state'] && 1 === count( $steps ) && EngineStore::STEP_CANCELLED === $steps[0]['state'] && EngineStore::EFFECT_DONE === $steps[0]['effect'] && 1 === (int) ( $steps[0]['result']['sent'] ?? 0 ) );

$e     = engine_site();
$probe = $audit_cancel( $e, static fn( $e ) => new PermanentFailure( 'mail_rejected' ) );
check( 'WF-AUD-K-02 cancel during a failing action: run stays cancelled, no step waits for a decision', EngineStore::RUN_CANCELLED === run_of( $e )['state'] && EngineStore::STEP_CANCELLED === steps_of( $e )[0]['state'] );

$e     = engine_site();
$probe = $audit_cancel( $e, static fn( $e ) => new \WorkflowCaptain\Engine\Halt( 'limit_reached' ) );
check( 'WF-AUD-K-02 cancel during an action that halts: the run is not turned into "stopped"', EngineStore::RUN_CANCELLED === run_of( $e )['state'] );

// Archiving a paused workflow while one of its steps runs: the held run is not overwritten with "waiting".
$e     = engine_site();
$probe = new ProbeAction(
	static function ( ActionContext $c, int $call ) use ( $e ) {
		if ( 1 === $call ) {
			$e->workflows->pause( $c->workflow_id );
			$e->workflows->archive( $c->workflow_id );
		}
		return new Suspend( 'needs_release', $e->clock->now() + 60 );
	}
);
$e->actions->add( $probe );
publish( $e, hold_graph() );
$e->consumer->capture( $e->adapter, checkin() );
drain( $e );
$run = run_of( $e );
check( 'WF-AUD-K-02 archive during a suspending action: the run stays held for a decision', EngineStore::RUN_ACTION_REQUIRED === $run['state'] && Workflows::ARCHIVED_WHILE_PAUSED === $run['last_error'] );
$e->clock->advance( 120 );
drain( $e );
check( 'WF-AUD-K-02 the held step does not run again on its own; it waits for a human', 1 === $probe->calls && EngineStore::STEP_ACTION_REQUIRED === steps_of( $e )[0]['state'] && EngineStore::RUN_ACTION_REQUIRED === run_of( $e )['state'] );

// The store writes a run state with $from only from those states.
$e  = engine_site();
$e->actions->add( new HoldAction( 'test.hold', fn() => $e->clock->now() ) );
publish( $e, hold_graph() );
$e->consumer->capture( $e->adapter, checkin() );
$e->consumer->process();
$rid = (int) run_of( $e )['id'];
$e->workflows->cancel_run( $rid );
check( 'WF-AUD-K-02 set_run_state with $from leaves a cancelled run alone and says so', false === $e->store->set_run_state( $rid, EngineStore::RUN_SUCCEEDED, null, $e->clock->mysql(), array( EngineStore::RUN_RUNNING ) ) && EngineStore::RUN_CANCELLED === $e->store->get_run( $rid )['state'] );
check( 'WF-AUD-K-02 set_run_state with $from writes from an allowed state (reason and NULL)', true === $e->store->set_run_state( $rid, EngineStore::RUN_PAUSED, 'x_reason', $e->clock->mysql(), array( EngineStore::RUN_CANCELLED ) ) && 'x_reason' === $e->store->get_run( $rid )['last_error'] && true === $e->store->set_run_state( $rid, EngineStore::RUN_RUNNING, null, $e->clock->mysql(), array( EngineStore::RUN_PAUSED ) ) && null === $e->store->get_run( $rid )['last_error'] );

// ----- WF-AUD-K-08: the lease runs out during a long action ---------------------------------------------------------

$e     = engine_site();
$probe = new ProbeAction(
	static function ( ActionContext $c, int $call ) use ( $e ) {
		$e->clock->advance( 400 ); // Longer than the lease, without a heartbeat.
		$e->intruder = claim_due( $e, 10, 'intruder' );
		return array( 'sent' => 1 );
	}
);
$e->actions->add( $probe );
publish( $e, hold_graph() );
$e->consumer->capture( $e->adapter, checkin() );
$e->consumer->process();
$e->engine->process( 1 );
$steps = steps_of( $e );
check( 'WF-AUD-K-08 lease lost during the action: the first worker writes no next step and no state', 1 === count( $e->intruder ) && 1 === count( $steps ) && EngineStore::STEP_RUNNING === $steps[0]['state'] && EngineStore::EFFECT_STARTED === $steps[0]['effect'] && EngineStore::RUN_RUNNING === run_of( $e )['state'] );
$e->clock->advance( 400 );
drain( $e );
check( 'WF-AUD-K-08 the next worker finds the started effect and asks a human (unclear outcome), action ran once', 1 === $probe->calls && 'unclear_outcome' === steps_of( $e )[0]['last_error'] && EngineStore::RUN_ACTION_REQUIRED === run_of( $e )['state'] );

// WF-AUD-K-08 rest: notify.admin keeps its lease alive while it sends to many recipients.

/** A site whose notify.admin step goes to three administrators. */
function k08_mail_site(): object {
	$e             = engine_site();
	$e->dir->caps  = array(
		1 => array( 'activate_workflows', 'manage_options' ),
		2 => array( 'manage_options' ),
		3 => array( 'manage_options' ),
	);
	$e->dir->emails = array( 1 => 'a1@example.com', 2 => 'a2@example.com', 3 => 'a3@example.com' );
	$g              = tag_graph();
	$g['nodes'][1]  = array( 'id' => 'tag', 'type' => 'action', 'action' => 'notify.admin', 'config' => array( 'subject' => 'S', 'message' => 'M', 'to' => 'manage_options' ) );
	publish( $e, $g );
	$e->consumer->capture( $e->adapter, checkin() );
	$e->consumer->process();
	return $e;
}

$e           = k08_mail_site();
$e->intruder = array();
$e->dir->on_mail = static function () use ( $e ) {
	$e->clock->advance( 200 ); // Three mails take 600 s, twice the lease.
	$e->intruder = array_merge( $e->intruder, claim_due( $e, 10, 'intruder' ) );
};
$e->engine->process( 1 );
$e->dir->on_mail = null;
drain( $e );
check( 'WF-AUD-K-08 notify.admin beats per recipient: all three mails sent, no second worker takes the step', 3 === count( $e->dir->sent ) && array() === $e->intruder && EngineStore::RUN_SUCCEEDED === run_of( $e )['state'] );

$e               = k08_mail_site();
$e->intruder     = array();
$e->dir->on_mail = static function () use ( $e ) {
	if ( array() === $e->intruder ) {
		$e->clock->advance( 400 ); // The lease runs out after the first mail and another worker takes the step.
		$e->intruder = claim_due( $e, 10, 'intruder' );
	}
};
$e->engine->process( 1 );
$steps = steps_of( $e );
check( 'WF-AUD-K-08 lease lost inside the loop: notify.admin stops sending and the first worker books nothing', 1 === count( $e->dir->sent ) && 1 === count( $e->intruder ) && EngineStore::STEP_RUNNING === $steps[0]['state'] && EngineStore::EFFECT_STARTED === $steps[0]['effect'] && EngineStore::RUN_RUNNING === run_of( $e )['state'] );
$e->clock->advance( 400 );
drain( $e );
check( 'WF-AUD-K-08 after the interrupted loop the next worker asks a human; no mail is sent twice', 1 === count( $e->dir->sent ) && 'unclear_outcome' === steps_of( $e )[0]['last_error'] && EngineStore::RUN_ACTION_REQUIRED === run_of( $e )['state'] );

$e     = engine_site();
$calls = 0;
$probe = new ProbeAction(
	static function ( ActionContext $c ) use ( $e, &$calls ) {
		$ok = true;
		for ( $i = 0; $i < 5; $i++ ) {
			$ok = $c->heartbeat() && $ok; // Five beats in the same second.
		}
		$before = (string) $e->pdo->query( 'SELECT lease_until FROM wp_workflow_captain_steps WHERE id = ' . (int) $c->step_id )->fetchColumn();
		$e->clock->advance( \WorkflowCaptain\Engine\Engine::HEARTBEAT_SECONDS );
		$ok    = $c->heartbeat() && $ok;
		$calls = (int) ( $ok && (string) $e->pdo->query( 'SELECT lease_until FROM wp_workflow_captain_steps WHERE id = ' . (int) $c->step_id )->fetchColumn() > $before );
		return array();
	}
);
$e->actions->add( $probe );
$g             = tag_graph();
$g['nodes'][1] = array( 'id' => 'tag', 'type' => 'action', 'action' => $probe->key(), 'config' => array() );
publish( $e, $g, 'Probe' );
$e->consumer->capture( $e->adapter, checkin() );
drain( $e );
check( 'WF-AUD-K-08 heartbeat is throttled: beats within the same second succeed, the next one after the interval extends the lease', 1 === $calls );

// ----- WF-AUD-O-16: claim_steps() without the pause filter is gone -------------------------------------------------

check( 'WF-AUD-O-16 claim_steps() removed from the store and its interface', ! method_exists( WpdbEngineStore::class, 'claim_steps' ) && ! method_exists( EngineStore::class, 'claim_steps' ) );

// ----- WF-AUD-O-09: versions are read once per worker run --------------------------------------------------------

$e     = engine_site();
$probe = new ProbeAction(
	static function ( ActionContext $c, int $call ) use ( $e ) {
		if ( 1 === $call ) {
			$e->pdo->exec( 'DELETE FROM wp_workflow_captain_versions' ); // Only a cached version still serves.
		}
		return array( 'sent' => 1 );
	},
	true
);
$e->actions->add( $probe );
publish( $e, hold_graph() );
$t0 = $e->clock->now();
$e->consumer->capture( $e->adapter, checkin() );
$e->consumer->process();
// A second run whose first step is due only later, in a second worker run.
$e->clock->time = $t0 + 1000;
$e->consumer->capture( $e->adapter, checkin( str_pad( '1', 32, 'd' ), 'scan-2' ) );
$e->consumer->process();
$e->clock->time = $t0;
$e->engine->process( 100 );
$runs = $e->store->find_runs( array(), 10, 0 );
check( 'WF-AUD-O-09 within one worker run the version is read once and reused for the following steps', 2 === count( $runs ) && EngineStore::RUN_SUCCEEDED === $runs[1]['state'] && EngineStore::RUN_RUNNING === $runs[0]['state'] );
$e->clock->time = $t0 + 1000;
$e->engine->process( 100 );
check( 'WF-AUD-O-09 the next worker run reads the version again (no cache across runs)', 'node_missing' === $e->store->find_runs( array(), 10, 0 )[0]['last_error'] && 1 === $probe->calls );
