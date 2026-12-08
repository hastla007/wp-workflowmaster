# Optionen, Tabellen und Datenflächen

Stand: Plugin 0.3.x. Aufgaben WF-SET-01, WF-SET-14 und WF-SEO-01 in [`../TODO.md`](../TODO.md).

## Optionen (je Website, `autoload = no`; Ausnahme: fünf mit `autoload = yes`)

Autoloaded sind nur die fünf kleinen Optionen, die jede Anfrage liest, auch im Frontend: `workflow_captain_db_version`, `workflow_captain_emergency_pause`, `workflow_captain_settings`, `workflow_captain_adapters`, `workflow_captain_connectors_registered` (`Install::AUTOLOADED`; Schlussprüfung P6-3, Entscheidung der Inhaberin 30.11.2026, Ausnahme zu SET-WC-35). Eine Website, die von 0.2.0 aktualisiert wird, stellt sie beim ersten Aufruf im Admin, per Cron oder WP-CLI um (`Install::autoload_hot_options()`), ohne Schemawechsel. Alle übrigen Optionen bleiben `autoload = no`.

| Option | Inhalt | Standard | Geschrieben von | Gelöscht bei Deinstallation (nur mit `delete_data_on_uninstall`, SET-WC-05) |
|---|---|---|---|---|
| `workflow_captain_db_version` | Version des Datenbankschemas (ganze Zahl, steigt mit jeder Schemaänderung, unabhängig von der Plugin-Version) | `WORKFLOW_CAPTAIN_DB_VERSION` (derzeit `5`, `workflow-captain.php`) | `Install::create_tables()`, `Migrator` (nach jedem fertigen Schritt) | ja |
| `workflow_captain_settings` | Batchgröße, Parallelität, Nachholgrenze, Aufbewahrungsfristen, Ruhezeit und Tagesgrenze der Nachrichten, tägliche Hinweis-Mail | Register (`SettingsRegistry`, unten) | Einstellungsseite (`manage_workflow_captain`) | ja |
| `workflow_captain_emergency_pause` | Notfallpause: aktiv, seit, von Benutzer | aus | Übersicht, `wp workflow-captain pause` | ja |
| `workflow_captain_adapters` | Produkte, deren Adapter zuletzt angemeldet waren (für das Pausieren bei Wegfall, C-15) | leer | `Plugin::register_adapters()` | ja |
| `workflow_captain_audit` | letzte 50 (einstellbar 10–500, `audit_keep`) sicherheitsrelevante Änderungen: Zeit, Benutzer-ID, Art (Einstellungen, Rechte, Notfallpause), geänderte Schlüssel | leer | `Audit::record()` | ja |
| `workflow_captain_messages` | Absender (Name, Adresse), Antwortadresse und Fußzeile der Nachrichten aus Workflows (SET-WC-10); Absender und Antwortadresse für alle Nachrichten, die Fußzeile nur für Nachrichten an Kunden | leer = heutiges Verhalten | Einstellungen → Nachrichten | ja |
| `workflow_captain_notify` | Empfänger (bis zu zehn Adressen) und Arten der täglichen Hinweis-Mail | leer = Adresse der Website, alle Arten | Einstellungen → Benachrichtigungen | ja |
| `workflow_captain_settings_backup` | Stand vor der letzten Änderung durch Import, Zurücksetzen, WP-CLI `set`, Länderprofil oder Einrichtungsassistent (Zeit, Benutzer-ID, Quelle, Werte inkl. Empfänger, dazu `set`: je geschriebenem Feld ein Fingerabdruck (Schlüssel-Hash) des neuen Werts, damit „Rückgängig“ später geänderte Felder stehen lässt; die Datenschutz-Löschung entfernt den Fingerabdruck einer gelöschten Adresse). „Rückgängig“ stellt einmal wieder her und löscht die Sicherung; 30 Tage, danach von der täglichen Wartung gelöscht | leer | `SettingsTransfer::apply()` | ja |
| `workflow_captain_unsubscribe_key` | eigener Signaturschlüssel des Abmelde-Links dieser Website (64 Hex-Zeichen, nicht autoloaded) | wird beim ersten Abmelde-Link angelegt | `Unsubscribe::key()` | ja |
| `workflow_captain_setup` | Stand des Einrichtungsassistenten (SET-WC-27): `state` = `done` (abgeschlossen) oder `dismissed` (Hinweis ausgeblendet) und Zeitpunkt; ohne Benutzer-ID und ohne Adressen. Fehlt die Option, zeigen Übersicht und Plugin-Seite den Hinweis „Einrichtung starten“ | leer = Hinweis sichtbar | `SetupWizard::close()` (nur `manage_workflow_captain`, POST mit Nonce) | ja |
| `workflow_captain_rejected` | Zahl abgelehnter Umschläge und die letzten Regelcodes, nie Werte | leer | `Plugin::record_rejection()` | ja |
| `workflow_captain_connectors` | Freigabe eigener Connectoren durch den Betreiber: je Schlüssel `enabled` und die personenbezogenen Felder je Typ | leer = nichts freigegeben | Workflow Captain → Connectoren (`ConnectorsPage`) | ja |
| `workflow_captain_connectors_registered` | Schlüssel der Connectoren, die beim letzten Aufruf angemeldet waren (zum Pausieren offener Ereignisse eines weggefallenen Connectors, R-10.7) | leer | `Plugin` (Anmeldung der Connectoren) | ja |
| `workflow_captain_schedule_fired` | je Workflow-ID der Zeitpunkt, zu dem der Zeitplan zuletzt ausgelöst hat | leer | `Plugin` (Zeitpläne) | ja |
| `workflow_captain_maintenance_at` | Zeitpunkt der letzten täglichen Wartung (Unix-Zeit); der Worker holt sie nach, wenn sie über 25 Stunden alt ist | fehlt | `Plugin::run_maintenance()` | ja |
| `workflow_captain_upgrade_lock` | Sperre während eines Datenbank-Upgrades (Unix-Zeit des Beginns; gilt nach 600 Sekunden als verwaist) | fehlt (nur während des Upgrades) | `Migrator` | ja |
| `workflow_captain_log_detailed_since` | Beginn der ausführlichen Protokollstufe (fällt nach 7 Tagen zurück) | fehlt | `LogLevel` | ja |

