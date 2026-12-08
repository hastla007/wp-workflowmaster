# Shop-Entwurf: Workflow Captain Pro im Shop und in WP License Captain

Stand: 08.12.2026. **Entwurf, nichts davon ist im Live-Shop angelegt.** Aufgaben in [`../TODO.md`](../TODO.md): „Produktkey und drei Jahrespläne im Shop/WP License Captain …“ und WF-INT-13. Dieses Dokument nennt die Daten, die die Inhaberin im Shop eintragen muss, sagt bei jedem Wert, woher er kommt, und markiert, was noch nicht entschieden ist („**Entscheidung offen**“). Steuerfragen sind hier bewusst nicht entschieden (Abschnitt 6).

Quellen: Spezifikation [`SPEC-suite-events.md`](SPEC-suite-events.md), Abschnitt 10.2 und 10.3 (E9, F-19); `TODO.md` (Festlegungen oben, E9 vom 23.11.2026); WP License Captain (`wp-license`): `docs/ENTITLEMENTS.md` („Plans and entitlements“), `docs/CATALOG-CSV.md`, `docs/RENEWALS.md`; captain-pro `docs/TARIFE.md`.

## 1. Was entschieden ist

| Punkt | Wert | Quelle |
|---|---|---|
| Produktkey | `workflow-captain-pro` | TODO.md „Festgelegt“; Spezifikation 10.2 |
| Präfix der Rechte | `workflow.` | TODO.md „Festgelegt“ |
| Tarife (Plan-Keys) | `single`, `business`, `agency` | Spezifikation 10.2 |
| Live-Websites | 1 / 5 / 25 | Spezifikation 10.2; TODO.md „Festgelegt“ |
| Preise | 129 / 229 / 399 EUR pro Jahr, **netto, zzgl. USt.** | E9, bestätigt am 23.11.2026; „netto“ entschieden am 16.11.2026 |
| Laufzeit | ein Jahr (`billing_interval` = `year`); kein Monatstarif, keine Lifetime-Lizenz (wp-license kennt nur `month` und `year`) | Spezifikation 10.2 („pro Jahr“); captain-pro `TARIFE.md` |
| Funktionsumfang | in allen Tarifen gleich; Tarife unterscheiden sich nur nach Websites und Support | Spezifikation 10.2; wp-license `ENTITLEMENTS.md` (Entscheidung 14.11.2026) |
| Support | zum Start in allen Tarifen `standard` (Antwort in 2 Werktagen); `agency` erst bei gesicherter Kapazität auf `priority` (Tarifmerkmal `support.level`, kein Rechteschlüssel) | Inhaberin 08.12.2026; vorher wp-license `ENTITLEMENTS.md` (14.11.2026: `agency` = `priority`), Abstimmung mit captain-pro über die Koordination |
| Laufzeitende | sekundengenau zur Kauf-Uhrzeit | wp-license `TODO.md` A-116 (Entscheidung G4) |
| Verlängerungspreis | der beim Kauf gespeicherte Betrag (Preisgarantie) | wp-license `RENEWALS.md` (INH-01); captain-pro `TARIFE.md` |

## 2. Was einzutragen ist

Ein variables WooCommerce-Produkt mit drei Varianten (so auch das Beispiel in wp-license `docs/CATALOG-CSV.md`). WooCommerce-Subscriptions-Produkte gehen nicht: wp-license verlängert selbst und lehnt sie ab (`subscription_product`).

**Produkt**

| Feld | Wert |
|---|---|
| Name | Workflow Captain Pro (Texte: Entwurf in [`shop/PRODUKTSEITE-ENTWURF.md`](shop/PRODUKTSEITE-ENTWURF.md), Freigabe durch die Inhaberin) |
| Typ | variables Produkt, virtuell (kein Versand) |
| SKU | `WCP` (bestätigt 08.12.2026) |
| Eigenschaft für Varianten | „Tarif“ mit Single, Business, Agency |
| Status | Entwurf, bis Workflow Captain Pro veröffentlicht ist |

