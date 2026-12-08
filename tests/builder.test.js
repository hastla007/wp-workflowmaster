/**
 * Browser test of assets/js/builder.js (headless Chromium via Playwright).
 *
 *   node tests/builder.test.js
 *
 * Skips with exit 0 when Playwright is not installed.
 */
const path = require( 'path' );
const fs = require( 'fs' );
const os = require( 'os' );
let chromium;
try {
	( { chromium } = require( 'playwright' ) );
} catch ( e ) {
	console.log( 'skip: playwright not installed' );
	process.exit( 0 );
}

const graph = {
	nodes: [
		{ id: 't', type: 'trigger', event: 'pass.ticket.checked_in' },
		{ id: 'mail', type: 'action', action: 'notify.admin', config: { subject: 'Einlass', message: 'x' } },
		{ id: 'e', type: 'end' },
	],
	edges: [ { from: 't', to: 'mail' }, { from: 'mail', to: 'e' } ],
};
const config = {
	actions: [
		{ key: 'notify.admin', label: 'Nachricht an Betreiber', fields: [ { key: 'subject', label: 'Betreff' } ] },
		{ key: 'workflow.tag.set', label: 'Markierung setzen', fields: [ { key: 'tag', label: 'Markierung' } ] },
		{ key: 'notify.user', label: 'Nachricht an Benutzer', fields: [ { key: 'subject', label: 'Betreff' }, { key: 'versions', label: 'Sprachfassungen', type: 'versions', help: 'Optional.', labels: { locale: 'Sprache', subject: 'Betreff', message: 'Text', add: 'Sprachfassung hinzufügen', remove: 'Sprachfassung entfernen', version: 'Sprachfassung', invalid: 'Ungültige Sprache.' } } ] },
	],
	events: [ 'pass.ticket.checked_in', 'pass.order.paid' ],
	fields: { 'pass.ticket.checked_in': { checkin_source: 'string', device_id: 'integer', area_id: 'integer' } },
	coreMails: { 'pass.order.paid': [ { to: 'buyer', to_label: 'Buyer', mail: 'tickets', off: 'cannot be turned off' } ] },
	sources: {
		products: { 'pass-captain': { label: 'Pass Captain', version: '1.4.0', contract: '1.0' }, 'workflow-captain': { label: 'Workflow Captain', version: '0.2.0', contract: '1.0' } },
		events: { 'pass.ticket.checked_in': 'pass-captain', 'pass.order.paid': 'pass-captain', 'workflow.schedule.due': 'workflow-captain' },
		actions: { 'notify.admin': 'workflow-captain', 'workflow.tag.set': 'workflow-captain', 'notify.user': 'workflow-captain' },
	},
	timezone: 'Europe/Berlin',
	locale: 'de-DE',
	focusNode: 'mail',
	// Codes of the last server check: one the builder does not test itself, one it does (shown once, from its own check).
	violations: { mail: [ 'invalid_to', 'needs_exactly_one_outgoing_edge' ] },
	conditions: { maxDepth: 2, maxRules: 20 },
	lastFired: { at: Date.parse( '2026-11-16T06:30:00Z' ), runs: 'admin.php?page=workflow-captain-runs&workflow=3' },
	i18n: {},
};
// Expected next due times, computed by Schedule::upcoming() in PHP (tests/engine-tests.php checks the same cases).
// Conditions::validate() in PHP gives these codes for the same rules (checked when the cases were written).
const R = ( field, operator, value ) => ( { field: field || 'data.a', operator: operator || 'eq', value: undefined === value ? 1 : value } );
const conditionCases = [
	[ { op: 'and', items: [ R() ] }, [] ],
	[ { op: 'and', items: [ R(), { op: 'or', items: [ R( 'type', 'eq', 'x' ), R( 'data.b', 'in', [ 1, 2 ] ) ] } ] }, [] ],
	[ { op: 'and', items: [ { op: 'or', items: [ { op: 'and', items: [ R() ] } ] } ] }, [ 'condition:too_deep' ] ],
	[ { op: 'and', items: [ { op: 'or', items: [] } ] }, [ 'condition:invalid_group' ] ],
	[ { op: 'xor', items: [ R() ] }, [ 'condition:invalid_group' ] ],
	[ { op: 'and', items: [ R( 'data.' ), R( 'data.a', 'gt', '5' ), R( 'data.a', 'in', 'x' ), R( 'data.a', 'eq', [ 1 ] ), R( 'data.a', 'bogus' ) ] }, [ 'condition:invalid_field', 'condition:number_expected', 'condition:list_expected', 'condition:scalar_expected', 'condition:invalid_operator' ] ],
	[ { op: 'and', items: Array.from( { length: 21 }, () => R() ) }, [ 'condition:too_many_rules' ] ],
	[ { op: 'and', items: [ R( 'data.a', 'exists', null ), R( 'actor_user_id', 'eq', null ) ] }, [] ],
];
const scheduleCases = [
	[ { frequency: 'daily', time: '02:30' }, '2026-03-27T12:00:00Z', 'Europe/Berlin', [ '2026-03-28T01:30:00Z', '2026-03-29T01:30:00Z', '2026-03-30T00:30:00Z' ] ],
	[ { frequency: 'daily', time: '02:30' }, '2026-10-24T12:00:00Z', 'Europe/Berlin', [ '2026-10-25T00:30:00Z', '2026-10-26T01:30:00Z', '2026-10-27T01:30:00Z' ] ],
	[ { frequency: 'weekly', time: '07:30', weekday: 1 }, '2026-11-16T08:00:00Z', 'Europe/Berlin', [ '2026-11-23T06:30:00Z', '2026-11-30T06:30:00Z', '2026-12-07T06:30:00Z' ] ],
	[ { frequency: 'monthly', time: '23:15', day: 28 }, '2026-01-30T00:00:00Z', 'America/New_York', [ '2026-03-01T04:15:00Z', '2026-03-29T03:15:00Z', '2026-04-29T03:15:00Z' ] ],
	[ { frequency: 'daily', time: '02:30' }, '2026-03-07T12:00:00Z', 'America/New_York', [ '2026-03-08T07:30:00Z', '2026-03-09T06:30:00Z', '2026-03-10T06:30:00Z' ] ],
	[ { frequency: 'daily', time: '01:30' }, '2026-10-31T12:00:00Z', 'America/New_York', [ '2026-11-01T05:30:00Z', '2026-11-02T06:30:00Z', '2026-11-03T06:30:00Z' ] ],
	[ { frequency: 'weekly', time: '00:00', weekday: 7 }, '2026-04-03T12:00:00Z', 'Australia/Sydney', [ '2026-04-04T13:00:00Z', '2026-04-11T14:00:00Z', '2026-04-18T14:00:00Z' ] ],
	[ { frequency: 'daily', time: '09:00' }, '2026-11-16T08:00:00Z', 'UTC', [ '2026-11-16T09:00:00Z', '2026-11-17T09:00:00Z', '2026-11-18T09:00:00Z' ] ],
	[ { frequency: 'daily', time: '09:00' }, '2026-11-16T08:00:00Z', '+05:30', [ '2026-11-17T03:30:00Z', '2026-11-18T03:30:00Z', '2026-11-19T03:30:00Z' ] ],
	[ { frequency: 'weekly', time: '07:30' }, '2026-11-16T08:00:00Z', 'Europe/Berlin', [] ],
];
const css = 'file://' + path.resolve( __dirname, '../assets/css/builder.css' );
const js = 'file://' + path.resolve( __dirname, '../assets/js/builder.js' );
const html = [
	'<!doctype html><html lang="de"><head><meta charset="utf-8">',
	'<link rel="stylesheet" href="' + css + '"></head><body>',
	'<textarea id="wfc-graph">' + JSON.stringify( graph ) + '</textarea>',
	'<textarea id="wfc-sample">' + JSON.stringify( { data: { device_id: 7 } } ) + '</textarea>',
	'<script>window.workflowCaptainBuilder = ' + JSON.stringify( config ) + ';</script>',
	'<script src="' + js + '"></script></body></html>',
].join( '\n' );

let failures = 0;
function check( label, ok ) {
	console.log( ( ok ? 'ok   ' : 'FAIL ' ) + label );
	if ( ! ok ) {
		failures++;
	}
}

