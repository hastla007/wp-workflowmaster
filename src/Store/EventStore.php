<?php
/**
 * Storage of the consumer (docs/SPEC-suite-events.md, 7.3 and 7.4): one table per site, unique per site and
 * idempotency key.
 *
 * A row is an array with the keys id, state, attempts, envelope (decoded), last_error, product, type, subject_type,
 * subject_id, actor_user_id, next_attempt_at, created_at, updated_at.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Store;

use WorkflowCaptain\Consumer\Causation;

defined( 'ABSPATH' ) || exit;

interface EventStore {

	const RECEIVED     = 'received';
	const PROCESSING   = 'processing';
	const DONE         = 'done';
	const RETRY_WAIT   = 'retry_wait';
	const DEAD_LETTER  = 'dead_letter';
	const DISCARDED    = 'discarded';
	const LOOP_BLOCKED = 'loop_blocked';
	const PAUSED       = 'paused';

	const STATES = array( self::RECEIVED, self::PROCESSING, self::DONE, self::RETRY_WAIT, self::DEAD_LETTER, self::DISCARDED, self::LOOP_BLOCKED, self::PAUSED );

	const STORED    = 'stored';
	const DUPLICATE = 'duplicate';
	const FAILED    = 'failed';

	/** Rows per DELETE of the retention clean-up (WF-AUD-O-12). */
	const BATCH = 500;

	/**
	 * Stores a validated envelope. Exactly one write (R-7.6).
	 *
	 * @param string $state Initial state (received; loop_blocked if the depth is over the limit).
	 * @return string self::STORED, self::DUPLICATE (same site and idempotency key exists, R-7.10) or self::FAILED.
	 */
	public function insert( array $envelope, string $state, string $now ): string;

	/**
	 * Claims up to $limit due events atomically for one worker (C-6): received or retry_wait with
	 * next_attempt_at <= now, or processing with an expired lease. Claimed rows are processing with the lease.
	 *
	 * @return array<int,array<string,mixed>> Claimed rows, oldest first.
	 */
	public function claim_due( int $limit, string $now, string $owner, string $lease_until ): array;

	/**
	 * Ends the processing of a claimed row. Only the worker holding the lease may do this.
	 *
	 * With "minimize" the stored envelope loses actor and data (R-12.4). The caller passes the claimed envelope as
	 * "envelope", so the row is not read again (WF-AUD-O-11); without it the store reads the row.
	 *
	 * @param array{state:string,attempts?:int,next_attempt_at?:?string,last_error?:?string,minimize?:bool,envelope?:array} $change
	 */
	public function finish( int $id, string $owner, array $change, string $now ): bool;

	/** Sets every open event (received, retry_wait) of a product to paused (R-10.7, C-15). Returns the count. */
	public function pause_product( string $product, string $now ): int;

	/** Puts a dead_letter or paused event back into the queue; only a human does this (7.4). */
	public function requeue( int $id, string $now ): bool;

	/** @return array<string,mixed>|null */
	public function get( int $id ): ?array;

	/**
	 * Rows for the admin, newest first.
	 *
	 * @param array{state?:string,product?:string,correlation_id?:string} $filter
	 * @return array<int,array<string,mixed>>
	 */
	public function find( array $filter, int $limit, int $offset ): array;

	/**
	 * Number of rows find() would return without limit (pagination, konzept 10).
	 *
	 * @param array{state?:string,product?:string,correlation_id?:string} $filter
	 */
	public function count( array $filter ): int;

	/**
	 * Count per state, every state present (0 when none), in one query (WF-AUD-O-08). The filter narrows like find()
	 * by product and correlation; a state in the filter is ignored.
	 *
	 * @param array{product?:string,correlation_id?:string} $filter
	 * @return array<string,int>
	 */
	public function count_by_state( array $filter = array() ): array;

	/** @return array<string,array<string,int>> Count per product and state. */
	public function count_by_product(): array;

	/**
	 * Every row that names this user (R-12.5, C-13): as actor, as object (subject of type "user") or in a data field
	 * "…user_id" (Privacy\UserRef). Ordered by id; $offset counts matching rows.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function by_user( int $user_id, int $limit, int $offset ): array;

	/**
	 * Removes the user from every row (R-12.5): where the user is only the actor, the actor goes (column and envelope);
	 * where the user is the object or named in data, actor and data are cleared. The object (subject) stays. Returns
	 * the count of rows changed.
	 */
	public function anonymize_user( int $user_id, string $now ): int;

	/**
	 * Clears actor and data of every row of a product whose subject is $subject_type/$subject_id or whose data names
	 * the object in $data_field (affiliate.affiliate.erased, R-12.5). Returns the count.
	 */
	public function anonymize_subject( string $product, string $subject_type, string $subject_id, string $data_field, string $now ): int;

	/**
	 * Deletes rows in the given states last updated before $before (R-12.4), in batches of BATCH rows so one call never
	 * holds a long lock (WF-AUD-O-12). Returns the count.
	 */
	public function delete_older( array $states, string $before ): int;

	/**
	 * Remembers that a command created or changed this object of $product (R-7.12, way 2). An empty product (callers
	 * before WF-AUD-K-11) matches events of every product.
	 */
	public function remember_cause( string $subject_type, string $subject_id, Causation $cause, string $expires, string $product = '' ): void;

	/**
	 * The causation remembered for this object of $product, if not expired: the entry of that product, else one
	 * remembered without product (WF-AUD-K-11).
	 */
	public function find_cause( string $subject_type, string $subject_id, string $now, string $product = '' ): ?Causation;

	/** Deletes expired causation entries. */
	public function purge_causes( string $now ): int;
}
