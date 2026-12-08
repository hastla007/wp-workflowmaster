<?php
/**
 * Storage of the workflow engine: workflows with draft graph, immutable published versions, runs, steps, tags and
 * notes. One set of tables per site (R-12.6).
 *
 * Implemented only by the core (WpdbEngineStore). Not for implementation by add-ons: methods may be added in any
 * version (for example hold_runs() in 0.3.0). Add-ons use the documented SDK classes instead.
 *
 * @internal
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Engine;

defined( 'ABSPATH' ) || exit;

interface EngineStore {

	// Workflow states.
	const WF_DRAFT    = 'draft';
	const WF_ACTIVE   = 'active';
	const WF_PAUSED   = 'paused';
	const WF_ARCHIVED = 'archived';
	/** Anchor of runs whose definition lives outside this site (ForeignRuns, network workflows R-17): never edited here. */
	const WF_NETWORK = 'network';

	// Run states.
	const RUN_RUNNING         = 'running';
	const RUN_SUCCEEDED       = 'succeeded';
	const RUN_STOPPED         = 'stopped';
	const RUN_FAILED          = 'failed';
	const RUN_ACTION_REQUIRED = 'action_required';
	const RUN_PAUSED          = 'paused';
	const RUN_CANCELLED       = 'cancelled';
	/** An action of the run threw Suspend: the run waits for a time or for Waiting::resume(). Open, not hanging. */
	const RUN_WAITING = 'waiting';

	const RUN_OPEN = array( self::RUN_RUNNING, self::RUN_ACTION_REQUIRED, self::RUN_PAUSED, self::RUN_WAITING );

	// Step states.
	const STEP_QUEUED          = 'queued';
	const STEP_RUNNING         = 'running';
	const STEP_RETRY_WAIT      = 'retry_wait';
	const STEP_SUCCEEDED       = 'succeeded';
	const STEP_ACTION_REQUIRED = 'action_required';
	const STEP_PAUSED          = 'paused';
	const STEP_CANCELLED       = 'cancelled';
	/** The action threw Suspend: no lease, no attempt, no side effect; due at due_at or after Waiting::resume(). */
	const STEP_WAITING = 'waiting';

	/** due_at of a waiting step without a time (the column is NOT NULL): never reached, only Waiting::resume() wakes it. */
	const WAIT_NO_DEADLINE = '9999-12-31 23:59:59';

	// Side effect booking of a step (R-8.12, konzept 15.3 "Ausführungsgarantie").
	const EFFECT_NONE    = 'none';
	const EFFECT_STARTED = 'started';
	const EFFECT_DONE    = 'done';

	/** Rows per batch of the retention clean-up (WF-AUD-O-12). */
	const BATCH = 500;

	public function create_workflow( string $name, array $graph, string $now ): int;

	public function update_draft( int $id, string $name, array $graph, string $now ): bool;

	/** @return array<string,mixed>|null id, name, status, draft (graph), published_version_id, created_at, updated_at */
	public function get_workflow( int $id ): ?array;

	/**
	 * Workflows of this site, newest first, each with "published_version": the number of its current published version
	 * or null, read in the same query (WF-AUD-O-17).
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function list_workflows( int $limit, int $offset ): array;

	/** Number of workflows list_workflows() can return (pagination, konzept 10). */
	public function count_workflows(): int;

	/**
	 * Number of workflows per status (network anchors left out), in one query (WF-AUD-O-05). Statuses without
	 * workflows have no entry.
	 *
	 * @return array<string,int>
	 */
	public function count_workflows_by_status(): array;

	/**
	 * Name and status of the given workflows without their graph, for lists (WF-AUD-O-17). Unknown IDs have no entry.
	 *
	 * @param int[] $ids
	 * @return array<int,array{id:int,name:string,status:string}>
	 */
	public function workflow_names( array $ids ): array;

	public function set_workflow_status( int $id, string $status, string $now ): bool;

	/** Adds an immutable published version and makes it the workflow's current one. Returns the version ID. */
	public function add_version( int $workflow_id, array $graph, string $trigger_type, int $authorized_by_user_id, string $now ): int;

	/** @return array<string,mixed>|null id, workflow_id, version, graph, trigger_type, authorized_by_user_id */
	public function get_version( int $id ): ?array;

	/** @return array<int,array<string,mixed>> Current versions of active workflows whose trigger is $type. */
	public function active_versions_for_trigger( string $type ): array;

	/**
	 * Number of active workflows per trigger type of their current version, in one query without the graphs
	 * (WF-AUD-O-06). Types without an active workflow have no entry.
	 *
	 * @return array<string,int>
	 */
	public function active_counts_by_trigger(): array;

	/**
	 * Current published versions whose trigger is $type, of workflows that are not archived (active and paused), with
	 * the workflow's name, status and draft (overview of all schedules, docs/UI-ENTWUERFE.md, section 4). By name.
	 *
	 * @return array<int,array{workflow:array<string,mixed>,version:array<string,mixed>}>
	 */
	public function published_for_trigger( string $type ): array;

	/**
	 * Creates a run unless one exists for this version and event (C-10).
	 *
	 * @param array{workflow_id:int,version_id:int,event_row_id:int,event_key:string,context:array,actor_user_id:?int,serial_key?:?string,network?:?array} $run
	 * @return array{0:int,1:bool} Run ID and whether it was created now.
	 */
	public function create_run( array $run, string $now ): array;

	/**
	 * The anchor workflow of an outside origin (ForeignRuns): created once per origin with status WF_NETWORK, never
	 * listed, never published, never started by a local event. Its ID is the workflow of the runs of that origin, so
	 * caused events carry a workflow ID of this site that no local workflow has (R-7.14).
	 */
	public function ensure_anchor( string $origin, string $name, string $now ): int;

	/** @return array<string,mixed>|null The run of an outside origin with this key (version_id 0). */
	public function foreign_run( string $event_key ): ?array;

	/** @return array<string,mixed>|null */
	public function get_run( int $id ): ?array;

	/** Whether an older run of this workflow with the same serialisation key is still open (konzept 15.3). */
	public function older_open_run( int $workflow_id, int $run_id, string $serial_key ): bool;

	/**
	 * Due steps that are not held by a worker, with workflow and serialisation key of their run, oldest due first.
	 * Waiting steps count as due once their due_at has passed. Steps of a paused workflow are left out: its open runs
	 * hold until the workflow is resumed (archived workflows and network anchors keep running).
	 *
	 * @return array<int,array{id:int,run_id:int,workflow_id:int,serial_key:?string}>
	 */
	public function due_steps( int $limit, string $now ): array;

	/** @return array{total:int,by_workflow:array<int,int>} Steps currently held by a worker with a valid lease. */
	public function running_counts( string $now ): array;

	/** Claims one step if it is still due; returns it or null (WF-CORE-06). */
	public function claim_step( int $id, string $now, string $owner, string $lease_until ): ?array;

	/**
	 * Work that hangs (konzept 15.3, WF-CORE-06): steps whose lease expired before $before (no worker took them over,
	 * for example because cron does not run) and running runs without any open step. Nothing is reset here.
	 *
	 * @return array{expired_leases:int,runs_without_steps:int[]}
	 */
	public function stuck( string $before ): array;

	/**
	 * Consistency after a backup restore (WF-CORE-07): references that do not resolve. Report only.
	 *
	 * @return array<string,int[]> runs_without_version, steps_without_run, versions_without_workflow,
	 *                             active_without_version, running_without_open_step
	 */
	public function consistency(): array;

	/** Extends the lease of a step the worker holds (heartbeat, WF-CORE-06). */
	public function extend_lease( int $id, string $owner, string $lease_until, string $now ): bool;

	/**
	 * Sets the state of a run. Without $from it writes unconditionally (a human's decision, an admin action). With $from
	 * it writes only while the run is in one of these states (the worker, WF-AUD-K-02: a run cancelled or held while a
	 * step ran keeps that state) and returns whether it wrote.
	 *
	 * @param string[]|null $from States the run may be in; null for any.
	 */
	public function set_run_state( int $id, string $state, ?string $last_error, string $now, ?array $from = null ): bool;

	/**
	 * Runs, newest first. "since" and "until" bound the start time (created_at, UTC, "Y-m-d H:i:s", both inclusive);
	 * a value in another format is ignored. "states" (a list) keeps runs in any of these states (WF-AUD-O-19).
	 *
	 * @param array{workflow_id?:int,state?:string,states?:string[],correlation_id?:string,since?:string,until?:string} $filter
	 * @return array<int,array<string,mixed>>
	 */
	public function find_runs( array $filter, int $limit, int $offset ): array;

	/**
	 * Number of runs find_runs() would return without limit (pagination, konzept 10).
	 *
	 * @param array{workflow_id?:int,state?:string,states?:string[],correlation_id?:string,since?:string,until?:string} $filter
	 */
	public function count_runs( array $filter ): int;

	/**
	 * Number of runs per state that find_runs() would return for $filter, in one GROUP BY query (WF-AUD-O-05/-08).
	 * "state" and "states" of the filter are ignored. States without runs have no entry.
	 *
	 * @param array{workflow_id?:int,correlation_id?:string,since?:string,until?:string} $filter
	 * @return array<string,int>
	 */
	public function count_runs_by_state( array $filter ): array;

	/**
	 * Number of runs in $state per reason (last_error; "" for none), in one query (WF-AUD-O-05).
	 *
	 * @return array<string,int>
	 */
	public function count_runs_by_error( string $state ): array;

	/**
	 * Last run and number of runs in failed or action_required since $since, per workflow (workflow list,
	 * docs/UI-ENTWUERFE.md, section 1). Workflows without runs have no entry.
	 *
	 * @param int[] $workflow_ids
	 * @return array<int,array{last_run_id:int,last_state:string,last_at:string,errors:int}>
	 */
	public function workflow_run_summary( array $workflow_ids, string $since ): array;

	/** Creates the step for a node of a run unless it exists (key unique, R-8.4). Returns the step ID. */
	public function ensure_step( int $run_id, string $node_id, string $key, string $due_at, string $now ): int;

	/**
	 * @param array{state:string,attempts?:int,due_at?:string,last_error?:?string,result?:?array,effect?:string} $change
	 */
	public function finish_step( int $id, string $owner, array $change, string $now ): bool;

	/** Books the side effect state while the worker holds the lease (R-8.12). */
	public function set_effect( int $id, string $owner, string $effect, string $now ): bool;

	/** @return array<int,array<string,mixed>> */
	public function steps_for_run( int $run_id ): array;

	/** @return array<string,mixed>|null */
	public function get_step( int $id ): ?array;

	/**
	 * A human puts an action_required or paused step back into the queue; clears the effect booking if $confirmed.
	 * Due at $due_at when given (a later time the step keeps), else now.
	 */
	public function requeue_step( int $id, bool $confirmed, string $now, ?string $due_at = null ): bool;

	/**
	 * Holds the open runs of a workflow for a decision (archiving a paused workflow, owner decision 30.11.2026): its
	 * queued, retrying and waiting steps become action_required with $reason (due_at stays), and its running and
	 * waiting runs become action_required with $reason. Runs from another site of the network are not touched.
	 *
	 * @return int Number of held steps.
	 */
	public function hold_runs( int $workflow_id, string $reason, string $now ): int;

	/**
	 * Wakes a waiting step atomically (Waiting::resume()): state waiting -> queued, due now, and its run from waiting
	 * to running. Attempts and side effect booking stay as they are. False when the step was not waiting.
	 */
	public function wake_step( int $id, string $now ): bool;

	/** Cancels the open steps of a run (also waiting ones). */
	public function cancel_steps( int $run_id, string $now ): int;

	public function set_tag( string $product, string $subject_type, string $subject_id, string $tag, int $workflow_id, string $now ): void;

	public function remove_tag( string $product, string $subject_type, string $subject_id, string $tag ): void;

	/** @return string[] */
	public function tags_for( string $product, string $subject_type, string $subject_id ): array;

	/** Adds a note once per key (R-8.4). */
	public function add_note( string $key, string $product, string $subject_type, string $subject_id, string $note, int $workflow_id, int $run_id, string $now ): void;

	/** Deletes tags and notes created before $before (retention, SET-WC-34). Returns the count of deleted rows. */
	public function delete_tags_notes_older( string $before ): int;

	/**
	 * Tags and notes whose object is this user (subject type "user", any product; R-12.5, docs/LOESCHUNG.md).
	 *
	 * @return array{tags:array<int,array<string,mixed>>,notes:array<int,array<string,mixed>>}
	 */
	public function tags_notes_of_user( int $user_id ): array;

	/** Deletes the tags and notes whose object is this user (privacy eraser, deleted user). Returns the count. */
	public function erase_tags_notes_of_user( int $user_id ): int;

	/** @return array<int,array<string,mixed>> */
	public function notes_for( string $product, string $subject_type, string $subject_id ): array;

	/**
	 * Runs whose copy of the event names this user (R-12.5, C-13): as actor, as object (subject of type "user") or in
	 * a data field "…user_id" (Privacy\UserRef). Ordered by id; $offset counts matching runs.
	 *
	 * @return array<int,array<string,mixed>>
	 */
	public function runs_by_user( int $user_id, int $limit, int $offset ): array;

	/**
	 * Removes the user from the context of every run: only the actor where the user is only the actor, actor and data
	 * where the user is the object or named in data. Returns the count of runs changed.
	 */
	public function anonymize_runs_of_user( int $user_id, string $now ): int;

	/** Deletes finished runs (and their steps) last updated before $before, in batches of BATCH runs (WF-AUD-O-12). */
	public function delete_runs_older( array $states, string $before ): int;

	// ----- Daily limit per recipient (SET-WC-08) ----------------------------------------------------------------

	/** Takes one of $max slots of $user_id on calendar day $day (Y-m-d) atomically; false when all are taken. */
	public function take_send_slot( string $day, int $user_id, int $max ): bool;

	/** Gives one slot back (the message did not go out). */
	public function release_send_slot( string $day, int $user_id ): void;

	/** Deletes the counters of days before $day. */
	public function purge_send_counts( string $day ): int;

	/** Deletes every counter of the user (privacy eraser, deleted user). */
	public function erase_send_counts( int $user_id ): int;
}
