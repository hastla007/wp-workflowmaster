# Entscheidungsvorlage: Abnahme der Suite-Spezifikation (WF-SPEC-01)

> **Entschieden am 30.11.2026: Empfehlungen übernehmen (alle Blöcke a).** Antwort der Inhaberin: „Empfehlungen übernehmen“. Das gilt für F-10, F-06, F-08, F-02, F-03, F-14, F-21, W-3/W-4/W-8, F-11 (Rest), F-16, F-24 und F-19 (Rest). Die Hinweise „Rechtsprüfung“ zu F-02 und F-21 bleiben; Abschnitte 5 und 12 der Spezifikation stehen weiter unter dem Vorbehalt D8. Eingearbeitet in [`SPEC-suite-events.md`](SPEC-suite-events.md) Version **1.0.0** und in [`SPEC-open-questions.md`](SPEC-open-questions.md). Der Rest dieser Vorlage bleibt als Nachweis stehen.

Stand: 30.11.2026, zu [`SPEC-suite-events.md`](SPEC-suite-events.md) Version **1.0.0-draft.14**. Vorbereitet, nicht entschieden.

Diese Vorlage enthält alles, was die Inhaberin für die Abnahme der Spezifikation (Version 1.0.0) noch beantworten muss. Die Begründungen und die Belege mit Commits stehen in [`SPEC-open-questions.md`](SPEC-open-questions.md). Gelesen wurden die `main`-Stände vom 30.11.2026: Voucher `0c1c12e`, Pass `9ad14e4`, Affiliate `ea9d127`, Form `9127fad`, Review `9216de8`, Course `6571f35`, captain-pro `252e470`, Lizenzserver `f0c8a41`.

**So antworten:** je Block eine Zeile, zum Beispiel „F-02: a“ oder „F-16: b, weil …“. Oder kurz: **„Alle Empfehlungen annehmen.“** Danach trage ich alles ein und setze die Version auf 1.0.0 (Abschnitt „Was nach der Abnahme passiert“).

**Was diese Abnahme nicht entscheidet:** alles mit rechtlichem Gewicht. Abschnitt 5 und 12 der Spezifikation bleiben unter dem Vorbehalt der **Rechtsprüfung** (D8, Mappe [`RECHTSPRUEFUNG.md`](RECHTSPRUEFUNG.md), RP-01 bis RP-11). Stellen mit rechtlichem Gewicht sind unten mit „Rechtsprüfung“ markiert.

## Seit der letzten Vorlage entschieden (nur zur Kenntnis)

| Datum | Frage | Entscheidung |
|---|---|---|
| 23.11.2026 | F-04, F-05a, F-13, F-15, F-23 | wie in der Vorlage vom 23.11.2026 |
| 23.11.2026 | F-19 / E9 | Workflow Captain Pro: 129 / 229 / 399 € netto für 1 / 5 / 25 Websites |
| 23.11.2026 | E-S1 bis E-S8, Sprache (E-S3, S4) | wie empfohlen; Quelltexte englisch, `de_DE` du, `de_DE_formal` Sie (gebaut, SET-WC-06) |
| 24.11.2026 | F-09 | eine gültige Lizenz des Produkt-Add-ons genügt |
| 24.11.2026 | r4b | Affiliate liefert die echte WooCommerce-Erstattungs-ID (Spezifikation draft.14) |
| 24.11.2026 | R-4.30a, `voucher.voucher.expiring` | Bewertungseinladung auch für Gutscheine (draft.11); neues Ereignis (draft.12) |
| 24.11.2026 | WF-SEO-09, „Z. 88“ | Headless entfällt; Verhalten „Plugin fehlt, Lizenz fehlt, Vertrags-MAJOR“ für alle Provider belegt |
| 30.11.2026 | Sprache | `de_AT`, `de_CH` und andere deutsche Locales bekommen Deutsch |

## Offene Fragen, nach Wirkung auf den Verkaufsstart

Bei F-10, F-06, F-08, F-02, F-03, F-14, F-21, F-11 und den Widersprüchen folgen Code und Spezifikation schon der Empfehlung. Ein „a“ ändert dort nichts am Code. Echte Weichen sind nur F-16, F-24 und F-19.

### 1. F-10 · Was kann der kostenlose Kern? (mit W-5, W-7)

