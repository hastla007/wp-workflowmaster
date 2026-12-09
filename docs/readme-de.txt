<!-- Deutsche Fassung der readme.txt (Quelle für die Übersetzung de_DE auf translate.wordpress.org). Die ausgelieferte readme.txt ist englisch (Pflicht von WordPress.org seit 2025). -->
=== Workflow Captain ===
Contributors: captainsuite
Tags: automation, workflow, woocommerce, events
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 8.5
Stable tag: 0.3.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatisierungsbaukasten der Captain Suite: Ereignisse speichern, Workflows im visuellen Editor bauen und zuverlässig ausführen.

== Description ==

Workflow Captain verbindet Ereignisse aus den Plugins der Captain Suite mit Abläufen, die der Betreiber selbst baut.

**Ereignisse**

* speichert jedes Ereignis einmal je Website und erkennt Doppelte
* wiederholt bei vorübergehenden Fehlern nach einem festen Plan; fehlgeschlagene Ereignisse lassen sich im Admin gezielt erneut einreihen
* verhindert Schleifen zwischen Abläufen (Kausalkette, Tiefe ab Werk 3, einstellbar von 1 bis 8)
* bietet die Schnittstelle, an der sich Adapter aus Add-ons anmelden

**Workflows**

* visueller Editor mit Auslöser, Bedingungen (Dann/Sonst), Wartezeiten, Aktionen und Ende; per Tastatur bedienbar, mit Listenansicht
* Testlauf mit Beispieldaten ohne Seiteneffekte
* Entwurf und Veröffentlichen: jede veröffentlichte Version bleibt für laufende Läufe unverändert
* Aktionen: Nachricht an Betreiber, Nachricht an Benutzer, Markierung setzen und entfernen, Notiz anlegen
* Läufe mit Schritten, Abbrechen und Fortsetzen nach einer Entscheidung
* Export und Import einzelner Workflows als JSON, Duplizieren, Archivieren
* Grenzen für Parallelität, faire Verteilung, Notfallpause; auf Wunsch laufen Läufe je Objekt oder je Benutzer nacheinander

**Auslöser, die eingebaut sind**

* WordPress: Benutzer registriert, Beitrag veröffentlicht (nur öffentliche Inhaltstypen). Übergeben werden Kennungen und Status, nie Name, E-Mail-Adresse, Login, Titel oder Inhalt.
* WooCommerce (ab Version 11.2.2, HPOS und klassische Bestelltabellen): Bestellung angelegt, bezahlt, Statuswechsel, erstattet, storniert. Übergeben werden Status, Beträge in kleinster Einheit, Währung und Kennungen, nie Adressen, E-Mail, Namen, IP-Adresse, Kundennotiz oder Gutscheincodes. „Bestellung bezahlt“ löst nur aus, wenn ein Zahlungsanbieter die Zahlung meldet: Überweisung, Scheck und Nachnahme lösen es nie aus, auch nicht beim manuellen Wechsel auf „In Bearbeitung“. Für diese Zahlarten den „Statuswechsel“ mit der Bedingung data.to_status = processing verwenden.
* Zeitplan: täglich, wöchentlich oder monatlich zu einer Uhrzeit in der Zeitzone von Workflow Captain (Einstellung, leer = Zeitzone der Website). Ein verpasster Termin wird höchstens einmal nachgeholt.
* Eingehende Auslöser: Ein Add-on kann Auslöser mit festen, typisierten Feldern anmelden. Workflow Captain prüft jeden Aufruf noch einmal und speichert ihn wie jedes andere Ereignis. Die Annahme von außen (signierte Webhooks, n8n) gehört nicht zum kostenlosen Plugin.

**Captain Suite (mit Workflow Captain Pro) und eigene Connectoren**

* Pass Captain, Voucher Captain, Affiliate Captain und der Lizenzserver des Anbieters liefern ihre Ereignisse über Adapter, die mit dem Add-on Workflow Captain Pro kommen. Für ein Captain-Produkt braucht es außerdem dessen eigenes Pro-Add-on. Welche Versionen zusammenpassen, steht in der Kompatibilitätsmatrix (siehe FAQ).
* Eigene Connectoren sind eigene Plugins, die sich nach einem öffentlichen Vertrag anmelden. Sie laufen im kostenlosen Plugin, bis Workflow Captain Pro erscheint; danach brauchen sie Workflow Captain Pro. Jeder Connector muss unter „Eigene Connectoren“ freigegeben werden und prüft seine eigene Lizenz selbst.
* Ohne Adapter bleiben neue Ereignisse eines Anbieters pausiert aufbewahrt. Nichts wird gelöscht und nichts von selbst nachgeholt.

**Betrieb**