### Register der Einstellungen (SET-WC-01)

`src/SettingsRegistry.php` ist die einzige Quelle für Option, Typ, Vorgabe, Bereich, Tab, Beschriftung, Hilfetext, Recht und Export-Regel. Jeder Wert lässt sich mit dem Filter `workflow_captain_setting_<feld>` setzen; der Filter gewinnt, das Ergebnis wird trotzdem gegen Typ und Bereich geprüft (ein Schalter nimmt auch `true`/`false`, Adressen auch eine Liste; ein Ergebnis vom falschen Typ lässt den gespeicherten Wert gelten). Formular und `wp workflow-captain settings get|list` zeigen den gespeicherten Wert und nennen den Wert des Filters daneben; Speichern schreibt nie den gefilterten Wert fest. Ändern darf nur `manage_workflow_captain`. Ein Test prüft, dass diese Tabelle jedes Feld des Registers nennt.

| Feld | Option | Typ | Vorgabe | Bereich | Tab | Export |
|---|---|---|---|---|---|---|
| `batch` | `workflow_captain_settings` | Zahl | 25 | 1–200 | Ausführung | ja |
| `max_site` | `workflow_captain_settings` | Zahl | 5 | 1–20 | Ausführung | ja |
| `max_workflow` | `workflow_captain_settings` | Zahl | 2 | 1–10 | Ausführung | ja |
| `catch_up_hours` | `workflow_captain_settings` | Zahl | 24 | 1–168 | Ausführung | ja |
| `max_seconds` | `workflow_captain_settings` | Zahl | 20 | 5–120 | Ausführung | ja |
| `test_mode` | `workflow_captain_settings` | Auswahl | 0 = aus (1 = Nachrichten umleiten, 2 = nichts ausführen) | 0–2 | Ausführung | nein (gilt nur für diese Installation; Konstante `WORKFLOW_CAPTAIN_TEST_MODE` hat Vorrang) |
| `retry_attempts` | `workflow_captain_settings` | Zahl | 8 | 1–8 | Ausführung | ja |
| `max_chain_depth` | `workflow_captain_settings` | Zahl | 3 | 1–8 | Ausführung | ja |
| `retention_finished` | `workflow_captain_settings` | Zahl (Tage) | 30 | 1–180 | Datenschutz & Aufbewahrung | ja |
| `retention_runs` | `workflow_captain_settings` | Zahl (Tage) | 30 | 1–180 | Datenschutz & Aufbewahrung | ja |
| `retention_stuck` | `workflow_captain_settings` | Zahl (Tage) | 90 | 1–180 | Datenschutz & Aufbewahrung | ja |
| `retention_tags_notes` | `workflow_captain_settings` | Zahl (Tage) | 0 = keine Frist (bisheriges Verhalten) | 0–180; >0: die tägliche Wartung löscht Markierungen und Notizen, die länger als so viele Tage bestehen (SET-WC-34) | Datenschutz & Aufbewahrung | ja |
| `require_own_key` | `workflow_captain_settings` | ja/nein | nein | – | Datenschutz & Aufbewahrung | nein (hängt an `wp-config.php` dieser Installation) |
| `audit_keep` | `workflow_captain_settings` | Zahl | 50 | 10–500 | Datenschutz & Aufbewahrung | ja |
| `delete_data_on_uninstall` | `workflow_captain_settings` | ja/nein | nein (Daten behalten, E-S6; einschalten nur mit dem Wort LÖSCHEN, LOESCHEN oder DELETE, im Formular und mit `--confirm` in WP-CLI, wie in allen Captain-Plugins, S10) | – | Datenschutz & Aufbewahrung | nein (gilt nur für diese Installation) |
| `quiet_hours_start` | `workflow_captain_settings` | Auswahl (volle Stunde) | −1 = aus | −1–23 | Nachrichten | ja |
| `quiet_hours_end` | `workflow_captain_settings` | Auswahl (volle Stunde) | −1 = aus | −1–23 (über Mitternacht erlaubt, z. B. 22–7) | Nachrichten | ja |
| `send_days` | `workflow_captain_settings` | Wochentage (Bitmaske, 1 = Montag … 64 = Sonntag; WP-CLI auch `1,2,3,4,5`) | 127 = alle | 1–127 | Nachrichten | ja |
| `daily_limit` | `workflow_captain_settings` | Zahl | 0 = keine Grenze | 0–20 je Kunde und Kalendertag | Nachrichten | ja |
| `daily_limit_action` | `workflow_captain_settings` | Auswahl | 0 = am nächsten Tag senden (1 = überspringen) | 0–1 | Nachrichten | ja |
| `log_level` | `workflow_captain_settings` | Auswahl | 0 = normal (1 = ausführlich) | 0–1; ausführlich fällt nach 7 Tagen von selbst zurück (Beginn in `workflow_captain_log_detailed_since`) | Ausführung | nein (vorübergehend, an die Installation gebunden) |
| `notify_daily` | `workflow_captain_settings` | ja/nein | ja | – | Benachrichtigungen | ja |
| `show_pro_hints` | `workflow_captain_settings` | ja/nein | ja | – | Allgemein | ja (graue Pro-Hinweiszeilen am Ende eines Reiters, nur Text; die Liste im Kern bleibt leer, bis eine Funktion verkauft wird, S5, SET-WC-02) |
| `sender_name` | `workflow_captain_messages` | Text | leer | bis 100 Zeichen | Nachrichten | ja |
| `sender_email` | `workflow_captain_messages` | Adresse | leer = Absender von WordPress bzw. des Mail-Plugins | eine Adresse | Nachrichten | nein (an die Installation gebunden) |
| `reply_to` | `workflow_captain_messages` | Adresse | leer = an den Absender | eine Adresse | Nachrichten | nein (an die Installation gebunden) |
| `message_footer` | `workflow_captain_messages` | Text (mehrzeilig) | leer = keine Fußzeile | bis 1000 Zeichen; Platzhalter `{site_name}`, `{site_url}`, `{privacy_policy_url}` | Nachrichten | ja |
| `timezone` | `workflow_captain_messages` | Zeitzone (IANA-Name) | leer = Zeitzone von WordPress | `DateTimeZone::listIdentifiers()` | Nachrichten | ja |
| `recipients` | `workflow_captain_notify` | Adressen | leer = Adresse der Website | bis 10 | Benachrichtigungen | nein (personenbezogen, an die Installation gebunden) |
| `notify_admin_roles` | `workflow_captain_notify` | Rollen | keine | bis 20 Rollen dieser Website | Benachrichtigungen | ja |
| `kinds` | `workflow_captain_notify` | Auswahl | alle sechs Arten | – | Benachrichtigungen | ja |

