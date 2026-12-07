# n8n-Vorlagen für Workflow Captain

Stand: 16.11.2026. Aufgabe WF-N8N-10 in [`../../TODO.md`](../../TODO.md). Vertrag: [`../../konzept.md`](../../konzept.md), Abschnitt 17.12, „Vertrag der Version 1“.

**Entwurf.** Der Versand an n8n kommt mit Workflow Captain Pro. Die Vorlagen zeigen, wie ein n8n-Workflow die Ereignisse empfängt, die Workflow Captain nach der Spezifikation sendet (Umschlag aus [`../SPEC-suite-events.md`](../SPEC-suite-events.md), Abschnitt 6). Am 24.11.2026 in n8n 1.123.92 (selbst gehostet) importiert, aktiviert und mit Workflow Captain Pro geprüft (`bin/e2e/n8n.sh`, Ergebnisse in [`MATRIX.md`](MATRIX.md)); dabei korrigiert: feste `webhookId`, eigener Pfad für die WooCommerce-Vorlage, Operation von „Doppelte verwerfen“. In n8n Cloud nicht geprüft (WF-N8N-12).

| Datei | Ereignis | Zweck |
|---|---|---|
| [`voucher-eingeloest.json`](voucher-eingeloest.json) | `voucher.voucher.redeemed` | Einlösung ins Reporting |
| [`voucher-ausgestellt.json`](voucher-ausgestellt.json) | `voucher.voucher.issued_standalone` | Hinweis an den Kundenservice |
| [`pass-eingecheckt.json`](pass-eingecheckt.json) | `pass.ticket.checked_in` | Teilnahme im CRM vermerken |
| [`woocommerce-bezahlt.json`](woocommerce-bezahlt.json) | `woocommerce.order.paid` | Umsatz ins Reporting (kostenloser Kern liefert das Ereignis, Spezifikation 4.7) |

## Aufbau jeder Vorlage

1. **Webhook** mit Header-Authentifizierung und sofortiger Antwort. Zugangsdaten sind nicht enthalten; sie werden in n8n angelegt und im Knoten ausgewählt. Den Header-Wert erzeugt Workflow Captain beim Anlegen der Verbindung und zeigt ihn einmal an.
2. **Doppelte verwerfen** über die Ereignis-`id`. Workflow Captain stellt mindestens einmal zu und wiederholt mit derselben `id`.
3. **Filter auf den Ereignistyp**, falls eine Verbindung mehrere Typen sendet.
4. **Felder auswählen:** nur, was der nächste Schritt braucht.
5. **Ihr nächster Schritt:** Platzhalter für CRM, Helpdesk, Tabelle oder Reporting.

## Anfragen im Einzelnen (Stand Vertrag 0.5.0)

Die Routen, Verbindungen und Geheimnisse liegen in Workflow Captain Pro; der Kern liefert nur die Prüfbausteine (`Security\InboundGuard`, `Security\SafeHttp`, [`../SDK.md`](../SDK.md), Abschnitt 5a). Geprüft im E2E-Lauf `bin/e2e/n8n.sh` (Vorlage `bin/e2e/n8n/e2e-eingehend.json`, Prüfungen in `bin/e2e/n8n-checks.php`).

**Workflow Captain → n8n (Zustellung eines Ereignisses):** `POST` an die Produktions-URL der Verbindung, Body ist der Umschlag (JSON, Spezifikation Abschnitt 6) mit den ausgewählten Feldern in `data`. Kopfzeilen:

| Kopfzeile | Inhalt |
|---|---|
| `Content-Type` | `application/json` |
| der Header-Name der Verbindung (z. B. `X-WFC-Token`) | der Header-Auth-Wert, den Workflow Captain beim Anlegen einmal zeigt |
| `X-Workflow-Captain-Event-Id` | die `id` des Umschlags (gleich bei jeder Wiederholung; danach verwirft n8n Doppelte) |
| `X-Workflow-Captain-Timestamp`, `X-Workflow-Captain-Nonce` | Zeit (Unix-Sekunden) und Einmalwert der Zustellung |
| `X-Workflow-Captain-Signature` | HMAC-SHA256 (hex, Kleinbuchstaben) über `timestamp.nonce.body` mit dem Signaturgeheimnis der Verbindung |

**n8n → Workflow Captain (eingehender Aufruf):** `POST` an `https://<website>/wp-json/workflow-captain-pro/v1/hooks/<schlüssel-der-verbindung>` mit `Content-Type: application/json`. Body:

```json
{"data": {"lead_id": 7, "source": "n8n"}}
```

In `data` zählen nur die Felder, die der Auslöser angemeldet hat, mit passendem Typ; andere Felder und Werte mit `@` verwirft der Kern (Spezifikation R-4.17). Kopfzeilen:

| Kopfzeile | Inhalt |
|---|---|
| `X-Workflow-Captain-Trigger` | Schlüssel des Auslösers, muss in der Liste der Verbindung stehen |
| `X-Workflow-Captain-Timestamp` | Unix-Sekunden, höchstens 300 Sekunden Abweichung |
| `X-Workflow-Captain-Nonce` | 16 bis 64 Zeichen `[A-Za-z0-9_-]`, je Aufruf neu |
| `X-Workflow-Captain-Signature` | HMAC-SHA256 (hex) über `timestamp.nonce.body` (der rohe Body, wie gesendet) mit dem Eingangsgeheimnis der Verbindung |