**Varianten und Lizenzfelder** (im Produkteditor unter den Lizenzfeldern der Variante oder per Katalog-CSV)

| Variante | SKU | Regulärer Preis | `product_key` | `plan_key` | `billing_interval` | `live_site_limit` | `support_level` |
|---|---|---:|---|---|---|---:|---|
| Single | `WCP-SINGLE` | 129,00 | `workflow-captain-pro` | `single` | `year` | 1 | `standard` |
| Business | `WCP-BUSINESS` | 229,00 | `workflow-captain-pro` | `business` | `year` | 5 | `standard` |
| Agency | `WCP-AGENCY` | 399,00 | `workflow-captain-pro` | `agency` | `year` | 25 | `standard` (zum Start; später `priority`) |

Die Preise sind Nettobeträge. In WooCommerce passt das nur, wenn „Preise inklusive Steuern eingeben“ auf **Nein** steht; die Steuerberechnung selbst ist offen (Abschnitt 6). Das Testskript bricht ab, wenn die Einstellung anders steht.

**Rechte** (`entitlements_json`, in allen drei Tarifen gleich, jeweils `true`): zum Start acht der neun Schlüssel aus Spezifikation 10.2, ohne `workflow.branding` (Inhaberin 08.12.2026). Vor dem Live-Gang bleiben nur die Rechte stehen, deren Funktion im Pro-Release gebaut und geprüft ist.

```text
workflow.suite_integrations  workflow.webhooks          workflow.event_correlation
workflow.advanced_logic      workflow.recipe_templates  workflow.extended_logs
workflow.custom_connectors   workflow.multisite_network
```

`workflow.delays` gibt es nicht (Verzögerungen sind im kostenlosen Kern). `sites.live_limit` und `support.level` setzt wp-license selbst aus den Spalten „Live-Websites“ und „Support“; sie gehören nicht in das JSON.

Hinweise zu den Rechten:

- Der Katalog des Lizenzservers führt Workflow Captain Pro als **geplant** (`status: planned`). Geplante Rechte zeigt wp-license nicht als Häkchen im Produkteditor und nicht in der Preistabelle (`EntitlementCatalog::planned()`); gespeichert und an Lizenzen vergeben werden sie trotzdem (im Test geprüft, Abschnitt 7). Vor dem Verkauf muss die Katalogdatei von Workflow Captain Pro mit dem Status `available` eingespielt sein. **Entschieden 08.12.2026:** freigegeben werden nur die Rechte, deren Funktion im Pro-Release gebaut und geprüft ist (Spezifikation 10.2, S5); die Liste stellt captain-pro zum Release fest.
- Die lokale Kopie von wp-license (`ec9220d`) hat in `catalogs/workflow-captain-pro.json` nur sechs Schlüssel; die Spezifikation nennt den Stand `f0c8a41` mit allen neun. Im Shop muss eine wp-license-Version mit dem neueren Katalog laufen, sonst fehlen `workflow.custom_connectors`, `workflow.multisite_network` und `workflow.branding` als Bezeichnungen (die Lizenz bekommt sie trotzdem, die Katalog-CSV nimmt jeden gültigen Schlüssel an).
- `workflow.branding` ist vorgemerkt (E-S8). **Entschieden 08.12.2026:** zum Start nicht in den Tarifen; es kommt erst mit der gebauten Funktion dazu. Ein Recht ohne gebaute Funktion schaltet nichts frei.

## Entscheidungen der Inhaberin vom 08.12.2026 („alles wie empfohlen“, über die Koordination)

