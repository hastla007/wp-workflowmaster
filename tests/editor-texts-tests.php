<?php
/**
 * Tests of the final review findings P5-2 (sentences instead of codes when publishing) and P2-3 (example of a new
 * workflow): included by tests/run.php, uses its check() and engine_site().
 *
 * @package WorkflowCaptain
 */

use WorkflowCaptain\Admin\ViolationTexts;
use WorkflowCaptain\Admin\WorkflowsPage;
use WorkflowCaptain\Engine\Graph;

echo "\n# Final review P5-2 / P2-3 editor texts\n";

// Every literal code the engine, the core actions, the import and the templates page produce has a sentence.
$wfc_codes = array();
$wfc_src   = array_merge( glob( WORKFLOW_CAPTAIN_PATH . 'src/Engine/*.php' ), glob( WORKFLOW_CAPTAIN_PATH . 'src/Engine/Actions/*.php' ), array( WORKFLOW_CAPTAIN_PATH . 'src/Admin/TemplatesPage.php', WORKFLOW_CAPTAIN_PATH . 'src/Admin/WorkflowsPage.php' ) );
foreach ( $wfc_src as $wfc_file ) {
	$wfc_php = (string) file_get_contents( $wfc_file );
	preg_match_all( "/'((?:graph|import|schedule|condition|to|tag|user_field|purpose|versions|workflow|template):[a-z_]+)'/", $wfc_php, $wfc_m );
	$wfc_codes = array_merge( $wfc_codes, $wfc_m[1] );
	// Rules of a node: 'node:' . $id . ':rule' in Graph and Workflows.
	preg_match_all( "/\\\$(?:id|to|from|trigger\\['id'\\]) \\. ':([a-z_]+)'/", $wfc_php, $wfc_m );
	$wfc_codes = array_merge( $wfc_codes, $wfc_m[1] );
}
$wfc_codes   = array_values( array_unique( $wfc_codes ) );
$wfc_missing = array_values( array_filter( $wfc_codes, static fn( $c ) => null === ViolationTexts::text( $c ) ) );
check( 'P5-2 the scan finds the codes of Graph, Schedule, Conditions, Transfer and the core actions', count( $wfc_codes ) >= 40 && in_array( 'graph:cycle', $wfc_codes, true ) && in_array( 'unreachable', $wfc_codes, true ) && in_array( 'provider_unavailable', $wfc_codes, true ) && in_array( 'to:invalid', $wfc_codes, true ) && in_array( 'import:not_json', $wfc_codes, true ) );
check( 'P5-2 every code has a sentence: ' . implode( ', ', $wfc_missing ), array() === $wfc_missing );

check( 'P5-2 a node code is read without its prefix', ViolationTexts::text( 'node:mail:to:invalid' ) === WorkflowsPage::violation_text( 'to:invalid' ) && str_starts_with( (string) WorkflowsPage::violation_text( 'to:invalid' ), 'Recipients:' ) );
check( 'P5-2 text fields share one sentence per rule with the field name', 'Subject is empty.' === WorkflowsPage::violation_text( 'node:m:subject:required' ) && 'Note is too long.' === WorkflowsPage::violation_text( 'node:n:text:too_long' ) && str_starts_with( (string) WorkflowsPage::violation_text( 'node:m:message:unknown_modifier' ), 'Message contains an unknown modifier' ) );
check( 'P5-2 a field of a language version names the language', str_starts_with( (string) WorkflowsPage::violation_text( 'node:m:versions.de_DE.message:invalid_modifier' ), 'Message of the language version de_DE contains' ) );
check( 'P5-2 a missing capability names it', str_contains( (string) WorkflowsPage::violation_text( 'permission:activate_workflows' ), 'activate_workflows' ) );
check( 'P5-2 an unknown code has no sentence', null === WorkflowsPage::violation_text( 'node:m:addon:odd' ) && null === WorkflowsPage::violation_text( 'subject:other' ) );
check( 'P5-2 texts for the editor are keyed by the code without the node prefix', array( 'to:invalid', 'graph:cycle' ) === array_keys( ViolationTexts::for_codes( array( 'node:mail:to:invalid', 'graph:cycle', 'node:mail:addon:odd', 7 ) ) ) );

