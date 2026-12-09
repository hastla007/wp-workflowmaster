=== Workflow Captain ===
Contributors: captainsuite
Tags: automation, workflow, woocommerce, events
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 8.5
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automation toolkit of the Captain Suite: store events, build workflows in a visual editor and run them reliably.

== Description ==

Workflow Captain connects events from the plugins of the Captain Suite with workflows that the site owner builds.

**Events**

* stores every event once per site and detects duplicates
* retries temporary failures on a fixed schedule; failed events can be queued again from the admin
* prevents loops between workflows (causation chain, depth 3 by default, adjustable from 1 to 8)
* offers the interface where adapters from add-ons register

**Workflows**

* visual editor with trigger, conditions (then/else), waits, actions and end; usable with the keyboard, with a list view
* test run with sample data and no side effects
* draft and publish: every published version stays unchanged for the runs that use it
* actions: message to the site owner, message to a user, set and remove a tag, add a note
* runs with steps, cancel, and resume after a decision
* export and import of single workflows as JSON, duplicate, archive
* limits for parallel runs, fair distribution, emergency pause; on request, runs for the same object or the same user run one after the other

**Built-in triggers**

* WordPress: user registered, post published (public post types only). Only IDs and status are passed on, never name, email address, login, title or content.
* WooCommerce (version 11.2.2 or later, HPOS and legacy order tables): order created, paid, status changed, refunded, cancelled. Status, amounts in the smallest currency unit, currency and IDs are passed on, never addresses, email, names, IP address, customer note or coupon codes. "Order paid" fires only when a payment provider reports the payment: bank transfer, check and cash on delivery never fire it, not even when the order is set to "Processing" by hand. For these payment methods use "status changed" with the condition data.to_status = processing.
* Schedule: daily, weekly or monthly at a time in the time zone of Workflow Captain (setting, empty = the site's time zone). A missed time is caught up at most once.
* Inbound triggers: an add-on can register triggers with fixed, typed fields. Workflow Captain checks every call again and stores it like any other event. Accepting calls from outside (signed webhooks, n8n) is not part of the free plugin.

**Captain Suite (with Workflow Captain Pro) and custom connectors**

* Pass Captain, Voucher Captain, Affiliate Captain and the vendor's license server deliver their events through adapters that come with the add-on Workflow Captain Pro. A Captain product also needs its own Pro add-on. The compatibility matrix lists which versions work together (see FAQ).
* Custom connectors are separate plugins that register under a public contract. They run in the free plugin until Workflow Captain Pro is published; from then on they need Workflow Captain Pro. Each connector must be enabled under "Custom connectors" and checks its own license.
* Without an adapter, new events of a provider are kept as paused. Nothing is deleted and nothing is caught up on its own.

**Operations**

* worker through Action Scheduler when available, otherwise WP-Cron; WP-CLI commands for system cron, migration, verification and diagnostics
* Site Health checks, diagnostics download without personal data
* own capabilities: `manage_workflow_captain`, `edit_workflows`, `activate_workflows`, `view_workflow_logs`, `retry_workflow_runs`, `manage_workflow_integrations`
* audit log of interventions: capabilities, emergency pause, settings, requeued events, cancelled runs, published, paused and archived workflows
* versioned database upgrade: an interrupted upgrade is safely repeated, after a downgrade nothing is changed

Workflow Captain registers no REST routes, shortcodes or sitemaps and prints nothing on public pages. Its one public address is the unsubscribe link of promotional messages (wp-admin/admin-post.php?action=workflow_captain_unsubscribe), signed per user, which shows a confirmation button.

The admin interface is in English, with German translations included (de_DE informal "du", de_DE_formal formal "Sie"; other German locales use one of them).

== Installation ==

1. Upload and activate the plugin. The tables are created on activation (on multisite, per site).
2. Check limits, retention and capabilities under **Workflow Captain → Einstellungen** (settings).
3. If WP-Cron is disabled: run `wp workflow-captain process` every minute from the system cron.

== Frequently Asked Questions ==

= Does a workflow replace the emails of my plugins? =

No. Every core plugin keeps its emails. A workflow only sends additional messages. The editor shows which email of the core plugin goes out for the same occasion anyway.

= Is a message sent twice when the worker stops? =

No. If it is unclear whether a message already went out, the run stops and a person decides.

= What happens if I go back to an older version of the plugin? =

If the database schema is newer than the plugin, the plugin processes nothing and changes nothing until the newer version is installed again.

= What happens if an update is interrupted? =

The table upgrade remembers its progress. If it is interrupted, the worker waits, and after ten minutes the next call in the admin, by cron or `wp workflow-captain migrate` repeats the upgrade from the last finished step. Nothing is deleted.

= Do workflows run in the order of the events? =

Not guaranteed. Several runs can run at the same time. If you need an order, choose "runs one after the other" at the trigger: then a new run waits per object (for example per order) or per user until the older one has finished.

= Can an event get lost? =

Rarely. If the server stops after a plugin has saved its change but before Workflow Captain has stored the event, that event is missing and nothing fetches it later. Once an event is stored, it is processed at least once. Do not use a workflow as the only place where a legal duty is met.

= Which versions of the Captain plugins work together? =

The compatibility matrix lists, per plugin, the version and the contract version from which events arrive: https://github.com/hastla007/wp-workflowmaster/blob/main/docs/KOMPATIBILITAET.md. An adapter only registers with a matching contract; otherwise the page **Workflow Captain → Provider** shows why.

= What do I send to support? =

Use the button "Diagnose herunterladen" (download diagnostics) under **Workflow Captain → Ereignisse** (events) or `wp workflow-captain diagnostics`. The file contains versions, the state of schema and worker, registered adapters and counts per state, but no personal data, no event contents and no secrets. **Tools → Site Health** shows the same checks.

== Privacy ==

Stored events and runs contain IDs (also user IDs, for example of the customer), status, amounts and times, no codes, email addresses, names or free text. Once an event has been processed and no run waits for it, the user ID of whoever triggered it and the event data are removed from the event; if a run waits for it, or if it failed or was paused, they stay until the event is deleted. A run keeps its copy of the event, with data and user IDs, as long as the run itself. Workflow Captain registers with the WordPress personal data export and erasure tools: they find a user as the one who triggered an event, as its object or in its data (for example `customer_user_id`), and for an email address also the notice recipients, the sender and reply-to address and the settings backup for "undo". Finished events are deleted after 30 days, failed and paused events after 90 days. Finished, failed and cancelled runs with their step log are deleted 30 days after they end; runs that still wait, are paused or need an action are kept until they end. The site owner can set each period between 1 and 180 days. Tags and notes that workflows set on an object have their own setting under **Settings → Privacy & retention** (0 to 180 days; default 0 = no period, they stay until a workflow removes them). The unsubscribe record of promotional messages stays in the user account as long as the account exists, also on erasure, so that no promotional message goes out again. The counters of the daily limit per user ID are deleted after 2 days, the settings backup for "undo" (with the notice recipients, sender and reply-to address) after 30 days; the change log keeps the last 50 changes (adjustable from 10 to 500) with the user ID.

How the data flows:

1. A plugin (WordPress, WooCommerce, a Captain plugin through its adapter, a custom connector) reports an event. Workflow Captain checks it and rejects events with forbidden fields (codes, email, names, addresses, free text).
2. The event is stored in a table of the site itself, with the user ID of whoever triggered it, if any.
3. A run copies the event. Steps store only their state and a shortened result.
4. A message to a user looks up the email address only when sending and does not store it.
5. Tags and notes contain only the text the site owner sets in the workflow.
6. Apart from the emails a workflow sends through WordPress, nothing leaves the site. Data for external services (webhooks, n8n) is only sent by an add-on and only after the site owner has set it up.

== External services ==

None. Workflow Captain does not call any external service.

== Screenshots ==

1. Visual editor: condition with a group ("A and (B or C)"), origin at the node, header with trigger, provider and last run.
2. Schedule as trigger: weekly, with the next three times in the time zone of Workflow Captain.
3. Overview: runs of the last 30 days, decisions, errors, worker state, provider status and emergency pause.
4. Workflows with their last run and the errors of the last 30 days.
5. Runs with filters by state and period, with paging.
6. A run: correlation, timeline of the steps, redacted event data and export without personal data.
7. Events of a provider with filters by state and paging.
8. Schedules: rule, next time and last fired.
9. Settings "Status": schema, database upgrade, worker and audit log of interventions.

== Changelog ==

= 0.3.0 =
* Fixes from the review of 01.12.2026: a message action is no longer sent twice when the next step cannot be stored; a cancelled run stays cancelled while one of its steps is still running; a worker whose lease ran out writes nothing more, and a message to many administrators stops sending once its lease is lost; a repeated change to the same order status starts workflows again.
* Fixes in the editor: invalid JSON in "Flow (JSON)" no longer replaces the saved draft; after a test run the editor keeps the unsaved flow; leaving the editor with unsaved changes asks first; Ctrl+Z/Ctrl+Y undo and redo; moving and deleting nodes is announced to screen readers.
* Security and privacy: setting WORKFLOW_CAPTAIN_SECRET_KEY keeps stored secrets readable (fallback to the salt key until `wp workflow-captain secrets` re-encrypts them); outbound checks also block IPv4 addresses embedded in NAT64, 6to4 and Teredo addresses; several Location headers end a redirect; the personal data export shows other people's data only where the person is the subject; notes cannot contain user ID placeholders; events record the current site after switch_to_blog; network-wide deactivation unschedules the worker on every site.
* Faster admin pages and worker: diagnostics built once per request, counts per state in one query, fewer queries per event, new database indexes (schema 6) and chunked deletion of old data; the cause memory of a workflow is kept per product (schema 7).
* "Message to user" has a kind: transaction (default, also for existing workflows) or promotional. Promotional messages are sent only when another plugin confirms consent through the filter workflow_captain_has_consent_v1, never after an unsubscribe, and always with a signed unsubscribe link and List-Unsubscribe headers. The unsubscribe line and page are in the recipient's language.
* English source strings; German translations de_DE (du) and de_DE_formal (Sie) included, also used for de_AT, de_CH and other German locales.
* "Delete all data when the plugin is deleted" can only be switched on by typing the confirmation word (LÖSCHEN, LOESCHEN or DELETE), in WP-CLI with --confirm; undo, import and other tools never switch it on.
* `wp workflow-captain process` without `--limit` now uses the setting "Events and steps per worker pass" (default 25) instead of a fixed 100. Add `--limit=100` to your system cron to keep the previous throughput.
* Saving the settings pages now needs the capability manage_workflow_captain (like import, reset and undo).
* Privacy: the personal data export and erasure of WordPress now cover addresses in the notice recipients and in the settings backup.
* Privacy: the export and erasure now also cover tags and notes on a user, and the export names an unsubscribe record (kept on erasure so no marketing goes out again; removed with the account).
* Privacy: a suggested text for the privacy policy (Settings → Privacy, marked "have it checked legally before use"), with the retention periods filled in from the settings.
* Setup wizard (Workflow Captain → Setup): country profile as a proposal with before/after, sender and footer, a first recipe as a draft. Nothing is saved until "Apply"; every step can be skipped.
* New setting "Delete tags and notes after (days)" (0 = no period, the previous behavior).
* Shipped recipes write amounts and times with the modifiers |money and |date (before: "15000 EUR", a raw UTC time); their tags are English (redeemed, canceled). The editor hint names the modifiers.
* New recipe for the free core: "Order paid: thank the customer and notify the shop managers" (WooCommerce). A new workflow starts with an English example on an available trigger instead of a German Pass Captain example.
* Help, readme and editor say that "Order paid" never fires for bank transfer, check or cash on delivery and name the status change to processing instead.
* Publishing, saving and importing show findings as sentences with the node and a "Show in editor" link instead of codes only; the editor marks the affected field (aria-invalid). The "Recipients" field has a help text.
* Settings locked by an add-on are never announced as a change: `wp workflow-captain settings set` refuses them, `list` and `get` show the lock, and the import preview, country profile and setup wizard mark locked fields and fields a filter overrides, with the value in effect.
* Country profiles take over the quiet time only with start and end together; the time zone is not proposed when the one in effect already matches, an empty time zone shows as "WordPress time zone (…)" and is never preselected.
* Undo (settings page and `wp workflow-captain settings undo`, which now lists the changes and asks first; `--yes` skips) only restores fields that still have the value of the import, reset or profile; fields changed again since keep their value.
* Saving one settings tab no longer overwrites the other tabs with the values from when the page was loaded.
* The Status tab shows every kept change log entry (setting "Change log entries", up to 500), 25 per page.
* Fixes: a locked "Step log" no longer writes a daily "switched back" entry; "Site time zone" labels now say "Time zone of Workflow Captain"; counted messages use singular and plural.
* Privacy: export and erasure now also find a user named in event data (for example `customer_user_id` of WooCommerce orders, `author_user_id`) or as the object of an event, in stored events and in runs, also when a user account is deleted; the data of those events and run copies is cleared. The export of a run lists the data of its event copy.
* Privacy: export and erasure for an email address also cover a sender or reply-to address kept in the settings backup for "undo"; erasure clears it there, so undo cannot bring it back.
* Privacy: events of an unknown type, events discarded after a re-read and events stopped by the loop limit no longer keep the user ID and data. The privacy policy suggestion and this readme now say when the user ID is removed and name the addresses in the settings export.
* Pausing a workflow now also holds its open runs (no further messages); resuming continues them. Archived workflows still finish their open runs.
* Archiving a paused workflow keeps its open runs held (before: they were released and sent at once); each needs a decision and is resumed or canceled in its run view. Archiving an active workflow still lets its open runs finish.
* Test mode is kept per run: a run started in test mode stays a test run to its end, even when test mode is switched off meanwhile (switching test mode on still applies at once). The run view shows "Test run".
* Run views: steps put back for quiet hours or the daily limit say so with the time they wait until; reasons and errors such as mail_failed are explained in words (the code stays visible); "Occurred" is shown in the Workflow Captain time zone.
* Fixes: the first save of the settings no longer logs every field as changed; sender settings appear in the change log, sender and reply-to addresses are masked there; a daily-limit slot of a failed mail goes back to the day it was taken; schedule list and undo show times in the Workflow Captain time zone; reset knows the sections General and Messages.
* Fix: the daily notice mail uses the singular or plural per line ("1 run needs a decision") and sets a From name only when WooCommerce has one.
* Security: invalid addresses and values entered in the settings are shown escaped in the error messages.
* Security (for add-ons): SafeHttp drops Authorization, Cookie, signature and other secret headers on a redirect to another host, port or scheme, follows 301/302/303 after POST as GET without body, and refuses with transport:no_curl when cURL cannot pin the checked IP. InboundGuard counts the rate limit only for correctly signed requests (failed attempts separately, answered with too_many_failures), stores nonces atomically, and its transients are named workflow_captain_* so the uninstall removes them.
* Sending rules for messages to customers: quiet time, sending days and a limit of messages per customer and day. Outside the window a message waits; over the limit it waits for the next day or is skipped (setting).
* Sender name, sender address, reply-to address and a footer for messages (Settings → Messages); empty fields keep the previous behavior.
* Own time zone of Workflow Captain for schedules, delays in days, the quiet time, the daily limit and the times shown in the admin (empty: the time zone of WordPress).
* Detailed step log for finding a problem; it switches back to normal by itself after 7 days.
* "Message to user" can have up to ten language versions: the recipient's profile language picks one, and placeholders with |date, |day, |number and |money write in that language.
* Pro hints (a gray line of text at the end of a settings tab, can be switched off; no ads, no data sent) and fields of add-ons in the settings tabs.
* Faster front end: the five small options every request reads are autoloaded; all other options stay not autoloaded.
* Webhooks (add-ons): a redirect 307/308 of a webhook target to another address is refused (redirect:cross_origin); the run view asks to enter the target address directly.
* Developer: adapter contract 0.5.0. Contract 0.2.0 added Suspend, Halt and Waiting and the hooks workflow_captain_waiting_v1, workflow_captain_has_consent_v1 and workflow_captain_settings_fields_v1; contract 0.3.0 adds workflow_captain_setting_source_v1, workflow_captain_setting_locked_v1 and workflow_captain_unsubscribed_v1; contract 0.4.0 accepts only a strict true from workflow_captain_connector_runtime_allowed_v1, lets InboundGuard count the rate limit only after a valid signature (new reason too_many_failures, 429) and lets SafeHttp refuse requests it cannot pin (transport:no_curl, transport:no_pin); contract 0.4.1 checks replays before the rate limit (a replayed request no longer uses up the quota) and lets only harmless headers follow a redirect to another origin; contract 0.4.2 refuses a webhook redirect 307/308 to another origin with the permanent error redirect:cross_origin (the body is never sent there). Contract 0.5.0 adds the filter workflow_captain_action_unavailable_text_v1 (own text when an action is not available, in the editor, the check notice and the run view), the helper class WorkflowCaptain\Api (workflow_name(), run_url()) and InboundTriggers::request_id(); add-ons with their own delivery must respect the test mode (TestMode::mode()). Every hook names its plugin and contract version (@since and docs/SDK.md).
* Fix: the unsubscribe page and line are German again for recipients with de_AT, de_CH, de_CH_informal and other German locales (the German fallback was lost after switching to the recipient's language).
* Fix: without the PHP extension intl, numbers and amounts for Switzerland and Liechtenstein are written as 1’234.56 (before: 1.234,56).
* Setup wizard: "Skip this step" and "Back" work even with an invalid address in the form; errors are listed at the top of the step, announced to screen readers and linked to their fields.
* The plugin description on the Plugins screen is English and translated.
* Front-end pages no longer check the plan of the worker queue (three database queries fewer with Action Scheduler); the admin, cron and WP-CLI still do.
* Plugin Check reports no errors (wp_strip_all_tags() instead of strip_tags(), reasons for the remaining escaping notes).
* Editor: "Show in editor" in the notice after saving, importing or publishing selects the node without reloading the page, so its fields stay marked as invalid and get the focus; opened in a new tab, the draft is checked again. The link names the node for screen readers.
* Settings: a field an add-on locks says so ("This value is locked (by …) and cannot be changed here") with the value by name, linked to the field group; notes on filtered fields show the value by name too (e.g. "Off" instead of -1, weekdays instead of 127).
* Editor: a stored value that is not one of a field's options is shown as "— (invalid: …)" instead of looking like the first valid option.
* Undo on the settings page is offered only when it would restore something; when every field was changed again since then or is locked, it says "Nothing to restore" and keeps the backup (as WP-CLI does).
* Privacy: erasing an email address also removes its fingerprint from the settings backup for "undo".
* Country profiles: when an add-on locks one end of the quiet time, the other end can be taken over alone if the locked end has a value; if the locked end leaves the quiet time off, the profile says so (pair_locked) instead of asking for both ends.
* Run views: a run of a paused workflow says "Held: the workflow is paused" (also in the run list).
* Run view: "Test run" shows the test mode in effect for an open run (the stricter of its start mode and the site's mode now).
* Run view: a wait step shows the time the next step runs in the Workflow Captain time zone, also in the column "Waiting until".
* Screen readers (protocol, section 7): after "Check and publish", saving or importing, the focus moves to the notice (the list of findings is a named region); after "Show proposal" of a country profile (settings and setup) the focus moves to the proposal; notes on filtered fields are tied to their field (aria-describedby); the table of roles has a name; the weekdays mark the first checkbox as invalid instead of the group; the error summary of the setup is focused without also being an alert, and its links focus their field.
* Editor and screen readers: the connect mode is shown on the start node and in a bar with "Cancel connecting"; Escape or Enter on the same node cancels it with a message. Enter on a node moves the focus to its first field. Messages are said again when the same text repeats, and the first one waits until the page is read. The key help names the focus mode of NVDA (NVDA+Space) and Quick Nav of VoiceOver.
* Settings: when an add-on refuses a value of its own fields at the end of a settings tab, its message is now shown at the top of the tab (before, the page gave no feedback at all).
* Run view: long step results (for example the waiting state of an add-on step) wrap inside their cell instead of widening the page at 1280 px.

= 0.2.0 =
* Minimum versions: PHP 8.5 and WordPress 7.0; below that the plugin stays inactive with a notice. The WooCommerce adapter needs WooCommerce 11.2.2. Site Health recommends an update when the database server is older than MySQL 9.7 or MariaDB 12.3 (no block).
* Workflow engine: workflows, versions, runs, steps, conditions, waits, actions of version 1.
* Visual editor with test run, condition form, placeholders, zoom and a hint about the emails of the core plugins.
* Limits for parallel runs, fairness, serialisation, heartbeat, emergency pause.
* Settings (general, execution, notifications, privacy, roles and capabilities, status), overview page, Site Health.
* Export, import, duplicate and archive workflows; WP-CLI commands; Action Scheduler when available.
* Triggers for WordPress, WooCommerce, schedules and inbound triggers of add-ons; registration of custom connectors.
* Database upgrade with a lock and safe repetition; audit log of interventions; setting "runs one after the other" in the editor.
* Workflows, runs and events paged with a total count; run view with correlation, timeline of the steps and redacted event data.
* Editor: origin (provider, plugin and contract version) and short description at the node, header with state, version, last run, test run and publish; field of a condition as a list with data type and example value; preview of the next times of a schedule in the site's time zone.
* Export a run as redacted JSON (without users and secrets); "Im Editor zeigen" (show in editor) jumps from the step to the marked node; workflow list with the last run and the errors of the last 30 days.
* Schedule: a time in the repeated hour at the end of daylight saving time now also applies at its first occurrence east of UTC (before: one hour later).
* Filter runs by period (last 24 hours to 90 days or custom dates); overview with the tile "runs · 30 days" and provider status; new page "Zeitpläne" (schedules) with the next time and the last firing in the site's time zone.
* Settings: one register of all settings with a filter per field (workflow_captain_setting_<key>); export and import of the settings as a file with a preview, reset per tab, undo for 30 days, and "wp workflow-captain settings"; retries and chain depth adjustable (1 to 8), retention up to 180 days, roles as recipients of operator messages, test mode for the whole site, change log length, "keep data when the plugin is deleted" (now the default), "store secrets only with an own key".
* Editor: drag building blocks onto the flow; "+ Gruppe" (add group) in the condition form (one group level, at most 20 rules); warning sign at the node when a provider is missing, an output is open or rules are invalid; "last fired" in the schedule.

= 0.1.0 =
* First version of the consumer following docs/SPEC-suite-events.md (draft 1.0.0-draft.5).