- **Frage:** Verarbeitet der kostenlose Workflow Captain Ereignisse der Captain-Produkte, oder nur mit Workflow Captain Pro?
- **Optionen:**
  - a) Kostenloser Kern: WordPress, WooCommerce, Zeitpläne, eingehende Aufrufe. Captain-Produkte und Lizenzereignisse nur mit Pro.
  - b) Auch der kostenlose Kern verarbeitet Captain-Ereignisse; Pro nur für Webhooks, n8n, Netzwerk usw.
- **Empfehlung: a.** So ist es gebaut und so steht es in D6 und D7. Es ist die Grundlage der Produktbeschreibung und des Shops.
- **Wenn a:** Spezifikation 10.1 (Zelle „offen (D3, F-10)“ wird „–“), W-5 und W-7 schließen. Code: nichts.
- **Wenn b:** Alle sechs Adapter wandern aus captain-pro in den Kern; Lizenzprüfung im Kern widerspricht R-2.4. Verkaufsstart verschiebt sich.

### 2. F-06 · Wie prüft Workflow Captain Pro die Lizenz eines anderen Add-ons? (mit W-6)

- **Frage:** Reicht die Ja/Nein-Abfrage des Add-on-Kernels, ob ein anderes Add-on lizenziert ist?
- **Optionen:**
  - a) Ja: Filter `captain_addon_entitled_v1` (Kernel 1.2.0, gebaut); Version und Vertrag des fremden Kerns prüft der Adapter selbst.
  - b) Zusätzlich `Feature::requires()` für mehrere Kerne im Kernel bauen (Teil 1 der alten Empfehlung).
- **Empfehlung: a.** Es ist gebaut, liefert nur ja oder nein und keinen Schlüssel. Teil b bringt keinen Nutzen für den Kunden.
- **Wenn a:** Spezifikation R-10.3 auf den Filter umschreiben. Code: in captain-pro nur veraltete Texte (`docs/WORKFLOW-PRO.md:440-443`, Docblock `ProductLicenses.php`).
- **Wenn b:** Aufgabe im Kernel (captain-pro), danach Umbau aller Adapter. Kein Einfluss auf das Ereignisformat.

### 3. F-08 · Wo liegen die Adapter, wer plant Bewertungseinladungen?

- **Frage:** Bleiben alle Adapter in Workflow Captain Pro, und plant Review Captain Pro die Einladungen?
- **Optionen:**
  - a) Ja, so wie gebaut (sechs Adapter in Workflow Captain Pro; Planer in Review Captain Pro, am Kern-Filter angemeldet, captain-pro `main`).
  - b) Jeder Adapter wandert in das Add-on seines Produkts.
- **Empfehlung: a.** Eine Stelle kennt den Umschlag; das hält die Regeln für verbotene Werte an einem Ort.
- **Wenn a:** Spezifikation R-4.31 „Empfehlung zu F-08“ wird „F-08“. `catalog/actions-v1.json`: Status der Review-Befehle berichtigen („Planer angemeldet“). Code: nichts.
- **Wenn b:** Umbau in captain-pro, jedes Produkt-Add-on braucht den Umschlag.

### 4. F-02 · Welche Kennung tragen Gutschein, Provision, Partner und Lizenz? (mit W-1)

- **Frage:** Darf ein Ereignis die Datensatznummer als Kennung tragen, wo es keine öffentliche Kennung gibt?
- **Optionen:**
  - a) Ja: Datensatznummer mit `id_kind` = `record`; `key_prefix` der Lizenz nie.
  - b) Nein: Voucher, Affiliate und Lizenzserver bauen eine öffentliche Kennung, die Adapter wechseln.
- **Empfehlung: a.** So gebaut. Eine Datensatznummer ist kein Geheimnis; mit ihr allein lässt sich nichts einlösen. Nach 1.0.0 wäre ein Wechsel MAJOR. Datenschutzbewertung der Nummer: **Rechtsprüfung** (D8).
- **Wenn a:** W-1 schließen. Code: nichts.
- **Wenn b:** Änderungen in drei Kernen und im Adapter; Spezifikation 4.3 bis 4.5 und Beispiele neu.

### 5. F-03 · Vertragskonstanten und Abkündigungsfrist (mit W-9)