**Übertragen (SET-WC-11, -12, -23):** Einstellungen → Status → „Einstellungen übertragen“ und `wp workflow-captain settings list|get|set|export|import|reset|undo`. Der Export (Format 1) enthält nur Felder mit „Export: ja“, nie Empfänger-Adressen oder Geheimnisse; ein Import prüft jedes Feld streng (Fehler statt stiller Korrektur), zeigt zuerst die Änderungen und lehnt eine neuere Formatnummer ab. Speichern im Formular (beide Optionen, auch das erste Speichern einer Website), Import, Zurücksetzen (je Tab oder alles) und WP-CLI schreiben einen Eintrag ins Änderungsprotokoll (Adressen ohne Wert); Import, Zurücksetzen und WP-CLI sichern den vorigen Stand 30 Tage lang für einmaliges „Rückgängig“. Transient der Import-Vorschau: `workflow_captain_settings_import_{user}` (15 Minuten, ohne Adressen). Export, Import, Zurücksetzen und Rückgängig nehmen nur POST mit eigener Nonce und `manage_workflow_captain` an; die Deinstallation löscht auch die Transients `workflow_captain_*`.

**Länderprofile (SET-WC-17, S8/S9):** `src/CountryProfiles.php`, Schlüssel `DE`, `AT`, `CH`, `EU`, `OTHER`. Ein Profil ist nur ein Vorschlag mit Vorher/Nachher für `quiet_hours_start/_end`, `send_days`, `daily_limit`, `daily_limit_action`, `retention_*` und (DE/AT/CH) `timezone`; jeder Wert liegt im Bereich des Registers. Werte mit rechtlichem Gewicht tragen `checked = false` und werden als „ungeprüft – rechtliche Prüfung“ markiert und nie vorausgewählt; OTHER enthält die neutralen Standardwerte (alles aus) und ist insgesamt „nicht geprüft“. **Die Werte von DE, AT und CH sind Platzhalter und müssen vor dem Verkaufsstart rechtlich und steuerlich geprüft werden.** Übernommen werden nur die ausgewählten Werte, über denselben Weg wie der Import (strenge Prüfung je Feld, Sicherung für „Rückgängig“, Protokolleintrag `settings_profile`); bestehende Fristen bleiben, solange sie nicht ausgewählt werden. Oberfläche: Einstellungen → Status → „Länderprofil“ (Auswahl per GET nur als Vorschau, Übernahme per POST mit Nonce `workflow_captain_settings_profile` und `manage_workflow_captain`). WP-CLI: `wp workflow-captain settings profile <KEY>` zeigt den Vorschlag (Probelauf), `--apply=key1,key2` übernimmt genau diese Schlüssel, `--dry-run` schreibt auch mit `--apply` nichts.