Antworten: `202` mit `{"status": "accepted", "request_id": <nonce>, "result": "captured"}`, wenn das Ereignis gespeichert wurde; ebenfalls `202` mit `"result": "duplicate"`, wenn es schon gespeichert war (bestätigt von der captain-pro-Sitzung, 7.12.2026). `"result": "duplicate"` heißt: Ein Aufruf mit derselben Kennung ist schon gespeichert; es startet kein zweiter Lauf, und n8n muss nicht erneut senden. Die Kennung bestimmt Workflow Captain Pro (eigene `capture_id()`); seit Vertrag 0.5.0 bietet der Kern zusätzlich `InboundTriggers::request_id( $connection, $timestamp, $nonce )` an (SDK, Abschnitt 5a). Ablehnungen (geprüft): `401` bei falscher Signatur, zu altem Zeitstempel oder unbekannter Verbindung (`unknown_connection`), `409` bei wiederholter Nonce, `403` bei einem Auslöser außerhalb der Liste der Verbindung, `429` über dem Rate-Limit der Verbindung oder nach zu vielen Fehlversuchen (`too_many_failures`). Nach `429` mit einer neuen Nonce wiederholen.

**Geheimnisse als Konstante:** Workflow Captain Pro kann ein Geheimnis einer Verbindung aus einer Konstante in `wp-config.php` lesen (im E2E-Lauf `bin/e2e/suite/run-suite.sh` so gesetzt). Der Name, wie Pro ihn schreibt: `WORKFLOW_CAPTAIN_PRO_HOOK_<KEY>_<FELD>` auf einer einzelnen Website, im Netzwerk je Website `WORKFLOW_CAPTAIN_PRO_HOOK_SITE_<Blog-ID>__<KEY>_<FELD>` (zwei Unterstriche nach der Blog-ID; gilt ab captain-pro PR 65, danach wird im Netzwerk der Name ohne `SITE` nicht mehr gelesen – davor gilt auch im Netzwerk der Name ohne `SITE`). `<KEY>` ist der Schlüssel der Verbindung in Großbuchstaben mit `_` statt `-` (z. B. `suite-n8n` → `SUITE_N8N`), `<FELD>` eines von `HMAC` (Signatur ausgehend), `INBOUND` (Eingangsgeheimnis), `HEADER`, `BASIC` oder `JWT` (Anmeldung beim Ziel; `Connections::SECRET_FIELDS` in Pro); Beispiel aus dem E2E-Lauf: `WORKFLOW_CAPTAIN_PRO_HOOK_SUITE_N8N_INBOUND`. Der Kern liest diese Konstanten nicht; maßgeblich ist die Dokumentation von Workflow Captain Pro.

**Testmodus:** Eine Zustellung an n8n folgt dem Testmodus der Website (`TestMode::mode()`, seit Vertrag 0.5.0 Pflicht für Add-ons mit eigener Zustellung, Spezifikation R-4.18a): `off` sendet, `redirect` sendet nicht an das echte Ziel, `dry` sendet nichts.

## Header-Wert in den n8n-Ausführungen

n8n speichert bei jeder Ausführung die eingehenden Header, also auch den Header-Auth-Wert und die Signatur (geprüft mit n8n 1.123.92). Wer Ausführungen in n8n einsehen kann, sieht damit den Wert. Zugriff auf die Ausführungen in n8n beschränken oder erfolgreiche Ausführungen nicht speichern (Workflow-Einstellung „Save successful production executions“ bzw. `EXECUTIONS_DATA_SAVE_ON_SUCCESS=none`); nach einem Verdacht den Wert in Workflow Captain neu erzeugen und das Credential in n8n nachziehen.

## Test- und Produktions-URL

n8n hat je Webhook eine Test-URL (nur während „Listen for test event“) und eine Produktions-URL (nur bei aktivem n8n-Workflow). In Workflow Captain gehört die **Produktions-URL** in die Verbindung. Die Test-URL ist nur für den Verbindungstest gedacht und wird für aktive Workflows abgelehnt.

## Was nie im Ereignis steht

Kein Gutschein-, Ticket- oder Lizenzcode, keine E-Mail-Adresse, kein Name, kein Freitext (Spezifikation, Abschnitt 5). Braucht ein n8n-Schritt Kontaktdaten, holt er sie mit eigener Rechtsgrundlage aus dem führenden System. Gutscheine ausstellen, sperren oder einlösen bleibt in Voucher Captain; n8n kann das nur über einen freigegebenen Auslöser von Workflow Captain anstoßen, und dort gelten die Grenzen der Spezifikation (Abschnitt 8.3).

## Noch nicht möglich

- **WooCommerce und WordPress:** Die Spezifikation legt den Umschlag nur für Ereignisse der Captain-Produkte fest. Wie Workflow Captain Ereignisse aus WordPress und WooCommerce an n8n sendet, ist nicht festgelegt (offene Frage F-20 in [`../SPEC-open-questions.md`](../SPEC-open-questions.md)). Eine Vorlage folgt danach.
- **Form Captain:** Der Katalog `form.*` kommt in einer späteren MINOR-Version der Spezifikation (4.6).

## Freigabe, Rechte und Lizenz (WF-N8N-11)

- n8n-Verbindungen sind eine Funktion von Workflow Captain Pro (Recht `workflow.webhooks`) und zählen wie jede externe Integration auf das Website-Limit der Lizenz.
- Anlegen, Ändern und Widerrufen einer Verbindung braucht `manage_workflow_integrations`; jede Änderung steht im Audit (Einstellungen → Status).
- Jede Verbindung ist ab Werk aus und sendet nur die ausgewählten Ereignistypen und Felder.
- Läuft die Lizenz ab, sendet Workflow Captain nichts Neues mehr; offene Zustellungen pausieren und werden nicht verworfen. Eingehende Aufrufe von n8n werden mit einem festen Code abgelehnt. Nach der Verlängerung geht es mit derselben Ereignis-`id` weiter, n8n verwirft Doppelte.
- Ereignisse aus WordPress und WooCommerce liefert der kostenlose Kern; den Versand an n8n übernimmt Pro.