* Worker über Action Scheduler, wenn vorhanden, sonst WP-Cron; WP-CLI-Befehle für System-Cron, Migration, Prüfung und Diagnose
* Prüfungen im Website-Zustand, Diagnose-Download ohne persönliche Daten
* eigene Rechte: `manage_workflow_captain`, `edit_workflows`, `activate_workflows`, `view_workflow_logs`, `retry_workflow_runs`, `manage_workflow_integrations`
* Protokoll der Eingriffe: Rechte, Notfallpause, Einstellungen, erneut eingereihte Ereignisse, abgebrochene Läufe, veröffentlichte, pausierte und archivierte Workflows
* Datenbank-Aktualisierung mit Versionsstand: eine abgebrochene Aktualisierung wird sicher wiederholt, nach einem Downgrade wird nichts geändert

Workflow Captain gibt auf öffentlichen Seiten nichts aus und registriert keine REST-Routen, Shortcodes oder Sitemaps.

== Installation ==

1. Plugin hochladen und aktivieren. Die Tabellen entstehen bei der Aktivierung (bei Multisite je Website).
2. Unter **Workflow Captain → Einstellungen** Grenzen, Aufbewahrung und Rechte prüfen.
3. Wenn WP-Cron abgeschaltet ist: `wp workflow-captain process` jede Minute per System-Cron aufrufen.

== Frequently Asked Questions ==

= Ersetzt ein Workflow die Mails meiner Plugins? =

Nein. Jeder Kern behält seine Mails. Ein Workflow sendet nur zusätzliche Nachrichten. Der Editor zeigt, welche Mail des Kerns zum selben Anlass ohnehin hinausgeht.

= Wird eine Nachricht doppelt verschickt, wenn der Worker abbricht? =

Nein. Ist unklar, ob eine Nachricht schon hinausging, hält der Lauf an und ein Mensch entscheidet.

= Was passiert, wenn ich das Plugin auf eine ältere Version zurücksetze? =

Ist das Datenbankschema neuer als das Plugin, verarbeitet das Plugin nichts und ändert nichts, bis die neuere Version wieder installiert ist.

= Was passiert, wenn ein Update abbricht? =

Die Aktualisierung der Tabellen merkt sich ihren Stand. Bricht sie ab, wartet der Worker, und nach zehn Minuten wiederholt der nächste Aufruf im Admin, per Cron oder `wp workflow-captain migrate` die Aktualisierung ab dem letzten fertigen Schritt. Es wird nichts gelöscht.

= Laufen Workflows in der Reihenfolge der Ereignisse? =

Nicht garantiert. Mehrere Läufe können gleichzeitig laufen. Wer eine Reihenfolge braucht, stellt am Auslöser „Läufe nacheinander“ ein: Dann wartet je Objekt (zum Beispiel je Bestellung) oder je Benutzer ein neuer Lauf, bis der ältere fertig ist.

= Kann ein Ereignis verloren gehen? =

Selten. Bricht der Server ab, nachdem ein Plugin seine Änderung gespeichert hat, aber bevor Workflow Captain das Ereignis gespeichert hat, fehlt dieses Ereignis, und nichts holt es später nach. Ein gespeichertes Ereignis wird mindestens einmal verarbeitet. Ein Workflow sollte nie die einzige Stelle sein, an der eine rechtliche Pflicht erfüllt wird.

= Welche Versionen der Captain-Plugins passen? =

Die Kompatibilitätsmatrix nennt je Plugin die Version und die Vertragsversion, ab der Ereignisse ankommen: https://github.com/hastla007/wp-workflowmaster/blob/main/docs/KOMPATIBILITAET.md. Ein Adapter meldet sich nur bei einem passenden Vertrag an; sonst zeigt die Seite **Workflow Captain → Provider**, warum nicht.

= Was schicke ich dem Support? =

Unter **Workflow Captain → Ereignisse** die Schaltfläche „Diagnose herunterladen“ oder `wp workflow-captain diagnostics`. Die Datei enthält Versionen, Zustand von Schema und Worker, angemeldete Adapter und Zahlen je Zustand, aber keine persönlichen Daten, keine Inhalte von Ereignissen und keine Geheimnisse. Die gleichen Prüfungen zeigt **Werkzeuge → Website-Zustand**.

== Privacy ==