**Einrichtungsassistent (SET-WC-27):** Workflow Captain → Einrichtung (`workflow-captain-setup`, nur `manage_workflow_captain`). Drei Schritte und eine Zusammenfassung, jeder Schritt überspringbar: (1) Länderprofil – derselbe Vorschlag mit Vorher/Nachher wie unter Einstellungen → Status, Werte mit rechtlichem Gewicht als „ungeprüft – rechtliche Prüfung“ markiert und nie vorausgewählt; (2) `sender_name`, `sender_email`, `reply_to`, `message_footer` (leer = heutiges Verhalten); (3) ein mitgeliefertes Rezept (`assets/recipes`, Kopien von `docs/recipes`). Zwischen den Schritten wird nichts gespeichert (die Auswahl reist im Formular mit, kein Transient); Abbrechen ändert nichts. Erst „Übernehmen“ in der Zusammenfassung (POST, Nonce `workflow_captain_setup_apply`) schreibt: die Einstellungen in einem Schritt über `SettingsTransfer::apply()` (strenge Prüfung je Feld, Sicherung für „Rückgängig“, Protokolleintrag `settings_setup`), das Rezept über `Transfer::import()` immer als Entwurf (Protokolleintrag `setup_recipe` mit Rezept und Workflow-ID), danach `workflow_captain_setup` = `done`. Ausblenden des Hinweises: POST mit Nonce `workflow_captain_setup_dismiss`. Ergebnis für die Anzeige danach: Transient `workflow_captain_setup_{user}` (300 Sekunden, nur Zahlen und Fehlercodes). Je Website (Multisite: jede Website hat ihre eigene Option).

