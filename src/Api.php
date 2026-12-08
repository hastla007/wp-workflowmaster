<?php
/**
 * Small public helpers for add-ons (contract 0.5.0, docs/SDK.md section 5e): the name of a workflow and the address of
 * a run in the admin, so an add-on (outbox, notices, audit) need not read the core's tables or know its page slugs.
 * Both work on the current site; for another site of the network switch_to_blog() first. Rights of add-ons are not its concern.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain;

use WorkflowCaptain\Admin\WorkflowsPage;
use WorkflowCaptain\Engine\EngineStore;

defined( 'ABSPATH' ) || exit;

final class Api {

	/** Store used instead of the plugin's (tests only). */
	private static ?EngineStore $store = null;

	/**
	 * The name of a workflow of the current site, whatever its state (draft, active, paused, archived); null when there
	 * is no workflow with this ID. The name is plain text as the user entered it: escape it on output.
	 */
	public static function workflow_name( int $id ): ?string {
		if ( $id <= 0 ) {
			return null;
		}
		$workflow = self::store()->get_workflow( $id );
		return null === $workflow ? null : (string) $workflow['name'];
	}

	/**
	 * Address of the view of a run in the admin of the current site (page WorkflowsPage::SLUG_RUNS, argument "run"); for
	 * an ID below 1 the list of runs. Not escaped: use esc_url() on output. It does not check that the run exists or
	 * that the user may see it (capability view_workflow_logs).
	 */
	public static function run_url( int $run_id ): string {
		return WorkflowsPage::url( WorkflowsPage::SLUG_RUNS, $run_id > 0 ? array( 'run' => $run_id ) : array() );
	}

	/**
	 * Replaces the store for tests; null restores the plugin's.
	 *
	 * @internal Not part of the contract.
	 */
	public static function use_store( ?EngineStore $store ): void {
		self::$store = $store;
	}

	private static function store(): EngineStore {
		return self::$store ?? Plugin::instance()->engine()->store();
	}
}
