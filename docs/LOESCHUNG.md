# Löschen und Anonymisieren über Kern-Plugins und Workflow Captain

Stand: 16.11.2026, nachgezogen am 08.12.2026 auf Plugin 0.3.0 (Fristen nach E-S7, Löschung bei `deleted_user`, Kontakt und Einwilligung nach F-13). Aufgabe „Anonymisierung/Löschung über Source- und Workflow-Logs abstimmen, ohne Geschäftsledger zu löschen“ in [`../TODO.md`](../TODO.md). Technische Einordnung, keine Rechtsberatung (Spezifikation, Abschnitt 12).

## Grundsatz

Jedes Plugin löscht nur, was es selbst gespeichert hat. Workflow Captain löscht **nie** Daten eines Kern-Plugins: keine Bestellungen, Rechnungen, Gutscheine, Provisionen, Auszahlungen oder Lizenzen. Diese Geschäftsbücher unterliegen Aufbewahrungspflichten und bleiben in der Verantwortung des jeweiligen Kerns.

## Wer hält was

| Ort | Personenbezug | Löschung bei „Persönliche Daten löschen“ (WordPress) | Frist |
|---|---|---|---|
| Kern-Plugin (Pass, Voucher, Affiliate, Lizenzserver, WooCommerce) | Namen, Adressen, E-Mail, Zahlungsdaten im eigenen Geschäftsbuch | eigener Löscher des Kerns; Geschäftsbuch nach Aufbewahrungsregeln | Regeln des Kerns |
| Workflow Captain – Ereignisse | `actor_user_id`, Kennungen im Gegenstand, Benutzer-IDs in Datenfeldern `…_user_id` | Löscher von Workflow Captain anonymisiert: Ist der Benutzer nur Auslöser, wird `actor_user_id` entfernt; ist er Gegenstand (`subject` vom Typ `user`) oder steht er in einem Datenfeld `…_user_id`, werden `actor_user_id` und `data` geleert, der Gegenstand bleibt (R-12.5) | erledigt 30 Tage, fehlgeschlagen und pausiert 90 Tage (Vorgaben); jede Frist einstellbar 1–180 Tage (`retention_finished`, `retention_stuck`; R-12.4, entschieden am 23.11.2026, E-S7 = F-04); offene Ereignisse nie |
| Workflow Captain – Läufe | Kopie des Umschlags mit `actor_user_id` und `data` | anonymisiert wie die Ereignisse (Kopie im Lauf) | 30 Tage nach Ende (Vorgabe), einstellbar 1–180 Tage (`retention_runs`); offene Läufe nie |
| Workflow Captain – Tageszähler der Nachrichten (Tabelle `sends`) | Benutzer-ID und Tag, für die Tagesgrenze je Empfänger (SET-WC-08) | gelöscht | 2 Tage |
| Workflow Captain – Markierungen, Notizen | Objekt Benutzer (`subject_type = user`) oder Personenbezug, den der Betreiber hineinschreibt | Markierungen und Notizen am Benutzer werden mit exportiert und gelöscht (auch bei gelöschtem Benutzer); Freitext an anderen Objekten erkennt das Plugin nicht; Platzhalter `{{data.…user_id}}` sind in Notizen nicht erlaubt (Veröffentlichen lehnt ab, ältere Versionen setzen sie leer, WF-AUD-K-13) | bis zur Löschung, oder einstellbar 1–180 Tage (`retention_tags_notes`, SET-WC-34) |
| Workflow Captain – Abmeldung von Werbenachrichten | Benutzer-Option `workflow_captain_unsubscribed` (Zeitpunkt) | wird exportiert; die Löschung behält sie und meldet sie als behalten (sonst gingen wieder Werbenachrichten hinaus, R-9.7) – Rechtsprüfung | mit dem Benutzerkonto |
| Workflow Captain – Einstellungen: Empfänger der Hinweis-Mail, Sicherung für „Rückgängig“ | E-Mail-Adressen | werden exportiert und entfernt (SET-WC-29) | Sicherung 30 Tage |
| Workflow Captain – Absender- und Antwortadresse der Nachrichten | E-Mail-Adresse, wenn sie zur Person gehört | wird exportiert; die Löschung behält sie als Betriebseinstellung und meldet sie als behalten (Entscheidung der Inhaberin 24.11.2026) | solange eingestellt |
| Workflow Captain Pro – Ausgangswarteschlange (Webhooks) | Umschlag mit Feldfilter, ohne Personendaten | nicht nötig: keine Personendaten | gesendet 7 Tage, fehlgeschlagen 30 Tage |
| Workflow Captain Pro – Netzwerkläufe | Elternlauf mit minimalem Umschlag, ohne `actor_user_id` | Export und Löschung je Website | Netzwerk-Aufbewahrung |
| Empfänger außerhalb (n8n, Webhook-Ziele) | was der Betreiber weitergibt (nur freigegebene Felder) | in der Verantwortung des Empfängers | – |