Gespeicherte Ereignisse und Läufe enthalten Kennungen (auch Benutzer-IDs, zum Beispiel des Kunden), Status, Beträge und Zeitpunkte, keine Codes, E-Mail-Adressen, Namen oder Freitext. Ist ein Ereignis verarbeitet und wartet kein Lauf darauf, werden die Benutzer-ID des Auslösers und die Ereignisdaten aus dem Ereignis entfernt; wartet ein Lauf darauf oder ist es fehlgeschlagen oder pausiert, bleiben sie, bis das Ereignis gelöscht wird. Ein Lauf behält seine Kopie des Ereignisses mit Daten und Benutzer-IDs so lange wie der Lauf selbst. Workflow Captain meldet sich beim Export und Löschen persönlicher Daten von WordPress an: Gefunden wird ein Benutzer als Auslöser, als Objekt oder in den Daten eines Ereignisses (zum Beispiel `customer_user_id`), für eine E-Mail-Adresse außerdem in den Empfängern der Hinweis-Mail, als Absender- oder Antwortadresse und in der Sicherung der Einstellungen für „Rückgängig“. Erledigte Ereignisse werden nach 30 Tagen gelöscht, fehlgeschlagene und pausierte nach 90 Tagen. Erledigte, fehlgeschlagene und abgebrochene Läufe mit Schrittprotokoll werden 30 Tage nach ihrem Ende gelöscht; Läufe, die noch warten, pausiert sind oder eine Aktion brauchen, bleiben bis zu ihrem Ende. Der Betreiber kann jede Frist zwischen 1 und 180 Tagen einstellen. Für Markierungen und Notizen, die Workflows an einem Objekt setzen, gibt es eine eigene Einstellung unter **Einstellungen → Datenschutz & Aufbewahrung** (0 bis 180 Tage; Standard 0 = keine Frist, sie bleiben, bis ein Workflow sie entfernt). Der Abmeldevermerk für Werbenachrichten bleibt im Benutzerkonto, solange es besteht, auch beim Löschen persönlicher Daten, damit keine Werbung mehr hinausgeht. Die Zähler der Tagesgrenze je Benutzer-ID werden nach 2 Tagen gelöscht, die Sicherung der Einstellungen für „Rückgängig“ (mit Empfängern, Absender- und Antwortadresse) nach 30 Tagen; das Änderungsprotokoll behält die letzten 50 Änderungen (einstellbar von 10 bis 500) mit Benutzer-ID.

So fließen die Daten:

1. Ein Plugin (WordPress, WooCommerce, ein Captain-Plugin über seinen Adapter, ein eigener Connector) meldet ein Ereignis. Workflow Captain prüft es und lehnt Ereignisse mit verbotenen Feldern (Codes, E-Mail, Namen, Adressen, Freitext) ab.
2. Das Ereignis wird in einer Tabelle der eigenen Website gespeichert, mit der Benutzer-ID des Auslösers, falls es einen gibt.
3. Ein Lauf kopiert das Ereignis. Schritte speichern nur ihren Zustand und ein gekürztes Ergebnis.
4. Eine Nachricht an Benutzer löst die E-Mail-Adresse erst beim Versand auf und speichert sie nicht.
5. Markierungen und Notizen enthalten nur den Text, den der Betreiber im Workflow festlegt.
6. Außer den E-Mails, die ein Workflow über WordPress verschickt, verlässt nichts die Website. Daten an externe Dienste (Webhooks, n8n) sendet nur ein Add-on und nur nach Einrichtung durch den Betreiber.

== External services ==

Keine. Workflow Captain ruft keinen externen Dienst auf.

== Screenshots ==

1. Visueller Editor: Bedingung mit Gruppe („A und (B oder C)“), Herkunft am Knoten, Kopfzeile mit Auslöser, Provider und letztem Lauf.
2. Zeitplan als Auslöser: wöchentlich, mit den nächsten drei Terminen in der Zeitzone von Workflow Captain.
3. Übersicht: Läufe der letzten 30 Tage, Entscheidungen, Fehler, Zustand des Workers, Providerstatus und Notfallpause.
4. Workflows mit letztem Lauf und den Fehlern der letzten 30 Tage.
5. Läufe mit Filtern nach Zustand und Zeitraum und mit Blättern.
6. Ein Lauf: Korrelation, Zeitleiste der Schritte, redigierte Ereignisdaten und Export ohne persönliche Daten.
7. Ereignisse eines Anbieters mit Filtern nach Zustand und Blättern.
8. Zeitpläne: Regel, nächster Termin und zuletzt ausgelöst.
9. Einstellungen „Status“: Schema, Datenbank-Aktualisierung, Worker und Protokoll der Eingriffe.

== Changelog ==