Kurzlebige Transients je Benutzer (60 bis 300 Sekunden): `workflow_captain_notice_{user}` (Ergebnis von Speichern und Import) und `workflow_captain_dryrun_{user}` (letzter Testlauf mit Beispieldaten). Sie enthalten nur, was der Benutzer selbst eingegeben hat.

Transients von `InboundGuard` (nur wenn ein Add-on eingehende Aufrufe annimmt): `workflow_captain_in_{md5}` (gesehene Nonce, 600 Sekunden; ohne persistenten Objekt-Cache als Transient-Zeilenpaar mit einem atomaren INSERT angelegt) und `workflow_captain_rl_{md5}` (Zähler je Verbindung und Minute für das Kontingent und für Fehlversuche, 60 Sekunden). Sie enthalten keine Werte der Anfrage. Die Deinstallation löscht sie mit den übrigen Transients `workflow_captain_*`, dazu die früheren Namen `wfc_in_*` und `wfc_rl_*`.

Capabilities bei Aktivierung für Administratoren (`Install::CAPS`): `manage_workflow_captain`, `edit_workflows`, `activate_workflows`, `view_workflow_logs`, `retry_workflow_runs`, `manage_workflow_integrations` (eigene Connectoren freigeben). Andere Rollen bekommen Rechte nur über „Einstellungen → Rollen & Rechte“. Die Deinstallation entfernt die Rechte von allen Rollen.

## Tabellen (je Website unter `{prefix}workflow_captain_`)