Auskunft (Export) zu Ereignissen und Läufen: Ist der Benutzer Gegenstand des Ereignisses oder steht er in einem Datenfeld `…user_id`, enthält der Export die Datenfelder, ohne die `…user_id`-Felder anderer Benutzer. War er nur Handelnder (`actor_user_id`, z. B. ein Admin ändert die Bestellung eines Kunden), enthält er nur Ereignistyp, Objekt, Zeit und Zustand, keine Daten Dritter (WF-AUD-K-12).

## Abläufe

1. **Benutzerkonto gelöscht** (`deleted_user`): Workflow Captain tut dasselbe wie sein Löscher: Ereignisse und Läufe werden anonymisiert (nur Auslöser: `actor_user_id` entfernt; Gegenstand oder Datenfeld `…_user_id`: auch `data` geleert), die Tageszähler (`sends`) sowie Markierungen und Notizen am Benutzer gelöscht. Der Abmeldevermerk geht mit dem Benutzerkonto. Der Kern entscheidet selbst über seine Daten.
2. **Partner in Affiliate Captain gelöscht** (`affiliate.affiliate.erased`): Workflow Captain leert Daten und Akteur aller gespeicherten Ereignisse zu diesem Partner (R-12.5). Provisionen und Auszahlungen im Kern bleiben.
3. **Löschanfrage über Werkzeuge → Persönliche Daten löschen**: WordPress ruft alle Löscher auf. Der von Workflow Captain meldet „anonymisiert“, nie „Geschäftsdaten gelöscht“.
4. **Workflow-Läufe einer gelöschten Bestellung**: Der Kern löscht oder anonymisiert die Bestellung nach seinen Regeln. Workflow Captain hält nur Kennungen; Läufe verfallen nach ihrer Frist.

## Was die Kerne liefern müssen

- Ereignisse ohne Namen, E-Mail, Adressen und Codes (Spezifikation Abschnitt 5) – erfüllt durch Positivlisten in den Adaptern.
- Lesefassaden ohne Personendaten – gebaut in Pass Captain, Voucher Captain und Lizenzserver (auf `main`, Spezifikation 3.1).
- Kontakt und Einwilligung (F-13, entschieden am 23.11.2026: je eine dokumentierte Lesefunktion, ab Werk aus): gebaut in Voucher Captain (`ContactService::contact()`, Option `vcap_contact_read_enabled`) und Pass Captain (`wpcap_get_ticket_details()` gibt die Adresse des Inhabers nur mit dem Recht `wpcap_read_holder_email` heraus und protokolliert sie; eine Angabe zur Einwilligung fehlt dort noch, [`SPEC-open-questions.md`](SPEC-open-questions.md), F-13). Der Empfänger wird zur Laufzeit gelesen und nicht gespeichert (R-5.6); Workflow Captain speichert keine Kontaktdaten.

## Offen

Rechtsprüfung der Fristen und Abläufe. Der Rahmen ist entschieden (E-S7 = F-04: Vorgaben 30/90/30 Tage, einstellbar 1–180); ob die Vorgaben passen und der Wortlaut der Datenschutzhinweise: [`RECHTSPRUEFUNG.md`](RECHTSPRUEFUNG.md).