- **Frage:** Gilt das Muster `<PRÄFIX>_CONTRACT_VERSION`, und bleibt eine abgekündigte Action mindestens zwei MINOR-Versionen **und** sechs Monate?
- **Optionen:**
  - a) Ja zu beidem. Alle acht Plugins haben die Konstante schon auf `main`; Voucher, Review und Course nennen dieselbe Frist schon.
  - b) Muster ja, Frist nur „zwei MINOR-Versionen“ ohne Monate.
  - c) Andere Frist (bitte nennen).
- **Empfehlung: a.** Die Frist ist das Stabilitätsversprechen an Kunden mit eigenen Workflows und n8n-Anbindungen. Drei Produkte halten sie schon.
- **Wenn a:** Spezifikation R-3.7 („Frist in Monaten offen“) wird „mindestens sechs Monate“; R-13.7 nennt `WORKFLOW_CAPTAIN_CONTRACT_VERSION`; Tabelle 3.1 auf die Werte vom 30.11.2026. Pass, Affiliate, Form und Lizenzserver tragen die Frist in ihre Doku ein (je eine Zeile, Anforderung an diese Repositories). Code: nichts.
- **Wenn b oder c:** Dieselben Stellen mit der anderen Frist; Voucher, Review und Course passen ihre Doku an.

### 6. F-14 · Darf ein Ereignis beim Absturz verloren gehen? (mit W-13)

- **Frage:** Wird hingenommen, dass ein Ereignis fehlt, wenn der Prozess zwischen dem Commit des Kerns und dem Speichern abbricht?
- **Optionen:**
  - a) Ja, für Version 1; im Handbuch nennen.
  - b) Nein: jeder Kern bekommt eine Ausgangstabelle für die Suite.
- **Empfehlung: a.** Der Fall ist sehr selten. Eine Ausgangstabelle in jedem Kern widerspricht D5 und D9 und verzögert den Start.
- **Wenn a:** W-13 schließen. Ein Satz in der `readme.txt` (im Betriebshandbuch steht er schon, `RUNBOOK.md:65`). Code: nichts.
- **Wenn b:** Neue Aufgabe in jedem Kern, Spezifikation 7.1 und 7.2 neu (MAJOR-nahe Änderung der Garantie).

### 7. F-21 · Ist ein beantragter Partnercode öffentlich?

- **Frage:** Darf der Partnercode schon beim Antrag oder bei der Ablehnung im Ereignis stehen, oder erst nach der Freigabe?
- **Optionen:**
  - a) Nur nach Freigabe (`affiliate.code_request.approved`).
  - b) Immer.
- **Empfehlung: a.** So gebaut. Ein beantragter Code ist frei gewählt und kann einen Namen enthalten; nach einer Ablehnung ist er wieder frei. Ob er personenbezogen ist: **Rechtsprüfung**.
- **Wenn a:** Spezifikation 4.4 bleibt. Code: nichts.
- **Wenn b:** Katalog 4.4, `AffiliateAdapter` in captain-pro, zwei Beispiele.

### 8. W-3, W-4, W-8 · Widersprüche, die im Stand aufgelöst sind

- **Frage:** Werden diese drei Widersprüche so geschlossen, wie es gebaut ist?
  - W-3: Voucher-Kern hat die vier Einstiegspunkte für die Gutschein-Befehle; „Kern unverändert“ gilt nur für den Transport.
  - W-4: Lizenzserver hat Vertragskonstante und Actions, aber keinen Umschlag.
  - W-8: Die `workflow.*`-Rechte kommen aus Katalogdateien, nicht mehr aus dem Code des Lizenzservers.
- **Optionen:** a) ja · b) nein (bitte je Nummer sagen, was anders sein soll).
- **Empfehlung: a.** Alles ist auf `main` gebaut und getestet.
- **Wenn a:** Spezifikation 10.2 nennt den neuen Ort der Rechte. Code: nichts.

### 9. F-11 (Rest) · Kommt der Workflow-Provider von Voucher zurück?

- **Frage:** Gilt für Voucher dasselbe wie für Affiliate: keine eigenen Workflow-Symbole im Kern, nur Lesefunktionen und Einstiegspunkte?
- **Optionen:** a) ja · b) Voucher bekommt einen eigenen Provider zurück.
- **Empfehlung: a.** So ist `main` heute; ein zweiter Weg neben der Spezifikation wäre ein Widerspruch zu D13.
- **Wenn a:** Spezifikation R-4.5 bekommt den Satz „Voucher und Affiliate bekommen keine eigene Provider-Seite; Quelle sind die Actions, dazu Lesefunktionen und Einstiegspunkte“; R-4.6 verweist auf 8.1. Code: nichts.