- **Shop:** zuerst auf einer Staging-Kopie des Shops anlegen (Abschnitt 5 und Skript aus Abschnitt 7), live erst zusammen mit dem Release von Workflow Captain Pro.
- **Staging:** eigene HTTPS-Subdomain mit Let's-Encrypt-Zertifikat; dort auch der Update-Download-Lauf gegen den echten Shop (`bin/e2e/https-update.sh`, siehe [`E2E-RESULTS.md`](E2E-RESULTS.md)).
- **Support:** zum Start nur „Standard, Antwort in 2 Werktagen“; Priority erst bei gesicherter Kapazität.
- **Geld-zurück-Garantie:** der Vorschlag „14 Tage Geld zurück, Verlängerungen ausgenommen“ gilt; der Wortlaut bleibt **Entwurf bis zur Rechtsprüfung** ([`RECHTSPRUEFUNG.md`](RECHTSPRUEFUNG.md)).
- **Rechts- und Steuertexte** (Widerruf, Checkout-Hinweise, Steuer nach Abschnitt 6) bleiben Entwurf bis zur externen Prüfung.
- **SKUs:** der Vorschlag `WCP`, `WCP-SINGLE`, `WCP-BUSINESS`, `WCP-AGENCY` gilt.
- **Einführungsrabatt:** zum Start keiner. Kommt später einer, gilt er auch für die Verlängerung (Vorschlag aus `TARIFE.md`).
- **n8n Cloud:** die Inhaberin legt das Testkonto selbst an; Zugangsdaten nur über Umgebungsvariablen beim Lauf, nie im Repository oder Chat (Checkliste in [`n8n/README.md`](n8n/README.md)).

Nachgereicht am 08.12.2026 (Antwort „ja“ der Inhaberin auf die Empfehlungen, über die Koordination):

- **Rechte:** zum Verkauf nur die, deren Funktion im Pro-Release gebaut und geprüft ist.
- **`workflow.branding`:** zum Start nicht in den Tarifen.
- **Tarifwechsel:** nur Upgrade Single → Business → Agency während der Laufzeit über `PlanChange` von wp-license; kein Downgrade bis zur Verlängerung. Ist `PlanChange` für dieses Produkt vor dem Release nicht getestet, gibt es zum Start keinen Tarifwechsel.
- **Einführungsrabatt:** zum Start keiner.
- **Texte der Produktseite:** Entwurf in [`shop/PRODUKTSEITE-ENTWURF.md`](shop/PRODUKTSEITE-ENTWURF.md); die Inhaberin gibt ihn frei.
- **Support-Stufe:** `support_level` zum Start in allen Tarifen `standard`; Agency erst bei gesicherter Kapazität auf `priority`. Die Anpassung von captain-pro `TARIFE.md` und wp-license `ENTITLEMENTS.md` stimmt die Koordination ab.

## 3. Verlängerung, Ende und Erstattung (Verhalten von wp-license, Stand Code)

So verhält sich der Lizenzserver heute (wp-license `docs/RENEWALS.md`, „implemented, not yet verified in a shop“); nichts davon ist für dieses Produkt eigens einzustellen:

- **Automatische Verlängerung** nur mit Zustimmung beim Checkout (Häkchen, ab Werk aus) und mit einer über Stripe gespeicherten Karte. Alle anderen Zahlarten (SEPA, PayPal, Überweisung) verlängern von Hand über die Erinnerungs-Mail und das Kundenkonto. Abgebucht wird erst nach einer Vorankündigung (Einstellung „Renewal notice lead days“, Vorgabe 7 Tage).
- **Preis der Verlängerung:** der beim Kauf gespeicherte Betrag (im Test: 12900/22900/39900 Cent EUR, ohne Steuer). Spätere Preisänderungen nur angekündigt über `wp wplc price-change`.
- **Lizenz endet** (nicht verlängert): Spezifikation 10.3 – Automationen mit Pro werden pausiert, nichts wird gelöscht, nach der Verlängerung gibt der Betreiber pausierte Läufe frei (R-10.4 bis R-10.8).
- **Erstattung:** Eine volle Erstattung der Kaufbestellung nimmt die Lizenz der Bestellung zurück (wp-license `RENEWALS.md`, „Refunds and disputes“; im Suite-Lauf geprüft: g17 „refund of the purchase revokes the license“, g18 Pro danach ohne Zugriff, [`E2E-SUITE.md`](E2E-SUITE.md)). Eine volle Erstattung einer Verlängerungsbestellung nimmt die bezahlte Periode zurück; eine Teilerstattung ändert die Laufzeit nicht.

