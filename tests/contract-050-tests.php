<?php
/**
 * Tests of contract 0.5.0 (asked for by Workflow Captain Pro): the filter workflow_captain_action_unavailable_text_v1,
 * the helpers WorkflowCaptain\Api, InboundTriggers::request_id() and the documentation of the contract. Included by
 * tests/run.php, uses its check() and FakeWpdb.
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Admin\ViolationTexts;
use WorkflowCaptain\Admin\WorkflowsPage;
use WorkflowCaptain\Api;
use WorkflowCaptain\Engine\InboundTriggers;
use WorkflowCaptain\Engine\WpdbEngineStore;

echo "\n# Contract 0.5.0\n";

$wfc_c5_root    = dirname( __DIR__ );
$wfc_c5_default = 'Action not available: the provider is missing or not active.';
$wfc_c5_saved   = $GLOBALS['wfc_test_filters']['workflow_captain_action_unavailable_text_v1'] ?? null;

// 1. The filter: default unchanged without a listener.
unset( $GLOBALS['wfc_test_filters']['workflow_captain_action_unavailable_text_v1'] );
check( '0.5.0 without a listener the core text stays as it was, in the rules, the notice and the run view', $wfc_c5_default === ViolationTexts::action_unavailable( 'webhook.send', array( 'where' => 'editor' ) ) && $wfc_c5_default === ViolationTexts::text( 'node:x:unknown_action' ) && str_starts_with( WorkflowsPage::reason_html( 'action_unavailable', array( 'action_type' => 'webhook.send' ) ), 'The action is no longer available (add-on or connector inactive).' ) );

$wfc_c5_calls = array();
add_filter(
	'workflow_captain_action_unavailable_text_v1',
	static function ( $text, $type, $context ) use ( &$wfc_c5_calls ) {
		$wfc_c5_calls[] = array( $text, $type, $context );
		return match ( $type ) {
			'webhook.send' => 'Needs <b>Workflow Captain Pro</b> & a license.',
			'empty.text'   => '   ',
			'not.string'   => array( 'x' ),
			default        => $text,
		};
	}
);
check( '0.5.0 a non-empty string of the filter replaces the text; empty or non-string keeps the default', 'Needs <b>Workflow Captain Pro</b> & a license.' === ViolationTexts::action_unavailable( 'webhook.send' ) && $wfc_c5_default === ViolationTexts::action_unavailable( 'empty.text' ) && $wfc_c5_default === ViolationTexts::action_unavailable( 'not.string' ) && 'Own.' === ViolationTexts::action_unavailable( 'x.y', array(), 'Own.' ) );
$wfc_c5_calls = array();
ViolationTexts::action_unavailable(
	'webhook.send',
	array(
		'where'       => 'bogus',
		'workflow_id' => '7',
		'node_id'     => 'hook',
	)
);
check( '0.5.0 the context always has where (one of editor, notice, run), workflow_id (int) and node_id (string)', array( 'where' => 'notice', 'workflow_id' => 7, 'node_id' => 'hook' ) === ( $wfc_c5_calls[0][2] ?? null ) && 'webhook.send' === ( $wfc_c5_calls[0][1] ?? null ) && $wfc_c5_default === ( $wfc_c5_calls[0][0] ?? null ) );

// Notice of the last check: the node's action type and context, the text escaped.
$wfc_c5_graph  = array(
	'nodes' => array(
		array( 'id' => 'start', 'type' => 'trigger', 'event' => 'woocommerce.order.paid' ),
		array( 'id' => 'hook', 'type' => 'action', 'action' => 'webhook.send' ),
		array( 'id' => 'other', 'type' => 'action', 'action' => 'n8n.send' ),
	),
	'edges' => array(),
);
$wfc_c5_calls  = array();
$wfc_c5_notice = WorkflowsPage::violation_notice( array( 'node:hook:unknown_action', 'node:other:unknown_action' ), $wfc_c5_graph, 12, 'publish' );
check( '0.5.0 notice: the filtered text is escaped, the code stays, another action keeps the core text', str_contains( $wfc_c5_notice, 'Needs &lt;b&gt;Workflow Captain Pro&lt;/b&gt; &amp; a license. <code>unknown_action</code>' ) && ! str_contains( $wfc_c5_notice, '<b>' ) && str_contains( $wfc_c5_notice, esc_html( $wfc_c5_default ) . ' <code>unknown_action</code>' ) );
check( '0.5.0 notice: the filter gets where notice, the workflow and the node', array( 'where' => 'notice', 'workflow_id' => 12, 'node_id' => 'hook' ) === ( $wfc_c5_calls[0][2] ?? null ) && 'n8n.send' === ( $wfc_c5_calls[1][1] ?? null ) );

// Editor: per node whose action is not registered, with where editor.
$wfc_c5_calls = array();
$wfc_c5_ed    = WorkflowsPage::unavailable_actions(
	array(
		'id'    => 5,
		'draft' => $wfc_c5_graph,
	),
	array( 'n8n.send', 'notify.admin' )
);
check( '0.5.0 editor: a text per node whose action is not registered, with its action; none gives an empty object', is_array( $wfc_c5_ed ) && array( 'hook' ) === array_keys( $wfc_c5_ed ) && 'webhook.send' === $wfc_c5_ed['hook']['action'] && 'Needs <b>Workflow Captain Pro</b> & a license.' === $wfc_c5_ed['hook']['text'] && array( 'where' => 'editor', 'workflow_id' => 5, 'node_id' => 'hook' ) === ( $wfc_c5_calls[0][2] ?? null ) && WorkflowsPage::unavailable_actions( null, array() ) instanceof \stdClass );
$wfc_c5_src = (string) file_get_contents( $wfc_c5_root . '/src/Admin/WorkflowsPage.php' );
check( '0.5.0 editor: the builder gets the texts as noAction and shows them as text only', str_contains( $wfc_c5_src, "'noAction'   => self::unavailable_actions(" ) && str_contains( (string) file_get_contents( $wfc_c5_root . '/assets/js/builder.js' ), "( this.config.noAction || {} )[ n.id ]" ) );

// Run view: the reason action_unavailable with the step's action and the run.
$wfc_c5_calls = array();
$wfc_c5_ctx   = WorkflowsPage::reason_context(
	array(
		'id'          => 44,
		'workflow_id' => 5,
	),
	array( 'graph' => $wfc_c5_graph ),
	'hook'
);
$wfc_c5_run   = WorkflowsPage::reason_html( 'action_unavailable', $wfc_c5_ctx );
check( '0.5.0 run view: the reason uses the filtered text, escaped, with the code', 'Needs &lt;b&gt;Workflow Captain Pro&lt;/b&gt; &amp; a license. <code>action_unavailable</code>' === $wfc_c5_run );
check(
	'0.5.0 run view: the filter gets where run, the run, the workflow, the node and the core text of the run view',
	array(
		'where'       => 'run',
		'workflow_id' => 5,
		'node_id'     => 'hook',
		'run_id'      => 44,
	) === ( $wfc_c5_calls[0][2] ?? null ) && 'The action is no longer available (add-on or connector inactive).' === ( $wfc_c5_calls[0][0] ?? null )
);
check( '0.5.0 run view: a node that is no action gives no action type; other reasons are not filtered', '' === WorkflowsPage::reason_context( array( 'id' => 1 ), array( 'graph' => $wfc_c5_graph ), 'start' )['action_type'] && '' === WorkflowsPage::reason_context( array( 'id' => 1 ), null, 'hook' )['action_type'] && 'The email could not be handed to the mail system. <code>mail_failed</code>' === WorkflowsPage::reason_html( 'mail_failed', $wfc_c5_ctx ) );
check(
	'0.5.0 run view: the reason of the run names the node of the last step with that error',
	'hook' === WorkflowsPage::error_node(
		array(
			array(
				'node_id'    => 'a',
				'last_error' => 'mail_failed',
			),
			array(
				'node_id'    => 'hook',
				'last_error' => 'action_unavailable',
			),
		),
		'action_unavailable'
	) && '' === WorkflowsPage::error_node( array(), 'action_unavailable' )
);

if ( null === $wfc_c5_saved ) {
	unset( $GLOBALS['wfc_test_filters']['workflow_captain_action_unavailable_text_v1'] );
} else {
	$GLOBALS['wfc_test_filters']['workflow_captain_action_unavailable_text_v1'] = $wfc_c5_saved;
}

// 2. WorkflowCaptain\Api.
$wfc_c5_db = new FakeWpdb( FakeWpdb::memory(), 'wp_' );
$wfc_c5_db->create_tables();
$wfc_c5_db->create_engine_tables();
$wfc_c5_store = new WpdbEngineStore( $wfc_c5_db );
$wfc_c5_id    = $wfc_c5_store->create_workflow( 'Order <paid>', $wfc_c5_graph, '2026-12-07 10:00:00' );
Api::use_store( $wfc_c5_store );
check( '0.5.0 Api::workflow_name(): the name of an existing workflow (draft), null for a missing one or an ID below 1', 'Order <paid>' === Api::workflow_name( $wfc_c5_id ) && null === Api::workflow_name( $wfc_c5_id + 100 ) && null === Api::workflow_name( 0 ) && null === Api::workflow_name( -3 ) );
Api::use_store( null );
check( '0.5.0 Api::run_url(): the run view of the core (slug constant), the list for an ID below 1', 'https://example.test/wp-admin/admin.php?page=' . WorkflowsPage::SLUG_RUNS . '&run=17' === Api::run_url( 17 ) && WorkflowsPage::url( WorkflowsPage::SLUG_RUNS ) === Api::run_url( 0 ) );
$wfc_c5_sig = static function ( string $method ): string {
	$m = new ReflectionMethod( Api::class, $method );
	$p = $m->getParameters()[0];
	return ( $m->isStatic() && $m->isPublic() ? 'public static ' : '' ) . $method . '( ' . $p->getType() . ' $' . $p->getName() . ' ): ' . $m->getReturnType();
};
check( '0.5.0 Api has exactly the documented signatures and no license logic', 'public static workflow_name( int $id ): ?string' === $wfc_c5_sig( 'workflow_name' ) && 'public static run_url( int $run_id ): string' === $wfc_c5_sig( 'run_url' ) && 0 === preg_match( '/licen[cs]e|entitle/i', (string) file_get_contents( $wfc_c5_root . '/src/Api.php' ) ) );

// 3. InboundTriggers::request_id(): from connection, time and nonce; valid for event().
$wfc_c5_rid = InboundTriggers::request_id( 'n8n-in', 1765100000, 'abcdefghijklmnop' );
check( '0.5.0 request_id(): "in-" and 40 hex characters, stable for the same call, different per connection, time or nonce', 1 === preg_match( '/^in-[0-9a-f]{40}$/', (string) $wfc_c5_rid ) && InboundTriggers::request_id( 'n8n-in', 1765100000, 'abcdefghijklmnop' ) === $wfc_c5_rid && InboundTriggers::request_id( 'n8n-other', 1765100000, 'abcdefghijklmnop' ) !== $wfc_c5_rid && InboundTriggers::request_id( 'n8n-in', 1765100001, 'abcdefghijklmnop' ) !== $wfc_c5_rid && InboundTriggers::request_id( 'n8n-in', 1765100000, 'abcdefghijklmnoq' ) !== $wfc_c5_rid );
check( '0.5.0 request_id(): null for an empty connection or nonce or a time below 1', null === InboundTriggers::request_id( '', 1765100000, 'abcdefghijklmnop' ) && null === InboundTriggers::request_id( 'n8n-in', 0, 'abcdefghijklmnop' ) && null === InboundTriggers::request_id( 'n8n-in', 1765100000, '' ) );
$wfc_c5_decl = array(
	'crm_lead' => array(
		'label'  => 'Lead',
		'fields' => array( 'lead_id' => 'integer' ),
	),
);
$wfc_c5_ev   = InboundTriggers::event( 'crm_lead', array( 'lead_id' => 7 ), (string) $wfc_c5_rid, $wfc_c5_decl );
check( '0.5.0 request_id() is accepted by event() as subject and discriminator; an own ID of the add-on stays valid', is_array( $wfc_c5_ev ) && $wfc_c5_rid === $wfc_c5_ev['discriminator'] && $wfc_c5_rid === $wfc_c5_ev['subject']['id'] && is_array( InboundTriggers::event( 'crm_lead', array(), 'pro-capture-1234', $wfc_c5_decl ) ) );

// 4.-6. Documentation of the contract.
$wfc_c5_sdk  = (string) file_get_contents( $wfc_c5_root . '/docs/SDK.md' );
$wfc_c5_spec = (string) file_get_contents( $wfc_c5_root . '/docs/SPEC-suite-events.md' );
$wfc_c5_n8n  = (string) file_get_contents( $wfc_c5_root . '/docs/n8n/README.md' );
$wfc_c5_comp = (string) file_get_contents( $wfc_c5_root . '/docs/KOMPATIBILITAET.md' );
check( '0.5.0 SDK: the filter in the hook table with plugin 0.3.0 and contract 0.5.0', 1 === preg_match( '/^\| `workflow_captain_action_unavailable_text_v1` \| Filter \| 0\.3\.0 \(0\.5\.0\) \|/m', $wfc_c5_sdk ) );
check( '0.5.0 SDK: "Seit 0.5.0" with the version_compare hint, the Api signatures, request_id() and the test-mode rule', str_contains( $wfc_c5_sdk, 'Seit `0.5.0`' ) && str_contains( $wfc_c5_sdk, "version_compare( WORKFLOW_CAPTAIN_CONTRACT_VERSION, '0.5.0', '>=' )" ) && str_contains( $wfc_c5_sdk, 'Api::workflow_name( int $id ): ?string' ) && str_contains( $wfc_c5_sdk, 'Api::run_url( int $run_id ): string' ) && str_contains( $wfc_c5_sdk, 'InboundTriggers::request_id( string $connection, int $timestamp, string $nonce ): ?string' ) && str_contains( $wfc_c5_sdk, 'TestMode::mode()' ) && str_contains( $wfc_c5_sdk, 'R-4.18a' ) );
check( '0.5.0 spec: 3.1 row, R-13.7 history, the Nachtrag row and the rule R-4.18a on the test mode', str_contains( $wfc_c5_spec, '| `0.5.0` (früher `0.4.2`,' ) && str_contains( $wfc_c5_spec, '`WORKFLOW_CAPTAIN_CONTRACT_VERSION` = `0.5.0`' ) && 1 === preg_match( '/^\| 1\.0\.0 \(Nachtrag\) \| 07\.12\.2026 \|.*`0\.5\.0`/m', $wfc_c5_spec ) && 1 === preg_match( '/^- R-4\.18a .*MÜSSEN.*TestMode::mode\(\)/m', $wfc_c5_spec ) );
check( '0.5.0 KOMPATIBILITAET names contract 0.5.0', str_contains( $wfc_c5_comp, '`WORKFLOW_CAPTAIN_CONTRACT_VERSION` = `0.5.0`' ) && str_contains( $wfc_c5_comp, '0.5.0 = ' ) );
check( '0.5.0 n8n README: request headers and body, the constant of Pro and the answer "duplicate"', str_contains( $wfc_c5_n8n, 'X-Workflow-Captain-Signature' ) && str_contains( $wfc_c5_n8n, 'X-Workflow-Captain-Trigger' ) && str_contains( $wfc_c5_n8n, '{"data":' ) && str_contains( $wfc_c5_n8n, 'WORKFLOW_CAPTAIN_PRO_HOOK_SITE_<Blog-ID>__<KEY>_<FELD>' ) && str_contains( $wfc_c5_n8n, '"duplicate"' ) );