$wfc_graph  = array(
	'nodes' => array(
		array( 'id' => 'start', 'type' => 'trigger', 'event' => 'woocommerce.order.paid' ),
		array( 'id' => 'mail', 'type' => 'action', 'action' => 'notify.admin', 'config' => array( 'to' => 'nope' ) ),
	),
	'edges' => array(),
);
$wfc_notice = WorkflowsPage::violation_notice( array( 'node:mail:to:invalid', 'graph:cycle', 'node:mail:addon:<odd>', 'node:gone:unreachable' ), $wfc_graph, 12, 'publish' );
check( 'P5-2 the notice names the node and its kind, the sentence and the code', str_contains( $wfc_notice, 'Node “mail” (Action notify.admin):' ) && str_contains( $wfc_notice, 'Recipients: choose the site address' ) && str_contains( $wfc_notice, '<code>to:invalid</code>' ) && str_contains( $wfc_notice, 'The workflow cannot be published like this:' ) );
check( 'P5-2 the notice links to the node in the editor', str_contains( $wfc_notice, 'edit=12&amp;select=mail' ) && str_contains( $wfc_notice, 'Show in editor' ) );
check( 'P5-2 an unknown code stays a code (escaped), a node no longer in the draft gets no link', str_contains( $wfc_notice, '<code>node:mail:addon:&lt;odd&gt;</code>' ) && ! str_contains( $wfc_notice, 'select=gone' ) && str_contains( $wfc_notice, 'Node “gone”:' ) );
check( 'P5 N1 the link carries the node for builder.js and names it for screen readers', str_contains( $wfc_notice, '<a data-wfc-select="mail" href=' ) && str_contains( $wfc_notice, 'Show in editor<span class="screen-reader-text"> (node mail)</span></a>' ) );
$wfc_check = WorkflowsPage::draft_check( array( 'draft' => $wfc_graph ), engine_site()->actions );
check( 'P5 N1 opened anew, "Show in editor" checks the draft again: node codes as in the notice; no workflow gives none', is_array( $wfc_check ) && in_array( 'to:invalid', (array) ( WorkflowsPage::node_violations( $wfc_check )['mail'] ?? array() ), true ) && null === WorkflowsPage::draft_check( null, engine_site()->actions ) );
check( 'P5-2 the heading fits save and a failed import', str_contains( WorkflowsPage::violation_notice( array( 'graph:cycle' ), null, 3, 'save' ), 'Saved as draft.' ) && str_contains( WorkflowsPage::violation_notice( array( 'import:not_json' ), null, 0, 'import' ), 'The file could not be imported:' ) && str_contains( WorkflowsPage::violation_notice( array( 'import:not_json' ), null, 0, 'import' ), 'The file is not valid JSON.' ) );
check( 'P5-2 the notice is no longer a list of bare codes in the source', ! str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/WorkflowsPage.php' ), "echo '<li><code>' . esc_html( (string) \$code ) . '</code></li>';" ) );
$wfc_admin = new \WorkflowCaptain\Engine\Actions\NotifyAdmin( new FakeDirectory() );
$wfc_to    = array_values( array_filter( $wfc_admin->builder_fields(), static fn( $f ) => 'to' === $f['key'] ) )[0];
check( 'P5-2 the field "Recipients" has a help text and shows the default', '' !== ( $wfc_to['help'] ?? '' ) && 'site_admin' === ( $wfc_to['default'] ?? '' ) && 'site_admin' === ( WorkflowsPage::clean_fields( array( $wfc_to ) )[0]['default'] ?? '' ) );

// P2-3: the example of a new workflow is English, uses an available trigger and is valid.
$wfc_e = engine_site();
foreach ( array( array( 'woocommerce.order.paid', 'wordpress.user.registered' ), array( 'wordpress.user.registered' ), array( 'form.entry.created' ) ) as $wfc_events ) {
	$wfc_g = WorkflowsPage::default_graph( $wfc_events );
	check( 'P2-3 the example of a new workflow uses an available trigger (' . $wfc_events[0] . ') and is valid', $wfc_events[0] === Graph::trigger( $wfc_g )['event'] && array() === Graph::violations( $wfc_g, $wfc_e->actions ) );
	$wfc_json = (string) json_encode( $wfc_g, JSON_UNESCAPED_UNICODE );
	check( 'P2-3 the example is English and writes the time with a modifier (' . $wfc_events[0] . ')', 1 !== preg_match( '/Einlass|eingecheckt|wurde|[äöüß]/u', $wfc_json ) && str_contains( $wfc_json, '{{occurred_at|date}}' ) && ! str_contains( $wfc_json, '{{occurred_at}}' ) );
}
check( 'P2-3 the editor builds the example through default_graph(), not from a fixed text', ! str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/WorkflowsPage.php' ), 'pass.ticket.checked_in' ) );

// P2-7: help and readme say that bank transfer and cash on delivery never fire "Order paid".
$wfc_help = implode( ' ', array_merge( ...array_values( \WorkflowCaptain\Admin\HelpPage::sections() ) ) );
check( 'P2-7 the help names the status change for bank transfer and cash on delivery', str_contains( $wfc_help, 'cash on delivery never fire it' ) && str_contains( $wfc_help, 'data.to_status = processing' ) );
check( 'P2-7 the readme says the same', str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'readme.txt' ), 'cash on delivery never fire it' ) && str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'docs/readme-de.txt' ), 'Nachnahme lösen es nie aus' ) );
check( 'P2-2 the editor hint names the modifiers |money and |date', str_contains( (string) file_get_contents( WORKFLOW_CAPTAIN_PATH . 'src/Admin/WorkflowsPage.php' ), '{{data.total_minor|money}} for an amount' ) );