= 0.3.0 =
* Korrekturen aus der Prüfung vom 01.12.2026: Eine Nachricht geht nicht mehr doppelt hinaus, wenn der nächste Schritt nicht gespeichert werden kann; ein abgebrochener Lauf bleibt abgebrochen, auch wenn einer seiner Schritte noch läuft; ein Worker, dessen Sperre abgelaufen ist, schreibt nichts mehr, und eine Nachricht an viele Administratoren hört auf zu senden, sobald die Sperre verloren ist; ein erneuter Wechsel in denselben Bestellstatus startet wieder Workflows.
* Korrekturen im Editor: Ungültiges JSON im Feld „Ablauf (JSON)“ ersetzt nicht mehr den gespeicherten Entwurf; nach einem Testlauf bleibt der ungespeicherte Ablauf stehen; beim Verlassen mit ungespeicherten Änderungen kommt eine Rückfrage; Strg+Z/Strg+Y machen rückgängig und wiederholen; Verschieben und Löschen von Knoten wird für Screenreader angesagt.
* Sicherheit und Datenschutz: Nach dem Setzen von WORKFLOW_CAPTAIN_SECRET_KEY bleiben gespeicherte Geheimnisse lesbar (Rückgriff auf den Salt-Schlüssel, bis `wp workflow-captain secrets` neu verschlüsselt); ausgehende Prüfungen sperren auch IPv4-Adressen in NAT64-, 6to4- und Teredo-Adressen; mehrere Location-Kopfzeilen beenden eine Weiterleitung; der Datenexport zeigt Daten anderer Personen nicht mehr; Notizen dürfen keine Platzhalter für Benutzer-IDs enthalten; Ereignisse nach switch_to_blog tragen die richtige Website; netzwerkweites Deaktivieren entfernt den Worker auf allen Websites.
* Schnellere Admin-Seiten und Worker: Diagnose einmal je Aufruf, Zählungen je Zustand in einer Abfrage, weniger Abfragen je Ereignis, neue Datenbank-Indizes (Schema 6) und Löschen alter Daten in Stücken; die Ursachen-Erinnerung eines Workflows gilt je Produkt (Schema 7).
* „Nachricht an Benutzer“ hat eine Art: Transaktion (Vorgabe, auch für bestehende Workflows) oder Werbung. Werbenachrichten gehen nur hinaus, wenn ein anderes Plugin die Einwilligung über den Filter workflow_captain_has_consent_v1 bestätigt, nie nach einer Abmeldung und immer mit signiertem Abmeldelink und List-Unsubscribe-Kopfzeilen. Abmeldezeile und Abmeldeseite erscheinen in der Sprache des Empfängers.
* Englische Quelltexte; deutsche Übersetzungen de_DE (du) und de_DE_formal (Sie) liegen bei und gelten auch für de_AT, de_CH und andere deutsche Sprachvarianten.
* „Beim Löschen des Plugins alle Daten entfernen“ lässt sich nur mit dem eingetippten Bestätigungswort (LÖSCHEN, LOESCHEN oder DELETE) einschalten, in WP-CLI mit --confirm; Rückgängig, Import und andere Werkzeuge schalten es nie ein.
* `wp workflow-captain process` ohne `--limit` nutzt jetzt die Einstellung „Ereignisse und Schritte je Worker-Durchlauf“ (Vorgabe 25) statt fest 100. Mit `--limit=100` im System-Cron bleibt der bisherige Durchsatz.
* Das Speichern der Einstellungsseiten braucht jetzt das Recht manage_workflow_captain (wie Import, Zurücksetzen und Rückgängig).
* Datenschutz: Export und Löschung personenbezogener Daten von WordPress erfassen jetzt Adressen in den Empfängern der Hinweise und in der Sicherung der Einstellungen.
* Datenschutz: Export und Löschung erfassen jetzt auch Markierungen und Notizen an einem Benutzer, und der Export nennt eine Abmeldung (bleibt bei einer Löschung erhalten, damit keine Werbung mehr hinausgeht; verschwindet mit dem Konto).
* Datenschutz: ein Textvorschlag für die Datenschutzerklärung (Einstellungen → Datenschutz, markiert „vor der Verwendung rechtlich prüfen lassen“), mit den Aufbewahrungsfristen aus den Einstellungen.
* Einrichtungsassistent (Workflow Captain → Einrichtung): Länderprofil als Vorschlag mit vorher/nachher, Absender und Fußzeile, ein erstes Rezept als Entwurf. Gespeichert wird erst mit „Übernehmen und Einrichtung abschließen“; jeder Schritt lässt sich überspringen.
* Neue Einstellung „Markierungen und Notizen löschen nach (Tagen)“ (0 = keine Frist, das bisherige Verhalten).
* Mitgelieferte Vorlagen schreiben Beträge und Zeiten mit den Modifikatoren |money und |date (vorher: „15000 EUR“, eine rohe UTC-Zeit); ihre Markierungen sind englisch (redeemed, canceled). Der Hinweis im Editor nennt die Modifikatoren.
* Neue Vorlage für den kostenlosen Kern: „Bestellung bezahlt: Kunden danken und Shop-Manager benachrichtigen“ (WooCommerce). Ein neuer Workflow beginnt mit einem englischen Beispiel auf einem verfügbaren Auslöser statt mit einem deutschen Beispiel von Pass Captain.
* Hilfe, readme und Editor sagen, dass „Bestellung bezahlt“ bei Überweisung, Scheck und Nachnahme nie auslöst, und nennen stattdessen den Statuswechsel auf „In Bearbeitung“.
* Veröffentlichen, Speichern und Importieren zeigen Befunde als Sätze mit dem Knoten und einem Link „Im Editor zeigen“ statt nur als Codes; der Editor markiert das betroffene Feld (aria-invalid). Das Feld „Empfänger“ hat einen Hilfetext.
* Von einem Add-on gesperrte Einstellungen werden nie als Änderung gemeldet: `wp workflow-captain settings set` lehnt sie ab, `list` und `get` zeigen die Sperre, und Import-Vorschau, Länderprofil und Einrichtungsassistent markieren gesperrte und von einem Filter gesetzte Felder mit dem wirksamen Wert.
* Länderprofile übernehmen die Ruhezeit nur mit Beginn und Ende zusammen; die Zeitzone wird nicht vorgeschlagen, wenn die wirksame schon passt, eine leere Zeitzone erscheint als „Zeitzone von WordPress (…)“ und ist nie vorausgewählt.
* Rückgängig (Einstellungsseite und `wp workflow-captain settings undo`, das jetzt die Änderungen auflistet und vorher fragt; `--yes` überspringt das) stellt nur Felder wieder her, die noch den Wert des Imports, Zurücksetzens oder Profils haben; seitdem erneut geänderte Felder behalten ihren Wert.
* Das Speichern eines Einstellungsreiters überschreibt die anderen Reiter nicht mehr mit den Werten vom Laden der Seite.
* Der Reiter „Status“ zeigt alle aufbewahrten Einträge des Änderungsprotokolls (Einstellung „Einträge im Änderungsprotokoll“, bis 500), 25 je Seite.
* Korrekturen: Ein gesperrtes „Schrittprotokoll“ schreibt keinen täglichen Eintrag „zurückgeschaltet“ mehr; Beschriftungen „Zeitzone der Website“ heißen jetzt „Zeitzone von Workflow Captain“; Zahlentexte nutzen Einzahl und Mehrzahl.
* Datenschutz: Export und Löschung finden jetzt auch einen Benutzer, der in den Daten eines Ereignisses genannt ist (zum Beispiel `customer_user_id` von WooCommerce-Bestellungen, `author_user_id`) oder dessen Objekt ist, in gespeicherten Ereignissen und in Läufen, auch beim Löschen eines Benutzerkontos; die Daten dieser Ereignisse und Laufkopien werden geleert. Der Export eines Laufs nennt die Daten seiner Ereigniskopie.
* Datenschutz: Export und Löschung für eine E-Mail-Adresse erfassen auch eine Absender- oder Antwortadresse in der Sicherung der Einstellungen für „Rückgängig“; die Löschung leert sie dort, damit Rückgängig sie nicht zurückbringt.
* Datenschutz: Ereignisse eines unbekannten Typs, nach erneutem Lesen verworfene und von der Schleifengrenze gestoppte Ereignisse behalten Benutzer-ID und Daten nicht mehr. Der Vorschlag für die Datenschutzerklärung und diese readme sagen jetzt, wann die Benutzer-ID entfernt wird, und nennen die Adressen im Export der Einstellungen.
* Pausieren eines Workflows hält jetzt auch seine offenen Läufe an (keine weiteren Nachrichten); Fortsetzen lässt sie weiterlaufen. Archivierte Workflows beenden ihre offenen Läufe weiter.
* Archivieren eines pausierten Workflows hält seine offenen Läufe weiter an (vorher wurden sie freigegeben und sofort gesendet); jeder wartet auf eine Entscheidung und wird in seiner Laufansicht fortgesetzt oder abgebrochen. Archivieren eines aktiven Workflows lässt die offenen Läufe weiter zu Ende laufen.
* Der Testmodus gilt je Lauf: Ein im Testmodus gestarteter Lauf bleibt bis zum Ende ein Testlauf, auch wenn der Testmodus inzwischen ausgeschaltet wird (Einschalten wirkt weiter sofort). Die Laufansicht zeigt „Testlauf“.
* Laufansichten: Schritte, die wegen der Ruhezeit oder der Tagesgrenze zurückgestellt sind, sagen das mit der Zeit, bis zu der sie warten; Gründe und Fehler wie mail_failed werden in Worten erklärt (der Code bleibt sichtbar); „Eingetreten“ steht in der Zeitzone von Workflow Captain.
* Korrektur: Die tägliche Hinweis-Mail nutzt je Zeile Einzahl oder Mehrzahl („1 Lauf braucht eine Entscheidung“) und setzt einen Absendernamen nur, wenn WooCommerce einen hat.
* Sicherheit: Ungültige Adressen und Werte, die in den Einstellungen eingegeben wurden, erscheinen in den Fehlermeldungen als reiner Text (escaped).
* Sicherheit (für Add-ons): SafeHttp lässt Authorization, Cookie, Signatur und andere geheime Kopfzeilen bei einer Weiterleitung auf einen anderen Host, Port oder ein anderes Schema weg, folgt 301/302/303 nach POST als GET ohne Body und lehnt mit transport:no_curl ab, wenn cURL die geprüfte IP nicht festhalten kann. InboundGuard zählt die Ratenbegrenzung nur für korrekt signierte Anfragen (Fehlversuche getrennt, beantwortet mit too_many_failures), speichert Nonces atomar, und seine Transients heißen workflow_captain_*, damit die Deinstallation sie entfernt.
* Korrekturen: Das erste Speichern der Einstellungen protokolliert nicht mehr jedes Feld als geändert; Absender-Einstellungen erscheinen im Änderungsprotokoll, Absender- und Antwortadresse sind dort maskiert; ein Platz der Tagesgrenze geht bei einer fehlgeschlagenen Mail an den Tag zurück, an dem er genommen wurde; Zeitplanliste und Rückgängig zeigen Zeiten in der Zeitzone von Workflow Captain; Zurücksetzen kennt die Bereiche Allgemein und Nachrichten.
* Versandregeln für Nachrichten an Kunden: Ruhezeit, Versandtage und eine Grenze für Nachrichten je Kunde und Tag. Außerhalb des Fensters wartet eine Nachricht; über der Grenze wartet sie auf den nächsten Tag oder wird übersprungen (Einstellung).
* Absendername, Absenderadresse, Antwortadresse und eine Fußzeile für Nachrichten (Einstellungen → Nachrichten); leere Felder behalten das bisherige Verhalten.
* Eigene Zeitzone von Workflow Captain für Zeitpläne, Wartezeiten in Tagen, die Ruhezeit, die Tagesgrenze und die Zeiten im Admin (leer: die Zeitzone von WordPress).
* Ausführliches Schrittprotokoll zur Fehlersuche; es schaltet sich nach 7 Tagen von selbst auf normal zurück.
* „Nachricht an Benutzer“ kann bis zu zehn Sprachfassungen haben: Die Profilsprache des Empfängers wählt eine aus, und Platzhalter mit |date, |day, |number und |money schreiben in dieser Sprache.
* Pro-Hinweise (eine graue Textzeile am Ende eines Einstellungsreiters, abschaltbar; keine Werbung, keine Daten werden gesendet) und Felder von Add-ons in den Einstellungsreitern.
* Schnelleres Frontend: Die fünf kleinen Optionen, die jede Anfrage liest, werden automatisch geladen; alle anderen Optionen bleiben ohne Autoload.
* Webhooks (Add-ons): Eine Weiterleitung 307/308 eines Webhook-Ziels auf eine andere Adresse wird abgelehnt (redirect:cross_origin); die Laufansicht bittet, die Zieladresse direkt einzutragen.
* Für Entwickler: Adapter-Vertrag 0.5.0. Vertrag 0.2.0 brachte Suspend, Halt und Waiting und die Hooks workflow_captain_waiting_v1, workflow_captain_has_consent_v1 und workflow_captain_settings_fields_v1; Vertrag 0.3.0 ergänzt workflow_captain_setting_source_v1, workflow_captain_setting_locked_v1 und workflow_captain_unsubscribed_v1; Vertrag 0.4.0 nimmt von workflow_captain_connector_runtime_allowed_v1 nur ein striktes true an, InboundGuard zählt das Rate-Limit erst nach gültiger Signatur (neuer Grund too_many_failures, 429), und SafeHttp lehnt Anfragen ab, die es nicht pinnen kann (transport:no_curl, transport:no_pin); Vertrag 0.4.1 prüft Wiederholungen vor dem Rate-Limit (eine wiederholte Anfrage verbraucht das Kontingent nicht mehr) und lässt bei einer Weiterleitung auf einen anderen Ursprung nur harmlose Kopfzeilen durch; Vertrag 0.4.2 lehnt eine Webhook-Weiterleitung 307/308 auf einen anderen Ursprung mit dem dauerhaften Fehler redirect:cross_origin ab (der Body geht nie dorthin). Vertrag 0.5.0 ergänzt den Filter workflow_captain_action_unavailable_text_v1 (eigener Text, wenn eine Aktion nicht verfügbar ist, im Editor, im Hinweis der Prüfung und in der Laufansicht), die Hilfsklasse WorkflowCaptain\Api (workflow_name(), run_url()) und InboundTriggers::request_id(); Add-ons mit eigener Zustellung müssen den Testmodus beachten (TestMode::mode()). Jeder Hook nennt seine Plugin- und Vertragsversion (@since und docs/SDK.md).
* Korrektur: Abmeldeseite und Abmeldezeile sind wieder deutsch für Empfänger mit de_AT, de_CH, de_CH_informal und anderen deutschen Sprachvarianten (die deutsche Ersatzsprache ging nach dem Wechsel in die Sprache des Empfängers verloren).
* Korrektur: Ohne die PHP-Erweiterung intl stehen Zahlen und Beträge für die Schweiz und Liechtenstein als 1’234.56 (vorher 1.234,56).
* Einrichtungsassistent: „Schritt überspringen“ und „Zurück“ funktionieren auch bei einer ungültigen Adresse im Formular; Fehler stehen oben im Schritt, werden Screenreadern angesagt und verlinken auf ihr Feld.
* Die Beschreibung auf der Seite „Plugins“ ist englisch und übersetzt.
* Seiten im Frontend prüfen den Plan der Worker-Warteschlange nicht mehr (mit Action Scheduler drei Datenbankabfragen weniger); Admin, Cron und WP-CLI tun es weiter.
* Plugin Check meldet keine Fehler (wp_strip_all_tags() statt strip_tags(), Begründungen für die übrigen Escape-Hinweise).
* Editor: „Im Editor zeigen“ im Hinweis nach Speichern, Import oder Veröffentlichen wählt den Knoten ohne Neuladen der Seite, sodass seine Felder als fehlerhaft markiert bleiben und den Fokus erhalten; in einem neuen Tab geöffnet, wird der Entwurf neu geprüft. Der Link nennt den Knoten für Screenreader.
* Einstellungen: Ein Feld, das ein Add-on sperrt, sagt das („Dieser Wert ist gesperrt (von …) und kann hier nicht geändert werden“) mit dem Wert im Klartext, verknüpft mit der Feldgruppe; Hinweise an gefilterten Feldern zeigen den Wert ebenfalls im Klartext (z. B. „Aus“ statt -1, Wochentage statt 127).
* Editor: Ein gespeicherter Wert, der keine Option des Feldes ist, erscheint als „— (ungültig: …)“, statt wie die erste gültige Option auszusehen.
* Rückgängig auf der Einstellungsseite wird nur angeboten, wenn es etwas wiederherstellen würde; sind alle Felder seitdem erneut geändert oder gesperrt, meldet es „Nichts wiederherzustellen“ und behält die Sicherung (wie WP-CLI).
* Datenschutz: Die Löschung einer E-Mail-Adresse entfernt auch ihren Fingerabdruck aus der Sicherung der Einstellungen für „Rückgängig“.
* Länderprofile: Sperrt ein Add-on ein Ende der Ruhezeit, lässt sich das andere Ende allein übernehmen, wenn das gesperrte einen Wert hat; schaltet das gesperrte Ende die Ruhezeit aus, sagt das Profil das (pair_locked), statt beide Enden zu verlangen.
* Laufansichten: Ein Lauf eines pausierten Workflows zeigt „Angehalten: Der Workflow ist pausiert“ (auch in der Laufliste).
* Laufansicht: „Testlauf“ zeigt bei einem offenen Lauf den wirksamen Testmodus (den strengeren aus Startmodus und dem jetzigen Modus der Website).
* Laufansicht: Ein Warteschritt zeigt die Zeit, zu der der nächste Schritt läuft, in der Zeitzone von Workflow Captain, auch in der Spalte „Wartet bis“.
* Screenreader (Protokoll, Abschnitt 7): Nach „Prüfen und veröffentlichen“, Speichern oder Import geht der Fokus auf den Hinweis (die Liste der Befunde ist ein benannter Bereich); nach „Vorschlag anzeigen“ eines Länderprofils (Einstellungen und Einrichtung) auf den Vorschlag; Hinweise an gefilterten Feldern sind mit ihrem Feld verknüpft (aria-describedby); die Tabelle der Rollen hat einen Namen; bei den Wochentagen ist das erste Kästchen als ungültig markiert statt der Gruppe; die Fehlerübersicht der Einrichtung bekommt den Fokus, ohne zugleich eine Meldung (alert) zu sein, und ihre Links setzen den Fokus ins Feld.
* Editor und Screenreader: Der Verbindungsmodus ist am Startknoten und in einer Leiste mit „Verbinden abbrechen“ zu sehen; Esc oder die Eingabetaste auf demselben Knoten bricht ihn mit einer Ansage ab. Die Eingabetaste auf einem Knoten setzt den Fokus in sein erstes Feld. Ansagen werden auch bei gleichem Text wiederholt, die erste wartet, bis die Seite gelesen ist. Der Tastenhinweis nennt den Fokusmodus von NVDA (NVDA+Leertaste) und die Schnellnavigation von VoiceOver.
* Einstellungen: Lehnt ein Add-on einen Wert seiner Felder am Ende eines Reiters ab, steht seine Meldung jetzt oben im Reiter (vorher gab die Seite gar keine Rückmeldung).
* Laufansicht: lange Schrittergebnisse (zum Beispiel der Wartezustand eines Add-on-Schritts) brechen in ihrer Zelle um, statt die Seite bei 1280 px zu verbreitern.

