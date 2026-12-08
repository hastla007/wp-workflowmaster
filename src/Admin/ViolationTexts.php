<?php
/**
 * Readable sentences for the codes that block saving, importing or publishing a workflow (final review P5-2): graph
 * rules (Graph), conditions (Conditions), schedules (Schedule), the settings of the core actions, the import format
 * (Transfer) and the publishing checks (Workflows). The publish notice and the editor (builder.js) show these texts;
 * the code itself stays visible next to it for support. A code without a text (e.g. of an add-on action) is shown as
 * it is.
 *
 * @package WorkflowCaptain
 */

namespace WorkflowCaptain\Admin;

use WorkflowCaptain\Engine\Actions\NotifyUser;
use WorkflowCaptain\Engine\Conditions;
use WorkflowCaptain\Engine\Graph;

defined( 'ABSPATH' ) || exit;

final class ViolationTexts {

	/** Code (without the "node:<id>:" prefix) => sentence. */
	public static function rules(): array {
		return array(
			// Graph.
			'graph:invalid'                   => __( 'The flow is not a valid workflow: nodes and connections are missing.', 'workflow-captain' ),
			'graph:not_json'                  => __( 'The flow is not valid JSON.', 'workflow-captain' ),
			'graph:invalid_node_id'           => __( 'A node has no valid ID (1 to 64 letters, digits, _ or -).', 'workflow-captain' ),
			/* translators: %d: maximum number of nodes */
			'graph:too_many_nodes'            => sprintf( __( 'The workflow has more than %d nodes.', 'workflow-captain' ), Graph::MAX_NODES ),
			'graph:needs_exactly_one_trigger' => __( 'A workflow needs exactly one trigger.', 'workflow-captain' ),
			'graph:edge_to_unknown_node'      => __( 'A connection leads to a node that does not exist.', 'workflow-captain' ),
			'graph:cycle'                     => __( 'The flow contains a loop: a step leads back to an earlier step.', 'workflow-captain' ),
			// Nodes.
			'duplicate_id'                    => __( 'Another node has the same ID.', 'workflow-captain' ),
			'unknown_type'                    => __( 'Unknown kind of node.', 'workflow-captain' ),
			'invalid_event'                   => __( 'The trigger has no valid event.', 'workflow-captain' ),
			'provider_unavailable'            => __( 'No active plugin delivers this event. Activate the plugin or choose another trigger.', 'workflow-captain' ),
			'invalid_serialize'               => __( '“Runs one after another” has an invalid value.', 'workflow-captain' ),
			'unknown_action'                  => __( 'Action not available: the provider is missing or not active.', 'workflow-captain' ),
			'invalid_missing_mode'            => __( '“If a field is missing” has an invalid value.', 'workflow-captain' ),
			'invalid_delay'                   => __( 'Enter a duration from 1 to 1000 and a unit.', 'workflow-captain' ),
			'trigger_has_incoming_edge'       => __( 'The trigger must not have an incoming connection.', 'workflow-captain' ),
			'branch_needs_then_or_else'       => __( 'Each connection of an if/else node must be “then” or “else”.', 'workflow-captain' ),
			'branch_only_on_condition'        => __( 'Only an if/else node has “then” and “else” connections.', 'workflow-captain' ),
			'end_has_outgoing_edge'           => __( 'An end has no output.', 'workflow-captain' ),
			'needs_one_then_and_one_else'     => __( 'An if/else node needs exactly one “then” and one “else” connection.', 'workflow-captain' ),
			'needs_exactly_one_outgoing_edge' => __( 'The output is not connected, or there is more than one. Connect exactly one next step or close it with “End”.', 'workflow-captain' ),
			'unreachable'                     => __( 'Not connected to the trigger.', 'workflow-captain' ),
			// Conditions.
			'condition:invalid_group'         => __( 'A group is empty or has no operator.', 'workflow-captain' ),
			'condition:too_deep'              => __( 'Groups are nested too deeply: a group must not contain another group.', 'workflow-captain' ),
			/* translators: %d: maximum number of rules */
			'condition:too_many_rules'        => sprintf( __( 'Too many rules (at most %d).', 'workflow-captain' ), Conditions::MAX_RULES ),
			'condition:invalid_field'         => __( 'A rule has no valid field.', 'workflow-captain' ),
			'condition:invalid_operator'      => __( 'A rule has no valid operator.', 'workflow-captain' ),
			'condition:list_expected'         => __( 'For “in list”, enter values separated by commas.', 'workflow-captain' ),
			'condition:number_expected'       => __( 'Enter a number for >, ≥, < and ≤.', 'workflow-captain' ),
			'condition:scalar_expected'       => __( 'A rule needs a single value.', 'workflow-captain' ),
			// Schedule.
			'schedule:missing'                => __( 'The schedule is missing.', 'workflow-captain' ),
			'schedule:invalid_frequency'      => __( 'Schedule: choose daily, weekly or monthly.', 'workflow-captain' ),
			'schedule:invalid_time'           => __( 'Schedule: enter the time as HH:MM.', 'workflow-captain' ),
			'schedule:invalid_weekday'        => __( 'Schedule: choose a weekday.', 'workflow-captain' ),
			'schedule:invalid_day'            => __( 'Schedule: enter a day of the month from 1 to 28.', 'workflow-captain' ),
			// Settings of the core actions.
			'to:invalid'                      => __( 'Recipients: choose the site address, a capability from the list or a role released under Settings → Notifications.', 'workflow-captain' ),
			'tag:invalid'                     => __( 'Tag: use 1 to 64 lowercase letters, digits, _ or -, starting with a letter or digit.', 'workflow-captain' ),
			'user_field:invalid'              => __( 'User: enter actor_user_id or an event field that ends in user_id, e.g. data.customer_user_id.', 'workflow-captain' ),
			'purpose:invalid'                 => __( 'Kind of message: choose transaction or promotional.', 'workflow-captain' ),
			'versions:invalid'                => __( 'Language versions: each version needs a language and has only a subject and a message.', 'workflow-captain' ),
			/* translators: %d: maximum number of language versions */
			'versions:too_many'               => sprintf( __( 'Language versions: at most %d.', 'workflow-captain' ), NotifyUser::MAX_VERSIONS ),
			'versions:invalid_locale'         => __( 'Language versions: a language is not valid. Use a locale such as de_DE or de.', 'workflow-captain' ),
			// Import and publishing.
			'import:too_large'                => __( 'The file is too large to import.', 'workflow-captain' ),
			'import:not_json'                 => __( 'The file is not valid JSON.', 'workflow-captain' ),
			'import:unknown_format'           => __( 'The file is not a workflow exported from Workflow Captain.', 'workflow-captain' ),
			'import:unsupported_version'      => __( 'The file comes from a newer version of Workflow Captain. Update the plugin first.', 'workflow-captain' ),
			'import:graph_missing'            => __( 'The file contains no flow (nodes and connections).', 'workflow-captain' ),
			'template:unknown'                => __( 'This template does not exist.', 'workflow-captain' ),
			'workflow:not_found'              => __( 'The workflow no longer exists.', 'workflow-captain' ),
			'workflow:network'                => __( 'This entry belongs to runs from another site of the network and cannot be changed here.', 'workflow-captain' ),
		);
	}

