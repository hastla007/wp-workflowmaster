<?php
/**
 * The consumer of docs/SPEC-suite-events.md: takes events from adapters, stores them once per idempotency key,
 * processes them with retries and hands them to the workflow engine.
 *
 * Capture (adapter callback) and processing (worker) are separate: a callback writes exactly once and never runs a
 * workflow (R-7.6); the worker runs from cron.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Consumer;

use WorkflowCaptain\Adapter\Adapter;
use WorkflowCaptain\Adapter\AdapterRegistry;
use WorkflowCaptain\Clock;
use WorkflowCaptain\Connector\ConnectorAdapter;
use WorkflowCaptain\Envelope\Builder;
use WorkflowCaptain\Envelope\Uuid;
use WorkflowCaptain\Envelope\Validator;
use WorkflowCaptain\Store\EventStore;

defined( 'ABSPATH' ) || exit;

final class Consumer {

	/** Events deeper than this start no workflow (R-7.13; the number is a proposal, F-15). */
	const MAX_DEPTH = 3;

	/** Depth the operator set (1 to 8, default MAX_DEPTH; setting `max_chain_depth`, SET-WC-09, R-7.13). */
	public static function max_depth(): int {
		return (int) \WorkflowCaptain\Settings::get()['max_chain_depth'];
	}

	/** Seconds a worker holds a claimed event (C-6). */
	const LEASE_SECONDS = 300;

	/** How long the consumer remembers which command created an object (R-7.12, way 2). */
	const CAUSE_TTL = 7 * DAY_IN_SECONDS;

	const CAPTURED = 'captured';
	const REJECTED = 'rejected';

	/** @var Causation[] Commands running in this process, innermost last (R-7.12, way 1). */
	private array $context = array();

	/** @var callable(string[]):void */
	private $on_reject;

	/**
	 * @param int|\Closure():int $blog_id The site, or a closure read on every capture: after switch_to_blog() the store
	 *                                   writes into the tables of the switched site, so the envelope must name that
	 *                                   site too (WF-AUD-K-04).
	 */
	public function __construct(
		private EventStore $store,
		private AdapterRegistry $adapters,
		private Dispatcher $dispatcher,
		private Clock $clock,
		private int|\Closure $blog_id,
		?callable $on_reject = null
	) {
		$this->on_reject = $on_reject ?? static function ( array $codes ): void {};
	}

	/** The site the event belongs to, read at capture time (WF-AUD-K-04). */
	private function blog_id(): int {
		return $this->blog_id instanceof \Closure ? (int) ( $this->blog_id )() : $this->blog_id;
	}

	/**
	 * Called by an adapter in its callback on a provider action.
	 *
	 * Never throws: an error here must not reach the provider (R-7.6, A-5). Writes once into the store.
	 *
	 * @param array{type:string,subject:array,data?:array,actor_user_id?:int|null,discriminator:string} $event
	 * @return string self::CAPTURED, EventStore::DUPLICATE, self::REJECTED or EventStore::FAILED.
	 */
	public function capture( Adapter $adapter, array $event ): string {
		try {
			if ( Validator::is_connector( $adapter->product() ) ) {
				// Own connectors (F-22): always through the wrapper the ConnectorRegistry registered, whichever adapter
				// object the connector passed. It refuses a connector that is not enabled and rebuilds data from the
				// manifest (R-5.2, WF-CONNECTOR-04, -11). Nothing is stored on refusal.
				$registered = $this->adapters->get( $adapter->product() );
				if ( ! $registered instanceof ConnectorAdapter ) {
					( $this->on_reject )( array( 'connector:not_registered' ) );
					return self::REJECTED;
				}
				$event = $registered->filter( $event );
				if ( is_string( $event ) ) {
					( $this->on_reject )( array( $event ) );
					return self::REJECTED;
				}
				$adapter = $registered;
			}
			$subject = (array) ( $event['subject'] ?? array() );
			$cause   = $this->current_cause();
			if ( null === $cause && isset( $subject['type'], $subject['id'] ) ) {
				$cause = $this->store->find_cause( (string) $subject['type'], (string) $subject['id'], $this->clock->mysql(), $adapter->product() );
			}
			$envelope   = Builder::build(
				$event,
				array(
					'product'          => $adapter->product(),
					'core_version'     => $adapter->core_version(),
					'contract_version' => $adapter->contract_version(),
				),
				$this->blog_id(),
				$this->clock,
				$cause
			);
			$violations = Validator::violations( $envelope );
			if ( array() !== $violations ) {
				( $this->on_reject )( $violations );
				return self::REJECTED;
			}
			$state = $envelope['chain_depth'] > self::max_depth() ? EventStore::LOOP_BLOCKED : EventStore::RECEIVED;
			if ( EventStore::LOOP_BLOCKED === $state ) {
				// Never processed and never requeued: stored without actor and data (R-12.4, as minimized).
				unset( $envelope['actor_user_id'] );
				$envelope['data'] = array();
			}
			$result = $this->store->insert( $envelope, $state, $this->clock->mysql() );
			return EventStore::STORED === $result ? self::CAPTURED : $result;
		} catch ( \Throwable $e ) {
			( $this->on_reject )( array( 'capture:exception' ) );
			return EventStore::FAILED;
		}
	}

	/**
	 * Runs a command of a workflow step. Every event captured meanwhile inherits the causation (R-7.12, way 1).
	 *
	 * @template T
	 * @param callable():T $command
	 * @return T
	 */
	public function run_command( Causation $cause, callable $command ) {
		$this->context[] = $cause;
		try {
			return $command();
		} finally {
			array_pop( $this->context );
		}
	}

	/**
	 * Remembers that a command created or changed this object, for events that follow later (R-7.12, way 2).
	 *
	 * @param string $product Product whose events name the object (for example "pass-captain"), so the same subject
	 *                        type and ID of another product is not taken for it (WF-AUD-K-11). Empty: every product,
	 *                        as before.
	 */
	public function remember_cause( string $subject_type, string $subject_id, Causation $cause, string $product = '' ): void {
		$this->store->remember_cause( $subject_type, $subject_id, $cause, $this->clock->mysql( $this->clock->now() + self::CAUSE_TTL ), $product );
	}

	/** A new causation for a command that a step of $workflow_id runs because of $envelope. */
	public static function cause_for( array $envelope, int $workflow_id ): Causation {
		return new Causation( Uuid::v4(), $workflow_id, (string) $envelope['correlation_id'], (int) $envelope['chain_depth'] );
	}

	/**
	 * Processes due events (worker). Returns the number of events handled.
	 */
	public function process( int $limit = 25 ): int {
		$now   = $this->clock->now();
		$owner = Uuid::v4();
		$rows  = $this->store->claim_due( $limit, $this->clock->mysql( $now ), $owner, $this->clock->mysql( $now + self::LEASE_SECONDS ) );
		foreach ( $rows as $row ) {
			$this->handle( $row, $owner );
		}
		return count( $rows );
	}

	/** Sets the open events of a product to paused when its adapter is gone (R-10.7, C-15). */
	public function pause_product( string $product ): int {
		return $this->store->pause_product( $product, $this->clock->mysql() );
	}

	public function requeue( int $id ): bool {
		return $this->store->requeue( $id, $this->clock->mysql() );
	}

	/**
	 * Requeues several dead_letter or paused events, a human decision after looking at the list (7.4, WF-CORE-10).
	 *
	 * @param int[] $ids
	 * @return int Number requeued; ids in other states are skipped.
	 */
	public function requeue_many( array $ids ): int {
		$count = 0;
		foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
			if ( $id > 0 && $this->store->requeue( $id, $this->clock->mysql() ) ) {
				++$count;
			}
		}
		return $count;
	}

	public function store(): EventStore {
		return $this->store;
	}

	private function handle( array $row, string $owner ): void {
		$envelope = $row['envelope'];
		$attempts = (int) $row['attempts'] + 1;
		$finish   = function ( string $state, array $extra = array() ) use ( $row, $owner, $attempts ): void {
			if ( ! empty( $extra['minimize'] ) ) {
				// The claimed envelope: finish() minimises it without reading the row again (WF-AUD-O-11).
				$extra['envelope'] = $row['envelope'];
			}
			$this->store->finish(
				(int) $row['id'],
				$owner,
				array(
					'state'    => $state,
					'attempts' => $attempts,
				) + $extra,
				$this->clock->mysql()
			);
		};
		try {
			if ( ! Validator::is_valid( $envelope ) ) {
				$finish( EventStore::DEAD_LETTER, array( 'last_error' => 'schema' ) );
				return;
			}
			if ( (int) $envelope['chain_depth'] > self::max_depth() ) {
				// Terminal states that are never requeued keep no actor and no data (R-12.4); dead_letter and paused
				// keep both, because they can be requeued.
				$finish(
					EventStore::LOOP_BLOCKED,
					array(
						'last_error' => 'chain_depth',
						'minimize'   => true,
					)
				);
				return;
			}
			$adapter = $this->adapters->get( (string) $envelope['source']['product'] );
			if ( null === $adapter ) {
				$finish( EventStore::PAUSED, array( 'last_error' => 'adapter_unregistered' ) );
				return;
			}
			if ( $adapter instanceof ConnectorAdapter && ! $adapter->enabled() ) {
				// The operator switched the connector off after the event was stored: wait, nothing is lost.
				$finish( EventStore::PAUSED, array( 'last_error' => 'connector_not_enabled' ) );
				return;
			}
			if ( ! in_array( $envelope['type'], $adapter->types(), true ) ) {
				// Stored, but starts nothing (R-13.3).
				$finish(
					EventStore::DONE,
					array(
						'last_error' => 'unknown_type',
						'minimize'   => true,
					)
				);
				return;
			}
			if ( $adapter->needs_reread( (string) $envelope['type'] ) && ! $adapter->reread( $envelope ) ) {
				$finish(
					EventStore::DISCARDED,
					array(
						'last_error' => 'reread_mismatch',
						'minimize'   => true,
					)
				);
				return;
			}
			if ( 'affiliate.affiliate.erased' === $envelope['type'] ) {
				// The affiliate was erased in the core: clear actor and data of every stored event about them (R-12.5).
				$this->store->anonymize_subject( 'affiliate-captain', 'affiliate', (string) $envelope['subject']['id'], 'affiliate_id', $this->clock->mysql() );
			}
			$exclude = isset( $envelope['caused_by_workflow_id'] ) ? (int) $envelope['caused_by_workflow_id'] : null;
			$result  = $this->dispatcher->dispatch( $envelope, $exclude );
			$this->announce_processed( $envelope, (int) $row['id'] );
			$finish(
				EventStore::DONE,
				array(
					'last_error' => null,
					'minimize'   => ! $result->waiting,
				)
			);
		} catch ( PermanentFailure $e ) {
			$finish( $e->pause ? EventStore::PAUSED : EventStore::DEAD_LETTER, array( 'last_error' => self::code( $e->reason ) ) );
		} catch ( \Throwable $e ) {
			$reason = $e instanceof TransientFailure ? $e->reason : 'exception:' . ( new \ReflectionClass( $e ) )->getShortName();
			$delay  = RetryPlan::delay( $attempts );
			if ( null === $delay ) {
				$finish( EventStore::DEAD_LETTER, array( 'last_error' => self::code( $reason ) ) );
			} else {
				$finish(
					EventStore::RETRY_WAIT,
					array(
						'last_error'      => self::code( $reason ),
						'next_attempt_at' => $this->clock->mysql( $this->clock->now() + $delay ),
					)
				);
			}
		}
	}

	/**
	 * Tells add-ons that an event was processed (worker only, never during capture, R-7.6/7.7), before its data is
	 * minimised (R-12.4). Meant for an outbox of the add-on (webhooks, n8n); a listener must not send synchronously.
	 * A failing listener never changes the state of the event.
	 */
	private function announce_processed( array $envelope, int $event_id ): void {
		if ( ! function_exists( 'do_action' ) ) {
			return;
		}
		try {
			/**
			 * An event was processed by the worker.
			 *
			 * @since 0.3.0 (contract 0.2.0)
			 * @param array $envelope Valid envelope (section 6).
			 * @param int   $event_id Row of the event store.
			 */
			do_action( 'workflow_captain_event_processed_v1', $envelope, $event_id );
		} catch ( \Throwable $e ) {
			( $this->on_reject )( array( 'listener:exception' ) );
		}
	}

	/**
	 * Stores a checked inbound call as "workflow.inbound.<trigger>" (4.10). Returns the capture result code
	 * (captured, duplicate, rejected, …) or "unknown_trigger".
	 */
	public function capture_inbound( string $trigger, array $data, string $request_id ): string {
		$event   = \WorkflowCaptain\Engine\InboundTriggers::event( $trigger, $data, $request_id );
		$adapter = $this->adapters->get( 'workflow-captain' );
		if ( null === $event || null === $adapter ) {
			return 'unknown_trigger';
		}
		return $this->capture( $adapter, $event );
	}

	private function current_cause(): ?Causation {
		return array() === $this->context ? null : $this->context[ count( $this->context ) - 1 ];
	}

	/** last_error holds a fixed code only, never a value (7.4, R-12.3). */
	private static function code( string $reason ): string {
		$code = preg_replace( '/[^a-z0-9_:.\-]/i', '', $reason );
		return substr( '' === $code ? 'error' : $code, 0, 64 );
	}
}