| Tabelle | Inhalt | Personenbezug | Frist |
|---|---|---|---|
| `events` | gespeicherte Umschläge, Zustand, Versuche | `actor_user_id`, geleert sobald kein Lauf wartet | erledigt 30 Tage, `dead_letter`/`paused` 90 Tage (einstellbar 1–180 Tage) |
| `causes` | welcher Befehl welches Objekt erzeugt hat (R-7.12) | keiner | 7 Tage |
| `workflows` | Name, Zustand, Entwurf | keiner | bis zur Deinstallation; „Löschen“ archiviert |
| `versions` | unveränderliche veröffentlichte Graphen, `authorized_by_user_id` | Benutzer-ID des Veröffentlichenden | mit dem Workflow |
| `runs` | Lauf mit Kopie des Umschlags | `actor_user_id` | erledigte Läufe 30 Tage (eigene Frist, einstellbar 1–180 Tage), offene (auch wartende, `waiting`) bleiben |
| `steps` | Schritte, Sperrfrist, Buchung des Seiteneffekts, redigiertes Ergebnis; ein wartender Schritt (`waiting`) hat seine Frist in `due_at`, ohne Frist `9999-12-31 23:59:59` | keiner | mit dem Lauf |
| `tags`, `notes` | Markierungen und Notizen an Objekten | Objekt Benutzer (`subject_type = user`, Kennung = Benutzer-ID) oder Personenbezug, den der Betreiber in eine Notiz schreibt; die am Benutzer gehen in Auskunft und Löschung ein (auch bei gelöschtem Benutzer, R-12.5) | `retention_tags_notes`: 0 = bis zur Löschung (Vorgabe), sonst nach so vielen Tagen ab dem Setzen (tägliche Wartung, SET-WC-34) |
| `sends` | Zähler der Tagesgrenze (SET-WC-08): Kalendertag, Benutzer-ID, Zahl der Nachrichten | Benutzer-ID | 2 Tage (tägliche Wartung); Löscher und gelöschter Benutzer entfernen sie sofort |

## Änderungssemantik (WF-SET-14)

- Neue Standardwerte und geänderte Einstellungen ändern **keine** veröffentlichte Version und keinen laufenden Lauf. Läufe behalten Graph, Ereignis und `authorized_by_user_id` ihrer Version (WF-CORE-02).
- Grenzen der Ausführung (Batch, Parallelität, Nachholgrenze) gelten ab dem nächsten Worker-Durchlauf für alle Schritte.
- Ruhezeit, Sendetage und Tagesgrenze (SET-WC-07/-08) gelten für `notify.user` (Nachrichten an Kunden, Transaktion und Werbung) ab dem nächsten Schritt, auch in laufenden Läufen; Nachrichten an den Betreiber (`notify.admin`) werden nie zurückgehalten. Mails, die andere Plugins selbst versenden, gelten nicht als `notify.user`; die Gutschein-Mail von Voucher an die beschenkte Person bleibt nach Entscheidung der Inhaberin vom 24.11.2026 bewusst außerhalb (bezahlte Ware, Termin wählt der Käufer). Eine Nachricht außerhalb des Fensters wartet bis zum Beginn der nächsten erlaubten vollen Stunde (Zeitzone von Workflow Captain, siehe `timezone`; leer = Zeitzone der Website; Sommerzeit eingerechnet); kein Versuch wird gezählt, im Schrittprotokoll steht `deferred` mit Grund und Zeit. Über der Tagesgrenze wartet sie bis zum nächsten Kalendertag (und dessen Fenster) oder wird mit `skipped: daily_limit` übersprungen. Der Platz wird atomar in der Tabelle `sends` belegt; scheitert der Versand, wird er zurückgegeben.
- Eigene Zeitzone (SET-WC-22, `timezone`, leer = WordPress): gilt für Zeitpläne, Wartezeiten in Tagen, Ruhezeit, den Kalendertag der Tagesgrenze und die Anzeige der Zeiten im Admin (SET-WC-31; UTC steht weiter im `datetime`-Attribut und im Tooltip). Gespeichert wird weiter in UTC; eine Änderung wirkt ab dem nächsten Schritt bzw. Zeitplan-Durchlauf, schon geplante Fälligkeiten werden nicht umgerechnet. Datenschutz-Exporte und WP-CLI bleiben in UTC.
- Kürzere Aufbewahrungsfristen wirken bei der nächsten täglichen Wartung, auch auf ältere Einträge.
- Eine neue Plugin-Version ändert das Schema nur im Admin, per Cron oder per WP-CLI; ein neueres Schema bleibt nach einem Downgrade unberührt.