	/**
	 * The sentence for a code, or null when there is none. Accepts codes with the "node:<id>:" prefix. Text fields
	 * (subject, message, note and those of a language version) share one sentence per rule with the field's name.
	 */
	public static function text( string $code ): ?string {
		$rule  = self::rule( $code );
		$rules = self::rules();
		if ( isset( $rules[ $rule ] ) ) {
			return $rules[ $rule ];
		}
		if ( 1 === preg_match( '/^permission:([a-z0-9_]+)$/', $rule, $m ) ) {
			/* translators: %s: capability, e.g. activate_workflows */
			return sprintf( __( 'You lack the capability %s that publishing this workflow needs.', 'workflow-captain' ), $m[1] );
		}
		if ( 1 !== preg_match( '/^(?:versions\.([A-Za-z_]{2,6})\.)?(subject|message|text):(required|too_long|unknown_modifier|invalid_modifier|user_id_placeholder)$/', $rule, $m ) ) {
			return null;
		}
		$names = array(
			'subject' => __( 'Subject', 'workflow-captain' ),
			'message' => __( 'Message', 'workflow-captain' ),
			'text'    => __( 'Note', 'workflow-captain' ),
		);
		/* translators: 1: field name (Subject or Message), 2: locale, e.g. de_DE */
		$field = '' === $m[1] ? $names[ $m[2] ] : sprintf( __( '%1$s of the language version %2$s', 'workflow-captain' ), $names[ $m[2] ], $m[1] );
		$texts = array(
			/* translators: %s: field name */
			'required'            => __( '%s is empty.', 'workflow-captain' ),
			/* translators: %s: field name */
			'too_long'            => __( '%s is too long.', 'workflow-captain' ),
			/* translators: %s: field name */
			'unknown_modifier'    => __( '%s contains an unknown modifier. Allowed are |date, |day, |number and |money.', 'workflow-captain' ),
			/* translators: %s: field name */
			'invalid_modifier'    => __( '%s contains a modifier with an invalid value, e.g. use |number:2 or |money:EUR.', 'workflow-captain' ),
			/* translators: %s: field name (Note) */
			'user_id_placeholder' => __( '%s must not contain a user ID ({{data.…user_id}}): the note stays on the object even after that person has their data deleted.', 'workflow-captain' ),
		);
		return sprintf( $texts[ $m[3] ], $field );
	}

