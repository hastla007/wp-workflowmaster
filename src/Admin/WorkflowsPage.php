<?php
/**
 * Admin pages "Workflows" and "Läufe".
 *
 * Until the visual builder exists (WF-BUILDER-01), a workflow is edited as JSON (format: src/Engine/Graph.php). The
 * server validates on every save and before publishing; publishing creates an immutable version.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Admin;

use WorkflowCaptain\Engine\EngineStore;
use WorkflowCaptain\Engine\Graph;
use WorkflowCaptain\Plugin;

defined( 'ABSPATH' ) || exit;

final class WorkflowsPage {

	const SLUG_WORKFLOWS = 'workflow-captain-workflows';
	const SLUG_RUNS      = 'workflow-captain-runs';
	const PER_PAGE       = 50;
	const ERROR_DAYS     = 30;

	/** Filter of the run list for the runs that need a decision (overview card, WF-AUD-O-19): these states together. */
	const STATE_DECISION  = 'decision';
	const DECISION_STATES = array( EngineStore::RUN_ACTION_REQUIRED, EngineStore::RUN_PAUSED );

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ), 20 );
		add_action( 'admin_post_workflow_captain_workflow', array( $this, 'handle_workflow' ) );
		add_action( 'admin_post_workflow_captain_run', array( $this, 'handle_run' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_workflow_captain_export', array( $this, 'handle_export' ) );
		add_action( 'admin_post_workflow_captain_import', array( $this, 'handle_import' ) );
		add_action( 'admin_post_workflow_captain_run_export', array( $this, 'handle_run_export' ) );
		// The open workflow or run names the window ("Run 4: Succeeded ‹ Runs ‹ …"), WCAG 2.4.2.
		PageTitle::register( self::SLUG_WORKFLOWS, fn() => $this->editor_title() );
		PageTitle::register( self::SLUG_RUNS, fn() => $this->run_title() );
	}

	/** Name of the workflow open in the editor, "New workflow", or '' on the list. */
	private function editor_title(): string {
		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- names the window only.
		if ( '' === $edit ) {
			return '';
		}
		if ( 'new' === $edit ) {
			return __( 'New workflow', 'workflow-captain' );
		}
		$wf = $this->plugin->engine()->store()->get_workflow( absint( $edit ) );
		return null === $wf ? '' : (string) $wf['name'];
	}

	/** Number and state of the run shown, or '' on the list. */
	private function run_title(): string {
		$id  = isset( $_GET['run'] ) ? absint( wp_unslash( $_GET['run'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- names the window only.
		$run = $id > 0 ? $this->plugin->engine()->store()->get_run( $id ) : null;
		/* translators: 1: run number, 2: state */
		return null === $run ? '' : sprintf( __( 'Run %1$d: %2$s', 'workflow-captain' ), $run['id'], self::run_label( $run['state'] ) );
	}

	/** Origin of event types and actions for the builder and the editor header (docs/UI-ENTWUERFE.md, section 2). */
	private function sources(): array {
		return Provenance::sources( $this->plugin->adapters(), array_keys( $this->plugin->engine()->actions()->all() ), array_keys( $this->plugin->connectors()->all() ) );
	}

	public function menu(): void {
		add_submenu_page( OverviewPage::SLUG, __( 'Workflows', 'workflow-captain' ), __( 'Workflows', 'workflow-captain' ), 'edit_workflows', self::SLUG_WORKFLOWS, array( $this, 'render_workflows' ) );
		add_submenu_page( OverviewPage::SLUG, __( 'Runs', 'workflow-captain' ), __( 'Runs', 'workflow-captain' ), 'view_workflow_logs', self::SLUG_RUNS, array( $this, 'render_runs' ) );
	}

	/** Loads the visual builder on the workflow editor (WF-BUILDER-01). */
	public function enqueue( string $hook ): void {
		if ( ! str_ends_with( $hook, self::SLUG_WORKFLOWS ) ) {
			return;
		}
		if ( ! isset( $_GET['edit'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only decides which assets load.
			// A failed import comes back to the list: settings.js moves the focus to its notice (screen reader protocol F1).
			if ( is_array( get_transient( 'workflow_captain_notice_' . get_current_user_id() ) ) ) {
				wp_enqueue_script( 'workflow-captain-settings', plugins_url( 'assets/js/settings.js', WORKFLOW_CAPTAIN_FILE ), array(), WORKFLOW_CAPTAIN_VERSION, true );
			}
			return;
		}
		$base = plugins_url( 'assets/', WORKFLOW_CAPTAIN_FILE );
		wp_enqueue_style( 'workflow-captain-builder', $base . 'css/builder.css', array(), WORKFLOW_CAPTAIN_VERSION );
		wp_enqueue_script( 'workflow-captain-builder', $base . 'js/builder.js', array(), WORKFLOW_CAPTAIN_VERSION, true );
		$fields  = array(
			'workflow.tag.set'    => array(
				array(
					'key'   => 'tag',
					'label' => __( 'Tag', 'workflow-captain' ),
				),
			),
			'workflow.tag.remove' => array(
				array(
					'key'   => 'tag',
					'label' => __( 'Tag', 'workflow-captain' ),
				),
			),
			'workflow.note.add'   => array(
				array(
					'key'   => 'text',
					'label' => __( 'Note', 'workflow-captain' ),
					'type'  => 'textarea',
				),
			),
		);
		$actions = array();
		foreach ( $this->plugin->engine()->actions()->all() as $key => $action ) {
			$own       = method_exists( $action, 'builder_fields' ) ? self::clean_fields( (array) $action->builder_fields() ) : null;
			$actions[] = array(
				'key'    => $key,
				'label'  => $action->label(),
				'fields' => $own ?? ( $fields[ $key ] ?? array() ),
			);
		}
		$events = $this->available_events();
		$wf     = $this->plugin->engine()->store()->get_workflow( absint( wp_unslash( $_GET['edit'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$state  = $this->editor_view( $wf );
		$dry    = 'dryrun' === $state['source'] ? $state['dry'] : false;
		$path   = is_array( $dry ) && is_array( $dry['result'] ?? null ) ? array_column( $dry['result']['path'], 'node' ) : array();
		$fields = json_decode( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'assets/data/catalog-fields.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file (plugin data or PHP's temp file of the upload), not a URL.
		// Fields of enabled own connectors, from their manifests, in the same format (WF-CONNECTOR-10).
		$fields = array_merge( is_array( $fields ) ? $fields : array(), $this->plugin->connectors()->builder_fields(), \WorkflowCaptain\Engine\InboundTriggers::builder_fields() );
		$mails  = json_decode( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'assets/data/core-mails.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file (plugin data or PHP's temp file of the upload), not a URL.
		// Jump from a run step to its node (docs/UI-ENTWUERFE.md, section 5); node IDs as Graph allows them.
		$node   = isset( $_GET['node'] ) ? (string) wp_unslash( $_GET['node'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- display only, checked against the pattern below.
		$select = isset( $_GET['select'] ) ? (string) wp_unslash( $_GET['select'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- display only, checked against the pattern below.
		$notice = get_transient( 'workflow_captain_notice_' . get_current_user_id() );
		$select = 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $select ) ? $select : '';
		if ( ! is_array( $notice ) && '' !== $select ) {
			// "Show in editor" opened anew (new tab, reload): the notice is gone, so check the draft again (recheck P5 N1).
			$notice = self::draft_check( $wf, $this->plugin->engine()->actions() );
		}
		$config = array(
			'actions'    => $actions,
			'events'     => array_values( array_unique( $events ) ),
			'fields'     => array() !== $fields ? $fields : new \stdClass(),
			'coreMails'  => is_array( $mails ) && is_array( $mails['events'] ?? null ) ? DataTexts::core_mails( $mails['events'] ) : new \stdClass(),
			'path'       => $path,
			'errorNode'  => is_array( $dry ) && is_array( $dry['result'] ?? null ) ? $dry['result']['error_node'] : null,
			'sources'    => $this->sources(),
			'timezone'   => \WorkflowCaptain\Settings::timezone(),
			'locale'     => str_replace( '_', '-', get_user_locale() ),
			'focusNode'  => 1 === preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $node ) ? $node : null,
			// Text per action node whose action is not available, from workflow_captain_action_unavailable_text_v1.
			'noAction'   => self::unavailable_actions( null === $wf ? null : array( 'draft' => $state['graph'] ) + $wf, array_column( $actions, 'key' ) ),
			// The field holds a flow that is not saved (test run, rejected save): warn before leaving (WF-AUD-O-02, -03).
			'unsaved'    => $state['unsaved'],

			// Limits of conditions, so the form offers "+ Gruppe" only as deep as the engine allows (condition:too_deep).
			'conditions' => array(
		'maxDepth' => \WorkflowCaptain\Engine\Conditions::MAX_DEPTH,
		'maxRules' => \WorkflowCaptain\Engine\Conditions::MAX_RULES,
		),
			// Codes of the last check per node, for the warning sign on the node (shown until the first change).
			'violations' => self::node_violations( $notice ),
			// Node to select after "Show in editor" in the notice of the last check.
			'selectNode' => '' !== $select ? $select : null,
			// Last fired time of this workflow's schedule (option of the worker), for "Zuletzt ausgelöst" in the form.
			'lastFired'  => self::last_fired( (array) get_option( 'workflow_captain_schedule_fired', array() ), absint( wp_unslash( $_GET['edit'] ) ) ), // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			'i18n'       => self::builder_i18n( is_array( $notice ) ? (array) ( $notice['errors'] ?? array() ) : array() ),
		);
		wp_add_inline_script( 'workflow-captain-builder', 'window.workflowCaptainBuilder = ' . wp_json_encode( $config ) . ';', 'before' );
	}

	/**
	 * Translated texts of the builder that are new with origin, schedule preview, field list and the jump from a run.
	 * The older texts keep their German fallbacks in builder.js.
	 *
	 * @return array<string,string>
	 */
	private static function builder_i18n( array $violation_codes = array() ): array {
		$texts = array();
		// Sentences for the codes of the last check, keyed "violation:<code>" (final review P5-2).
		foreach ( ViolationTexts::for_codes( $violation_codes ) as $code => $text ) {
			$texts[ 'violation:' . $code ] = $text;
		}
		return $texts + array(
			'trigger'            => __( 'Trigger', 'workflow-captain' ),
			'action'             => __( 'Action', 'workflow-captain' ),
			'condition'          => __( 'If/else', 'workflow-captain' ),
			'delay'              => __( 'Delay', 'workflow-captain' ),
			'end'                => __( 'End', 'workflow-captain' ),
			'origin'             => __( 'Origin', 'workflow-captain' ),
			'contract'           => __( 'Contract', 'workflow-captain' ),
			'nodeId'             => __( 'ID', 'workflow-captain' ),
			'fromRun'            => __( 'from the run', 'workflow-captain' ),
			'focusShown'         => __( 'Node from the run highlighted:', 'workflow-captain' ),
			'focusMissing'       => __( 'The node from the run no longer exists in the draft:', 'workflow-captain' ),
			'focusNote'          => __( 'This node is the step from the run. The run used the published version; the draft may differ.', 'workflow-captain' ),
			'daily'              => __( 'daily', 'workflow-captain' ),
			'weekly'             => __( 'weekly', 'workflow-captain' ),
			'monthly'            => __( 'monthly', 'workflow-captain' ),
			'weekday1'           => __( 'Monday', 'workflow-captain' ),
			'weekday2'           => __( 'Tuesday', 'workflow-captain' ),
			'weekday3'           => __( 'Wednesday', 'workflow-captain' ),
			'weekday4'           => __( 'Thursday', 'workflow-captain' ),
			'weekday5'           => __( 'Friday', 'workflow-captain' ),
			'weekday6'           => __( 'Saturday', 'workflow-captain' ),
			'weekday7'           => __( 'Sunday', 'workflow-captain' ),
			'dayShort'           => _x( 'on day', 'monthly schedule: on day N', 'workflow-captain' ),
			'serialSubject'      => __( 'one at a time per object', 'workflow-captain' ),
			'serialActor'        => __( 'one at a time per user', 'workflow-captain' ),
			'ruleGroups'         => __( 'Rule groups', 'workflow-captain' ),
			'opExists'           => __( 'exists', 'workflow-captain' ),
			'opMissing'          => __( 'is missing', 'workflow-captain' ),
			'nextDue'            => __( 'Next date:', 'workflow-captain' ),
			'nextDues'           => __( 'Next dates (time zone of Workflow Captain):', 'workflow-captain' ),
			'nextNone'           => __( 'No dates: the schedule is incomplete.', 'workflow-captain' ),
			'schedule'           => __( 'Schedule (time zone of Workflow Captain)', 'workflow-captain' ),
			'field'              => __( 'Field', 'workflow-captain' ),
			'fieldCustom'        => __( 'Field (custom path, e.g. data.field)', 'workflow-captain' ),
			'fieldOther'         => __( 'Other field …', 'workflow-captain' ),
			'fieldsEnvelope'     => __( 'Event', 'workflow-captain' ),
			'fieldsData'         => __( 'Event data', 'workflow-captain' ),
			'notInCatalog'       => __( '(not in catalog)', 'workflow-captain' ),
			'example'            => __( 'Example:', 'workflow-captain' ),
			'thenOpen'           => __( 'The Then output is not connected. Connect it or close it with “End”.', 'workflow-captain' ),
			'elseOpen'           => __( 'The Else output is not connected. Connect it or close it with “End”.', 'workflow-captain' ),
			'paletteHint'        => __( 'Click building blocks or drag them onto the flow. Keyboard: Enter inserts the block below the selected node, the arrow keys move it.', 'workflow-captain' ),
			'warning'            => __( 'Warning', 'workflow-captain' ),
			'problemProvider'    => __( 'Provider not available: no registered adapter delivers this event.', 'workflow-captain' ),
			'problemAction'      => __( 'Action not available: the provider is missing or not active.', 'workflow-captain' ),
			'problemGroup'       => __( 'A group is empty or has no operator.', 'workflow-captain' ),
			'problemDeep'        => __( 'Groups are nested too deeply: a group must not contain another group.', 'workflow-captain' ),
			/* translators: %d: maximum number of rules */
			'problemRules'       => __( 'Too many rules (at most %d).', 'workflow-captain' ),
			'problemField'       => __( 'A rule has no valid field.', 'workflow-captain' ),
			'problemOperator'    => __( 'A rule has no valid operator.', 'workflow-captain' ),
			'problemList'        => __( 'For “in list”, enter values separated by commas.', 'workflow-captain' ),
			'problemNumber'      => __( 'Enter a number for >, ≥, < and ≤.', 'workflow-captain' ),
			'problemScalar'      => __( 'A rule needs a single value.', 'workflow-captain' ),
			'problemDelay'       => __( 'Enter a duration from 1 to 1000 and a unit.', 'workflow-captain' ),
			'problemOut'         => __( 'The output is not connected. Connect it or close it with “End”.', 'workflow-captain' ),
			'problemOutMany'     => __( 'More than one output.', 'workflow-captain' ),
			'problemEnd'         => __( 'An end has no output.', 'workflow-captain' ),
			'problemUnreachable' => __( 'Not connected to the trigger.', 'workflow-captain' ),
			'problemServer'      => __( 'Reported at the last check:', 'workflow-captain' ),
			'fieldError'         => __( 'Error from the last check:', 'workflow-captain' ),
			/* translators: %s: stored value that is not one of the options */
			'invalidOption'      => __( '— (invalid: %s)', 'workflow-captain' ),
			'hintOrderPaid'      => __( '“Order paid” fires only when a payment provider reports the payment. Bank transfer, check and cash on delivery never fire it, not even when the order is set to “Processing” by hand. For these payment methods use the trigger woocommerce.order.status_changed with the condition data.to_status = processing (it also fires for online payments, so use only one of the two).', 'workflow-captain' ),
			'combineAnd'         => __( 'all rules (AND)', 'workflow-captain' ),
			'combineOr'          => __( 'any rule (OR)', 'workflow-captain' ),
			'combineGroup'       => __( 'Combination within the group', 'workflow-captain' ),
			'group'              => __( 'Group', 'workflow-captain' ),
			'addGroup'           => __( 'Group', 'workflow-captain' ),
			'addRuleGroup'       => __( 'Rule in group', 'workflow-captain' ),
			'removeGroup'        => __( 'Remove group', 'workflow-captain' ),
			'groupHint'          => __( 'A group combines rules with its own operator, e.g. “A and (B or C)”. A group cannot contain another group.', 'workflow-captain' ),
			/* translators: %d: maximum number of rules */
			'rulesFull'          => __( 'At most %d rules per condition, including groups.', 'workflow-captain' ),
			'lastFired'          => __( 'Last triggered:', 'workflow-captain' ),
			'lastFiredNever'     => __( 'Last triggered: never.', 'workflow-captain' ),
			'runsOfWorkflow'     => __( 'Runs of this workflow', 'workflow-captain' ),
			'invalidJson'        => __( 'Invalid JSON.', 'workflow-captain' ),
			// Editor findings of 01.12.2026 (WF-AUD-O-03, -07, -13, -15).
			'unsaved'            => __( 'There are unsaved changes. Leave the page anyway?', 'workflow-captain' ),
			'invalidJsonField'   => __( 'The field “Flow (JSON)” does not contain valid JSON. Correct it there; the builder shows the flow again after that.', 'workflow-captain' ),
			'jsonApplied'        => __( 'The flow from the field “Flow (JSON)” was taken over.', 'workflow-captain' ),
			/* translators: 1: horizontal position in px, 2: vertical position in px */
			'moved'              => __( 'Position: x %1$d, y %2$d.', 'workflow-captain' ),
			/* translators: %s: name of the deleted node */
			'removed'            => __( 'Node deleted: %s. Undo (Ctrl+Z) restores it.', 'workflow-captain' ),
			'undone'             => __( 'Undone.', 'workflow-captain' ),
			'redone'             => __( 'Redone.', 'workflow-captain' ),
			'minutes'            => __( 'min', 'workflow-captain' ),
			'hours'              => __( 'h', 'workflow-captain' ),
			'days'               => __( 'day(s)', 'workflow-captain' ),
			'weeks'              => __( 'week(s)', 'workflow-captain' ),
			'oneTrigger'         => __( 'A workflow has exactly one trigger.', 'workflow-captain' ),
			'added'              => __( 'Node added:', 'workflow-captain' ),
			'palette'            => __( 'Building blocks', 'workflow-captain' ),
			'undo'               => __( 'Undo', 'workflow-captain' ),
			'redo'               => __( 'Redo', 'workflow-captain' ),
			'arrange'            => __( 'Arrange', 'workflow-captain' ),
			'zoomOut'            => __( 'Zoom out', 'workflow-captain' ),
			'zoomIn'             => __( 'Zoom in', 'workflow-captain' ),
			'zoomReset'          => __( 'Reset zoom', 'workflow-captain' ),
			'nodeKeys'           => __( 'Enter: edit. Arrow keys: move (with Shift by 50 px). C, then Enter on another node: connect; Escape cancels. Delete: remove.', 'workflow-captain' ),
			'readerKeys'         => __( 'Screen readers: these keys work in focus mode (NVDA: NVDA+Space). VoiceOver: turn Quick Nav off (Left Arrow and Right Arrow together).', 'workflow-captain' ),
			'canvas'             => __( 'Flow', 'workflow-captain' ),
			'then'               => __( 'Then', 'workflow-captain' ),
			'else'               => __( 'Else', 'workflow-captain' ),
			'connected'          => __( 'Connected.', 'workflow-captain' ),
			'connectHint'        => __( 'Choose a target. Escape cancels.', 'workflow-captain' ),
			/* translators: %s: name of the node the connection starts from */
			'connectFrom'        => __( 'Connecting from “%s”: choose the target node.', 'workflow-captain' ),
			'connectSource'      => __( 'start of the connection', 'workflow-captain' ),
			'connectCancel'      => __( 'Cancel connecting', 'workflow-captain' ),
			'connectCancelled'   => __( 'Connecting cancelled.', 'workflow-captain' ),
			'insertToken'        => __( 'Insert placeholder …', 'workflow-captain' ),
			'combine'            => __( 'Combination', 'workflow-captain' ),
			'operator'           => __( 'Operator', 'workflow-captain' ),
			'value'              => __( 'Value', 'workflow-captain' ),
			'removeRule'         => __( 'Remove rule', 'workflow-captain' ),
			'addRule'            => __( 'Rule', 'workflow-captain' ),
			'coreMailsNone'      => __( 'The core plugin sends no email of its own for this event.', 'workflow-captain' ),
			'coreMailsIntro'     => __( 'For this event the core plugin already sends:', 'workflow-captain' ),
			'coreMailsDuplicate' => __( 'Possibly a duplicate: these recipients already get an email from the core plugin for the same occasion.', 'workflow-captain' ),
			'coreMailsAdvice'    => __( 'Do not send the same information a second time. Workflow Captain does not turn off any email of the core plugins.', 'workflow-captain' ),
			'frequency'          => __( 'Repeat', 'workflow-captain' ),
			'time'               => __( 'Time', 'workflow-captain' ),
			'weekday'            => __( 'Weekday', 'workflow-captain' ),
			'day'                => __( 'Day of the month (1 to 28)', 'workflow-captain' ),
			'scheduleHint'       => __( 'A missed date is made up for at most once. In the daylight saving gap the time moves later.', 'workflow-captain' ),
			'serialize'          => __( 'Runs one after another', 'workflow-captain' ),
			'serializeHint'      => __( 'For the same key a new run waits until the older one has finished. Across different objects or users there is no order.', 'workflow-captain' ),
			'selectHint'         => __( 'Select a node to edit it. Keyboard: arrows move, C connects, Del deletes.', 'workflow-captain' ),
			'event'              => __( 'Event', 'workflow-captain' ),
			'rules'              => __( 'Rules (JSON, with groups)', 'workflow-captain' ),
			'missing'            => __( 'If a field is missing', 'workflow-captain' ),
			'connectThen'        => __( 'Connect “then” …', 'workflow-captain' ),
			'connectElse'        => __( 'Connect “else” …', 'workflow-captain' ),
			'amount'             => __( 'Duration', 'workflow-captain' ),
			'unit'               => __( 'Unit', 'workflow-captain' ),
			'connect'            => __( 'Connect to …', 'workflow-captain' ),
			'delete'             => __( 'Delete', 'workflow-captain' ),
			'linear'             => __( 'Steps in order', 'workflow-captain' ),
			'unconnected'        => __( 'Not connected', 'workflow-captain' ),
			'opIn'               => __( 'in list', 'workflow-captain' ),
			'opNotIn'            => __( 'not in list', 'workflow-captain' ),
			'opContains'         => __( 'contains', 'workflow-captain' ),
			'serialNone'         => __( 'no (runs may run at the same time)', 'workflow-captain' ),
			'missingFalse'       => __( 'counts as not met', 'workflow-captain' ),
			'missingStop'        => __( 'end the run', 'workflow-captain' ),
			'missingError'       => __( 'error', 'workflow-captain' ),
			'unitMinutes'        => __( 'Minutes', 'workflow-captain' ),
			'unitHours'          => __( 'Hours', 'workflow-captain' ),
			'unitDays'           => __( 'Days (calendar days)', 'workflow-captain' ),
			'unitWeeks'          => __( 'Weeks', 'workflow-captain' ),
		);
	}

	/**
	 * What the editor shows (WF-AUD-O-01, -02): the text of the field "Flow (JSON)", the graph for the head and the
	 * builder's data, the name, where it comes from and whether it differs from the saved draft. A save rejected as not
	 * JSON brings back its text and name; a test run its flow and name. Both only for the workflow they came from.
	 *
	 * @param array<string,mixed>|null $wf       The workflow, or null for a new one.
	 * @param mixed                    $dry      Transient of the last test run (only after a test run) or false.
	 * @param mixed                    $rejected Transient of a save rejected as not JSON (only after it) or false.
	 * @param array<string,mixed>      $fallback Flow of a new workflow.
	 * @return array{text:string,graph:array,name:string,source:string,unsaved:bool}
	 */
	public static function editor_state( ?array $wf, $dry, $rejected, array $fallback ): array {
		$id    = (int) ( $wf['id'] ?? 0 );
		$draft = is_array( $wf['draft'] ?? null ) ? $wf['draft'] : $fallback;
		$name  = (string) ( $wf['name'] ?? '' );
		$mine  = static fn( $t ): bool => is_array( $t ) && (int) ( $t['workflow'] ?? $id ) === $id;
		$text  = static fn( array $g ): string => (string) wp_json_encode( $g, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		if ( $mine( $rejected ) && is_string( $rejected['raw'] ?? null ) ) {
			return array(
				'text'    => $rejected['raw'],
				'graph'   => $draft,
				'name'    => is_string( $rejected['name'] ?? null ) ? $rejected['name'] : $name,
				'source'  => 'rejected',
				'unsaved' => true,
			);
		}
		if ( $mine( $dry ) && ( is_array( $dry['graph'] ?? null ) || is_string( $dry['raw'] ?? null ) ) ) {
			$tested = is_array( $dry['graph'] ?? null ) ? $dry['graph'] : null;
			$named  = is_string( $dry['name'] ?? null ) ? $dry['name'] : $name;
			return array(
				'text'    => null === $tested ? (string) $dry['raw'] : $text( $tested ),
				'graph'   => $tested ?? $draft,
				'name'    => $named,
				'source'  => 'dryrun',
				'unsaved' => null === $tested || $tested != $draft || $named !== $name, // phpcs:ignore Universal.Operators.StrictComparisons.LooseNotEqual -- the same flow regardless of key order.
			);
		}
		return array(
			'text'    => $text( $draft ),
			'graph'   => $draft,
			'name'    => $name,
			'source'  => 'draft',
			'unsaved' => false,
		);
	}

	/**
	 * State of the editor for this request: editor_state() with the transients the address asks for, plus the test run
	 * under "dry".
	 *
	 * @param array<string,mixed>|null $wf The workflow, or null for a new one.
	 */
	private function editor_view( ?array $wf ): array {
		$user     = get_current_user_id();
		$dry      = isset( $_GET['dryrun'] ) ? get_transient( 'workflow_captain_dryrun_' . $user ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		$rejected = isset( $_GET['rejected'] ) ? get_transient( 'workflow_captain_rejected_' . $user ) : false; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		return self::editor_state( $wf, $dry, $rejected, self::default_graph( $this->available_events() ) ) + array( 'dry' => $dry );
	}

	/**
	 * Codes of a check of the draft, in the form of the notice, for "Show in editor" when the notice is gone (recheck P5
	 * N1); null without a workflow.
	 */
	public static function draft_check( ?array $workflow, \WorkflowCaptain\Engine\ActionRegistry $actions ): ?array {
		return null === $workflow ? null : array(
			'do'     => 'save',
			'errors' => array_slice( Graph::violations( $workflow['draft'], $actions ), 0, 30 ),
		);
	}

	/**
	 * Node codes of the last save or publish check ("node:<id>:<code>"), grouped by node ID; an empty object when none.
	 *
	 * @param mixed $notice The notice transient (array with "errors") or false.
	 * @return array<string,string[]>|\stdClass
	 */
	public static function node_violations( $notice ) {
		$out = array();
		foreach ( (array) ( is_array( $notice ) ? ( $notice['errors'] ?? array() ) : array() ) as $code ) {
			if ( is_string( $code ) && 1 === preg_match( '/^node:([A-Za-z0-9_-]{1,64}):(.+)$/', $code, $m ) ) {
				$out[ $m[1] ][] = $m[2];
			}
		}
		return array() === $out ? new \stdClass() : $out;
	}

	/**
	 * Text for each action node of the draft whose action is not registered, for the editor (contract 0.5.0): node ID
	 * => {action, text}. The editor uses the text only while the node keeps that action; an empty object when none.
	 *
	 * @param array<string,mixed>|null $workflow  The workflow (draft graph), or null.
	 * @param string[]                 $available Keys of the registered actions.
	 * @return array<string,array{action:string,text:string}>|\stdClass
	 */
	public static function unavailable_actions( ?array $workflow, array $available ) {
		$out   = array();
		$graph = is_array( $workflow['draft'] ?? null ) ? $workflow['draft'] : array();
		foreach ( (array) ( $graph['nodes'] ?? array() ) as $n ) {
			if ( ! is_array( $n ) || 'action' !== ( $n['type'] ?? '' ) || ! is_string( $n['id'] ?? null ) || 1 !== preg_match( '/^[A-Za-z0-9_-]{1,64}$/', $n['id'] ) ) {
				continue;
			}
			$type = is_string( $n['action'] ?? null ) ? $n['action'] : '';
			if ( in_array( $type, $available, true ) ) {
				continue;
			}
			$out[ $n['id'] ] = array(
				'action' => $type,
				'text'   => ViolationTexts::action_unavailable(
					$type,
					array(
						'where'       => 'editor',
						'workflow_id' => (int) ( $workflow['id'] ?? 0 ),
						'node_id'     => $n['id'],
					)
				),
			);
		}
		return array() === $out ? new \stdClass() : $out;
	}

	/** Readable sentence for a code that blocks saving, importing or publishing (final review P5-2); null when unknown. */
	public static function violation_text( string $code ): ?string {
		return ViolationTexts::text( $code );
	}

	/**
	 * Notice after save, import or publish with findings: one line per code with the node, the sentence, the code (for
	 * support) and a link that selects the node in the editor (final review P5-2). A code without a sentence is shown
	 * as code only.
	 *
	 * @param array<int,mixed> $codes
	 * @param array|null       $graph Draft of the workflow, for the kind of each node.
	 */
	public static function violation_notice( array $codes, ?array $graph, int $workflow_id, string $do ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.doFound -- public parameter name kept; renaming it would break callers using named arguments.
		$heads = array(
			'save'   => __( 'Saved as draft. It cannot be published until these points are fixed:', 'workflow-captain' ),
			// A save or publish rejected as not JSON saved nothing (WF-AUD-O-01).
			'json'   => __( 'Not saved: the flow is not valid JSON. Your text is still in the field “Flow (JSON)”; correct it there and save again.', 'workflow-captain' ),
			'import' => $workflow_id > 0 ? __( 'Imported as draft. It cannot be published until these points are fixed:', 'workflow-captain' ) : __( 'The file could not be imported:', 'workflow-captain' ),
		);
		$kinds = array(
			'trigger'   => __( 'Trigger', 'workflow-captain' ),
			'action'    => __( 'Action', 'workflow-captain' ),
			'condition' => __( 'If/else', 'workflow-captain' ),
			'delay'     => __( 'Delay', 'workflow-captain' ),
			'end'       => __( 'End', 'workflow-captain' ),
		);
		// Named by its first line and focused after the reload (data-wfc-focus, builder.js or settings.js), so screen
		// readers say what happened instead of starting at the top of the page (screen reader protocol F1).
		$out = '<div id="wfc-check-notice" class="notice notice-warning" role="region" aria-labelledby="wfc-check-notice-title" tabindex="-1" data-wfc-focus><p id="wfc-check-notice-title">' . esc_html( $heads[ in_array( 'graph:not_json', $codes, true ) && 'import' !== $do ? 'json' : $do ] ?? __( 'The workflow cannot be published like this:', 'workflow-captain' ) ) . '</p><ul style="list-style:disc;margin-left:2em">';
		foreach ( $codes as $code ) {
			$code = (string) $code;
			$text = ViolationTexts::text( $code );
			$node = ViolationTexts::node( $code );
			$line = '';
			if ( null !== $node ) {
				$n    = null === $graph ? null : Graph::node( $graph, $node );
				$kind = is_array( $n ) ? ( $kinds[ $n['type'] ?? '' ] ?? '' ) : '';
				$what = is_array( $n ) ? (string) ( $n['action'] ?? ( $n['event'] ?? '' ) ) : '';
				$name = '' === $kind ? $node : $kind . ( '' === $what ? '' : ' ' . $what );
				/* translators: 1: node ID, 2: kind of node, e.g. "Action notify.admin" */
				$line .= '<strong>' . esc_html( is_array( $n ) ? sprintf( __( 'Node “%1$s” (%2$s):', 'workflow-captain' ), $node, $name ) : sprintf( /* translators: %s: node ID */ __( 'Node “%s”:', 'workflow-captain' ), $node ) ) . '</strong> ';
				if ( 'unknown_action' === ViolationTexts::rule( $code ) ) {
					// An add-on may say what the action needs (contract 0.5.0).
					$text = ViolationTexts::action_unavailable(
						is_array( $n ) ? (string) ( $n['action'] ?? '' ) : '',
						array(
							'where'       => 'notice',
							'workflow_id' => $workflow_id,
							'node_id'     => $node,
						)
					);
				}
			}
			$line .= null === $text ? '<code>' . esc_html( $code ) . '</code>' : esc_html( $text ) . ' <code>' . esc_html( ViolationTexts::rule( $code ) ) . '</code>';
			if ( null !== $node && $workflow_id > 0 && is_array( $graph ) && null !== Graph::node( $graph, $node ) ) {
				// data-wfc-select: builder.js selects the node without a reload, so the codes stay marked (recheck P5 N1).
				$line .= ' <a data-wfc-select="' . esc_attr( $node ) . '" href="' . esc_url(
					self::url(
						self::SLUG_WORKFLOWS,
						array(
							'edit'   => $workflow_id,
							'select' => $node,
						)
					)
				) . '">' . esc_html__( 'Show in editor', 'workflow-captain' ) . '<span class="screen-reader-text"> (' . esc_html( sprintf( /* translators: %s: node ID */ __( 'node %s', 'workflow-captain' ), $node ) ) . ')</span></a>';
			}
			$out .= '<li>' . $line . '</li>';
		}
		return $out . '</ul></div>';
	}

	/**
	 * Notice after a save, import or publish without findings. Focused after the reload like the messages of the
	 * settings page (data-wfc-focus, screen reader protocol F1).
	 */
	public static function result_notice( string $do ): string { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.doFound -- public parameter name kept; renaming it would break callers using named arguments.
		$texts = array(
			'publish' => __( 'Published. New runs use this version; running ones keep theirs.', 'workflow-captain' ),
			'import'  => __( 'Imported as draft.', 'workflow-captain' ),
		);
		return '<div id="wfc-check-notice" class="notice notice-success" tabindex="-1" data-wfc-focus><p>' . esc_html( $texts[ $do ] ?? __( 'Saved.', 'workflow-captain' ) ) . '</p></div>';
	}

	/** @return string[] Event types of the registered adapters. */
	private function available_events(): array {
		$events = array();
		foreach ( $this->plugin->adapters()->products() as $product ) {
			$events = array_merge( $events, (array) $this->plugin->adapters()->get( $product )?->types() );
		}
		return array_values( array_unique( $events ) );
	}

	/**
	 * Example flow of a new workflow (final review P2-3): trigger → message to the site operator → end, on a trigger a
	 * registered adapter delivers (WooCommerce "order paid", else "user registered" of WordPress, else the first one),
	 * with English source texts in the language of the editor and the modifiers |money and |date.
	 *
	 * @param string[] $events Available event types.
	 */
	public static function default_graph( array $events ): array {
		if ( in_array( 'woocommerce.order.paid', $events, true ) || array() === $events ) {
			$event   = 'woocommerce.order.paid';
			$subject = __( 'Order {{subject.id}} paid', 'workflow-captain' );
			$message = __( 'Order {{subject.id}} of {{data.total_minor|money}} was paid on {{occurred_at|date}} via {{data.payment_method}}.', 'workflow-captain' );
		} elseif ( in_array( 'wordpress.user.registered', $events, true ) ) { // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- the product slug and event type id "wordpress", not the brand name.
			$event   = 'wordpress.user.registered'; // phpcs:ignore WordPress.WP.CapitalPDangit.MisspelledInText -- the product slug and event type id "wordpress", not the brand name.
			$subject = __( 'New user {{subject.id}}', 'workflow-captain' );
			$message = __( 'User {{subject.id}} registered on {{occurred_at|date}}.', 'workflow-captain' );
		} else {
			$event   = (string) reset( $events );
			$subject = __( 'Event {{type}}', 'workflow-captain' );
			$message = __( 'Event {{type}} for {{subject.id}} on {{occurred_at|date}}.', 'workflow-captain' );
		}
		return array(
			'nodes' => array(
				array(
					'id'    => 'start',
					'type'  => 'trigger',
					'event' => $event,
				),
				array(
					'id'     => 'mail',
					'type'   => 'action',
					'action' => 'notify.admin',
					'config' => array(
						'subject' => $subject,
						'message' => $message,
					),
				),
				array(
					'id'   => 'end',
					'type' => 'end',
				),
			),
			'edges' => array(
				array(
					'from' => 'start',
					'to'   => 'mail',
				),
				array(
					'from' => 'mail',
					'to'   => 'end',
				),
			),
		);
	}

	/**
	 * Last fired time of a workflow's schedule for the builder: milliseconds (JavaScript time) and the link to its runs,
	 * or null when it never fired.
	 *
	 * @param array<int,int> $fired workflow ID => UTC timestamp.
	 * @return array{at:int,runs:string}|null
	 */
	public static function last_fired( array $fired, int $workflow_id ): ?array {
		if ( $workflow_id < 1 || empty( $fired[ $workflow_id ] ) ) {
			return null;
		}
		return array(
			'at'   => (int) $fired[ $workflow_id ] * 1000,
			'runs' => self::url( self::SLUG_RUNS, array( 'workflow' => $workflow_id ) ),
		);
	}

	public static function url( string $page, array $args = array() ): string {
		return add_query_arg( array( 'page' => $page ) + $args, admin_url( 'admin.php' ) );
	}

	// ----- Handlers -------------------------------------------------------------------------------------------

	public function handle_workflow(): void {
		$id = isset( $_POST['workflow'] ) ? absint( wp_unslash( $_POST['workflow'] ) ) : 0;
		check_admin_referer( 'workflow_captain_workflow_' . $id );
		$do        = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$workflows = $this->plugin->workflows();
		$errors    = array();
		if ( 'dryrun' === $do ) {
			if ( ! current_user_can( 'edit_workflows' ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
			}
			$raw    = isset( $_POST['graph'] ) ? (string) wp_unslash( $_POST['graph'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, validated by the engine; kept as text only for the editor field.
			$graph  = json_decode( $raw, true );
			$sample = json_decode( isset( $_POST['sample'] ) ? (string) wp_unslash( $_POST['sample'] ) : '', true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, only read.
			$result = \WorkflowCaptain\Engine\DryRun::run( is_array( $graph ) ? $graph : array(), is_array( $sample ) ? $sample : array(), $this->plugin->engine()->actions() );
			// The editor shows the tested flow and name afterwards, not the saved draft (WF-AUD-O-02).
			set_transient(
				'workflow_captain_dryrun_' . get_current_user_id(),
				array(
					'result'   => $result,
					'graph'    => $graph,
					'sample'   => $sample,
					'workflow' => $id,
					'name'     => isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '',
					'raw'      => is_array( $graph ) ? null : $raw,
				),
				300
			);
			wp_safe_redirect(
				self::url(
					self::SLUG_WORKFLOWS,
					array(
						'edit'   => $id > 0 ? $id : 'new',
						'dryrun' => 1,
					)
				)
			);
			exit;
		}
		if ( 'save' === $do || 'publish' === $do ) {
			if ( ! current_user_can( 'edit_workflows' ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
			}
			$name  = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : '';
			$raw   = isset( $_POST['graph'] ) ? (string) wp_unslash( $_POST['graph'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON, decoded and validated below.
			$graph = json_decode( $raw, true );
			if ( ! is_array( $graph ) ) {
				// Invalid JSON never replaces the saved draft (WF-AUD-O-01): nothing is saved, the editor gets the text and
				// the name back and marks the field.
				set_transient(
					'workflow_captain_rejected_' . get_current_user_id(),
					array(
						'workflow' => $id,
						'name'     => $name,
						'raw'      => $raw,
					),
					300
				);
				set_transient(
					'workflow_captain_notice_' . get_current_user_id(),
					array(
						'do'     => $do,
						'errors' => array( 'graph:not_json' ),
					),
					60
				);
				wp_safe_redirect(
					self::url(
						self::SLUG_WORKFLOWS,
						array(
							'edit'     => $id > 0 ? $id : 'new',
							'rejected' => 1,
						)
					)
				);
				exit;
			}
			list( $id, $violations ) = $workflows->save( $id > 0 ? $id : null, $name, $graph );
			$errors                  = array_merge( $errors, $violations );
			if ( 'publish' === $do && array() === $errors ) {
				if ( ! current_user_can( 'activate_workflows' ) ) {
					wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
				}
				$errors = $workflows->publish( $id, get_current_user_id() );
			}
		} elseif ( in_array( $do, array( 'duplicate', 'archive', 'restore' ), true ) ) {
			if ( ! current_user_can( 'edit_workflows' ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
			}
			if ( 'duplicate' === $do ) {
				$id = $workflows->duplicate( $id );
			} elseif ( 'archive' === $do ) {
				$workflows->archive( $id );
			} else {
				$workflows->restore( $id );
			}
		} elseif ( in_array( $do, array( 'pause', 'resume' ), true ) ) {
			if ( ! current_user_can( 'activate_workflows' ) ) {
				wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
			}
			'pause' === $do ? $workflows->pause( $id ) : $workflows->resume( $id );
		}
		if ( array() === $errors && in_array( $do, array( 'publish', 'archive', 'restore', 'pause', 'resume' ), true ) ) {
			\WorkflowCaptain\Audit::record( 'workflow_' . $do, array( 'workflow' => $id ) );
		}
		set_transient(
			'workflow_captain_notice_' . get_current_user_id(),
			array(
				'do'     => $do,
				'errors' => array_slice( $errors, 0, 30 ),
			),
			60
		);
		wp_safe_redirect( self::url( self::SLUG_WORKFLOWS, array( 'edit' => $id ) ) );
		exit;
	}

	public function handle_export(): void {
		$id = isset( $_GET['workflow'] ) ? absint( wp_unslash( $_GET['workflow'] ) ) : 0;
		check_admin_referer( 'workflow_captain_export_' . $id );
		if ( ! current_user_can( 'edit_workflows' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
		}
		$wf = $this->plugin->engine()->store()->get_workflow( $id );
		if ( null === $wf ) {
			wp_die( esc_html__( 'Workflow not found.', 'workflow-captain' ), 404 );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="workflow-' . $id . '.json"' );
		echo wp_json_encode( \WorkflowCaptain\Engine\Transfer::export( $wf, WORKFLOW_CAPTAIN_VERSION ), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}

	/** "Lauf exportieren": JSON for support, redacted by EnvelopeView::run_export() (docs/UI-ENTWUERFE.md, section 5). */
	public function handle_run_export(): void {
		$id = isset( $_GET['run'] ) ? absint( wp_unslash( $_GET['run'] ) ) : 0;
		check_admin_referer( 'workflow_captain_run_export_' . $id );
		if ( ! current_user_can( 'view_workflow_logs' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
		}
		$store = $this->plugin->engine()->store();
		$run   = $store->get_run( $id );
		if ( null === $run ) {
			wp_die( esc_html__( 'Run not found.', 'workflow-captain' ), 404 );
		}
		$wf      = $store->get_workflow( $run['workflow_id'] );
		$version = $run['version_id'] > 0 ? $store->get_version( $run['version_id'] ) : null;
		$export  = \WorkflowCaptain\Privacy\EnvelopeView::run_export(
			$run,
			self::timeline( $store->steps_for_run( $id ) ),
			null === $wf ? null : (string) $wf['name'],
			null === $version ? null : (int) $version['version'],
			\WorkflowCaptain\Privacy\EnvelopeView::allowed_fields( $this->plugin->connectors()->builder_fields( false ) ),
			WORKFLOW_CAPTAIN_VERSION,
			gmdate( 'Y-m-d\TH:i:s\Z' )
		);
		\WorkflowCaptain\Audit::record( 'run_export', array( 'run' => $id ) );
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="workflow-captain-run-' . $id . '.json"' );
		echo wp_json_encode( $export, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}

	public function handle_import(): void {
		check_admin_referer( 'workflow_captain_import' );
		if ( ! current_user_can( 'edit_workflows' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
		}
		$json = '';
		if ( ! empty( $_FILES['file']['tmp_name'] ) && is_uploaded_file( $_FILES['file']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- read only, size-limited, decoded and validated.
			$json = (string) file_get_contents( $_FILES['file']['tmp_name'], false, null, 0, \WorkflowCaptain\Engine\Transfer::MAX_BYTES + 1 ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- PHP's temp file of this upload (is_uploaded_file above), a local file, not a URL.
		}
		$result = \WorkflowCaptain\Engine\Transfer::import( $json, $this->plugin->workflows() );
		set_transient(
			'workflow_captain_notice_' . get_current_user_id(),
			array(
				'do'     => 'import',
				'errors' => array_slice( $result['violations'], 0, 30 ),
			),
			60
		);
		wp_safe_redirect( self::url( self::SLUG_WORKFLOWS, $result['ok'] ? array( 'edit' => $result['id'] ) : array() ) );
		exit;
	}

	public function handle_run(): void {
		if ( ! current_user_can( 'retry_workflow_runs' ) ) {
			wp_die( esc_html__( 'You do not have permission to do this.', 'workflow-captain' ), 403 );
		}
		$run = isset( $_POST['run'] ) ? absint( wp_unslash( $_POST['run'] ) ) : 0;
		check_admin_referer( 'workflow_captain_run_' . $run );
		$do        = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$workflows = $this->plugin->workflows();
		$ok        = false;
		if ( 'cancel' === $do ) {
			$ok = $workflows->cancel_run( $run );
		} elseif ( 'continue' === $do ) {
			$step = isset( $_POST['step'] ) ? absint( wp_unslash( $_POST['step'] ) ) : 0;
			$ok   = $workflows->continue_step( $step, ! empty( $_POST['confirm'] ) );
		}
		if ( $ok ) {
			\WorkflowCaptain\Audit::record( 'run_' . $do, array( 'run' => $run ) );
		}
		wp_safe_redirect(
			self::url(
				self::SLUG_RUNS,
				array(
					'run'  => $run,
					'done' => $ok ? '1' : '0',
				)
			)
		);
		exit;
	}

	// ----- Workflows ------------------------------------------------------------------------------------------

	public function render_workflows(): void {
		if ( ! current_user_can( 'edit_workflows' ) ) {
			return;
		}
		$store = $this->plugin->engine()->store();
		echo '<div class="wrap"><h1 class="wp-heading-inline">' . esc_html__( 'Workflows', 'workflow-captain' ) . '</h1> ';
		echo '<a class="page-title-action" href="' . esc_url( self::url( self::SLUG_WORKFLOWS, array( 'edit' => 'new' ) ) ) . '">' . esc_html__( 'New', 'workflow-captain' ) . '</a><hr class="wp-header-end">';

		$notice = get_transient( 'workflow_captain_notice_' . get_current_user_id() );
		if ( is_array( $notice ) ) {
			delete_transient( 'workflow_captain_notice_' . get_current_user_id() );
			if ( array() === $notice['errors'] ) {
				echo self::result_notice( (string) ( $notice['do'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- result_notice() escapes.
			} else {
				$current = isset( $_GET['edit'] ) ? absint( wp_unslash( $_GET['edit'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
				$wf_now  = $current > 0 ? $store->get_workflow( $current ) : null;
				echo self::violation_notice( (array) $notice['errors'], null === $wf_now ? null : $wf_now['draft'], $current, (string) ( $notice['do'] ?? '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- violation_notice() escapes.
			}
		}

		$edit = isset( $_GET['edit'] ) ? sanitize_key( wp_unslash( $_GET['edit'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
		if ( '' !== $edit ) {
			$this->render_editor( 'new' === $edit ? null : $store->get_workflow( absint( $edit ) ) );
			echo '</div>';
			return;
		}

		$pages = Pagination::state( $store->count_workflows(), self::PER_PAGE, Pagination::requested() );
		echo '<table class="widefat striped" tabindex="0"><caption class="screen-reader-text">' . esc_html__( 'Workflows, newest first', 'workflow-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'Name', 'workflow-captain' ) . '</th><th scope="col">' . esc_html__( 'State', 'workflow-captain' ) . '</th><th scope="col">' . esc_html__( 'Trigger', 'workflow-captain' ) . '</th><th scope="col">' . esc_html__( 'Version', 'workflow-captain' ) . '</th><th scope="col">' . esc_html( sprintf( /* translators: %s: time zone */ __( 'Last run (%s)', 'workflow-captain' ), Time::label() ) ) . '</th><th scope="col">' . esc_html( sprintf( /* translators: %d: number of days */ __( 'Errors (%d days)', 'workflow-captain' ), self::ERROR_DAYS ) ) . '</th></tr></thead><tbody>';
		$rows = $store->list_workflows( self::PER_PAGE, $pages['offset'] );
		if ( array() === $rows ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No workflows yet.', 'workflow-captain' ) . '</td></tr>';
		}
		$summary = $store->workflow_run_summary( array_column( $rows, 'id' ), self::error_since( time() ) );
		foreach ( $rows as $wf ) {
			$trigger = Graph::trigger( $wf['draft'] );
			$export  = wp_nonce_url(
				add_query_arg(
					array(
						'action'   => 'workflow_captain_export',
						'workflow' => $wf['id'],
					),
					admin_url( 'admin-post.php' )
				),
				'workflow_captain_export_' . $wf['id']
			);
			echo '<tr><td><a href="' . esc_url( self::url( self::SLUG_WORKFLOWS, array( 'edit' => $wf['id'] ) ) ) . '">' . esc_html( $wf['name'] ) . '</a> <span class="row-actions"><a href="' . esc_url( $export ) . '">' . esc_html__( 'Export', 'workflow-captain' ) . '</a></span></td><td>' . esc_html( self::status_label( $wf['status'] ) ) . '</td><td><code>' . esc_html( (string) ( $trigger['event'] ?? '–' ) ) . '</code></td><td>' . esc_html( null === ( $wf['published_version'] ?? null ) ? '–' : (string) $wf['published_version'] ) . '</td>' . self::summary_cells( (int) $wf['id'], $summary[ (int) $wf['id'] ] ?? null ) . '</tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- summary_cells() escapes.
		}
		echo '</tbody></table>';
		echo Pagination::render( $pages, array( 'page' => self::SLUG_WORKFLOWS ), __( 'Workflow list pages', 'workflow-captain' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Pagination::render().
		echo '<h2>' . esc_html__( 'Import workflow', 'workflow-captain' ) . '</h2><form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="workflow_captain_import">';
		wp_nonce_field( 'workflow_captain_import' );
		echo '<p><label for="wfc-import-file">' . esc_html__( 'Workflow file (JSON)', 'workflow-captain' ) . '</label> <input id="wfc-import-file" type="file" name="file" accept="application/json,.json"> <button class="button">' . esc_html__( 'Import as draft', 'workflow-captain' ) . '</button></p><p class="description">' . esc_html__( 'An import always becomes a draft. It is published only after review and a test run.', 'workflow-captain' ) . '</p></form></div>';
	}

	private function render_editor( ?array $wf ): void {
		$id    = $wf['id'] ?? 0;
		$state = $this->editor_view( $wf );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		echo '<input type="hidden" name="action" value="workflow_captain_workflow"><input type="hidden" name="workflow" value="' . (int) $id . '">';
		wp_nonce_field( 'workflow_captain_workflow_' . (int) $id );
		$this->render_editor_head( $wf, $state['graph'] );
		echo self::editor_fields( $state ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- editor_fields() escapes.
		$actions = array_map( static fn( $a ) => $a->key(), $this->plugin->engine()->actions()->all() );
		/* translators: %s: comma separated action keys */
		echo '<p class="description">' . esc_html( sprintf( __( 'Nodes: trigger, condition, action, delay, end. Available actions: %s. Placeholders in texts: {{type}}, {{occurred_at}}, {{subject.id}}, {{data.field}}. Modifiers write a value in the language of the message: {{occurred_at|date}} (or |day) for the time, {{data.total_minor|money}} for an amount (currency from data.currency, or |money:EUR), {{data.count|number}} for a number. Without a modifier the raw value is written: amounts in the smallest currency unit (15000 for 150.00), times in UTC.', 'workflow-captain' ), implode( ', ', $actions ) ) ) . '</p>';
		$dry    = 'dryrun' === $state['source'] && is_array( $state['dry']['result'] ?? null ) ? $state['dry'] : false;
		$sample = is_array( $dry ) && is_array( $dry['sample'] ) ? $dry['sample'] : array( 'data' => new \stdClass() );
		echo '<details' . ( is_array( $dry ) ? ' open' : '' ) . '><summary><strong>' . esc_html__( 'Test run with sample data (without side effects)', 'workflow-captain' ) . '</strong></summary>';
		echo '<p><label for="wfc-sample">' . esc_html__( 'Sample event (JSON, at least "data")', 'workflow-captain' ) . '</label><br><textarea id="wfc-sample" name="sample" rows="5" class="large-text code">' . esc_textarea( (string) wp_json_encode( $sample, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</textarea></p>';
		echo '<p><button class="button" name="do" value="dryrun">' . esc_html__( 'Start test run', 'workflow-captain' ) . '</button></p>';
		if ( is_array( $dry ) ) {
			// The outcome and every detail in words, the code kept beside it (WF-AUD-O-18).
			echo '<p><strong>' . sprintf( /* translators: %s: outcome of the test run in words, with its code */ esc_html__( 'Result: %s', 'workflow-captain' ), self::dry_outcome_html( (string) $dry['result']['outcome'] ) ) . '</strong></p><ol>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- dry_outcome_html() escapes.
			foreach ( $dry['result']['path'] as $entry ) {
				$detail = self::dry_entry_details( (array) $entry );
				echo '<li><code>' . esc_html( (string) $entry['node'] ) . '</code> (' . esc_html( self::node_type_label( (string) $entry['type'] ) ) . ')' . ( $detail ? ' – ' . esc_html( implode( '; ', $detail ) ) : '' ) . '</li>';
			}
			echo '</ol>';
		}
		echo '</details>';
		echo '<p><button class="button" name="do" value="save">' . esc_html__( 'Save as draft', 'workflow-captain' ) . '</button> ';
		if ( current_user_can( 'activate_workflows' ) ) {
			echo '<button class="button button-primary" name="do" value="publish">' . esc_html__( 'Check and publish', 'workflow-captain' ) . '</button> ';
			if ( null !== $wf && EngineStore::WF_ACTIVE === $wf['status'] ) {
				echo '<button class="button" name="do" value="pause">' . esc_html__( 'Pause', 'workflow-captain' ) . '</button>';
			} elseif ( null !== $wf && EngineStore::WF_PAUSED === $wf['status'] ) {
				echo '<button class="button" name="do" value="resume">' . esc_html__( 'Resume', 'workflow-captain' ) . '</button>';
			}
		}
		if ( null !== $wf ) {
			echo ' <button class="button" name="do" value="duplicate">' . esc_html__( 'Duplicate', 'workflow-captain' ) . '</button>';
			if ( EngineStore::WF_ARCHIVED === $wf['status'] ) {
				echo ' <button class="button" name="do" value="restore">' . esc_html__( 'Restore', 'workflow-captain' ) . '</button>';
			} else {
				// Recheck P2 (owner decision 30.11.2026): a paused workflow keeps its open runs held when archived.
				if ( EngineStore::WF_DRAFT === $wf['status'] ) {
					$ask = __( 'Archive workflow? It was never published, so it has no runs.', 'workflow-captain' ); // Second recheck P5.
				} else {
					$ask = EngineStore::WF_PAUSED === $wf['status']
						? __( 'Archive workflow? It will no longer start new runs; runs and logs are kept. It is paused, so its open runs stay held: resume or cancel each one in its run view.', 'workflow-captain' )
						: __( 'Archive workflow? It will no longer start new runs; runs and logs are kept. Its open runs finish.', 'workflow-captain' );
				}
				echo ' <button class="button button-link-delete" name="do" value="archive" onclick="return confirm(\'' . esc_js( $ask ) . '\')">' . esc_html__( 'Archive', 'workflow-captain' ) . '</button>';
			}
		}
		echo '</p>';
		if ( null !== $wf && in_array( $wf['status'], array( EngineStore::WF_ACTIVE, EngineStore::WF_PAUSED ), true ) && current_user_can( 'activate_workflows' ) ) {
			// Final review P2-1: pausing also holds the open runs, not only new starts.
			echo '<p class="description">' . esc_html__( 'Pausing starts no new runs and holds the open runs of this workflow: their next steps wait. Resuming continues them; a step overdue by more than the catch-up limit then waits for a decision.', 'workflow-captain' ) . '</p>';
		}
		echo '</form>';
	}

	/**
	 * Fields "Name" and "Flow (JSON)" of the editor from editor_state(): after a test run a note that the tested flow is
	 * not saved yet (WF-AUD-O-02); after a save rejected as not JSON the text as it was sent, the field marked with
	 * aria-invalid and the error tied to it (WF-AUD-O-01, WCAG 3.3.1).
	 *
	 * @param array{text:string,name:string,source:string,unsaved:bool} $state From editor_state().
	 */
	public static function editor_fields( array $state ): string {
		$out = '';
		if ( 'dryrun' === $state['source'] && $state['unsaved'] ) {
			$out .= '<div class="notice notice-info inline wfc-unsaved-note"><p>' . esc_html__( 'The editor shows the flow of the test run. It is not saved yet: save it as a draft to keep it.', 'workflow-captain' ) . '</p></div>';
		}
		$out     .= '<p><label for="wfc-name"><strong>' . esc_html__( 'Name', 'workflow-captain' ) . '</strong></label><br><input id="wfc-name" class="regular-text" name="name" value="' . esc_attr( $state['name'] ) . '"></p>';
		$rejected = 'rejected' === $state['source'];
		$error    = $rejected ? '<br><span id="wfc-graph-error" class="wfc-field-error">' . esc_html( (string) ViolationTexts::text( 'graph:not_json' ) ) . '</span>' : '';
		return $out . '<p><label for="wfc-graph"><strong>' . esc_html__( 'Flow (JSON)', 'workflow-captain' ) . '</strong></label>' . $error . '<br><textarea id="wfc-graph" name="graph" rows="22" class="large-text code"' . ( $rejected ? ' aria-invalid="true" aria-describedby="wfc-graph-error"' : '' ) . '>' . esc_textarea( $state['text'] ) . '</textarea></p>';
	}

	/**
	 * Header of the editor (docs/UI-ENTWUERFE.md, section 2): name, state and published version, the trigger's
	 * provider with plugin and contract version, the last run, and test run and publish at the top.
	 */
	private function render_editor_head( ?array $wf, array $graph ): void {
		$store   = $this->plugin->engine()->store();
		$version = null !== $wf && null !== $wf['published_version_id'] ? $store->get_version( $wf['published_version_id'] ) : null;
		$parts   = array( null === $wf ? __( 'New, not saved yet', 'workflow-captain' ) : self::status_label( $wf['status'] ) );
		/* translators: %d: version number */
		$parts[] = null === $version ? __( 'not published yet', 'workflow-captain' ) : sprintf( __( 'Version %d published', 'workflow-captain' ), (int) $version['version'] );
		$trigger = Graph::trigger( $graph );
		$event   = (string) ( $trigger['event'] ?? '' );
		echo '<div class="wfc-editor-head"><div><h2>' . esc_html( null === $wf ? __( 'New workflow', 'workflow-captain' ) : (string) $wf['name'] ) . '</h2>';
		echo '<p class="wfc-editor-meta">' . esc_html( implode( ' · ', $parts ) );
		if ( '' !== $event ) {
			$origin = Provenance::describe_event( $this->sources(), $event );
			/* translators: 1: event type, 2: provider with plugin and contract version */
			echo '<br>' . esc_html( null === $origin ? sprintf( __( 'Trigger %s: provider not available', 'workflow-captain' ), $event ) : sprintf( __( 'Trigger %1$s from %2$s', 'workflow-captain' ), $event, $origin ) );
		}
		if ( null !== $wf ) {
			$last = $store->workflow_run_summary( array( (int) $wf['id'] ), self::error_since( time() ) )[ (int) $wf['id'] ] ?? null;
			if ( null !== $last ) {
				/* translators: 1: run number, 2: state */
				echo '<br>' . esc_html__( 'Last run:', 'workflow-captain' ) . ' <a href="' . esc_url( self::url( self::SLUG_RUNS, array( 'run' => $last['last_run_id'] ) ) ) . '">' . esc_html( sprintf( __( 'Run %1$d, %2$s', 'workflow-captain' ), $last['last_run_id'], self::run_label( $last['last_state'] ) ) ) . '</a>, ' . self::time_html( $last['last_at'] ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- time_html() escapes.
			}
		}
		echo '</p></div><p class="wfc-editor-actions"><button class="button" name="do" value="dryrun">' . esc_html__( 'Test run', 'workflow-captain' ) . '</button>';
		if ( current_user_can( 'activate_workflows' ) ) {
			echo ' <button class="button button-primary" name="do" value="publish">' . esc_html__( 'Check and publish', 'workflow-captain' ) . '</button>';
		}
		echo '</p></div>';
	}

	// ----- Runs -----------------------------------------------------------------------------------------------

	public function render_runs(): void {
		if ( ! current_user_can( 'view_workflow_logs' ) ) {
			return;
		}
		$store = $this->plugin->engine()->store();
		echo '<div class="wrap"><h1>' . esc_html__( 'Runs', 'workflow-captain' ) . '</h1>';
		if ( isset( $_GET['done'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
			$ok = '1' === sanitize_key( wp_unslash( $_GET['done'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
			echo '<div class="notice notice-' . ( $ok ? 'success' : 'error' ) . '"><p>' . esc_html( $ok ? __( 'Done.', 'workflow-captain' ) : __( 'That did not work. A step with a message already started needs confirmation that it may be sent again.', 'workflow-captain' ) ) . '</p></div>';
		}
		$run_id = isset( $_GET['run'] ) ? absint( wp_unslash( $_GET['run'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
		$run    = $run_id > 0 ? $store->get_run( $run_id ) : null;
		if ( null !== $run ) {
			$this->render_run( $run );
			echo '</div>';
			return;
		}
		$states   = array( EngineStore::RUN_RUNNING, EngineStore::RUN_WAITING, EngineStore::RUN_ACTION_REQUIRED, EngineStore::RUN_PAUSED, EngineStore::RUN_FAILED, EngineStore::RUN_SUCCEEDED, EngineStore::RUN_STOPPED, EngineStore::RUN_CANCELLED );
		$state    = isset( $_GET['state'] ) ? sanitize_key( wp_unslash( $_GET['state'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
		$state    = in_array( $state, $states, true ) || self::STATE_DECISION === $state ? $state : '';
		$corr     = EventsPage::correlation_param();
		$workflow = isset( $_GET['workflow'] ) ? absint( wp_unslash( $_GET['workflow'] ) ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
		$period   = isset( $_GET['period'] ) ? sanitize_key( wp_unslash( $_GET['period'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
		$from     = isset( $_GET['from'] ) ? sanitize_text_field( wp_unslash( $_GET['from'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
		$to       = isset( $_GET['to'] ) ? sanitize_text_field( wp_unslash( $_GET['to'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display filter or notice after a redirect, read only.
		$range    = self::period_filter( $period, $from, $to, time(), Time::label() );
		$base     = array_filter(
			array(
				'correlation_id' => $corr,
				'workflow_id'    => $workflow,
			)
		) + $range['filter'];
		$filter   = $base + ( self::STATE_DECISION === $state ? array( 'states' => self::DECISION_STATES ) : array_filter( array( 'state' => $state ) ) );
		// One GROUP BY for the links and the page count instead of a COUNT per state (WF-AUD-O-08).
		$counts   = $store->count_runs_by_state( $base );
		$decision = (int) array_sum( array_intersect_key( $counts, array_flip( self::DECISION_STATES ) ) );
		$total    = '' === $state ? (int) array_sum( $counts ) : ( self::STATE_DECISION === $state ? $decision : (int) ( $counts[ $state ] ?? 0 ) );
		$pages    = Pagination::state( $total, self::PER_PAGE, Pagination::requested() );
		$args     = array(
			'page'        => self::SLUG_RUNS,
			'correlation' => $corr,
			'workflow'    => $workflow,
		) + $range['args'];

		if ( '' !== $corr || $workflow > 0 ) {
			$wf_row = $workflow > 0 ? $store->get_workflow( $workflow ) : null;
			$parts  = array();
			if ( '' !== $corr ) {
				/* translators: %s: correlation ID */
				$parts[] = sprintf( __( 'Correlation %s', 'workflow-captain' ), $corr );
			}
			if ( $workflow > 0 ) {
				/* translators: %s: workflow name or number */
				$parts[] = sprintf( __( 'Workflow “%s”', 'workflow-captain' ), (string) ( $wf_row['name'] ?? $workflow ) );
			}
			/* translators: %s: active filters */
			echo '<div class="notice notice-info inline"><p>' . esc_html( sprintf( __( 'Only runs with: %s.', 'workflow-captain' ), implode( ', ', $parts ) ) ) . ' ';
			if ( '' !== $corr ) {
				echo '<a href="' . esc_url(
					add_query_arg(
						array(
							'page'        => EventsPage::SLUG,
							'correlation' => $corr,
						),
						admin_url( 'admin.php' )
					)
				) . '">' . esc_html__( 'Events with this correlation', 'workflow-captain' ) . '</a> | ';
			}
			echo '<a href="' . esc_url( self::url( self::SLUG_RUNS, array_filter( array( 'state' => $state ) ) ) ) . '">' . esc_html__( 'Remove filter', 'workflow-captain' ) . '</a></p></div>';
		}
		$links = array( '<a href="' . esc_url( add_query_arg( array_filter( $args ), admin_url( 'admin.php' ) ) ) . '"' . ( '' === $state ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html__( 'All', 'workflow-captain' ) . ' (' . (int) array_sum( $counts ) . ')</a>' );
		foreach ( $states as $key ) {
			$links[] = '<a href="' . esc_url( add_query_arg( array_filter( $args + array( 'state' => $key ) ), admin_url( 'admin.php' ) ) ) . '"' . ( $state === $key ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html( self::run_label( $key ) ) . ' (' . (int) ( $counts[ $key ] ?? 0 ) . ')</a>';
		}
		// The target of the overview card: action_required and paused together, the same number as on the card.
		$links[] = '<a href="' . esc_url( add_query_arg( array_filter( $args + array( 'state' => self::STATE_DECISION ) ), admin_url( 'admin.php' ) ) ) . '"' . ( self::STATE_DECISION === $state ? ' class="current" aria-current="page"' : '' ) . '>' . esc_html__( 'Need a decision', 'workflow-captain' ) . ' (' . $decision . ')</a>';
		echo '<ul class="subsubsub"><li>' . implode( ' | </li><li>', $links ) . '</li></ul>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		$this->render_period_form( $state, $corr, $workflow, $range['args'] );

		echo '<table class="widefat striped" tabindex="0"><caption class="screen-reader-text">' . esc_html__( 'Runs, newest first', 'workflow-captain' ) . '</caption><thead><tr><th scope="col">' . esc_html__( 'No.', 'workflow-captain' ) . '</th><th scope="col">' . esc_html__( 'Workflow', 'workflow-captain' ) . '</th><th scope="col">' . esc_html__( 'Event', 'workflow-captain' ) . '</th><th scope="col">' . esc_html__( 'State', 'workflow-captain' ) . '</th><th scope="col">' . esc_html__( 'Reason', 'workflow-captain' ) . '</th><th scope="col">' . esc_html( sprintf( /* translators: %s: time zone */ __( 'Started (%s)', 'workflow-captain' ), Time::label() ) ) . '</th></tr></thead><tbody>';
		$runs = $store->find_runs( $filter, self::PER_PAGE, $pages['offset'] );
		if ( array() === $runs ) {
			echo '<tr><td colspan="6">' . esc_html__( 'No runs.', 'workflow-captain' ) . '</td></tr>';
		}
		// Name and status of all workflows of the page in one query, without their graphs (WF-AUD-O-17).
		$wfs = $store->workflow_names( array_column( $runs, 'workflow_id' ) );
		foreach ( $runs as $r ) {
			$wf    = $wfs[ $r['workflow_id'] ] ?? null;
			$label = self::run_label( $r['state'] ) . ( self::held_by_pause( $r, $wf ) ? ' ' . __( '(held: the workflow is paused)', 'workflow-captain' ) : '' );
			/* translators: %d: run number */
			echo '<tr><td><a href="' . esc_url( self::url( self::SLUG_RUNS, array( 'run' => $r['id'] ) ) ) . '" aria-label="' . esc_attr( sprintf( __( 'View run %d', 'workflow-captain' ), (int) $r['id'] ) ) . '">' . (int) $r['id'] . '</a></td><td>' . esc_html( (string) ( $wf['name'] ?? $r['workflow_id'] ) ) . '</td><td><code>' . esc_html( (string) ( $r['context']['type'] ?? '' ) ) . '</code> ' . esc_html( (string) ( $r['context']['subject']['id'] ?? '' ) ) . '</td><td>' . esc_html( $label ) . '</td><td>' . self::reason_html( $r['last_error'] ) . '</td><td>' . Time::html( $r['created_at'] ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Time::html() and reason_html() escape.
		}
		echo '</tbody></table>';
		echo Pagination::render( $pages, $args + array( 'state' => $state ), __( 'Run list pages', 'workflow-captain' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in Pagination::render().
		echo '</div>';
	}

	/** Presets of the time range of the run list, in days (docs/UI-ENTWUERFE.md, section 1). */
	const PERIODS = array( 1, 7, 30, 90 );

	/**
	 * Time range of the run list from the request. Own dates ("Y-m-d" in $zone, from 00:00:00 to 23:59:59 inclusive,
	 * converted to the stored UTC; SET-WC-31) win over
	 * a preset of days; reversed dates are swapped; anything else is ignored. "args" are the parameters to keep in links.
	 *
	 * @return array{filter:array{since?:string,until?:string},args:array<string,string>}
	 */
	public static function period_filter( string $period, string $from, string $to, int $now, string $zone = 'UTC' ): array {
		$date = static function ( string $d ): ?string {
			$dt = \DateTimeImmutable::createFromFormat( '!Y-m-d', $d, new \DateTimeZone( 'UTC' ) );
			return false !== $dt && $dt->format( 'Y-m-d' ) === $d ? $d : null;
		};
		$from = $date( $from );
		$to   = $date( $to );
		if ( null !== $from && null !== $to && $from > $to ) {
			list( $from, $to ) = array( $to, $from );
		}
		if ( null !== $from || null !== $to ) {
			$filter = array();
			$args   = array();
			if ( null !== $from ) {
				$filter['since'] = Time::to_utc( $from . ' 00:00:00', $zone );
				$args['from']    = $from;
			}
			if ( null !== $to ) {
				$filter['until'] = Time::to_utc( $to . ' 23:59:59', $zone );
				$args['to']      = $to;
			}
			return array(
				'filter' => $filter,
				'args'   => $args,
			);
		}
		if ( in_array( (int) $period, self::PERIODS, true ) && (string) (int) $period === $period ) {
			return array(
				'filter' => array( 'since' => gmdate( 'Y-m-d H:i:s', $now - (int) $period * 86400 ) ),
				'args'   => array( 'period' => $period ),
			);
		}
		return array(
			'filter' => array(),
			'args'   => array(),
		);
	}

	/** Form for the time range of the run list; keeps the other filters. Not in "tablenav", which WordPress hides on phones. */
	private function render_period_form( string $state, string $corr, int $workflow, array $current ): void {
		echo '<form method="get" class="wfc-run-period" style="clear:both;display:flex;flex-wrap:wrap;gap:6px 12px;align-items:flex-end;padding:8px 0">';
		foreach ( array_filter(
			array(
				'page'        => self::SLUG_RUNS,
				'state'       => $state,
				'correlation' => $corr,
				'workflow'    => $workflow,
			)
		) as $key => $value ) {
			echo '<input type="hidden" name="' . esc_attr( $key ) . '" value="' . esc_attr( (string) $value ) . '">';
		}
		echo '<span><label for="wfc-period">' . esc_html__( 'Time range', 'workflow-captain' ) . '</label><br><select id="wfc-period" name="period"><option value="">' . esc_html__( 'all time', 'workflow-captain' ) . '</option>';
		foreach ( self::PERIODS as $days ) {
			/* translators: %d: number of days */
			$text = 1 === $days ? __( 'last 24 hours', 'workflow-captain' ) : sprintf( __( 'last %d days', 'workflow-captain' ), $days );
			echo '<option value="' . (int) $days . '"' . selected( (string) ( $current['period'] ?? '' ), (string) $days, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select></span>';
		echo '<span><label for="wfc-from">' . esc_html__( 'or from', 'workflow-captain' ) . '</label><br><input type="date" id="wfc-from" name="from" value="' . esc_attr( (string) ( $current['from'] ?? '' ) ) . '"></span>';
		echo '<span><label for="wfc-to">' . esc_html__( 'to', 'workflow-captain' ) . '</label><br><input type="date" id="wfc-to" name="to" value="' . esc_attr( (string) ( $current['to'] ?? '' ) ) . '"></span>';
		echo '<span><button class="button">' . esc_html__( 'Filter', 'workflow-captain' ) . '</button>';
		if ( array() !== $current ) {
			echo ' <a href="' . esc_url(
				self::url(
					self::SLUG_RUNS,
					array_filter(
						array(
							'state'       => $state,
							'correlation' => $corr,
							'workflow'    => $workflow,
						)
					)
				)
			) . '">' . esc_html__( 'Remove time range', 'workflow-captain' ) . '</a>';
		}
		echo '</span><span class="description" style="flex-basis:100%">' . esc_html__( 'Your own data takes precedence; a day counts from 00:00 to 23:59 UTC.', 'workflow-captain' ) . '</span></form>';
	}

	private function render_run( array $run ): void {
		$store   = $this->plugin->engine()->store();
		$context = $run['context'];
		echo '<p><a href="' . esc_url( self::url( self::SLUG_RUNS ) ) . '">&larr; ' . esc_html__( 'All runs', 'workflow-captain' ) . '</a></p>';
		$export = wp_nonce_url(
			add_query_arg(
				array(
					'action' => 'workflow_captain_run_export',
					'run'    => $run['id'],
				),
				admin_url( 'admin-post.php' )
			),
			'workflow_captain_run_export_' . $run['id']
		);
		/* translators: 1: run number, 2: state */
		echo '<div class="wfc-editor-head"><h2>' . esc_html( sprintf( __( 'Run %1$d: %2$s', 'workflow-captain' ), $run['id'], self::run_label( $run['state'] ) ) ) . '</h2>';
		echo '<p class="wfc-editor-actions"><a class="button" href="' . esc_url( $export ) . '" download>' . esc_html__( 'Export run (JSON, redacted)', 'workflow-captain' ) . '</a></p></div>';

		$wf      = $store->get_workflow( $run['workflow_id'] );
		$version = $run['version_id'] > 0 ? $store->get_version( $run['version_id'] ) : null;
		$corr    = (string) ( $context['correlation_id'] ?? '' );
		$meta    = array();
		$name    = esc_html( (string) ( $wf['name'] ?? $run['workflow_id'] ) );
		$editor  = null !== $wf && EngineStore::WF_NETWORK !== $wf['status'] && current_user_can( 'edit_workflows' );
		if ( $editor ) {
			$name = '<a href="' . esc_url( self::url( self::SLUG_WORKFLOWS, array( 'edit' => $wf['id'] ) ) ) . '">' . $name . '</a>';
		}
		$name                                        .= ' (<a href="' . esc_url( self::url( self::SLUG_RUNS, array( 'workflow' => $run['workflow_id'] ) ) ) . '">' . esc_html__( 'all runs of this workflow', 'workflow-captain' ) . '</a>)';
		$meta[ __( 'Workflow', 'workflow-captain' ) ] = $name;
		if ( null !== $version ) {
			$meta[ __( 'Version', 'workflow-captain' ) ] = esc_html( (string) $version['version'] );
		}
		$meta[ __( 'Event', 'workflow-captain' ) ]    = '<code>' . esc_html( (string) ( $context['type'] ?? '' ) ) . '</code>';
		$meta[ __( 'Object', 'workflow-captain' ) ]   = esc_html( trim( (string) ( $context['subject']['type'] ?? '' ) . ' ' . (string) ( $context['subject']['id'] ?? '' ) ) );
		$meta[ __( 'Occurred', 'workflow-captain' ) ] = Time::html( isset( $context['occurred_at'] ) ? (string) $context['occurred_at'] : null );
		$meta[ __( 'Started', 'workflow-captain' ) ]  = Time::html( $run['created_at'] );
		$meta[ in_array( $run['state'], EngineStore::RUN_OPEN, true ) ? __( 'Last modified', 'workflow-captain' ) : __( 'Ended', 'workflow-captain' ) ] = Time::html( $run['updated_at'] );
		if ( '' !== (string) $run['last_error'] ) {
			$meta[ __( 'Reason', 'workflow-captain' ) ] = self::reason_html( $run['last_error'], self::reason_context( $run, $version, self::error_node( $store->steps_for_run( $run['id'] ), (string) $run['last_error'] ) ) );
		}
		if ( self::held_by_pause( $run, $wf ) ) {
			$meta[ __( 'Held', 'workflow-captain' ) ] = esc_html__( 'Held: the workflow is paused. Its open steps continue when the workflow is resumed.', 'workflow-captain' );
		}
		$test = self::test_run_text( $context, in_array( $run['state'], EngineStore::RUN_OPEN, true ), $store->steps_for_run( $run['id'] ) );
		if ( '' !== $test ) {
			$meta[ __( 'Test run', 'workflow-captain' ) ] = esc_html( $test );
		}
		if ( EngineStore::RUN_WAITING === $run['state'] ) {
			$until = self::waiting_until( $store->steps_for_run( $run['id'] ) );
			/* translators: %s: time zone */
			$meta[ sprintf( __( 'Waiting until (%s)', 'workflow-captain' ), Time::label() ) ] = null === $until ? esc_html__( 'until it is resumed', 'workflow-captain' ) : Time::html( $until );
		}
		if ( '' !== $corr ) {
			$meta[ __( 'Correlation', 'workflow-captain' ) ] = '<code>' . esc_html( $corr ) . '</code> (<a href="' . esc_url( self::url( self::SLUG_RUNS, array( 'correlation' => $corr ) ) ) . '">' . esc_html__( 'Runs with this correlation', 'workflow-captain' ) . '</a> | <a href="' . esc_url(
				add_query_arg(
					array(
						'page'        => EventsPage::SLUG,
						'correlation' => $corr,
					),
					admin_url( 'admin.php' )
				)
			) . '">' . esc_html__( 'Events with this correlation', 'workflow-captain' ) . '</a>)';
		}
		if ( ! empty( $context['idempotency_key'] ) ) {
			$meta[ __( 'Idempotency key', 'workflow-captain' ) ] = '<code>' . esc_html( (string) $context['idempotency_key'] ) . '</code>';
		}
		echo '<table class="widefat striped wfc-run-meta" tabindex="0"><caption class="screen-reader-text">' . esc_html__( 'Run details', 'workflow-captain' ) . '</caption><tbody>';
		foreach ( $meta as $label => $html ) {
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
		}
		echo '</tbody></table>';

		echo '<h3>' . esc_html__( 'Timeline of the steps', 'workflow-captain' ) . '</h3>';
		echo '<table class="widefat striped" tabindex="0"><caption class="screen-reader-text">' . esc_html( sprintf( /* translators: %s: time zone */ __( 'Steps of the run in order, times in %s', 'workflow-captain' ), Time::label() ) ) . '</caption><thead><tr>';
		foreach ( array( __( 'Step', 'workflow-captain' ), __( 'State', 'workflow-captain' ), sprintf( /* translators: %s: time zone */ __( 'Created (%s)', 'workflow-captain' ), Time::label() ), sprintf( /* translators: %s: time zone */ __( 'Waiting until (%s)', 'workflow-captain' ), Time::label() ), sprintf( /* translators: %s: time zone */ __( 'Ended (%s)', 'workflow-captain' ), Time::label() ), __( 'Attempts', 'workflow-captain' ), __( 'Result', 'workflow-captain' ), __( 'Error', 'workflow-captain' ) ) as $head ) {
			echo '<th scope="col">' . esc_html( $head ) . '</th>';
		}
		echo '<th scope="col"><span class="screen-reader-text">' . esc_html__( 'Actions', 'workflow-captain' ) . '</span></th></tr></thead><tbody>';
		$steps = $store->steps_for_run( $run['id'] );
		if ( array() === $steps ) {
			echo '<tr><td colspan="9">' . esc_html__( 'No steps yet.', 'workflow-captain' ) . '</td></tr>';
		}
		foreach ( self::timeline( $steps ) as $i => $row ) {
			$step = $steps[ $i ];
			$jump = $editor ? ' <a class="wfc-jump" href="' . esc_url(
				self::url(
					self::SLUG_WORKFLOWS,
					array(
						'edit' => $wf['id'],
						'node' => $row['node'],
					)
				)
			) . '">' . esc_html__( 'Show in editor', 'workflow-captain' ) . '<span class="screen-reader-text"> (' . esc_html( sprintf( /* translators: %s: node ID */ __( 'node %s', 'workflow-captain' ), $row['node'] ) ) . ')</span></a>' : '';
			echo '<tr><th scope="row"><code>' . esc_html( $row['node'] ) . '</code>' . $jump . '</th><td>' . esc_html( self::step_label( $row['state'] ) ) . '</td><td>' . self::time_html( $row['started'] ) . '</td><td>' . self::time_html( $row['wait_until'] ) . '</td><td>' . self::time_html( $row['ended'] ) . '</td><td>' . (int) $row['attempts'] . '</td><td>' . ( array() === $row['result'] ? '' : self::skip_text( $row['result'] ) . '<code>' . esc_html( (string) wp_json_encode( $row['result'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</code>' ) . '</td><td>' . self::reason_html( $row['error'], self::reason_context( $run, $version, (string) $row['node'] ) ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- time_html(), skip_text() and reason_html() escape.
			if ( in_array( $step['state'], array( EngineStore::STEP_ACTION_REQUIRED, EngineStore::STEP_PAUSED ), true ) && current_user_can( 'retry_workflow_runs' ) ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="workflow_captain_run"><input type="hidden" name="run" value="' . (int) $run['id'] . '"><input type="hidden" name="step" value="' . (int) $step['id'] . '">';
				wp_nonce_field( 'workflow_captain_run_' . (int) $run['id'] );
				if ( EngineStore::EFFECT_STARTED === $step['effect'] ) {
					echo '<label class="wfc-confirm"><input type="checkbox" name="confirm" value="1"> ' . esc_html__( 'The message may already have been sent. Send it again?', 'workflow-captain' ) . '</label><br>';
				}
				/* translators: %s: node ID of the step */
				echo '<button class="button button-small" name="do" value="continue" aria-label="' . esc_attr( sprintf( __( 'Resume step %s', 'workflow-captain' ), $step['node_id'] ) ) . '">' . esc_html__( 'Resume', 'workflow-captain' ) . '</button></form>';
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		$view = \WorkflowCaptain\Privacy\EnvelopeView::redacted( $context, \WorkflowCaptain\Privacy\EnvelopeView::allowed_fields( $this->plugin->connectors()->builder_fields( false ) ) );
		if ( array() === $view['envelope']['data'] ) {
			$view['envelope']['data'] = new \stdClass();
		}
		echo '<details class="wfc-run-data"><summary>' . esc_html__( 'Event data (redacted)', 'workflow-captain' ) . '</summary>';
		echo '<p class="description">' . esc_html__( 'Only fields from the event catalog, without users, addresses and secrets.', 'workflow-captain' );
		if ( $view['hidden'] > 0 ) {
			/* translators: %d: number of hidden data fields */
			echo ' ' . esc_html( sprintf( _n( '%d data field is hidden.', '%d data fields are hidden.', $view['hidden'], 'workflow-captain' ), $view['hidden'] ) );
		}
		echo '</p><pre tabindex="0" role="region" aria-label="' . esc_attr__( 'Event data (redacted) as JSON', 'workflow-captain' ) . '" style="white-space:pre-wrap;word-break:break-word;max-width:100%">' . esc_html( (string) wp_json_encode( $view['envelope'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) ) . '</pre></details>';

		if ( in_array( $run['state'], EngineStore::RUN_OPEN, true ) && current_user_can( 'retry_workflow_runs' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:1em"><input type="hidden" name="action" value="workflow_captain_run"><input type="hidden" name="run" value="' . (int) $run['id'] . '">';
			wp_nonce_field( 'workflow_captain_run_' . (int) $run['id'] );
			echo '<button class="button" name="do" value="cancel">' . esc_html__( 'Cancel run', 'workflow-captain' ) . '</button> <span class="description">' . esc_html__( 'Waiting steps no longer run; completed work is not undone.', 'workflow-captain' ) . '</span></form>';
		}
	}

	/**
	 * Whether an open run is held because its workflow is paused (recheck P2-G2): the engine takes no due step of a
	 * paused workflow, so the run would show "Running" or "Waiting" without saying why nothing happens.
	 *
	 * @param array<string,mixed>      $run
	 * @param array<string,mixed>|null $wf
	 */
	public static function held_by_pause( array $run, ?array $wf ): bool {
		return null !== $wf && EngineStore::WF_PAUSED === ( $wf['status'] ?? '' ) && in_array( $run['state'] ?? '', array( EngineStore::RUN_RUNNING, EngineStore::RUN_WAITING ), true );
	}

	/** Start of the error window of the workflow list (UTC, MySQL format). */
	public static function error_since( int $now ): string {
		return gmdate( 'Y-m-d H:i:s', $now - self::ERROR_DAYS * DAY_IN_SECONDS );
	}

	/**
	 * Cells "Letzter Lauf" and "Fehler" of a workflow row (docs/UI-ENTWUERFE.md, section 1): time, state and link of
	 * the last run; failed or action_required runs of the last ERROR_DAYS days, linked to the runs of the workflow.
	 *
	 * @param array{last_run_id:int,last_state:string,last_at:string,errors:int}|null $summary
	 */
	public static function summary_cells( int $workflow_id, ?array $summary ): string {
		if ( null === $summary ) {
			return '<td>' . self::time_html( null ) . '</td><td>0</td>';
		}
		$bad = in_array( $summary['last_state'], array( EngineStore::RUN_FAILED, EngineStore::RUN_ACTION_REQUIRED ), true );
		// The visible time starts the name of the link (WCAG 2.5.3); the run number follows for screen readers.
		/* translators: %d: run number */
		$last   = '<a href="' . esc_url( self::url( self::SLUG_RUNS, array( 'run' => $summary['last_run_id'] ) ) ) . '">' . self::time_html( $summary['last_at'] ) . '<span class="screen-reader-text"> (' . esc_html( sprintf( __( 'View run %d', 'workflow-captain' ), $summary['last_run_id'] ) ) . ')</span></a> ';
		$last  .= '<span class="wfc-run-state' . ( $bad ? ' wfc-run-state-bad' : '' ) . '">' . esc_html( self::run_label( $summary['last_state'] ) ) . '</span>';
		$errors = (int) $summary['errors'];
		/* translators: %d: number of runs */
		$count = $errors > 0 ? '<a href="' . esc_url( self::url( self::SLUG_RUNS, array( 'workflow' => $workflow_id ) ) ) . '" aria-label="' . esc_attr( sprintf( _n( '%d run with an error or pending action, view runs of this workflow', '%d runs with an error or pending action, view runs of this workflow', $errors, 'workflow-captain' ), $errors ) ) . '"><strong>' . $errors . '</strong></a>' : '0';
		return '<td>' . $last . '</td><td>' . $count . '</td>';
	}

	/**
	 * Timeline of the steps of a run (docs/UI-ENTWUERFE.md, section 5): when a step was created, until when it waited
	 * (delay or retry), when it ended or stopped for a human, attempts, redacted result and error code.
	 *
	 * @param array<int,array<string,mixed>> $steps From EngineStore::steps_for_run().
	 * @return array<int,array{node:string,state:string,started:string,wait_until:?string,ended:?string,attempts:int,result:array,error:?string}>
	 */
	/**
	 * Deadline of the waiting step of a run (Suspend): UTC "Y-m-d H:i:s", or null when only a resume wakes it (or no
	 * step waits).
	 *
	 * @param array<int,array<string,mixed>> $steps From EngineStore::steps_for_run().
	 */
	public static function waiting_until( array $steps ): ?string {
		foreach ( $steps as $step ) {
			if ( EngineStore::STEP_WAITING === $step['state'] ) {
				return EngineStore::WAIT_NO_DEADLINE === (string) $step['due_at'] ? null : (string) $step['due_at'];
			}
		}
		return null;
	}

	public static function timeline( array $steps ): array {
		$ended_states = array( EngineStore::STEP_SUCCEEDED, EngineStore::STEP_CANCELLED, EngineStore::STEP_ACTION_REQUIRED, EngineStore::STEP_PAUSED );
		$out          = array();
		foreach ( $steps as $step ) {
			$wait  = (string) $step['due_at'] > (string) $step['created_at'] && EngineStore::WAIT_NO_DEADLINE !== (string) $step['due_at'] ? (string) $step['due_at'] : null;
			$out[] = array(
				'node'       => (string) $step['node_id'],
				'state'      => (string) $step['state'],
				'started'    => (string) $step['created_at'],
				'wait_until' => $wait ?? self::delay_until( (array) ( $step['result'] ?? array() ) ),
				'ended'      => in_array( $step['state'], $ended_states, true ) ? (string) $step['updated_at'] : null,
				'attempts'   => (int) $step['attempts'],
				'result'     => \WorkflowCaptain\Engine\Engine::redact( (array) ( $step['result'] ?? array() ) ),
				'error'      => null === $step['last_error'] || '' === (string) $step['last_error'] ? null : (string) $step['last_error'],
			);
		}
		return $out;
	}

	/**
	 * Target time of a wait (delay) step from its result {"until": RFC 3339}, as UTC "Y-m-d H:i:s" (recheck P2-G4): the
	 * step itself is not due later, the next one is, so "Waiting until" stayed empty. Null for any other result.
	 *
	 * @param array<string,mixed> $result
	 */
	public static function delay_until( array $result ): ?string {
		if ( isset( $result['deferred'] ) || isset( $result['waiting'] ) || ! is_string( $result['until'] ?? null ) || '' === $result['until'] ) {
			return null;
		}
		return str_replace( 'T', ' ', rtrim( $result['until'], 'Z' ) );
	}

	private static function time_html( ?string $mysql ): string {
		return Time::html( $mysql );
	}

	private static function step_label( string $state ): string {
		$labels = array(
			EngineStore::STEP_QUEUED          => __( 'Waiting', 'workflow-captain' ),
			EngineStore::STEP_RUNNING         => __( 'Running', 'workflow-captain' ),
			EngineStore::STEP_RETRY_WAIT      => __( 'Waiting for retry', 'workflow-captain' ),
			EngineStore::STEP_SUCCEEDED       => __( 'Done', 'workflow-captain' ),
			EngineStore::STEP_ACTION_REQUIRED => __( 'Action required', 'workflow-captain' ),
			EngineStore::STEP_PAUSED          => __( 'Paused', 'workflow-captain' ),
			EngineStore::STEP_CANCELLED       => __( 'Canceled', 'workflow-captain' ),
			EngineStore::STEP_WAITING         => __( 'Waiting (on hold)', 'workflow-captain' ),
		);
		return $labels[ $state ] ?? $state;
	}

	private static function status_label( string $status ): string {
		$labels = array(
			EngineStore::WF_DRAFT    => __( 'Draft', 'workflow-captain' ),
			EngineStore::WF_ACTIVE   => __( 'Active', 'workflow-captain' ),
			EngineStore::WF_PAUSED   => __( 'Paused', 'workflow-captain' ),
			EngineStore::WF_ARCHIVED => __( 'Archived', 'workflow-captain' ),
			EngineStore::WF_NETWORK  => __( 'Network', 'workflow-captain' ),
		);
		return $labels[ $status ] ?? $status;
	}

	public static function run_label( string $state ): string {
		$labels = array(
			EngineStore::RUN_RUNNING         => __( 'Running', 'workflow-captain' ),
			EngineStore::RUN_SUCCEEDED       => __( 'Succeeded', 'workflow-captain' ),
			EngineStore::RUN_STOPPED         => __( 'Ended (condition)', 'workflow-captain' ),
			EngineStore::RUN_FAILED          => __( 'Failed', 'workflow-captain' ),
			EngineStore::RUN_ACTION_REQUIRED => __( 'Action required', 'workflow-captain' ),
			EngineStore::RUN_PAUSED          => __( 'Paused', 'workflow-captain' ),
			EngineStore::RUN_CANCELLED       => __( 'Canceled', 'workflow-captain' ),
			EngineStore::RUN_WAITING         => __( 'Waiting', 'workflow-captain' ),
		);
		return $labels[ $state ] ?? $state;
	}

	/**
	 * Readable reason before the raw result when a step sent nothing (round 2, P5): "no consent" and the like were
	 * only visible as English codes in JSON. Unknown codes add nothing.
	 *
	 * @param array<string,mixed> $result
	 */
	public static function skip_text( array $result ): string {
		$texts = array(
			'no_consent'            => __( 'Not sent: no consent to promotional messages.', 'workflow-captain' ),
			'unsubscribed'          => __( 'Not sent: the recipient unsubscribed from promotional messages.', 'workflow-captain' ),
			'no_recipient'          => __( 'Not sent: no recipient with an email address.', 'workflow-captain' ),
			'recipient_not_allowed' => __( 'Not sent: this recipient group is no longer released.', 'workflow-captain' ),
			'test_mode'             => __( 'Not executed: test mode "do not execute anything".', 'workflow-captain' ),
			'daily_limit'           => __( 'Not sent: daily limit per recipient reached.', 'workflow-captain' ),
		);
		$code  = is_string( $result['skipped'] ?? null ) ? $result['skipped'] : '';
		if ( isset( $texts[ $code ] ) ) {
			return esc_html( $texts[ $code ] ) . '<br>';
		}
		// A step put back until the sending window opens (SET-WC-07/-08; final review P2-5, P5-5).
		$deferred = array(
			/* translators: %s: date and time */
			'quiet_hours' => __( 'Waits for the sending window (quiet hours or sending days) until %s.', 'workflow-captain' ),
			/* translators: %s: date and time */
			'daily_limit' => __( 'Waits because the daily limit per recipient is reached, until %s.', 'workflow-captain' ),
		);
		$code     = is_string( $result['deferred'] ?? null ) ? $result['deferred'] : '';
		if ( isset( $deferred[ $code ] ) ) {
			$until = is_string( $result['until'] ?? null ) && '' !== $result['until'] ? $result['until'] : null;
			return sprintf( esc_html( $deferred[ $code ] ), Time::html( $until ) ) . '<br>';
		}
		// A wait (delay) step: the next step runs at "until", shown in local time, not as raw UTC (recheck P2-G4).
		$delay = self::delay_until( $result );
		if ( null !== $delay ) {
			/* translators: %s: date and time */
			return sprintf( esc_html__( 'Wait: the next step runs at %s.', 'workflow-captain' ), Time::html( $delay ) ) . '<br>';
		}
		return '';
	}

	/**
	 * Reason of a run or error of a step in words, with the code kept as extra information (final review P5-5): codes
	 * like mail_failed were only shown raw. Unknown codes are shown as code only; empty gives an empty string.
	 *
	 * @param array<string,mixed> $context For action_unavailable (contract 0.5.0): action_type, workflow_id, run_id and
	 *                                     node_id, handed to workflow_captain_action_unavailable_text_v1 (where "run").
	 */
	public static function reason_html( ?string $code, array $context = array() ): string {
		$code = (string) $code;
		if ( '' === $code ) {
			return '';
		}
		$texts = array(
			'mail_failed'                    => __( 'The email could not be handed to the mail system.', 'workflow-captain' ),
			'provider_unreachable'           => __( 'The provider could not be reached.', 'workflow-captain' ),
			'overdue'                        => __( 'The step was overdue for longer than the catch-up limit and was not run automatically.', 'workflow-captain' ),
			'unclear_outcome'                => __( 'Unclear whether the action already took effect; it is not repeated automatically.', 'workflow-captain' ),
			'not_authorized'                 => __( 'The user who published the workflow lacks a required capability or no longer exists.', 'workflow-captain' ),
			'action_unavailable'             => __( 'The action is no longer available (add-on or connector inactive).', 'workflow-captain' ),
			'provider_contract_changed'      => __( 'The provider of the action changed its contract since publishing.', 'workflow-captain' ),
			'condition_field_missing'        => __( 'A field used in the condition is missing in the event.', 'workflow-captain' ),
			'node_missing'                   => __( 'The step no longer exists in the workflow version.', 'workflow-captain' ),
			'unknown_node_type'              => __( 'The step has an unknown type.', 'workflow-captain' ),
			'cancelled'                      => __( 'Canceled by a user.', 'workflow-captain' ),
			'run_insert_failed'              => __( 'The database could not store the run.', 'workflow-captain' ),
			'step_insert_failed'             => __( 'The database could not store the step.', 'workflow-captain' ),
			'workflow_archived_while_paused' => __( 'The workflow was archived while it was paused, so this run stays held. Resume or cancel it here.', 'workflow-captain' ),
		);
		// Permanent SafeHttp errors of add-on actions (the code may carry a prefix of the action, e.g. "webhook:"): the
		// administrator has to change the target or the server, a retry changes nothing (owner decisions 30.11.2026).
		$permanent = array(
			'redirect:cross_origin' => __( 'The target redirects to another address. Enter the target address directly; the message is not sent to a redirected address.', 'workflow-captain' ),
			'transport:no_curl'     => __( 'This server cannot send the request safely (PHP cURL is missing or another plugin answers the request). Ask the host to enable cURL.', 'workflow-captain' ),
			'transport:no_pin'      => __( 'The request was sent without a checked address and was refused.', 'workflow-captain' ),
		);
		foreach ( $permanent as $suffix => $permanent_text ) {
			if ( ! isset( $texts[ $code ] ) && ( $code === $suffix || str_ends_with( $code, ':' . $suffix ) ) ) {
				$texts[ $code ] = $permanent_text;
			}
		}
		if ( 'action_unavailable' === $code ) {
			// An add-on may say what the action needs (contract 0.5.0).
			$texts[ $code ] = ViolationTexts::action_unavailable( (string) ( $context['action_type'] ?? '' ), array( 'where' => 'run' ) + $context, $texts[ $code ] );
		}
		$text = $texts[ $code ] ?? ( str_starts_with( $code, 'exception:' ) ? __( 'Unexpected error in the action.', 'workflow-captain' ) : '' );
		return ( '' === $text ? '' : esc_html( $text ) . ' ' ) . '<code>' . esc_html( $code ) . '</code>';
	}

	/** Name of a node type in the language of the admin ("trigger", "condition", …); unknown types stay as they are. */
	public static function node_type_label( string $type ): string {
		$labels = array(
			'trigger'   => __( 'Trigger', 'workflow-captain' ),
			'action'    => __( 'Action', 'workflow-captain' ),
			'condition' => __( 'If/else', 'workflow-captain' ),
			'delay'     => __( 'Delay', 'workflow-captain' ),
			'end'       => __( 'End', 'workflow-captain' ),
		);
		return $labels[ $type ] ?? $type;
	}

	/**
	 * Outcome of a test run (DryRun::run(), also the test event of the provider page) in words with the code in
	 * brackets (WF-AUD-O-18). Unknown codes are shown as code only.
	 */
	public static function dry_outcome_html( string $outcome ): string {
		$texts = array(
			'succeeded'               => __( 'The run reaches its end.', 'workflow-captain' ),
			'stopped'                 => __( 'A condition stops the run.', 'workflow-captain' ),
			'no_trigger'              => __( 'The flow has no trigger.', 'workflow-captain' ),
			'node_missing'            => __( 'A connection leads to a step that does not exist.', 'workflow-captain' ),
			'condition_field_missing' => __( 'A field used in the condition is missing in the event.', 'workflow-captain' ),
			'action_unavailable'      => __( 'The action is no longer available (add-on or connector inactive).', 'workflow-captain' ),
			/* translators: %d: maximum number of steps of a test run */
			'too_long'                => sprintf( __( 'Stopped after %d steps: the flow is too long or contains a loop.', 'workflow-captain' ), \WorkflowCaptain\Engine\DryRun::MAX_STEPS ),
		);
		$text  = $texts[ $outcome ] ?? '';
		return ( '' === $text ? '' : esc_html( $text ) . ' ' ) . '(<code>' . esc_html( $outcome ) . '</code>)';
	}

	/**
	 * Details of one step of a test run as plain text lines: the result of a condition, the action, the wait and what
	 * an action would write, with translated labels instead of the keys of DryRun (WF-AUD-O-18).
	 *
	 * @param array<string,mixed> $entry One entry of the path of DryRun::run().
	 * @return string[]
	 */
	public static function dry_entry_details( array $entry ): array {
		$detail = array();
		if ( isset( $entry['outcome'] ) ) {
			$results  = array(
				'true'  => __( 'Condition met', 'workflow-captain' ),
				'false' => __( 'Condition not met', 'workflow-captain' ),
				'stop'  => __( 'A condition stops the run.', 'workflow-captain' ),
				'error' => __( 'A field used in the condition is missing in the event.', 'workflow-captain' ),
			);
			$detail[] = $results[ (string) $entry['outcome'] ] ?? (string) $entry['outcome'];
		}
		if ( isset( $entry['action'] ) ) {
			/* translators: %s: key of the action, e.g. core.notify.admin */
			$detail[] = sprintf( __( 'Action: %s', 'workflow-captain' ), (string) $entry['action'] );
		}
		if ( isset( $entry['wait'] ) ) {
			$units = array(
				'minutes' => __( 'min', 'workflow-captain' ),
				'hours'   => __( 'h', 'workflow-captain' ),
				'days'    => __( 'day(s)', 'workflow-captain' ),
				'weeks'   => __( 'week(s)', 'workflow-captain' ),
			);
			$parts = explode( ' ', (string) $entry['wait'], 2 );
			$unit  = $parts[1] ?? '';
			/* translators: %s: duration, e.g. "2 h" */
			$detail[] = sprintf( __( 'Wait: %s', 'workflow-captain' ), trim( $parts[0] . ' ' . ( $units[ $unit ] ?? $unit ) ) );
		}
		$fields = array(
			'subject' => __( 'Subject', 'workflow-captain' ),
			'message' => __( 'Message', 'workflow-captain' ),
			'text'    => __( 'Text', 'workflow-captain' ),
			'tag'     => __( 'Tag', 'workflow-captain' ),
		);
		foreach ( (array) ( $entry['would'] ?? array() ) as $field => $text ) {
			$detail[] = ( $fields[ (string) $field ] ?? (string) $field ) . ' → ' . (string) $text;
		}
		return $detail;
	}

	/**
	 * Context of a reason in the run view for reason_html(): workflow, run, node and, when the node is an action of the
	 * run's version, its action type (contract 0.5.0).
	 *
	 * @param array<string,mixed>      $run     The run.
	 * @param array<string,mixed>|null $version Its published version, or null.
	 */
	public static function reason_context( array $run, ?array $version, string $node ): array {
		$n = '' !== $node && is_array( $version['graph'] ?? null ) ? Graph::node( $version['graph'], $node ) : null;
		return array(
			'action_type' => is_array( $n ) && 'action' === ( $n['type'] ?? '' ) && is_string( $n['action'] ?? null ) ? $n['action'] : '',
			'workflow_id' => (int) ( $run['workflow_id'] ?? 0 ),
			'run_id'      => (int) ( $run['id'] ?? 0 ),
			'node_id'     => $node,
		);
	}

	/**
	 * Node of the last step whose error is $code, '' when none.
	 *
	 * @param array<int,array<string,mixed>> $steps From EngineStore::steps_for_run().
	 */
	public static function error_node( array $steps, string $code ): string {
		$node = '';
		foreach ( $steps as $step ) {
			if ( '' !== $code && (string) ( $step['last_error'] ?? '' ) === $code ) {
				$node = (string) ( $step['node_id'] ?? '' );
			}
		}
		return $node;
	}

	/**
	 * "Test run" in the run view (final review P2-4): the test mode in effect for the run, empty for a live run. An open
	 * run follows the stricter of its start mode and the site's mode now (TestMode::of_run(), recheck P2-G3); a finished
	 * run shows the stricter of the mode it started in and the mode its steps were run in (second recheck P2).
	 *
	 * @param array<string,mixed>            $context Context of the run.
	 * @param array<int,array<string,mixed>> $steps   From EngineStore::steps_for_run().
	 */
	public static function test_run_text( array $context, bool $open = false, array $steps = array() ): string {
		$mode = $open ? \WorkflowCaptain\TestMode::of_run( $context ) : ( $context[ \WorkflowCaptain\TestMode::CONTEXT_KEY ] ?? null );
		foreach ( $steps as $step ) {
			$result = is_array( $step['result'] ?? null ) ? $step['result'] : array();
			if ( 'test_mode' === ( $result['skipped'] ?? null ) ) {
				$mode = \WorkflowCaptain\TestMode::DRY;
			} elseif ( 'redirect' === ( $result['test_mode'] ?? null ) && \WorkflowCaptain\TestMode::DRY !== $mode ) {
				$mode = \WorkflowCaptain\TestMode::REDIRECT;
			}
		}
		if ( \WorkflowCaptain\TestMode::REDIRECT === $mode ) {
			return __( 'Yes: messages go to the test address.', 'workflow-captain' );
		}
		if ( \WorkflowCaptain\TestMode::DRY === $mode ) {
			return __( 'Yes: no step takes effect, steps are only logged.', 'workflow-captain' );
		}
		return '';
	}

	/**
	 * Input fields an add-on action declares for the builder through the optional method builder_fields():
	 * a list of array{key:string,label:string,type?:'text'|'textarea'|'number'|'select'|'versions',help?:string,
	 * default?:string (select: the value in effect when none is stored), options?:array<array{value:string,label:string}>,
	 * labels?:array<string,string> (versions)}.
	 * Anything else is dropped; the server still validates the configuration with validate_config().
	 *
	 * @param array<mixed> $declared Declared fields.
	 * @return array<int,array<string,mixed>>
	 */
	public static function clean_fields( array $declared ): array {
		$out = array();
		foreach ( $declared as $f ) {
			if ( ! is_array( $f ) || ! is_string( $f['key'] ?? null ) || ! preg_match( '/^[a-z][a-z0-9_]{0,63}$/', $f['key'] ) ) {
				continue;
			}
			$type  = in_array( $f['type'] ?? 'text', array( 'text', 'textarea', 'number', 'select', 'versions' ), true ) ? (string) ( $f['type'] ?? 'text' ) : 'text';
			$field = array(
				'key'   => $f['key'],
				'label' => is_string( $f['label'] ?? null ) ? $f['label'] : $f['key'],
				'type'  => $type,
			);
			// Help text and the language versions form (SET-WC-18) were dropped here before, so the editor showed a plain text field.
			if ( is_string( $f['help'] ?? null ) && '' !== $f['help'] ) {
				$field['help'] = $f['help'];
			}
			if ( 'versions' === $type && is_array( $f['labels'] ?? null ) ) {
				$field['labels'] = array_filter( $f['labels'], static fn( $v, $k ): bool => is_string( $v ) && is_string( $k ), ARRAY_FILTER_USE_BOTH );
			}
			if ( 'select' === $type ) {
				$field['options'] = array();
				foreach ( (array) ( $f['options'] ?? array() ) as $o ) {
					if ( is_array( $o ) && is_scalar( $o['value'] ?? null ) ) {
						$field['options'][] = array(
							'value' => (string) $o['value'],
							'label' => is_string( $o['label'] ?? null ) ? $o['label'] : (string) $o['value'],
						);
					}
				}
				if ( is_scalar( $f['default'] ?? null ) && in_array( (string) $f['default'], array_column( $field['options'], 'value' ), true ) ) {
					$field['default'] = (string) $f['default'];
				}
			}
			$out[] = $field;
		}
		return $out;
	}
}