## Öffentliche und private Datenflächen (WF-SEO-01, -02, -03)

- Workflow Captain gibt auf öffentlichen Seiten nichts aus: keine Hooks an `wp_head`, `wp_footer`, `template_redirect`, Inhalt, Titel, Robots oder Sitemaps, keine Shortcodes, Rewrite-Regeln, eigenen Beitragstypen und keine REST-Routen. Ein Test in `tests/security-tests.php` sichert das ab.
- **Einzige öffentliche Adresse (S11, SET-WC-04):** der Abmelde-Link von Werbenachrichten, `wp-admin/admin-post.php?action=workflow_captain_unsubscribe&u=<Benutzer-ID>&t=<Signatur>` (`src/Unsubscribe.php`). Die Signatur ist ein HMAC-SHA256 mit dem eigenen Schlüssel der Website (Option `workflow_captain_unsubscribe_key`, 64 Hex-Zeichen, nicht autoloaded, beim ersten Gebrauch angelegt, bei der Deinstallation mit „alle Daten entfernen“ gelöscht); die Website-ID ist mitsigniert, im Netzwerk gilt der Link nur für Mitglieder der Website, und ein Wechsel der Salts macht verschickte Links nicht ungültig. Die Seite erscheint in der Sprache des Empfängers; ohne gültige Signatur antwortet die Adresse mit 400. Öffnen zeigt nur eine Schaltfläche, erst das POST meldet ab (auch das One-Click-POST nach RFC 8058). Antwort mit `X-Robots-Tag: noindex, nofollow`; kein Theme, keine weiteren Daten. Der Test in `tests/security-tests.php` lässt genau diese eine Aktion zu.
- Benutzer-Option `workflow_captain_unsubscribed` (Zeitpunkt in UTC; im Netzwerk je Website mit deren Präfix): Abmeldung von Werbenachrichten; bleibt bei der Deinstallation erhalten, außer „Beim Löschen des Plugins alle Daten entfernen“ ist an. Die Datenschutz-Auskunft nennt den Zeitpunkt; die Löschung behält den Vermerk und meldet ihn als „behalten“, sonst gingen wieder Werbenachrichten hinaus (R-9.7); er geht mit dem Benutzerkonto. *Aufbewahrung und Rechtsgrundlage: Rechtsprüfung.*
- **Textbaustein für die Datenschutzerklärung (SET-WC-34):** `src/Privacy/PolicyText.php` meldet über `wp_add_privacy_policy_content` (Hook `admin_init`, nur wenn die Funktion existiert) unter „Workflow Captain“ einen Vorschlag an (Einstellungen → Datenschutz → Leitfaden). Er beschreibt Ereignisse, Läufe/Protokolle, Markierungen und Notizen, Nachrichten und Zähler der Tagesgrenze (`sends`, nur bei Tagesgrenze > 0), Abmeldung, Hinweis-Mail und Änderungsprotokoll, Weitergabe (Hinweis auf Webhooks/n8n aus Erweiterungen) und Auskunft/Löschung; die Fristen setzt er aus den geltenden Einstellungen ein (`Privacy::days()`, dieselbe Quelle wie die Wartung). Er ist als „Vorschlag – vor Verwendung rechtlich prüfen lassen“ gekennzeichnet. *Wortlaut: Rechtsprüfung.*
- Alle Seiten liegen im Admin und verlangen die passende Capability; jede Aktion prüft zusätzlich eine Nonce.
- Ausgehende Daten gibt es nur als Nachrichten der Aktionen `notify.admin` und `notify.user` an Empfänger der eigenen Website. Ausgehende HTTP-Aufrufe macht der Kern nicht.
- Downloads (Diagnose, Export eines Workflows) liefert nur `admin-post.php` mit Capability und Nonce.