	/** Places where the core shows that an action is not available (filter workflow_captain_action_unavailable_text_v1). */
	const UNAVAILABLE_WHERE = array( 'editor', 'notice', 'run' );

	/**
	 * The sentence that an action is not available, at one place of the admin (contract 0.5.0): by default the core's
	 * sentence for that place ($fallback, else the one of the rule unknown_action). An add-on may replace it, e.g. to
	 * name what the action needs; only a non-empty string is used. The result is plain text: callers escape it.
	 *
	 * @param string              $action_type Key of the action, e.g. "webhook.send"; may be empty when unknown.
	 * @param array<string,mixed> $context     where ('editor', 'notice' or 'run'), workflow_id (int, 0 when unknown),
	 *                                         node_id (string, '' when unknown), run_id (int, only where 'run').
	 * @param string|null         $fallback    The core's sentence for that place; null for the one of unknown_action.
	 */
	public static function action_unavailable( string $action_type, array $context = array(), ?string $fallback = null ): string {
		$text    = $fallback ?? self::rules()['unknown_action'];
		$context = array(
			'where'       => in_array( $context['where'] ?? '', self::UNAVAILABLE_WHERE, true ) ? (string) $context['where'] : 'notice',
			'workflow_id' => max( 0, (int) ( $context['workflow_id'] ?? 0 ) ),
			'node_id'     => is_string( $context['node_id'] ?? null ) ? $context['node_id'] : '',
		) + ( isset( $context['run_id'] ) ? array( 'run_id' => max( 0, (int) $context['run_id'] ) ) : array() );
		if ( ! function_exists( 'apply_filters' ) ) {
			return $text;
		}
		/**
		 * Text that an action is not available (its provider is missing or not active), in the editor, the notice of
		 * the last check and the run view. Only a non-empty string is used; the core escapes it on output.
		 *
		 * @since 0.3.0 (contract 0.5.0)
		 * @param string $text        Default text of the core for that place.
		 * @param string $action_type Key of the action (may be empty).
		 * @param array  $context     where ('editor'|'notice'|'run'), workflow_id (0 when unknown), node_id ('' when unknown), run_id (where 'run').
		 */
		$filtered = apply_filters( 'workflow_captain_action_unavailable_text_v1', $text, $action_type, $context );
		return is_string( $filtered ) && '' !== trim( $filtered ) ? $filtered : $text;
	}

	/** The code without its "node:<id>:" prefix. */
	public static function rule( string $code ): string {
		return 1 === preg_match( '/^node:[A-Za-z0-9_-]{1,64}:(.+)$/', $code, $m ) ? $m[1] : $code;
	}

	/** The node ID of a "node:<id>:<rule>" code, else null. */
	public static function node( string $code ): ?string {
		return 1 === preg_match( '/^node:([A-Za-z0-9_-]{1,64}):.+$/', $code, $m ) ? $m[1] : null;
	}

	/**
	 * Texts for the codes of the last check, keyed by the code as the editor gets it per node (without the prefix).
	 *
	 * @param mixed $codes
	 * @return array<string,string>
	 */
	public static function for_codes( $codes ): array {
		$out = array();
		foreach ( (array) $codes as $code ) {
			if ( ! is_string( $code ) ) {
				continue;
			}
			$text = self::text( $code );
			if ( null !== $text ) {
				$out[ self::rule( $code ) ] = $text;
			}
		}
		return $out;
	}
}