= 0.2.0 =
* Mindestversionen: PHP 8.5 und WordPress 7.0; darunter bleibt das Plugin mit einem Hinweis inaktiv. Der WooCommerce-Adapter braucht WooCommerce 11.2.2. Website-Zustand empfiehlt ein Update, wenn der Datenbankserver älter als MySQL 9.7 bzw. MariaDB 12.3 ist (keine Sperre).
* Workflow-Engine: Workflows, Versionen, Läufe, Schritte, Bedingungen, Wartezeiten, Aktionen der Version 1.
* Visueller Editor mit Testlauf, Bedingungsformular, Platzhaltern, Zoom und Hinweis auf die Mails der Kerne.
* Parallelitätsgrenzen, Fairness, Serialisierung, Heartbeat, Notfallpause.
* Einstellungen (Allgemein, Ausführung, Benachrichtigungen, Datenschutz, Rollen & Rechte, Status), Übersichtsseite, Website-Zustand.
* Export, Import, Duplizieren und Archivieren von Workflows; WP-CLI-Befehle; Action Scheduler, wenn vorhanden.
* Auslöser für WordPress, WooCommerce, Zeitplan und eingehende Auslöser von Add-ons; Anmeldung eigener Connectoren.
* Datenbank-Aktualisierung mit Sperre und sicherer Wiederholung; Protokoll der Eingriffe; Einstellung „Läufe nacheinander“ im Editor.
* Workflows, Läufe und Ereignisse seitenweise mit Gesamtzahl; Laufansicht mit Korrelation, Zeitleiste der Schritte und redigierten Ereignisdaten.
* Editor: Herkunft (Provider, Plugin- und Vertragsversion) und Kurzbeschreibung am Knoten, Kopfzeile mit Zustand, Version, letztem Lauf, Testlauf und Veröffentlichen; Feld einer Bedingung als Auswahlliste mit Datentyp und Beispielwert; Vorschau der nächsten Termine eines Zeitplans in der Zeitzone der Website.
* Lauf als redigiertes JSON exportieren (ohne Benutzer und Geheimnisse); „Im Editor zeigen“ springt vom Schritt zum markierten Knoten; Workflowliste mit letztem Lauf und Fehlern der letzten 30 Tage.
* Zeitplan: Eine Uhrzeit in der doppelten Stunde bei Ende der Sommerzeit gilt jetzt auch östlich von UTC beim ersten Vorkommen (vorher eine Stunde später).
* Läufe nach Zeitraum filtern (letzte 24 Stunden bis 90 Tage oder eigene Daten); Übersicht mit Kachel „Läufe · 30 Tage“ und Providerstatus; neue Seite „Zeitpläne“ mit nächstem Termin und letzter Auslösung in der Zeitzone der Website.
* Einstellungen: ein Verzeichnis aller Einstellungen mit einem Filter je Feld (workflow_captain_setting_<key>); Export und Import der Einstellungen als Datei mit Vorschau, Zurücksetzen je Reiter, Rückgängig für 30 Tage und „wp workflow-captain settings“; Wiederholungen und Kettentiefe einstellbar (1 bis 8), Aufbewahrung bis 180 Tage, Rollen als Empfänger der Betreiber-Nachrichten, Testmodus für die ganze Website, Länge des Änderungsprotokolls, „Daten beim Löschen des Plugins behalten“ (jetzt die Vorgabe), „Geheimnisse nur mit eigenem Schlüssel speichern“.
* Editor: Bausteine auf den Ablauf ziehen; „+ Gruppe“ im Bedingungsformular (eine Gruppenebene, höchstens 20 Regeln); Warnzeichen am Knoten bei fehlendem Provider, offenem Ausgang oder ungültigen Regeln; „Zuletzt ausgelöst“ im Zeitplan.

= 0.1.0 =
* Erster Stand des Consumers nach docs/SPEC-suite-events.md (Entwurf 1.0.0-draft.5).