**Entscheidungen (Stand 08.12.2026, siehe oben):**

- Geld-zurück-Garantie: „14 Tage Geld zurück, Verlängerungen ausgenommen“ (captain-pro `TARIFE.md`, E1) ist am 08.12.2026 bestätigt; der Wortlaut gehört in die Rechtsprüfung ([`RECHTSPRUEFUNG.md`](RECHTSPRUEFUNG.md)).
- Widerrufsrecht bei digitalen Inhalten (Zustimmung zum vorzeitigen Beginn, Texte im Checkout): Rechtsprüfung, nicht hier.
- Tarifwechsel: nur Upgrade während der Laufzeit über `PlanChange`, kein Downgrade bis zur Verlängerung; ohne Test von `PlanChange` vor dem Release zum Start kein Tarifwechsel (08.12.2026).
- Einführungsrabatt: der Vorschlag in `TARIFE.md` sagt „wenn, dann auch für die Verlängerung“; so bestätigt am 08.12.2026. Zum Start gibt es keinen Rabatt (08.12.2026).

## 4. Was sonst noch offen ist

- Texte der Produktseite und der Tarife: Entwurf in [`shop/PRODUKTSEITE-ENTWURF.md`](shop/PRODUKTSEITE-ENTWURF.md), Freigabe durch die Inhaberin offen; Bilder offen.
- ~~SKUs~~: am 08.12.2026 wie vorgeschlagen bestätigt (`WCP`, `WCP-SINGLE`, `WCP-BUSINESS`, `WCP-AGENCY`).
- Reaktionszeiten: am 08.12.2026 entschieden, zum Start nur `standard` mit Antwort in 2 Werktagen; auch Agency zum Start `standard`.
- Zeitpunkt der Veröffentlichung: am 08.12.2026 entschieden, zuerst Staging, live mit dem Release von Workflow Captain Pro.
- Lauf gegen ein Stripe-Testkonto (automatische Verlängerung, Erstattung) steht in wp-license noch aus (dort T-02/T-12).

## 5. Ablauf im Shop (Handarbeit, ca. 15 Min.)

1. wp-license auf einen Stand mit dem neuen Katalog bringen (Abschnitt 2), unter **WooCommerce → Lizenzkatalog: Dateien** prüfen, dass `workflow-captain-pro` alle Rechte kennt (Katalog mit neun Schlüsseln; verkauft werden zum Start acht, siehe Abschnitt 2).
2. Produkt und drei Varianten wie in Abschnitt 2 anlegen, Status Entwurf.
3. Je Variante die Lizenzfelder setzen – im Produkteditor oder per **WooCommerce → License catalog CSV** mit dieser Datei (IDs der eigenen Varianten eintragen; die SKU muss zur Variante passen):

   ```csv
   product_id,variation_id,sku,product_key,plan_key,billing_interval,live_site_limit,support_level,entitlements_json
   <Produkt-ID>,<Varianten-ID Single>,WCP-SINGLE,workflow-captain-pro,single,year,1,standard,"{""workflow.suite_integrations"":true,""workflow.webhooks"":true,""workflow.event_correlation"":true,""workflow.advanced_logic"":true,""workflow.recipe_templates"":true,""workflow.extended_logs"":true,""workflow.custom_connectors"":true,""workflow.multisite_network"":true}"
   <Produkt-ID>,<Varianten-ID Business>,WCP-BUSINESS,workflow-captain-pro,business,year,5,standard,"{""workflow.suite_integrations"":true,""workflow.webhooks"":true,""workflow.event_correlation"":true,""workflow.advanced_logic"":true,""workflow.recipe_templates"":true,""workflow.extended_logs"":true,""workflow.custom_connectors"":true,""workflow.multisite_network"":true}"
   <Produkt-ID>,<Varianten-ID Agency>,WCP-AGENCY,workflow-captain-pro,agency,year,25,standard,"{""workflow.suite_integrations"":true,""workflow.webhooks"":true,""workflow.event_correlation"":true,""workflow.advanced_logic"":true,""workflow.recipe_templates"":true,""workflow.extended_logs"":true,""workflow.custom_connectors"":true,""workflow.multisite_network"":true}"
   ```

