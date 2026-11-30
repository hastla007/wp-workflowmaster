<!-- Deutsche Fassung der readme.txt (Quelle für die Übersetzung de_DE auf translate.wordpress.org). Die ausgelieferte readme.txt ist englisch (Pflicht von WordPress.org seit 2025). -->
=== Workflow Captain ===
Contributors: captainsuite
Tags: automation, workflow, woocommerce, events
Requires at least: 7.0
Tested up to: 7.1
Requires PHP: 8.5
Stable tag: 0.2.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Automatisierungsbaukasten der Captain Suite: Ereignisse speichern, Workflows im visuellen Editor bauen und zuverlässig ausführen.

== Description ==

Workflow Captain verbindet Ereignisse aus den Plugins der Captain Suite mit Abläufen, die der Betreiber selbst baut.

**Ereignisse**

* speichert jedes Ereignis einmal je Website und erkennt Doppelte
* wiederholt bei vorübergehenden Fehlern nach einem festen Plan; fehlgeschlagene Ereignisse lassen sich im Admin gezielt erneut einreihen
* verhindert Schleifen zwischen Abläufen (Kausalkette, Tiefe höchstens 3)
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
* Zeitplan: täglich, wöchentlich oder monatlich zu einer Uhrzeit in der Zeitzone der Website. Ein verpasster Termin wird höchstens einmal nachgeholt.
* Eingehende Auslöser: Ein Add-on kann Auslöser mit festen, typisierten Feldern anmelden. Workflow Captain prüft jeden Aufruf noch einmal und speichert ihn wie jedes andere Ereignis. Die Annahme von außen (signierte Webhooks, n8n) gehört nicht zum kostenlosen Plugin.

**Captain Suite und eigene Connectoren (mit Workflow Captain Pro)**

* Pass Captain, Voucher Captain, Affiliate Captain und der Lizenzserver des Anbieters liefern ihre Ereignisse über Adapter, die mit dem Add-on Workflow Captain Pro kommen. Für ein Captain-Produkt braucht es außerdem dessen eigenes Pro-Add-on. Welche Versionen zusammenpassen, steht in der Kompatibilitätsmatrix (siehe FAQ).
* Eigene Connectoren sind eigene Plugins, die sich nach einem öffentlichen Vertrag anmelden. Sie laufen, wenn Workflow Captain Pro aktiv ist, und müssen unter „Eigene Connectoren“ freigegeben werden. Ihre eigene Lizenz prüft jeder Connector selbst.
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
2. Zeitplan als Auslöser: wöchentlich, mit den nächsten drei Terminen in der Zeitzone der Website.
3. Übersicht: Läufe der letzten 30 Tage, Entscheidungen, Fehler, Zustand des Workers, Providerstatus und Notfallpause.
4. Workflows mit letztem Lauf und den Fehlern der letzten 30 Tage.
5. Läufe mit Filtern nach Zustand und Zeitraum und mit Blättern.
6. Ein Lauf: Korrelation, Zeitleiste der Schritte, redigierte Ereignisdaten und Export ohne persönliche Daten.
7. Ereignisse eines Anbieters mit Filtern nach Zustand und Blättern.
8. Zeitpläne: Regel, nächster Termin und zuletzt ausgelöst.
9. Einstellungen „Status“: Schema, Datenbank-Aktualisierung, Worker und Protokoll der Eingriffe.

== Changelog ==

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
* Editor: Bausteine auf den Ablauf ziehen; „+ Gruppe“ im Bedingungsformular (eine Gruppenebene, höchstens 20 Regeln); Warnzeichen am Knoten bei fehlendem Provider, offenem Ausgang oder ungültigen Regeln; „Zuletzt ausgelöst“ im Zeitplan.

= 0.1.0 =
* Erster Stand des Consumers nach docs/SPEC-suite-events.md (Entwurf 1.0.0-draft.5).