### 10. F-16 · Ist Course Captain ein Suite-Produkt?

- **Frage:** Gehört Course Captain mit einem Add-on `course-captain-pro` und dem Präfix `course.` zur Suite?
- **Stand:** Course Captain hat inzwischen Code auf `main` (Vertrag 0.1.0), hat aber noch keine öffentlichen Suite-Ereignisse. Der Lizenzserver führt `course-captain-pro` als „geplant“ ohne Rechte; in captain-pro gibt es das Add-on nicht.
- **Optionen:**
  - a) Ja. Version 1.0.0 reserviert nur den Präfix; der Katalog `course.*` kommt als MINOR-Version, sobald Course Captain öffentliche Actions hat (CC-1 bis CC-4).
  - b) Ja, und die Abnahme wartet, bis der Katalog `course.*` drin ist.
  - c) Nein: Präfix `course.` freigeben, Course Captain bleibt außerhalb der Suite.
- **Empfehlung: a.** Course Captain baut schon nach den Suite-Regeln. Warten (b) hält den Verkaufsstart der übrigen Produkte auf, ohne dass es heute Ereignisse gibt.
- **Wenn a:** Spezifikation 4.6.4 neu (Stand `main`, „Suite-Produkt, Katalog folgt“), F-03-Tabelle. Lizenzserver: Rechte erst mit Einzelfreigabe (S5). Code hier: nichts.
- **Wenn b:** Abnahme ruht bis CC-1 bis CC-4.
- **Wenn c:** Präfix aus Schema und Spezifikation streichen; Antwort an Course Captain.

### 11. F-24 · Darf ein Workflow Lernzugänge anlegen oder entziehen?

- **Frage:** Kommen `course.enroll` und `course.revoke` als Befehle in die Suite?
- **Stand:** Course Captain wünscht das (E-39 „ja“, E-39b, auf `main`), hat aber noch keine Einstiegspunkte gebaut. Die Spezifikation erlaubt heute nur die vier Gutschein- und zwei Review-Befehle.
- **Optionen:**
  - a) Nicht in 1.0.0. Später als MINOR-Version nach dem Muster der Gutschein-Befehle: Einstiegspunkte im Course-Kern (Pflichtfelder, Idempotenz, Tagesgrenzen, ab Werk aus), Aktion in Workflow Captain Pro.
  - b) Wie a, aber die Aktion liegt im Connector von Course Captain Pro (Wunsch E-39b).
  - c) Nie: Lernzugänge ändert nur Course Captain selbst.
- **Empfehlung: a.** Ein Weg für alle Befehle (wie F-08); die Befehle brauchen erst die Ereignisse (F-16). Hängt an F-16 = a.
- **Wenn a:** Spezifikation 8.1 bekommt einen Satz „vorgesehen, nicht in 1.0.0“; Antwort an Course Captain (E-39b ändern). Code: nichts.
- **Wenn b:** Spezifikation 8 bekommt eine Ausnahme vom Grundsatz „Befehle über Workflow Captain Pro“; eigener Abschnitt.
- **Wenn c:** Antwort an Course Captain, E-39 dort zurücknehmen.

### 12. F-19 (Rest) · Preise der übrigen Pro-Add-ons

- **Frage:** Gehören die Preise von Pass, Voucher, Affiliate, Review und Course Captain Pro in die Abnahme der Spezifikation?
- **Optionen:** a) Nein: F-19 für die Spezifikation schließen, Preise je Produkt in dessen TODO führen · b) Ja: Preise jetzt nennen.
- **Empfehlung: a.** Keine Regel der Spezifikation hängt an diesen Preisen. Workflow Captain Pro (E9) und Form Captain Pro sind entschieden.
- **Wenn a:** Spezifikation 10.2: „Preise sind nicht bestätigt“ wird „129 / 229 / 399 € netto (E9, 23.11.2026)“. Code: nichts.

## Ohne Entscheidung nachzuziehen (redaktionell)