4. Testkauf je Tarif (Testmodus der Zahlungsart), Lizenz im Kundenkonto prüfen: Tarif, 1/5/25 Websites, Support, Laufzeit ein Jahr, Verlängerungsbetrag gleich Kaufpreis.
5. Erst mit dem Release von Workflow Captain Pro, nach Freigabe der Texte und nach der Rechts- und Steuerprüfung (Abschnitte 3, 4, 6) veröffentlichen; dann die beiden Aufgaben in `TODO.md` abhaken.

## 6. Steuern – offene Fragen (keine Entscheidung in diesem Entwurf)

- Umsatzsteuer für Privatkunden in anderen EU-Ländern: OSS-Verfahren ja oder nein, Steuersätze je Land.
- Geschäftskunden in der EU: Reverse Charge, Prüfung der USt-IdNr. (Plugin oder Handarbeit).
- Kunden außerhalb der EU.
- Steuerklasse für die digitale Leistung in WooCommerce; Anzeige der Preise im Shop für Privatkunden (netto mit Hinweis oder brutto).
- Rechnungen (Pflichtangaben, Nummernkreis).

Diese Punkte klärt die Inhaberin mit der Steuerberatung; erst danach die Steuereinstellungen von WooCommerce setzen.

## 7. Befehle für einen Test-Shop

[`shop/workflow-captain-pro-testshop.sh`](shop/workflow-captain-pro-testshop.sh) legt in einem **Test-Shop** genau das Produkt aus Abschnitt 2 an (Status Entwurf) und spielt die Lizenzfelder über die Katalog-CSV von wp-license ein (`\WPLC\Admin\CatalogCsv::import_file()`, dieselbe Prüfung wie der Import im Admin). Es ändert keine Steuer-, Währungs-, Checkout- oder Verlängerungseinstellung und bricht ab, wenn die Währung nicht EUR ist, Preise inklusive Steuer eingegeben werden oder schon ein Produkt mit der SKU `WCP`/`WCP-*` existiert.

```bash
WP="wp --path=/srv/test-shop" WP_USER=admin docs/shop/workflow-captain-pro-testshop.sh
```

`docs/` und `bin/` stehen in `.gitattributes` auf `export-ignore`; Skript und Entwurf kommen nicht ins Plugin-ZIP.

**Geändert am 08.12.2026** nach den Entscheidungen der Inhaberin: Agency mit `standard`, acht Rechte ohne `workflow.branding`. Nur die Werte in der CSV haben sich geändert; ein neuer Lauf steht aus und gehört zum Anlegen auf Staging. Der Lauf vom 07.12.2026 unten nutzt noch die alten Werte.

**Geprüft am 07.12.2026** auf einer Wegwerf-Testseite (WordPress 7.1.4, WooCommerce 11.3.0, PHP 8.5, Kopie von wp-license 0.2.0 auf `ec9220d`, eigene Datenbank; danach gelöscht):

- Abbruch bei Shop-Währung USD und bei schon vorhandenen SKUs (nichts geändert).
- Lauf: Produkt und drei Varianten angelegt, CSV-Import `{"imported":3,"failed":0}`, gespeichert in `wplc_plans`: `single` 129.00 EUR/Jahr, 1 Website, `standard`; `business` 229.00 EUR, 5, `standard`; `agency` 399.00 EUR, 25, `priority`; jeweils alle neun Rechte.
- Testkauf je Variante (Überweisung, als bezahlt markiert): je eine aktive Lizenz `workflow-captain-pro` mit dem richtigen Tarif, elf Rechten (neun `workflow.*`, `sites.live_limit` 1/5/25, `support.level`), Laufzeit ein Jahr, Verlängerungsbetrag 12900/22900/39900 (EUR, ohne Steuer).
