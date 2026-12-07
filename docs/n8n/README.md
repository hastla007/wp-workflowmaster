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

## n8n Cloud prüfen (ca. 30 Min.)

Stand 07.12.2026, WF-N8N-12. Offen ist nur noch n8n Cloud; selbst gehostet ist alles geprüft (`bin/e2e/n8n.sh`, [`MATRIX.md`](MATRIX.md)). Das Prüfskript [`bin/e2e/n8n-remote-check.sh`](../../bin/e2e/n8n-remote-check.sh) schickt dieselben Anfragen wie Workflow Captain Pro an eine beliebige n8n-Adresse und prüft die Antworten; es installiert nichts und baut keine Testseite. Geheimnisse kommen nur aus Umgebungsvariablen, nie als Argument; die Ergebnisdatei zeigt `***` statt der Werte.

**Lokal geprüft am 07.12.2026** gegen ein echtes, selbst gehostetes **n8n 1.123.92** (npm, nur `127.0.0.1:5678`, mit `N8N_LOCAL=1`): 20 von 20 Prüfungen bestanden, alle Hilfs-Workflows aktiv, WordPress-Seite über das echte `SafeHttp` (WordPress 7.1.4, PHP 8.5, Workflow Captain dieses Branches). Die eingehende Seite war dabei **nicht** Workflow Captain Pro, sondern das Modell [`bin/e2e/n8n/mock_site.py`](../../bin/e2e/n8n/mock_site.py) der dokumentierten Antworten (202/401/403/409); Pro selbst ist eingehend mit `bin/e2e/n8n.sh` geprüft. Im Cloud-Modus (ohne `N8N_LOCAL`) lehnt das Skript `http://127.0.0.1` ab (r1–r3 FAIL), wie es soll. Gegen n8n Cloud ist es **nicht** gelaufen: kein Konto, und der Proxy dieser Umgebung lässt fremde Hosts nicht durch.

### Was bei Cloud anders ist

| Punkt | Selbst gehostet (geprüft) | n8n Cloud |
|---|---|---|
| Adresse | `http://127.0.0.1:5678` mit Ausnahme der Verbindung (Host, Port, CIDR, HTTP) | `https://<name>.app.n8n.cloud`: öffentliches HTTPS, **keine** Ausnahme für private Ziele nötig oder erlaubt; `SafeHttp` prüft wie im Profil `webhook` (r1–r3, w1) |
| Ausgehend (Website → n8n) | Webhook-Knoten mit Header Auth | gleich; zusätzlich läuft die Antwort über die Infrastruktur von n8n Cloud – Statuscodes müssen unverändert ankommen (o8) |
| Eingehend (n8n → Website) | n8n und Website auf demselben Rechner | n8n Cloud erreicht nur eine **öffentliche HTTPS-Adresse** der Website: Staging-Website mit Zertifikat oder ein Tunnel zur lokalen Testseite (unten) |
| Zeitlimit | Antwort in Millisekunden | `SafeHttp::TIMEOUT` ist 10 s; die Vorlagen antworten sofort („Respond immediately“). o5 misst die Laufzeit, Warnung ab 5 s |
| IP-Allowlist | – | Hat die Website eine Firewall/WAF mit IP-Allowlist, die ausgehenden Adressen von n8n Cloud freigeben (n8n veröffentlicht sie in seiner Dokumentation; die Liste kann sich ändern). Umgekehrt kann der Webhook-Knoten eingehende Aufrufe auf die Server-IP der Website beschränken (Option „IP(s) Whitelist“, optional) |
| Datenregion | eigener Server | Region des Kontos im n8n-Admin-Panel bzw. in den Vertragsunterlagen von n8n ablesen und unten eintragen. Ob ein Vertrag zur Auftragsverarbeitung mit n8n nötig ist, ist Sache der Rechtsprüfung ([`../RECHTSPRUEFUNG.md`](../RECHTSPRUEFUNG.md)), nicht dieses Tests |
| Ausführungen | `EXECUTIONS_DATA_SAVE_ON_SUCCESS` selbst gesetzt | Aufbewahrung nach Tarif von n8n Cloud; der Header-Auth-Wert steht in jeder gespeicherten Ausführung (a3, Abschnitt „Header-Wert in den n8n-Ausführungen“) |
| API | immer da | Öffentliche API (Einstellungen → n8n API) je nach Tarif; ohne API-Schlüssel entfallen a1–a3, die Doppelten dann in der Ausführungsliste von Hand prüfen |