( async () => {
	const browser = await chromium.launch();
	const page = await browser.newPage();
	const errors = [];
	page.on( 'pageerror', ( e ) => errors.push( e.message ) );
	const file = path.join( os.tmpdir(), 'wfc-builder-test-' + process.pid + '.html' );
	fs.writeFileSync( file, html );
	await page.goto( 'file://' + file );
	// Screen reader protocol F7: the live region is in the page before its first message, which comes a moment later.
	check( 'F7 the live region exists at page load and is still empty then', await page.$eval( '[aria-live]', ( x ) => '' === x.textContent ) );
	// announce() empties the region and fills it a moment later: read the final text.
	const liveText = async ( p ) => {
		const pg = p || page;
		await pg.waitForTimeout( 150 );
		await pg.waitForFunction( () => '' !== document.querySelector( '[aria-live]' ).textContent, null, { timeout: 3000 } ).catch( () => {} );
		return pg.$eval( '[aria-live]', ( x ) => x.textContent );
	};
	const graphNow = async () => JSON.parse( await page.$eval( '#wfc-graph', ( t ) => t.value ) );
	const nodeX = async ( id ) => ( await graphNow() ).nodes.find( ( n ) => id === n.id ).x;
	const focused = () => page.evaluate( () => {
		const a = document.activeElement;
		return ( a.getAttribute( 'data-id' ) ? a.tagName.toLowerCase() + '#' + a.getAttribute( 'data-id' ) : a.tagName.toLowerCase() + '.' + ( a.getAttribute( 'class' ) || '' ) );
	} );

	check( 'renders three nodes', 3 === ( await page.$$( '.wfc-node' ) ).length );
	check( 'renders two arrows', 2 === ( await page.$$( '.wfc-edge' ) ).length );

	// Origin and short description on the node, jump from a run step (docs/UI-ENTWUERFE.md, sections 2 and 5)
	check( 'trigger node shows its provider and kind', 'PASS CAPTAIN · TRIGGER' === await page.$eval( '.wfc-node[data-id="t"] .wfc-node-kicker', ( x ) => x.textContent.trim() ) );
	check( 'action node shows its origin', 'WORKFLOW CAPTAIN · ACTION' === await page.$eval( '.wfc-node[data-id="mail"] .wfc-node-kicker', ( x ) => x.textContent.trim() ) );
	check( 'action node shows a short description instead of the ID', 'Einlass' === await page.$eval( '.wfc-node[data-id="mail"] .wfc-node-sub', ( x ) => x.textContent ) && 0 === ( await page.$$( '.wfc-node-id' ) ).length );
	const tipT = await page.$eval( '.wfc-node[data-id="t"] title', ( x ) => x.textContent );
	check( 'node tooltip names the contract version and the ID', tipT.includes( 'Contract 1.0' ) && tipT.includes( 'ID: t' ) );
	check( 'node from the run is marked and selected', 1 === ( await page.$$( '.wfc-node.is-focus.is-selected[data-id="mail"]' ) ).length );
	check( 'jump to the node is announced in the live region', ( await liveText() ).includes( 'Node from the run highlighted' ) );
	check( 'inspector names origin, plugin and contract version', ( await page.$eval( '.wfc-origin', ( x ) => x.textContent ) ).includes( 'Origin: Workflow Captain 0.2.0, Contract 1.0' ) && 1 === ( await page.$$( '.wfc-focus-note' ) ).length );
	check( 'linear view marks the step from the run', 'step' === await page.$eval( '.wfc-linear li.is-focus', ( x ) => x.getAttribute( 'aria-current' ) ) );

	// Warning signs on the node (docs/UI-ENTWUERFE.md, section 3)
	check( 'valid workflow: warning sign only where the last server check reported a code', 1 === ( await page.$$( '.wfc-node-warn-mark' ) ).length && 1 === ( await page.$$( '.wfc-node[data-id="mail"] .wfc-node-warn-mark' ) ).length );
	check( 'server code the builder does not check itself is shown in the inspector, covered codes are not repeated', 1 === ( await page.$$( '.wfc-problems li' ) ).length && ( await page.$eval( '.wfc-problems', ( x ) => x.textContent ) ).includes( 'Reported at the last check: invalid_to' ) );
	for ( const [ rules, want ] of conditionCases ) {
		const got = await page.evaluate( ( r ) => window.WorkflowCaptainBuilder.conditionViolations( r, 2, 20 ), rules );
		check( 'condition check like Conditions::validate(): ' + JSON.stringify( want ), JSON.stringify( want ) === JSON.stringify( got ) );
	}

	// Schedule preview in JavaScript gives the same times as Schedule::upcoming() in PHP, daylight saving included
	for ( const [ sched, now, tz, want ] of scheduleCases ) {
		const got = await page.evaluate( ( [ s, n, z ] ) => window.WorkflowCaptainBuilder.upcoming( s, Date.parse( n ), z, 3 ).map( ( t ) => new Date( t ).toISOString().replace( '.000Z', 'Z' ) ), [ sched, now, tz ] );
		check( 'schedule preview ' + tz + ' ' + JSON.stringify( sched ) + ' from ' + now, JSON.stringify( want ) === JSON.stringify( got ) );
	}

	await page.click( '.wfc-node[data-id="mail"]' );
	await page.click( 'button[data-type="condition"]' );
	let g = await graphNow();
	check( 'palette adds a condition node', g.nodes.some( ( n ) => 'condition' === n.type ) );
	check( 'codes of the last server check are dropped after a change', 0 === ( await page.$$( '.wfc-problems li' ) ).length || ! ( await page.$eval( '.wfc-problems', ( x ) => x.textContent ) ).includes( 'invalid_to' ) );
	const condLabel = await page.$eval( '.wfc-node[data-id="condition1"]', ( x ) => x.getAttribute( 'aria-label' ) );
	check( 'new unconnected condition: warning sign on the node, warning in its name and tooltip', 1 === ( await page.$$( '.wfc-node[data-id="condition1"].has-problem .wfc-node-warn-mark' ) ).length && condLabel.includes( 'Warning:' ) && condLabel.includes( 'Then output is not connected' ) && condLabel.includes( 'Not connected to the trigger' ) && ( await page.$eval( '.wfc-node[data-id="condition1"] title', ( x ) => x.textContent ) ).includes( '⚠ The Else output' ) );
	check( 'warning sign is hidden from screen readers (the name carries it)', 'true' === await page.$eval( '.wfc-node[data-id="condition1"] .wfc-node-warn-mark', ( x ) => x.getAttribute( 'aria-hidden' ) ) );
	check( 'linear view repeats the warning as text', ( await page.$eval( '.wfc-linear li.wfc-unconnected', ( x ) => x.textContent ) ).includes( '⚠ Warning:' ) );
	await page.click( 'button[data-type="trigger"]' );
	check( 'second trigger is refused', 1 === ( await graphNow() ).nodes.filter( ( n ) => 'trigger' === n.type ).length );

	await page.focus( '.wfc-node[data-id="mail"]' );
	await page.keyboard.press( 'c' );
	await page.click( '.wfc-node[data-id="condition1"]' );
	g = await graphNow();
	check( 'keyboard connect replaces the single outgoing edge of an action', 1 === g.edges.filter( ( e ) => 'mail' === e.from ).length && g.edges.some( ( e ) => 'mail' === e.from && 'condition1' === e.to ) );

	await page.click( '.wfc-node[data-id="condition1"]' );
	await page.click( 'text=Connect “then” …' );
	await page.click( '.wfc-node[data-id="e"]' );
	await page.click( 'button[data-type="end"]' );
	await page.click( '.wfc-node[data-id="condition1"]' );
	await page.click( 'text=Connect “else” …' );
	await page.click( '.wfc-node[data-id="end1"]' );
	g = await graphNow();
	check( 'condition has a then and an else edge', g.edges.some( ( e ) => 'condition1' === e.from && 'then' === e.branch && 'e' === e.to ) && g.edges.some( ( e ) => 'condition1' === e.from && 'else' === e.branch && 'end1' === e.to ) );
	check( 'then and else labels are drawn', 2 === ( await page.$$( '.wfc-edge-label' ) ).length );

	await page.focus( '.wfc-node[data-id="e"]' );
	const before = await nodeX( 'e' );
	const historyBefore = await page.evaluate( () => window.workflowCaptainBuilderInstance.history.length );
	await page.evaluate( () => {
		window.wfcNodeE = document.querySelector( '.wfc-node[data-id="e"]' );
	} );
	await page.keyboard.press( 'ArrowRight' );
	await page.keyboard.press( 'ArrowRight' );
	await page.keyboard.press( 'ArrowRight' );
	const moving = await page.evaluate( () => {
		const g = document.querySelector( '.wfc-node[data-id="e"]' );
		const edge = document.querySelector( '.wfc-edge[data-to="e"]' );
		return { same: g === window.wfcNodeE, transform: g.getAttribute( 'transform' ), edge: edge ? edge.getAttribute( 'd' ) : '', focus: document.activeElement === g };
	} );
	const yE = ( await graphNow() ).nodes.find( ( n ) => 'e' === n.id ).y;
	check( 'O-13 arrow keys move the node at once without rebuilding it, the edge follows, the focus stays', moving.same && moving.transform === 'translate(' + ( before + 30 ) + ',' + yE + ')' && moving.edge.endsWith( ( before + 30 + 90 ) + ' ' + yE ) && moving.focus );
	check( 'O-13 the field is written only once the keys rest', before === await nodeX( 'e' ) );
	check( 'O-13 the new position is announced', 'Position: x ' + ( before + 30 ) + ', y ' + yE + '.' === await liveText() );
	await page.waitForFunction( ( x ) => JSON.parse( document.getElementById( 'wfc-graph' ).value ).nodes.find( ( n ) => 'e' === n.id ).x === x, before + 30, { timeout: 3000 } ).catch( () => {} );
	check( 'O-13 arrow key moves the node by 10 per press, written after the series', before + 30 === await nodeX( 'e' ) );
	check( 'O-13 a series of presses is one step of the undo history, the focus stays on the node', historyBefore + 1 === await page.evaluate( () => window.workflowCaptainBuilderInstance.history.length ) && 'g#e' === await focused() );
	await page.click( 'text=Undo' );
	check( 'undo restores the position of the whole series', before === await nodeX( 'e' ) );
	check( 'O-15 undo is announced', 'Undone.' === await liveText() );
	await page.focus( '.wfc-node[data-id="e"]' );
	await page.keyboard.press( 'ArrowDown' );
	await page.click( 'text=Undo' );
	check( 'O-13 undo right after a press takes back the waiting move', before === await nodeX( 'e' ) && yE === ( await graphNow() ).nodes.find( ( n ) => 'e' === n.id ).y );

	await page.click( '.wfc-node[data-id="mail"]' );
	await page.fill( '.wfc-inspector input[type="text"]', 'Neuer Betreff' );
	await page.press( '.wfc-inspector input[type="text"]', 'Tab' );
	check( 'inspector writes the action config', 'Neuer Betreff' === ( await graphNow() ).nodes.find( ( n ) => 'mail' === n.id ).config.subject );

	await page.focus( '.wfc-node[data-id="end1"]' );
	await page.keyboard.press( 'Delete' );
	g = await graphNow();
	check( 'Delete removes node and its edges', ! g.nodes.some( ( n ) => 'end1' === n.id ) && ! g.edges.some( ( e ) => 'end1' === e.to ) );
	check( 'O-15 deleting a node is announced with the way back', 'Node deleted: End. Undo (Ctrl+Z) restores it.' === await liveText() );
	await page.keyboard.press( 'Control+z' );
	check( 'O-15 Ctrl+Z in the builder brings the node and its edge back, announced', ( await graphNow() ).nodes.some( ( n ) => 'end1' === n.id ) && ( await graphNow() ).edges.some( ( e ) => 'end1' === e.to ) && 'Undone.' === await liveText() );
	await page.keyboard.press( 'Control+y' );
	check( 'O-15 Ctrl+Y redoes the deletion, announced', ! ( await graphNow() ).nodes.some( ( n ) => 'end1' === n.id ) && 'Redone.' === await liveText() );
	await page.keyboard.press( 'Control+Shift+z' );
	await page.keyboard.press( 'Control+z' );
	await page.keyboard.press( 'Control+Shift+Z' );
	check( 'O-15 Ctrl+Shift+Z redoes too', ! ( await graphNow() ).nodes.some( ( n ) => 'end1' === n.id ) );
	await page.click( '.wfc-node[data-id="mail"]' );
	const historyInField = await page.evaluate( () => window.workflowCaptainBuilderInstance.history.length );
	await page.focus( '.wfc-inspector input[type="text"]' );
	await page.keyboard.press( 'Control+z' );
	check( 'O-15 Ctrl+Z in a text field of the inspector stays the undo of the field', historyInField === await page.evaluate( () => window.workflowCaptainBuilderInstance.history.length ) && ! ( await graphNow() ).nodes.some( ( n ) => 'end1' === n.id ) );
	g = await graphNow();

	const items = await page.$$eval( '.wfc-linear li', ( lis ) => lis.map( ( l ) => l.textContent ) );
	// Condition form (WF-BUILDER-04)
	await page.click( '.wfc-node[data-id="condition1"]' );
	check( 'condition node warns about the open else branch (its end node was deleted)', 1 === ( await page.$$( '.wfc-branch-open' ) ).length && ( await page.$eval( '.wfc-branch-open', ( x ) => x.textContent ) ).startsWith( 'The Else output' ) );
	check( 'field is a list, not free text', 'SELECT' === await page.$eval( '.wfc-rule-field', ( x ) => x.tagName ) );
	await page.selectOption( '.wfc-rule-field', 'data.device_id' );
	check( 'field list shows the example value from the sample event', 'Example: 7' === await page.$eval( '.wfc-rule-example', ( x ) => x.textContent ) );
	await page.selectOption( '.wfc-rule-op', 'gte' );
	await page.fill( '.wfc-rule-value', '4' );
	await page.press( '.wfc-rule-value', 'Tab' );
	let rule = ( await graphNow() ).nodes.find( ( n ) => 'condition1' === n.id ).rules.items[ 0 ];
	check( 'condition form writes field, operator and a number value', 'data.device_id' === rule.field && 'gte' === rule.operator && 4 === rule.value );
	await page.click( '.wfc-rule-add' );
	await page.selectOption( '.wfc-rule:nth-of-type(2) .wfc-rule-op', 'in' );
	await page.fill( '.wfc-rule:nth-of-type(2) .wfc-rule-value', 'scanner, web' );
	await page.press( '.wfc-rule:nth-of-type(2) .wfc-rule-value', 'Tab' );
	rule = ( await graphNow() ).nodes.find( ( n ) => 'condition1' === n.id ).rules.items[ 1 ];
	check( 'condition form: list values for "in"', 'in' === rule.operator && 'scanner' === rule.value[ 0 ] && 'web' === rule.value[ 1 ] );
	check( 'condition form shows the data type of the field', 'integer' === await page.$eval( '.wfc-rule-type', ( x ) => x.textContent ) );
	const offered = await page.$$eval( '.wfc-rule:nth-of-type(1) .wfc-rule-field option', ( o ) => o.map( ( x ) => [ x.value, x.textContent, x.parentNode.tagName ] ) );
	check( 'condition form offers the catalog fields with data type, grouped', offered.some( ( [ v, t, p ] ) => 'data.checkin_source' === v && 'checkin_source · string' === t && 'OPTGROUP' === p ) && offered.some( ( [ v ] ) => 'subject.id' === v ) );
	check( 'field list is labelled', 'Field' === await page.$eval( '.wfc-rule-field', ( x ) => x.getAttribute( 'aria-label' ) ) );
	await page.selectOption( '.wfc-rule:nth-of-type(1) .wfc-rule-field', '__custom' );
	check( 'other field switches to a focused text field', 'INPUT' === await page.$eval( '.wfc-rule:nth-of-type(1) .wfc-rule-field', ( x ) => x.tagName ) && await page.$eval( '.wfc-rule:nth-of-type(1) .wfc-rule-field', ( x ) => x === document.activeElement ) );
	await page.fill( '.wfc-rule:nth-of-type(1) .wfc-rule-field', 'data.custom_flag' );
	await page.press( '.wfc-rule:nth-of-type(1) .wfc-rule-field', 'Tab' );
	// The rebuild after a text field change waits for the focus move (setTimeout 0); wait for it before reading.
	await page.waitForSelector( '.wfc-rule:nth-of-type(1) select.wfc-rule-field' );
	check( 'a path outside the catalog is kept and shown as such', 'data.custom_flag' === ( await graphNow() ).nodes.find( ( n ) => 'condition1' === n.id ).rules.items[ 0 ].field && ( await page.$eval( '.wfc-rule:nth-of-type(1) .wfc-rule-field', ( x ) => x.options[ x.selectedIndex ].textContent ) ).includes( 'not in catalog' ) );
	check( 'condition node shows its first rule as short description', ( await page.$eval( '.wfc-node[data-id="condition1"] .wfc-node-sub', ( x ) => x.textContent ) ).startsWith( 'custom_flag ≥ 4' ) );

	// "+ Group": groups of rules in the form, as deep as the engine allows (docs/UI-ENTWUERFE.md, section 3)
	const cond = async () => ( await graphNow() ).nodes.find( ( n ) => 'condition1' === n.id ).rules;
	await page.click( '.wfc-group-add' );
	let rules = await cond();
	check( '+ Group adds a group with one rule and its own OR', 3 === rules.items.length && 'or' === rules.items[ 2 ].op && 1 === rules.items[ 2 ].items.length && ! rules.items[ 2 ].items[ 0 ].op );
	check( '+ Group moves the focus to the field of the new rule', await page.$eval( '.wfc-rule-group .wfc-rule-field', ( x ) => x === document.activeElement ) );
	check( 'group is a fieldset with legend and a labelled combination', 'Group 1' === await page.$eval( '.wfc-rule-group legend', ( x ) => x.textContent ) && 'Combination within the group' === await page.$eval( '.wfc-rule-group .wfc-group-op', ( x ) => document.querySelector( 'label[for="' + x.id + '"]' ).textContent ) );
	check( 'no "+ Group" inside a group (engine allows one level, condition:too_deep)', 0 === ( await page.$$( '.wfc-rule-group .wfc-group-add' ) ).length && 1 === ( await page.$$( '.wfc-group-add' ) ).length );
	check( '"+ Group" is explained', ( await page.$eval( '#wfc-group-hint', ( x ) => x.textContent ) ).includes( 'cannot contain another group' ) && 'wfc-group-hint' === await page.$eval( '.wfc-group-add', ( x ) => x.getAttribute( 'aria-describedby' ) ) );
	await page.selectOption( '.wfc-rule-group .wfc-rule-field', 'data.area_id' );
	await page.selectOption( '.wfc-rule-group .wfc-rule-op', 'neq' );
	await page.fill( '.wfc-rule-group .wfc-rule-value', '3' );
	await page.press( '.wfc-rule-group .wfc-rule-value', 'Tab' );
	await page.waitForTimeout( 20 );
	await page.click( '.wfc-group-rule-add' );
	await page.selectOption( '.wfc-rule-group .wfc-group-op', 'and' );
	rules = await cond();
	check( 'rules inside the group are written, with a second rule and the group combination', 'and' === rules.items[ 2 ].op && 2 === rules.items[ 2 ].items.length && 'data.area_id' === rules.items[ 2 ].items[ 0 ].field && 'neq' === rules.items[ 2 ].items[ 0 ].operator && 3 === rules.items[ 2 ].items[ 0 ].value );
	check( 'top-level rules keep their positions (nth-of-type counts rule rows only)', 'data.custom_flag' === rules.items[ 0 ].field && 2 === ( await page.$$( '.wfc-rules > .wfc-rule' ) ).length );
	check( 'condition with a group has no rule warning', ! ( await page.$eval( '.wfc-node[data-id="condition1"]', ( x ) => x.getAttribute( 'aria-label' ) ) ).includes( 'no valid field' ) );
	await page.click( '.wfc-rule-group .wfc-rule-remove' );
	await page.click( '.wfc-rule-group .wfc-rule-remove' );
	rules = await cond();
	check( 'removing the last rule of a group removes the group and keeps the focus in the form', 2 === rules.items.length && 0 === ( await page.$$( '.wfc-rule-group' ) ).length && await page.$eval( '.wfc-group-add', ( x ) => x === document.activeElement ) );
	await page.evaluate( () => {
		const b = window.workflowCaptainBuilderInstance;
		b.node( 'condition1' ).rules.items.push( { op: 'or', items: [ { op: 'and', items: [ { field: 'type', operator: 'eq', value: 'x' } ] } ] } );
		b.commit();
	} );
	check( 'deeper groups fall back to JSON and the node warns (condition:too_deep)', 0 === ( await page.$$( '.wfc-rules' ) ).length && 1 === ( await page.$$( '.wfc-inspector textarea.code' ) ).length && ( await page.$eval( '.wfc-node[data-id="condition1"]', ( x ) => x.getAttribute( 'aria-label' ) ) ).includes( 'nested too deeply' ) && ( await page.$eval( '.wfc-problems', ( x ) => x.textContent ) ).includes( 'too deeply' ) );
	await page.evaluate( () => {
		const b = window.workflowCaptainBuilderInstance;
		b.node( 'condition1' ).rules.items.pop();
		b.commit();
	} );
	await page.evaluate( () => {
		const b = window.workflowCaptainBuilderInstance;
		const items = b.node( 'condition1' ).rules.items;
		while ( items.length < 20 ) {
			items.push( { field: 'type', operator: 'eq', value: 'x' } );
		}
		b.commit();
	} );
	check( 'at 20 rules "+ Rule" and "+ Group" are disabled and the limit is named', await page.$eval( '.wfc-rule-add', ( x ) => x.disabled ) && await page.$eval( '.wfc-group-add', ( x ) => x.disabled ) && ( await page.$eval( '#wfc-group-hint', ( x ) => x.textContent ) ).includes( 'At most 20 rules' ) );
	await page.evaluate( () => {
		const b = window.workflowCaptainBuilderInstance;
		b.node( 'condition1' ).rules.items.splice( 2 );
		b.commit();
	} );

	// Token picker
	await page.click( '.wfc-node[data-id="mail"]' );
	await page.selectOption( '.wfc-token', 'data.checkin_source' );
	check( 'token picker inserts a placeholder', ( await graphNow() ).nodes.find( ( n ) => 'mail' === n.id ).config.subject.includes( '{{data.checkin_source}}' ) );

	check( 'notify node: no core mail for check-in is stated', ( await page.$eval( '.wfc-core-mails', ( x ) => x.textContent ) ).includes( 'no email of its own' ) );
	await page.click( '.wfc-node[data-id="t"]' );
	await page.fill( '.wfc-inspector input[list="wfc-events"]', 'pass.order.paid' );
	await page.press( '.wfc-inspector input[list="wfc-events"]', 'Tab' );
	await page.click( '.wfc-node[data-id="mail"]' );
	check( 'notify node lists the core mail of the trigger event', ( await page.$eval( '.wfc-core-mails', ( x ) => x.textContent ) ).includes( 'Buyer: tickets' ) );
	check( 'operator message is not flagged when the core mail goes to the buyer', 0 === ( await page.$$( '.wfc-core-mails-duplicate' ) ).length );
	await page.selectOption( '.wfc-inspector select', 'notify.user' );
	check( 'customer message is flagged as possible duplicate of the buyer mail', 1 === ( await page.$$( '.wfc-core-mails-duplicate' ) ).length );

	// Language versions of notify.user (SET-WC-18): keyboard, labels, rename, invalid locale, remove.
	const versionsNow = async () => ( await graphNow() ).nodes.find( ( n ) => 'mail' === n.id ).config.versions;
	await page.fill( '.wfc-inspector input.regular-text', 'Hallo' );
	await page.press( '.wfc-inspector input.regular-text', 'Tab' );
	await page.focus( '.wfc-version-add' );
	await page.keyboard.press( 'Enter' );
	await page.waitForSelector( '.wfc-version[data-locale="en_US"]' );
	check( 'language version: Enter on the button adds a version as a copy of the main text with a free locale', 'Hallo' === ( ( await versionsNow() ) || {} ).en_US?.subject );
	check( 'language version: the focus goes to the locale of the new version', await page.evaluate( () => null !== document.activeElement && document.activeElement.matches( '.wfc-version[data-locale="en_US"] .wfc-version-locale' ) ) );
	check( 'language version: every field has a label and the group a legend and a description', await page.$$eval( '.wfc-versions input, .wfc-versions textarea', ( xs ) => xs.length >= 3 && xs.every( ( x ) => x.id && document.querySelector( 'label[for="' + x.id + '"]' ) ) ) && ( await page.$eval( '.wfc-version legend', ( x ) => x.textContent ) ).includes( 'en_US' ) && null !== ( await page.$eval( '.wfc-versions', ( x ) => x.getAttribute( 'aria-describedby' ) ) ) );
	await page.fill( '.wfc-version-locale', 'de_DE' );
	await page.press( '.wfc-version-locale', 'Tab' );
	await page.waitForSelector( '.wfc-version[data-locale="de_DE"]' );
	check( 'language version: changing the locale renames the version', '["de_DE"]' === JSON.stringify( Object.keys( await versionsNow() ) ) );
	await page.fill( '.wfc-version-locale', 'deutsch' );
	await page.press( '.wfc-version-locale', 'Tab' );
	check( 'language version: an invalid locale is marked and announced, the version keeps its key', 'true' === await page.$eval( '.wfc-version-locale', ( x ) => x.getAttribute( 'aria-invalid' ) ) && '["de_DE"]' === JSON.stringify( Object.keys( await versionsNow() ) ) && 'Ungültige Sprache.' === await liveText() );
	await page.fill( '.wfc-version-message', 'Hallo {{subject.id}}' );
	await page.press( '.wfc-version-message', 'Tab' );
	await page.waitForTimeout( 50 );
	check( 'language version: the text is stored under its locale', 'Hallo {{subject.id}}' === ( await versionsNow() ).de_DE.message );
	await page.click( '.wfc-version-remove' );
	check( 'language version: removing the last one drops the field and focuses the add button', undefined === await versionsNow() && await page.evaluate( () => null !== document.activeElement && document.activeElement.matches( '.wfc-version-add' ) ) );
	await page.selectOption( '.wfc-inspector select', 'notify.admin' );
	await page.click( '.wfc-node[data-id="t"]' );
	await page.fill( '.wfc-inspector input[list="wfc-events"]', 'pass.ticket.checked_in' );
	await page.press( '.wfc-inspector input[list="wfc-events"]', 'Tab' );

	// Schedule trigger (WF-CORE-04)
	await page.click( '.wfc-node[data-id="t"]' );
	await page.fill( '.wfc-inspector input[list="wfc-events"]', 'workflow.schedule.due' );
	await page.press( '.wfc-inspector input[list="wfc-events"]', 'Tab' );
	await page.click( '.wfc-node[data-id="t"]' );
	await page.selectOption( '.wfc-schedule-frequency', 'weekly' );
	await page.selectOption( '.wfc-schedule-weekday', '3' );
	let sched = ( await graphNow() ).nodes.find( ( n ) => 't' === n.id ).schedule;
	check( 'schedule form writes frequency, time and weekday', 'weekly' === sched.frequency && '08:00' === sched.time && 3 === sched.weekday );
	const next = await page.$$eval( '.wfc-next time', ( t ) => t.map( ( x ) => [ x.getAttribute( 'datetime' ), x.textContent ] ) );
	check( 'schedule preview lists three Wednesdays at 08:00 in the site time zone', 3 === next.length && next.every( ( [ , text ] ) => text.startsWith( 'Mi' ) && text.endsWith( '08:00' ) ) );
	check( 'schedule preview has machine-readable times and a label', next.every( ( [ iso ] ) => /^\d{4}-\d\d-\d\dT0[67]:00:00Z$/.test( iso ) ) && 'wfc-next-label' === await page.$eval( '.wfc-next', ( x ) => x.getAttribute( 'aria-labelledby' ) ) );
	check( 'schedule form names the last fired time with a link to the runs', '2026-11-16T06:30:00Z' === await page.$eval( '.wfc-last-fired time', ( x ) => x.getAttribute( 'datetime' ) ) && ( await page.$eval( '.wfc-last-fired', ( x ) => x.textContent ) ).startsWith( 'Last triggered: Mo., 16.11.2026, 07:30' ) && 1 === ( await page.$$( '.wfc-last-fired a[href*="workflow=3"]' ) ).length );
	check( 'schedule change announces the next due time', ( await liveText() ).startsWith( 'Next date:' ) );
	check( 'schedule trigger summarises the schedule on the node', 'weekly Wednesday 08:00' === await page.$eval( '.wfc-node[data-id="t"] .wfc-node-sub', ( x ) => x.textContent ) );
	await page.selectOption( '.wfc-schedule-frequency', 'monthly' );
	sched = ( await graphNow() ).nodes.find( ( n ) => 't' === n.id ).schedule;
	check( 'schedule form: monthly drops the weekday and sets a day', 'monthly' === sched.frequency && undefined === sched.weekday && 1 === sched.day );
	await page.fill( '.wfc-inspector input[list="wfc-events"]', 'pass.ticket.checked_in' );
	await page.press( '.wfc-inspector input[list="wfc-events"]', 'Tab' );

	// Serialisation (WF-CORE-05): no order hint without it, the hint names the key with it
	await page.click( '.wfc-node[data-id="t"]' );
	check( 'serialisation is off by default and shows no order hint', '' === await page.$eval( '.wfc-serialize', ( s ) => s.value ) && 0 === ( await page.$$( '.wfc-serialize-hint' ) ).length );
	await page.selectOption( '.wfc-serialize', 'subject' );
	check( 'serialisation by object is written to the trigger', 'subject' === ( await graphNow() ).nodes.find( ( n ) => 't' === n.id ).serialize );
	check( 'serialisation hint says there is no order across objects', ( await page.$eval( '.wfc-serialize-hint', ( x ) => x.textContent ) ).includes( 'there is no order' ) );
	await page.selectOption( '.wfc-serialize', '' );
	check( 'switching serialisation off removes the key', undefined === ( await graphNow() ).nodes.find( ( n ) => 't' === n.id ).serialize );

	// Drag from the palette onto the canvas (workflow-builder.svg); click and Enter stay the keyboard way
	check( 'palette buttons are draggable and describe both ways', 'true' === await page.$eval( 'button[data-type="action"]', ( x ) => x.getAttribute( 'draggable' ) ) && ( await page.$eval( '#' + await page.$eval( 'button[data-type="action"]', ( x ) => x.getAttribute( 'aria-describedby' ) ), ( x ) => x.textContent ) ).includes( 'Keyboard: Enter' ) );
	await page.$eval( '.wfc-canvas-wrap', ( w ) => w.scrollTo( 0, 0 ) );
	// The drop point is the centre of the new node (180 x 64), snapped to 10 px; an occupied spot moves right.
	const spot = await page.evaluate( () => window.workflowCaptainBuilderInstance.freeSpot( 430, 230 ) );
	await page.dragAndDrop( 'button[data-type="action"]', '.wfc-canvas', { targetPosition: { x: 522, y: 263 } } );
	const dropped = ( await graphNow() ).nodes.find( ( n ) => 'action1' === n.id );
	check( 'dragging "+ Action" onto the canvas adds the node where it was dropped, without hiding another', !! dropped && spot[ 0 ] === dropped.x && spot[ 1 ] === dropped.y && 230 === dropped.y );
	check( 'dropped node has the focus and is announced', 'g#action1' === await focused() && ( await liveText() ).startsWith( 'Node added' ) );
	await page.keyboard.press( 'ArrowDown' );
	await page.waitForFunction( () => 240 === JSON.parse( document.getElementById( 'wfc-graph' ).value ).nodes.find( ( n ) => 'action1' === n.id ).y, null, { timeout: 3000 } ).catch( () => {} );
	check( 'dropped node moves with the arrow keys', 240 === ( await graphNow() ).nodes.find( ( n ) => 'action1' === n.id ).y );
	await page.keyboard.press( 'Delete' );

	// Zoom
	const width = async () => parseInt( await page.$eval( '.wfc-canvas', ( s ) => s.getAttribute( 'width' ) ), 10 );
	const w1 = await width();
	await page.click( '.wfc-zoom-in' );
	check( 'zoom enlarges the canvas', ( await width() ) > w1 );
	await page.click( '.wfc-zoom-reset' );
	check( 'zoom reset returns to 100 %', w1 === await width() );

	// Focus management (WF-BUILDER-09, E2E second run): a rebuild never drops the focus to the page start.
	const live = await page.$( '[aria-live]' );
	await page.focus( 'button[data-type="delay"]' );
	await page.keyboard.press( 'Enter' );
	check( 'focus: after adding from the palette the new node has the focus', 'g#delay1' === await focused() );
	check( 'live region survives the rebuild and announces the new node', await live.evaluate( ( n ) => n.isConnected ) && ( await liveText() ).includes( 'Delay' ) );
	// F7: the same message twice in a row is a change both times (emptied, then filled).
	const liveSteps = await page.evaluate( () => new Promise( ( resolve ) => {
		const region = document.querySelector( '[aria-live]' );
		const seen = [];
		const watch = new MutationObserver( () => seen.push( region.textContent ) );
		watch.observe( region, { childList: true, characterData: true, subtree: true } );
		const b = window.workflowCaptainBuilderInstance;
		b.announce( 'Same.' );
		setTimeout( () => b.announce( 'Same.' ), 200 );
		setTimeout( () => {
			watch.disconnect();
			resolve( seen );
		}, 450 );
	} ) );
	check( 'F7 the same message twice is said twice (' + JSON.stringify( liveSteps ) + ')', 2 === liveSteps.filter( ( x ) => 'Same.' === x ).length && 'Same.' === liveSteps[ liveSteps.length - 1 ] );
	// F8: the key help says how to pass the keys on in browse mode / Quick Nav.
	check( 'F8 the key help names the focus mode of NVDA and Quick Nav of VoiceOver', ( await page.$eval( '#wfc-node-keys', ( x ) => x.textContent ) ).includes( 'NVDA+Space' ) && ( await page.$eval( '#wfc-node-keys', ( x ) => x.textContent ) ).includes( 'Quick Nav' ) && ( await page.$eval( '#wfc-node-keys', ( x ) => x.textContent ) ).includes( 'Escape cancels' ) );
	// F5: the connect mode is shown on the node it starts from and in a bar, and Escape, Enter on the same node or the
	// cancel button end it with a message.
	const connectState = () => page.evaluate( () => ( {
		source: Array.from( document.querySelectorAll( '.wfc-node.is-connect-source' ) ).map( ( g ) => g.getAttribute( 'data-id' ) ),
		name: document.querySelector( '.wfc-node[data-id="mail"]' ).getAttribute( 'aria-label' ),
		bar: document.querySelector( '.wfc-connect-state' ) ? document.querySelector( '.wfc-connect-state' ).textContent : null,
		mode: window.workflowCaptainBuilderInstance.connectFrom,
	} ) );
	const edgesBefore = JSON.stringify( ( await graphNow() ).edges );
	await page.focus( '.wfc-node[data-id="mail"]' );
	await page.keyboard.press( 'c' );
	let cs = await connectState();
	check( 'F5 after C the node is marked as the start, in its name too, and a bar names it', 'mail' === cs.mode && '["mail"]' === JSON.stringify( cs.source ) && cs.name.includes( 'start of the connection' ) && null !== cs.bar && cs.bar.includes( 'Connecting from “Nachricht an Betreiber”' ) && 'g#mail' === await focused() && ( await liveText() ).startsWith( 'Choose a target.' ) );
	await page.keyboard.press( 'Escape' );
	cs = await connectState();
	check( 'F5 Escape cancels: no mark, no bar, focus stays on the node, announced', null === cs.mode && 0 === cs.source.length && null === cs.bar && ! cs.name.includes( 'start of the connection' ) && 'g#mail' === await focused() && 'Connecting cancelled.' === await liveText() );
	await page.keyboard.press( 'c' );
	await page.keyboard.press( 'Enter' );
	cs = await connectState();
	check( 'F5 Enter on the same node cancels with a message instead of keeping the mode', null === cs.mode && null === cs.bar && 'g#mail' === await focused() && 'Connecting cancelled.' === await liveText() );
	await page.keyboard.press( 'c' );
	await page.click( '.wfc-connect-cancel' );
	await page.focus( '.wfc-node[data-id="mail"]' );
	for ( const combo of [ 'Control+c', 'Meta+c', 'Alt+c' ] ) {
		await page.keyboard.press( combo );
	}
	check( 'O-14 C with Ctrl, Cmd or Alt (copy) does not start the connect mode', null === ( await connectState() ).mode && 0 === ( await page.$$( '.wfc-connect-state' ) ).length );
	cs = await connectState();
	check( 'F5 the cancel button in the bar ends the mode too', null === cs.mode && null === cs.bar && edgesBefore === JSON.stringify( ( await graphNow() ).edges ) );
	await page.focus( '.wfc-node[data-id="mail"]' );
	await page.keyboard.press( 'Enter' );
	check( 'F6 Enter on a node moves the focus to the first field of the inspector', await page.evaluate( () => document.activeElement === document.querySelector( '.wfc-inspector select, .wfc-inspector input:not([type="hidden"])' ) && document.activeElement.closest( '.wfc-inspector' ) && 'Nachricht an Betreiber' === document.querySelector( '.wfc-inspector h3' ).textContent ) );
	await page.focus( '.wfc-node[data-id="e"]' );
	await page.keyboard.press( 'Enter' );
	check( 'F6 Enter on a node without fields moves the focus to the inspector heading', 'h3.' === await focused() );
	await page.focus( '.wfc-node[data-id="mail"]' );
	await page.keyboard.press( 'Enter' );
	await page.focus( '.wfc-inspector input[type="text"]' );
	await page.keyboard.type( ' X' );
	await page.keyboard.press( 'Tab' );
	await page.waitForTimeout( 20 );
	check( 'focus: Tab after editing an inspector field reaches the next control, not the page start', 'body.' !== ( await focused() ).slice( 0, 5 ) && ( await graphNow() ).nodes.find( ( n ) => 'mail' === n.id ).config.subject.endsWith( ' X' ) );
	await page.focus( '.wfc-node[data-id="delay1"]' );
	await page.keyboard.press( 'Delete' );
	check( 'focus: after Delete the focus is on a remaining node', ( await focused() ).startsWith( 'g#' ) );

	// Small screen: the canvas is hidden, the linear view is the way to edit (WF-BUILDER-09).
	const small = await browser.newPage( { viewport: { width: 390, height: 800 } } );
	await small.goto( 'file://' + file );
	check( 'small screen: canvas hidden, linear view shown', ! ( await small.isVisible( '.wfc-canvas' ) ) && await small.isVisible( '.wfc-linear-wrap summary' ) );
	await small.focus( '.wfc-linear-wrap summary' );
	// The list may already be open (the page marks the step from a run on small screens); open it only if closed.
	if ( ! ( await small.$eval( '.wfc-linear-wrap', ( d ) => d.open ) ) ) {
		await small.keyboard.press( 'Enter' );
	}
	await small.keyboard.press( 'Tab' );
	await small.keyboard.press( 'Tab' );
	await small.keyboard.press( 'Enter' );
	const smallState = await small.evaluate( () => ( { open: document.querySelector( '.wfc-linear-wrap' ).open, focus: document.activeElement.tagName + ':' + document.activeElement.textContent, inspector: document.querySelector( '.wfc-inspector h3' ).textContent } ) );
	check( 'small screen: choosing a step keeps the list open and moves the focus to the inspector heading', smallState.open && 'H3:Nachricht an Betreiber' === smallState.focus && 'Nachricht an Betreiber' === smallState.inspector );
	await small.close();

	check( 'linear view lists the steps in order', items.length > 0 && items[ 0 ].startsWith( 'Trigger' ) );
	check( 'nodes are focusable with a name of heading, label and short description, and the run mark (the subject edited in the focus test may be part of it)', /^Workflow Captain · Action: Nachricht an Betreiber(, [^,]+)?, from the run$/.test( await page.$eval( '.wfc-node[data-id="mail"]', ( n ) => n.getAttribute( 'aria-label' ) ) ) );

	// WF-BUILDER-09, axe run of 30.11.2026 (label-content-name-mismatch, WCAG 2.5.3): the words shown on a node are words
	// of its name, line by line and in order (axe splits at every character that is no letter or digit), so speech input
	// can say what it sees. Lines are shortened by whole words, end with a space (the texts would run together) and a
	// heading that only repeats the title ("END" over "End") is left out. When no line but the last is shortened, all
	// shown words are one run of the name, which is what axe checks.
	const nameCheck = await page.evaluate( () => {
		const words = ( t ) => t.toLocaleLowerCase().split( /[^\p{L}\p{N}]+/u ).filter( ( w ) => w );
		const inside = ( part, whole ) => {
			for ( let i = 0; i + part.length <= whole.length; i++ ) {
				if ( part.every( ( w, j ) => w === whole[ i + j ] ) ) {
					return i;
				}
			}
			return -1;
		};
		return Array.from( document.querySelectorAll( '.wfc-node' ) ).map( ( g ) => {
			const lines = Array.from( g.querySelectorAll( 'text' ) ).filter( ( t ) => ! t.closest( '[aria-hidden="true"]' ) ).map( ( t ) => t.textContent );
			const name = words( g.getAttribute( 'aria-label' ) || '' );
			let at = -1;
			const inOrder = lines.every( ( l ) => {
				const i = inside( words( l ), name.slice( at + 1 ) );
				at = i < 0 ? Infinity : at + 1 + i;
				return i >= 0;
			} );
			const spaced = lines.slice( 0, -1 ).every( ( l ) => l.endsWith( ' ' ) );
			const whole = lines.slice( 0, -1 ).some( ( l ) => l.trim().endsWith( '…' ) ) || inside( words( lines.join( '' ) ), name ) >= 0;
			const keys = document.getElementById( g.getAttribute( 'aria-describedby' ) );
			return { id: g.getAttribute( 'data-id' ), ok: inOrder && spaced && whole && !! keys && keys.textContent.includes( 'Arrow keys' ), lines, name: name.join( ' ' ) };
		} );
	} );
	const nameBad = nameCheck.filter( ( x ) => ! x.ok );
	check( 'node names contain the visible node texts in order and point to the key help (WCAG 2.5.3)' + ( nameBad.length ? ': ' + JSON.stringify( nameBad ) : '' ), nameCheck.length > 2 && 0 === nameBad.length );
	check( 'end node: no heading that only repeats the title, the name is "End"', 0 === ( await page.$$( '.wfc-node[data-id="e"] .wfc-node-kicker' ) ).length && 'End' === await page.$eval( '.wfc-node[data-id="e"]', ( x ) => x.getAttribute( 'aria-label' ) ) );
	const cutWords = await page.evaluate( () => window.WorkflowCaptainBuilder.shorten( 'Message to site operator', 22 ) );
	check( 'texts are shortened by whole words ("' + cutWords + '")', 'Message to site…' === cutWords );
	// The palette is announced as a toolbar: arrow keys, Home and End move between its buttons (WAI-ARIA toolbar pattern).
	const barKeys = [];
	await page.focus( '.wfc-toolbar button[data-type="trigger"]' );
	for ( const key of [ 'ArrowRight', 'End', 'Home', 'ArrowLeft' ] ) {
		await page.keyboard.press( key );
		barKeys.push( await page.evaluate( () => document.activeElement.getAttribute( 'data-type' ) || document.activeElement.className ) );
	}
	check( 'toolbar: arrow keys, Home and End move the focus between its buttons (' + barKeys.join( ', ' ) + ')', 'condition' === barKeys[ 0 ] && barKeys[ 1 ].includes( 'wfc-zoom-in' ) && 'trigger' === barKeys[ 2 ] && barKeys[ 3 ].includes( 'wfc-zoom-in' ) );
	const zoomName = await page.$eval( '.wfc-zoom-reset', ( b ) => [ b.textContent, b.getAttribute( 'aria-label' ) ] );
	check( 'zoom reset button: name starts with the visible percentage and says what it does', ( zoomName[ 1 ] || '' ).startsWith( zoomName[ 0 ] ) && ( zoomName[ 1 ] || '' ).includes( 'Reset zoom' ) );

	// WF-BUILDER-09, keyboard run of 30.11.2026 (WCAG 2.4.7): the focus was drawn on the border of the node, which the
	// state rules (selected, from the run, error, provider missing) override; a node with a problem showed no focus at all.
	// The focus ring is a shape of its own outside the node and visible in every state.
	const ring = async ( id ) => page.evaluate( ( sel ) => {
		const r = document.querySelector( sel );
		return r ? getComputedStyle( r ).stroke + ' ' + getComputedStyle( r ).strokeWidth : 'missing';
	}, `.wfc-node[data-id="${ id }"] .wfc-node-ring` );
	await page.$eval( '.wfc-node[data-id="t"]', ( g ) => g.classList.add( 'is-unavailable', 'is-error', 'is-path', 'is-focus', 'is-selected' ) );
	await page.$eval( 'button[data-type="trigger"]', ( b ) => b.focus() );
	const ringOff = await ring( 't' );
	await page.$eval( '.wfc-node[data-id="t"]', ( g ) => g.focus() );
	const ringOn = await ring( 't' );
	check( 'focused node shows a focus ring in every state, an unfocused one none (' + ringOff + ' / ' + ringOn + ')', /^none/.test( ringOff ) && ! /^(none|missing)/.test( ringOn ) && '0px' !== ringOn.split( ' ' ).pop() );
	await page.$eval( '.wfc-node[data-id="t"]', ( g ) => g.classList.remove( 'is-unavailable', 'is-error', 'is-path', 'is-focus', 'is-selected' ) );

	// Texts on the nodes stay inside the node with the real fonts (E2E third run: "WORKFLOW CAPTAIN · AUSLÖSER" ran over
	// the edge in wp-admin): a long event name is shortened with "…", the full name stays in the tooltip.
	await page.click( '.wfc-node[data-id="t"]' );
	await page.fill( '.wfc-inspector input[list="wfc-events"]', 'pass.mmmmmmmmmmmmmmmmmmmmmmmmmm.wwwwwwwwww' );
	await page.$eval( '.wfc-inspector input[list="wfc-events"]', ( i ) => i.dispatchEvent( new Event( 'change', { bubbles: true } ) ) );
	// The texts are shortened after the rebuild has been laid out (measured in the next frame); wait for it.
	await page.waitForFunction( () => ( document.querySelector( '.wfc-node[data-id="t"] .wfc-node-title' ) || {} ).textContent?.endsWith( '…' ), null, { timeout: 3000 } ).catch( () => {} );
	const fit = await page.evaluate( () => ( {
		widest: Math.max( ...Array.from( document.querySelectorAll( '.wfc-node-kicker, .wfc-node-title, .wfc-node-sub' ) ).map( ( t ) => t.getComputedTextLength() ) ),
		title: document.querySelector( '.wfc-node[data-id="t"] .wfc-node-title' ).textContent,
		tip: document.querySelector( '.wfc-node[data-id="t"] title' ).textContent,
	} ) );
	check( 'node texts fit inside the node (at most 166 px), long ones end with "…", the tooltip keeps the full text', fit.widest <= 166 && fit.title.endsWith( '…' ) && fit.tip.includes( 'pass.mmmmmmmmmmmmmmmmmmmmmmmmmm.wwwwwwwwww' ) );
	await page.fill( '.wfc-inspector input[list="wfc-events"]', 'pass.ticket.checked_in' );
	await page.$eval( '.wfc-inspector input[list="wfc-events"]', ( i ) => i.dispatchEvent( new Event( 'change', { bubbles: true } ) ) );

	// Narrow screen: no horizontal page scroll
	await page.setViewportSize( { width: 360, height: 800 } );
	await page.click( '.wfc-linear-wrap summary' );
	check( 'narrow screen: no horizontal scrolling of the page', await page.evaluate( () => document.documentElement.scrollWidth <= window.innerWidth ) );

	// Final review P5-2 and P2-7: sentences for the codes of the last check, the field marked, "Show in editor" selects the node.
	const page2 = await browser.newPage();
	page2.on( 'pageerror', ( e ) => errors.push( e.message ) );
	const config2 = Object.assign( {}, config, {
		focusNode: null,
		selectNode: 'mail',
		events: [ 'woocommerce.order.paid' ],
		actions: [ { key: 'notify.admin', label: 'Message to site operator', fields: [ { key: 'subject', label: 'Subject' }, { key: 'to', label: 'Recipients', type: 'select', default: 'site_admin', help: 'Site address or a capability.', options: [ { value: 'site_admin', label: 'Site address' } ] } ] } ],
		violations: { mail: [ 'to:invalid', 'subject:too_long', 'addon:odd' ] },
		i18n: { 'violation:to:invalid': 'Recipients: choose the site address.', 'violation:subject:too_long': 'Subject is too long.', hintOrderPaid: 'Order paid: not for bank transfer.' },
	} );
	const graph2 = { nodes: [ { id: 't', type: 'trigger', event: 'woocommerce.order.paid' }, { id: 'mail', type: 'action', action: 'notify.admin', config: { subject: 'x', message: 'y', to: 'nope' } }, { id: 'e', type: 'end' } ], edges: [ { from: 't', to: 'mail' }, { from: 'mail', to: 'e' } ] };
	const file2 = path.join( os.tmpdir(), 'wfc-builder-test2-' + process.pid + '.html' );
	fs.writeFileSync( file2, html.replace( JSON.stringify( graph ), JSON.stringify( graph2 ) ).replace( JSON.stringify( config ), JSON.stringify( config2 ) ) );
	await page2.goto( 'file://' + file2 );
	check( 'P5-2 "Show in editor" selects the node of the finding without marking it as from a run', 1 === ( await page2.$$( '.wfc-node.is-selected[data-id="mail"]' ) ).length && 0 === ( await page2.$$( '.wfc-node.is-focus' ) ).length && 0 === ( await page2.$$( '.wfc-focus-note' ) ).length );
	const probs = await page2.$eval( '.wfc-problems', ( x ) => x.textContent );
	check( 'P5-2 codes of the last check appear as sentences with the code, an unknown code as it is', probs.includes( 'Recipients: choose the site address. (to:invalid)' ) && probs.includes( 'Subject is too long. (subject:too_long)' ) && probs.includes( 'Reported at the last check: addon:odd' ) );
	const toField = await page2.evaluate( () => {
		const sel = Array.from( document.querySelectorAll( '.wfc-inspector select' ) ).pop(); // the first one chooses the action
		const ids = ( sel.getAttribute( 'aria-describedby' ) || '' ).split( ' ' );
		return { invalid: sel.getAttribute( 'aria-invalid' ), texts: ids.map( ( id ) => ( document.getElementById( id ) || {} ).textContent || '' ) };
	} );
	check( 'P5-2 the field of a finding is aria-invalid and described by its help and the sentence', 'true' === toField.invalid && 2 === toField.texts.length && toField.texts[ 0 ].includes( 'Site address or a capability.' ) && toField.texts[ 1 ].includes( 'Recipients: choose the site address.' ) );
	check( 'P5-2 the subject field is marked too, the message field is not', 'true' === await page2.$eval( '.wfc-inspector input.regular-text', ( x ) => x.getAttribute( 'aria-invalid' ) ) && 0 === ( await page2.$$( '.wfc-inspector textarea[aria-invalid]' ) ).length );
	check( 'P5 N1 after "Show in editor" the focus is on the first marked field, not on the page', await page2.evaluate( () => document.activeElement === document.querySelector( '.wfc-inspector [aria-invalid="true"]' ) && 'INPUT' === document.activeElement.tagName ) );
	const invalidTo = await page2.evaluate( () => {
		const sel = Array.from( document.querySelectorAll( '.wfc-inspector select' ) ).pop();
		return { value: sel.value, text: sel.options[ sel.selectedIndex ].textContent, first: sel.options[ 0 ].value, count: sel.options.length };
	} );
	check( 'P5 N3 an unknown stored value of a select stays selected as "— (invalid: …)" before the valid options', 'nope' === invalidTo.value && '— (invalid: nope)' === invalidTo.text && 'nope' === invalidTo.first && 2 === invalidTo.count );
	await page2.click( '.wfc-node[data-id="t"]' );
	check( 'P2-7 the trigger "order paid" says that bank transfer and cash on delivery never fire it', ( await page2.$eval( '.wfc-event-hint', ( x ) => x.textContent ) ).includes( 'not for bank transfer' ) );
	fs.unlinkSync( file2 );

	// Recheck P5 N1: the link in the notice selects the node on the same editor without a reload; the codes stay marked.
	const page3 = await browser.newPage();
	page3.on( 'pageerror', ( e ) => errors.push( e.message ) );
	const config3 = Object.assign( {}, config2, { selectNode: null } );
	const notice = '<div class="notice" id="wfc-check-notice" tabindex="-1" data-wfc-focus><a id="go" data-wfc-select="mail" href="?page=wfc&edit=3&select=mail">Show in editor<span class="screen-reader-text"> (node mail)</span></a> <a id="gone" data-wfc-select="gone" href="?page=wfc&edit=3&select=gone">Show in editor</a></div>';
	const file3 = path.join( os.tmpdir(), 'wfc-builder-test3-' + process.pid + '.html' );
	fs.writeFileSync( file3, html.replace( '<body>', '<body>' + notice ).replace( JSON.stringify( graph ), JSON.stringify( graph2 ) ).replace( JSON.stringify( config ), JSON.stringify( config3 ) ) );
	await page3.goto( 'file://' + file3 + '?page=wfc&edit=3' );
	await page3.evaluate( () => {
		window.wfcMarker = 1;
	} );
	check( 'P5 N1 without "select" no node is selected', 0 === ( await page3.$$( '.wfc-node.is-selected' ) ).length );
	await page3.waitForFunction( () => document.activeElement && 'wfc-check-notice' === document.activeElement.id, null, { timeout: 2000 } ).catch( () => {} );
	check( 'F1 the notice of the last check gets the focus after the load', await page3.evaluate( () => 'wfc-check-notice' === document.activeElement.id ) );
	await page3.click( '#go' );
	const after = await page3.evaluate( () => ( {
		marker: window.wfcMarker,
		search: location.search,
		selected: !! document.querySelector( '.wfc-node.is-selected[data-id="mail"]' ),
		focusInvalid: document.activeElement === document.querySelector( '.wfc-inspector [aria-invalid="true"]' ),
		invalid: document.querySelectorAll( '.wfc-inspector [aria-invalid="true"]' ).length,
		problem: document.querySelectorAll( '.wfc-node.has-problem[data-id="mail"]' ).length,
	} ) );
	check( 'P5 N1 the link selects the node without a reload, its fields stay marked and get the focus', 1 === after.marker && '?page=wfc&edit=3' === after.search && after.selected && after.focusInvalid && after.invalid >= 2 && 1 === after.problem );
	await page3.evaluate( () => {
		const sel = Array.from( document.querySelectorAll( '.wfc-inspector select' ) ).pop();
		sel.value = 'site_admin';
		sel.dispatchEvent( new Event( 'change', { bubbles: true } ) );
	} );
	// The builder rebuilds the inspector after the change in a timeout when the focus is not in the form (write()):
	// wait for that rebuild instead of reading at once (the check failed in about one of three runs).
	await page3.waitForFunction( () => ! Array.from( document.querySelectorAll( '.wfc-inspector option' ) ).some( ( o ) => o.textContent.includes( 'invalid' ) ), null, { timeout: 2000 } ).catch( () => {} );
	const fixed = await page3.evaluate( () => ( { to: JSON.parse( document.getElementById( 'wfc-graph' ).value ).nodes[ 1 ].config.to, invalid: Array.from( document.querySelectorAll( '.wfc-inspector option' ) ).some( ( o ) => o.textContent.includes( 'invalid' ) ) } ) );
	check( 'P5 N3 choosing a valid option replaces the unknown value', 'site_admin' === fixed.to && ! fixed.invalid );
	await Promise.all( [ page3.waitForNavigation(), page3.click( '#gone' ) ] );
	check( 'P5 N1 a link to a node that is gone is followed as a normal link', ( await page3.evaluate( () => location.search ) ).includes( 'select=gone' ) );
	fs.unlinkSync( file3 );

	// Contract 0.5.0: an add-on's text for a node whose action is not available (workflow_captain_action_unavailable_text_v1),
	// used only while the node keeps that action; other unavailable nodes keep the core's text. Shown as text, never as HTML.
	const page4 = await browser.newPage();
	page4.on( 'pageerror', ( e ) => errors.push( e.message ) );
	const config4 = Object.assign( {}, config, { focusNode: null, violations: {}, i18n: { problemAction: 'Core: not available.' }, noAction: { hook: { action: 'webhook.send', text: 'Needs <b>Pro</b>.' }, other: { action: 'something.else', text: 'Wrong action.' } } } );
	const graph4 = {
		nodes: [ { id: 't', type: 'trigger', event: 'pass.ticket.checked_in' }, { id: 'hook', type: 'action', action: 'webhook.send', config: {} }, { id: 'other', type: 'action', action: 'n8n.send', config: {} }, { id: 'e', type: 'end' } ],
		edges: [ { from: 't', to: 'hook' }, { from: 'hook', to: 'other' }, { from: 'other', to: 'e' } ],
	};
	const file4 = path.join( os.tmpdir(), 'wfc-builder-test4-' + process.pid + '.html' );
	fs.writeFileSync( file4, html.replace( JSON.stringify( graph ), JSON.stringify( graph4 ) ).replace( JSON.stringify( config ), JSON.stringify( config4 ) ) );
	await page4.goto( 'file://' + file4 );
	const labels4 = await page4.evaluate( () => ( {
		hook: document.querySelector( '.wfc-node[data-id="hook"]' ).getAttribute( 'aria-label' ),
		other: document.querySelector( '.wfc-node[data-id="other"]' ).getAttribute( 'aria-label' ),
		bold: document.querySelectorAll( '.wfc-node b, .wfc-linear b' ).length,
	} ) );
	check( 'contract 0.5.0: the text of the add-on for an unavailable action, as text; another action keeps the core text', labels4.hook.includes( 'Needs <b>Pro</b>.' ) && ! labels4.hook.includes( 'Core: not available.' ) && labels4.other.includes( 'Core: not available.' ) && ! labels4.other.includes( 'Wrong action.' ) && 0 === labels4.bold );
	fs.unlinkSync( file4 );

	// WF-AUD-O-03, -07, -01: warning before leaving, the JSON field is read back, invalid JSON is never overwritten.
	const formHtml = ( g, cfg, extra ) => html
		.replace( '<textarea id="wfc-graph">' + JSON.stringify( graph ) + '</textarea>', '<form id="wfc-form" action="about:blank"><input id="wfc-name" name="name" value="Einlass">' + ( extra || '' ) + '<textarea id="wfc-graph" name="graph"' + ( extra ? ' aria-invalid="true" aria-describedby="wfc-graph-error"' : '' ) + '>' + g + '</textarea><button id="wfc-save" name="do" value="save">Save</button></form>' )
		.replace( JSON.stringify( config ), JSON.stringify( cfg ) );
	const config5 = Object.assign( {}, config, { focusNode: null, violations: {} } );
	const file5 = path.join( os.tmpdir(), 'wfc-builder-test5-' + process.pid + '.html' );
	const leaves = ( p ) => p.evaluate( () => {
		const ev = new Event( 'beforeunload', { cancelable: true } );
		window.dispatchEvent( ev );
		return ! ev.defaultPrevented;
	} );
	fs.writeFileSync( file5, formHtml( JSON.stringify( graph ), config5 ) );
	const page5 = await browser.newPage();
	page5.on( 'pageerror', ( e ) => errors.push( e.message ) );
	await page5.goto( 'file://' + file5 );
	check( 'O-03 without changes the page is left without a question', await leaves( page5 ) );
	await page5.click( '.wfc-node[data-id="mail"]' );
	await page5.focus( '.wfc-node[data-id="mail"]' );
	await page5.keyboard.press( 'ArrowLeft' );
	check( 'O-03 a move, even before it is written, asks before leaving', ! await leaves( page5 ) );
	await page5.close();
	const page6 = await browser.newPage();
	page6.on( 'pageerror', ( e ) => errors.push( e.message ) );
	await page6.goto( 'file://' + file5 );
	await page6.fill( '#wfc-name', 'Einlass neu' );
	check( 'O-03 typing a new name asks before leaving', ! await leaves( page6 ) );
	await page6.goto( 'file://' + file5 );
	const xMail = await page6.evaluate( () => window.workflowCaptainBuilderInstance.node( 'mail' ).x );
	await page6.focus( '.wfc-node[data-id="mail"]' );
	await page6.keyboard.press( 'ArrowRight' );
	const submitted = await page6.evaluate( () => {
		const form = document.getElementById( 'wfc-form' );
		form.addEventListener( 'submit', ( ev ) => ev.preventDefault() );
		form.requestSubmit( document.getElementById( 'wfc-save' ) );
		const ev = new Event( 'beforeunload', { cancelable: true } );
		window.dispatchEvent( ev );
		return { leaves: ! ev.defaultPrevented, x: JSON.parse( document.getElementById( 'wfc-graph' ).value ).nodes.find( ( n ) => 'mail' === n.id ).x };
	} );
	check( 'O-03 saving does not ask, and a waiting move is in the field before the form is sent', submitted.leaves && xMail + 10 === submitted.x );
	const file6 = path.join( os.tmpdir(), 'wfc-builder-test6-' + process.pid + '.html' );
	fs.writeFileSync( file6, formHtml( JSON.stringify( graph ), Object.assign( {}, config5, { unsaved: true } ) ) );
	await page6.goto( 'file://' + file6 );
	check( 'O-02 after a test run with changes (unsaved) leaving asks at once', ! await leaves( page6 ) );

	// O-07: an edit of the JSON field is taken over, one step of the undo history; invalid JSON shows only the error.
	await page6.goto( 'file://' + file5 );
	const edited = JSON.parse( JSON.stringify( graph ) );
	edited.nodes[ 1 ].config.subject = 'Von Hand';
	edited.nodes.push( { id: 'tag', type: 'action', action: 'workflow.tag.set', config: { tag: 'vip' } } );
	await page6.fill( '#wfc-graph', JSON.stringify( edited ) );
	await page6.focus( '#wfc-name' );
	check( 'O-07 a hand edit of the JSON field is shown in the builder and announced', 4 === ( await page6.$$( '.wfc-node' ) ).length && 'Von Hand' === await page6.$eval( '.wfc-node[data-id="mail"] .wfc-node-sub', ( x ) => x.textContent ) && ( await liveText( page6 ) ).startsWith( 'The flow from the field' ) && ! await leaves( page6 ) );
	await page6.click( '.wfc-node[data-id="tag"]' );
	await page6.click( 'text=Arrange' );
	const kept = JSON.parse( await page6.$eval( '#wfc-graph', ( t ) => t.value ) );
	check( 'O-07 the next builder action keeps the hand edit', 'Von Hand' === kept.nodes[ 1 ].config.subject && kept.nodes.some( ( n ) => 'tag' === n.id ) );
	await page6.click( 'text=Undo' );
	await page6.click( 'text=Undo' );
	check( 'O-07 the hand edit is one step of the undo history', 3 === ( await page6.$$( '.wfc-node' ) ).length && 'Einlass' === await page6.$eval( '.wfc-node[data-id="mail"] .wfc-node-sub', ( x ) => x.textContent ) );
	const broken = '{"nodes": [ {"id": "t", "type": "trigger"} ';
	await page6.fill( '#wfc-graph', broken );
	await page6.focus( '#wfc-name' );
	const shown = await page6.evaluate( () => ( {
		error: document.querySelector( '.wfc-json-error' ) ? document.querySelector( '.wfc-json-error' ).textContent : '',
		canvas: document.querySelectorAll( '.wfc-canvas, .wfc-toolbar, .wfc-inspector' ).length,
		invalid: document.getElementById( 'wfc-graph' ).getAttribute( 'aria-invalid' ),
		described: document.getElementById( 'wfc-graph' ).getAttribute( 'aria-describedby' ),
	} ) );
	check( 'O-07 invalid JSON in the field: only the error, no canvas or buttons; the field is marked and points to it', shown.error.includes( 'does not contain valid JSON' ) && 0 === shown.canvas && 'true' === shown.invalid && 'wfc-builder-error' === shown.described && ( await liveText( page6 ) ).includes( 'does not contain valid JSON' ) );
	await page6.waitForTimeout( 200 );
	check( 'O-01/O-07 the invalid text stays as typed', broken === await page6.$eval( '#wfc-graph', ( t ) => t.value ) );
	await page6.fill( '#wfc-graph', JSON.stringify( graph ) );
	await page6.focus( '#wfc-name' );
	check( 'O-07 corrected JSON brings the builder back and removes the mark', 3 === ( await page6.$$( '.wfc-node' ) ).length && null === await page6.$eval( '#wfc-graph', ( t ) => t.getAttribute( 'aria-invalid' ) ) && null === await page6.$eval( '#wfc-graph', ( t ) => t.getAttribute( 'aria-describedby' ) ) );

	// O-01: after a save rejected as not JSON the page brings the text back with the server's error; the builder keeps it.
	const file7 = path.join( os.tmpdir(), 'wfc-builder-test7-' + process.pid + '.html' );
	fs.writeFileSync( file7, formHtml( broken, Object.assign( {}, config5, { unsaved: true } ), '<span id="wfc-graph-error" class="wfc-field-error">The flow is not valid JSON.</span>' ) );
	await page6.goto( 'file://' + file7 );
	await page6.waitForTimeout( 200 );
	const rejected = await page6.evaluate( () => ( {
		text: document.getElementById( 'wfc-graph' ).value,
		described: document.getElementById( 'wfc-graph' ).getAttribute( 'aria-describedby' ),
		canvas: document.querySelectorAll( '.wfc-canvas' ).length,
	} ) );
	check( 'O-01 a rejected text is shown as sent, not replaced by an empty flow; both errors are tied to the field', broken === rejected.text && 'wfc-graph-error wfc-builder-error' === rejected.described && 0 === rejected.canvas && ! await leaves( page6 ) );
	await page6.fill( '#wfc-graph', JSON.stringify( graph ) );
	await page6.focus( '#wfc-name' );
	check( 'O-01 corrected, the error of the server goes as well', null === await page6.$( '#wfc-graph-error' ) && 3 === ( await page6.$$( '.wfc-node' ) ).length );
	await page6.close();
	[ file5, file6, file7 ].forEach( ( f ) => fs.unlinkSync( f ) );

	check( 'no JavaScript errors', 0 === errors.length );
	if ( errors.length ) {
		console.log( errors );
	}
	await browser.close();
	fs.unlinkSync( file );
	console.log( failures ? failures + ' failed' : 'all passed' );
	process.exit( failures ? 1 : 0 );
} )();