Diese Stellen der Spezifikation waren durch frühere Entscheidungen veraltet. **Erledigt in Spezifikation 1.0.0-draft.15 (30.11.2026)**, ohne neue Entscheidung; eine Antwort ist nicht nötig. Dazu kamen der `status` der Review-Befehle in `catalog/actions-v1.json`, R-13.7 (gebauter Name `WORKFLOW_CAPTAIN_CONTRACT_VERSION`, Bestätigung bleibt F-03) und die Verweise auf die aktuelle Fassung in `SDK.md`, `PROVIDERS.md`, `KOMPATIBILITAET.md` und `README.md`. Offene Fragen sind dort nur mit Stand und Verweis auf diese Vorlage versehen:

- 10.2: `workflow.custom_connectors` und `workflow.multisite_network` „nicht reserviert“ (F-01, entschieden 16.11.2026); `workflow.delays` entfällt; `workflow.branding` neu (E-S8).
- R-10.1: „Welches Recht … ist offen (F-09)“ (entschieden 24.11.2026).
- 3.1, 4.6.3, R-13.6: Vertragsstände von Voucher, Pass, Review und Course auf `main` (siehe F-03).
- 4.6.4 und F-24-Text: Course Captain hat inzwischen Code auf `main`.
- Abschnitt 0: gelesene Stände auf den 30.11.2026.

## Nicht Teil dieser Abnahme

Rechtsprüfung (siehe oben), Supportkapazität, Screenreader-Prüfung durch einen Menschen (WF-BUILDER-09, WF-SET-15, SET-WC-37), Abnahme von Oberfläche und Netzwerkmaterial (WF-MS-24), Anlage von Produkt und Tarifen im Shop (WF-INT-13), Freigabe von Workflow Captain Pro und Lizenzclient (WF-INT-18). Sie stehen in [`../TODO.md`](../TODO.md).

## Was nach der Abnahme passiert

- [x] Antworten in [`SPEC-open-questions.md`](SPEC-open-questions.md) mit Datum eintragen; Status-Zeile: keine offenen Fragen. *(30.11.2026)*
- [x] *(30.11.2026)* Spezifikation: Version **1.0.0**, Status „Abgenommen am …“, Zeile in Abschnitt 16; die Änderungen aus den Blöcken oben und aus „redaktionell“ einarbeiten.
- [x] *(30.11.2026)* `spec_version` in `catalog/suite-events-v1.json` und `catalog/actions-v1.json` auf `1.0.0`. Der Umschlag trägt weiter `1.0` (`Envelope\Builder::SPEC_VERSION`), das Schema bleibt `-v1`: kein Code ändert sich.
- [x] *(30.11.2026)* **R-13.2** ersetzen: Ab 1.0.0 ist die Spezifikation stabil. Jede Änderung braucht eine neue Version nach R-13.1 und eine Zeile in Abschnitt 16. Ein Ereignis des Katalogs wird nur nach Abkündigung (R-3.7) und mit neuer MAJOR-Version entfernt oder umgedeutet. Was eine Änderung nach 1.0.0 bedeutet, steht in R-13.1 (MAJOR / MINOR / PATCH).
- [x] *(30.11.2026)* **SDK.md:** Zeile „Stand“ auf Spezifikation 1.0.0; „nicht stabil (R-13.2)“ wird „stabil nach R-13.1; Abkündigung nach R-3.7“. Die Vertragskonstante des Kerns (`WORKFLOW_CAPTAIN_CONTRACT_VERSION` = `0.2.0`) ist eine eigene Version (Abschnitt 13) und ändert sich mit der Abnahme nicht.
- [x] *(30.11.2026, dazu `README.md`)* `PROVIDERS.md`, `KOMPATIBILITAET.md`, `ANFORDERUNGEN-andere-repos.md`: Verweise „1.0.0-draft.…“ auf 1.0.0.
- [x] *(30.11.2026)* `TODO.md`: WF-SPEC-01 abhaken, Zählung.
- [ ] Antworten an die anderen Repositories: captain-pro (F-06/F-09-Texte), Course Captain (F-16, F-24), Pass/Affiliate/Form/Lizenzserver (Frist aus F-03), Voucher (F-11). *Vorbereitet am 30.11.2026 als ABN-1 bis ABN-5 in [`ANFORDERUNGEN-andere-repos.md`](ANFORDERUNGEN-andere-repos.md); Versand über die Koordinationssitzung.*
- [x] *(30.11.2026)* `php tests/run.php` und `python3 bin/validate-spec-examples.py` grün.
