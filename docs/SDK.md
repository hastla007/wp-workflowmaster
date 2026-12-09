# Workflow Captain – Entwickler-SDK

Stand: Plugin 0.3.0, Spezifikation [`SPEC-suite-events.md`](SPEC-suite-events.md) 1.0.0 (abgenommen am 30.11.2026). Die Schnittstellen sind **stabil nach R-13.1; Abkündigung nach R-3.7** (R-13.2): Eine Änderung braucht eine neue Version, und eine abgekündigte Schnittstelle bleibt mindestens zwei MINOR-Versionen und sechs Monate. Die Vertragskonstante des Kerns ist eine eigene Version (Abschnitt 13 der Spezifikation) und ändert sich mit der Abnahme nicht. Ihre Version steht in `WORKFLOW_CAPTAIN_CONTRACT_VERSION`. Seit `0.5.0` (07.12.2026, MINOR, nur Ergänzungen, auf Wunsch von Workflow Captain Pro): der Filter `workflow_captain_action_unavailable_text_v1` (eigener Text, wenn eine Aktion nicht verfügbar ist; Abschnitt 5), die Hilfsklasse `WorkflowCaptain\Api` mit `workflow_name()` und `run_url()` (Abschnitt 5e), `InboundTriggers::request_id()` für die Kennung eines eingehenden Aufrufs aus Verbindung, Zeit und Nonce und die Regel, dass Add-ons mit eigener Zustellung den Testmodus beachten MÜSSEN (Abschnitt 5a, Spezifikation R-4.18a). Ein Add-on prüft das mit `version_compare( WORKFLOW_CAPTAIN_CONTRACT_VERSION, '0.5.0', '>=' )`; ältere Kerne haben weder Filter noch Klasse, `class_exists( '\\WorkflowCaptain\\Api' )` genügt als Gegenprobe. Seit `0.4.2` (30.11.2026, PATCH, Entscheidung der Inhaberin): `Security\SafeHttp` lehnt im Profil `webhook` eine Weiterleitung 307/308 auf einen anderen Ursprung (Schema, Host oder Port) mit dem dauerhaften Fehler `redirect:cross_origin` ab; der Body geht nie an ein fremdes Weiterleitungsziel. Weiterleitungen auf denselben Ursprung und 301/302/303 (weiter als GET ohne Body, nur harmlose Kopfzeilen) bleiben erlaubt; das Profil `n8n` ist unverändert. Seit `0.4.1` (30.11.2026, PATCH): `Security\InboundGuard` prüft die Wiederholung vor dem Rate-Limit, `Security\SafeHttp` lässt bei einer Weiterleitung auf einen anderen Ursprung nur die Kopfzeilen aus `SafeHttp::CROSS_ORIGIN_HEADERS` durch und behandelt `//host/pfad` als anderen Host. Seit `0.4.0` (30.11.2026, MINOR): eigene Connectoren laufen nur, wenn `workflow_captain_connector_runtime_allowed_v1` strikt `true` liefert (ab Werk `true`, bis Workflow Captain Pro erscheint; Workflow Captain Pro liefert mit dem Recht `workflow.custom_connectors` `true` und reicht ohne Recht den Wert des Kerns durch, captain-pro #51); `Security\InboundGuard` zählt das Rate-Limit erst nach gültiger Signatur und meldet Fehlversuche als `too_many_failures` (429); `Security\SafeHttp` lehnt Anfragen ab, die es nicht an die geprüfte IP binden kann (`transport:no_curl`, `transport:no_pin`). Ein Add-on prüft das mit `version_compare( WORKFLOW_CAPTAIN_CONTRACT_VERSION, '0.4.0', '>=' )`. Seit `0.3.0` (30.11.2026, MINOR): die Filter `workflow_captain_setting_source_v1` und `workflow_captain_setting_locked_v1` (SET-WC-20) und die Action `workflow_captain_unsubscribed_v1` (F-13); ein Add-on prüft sie mit `version_compare( WORKFLOW_CAPTAIN_CONTRACT_VERSION, '0.3.0', '>=' )`. Seit `0.2.0`: MINOR-Erhöhung für `Suspend`, `Halt`, `Waiting`, die Hooks `workflow_captain_waiting_v1`, `workflow_captain_has_consent_v1` und `workflow_captain_settings_fields_v1` sowie die optionalen Directory-Schnittstellen `Engine\Marketing`, `Engine\MessageFooter` und `Engine\UserLocale`, Abschnitt 3a; Adapter und Connectoren mit `0.1.0` bleiben gültig).

## 1. Bausteine

| Baustein | Klasse | Aufgabe |
|---|---|---|
| Adapter | `WorkflowCaptain\Adapter\Adapter` | liefert Ereignisse eines Providers an den Consumer; liegt für Captain-Produkte in einem Add-on, nie im Kern (A-1). Eingebaut sind nur die Adapter für WordPress und WooCommerce (`src/Providers`, F-20) |
| Consumer | `WorkflowCaptain\Consumer\Consumer` | baut den Umschlag, speichert einmal je Idempotenzschlüssel, wiederholt, schützt vor Schleifen |
| Engine | `WorkflowCaptain\Engine\Engine` | startet Läufe veröffentlichter Workflows und führt ihre Schritte aus |
| Aktion | `WorkflowCaptain\Engine\Action` | ein Befehl, den ein Schritt ausführt; nur Befehle aus Abschnitt 8.1 der Spezifikation |

## 0. Anforderungen (MINVER-1)

Seit 17.11.2026 gelten für Workflow Captain, alle Pro-Add-ons und eigene Connectoren dieselben Mindestversionen:

| Komponente | Mindestens | Hinweis |
|---|---|---|
| PHP | 8.5 | PHP 8.6 läuft in der CI experimentell mit; Code soll unter 8.6 ohne Deprecations laufen |
| WordPress | 7.0 | getestet bis 7.1 |
| WooCommerce | 11.2.2 | nur wo genutzt (eingebauter WooCommerce-Adapter, Connectoren mit Bestellbezug); 11.2.0 und 11.2.1 geben Bestelldaten eines früheren Store-API-Checkouts weiter (behoben in 11.2.2) |
| Datenbank | MySQL 9.7 oder MariaDB 12.3 | ältere Server nur Warnung im Website-Zustand, keine Sperre |

Ein Connector setzt im Plugin-Kopf `Requires at least: 7.0`, `Requires PHP: 8.5` und `Requires Plugins: workflow-captain` (Beispiel: `examples/starter-connector/wfc-starter-connector.php`). Unter PHP 8.5 oder WordPress 7.0 lädt Workflow Captain nicht (Hinweis im Admin, keine Aktivierung); die Hooks `workflow_captain_*` feuern dann nicht, ein Connector läuft also ohne den Kern weiter. Die Werte stehen im Code als Konstanten von `WorkflowCaptain\Requirements` (`PHP`, `WORDPRESS`, `WOOCOMMERCE`, `MYSQL`, `MARIADB`).

## 1a. Welche Adapter es gibt

| Quelle | Produkt (`source.product`) | Wo der Adapter liegt | Voraussetzung |
|---|---|---|---|
| WordPress | `wordpress` | Kern, `src/Providers/WordPressAdapter.php` | WordPress ≥ 7.0 |
| WooCommerce | `woocommerce` | Kern, `src/Providers/WooCommerceAdapter.php` | WooCommerce ≥ 11.2.2 aktiv (HPOS und klassisch; 11.2.0 und 11.2.1 geben Bestelldaten eines früheren Store-API-Checkouts weiter, `src/Requirements.php`); darunter meldet sich der Adapter nicht an (Grund `provider_too_old` auf der Seite „Provider“) |
| Zeitplan | `workflow-captain` | Kern, `src/Providers/ScheduleAdapter.php`, `src/Engine/Schedule.php` | – |
| Eingehende Auslöser | `workflow-captain` (`workflow.inbound.*`) | Kern, `src/Engine/InboundTriggers.php`; die Annahme (REST-Route, Signatur) liegt im Add-on | ein Add-on meldet Auslöser an |
| Pass, Voucher, Affiliate Captain, Lizenzserver | `pass-captain`, `voucher-captain`, `affiliate-captain`, `wp-license` | Workflow Captain Pro (`src/Suite/`) | Vertragsversionen in [`KOMPATIBILITAET.md`](KOMPATIBILITAET.md); je Produkt dessen Pro-Add-on (Spezifikation 10.1) |
| Eigene Connectoren | eigenes Präfix `x…` | eigenes Plugin nach [`CONNECTOR-CONTRACT.md`](CONNECTOR-CONTRACT.md), Beispiel `examples/starter-connector/` | Laufzeit im kostenlosen Kern, bis Workflow Captain Pro erscheint, danach durch Workflow Captain Pro (Entscheidung der Inhaberin 30.11.2026; Filter `workflow_captain_connector_runtime_allowed_v1`, ab Werk `true`, nur ein striktes `true` erlaubt die Laufzeit; Pro liefert mit seinem Recht `true` und reicht ohne Recht den Wert des Kerns durch, captain-pro #51); Freigabe unter „Eigene Connectoren“; die eigene Lizenz prüft der Connector selbst |

Der Kern kennt keine Lizenz. Fehlt ein Adapter, bleiben seine offenen Ereignisse als `paused` (`adapter_unregistered`) liegen und werden nicht von selbst nachgeholt (R-10.8).

## 2. Einen Adapter schreiben

```php
use WorkflowCaptain\Adapter\Adapter;
use WorkflowCaptain\Envelope\IdempotencyKey;

final class Pass_Adapter implements Adapter {
	public function product(): string { return 'pass-captain'; }
	public function core_version(): string { return WPCAP_VERSION; }
	public function contract_version(): ?string { return defined( 'WPCAP_CONTRACT_VERSION' ) ? WPCAP_CONTRACT_VERSION : null; }
	public function types(): array { return array( 'pass.ticket.checked_in' ); }
	public function needs_reread( string $type ): bool { return false; }
	public function reread( array $envelope ): bool { return true; }

	public function hook(): void {
		// Priorität größer als 10 (R-7.5).
		add_action( 'wpcap_ticket_checked_in', array( $this, 'on_checked_in' ), 20, 2 );
	}

	public function on_checked_in( $ticket_id, $context ): void {
		try {
			$ticket = \PassCaptain\Orders::tickets_for_order( /* … */ ); // nur lesen, nur Felder der Positivliste
			\WorkflowCaptain\Plugin::instance()->consumer()->capture( $this, array(
				'type'          => 'pass.ticket.checked_in',
				'subject'       => array( 'type' => 'ticket', 'id' => $public_id, 'id_kind' => 'public' ),
				'data'          => array( 'checkin_source' => (string) $context['source'], 'device_id' => (int) $context['device_id'] ),
				'actor_user_id' => get_current_user_id() ?: null,
				'discriminator' => (string) ( $context['idempotency_key'] ?? '' ),
			) );
		} catch ( \Throwable $e ) {
			// Nichts darf den Provider erreichen (R-7.6).
		}
	}
}

add_action( 'workflow_captain_register_adapters_v1', function ( $registry ) {
	// Nur wenn Workflow Captain Pro UND das Pro-Add-on des Produkts lizenziert sind (D6, R-10.2) – geprüft im Add-on.
	$adapter = new Pass_Adapter();
	if ( $registry->add( $adapter ) ) {
		$adapter->hook();
	}
} );
```

Regeln, die der Adapter einhält:

- **Positivliste je Ereignistyp** (R-5.2): Die erlaubten Felder stehen in der Spezifikation 4.2 bis 4.5 und maschinenlesbar in [`catalog/suite-events-v1.json`](catalog/suite-events-v1.json). Nie Codes, Tokens, E-Mail-Adressen, Namen oder Freitext (Abschnitt 5).
- **Diskriminator** nach R-7.9: gleich bei einer Wiederholung derselben Action, verschieden bei zwei echten Ereignissen.
- **Gegenlesen:** Feuert eine Action nicht belegt nach dem Commit, gibt `needs_reread()` `true` zurück und `reread()` liest den Zustand über die Lesefunktionen des Providers (R-7.4, Tabelle in 8.1).
- **Vertragsgrenze:** Der Adapter meldet sich nur an, wenn der Vertrag des Providers mindestens die nötige Version hat und dieselbe MAJOR (R-13.4).
- **Nachweise A-1 bis A-11:** [`../tests/adapter-kit/`](../tests/adapter-kit/).

Den Consumer erreicht ein Add-on über `WorkflowCaptain\Plugin::instance()->consumer()` (Action `workflow_captain_loaded` abwarten).

## 3. Eine Aktion anmelden

```php
add_action( 'workflow_captain_actions_v1', function ( $registry ) {
	$registry->add( new My_Action() ); // implementiert WorkflowCaptain\Engine\Action
} );
```

- `capability()`: Berechtigung, die ein Mensch für dieselbe Handlung bräuchte (R-8.6). Der veröffentlichende Benutzer muss sie haben (R-8.7). Vor jeder Ausführung prüft die Engine sie erneut; fehlt sie, pausiert der Lauf (R-8.8). `null` für Befehle, die nur im Consumer schreiben.
- `idempotent()`: `true` nur, wenn der Empfänger den Idempotenzschlüssel (`ActionContext::$idempotency_key`) erneut prüft. Sonst bucht die Engine den Seiteneffekt und wiederholt nach einem unklaren Ausgang nie von selbst (R-8.12).
- Lange Aktionen (z. B. eine Schleife über viele Empfänger) rufen `ActionContext::heartbeat()` regelmäßig, etwa vor jedem weiteren Element. Die Engine verlängert die Sperre höchstens alle 30 Sekunden; dazwischen gibt der Aufruf `true` zurück, ohne zu schreiben. Gibt er `false` zurück, hält ein anderer Worker den Schritt: sofort aufhören und nichts weiter bewirken (Beispiel `notify.admin`, WF-AUD-K-08).
- `execute()` wirft `TransientFailure` (Wiederholung nach Plan, R-8.11) oder `PermanentFailure` (Aktion erforderlich; mit `pause = true` pausiert). Das Ergebnis ist ein flaches Array ohne persönliche Daten; Werte mit `@` werden verworfen.
- Ereignisse, die eine Aktion im selben Prozess auslöst, bekommen die Kausalkette automatisch (R-7.12). Erzeugt eine Aktion ein Objekt, das später Ereignisse auslöst, ruft sie `Consumer::remember_cause( $subject_type, $subject_id, $cause, $product )` auf. `$product` ist das Produkt, dessen Ereignisse das Objekt nennen (z. B. `pass-captain`); ohne Produkt (bisheriger Aufruf, weiter gültig) gilt die Erinnerung für Ereignisse jedes Produkts, dann unterdrückt z. B. die Erinnerung an Bestellung 5 von Pass Captain sieben Tage lang auch Workflows für WooCommerce-Bestellung 5 (WF-AUD-K-11). Der optionale Parameter ist eine Ergänzung im Kern ab Schema 7.
- Ausdrücklich verboten sind alle Befehle aus 8.2. Das Testkit prüft das (A-9).
- Seit Vertrag `0.2.0` darf `execute()` außerdem `Engine\Suspend` (Lauf anhalten) oder `Engine\Halt` (Lauf regulär beenden) werfen (Abschnitt 3a).

## 3a. Lauf anhalten, fortsetzen, regulär beenden (Vertrag 0.2.0)

Für Aktionen, die auf etwas außerhalb des Laufs warten (zum Beispiel eine Freigabe durch einen Menschen), oder die den Lauf an dieser Stelle ordentlich beenden. Ab `WORKFLOW_CAPTAIN_CONTRACT_VERSION` `0.2.0`; ein Add-on prüft vorher `version_compare( WORKFLOW_CAPTAIN_CONTRACT_VERSION, '0.2.0', '>=' )`.

```php
final class Suspend extends \RuntimeException { // WorkflowCaptain\Engine\Suspend
	public function __construct( public readonly string $reason, public readonly ?int $until = null ) {}
}
final class Halt extends \RuntimeException {    // WorkflowCaptain\Engine\Halt
	public function __construct( public readonly string $reason, public readonly array $result = array() ) {}
}
final class Waiting {                            // WorkflowCaptain\Engine\Waiting
	public function resume( int $step_id, string $action_key ): bool;
	public function state( int $step_id ): ?string;
}
```

- **Grund** (`$reason`) ist bei beiden ein fester Code aus `a-z`, `0-9`, `_`, `:`, `.`, `-`, höchstens 64 Zeichen, nie ein Wert aus dem Ereignis. Sonst wirft der Konstruktor `InvalidArgumentException`.
- **`throw new Suspend( 'needs_release', $until )`**: Es ist nichts passiert. Der Schritt geht in den Zustand `waiting` (`EngineStore::STEP_WAITING`), der Lauf in `waiting` (`EngineStore::RUN_WAITING`, Grund in `last_error`). Die Sperre (Lease) wird frei, **kein Versuch** wird gezählt, **kein Seiteneffekt** gebucht (auch bei nicht idempotenten Aktionen). Schrittprotokoll: `{"waiting":"<grund>","until":"<RFC 3339>"|null}`. Mit `$until` (UTC-Zeitstempel) ist der Schritt ab diesem Zeitpunkt wieder fällig; mit `null` weckt ihn nur `Waiting::resume()`.
- Nach dem Wecken führt der Worker **dieselbe** Aktion erneut aus, mit derselben `ActionContext::$step_id` und demselben `$idempotency_key`. Wirft sie wieder `Suspend`, wartet der Schritt erneut.
- Ein wartender Schritt belegt keinen Worker-Platz, gilt nie als überfällig (`overdue`, Nachholgrenze) und nie als hängend (Diagnose, `stuck`); die Wartezeit zählt nicht. Ein wartender Lauf ist **offen**: er hält bei `serialize` spätere Läufe desselben Objekts zurück, fällt nicht unter die Aufbewahrung beendeter Läufe und kann abgebrochen werden (der wartende Schritt wird mit abgebrochen). Notpause, Testmodus und Parallelitätsgrenzen gelten wie für jeden Schritt.
- In Läufen von einer anderen Website des Netzwerks (Abschnitt 5b) ist `Suspend` nicht erlaubt: der Schritt pausiert mit `suspend_not_network_safe`.
- **`throw new Halt( 'limit_reached', array( 'count' => 3 ) )`**: Der Schritt ist erfolgreich, sein Ergebnis ist `$result` (redigiert wie jedes Ergebnis) plus `{"halted":"<grund>"}`. Es entsteht **kein** Folgeschritt; der Lauf endet als `stopped` mit dem Grund in `last_error`, wie eine Bedingung im Modus „stop“. Keine Wiederholung, keine Handlungsaufforderung.
- **`Waiting::resume( $step_id, $action_key )`** setzt einen wartenden Schritt atomar (`UPDATE … WHERE state = 'waiting'`) zurück in die Warteschlange, fällig sofort, und den Lauf von `waiting` auf `running`; ohne Versuch und ohne Seiteneffekt. Der nächste Worker-Durchlauf (WP-Cron/Action Scheduler jede Minute oder `wp workflow-captain process`) führt ihn aus wie jeden fälligen Schritt. `resume()` gilt nur, wenn der Knoten des Schritts die Aktion `$action_key` nutzt, und gibt `false` zurück bei unbekanntem, abgebrochenem oder schon gewecktem Schritt und bei fremder Aktion; ein zweiter Aufruf gibt `false`. `resume()` prüft **keine Benutzerrechte**: das tut der Aufrufer, einschließlich seines eigenen Audit-Eintrags.
- **`Waiting::state( $step_id )`** liefert den Zustand des Schritts (`EngineStore::STEP_*`) oder `null`.
- **Hook** `workflow_captain_waiting_v1` (Action, Argument `Waiting $waiting`): einmal je Anfrage auf `init` mit Priorität 20, auch in Cron, WP-CLI und während der Notpause. Wer `resume()` braucht, merkt sich das Objekt:

```php
add_action( 'workflow_captain_waiting_v1', function ( \WorkflowCaptain\Engine\Waiting $waiting ) {
	My_Release::$waiting = $waiting; // später, nach eigener Rechteprüfung und Audit: $waiting->resume( $step_id, 'my.release' )
} );
```

- Testlauf mit Beispieldaten (Editor): Aktionen werden dort nie ausgeführt, also auch kein `Suspend`/`Halt`; der Schritt erscheint im Pfad, gespeichert wird nichts.
- Speicherung nur in den Kerntabellen: `steps.state` und `runs.state` (`varchar(20)`) nehmen `waiting` auf, `steps.due_at` die Frist; ohne Frist steht dort `EngineStore::WAIT_NO_DEADLINE` (`9999-12-31 23:59:59`), weil die Spalte `NOT NULL` ist. Der vorhandene Index `due (state, due_at)` deckt die Abfrage ab; kein Schemawechsel.
- `Engine\EngineStore` ist kein Vertrag zum Implementieren: Vertrag sind nur seine Konstanten (`STEP_*`, `RUN_*`, `WAIT_NO_DEADLINE`). Die einzige Implementierung ist die des Kerns; neue Methoden (z. B. `hold_runs()` in Plugin 0.3.0) können in jeder Version dazukommen (`@internal`).

**Bewusstes Verhalten (bestätigt am 24.11.2026):**

- Nach Ablauf der Frist ist der Schritt ein gewöhnlicher fälliger Schritt. Läuft der Worker danach länger als die Nachholgrenze nicht (Einstellung „Nachholgrenze“, Vorgabe 24 Stunden), wird er wie jeder verspätete Schritt `overdue` und braucht eine Handlung im Admin, bevor die Aktion über den Fristausgang entscheidet. Die Wartezeit vor der Frist zählt nie.
- Im Testmodus „ohne Seiteneffekte“ führt der Kern keine Aktion aus: Ein Schritt, der anhalten würde, wird als `skipped: test_mode` gebucht, der Lauf geht weiter, und auch die folgenden Aktionen bewirken nichts. Ein Testlauf hält also nie an.

## 4. Workflow-Format

Workflows entstehen im visuellen Editor (Admin „Workflows“); darunter steht dasselbe JSON, das Export und Import nutzen. Format und Regeln stehen in `src/Engine/Graph.php`; Knoten sind `trigger`, `condition`, `action`, `delay` und `end`. Bedingungen: `src/Engine/Conditions.php`. Platzhalter in Texten: `{{type}}`, `{{occurred_at}}`, `{{subject.type}}`, `{{subject.id}}`, `{{source.product}}`, `{{data.<feld>}}`. Zusätze schreiben Werte in der Sprache der Nachricht (SET-WC-32, Spezifikation R-9.10): `{{occurred_at|date}}`, `{{occurred_at|day}}`, `{{data.<feld>|number}}` bzw. `|number:2`, `{{data.<feld>_minor|money}}` bzw. `|money:EUR`; ohne Zusatz bleibt der Rohwert. `notify.user` nimmt optional `versions` (Sprachfassungen je Locale, SET-WC-18) und `purpose` (`transactional`, Vorgabe, oder `promotional`: nur mit Einwilligung über `workflow_captain_has_consent_v1`, mit Abmelde-Link; Spezifikation R-9.6 bis R-9.8). Ein Directory kann `Engine\Marketing` (Einwilligung, Abmeldeliste, Abmelde-Link und -zeile, Versand mit `List-Unsubscribe`) und `Engine\MessageFooter` (Fußzeile der Website) umsetzen; ohne `Marketing` geht keine Werbenachricht hinaus. Ein Directory kann `Engine\UserLocale` (`locale_of()`, `site_locale()`) umsetzen; ohne gilt der Haupttext. Wortlaut von Preisangaben: Rechtsprüfung. Am Auslöser: `schedule` (für `workflow.schedule.due`) und `serialize` (`subject` oder `actor`: je Objekt oder Benutzer höchstens ein Lauf dieses Workflows gleichzeitig, die übrigen warten in Startreihenfolge; ohne `serialize` gibt es keine Reihenfolge, Spezifikation 7.5).

## 5. Hooks

| Hook | Art | Seit Plugin (Vertrag) | Zweck |
|---|---|---|---|
| `workflow_captain_loaded` | Action | 0.1.0 (0.1.0) | Kern ist geladen |
| `workflow_captain_register_adapters_v1` | Action | 0.1.0 (0.1.0) | Adapter anmelden (`init`, Priorität 20). Die eingebauten Adapter `wordpress` und `woocommerce` sind dann schon angemeldet; ein zweiter Adapter für dasselbe Produkt wird abgelehnt (`already_registered`) |
| `workflow_captain_actions_v1` | Action | 0.2.0 (0.1.0) | Aktionen anmelden |
| `workflow_captain_waiting_v1` | Action | 0.3.0 (0.2.0) | `Engine\Waiting` zum Wecken wartender Schritte (`Suspend`), einmal je Anfrage auf `init`, Priorität 20, auch in Cron, WP-CLI und Notpause (seit Vertrag 0.2.0, Abschnitt 3a) |
| `workflow_captain_dispatcher` | Filter | 0.1.0 (0.1.0) | eigene Engine statt der des Kerns (selten) |
| `workflow_captain_foreign_runs_v1` | Action | 0.3.0 (0.2.0) | Läufe von einer anderen Website des Netzwerks: Resolver, Gate und Beobachter an `Engine\ForeignRuns` setzen (Abschnitt 5b) |
| `workflow_captain_worker_batch` | Filter | 0.1.0 (0.1.0) | Ereignisse und Schritte je Worker-Durchlauf (1 bis 200, Standard 25) |
| `workflow_captain_event_processed_v1` | Action | 0.3.0 (0.2.0) | Ereignis vom Worker verarbeitet (für Ausgangswarteschlangen von Add-ons, 4.10) |
| `workflow_captain_inbound_triggers_v1` | Filter | 0.3.0 (0.2.0) | Auslöser für eingehende Aufrufe anmelden; speichern mit `Consumer::capture_inbound()` |
| `workflow_captain_register_connectors_v1` | Action | 0.2.0 (0.1.0) | Eigenen Connector mit Manifest anmelden (`init`, Priorität 20, nach den Adaptern; [`CONNECTOR-CONTRACT.md`](CONNECTOR-CONTRACT.md)) |
| `workflow_captain_templates` | Filter | 0.2.0 (0.1.0) | weitere Vorlagen-Dateien (absolute Pfade zu JSON im Exportformat) für die Seite „Vorlagen“ |
| `workflow_captain_secret_stores` | Filter | 0.2.0 (0.1.0) | Speicher von Add-ons mit Geheimnissen im Tresor anmelden, damit sie nach einem Schlüsselwechsel neu verschlüsselt werden (`context`, `load`, `save`; `src/Security/SecretStores.php`) |
| `workflow_captain_audit_labels_v1` | Filter | 0.3.0 (0.2.0) | Beschriftungen für Audit-Einträge von Add-ons (Status-Tab) |
| `workflow_captain_connector_runtime_allowed_v1` | Filter | 0.3.0 (0.2.0) | Laufzeit eigener Connectoren erlauben: nur ein striktes `true` erlaubt sie (seit Vertrag 0.4.0); ab Werk `true`, bis Workflow Captain Pro erscheint (Entscheidung der Inhaberin 30.11.2026; dann `false` nach F-18a); Workflow Captain Pro liefert mit Recht `true`, ohne Recht (fehlende oder abgelaufene Lizenz) reicht es den Wert des Kerns unverändert durch (Entscheidung der Inhaberin 30.11.2026, captain-pro #51) |
| `workflow_captain_retention_days` | Filter | 0.1.0 (0.1.0) | Aufbewahrung in Tagen (`finished`, `stuck`, `runs`, `tags_notes`; `tags_notes` 0 = keine Frist, SET-WC-34), seit Plugin 0.3.0 (Vertrag 0.2.0) bis zur Obergrenze (180 Tage) verlängerbar |
| `workflow_captain_test_mode` | Filter | 0.3.0 (0.2.0) | Testmodus der Website (0 aus, 1 Nachrichten umleiten, 2 nichts ausführen); Add-ons mit eigenen Wirkungen beachten ihn; mit eigener Zustellung (Webhooks, n8n, Ausgangswarteschlange) MÜSSEN sie `TestMode::mode()` (`off`/`redirect`/`dry`) vor jedem Versand prüfen (seit Vertrag 0.5.0, Spezifikation R-4.18a, Abschnitt 5a) |
| `workflow_captain_unsubscribed_v1` | Action | 0.3.0 (0.3.0) | Ein Benutzer hat sich über den signierten Link von Werbenachrichten dieser Website abgemeldet (`int $user_id, array $context` mit `site_id` und `at`); ein Plugin mit der Einwilligung (Shop, Tickets, Newsletter) kann sie bei sich widerrufen. Keine Adresse (seit Vertrag 0.3.0, F-13, S11) |
| `workflow_captain_has_consent_v1` | Filter | 0.3.0 (0.2.0) | Einwilligung eines Benutzers in Werbenachrichten (`bool $consent = false, int $user_id, array $context` mit `workflow_id` und `event`); nur ein striktes `true` zählt. Workflow Captain speichert keine Einwilligung (SET-WC-03, E-S2, S11) |
| `workflow_captain_retention_max_days` | Filter | 0.3.0 (0.2.0) | Obergrenze der Aufbewahrung (180 im kostenlosen Kern; ein Add-on darf sie anheben) |
| `workflow_captain_setting_<feld>` | Filter | 0.3.0 (0.2.0) | Wert einer Einstellung des Registers (`docs/OPTIONS.md`); gewinnt beim Lesen, wird gegen Typ und Bereich geprüft; der gespeicherte Wert bleibt unverändert (Speichern verwirft nichts). Ausgenommen: `delete_data_on_uninstall` |
| `workflow_captain_setting_source_v1` | Filter | 0.3.0 (0.3.0) | Wer eine per Filter gesetzte Einstellung festlegt (`string $source = '', string $key`), z. B. „dem Netzwerk-Administrator“; die Einstellungsseite nennt dann diese Quelle statt des Filternamens (seit Vertrag 0.3.0, SET-WC-20) |
| `workflow_captain_setting_locked_v1` | Filter | 0.3.0 (0.3.0) | Sperrt eine Einstellung für die Website (`bool $locked = false, string $key`; nur striktes `true`): Die Seite zeigt das Feld schreibgeschützt, und jedes Speichern (Formular, Import, Zurücksetzen, Rückgängig, WP-CLI) behält den gespeicherten Wert; der wirksame Wert kommt weiter aus `workflow_captain_setting_<feld>`. Nie sperrbar: `delete_data_on_uninstall`, `test_mode`, `recipients`, `sender_email`, `reply_to`, `notify_admin_roles` (seit Vertrag 0.3.0, SET-WC-20) |
| `workflow_captain_action_unavailable_text_v1` | Filter | 0.3.0 (0.5.0) | Text, wenn eine Aktion nicht verfügbar ist (Anbieter fehlt oder ist nicht aktiv), im Editor, im Hinweis der letzten Prüfung und in der Laufansicht (`string $text, string $action_type, array $context`). `$text` ist der Text des Kerns für diese Stelle („Action not available: the provider is missing or not active.“ im Editor und im Hinweis, „The action is no longer available (add-on or connector inactive).“ in der Laufansicht); `$context` hat immer `where` (`editor`, `notice` oder `run`), `workflow_id` (int, 0 wenn unbekannt) und `node_id` (string, leer wenn unbekannt), in der Laufansicht zusätzlich `run_id`; `$action_type` kann leer sein. Nur eine nicht leere Zeichenkette wird verwendet; der Kern gibt sie als Text aus (escaped, kein HTML). Ohne Filter bleibt der Text unverändert (seit Vertrag 0.5.0) |
| `workflow_captain_settings_fields_v1` | Filter | 0.3.0 (0.2.0) | Felder eines Add-ons in einem Reiter der Einstellungen (Abschnitt 5d); der Kern zeichnet sie, speichert sie aber nicht |

## 5a. Bausteine für Webhooks und n8n (für Add-ons)

- `WorkflowCaptain\Security\SafeHttp`: ausgehende Anfragen mit den Profilen `webhook` (nur öffentliches HTTPS) und `n8n` (privat und HTTP nur mit Ausnahme je Verbindung), IP-Festnageln, geprüfte Weiterleitungen, Zeit- und Größenlimit, Fehlercodes ohne URL oder Token. Eine Weiterleitung auf einen anderen Ursprung (Schema, Host oder Port) lässt nur harmlose Kopfzeilen durch (`Accept`, `Accept-Language`, `Content-Type`, `Content-Length`, `Content-Encoding`, `User-Agent`; `SafeHttp::CROSS_ORIGIN_HEADERS`), alle anderen fallen weg, weil Signaturen und Schlüssel unter vielen Namen kommen (seit der Nachprüfung 30.11.2026; vorher eine Liste verdächtiger Namen); eine schemarelative Adresse (`//host/pfad`) gilt als anderer Host mit dem Schema der Ausgangsadresse; 301, 302 und 303 nach POST (oder einer anderen Methode außer GET/HEAD) gehen als GET ohne Body weiter, 307 und 308 behalten Methode und Body. Das Festnageln braucht cURL: Ohne cURL (nur fsockopen) lehnt der Standard-Transport mit `transport:no_curl` ab, statt den Namen neu auflösen zu lassen (DNS-Rebinding). `redirect:cross_origin`, `transport:no_curl` und `transport:no_pin` (`SafeHttp::PERMANENT_ERRORS`, Abfrage `SafeHttp::permanent( $error )`, auch mit Präfix des Aufrufers, seit Vertrag 0.4.2) sind dauerhafte Fehler der Umgebung bzw. des Aufrufs (kein cURL mit `CURLOPT_RESOLVE`, ein anderes Plugin beantwortet die Anfrage über `pre_http_request`, keine geprüften IPs übergeben): Eine Wiederholung ändert nichts, Aufrufer SOLLEN sie nicht wiederholen.
- `WorkflowCaptain\Security\InboundGuard`: Prüfung eingehender Anfragen in fester Reihenfolge (Größe, Verbindung, Zeitfenster, HMAC-SHA256 über `timestamp.nonce.body`, Replay, Rate-Limit, Trigger-Allowlist); jede Ablehnung ist ein fester Code mit HTTP-Status. Das Rate-Limit je Verbindung zählt nur neue, korrekt signierte Anfragen (seit der Nachprüfung 30.11.2026 nach dem Replay-Schutz: die Wiederholung einer abgefangenen Anfrage verbraucht das Kontingent nicht; ein Sender, der nach `rate_limited` wiederholt, braucht eine neue Nonce); Fehlversuche (Zeitfenster, Nonce-Format, Signatur) zählen getrennt je Verbindung und, wenn die Route die Client-Adresse als `ip` übergibt, je IP, und werden über der Grenze mit `too_many_failures` (429) beantwortet. So kann niemand ohne Geheimnis das Kontingent eines Senders aufbrauchen. Die WordPress-Speicher `wp_remember()` (Replay, atomar: `wp_cache_add()` mit persistentem Objekt-Cache, sonst ein INSERT auf den eindeutigen `option_name`) und `wp_count()` legen Transients `workflow_captain_in_*` und `workflow_captain_rl_*` an.
- `WorkflowCaptain\Security\Vault`: Geheimnisse verschlüsselt speichern, rotieren, redigieren.
- `WorkflowCaptain\Engine\InboundTriggers::request_id( string $connection, int $timestamp, string $nonce ): ?string` (seit Vertrag 0.5.0): Kennung eines geprüften eingehenden Aufrufs für `Consumer::capture_inbound( $trigger, $data, $request_id )`, gebildet aus dem Schlüssel der Verbindung, der Zeit des Aufrufs (Unix-Sekunden, z. B. der geprüfte Zeitstempel) und der Nonce: `in-` und 40 Hex-Zeichen von SHA-256 über `verbindung|zeit|nonce`. Derselbe Aufruf ergibt dieselbe Kennung (der Kern meldet dann `duplicate`), zwei Verbindungen teilen nie eine. `null`, wenn Verbindung oder Nonce leer sind oder die Zeit nicht positiv ist. Freiwillig: Eine eigene Kennung des Add-ons (8 bis 64 Zeichen `[A-Za-z0-9_-]`, z. B. aus `capture_id()` von Workflow Captain Pro) bleibt gültig; `InboundTriggers::event()` ist unverändert.
- **Testmodus (seit Vertrag 0.5.0, Spezifikation R-4.18a):** Ein Add-on mit eigener Zustellung (Webhooks, n8n, Ausgangswarteschlange) MUSS vor jedem Versand `WorkflowCaptain\TestMode::mode()` beachten: `TestMode::OFF` (0, `off`) sendet normal; `TestMode::REDIRECT` (1, `redirect`) sendet nicht an das echte Ziel (das Add-on leitet an ein Testziel um oder hält den Versand an); `TestMode::DRY` (2, `dry`) sendet nichts und protokolliert nur. Der Wert kommt aus der Konstante `WORKFLOW_CAPTAIN_TEST_MODE`, der Einstellung und dem Filter `workflow_captain_test_mode`; innerhalb eines Schritts gilt der Modus seines Laufs, für einen gespeicherten Lauf `TestMode::of_run( $context )`. Wer erst später aus der Warteschlange sendet, prüft den Modus beim Senden erneut.

Der Kern selbst registriert keine REST-Route und macht keinen ausgehenden Aufruf; die Routen und Verbindungen liegen in Workflow Captain Pro.

## 5b. Läufe von einer anderen Website des Netzwerks (für Add-ons, Spezifikation Abschnitt 17)

Der Kern speichert keine netzwerkweiten Workflows; er bietet nur den Einstieg, über den ein Add-on einen Lauf in die Warteschlange der Ziel-Website legt. Netzwerk-Workflows, Freigaben und Elternläufe liegen im Add-on (Workflow Captain Pro).

- `Engine\ForeignRuns::enqueue( $store, $graph, $envelope, $network, $key, $origin, $name, $now )` legt auf der **aktuellen** Website einen Lauf mit seinem ersten Schritt an, einmal je `$key` (64 Hex-Zeichen, aus Netzwerklauf und Ziel-Website). Das Add-on wechselt dafür mit `switch_to_blog()` in `try`/`finally` auf die Ziel-Website; ausgeführt wird der Schritt später vom Worker der Ziel-Website mit deren Plugins, Aktionen und Rechten (R-17.4).
- `$network` ist die Hülle neben dem Umschlag (R-17.5): genau `network_id`, `source_blog_id`, `workflow_id`, `version`, `run_id`, jeweils positive Ganzzahlen. Sie steht in der Spalte `network` des Laufs, nicht im Umschlag. `actor_user_id` und `caused_by_workflow_id` entfernt der Kern aus dem Umschlag (R-17.3).
- Alle Läufe einer Herkunft (`$origin`, z. B. `network:12`) gehören zu einem Anker-Workflow der Ziel-Website mit dem Status `network`: nie gelistet, nie bearbeitbar, nie veröffentlicht, von keinem lokalen Ereignis gestartet. Ereignisse, die ein Schritt auslöst, tragen Korrelation und Kettentiefe des Quellereignisses weiter; die Kette zählt über Websites hinweg (R-17.7).
- Vor jedem Aktionsschritt eines solchen Laufs gilt: Die Aktion implementiert `Engine\NetworkSafe` (sonst Pause `action_not_network_safe`), das Gate des Add-ons stimmt zu, und `NetworkSafe::network_check()` stimmt zu (`notify.user` z. B. nur für Mitglieder der Ziel-Website, `user_not_member`). Die fünf Aktionen des Kerns sind netzwerkfähig (`network_safe` in `docs/catalog/actions-v1.json`). Ohne Resolver pausiert der Schritt (`foreign_unavailable`).
- Der Beobachter hört jeden Zustand des Laufs (`running`, `succeeded`, `paused` mit Grund, …). `ForeignRuns::find()`, `resume()` und `cancel()` lesen, setzen fort oder brechen ab, ebenfalls auf der aktuellen Website.

```php
add_action( 'workflow_captain_foreign_runs_v1', function ( \WorkflowCaptain\Engine\ForeignRuns $foreign ) {
	$foreign->set_resolver( fn( array $network, array $run ) => my_definition_for_this_site( $network ) ); // graph, version, authorized_by_user_id
	$foreign->set_gate( fn( array $network, array $run, array $node ) => my_consent_ok( $network, $node ) ? null : 'paused_site_consent' );
	$foreign->set_observer( fn( array $run, string $state, ?string $reason ) => my_child_step_update( $run, $state, $reason ) );
} );
```

## 5c. Status für die Admin-Seiten der Kerne

`workflow_captain_status_for( 'pass-captain' )` liefert einem Kern-Plugin für seine eigene Admin-Seite: Adapter angemeldet/abgelehnt/fehlt mit Grund, Vertragsversion, Zahl aktiver Workflows für seine Ereignisse, Ereignisse je Zustand, die letzte Korrelations-ID und Links zu Workflows, Läufen, Ereignissen und Providern. Nur Zahlen und Links, keine Ereignisdaten. Vor dem Start von Workflow Captain gibt die Funktion `null` zurück.

## 5d. Felder eines Add-ons in den Einstellungen (SET-WC-02)

Ein Add-on hängt eigene Felder an einen Reiter der Einstellungen (`general`, `execution`, `messages`, `notify`, `privacy`). Der Filter `workflow_captain_settings_fields_v1` bekommt eine leere Liste und den Reiter und gibt eine Liste von Feldern zurück. Der Kern zeichnet sie im Abschnitt „Einstellungen von Add-ons“ unter den eigenen Feldern, ein Formular je Einstellungsgruppe, das an `options.php` geht. **Gespeichert wird nichts vom Kern:** Das Add-on meldet seine Option mit `register_setting( $group, $option, … )` an und prüft die Werte selbst. Optionen und Gruppen des Kerns werden abgelehnt. Meldungen beim Speichern (z. B. ein abgelehnter Wert) gibt das Add-on mit `add_settings_error( $option, … )` unter dem Namen seiner Option aus; der Kern zeigt sie oben im Reiter mit seinen eigenen Meldungen (seit dem E2E-Lauf vom 7.12.2026, vorher blieb die Seite nach einer Ablehnung ohne Rückmeldung).

| Schlüssel | Pflicht | Inhalt |
|---|---|---|
| `key` | ja | `[a-z0-9_]`, Name im Array der Option |
| `label` | ja | Beschriftung (übersetzt) |
| `help` | nein | Hilfetext unter dem Feld |
| `option` | ja | eigene Option des Add-ons, das Feld heißt `option[key]` |
| `group` | nein | Einstellungsgruppe für `settings_fields()`, Standard: die Option |
| `render` | nein | `callable( $field, $value, $name, $id )`, gibt das Bedienelement aus |
| `type` | ohne `render` | `text`, `number`, `checkbox` oder `textarea` (Standard `text`) |

```php
add_filter( 'workflow_captain_settings_fields_v1', function ( array $fields, string $tab ) {
	if ( 'messages' === $tab ) {
		$fields[] = array( 'key' => 'brand_color', 'label' => __( 'Brand color', 'my-addon' ), 'option' => 'my_addon_settings', 'type' => 'text' );
	}
	return $fields;
}, 10, 2 );
```

Am Ende eines Reiters steht danach eine graue Hinweiszeile, wenn die statische Liste des Kerns für den Reiter Text enthält (`Admin\SettingsExtras::hint_lines()`) und der Schalter `show_pro_hints` an ist. Die Zeilen sind nur Text, ohne Feld und ohne Rechteprüfung; ein Add-on kann sie nicht ergänzen. Bis eine Funktion verkauft wird, ist die Liste leer (S5).

## 5e. Hilfen für Add-ons: `WorkflowCaptain\Api` (seit Vertrag 0.5.0)

Kleine öffentliche Helfer, damit ein Add-on (Ausgangswarteschlange, Hinweise, Audit) weder die Tabellen des Kerns liest noch seine Seitennamen kennt. Beide arbeiten auf der aktuellen Website; für eine andere Website des Netzwerks vorher `switch_to_blog()`. Keine Lizenz- oder Rechteprüfung.

- `WorkflowCaptain\Api::workflow_name( int $id ): ?string`: Name des Workflows, in jedem Zustand (Entwurf, aktiv, pausiert, archiviert); `null`, wenn es keinen Workflow mit dieser Kennung gibt (oder `$id` kleiner als 1). Der Name ist Text, wie ihn der Benutzer eingegeben hat: bei der Ausgabe escapen.
- `WorkflowCaptain\Api::run_url( int $run_id ): string`: Adresse der Laufansicht im Admin (`admin.php?page=workflow-captain-runs&run=<id>`, Seite `Admin\WorkflowsPage::SLUG_RUNS`); für eine Kennung kleiner als 1 die Liste der Läufe. Nicht escaped (`esc_url()` bei der Ausgabe); prüft weder, ob der Lauf existiert, noch das Recht `view_workflow_logs`.

```php
if ( class_exists( '\\WorkflowCaptain\\Api' ) ) {
	$name = \WorkflowCaptain\Api::workflow_name( $workflow_id ) ?? __( 'deleted workflow', 'my-addon' );
	printf( '<a href="%s">%s</a>', esc_url( \WorkflowCaptain\Api::run_url( $run_id ) ), esc_html( $name ) );
}
```

## 6. Datenfluss und Datenschutz

| Ort | Was liegt dort | Personenbezug | Frist |
|---|---|---|---|
| Ereignisspeicher | Umschlag | `actor_user_id`, `subject` vom Typ `user`, Datenfelder `…user_id` (z. B. `customer_user_id`, `author_user_id`); `actor_user_id` und `data` werden geleert, sobald das Ereignis verarbeitet ist und kein Lauf darauf wartet, ebenso bei `unknown_type`, `discarded` und `loop_blocked`; wartet ein Lauf oder steht es auf `dead_letter`/`paused`, bleiben sie bis zur Löschung | erledigt 30 Tage, `dead_letter`/`paused` 90 Tage (Vorgaben, einstellbar 1–180 Tage: `retention_finished`, `retention_stuck`; entschieden am 23.11.2026, E-S7 = F-04) |
| Lauf | Kopie des Umschlags | wie im Ereignisspeicher; die Kopie bleibt so lange wie der Lauf | erledigte Läufe 30 Tage (Vorgabe, einstellbar 1–180 Tage: `retention_runs`); offene bleiben |
| Schritt | Zustand, redigiertes Ergebnis | keiner | mit dem Lauf |
| Markierungen, Notizen | Text des Betreibers am Objekt | keiner, solange der Betreiber keinen hineinschreibt; am Benutzer (`subject` vom Typ `user`) werden sie exportiert und gelöscht | bis zur Löschung (Vorgabe `retention_tags_notes` = 0) oder einstellbar 1–180 Tage |
| Tageszähler (Tabelle `sends`) | Benutzer-ID, Tag und Zahl der Nachrichten für die Tagesgrenze je Empfänger (SET-WC-08) | Benutzer-ID; wird bei der Löschung und bei `deleted_user` entfernt | 2 Tage |
| Mail | Adresse wird zur Ausführung aufgelöst | Adresse wird nicht gespeichert | – |

Export und Löschung persönlicher Daten über die Werkzeuge von WordPress erfassen Ereignisse und Läufe, in denen der Benutzer als `actor_user_id`, als `subject` vom Typ `user` oder in einem Datenfeld steht, dessen Name auf `user_id` endet (`Privacy\UserRef`); der Export eines Laufs nennt auch die Daten seiner Kopie. Beim Löschen (Werkzeug oder Hook `deleted_user`) wird nur `actor_user_id` entfernt, wenn der Benutzer nur Auslöser ist; ist er Objekt oder steht er in den Daten, werden `actor_user_id` und `data` geleert, das Objekt (`subject`) bleibt. Bei `affiliate.affiliate.erased` werden die Einträge ebenso anonymisiert (R-12.5). Ein Add-on, das eine Benutzer-ID in `data` schreibt, nennt das Feld daher `…_user_id`. Ob die Vorgaben der Fristen passen, steht unter dem Vorbehalt der Rechtsprüfung; der Rahmen (1–180 Tage) ist entschieden.

## 7. Betrieb

- `wp workflow-captain status|process|requeue|reconcile|migrate|diagnostics|verify|secrets|pause|export|import|settings` (`pause <on|off>`: Notpause; `export <id>`/`import <datei>`: Workflow als JSON, Import immer als Entwurf; `settings list|get|set|export|import|reset|undo` und `settings profile <DE|AT|CH|EU|OTHER>`: Einstellungen, [`OPTIONS.md`](OPTIONS.md)). Nur lesend sind `status`, `diagnostics`, `verify`, `export`, `reconcile` ohne `--requeue`, `secrets --dry-run`, `settings list|get|export`, `settings import --dry-run` und `settings profile` ohne `--apply`.
- Auf schwach besuchten Websites einen System-Cron einrichten, der `wp workflow-captain process` jede Minute aufruft.
- Schema und Daten werden versioniert aktualisiert (`src/Migrator.php`): eine Aktualisierung je Website zur Zeit (Sperre `workflow_captain_upgrade_lock`), eine abgebrochene wird nach 10 Minuten übernommen und ab dem letzten fertigen Schritt wiederholt; Datenschritte stehen in `Install::migrations()` und müssen wiederholbar sein und dürfen keine Historie löschen. Solange das Schema nicht aktuell ist, wartet der Worker.
- Eingriffe (Wiedereinreihen, Abbrechen, Fortsetzen, Veröffentlichen, Pausieren, Archivieren) stehen im Protokoll (`WorkflowCaptain\Audit`, Einstellungen → Status); Add-ons schreiben mit `Audit::record()` und beschriften mit `workflow_captain_audit_labels_v1`.

### Support-Diagnose

Der Diagnose-Export (Seite „Ereignisse“ → „Diagnose herunterladen“ oder `wp workflow-captain diagnostics`) ist eine JSON-Datei ohne personenbezogene Daten und ohne Geheimnisse. Sie enthält:

| Teil | Inhalt |
|---|---|
| `environment` | Versionen von Plugin, Schema (gespeichert/erwartet, Zustand, Aktualisierungssperre), Adapter-Schnittstelle, WordPress, PHP, Datenbankserver (`database`, z. B. `9.7.1` oder `12.3.2-MariaDB`); Multisite; WP-Cron abgeschaltet; nächster Worker-Lauf; Planung (Action Scheduler oder WP-Cron); eigener Schlüssel gesetzt (ja/nein); Notfallpause; Zahl und Codes abgelehnter Umschläge |
| `adapters` | angemeldete Produkte und abgelehnte Adapter mit Grund |
| `events`, `runs`, `workflows` | Anzahl je Zustand; Workflows gesamt, aktiv, pausiert |
| `action_required_reasons` | Gründe der Läufe „Aktion erforderlich“ mit Anzahl (feste Codes) |
| `stuck` | Schritte mit seit über einem Tag abgelaufener Sperrfrist, Läufe ohne offenen Schritt |
| `consistency` | Zahl fehlender Verweise nach einer Wiederherstellung (Läufe ohne Version, Schritte ohne Lauf, aktive Workflows ohne Version); die Nummern nennt `wp workflow-captain verify` |

Nie enthalten: Umschläge, Felder von Ereignissen, Benutzer-IDs, E-Mail-Adressen, Namen, Codes, Geheimnisse, URLs von Verbindungen. Der Website-Zustand von WordPress zeigt dieselben Prüfungen (Worker, Schema, Entscheidungen, Schlüssel, Notfallpause, Version des Datenbankservers – nur Empfehlung).