### Öffentliche Adresse der Website für den eingehenden Test

- **Staging-Website** mit gültigem Zertifikat, Workflow Captain und Pro aktiv, lizenziert: am einfachsten und am nächsten am Echtbetrieb.
- **Tunnel zur lokalen Testseite** (z. B. die Seite aus `bin/e2e/n8n.sh setup` auf `127.0.0.1:8087`): `cloudflared tunnel --url http://127.0.0.1:8087` (Quick Tunnel, Adresse `https://<zufall>.trycloudflare.com`) oder `ngrok http 8087`. Für die Dauer des Tests `WP_HOME`/`WP_SITEURL` der Testseite auf die Tunneladresse setzen, damit Links und Weiterleitungen von WordPress auf die öffentliche Adresse zeigen. Der Tunnel macht die Testseite öffentlich: nur eine Wegwerf-Testseite nehmen, Tunnel danach beenden, Geheimnisse der Testverbindungen neu erzeugen.

### Ablauf

1. **Konto und Region (5 Min.):** n8n-Cloud-Testkonto anlegen, n8n-Version (Hilfe → Über n8n) und Region notieren.
2. **Vorlagen (5 Min.):** `docs/n8n/woocommerce-bezahlt.json` importieren, im Webhook-Knoten ein Header-Auth-Credential anlegen (Name `X-WFC-Token`, Wert selbst erzeugen, z. B. `openssl rand -hex 24`), Workflow aktivieren. Für die vollständige Prüfung zusätzlich `bin/e2e/n8n/e2e-antworten.json` und `bin/e2e/n8n/e2e-eingehend.json` importieren und aktivieren (beide ohne Credential; nach dem Test wieder löschen, `e2e-eingehend` nimmt das Eingangsgeheimnis im Body an). Optional: API-Schlüssel anlegen.
3. **Website (5–10 Min.):** öffentliche Adresse wie oben; in Workflow Captain Pro eine eingehende n8n-Verbindung anlegen (Auslöser z. B. `crm_lead: lead_id:integer, source`), Eingangsgeheimnis notieren, aktivieren.
4. **Prüfung (5 Min.):**

   ```bash
   export N8N_URL=https://<name>.app.n8n.cloud N8N_REGION="<Region aus Schritt 1>"
   read -rs N8N_HEADER_VALUE; export N8N_HEADER_VALUE        # Wert des Header-Auth-Credentials
   read -rs N8N_API_KEY; export N8N_API_KEY                  # optional
   export N8N_STATUS_HELPER=1 N8N_INBOUND_HELPER=1           # nur wenn die Hilfs-Workflows aktiv sind
   export SITE_URL=https://<staging-oder-tunnel> WFC_INBOUND_KEY=<schlüssel-der-verbindung>
   read -rs WFC_INBOUND_SECRET; export WFC_INBOUND_SECRET
   export WP_PATH=/pfad/zur/website                          # optional, auf dem Server der Website: sendet über das echte SafeHttp
   bin/e2e/n8n-remote-check.sh
   ```

   Erwartet: alle Prüfungen PASS (r1–r3, o1–o9, a1–a2, i1–i9, w1–w3), keine FAIL. SKIP heißt: Variable nicht gesetzt.
5. **Mit Pro über die Oberfläche (5 Min.):** in Workflow Captain Pro eine ausgehende n8n-Verbindung mit der Cloud-Produktions-URL anlegen (ohne Ausnahme für private Ziele), Verbindungstest `ok:200`, aktivieren, eine Testbestellung bezahlen und in n8n die Ausführung ansehen: nur die gewählten Felder, keine E-Mail, kein Name.
6. **Eintragen und aufräumen:** n8n-Version, Region und Ergebnis in [`MATRIX.md`](MATRIX.md) (Abschnitt 1, Zeile n8n Cloud) und in `docs/E2E-RESULTS.md`; Hilfs-Workflows, Credentials und API-Schlüssel in n8n löschen, Tunnel beenden, Geheimnisse der Testverbindungen in Workflow Captain neu erzeugen. Dann WF-N8N-12 in `TODO.md` abhaken.
