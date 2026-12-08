# Produktseite Workflow Captain Pro – Textentwurf

Stand: 08.12.2026. **Entwurf, freizugeben von der Inhaberin** (Entscheidung 08.12.2026, Punkt 5 in [`../SHOP-ENTWURF.md`](../SHOP-ENTWURF.md)). Rechtliche Angaben (Geld-zurück-Garantie, Widerruf, Steuerhinweis) sind **Entwurf bis zur externen Prüfung** ([`../RECHTSPRUEFUNG.md`](../RECHTSPRUEFUNG.md)) und hier nur als Platzhalter markiert.

Quellen: Funktionsliste Free/Pro in [`../SETTINGS-ANALYSE.md`](../SETTINGS-ANALYSE.md) (Tabelle „Einstellung | Free | Pro | Recht“), Spezifikation 10.2, `readme.txt`. Keine Funktion ist hier beschrieben, die es im kostenlosen Plugin nicht schon gibt oder die nicht an ein Recht aus 10.2 gebunden ist.

**Vor der Veröffentlichung prüfen:** In der Funktionsliste bleiben nur die Zeilen stehen, deren Recht im Pro-Release gebaut, geprüft und zum Verkauf freigegeben ist (Entscheidung 08.12.2026, Punkt 1). `workflow.branding` (eigenes Design für Nachrichten) steht zum Start nicht in den Tarifen und deshalb nicht auf der Seite (Punkt 2).

## Kurzbeschreibung (WooCommerce „Kurze Beschreibung“)

Workflow Captain Pro erweitert das kostenlose Workflow Captain um Webhooks und n8n, die Ereignisse der Captain-Plugins, eigene Connectoren und mehr Kontrolle über Freigaben, Sendefenster und Protokolle. Ein Jahr Updates und Support, für 1, 5 oder 25 Live-Websites.

## Beschreibung

**Was Workflow Captain kostenlos kann, bleibt kostenlos.** Workflows mit Auslösern, Bedingungen, Wartezeiten und Zeitplänen, Nachrichten mit Einwilligungsprüfung und Abmeldung, Ruhezeiten, Testmodus, Export und Import, Kommandozeile und Protokolle bis 180 Tage brauchen keine Lizenz.

Workflow Captain Pro ist ein Add-on dazu. Es schaltet frei:

- **Webhooks und n8n** – Workflows lösen über signierte Webhooks aus und rufen Webhooks oder n8n auf, mit Wiederholungen und eigener Aufbewahrung für ausgehende Aufrufe. *(Recht `workflow.webhooks`)*
- **Captain-Plugins verbinden** – Ereignisse und Aktionen von Pass Captain, Voucher Captain, Affiliate Captain und dem Lizenzserver, dazu Gutschein-Befehle mit festen Grenzen. Das jeweilige Captain-Plugin braucht dafür seine eigene Pro-Lizenz. *(Recht `workflow.suite_integrations`)*
- **Eigene Connectoren** – eigene Plugins, die sich über den öffentlichen Vertrag anmelden, laufen weiter, nachdem Workflow Captain Pro veröffentlicht ist. *(Recht `workflow.custom_connectors`)*
- **Ereignisse verknüpfen** – einen Workflow erst fortsetzen, wenn ein zweites, passendes Ereignis eintrifft. *(Recht `workflow.event_correlation`)*
- **Mehr Logik** – Freigabeschritte vor dem Senden, Sendefenster und Feiertage je Workflow, Höchstzahl je Workflow. *(Recht `workflow.advanced_logic`)*
- **Zusätzliche Rezepte** – fertige Vorlagen für häufige Abläufe. *(Recht `workflow.recipe_templates`)*
- **Längere Protokolle** – Aufbewahrung über 180 Tage, Protokoll-Export, längeres Änderungsprotokoll. *(Recht `workflow.extended_logs`)*
- **Multisite-Netzwerke** – Standards und Sperren für das ganze Netzwerk. *(Recht `workflow.multisite_network`)*

Die Hinweise in Klammern sind interne Zuordnungen für die Prüfung und werden vor der Veröffentlichung entfernt.

**Alle Tarife haben denselben Funktionsumfang.** Sie unterscheiden sich nur in der Zahl der Live-Websites. Test- und Staging-Seiten zählen nicht mit *(vor Veröffentlichung gegen die Regel von wp-license prüfen)*.

**Datenschutz:** Workflow Captain Pro sendet keine Daten an uns außer der Lizenzprüfung und der Update-Abfrage beim Lizenzserver. *(Mit captain-pro abgleichen.)*

## Tarife

| | Single | Business | Agency |
|---|---|---|---|
| Live-Websites | 1 | 5 | 25 |
| Preis pro Jahr | 129 € | 229 € | 399 € |
| Updates und Support | 1 Jahr | 1 Jahr | 1 Jahr |
| Support | Standard: Antwort in 2 Werktagen | Standard: Antwort in 2 Werktagen | Standard: Antwort in 2 Werktagen |

Preise netto, zzgl. USt. *(Platzhalter: Anzeige der Preise und Steuerhinweis nach Klärung mit der Steuerberatung, SHOP-ENTWURF Abschnitt 6.)*

Wechsel in einen größeren Tarif während der Laufzeit: *(nur aufnehmen, wenn `PlanChange` vor dem Release getestet ist – Entscheidung 08.12.2026, Punkt 3)* „Du kannst jederzeit in einen größeren Tarif wechseln. Ein Wechsel in einen kleineren Tarif ist zur Verlängerung möglich.“

## Laufzeit und Verlängerung

Die Lizenz gilt ein Jahr ab Kauf. Sie verlängert sich zum Kaufpreis; der Preis bleibt für dich gleich, auch wenn wir die Preise später erhöhen. Endet die Lizenz, laufen deine Workflows im kostenlosen Umfang weiter; Pro-Funktionen und Updates stehen erst nach der Verlängerung wieder zur Verfügung. *(Verhalten nach Ablauf vor der Veröffentlichung mit captain-pro abgleichen.)*

**Geld zurück:** *(Platzhalter, Wortlaut aus der Rechtsprüfung)* 14 Tage nach dem Kauf, Verlängerungen ausgenommen.

## Häufige Fragen

**Brauche ich das kostenlose Workflow Captain?** Ja. Workflow Captain Pro ist ein Add-on und setzt Workflow Captain voraus.

**Was zählt als Live-Website?** *(Text aus der Regel von wp-license übernehmen.)*

**Welche Versionen passen zusammen?** Die Kompatibilitätsmatrix in der Hilfe von Workflow Captain nennt die geprüften Versionen der Captain-Plugins.

**Wie erreiche ich den Support?** *(Kanal eintragen.)* Wir antworten innerhalb von 2 Werktagen.
