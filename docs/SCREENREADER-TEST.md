# Screenreader-Test Workflow Captain (kostenloser Kern)

Stand: 7.12.2026, Plugin 0.3.0. Dieses Protokoll ist für Menschen geschrieben, die einen Screenreader bedienen
können. Programmierkenntnisse braucht man nicht. Wer die Testseite vorbereitet (Abschnitt 1), braucht Zugang als
Administrator und einmal Zugriff auf die Dateien der Website (für eine Datei, siehe 1.4).

**Wofür:** Die Aufgaben SET-WC-37, WF-BUILDER-09, WF-SET-15 und SET-WC-26 in `TODO.md` warten nur noch auf einen
Test mit einem echten Screenreader. Alles, was eine Maschine prüfen kann, ist erledigt (siehe Abschnitt 0). Hier geht
es darum, **was der Screenreader tatsächlich sagt** und ob man die Seiten damit sicher bedienen kann.

**Dauer:**

| Teil | Wer | Dauer |
|---|---|---|
| Abschnitt 1: Vorbereitung der Testseite | einmal, Administrator | 15–20 Minuten |
| Abschnitt 2: Screenreader einrichten | einmal je Rechner | 5 Minuten |
| Abschnitt 4: Aufgaben mit dem ersten Screenreader (alle 26) | Testperson | 55–65 Minuten |
| Abschnitt 5: Gegenprobe mit dem zweiten Screenreader (nur Aufgaben mit ★) | Testperson | 15–20 Minuten |

Zusammen also etwa **75–90 Minuten** für eine Testperson. Pausen sind jederzeit möglich; jede Aufgabe steht für sich.

**Geprüfte Kombinationen** (mindestens die erste, möglichst beide):

- NVDA (Windows) mit Firefox oder Chrome
- VoiceOver (macOS) mit Safari

---

## 0. Was der automatische Test schon abdeckt

Das Skript `bin/e2e/a11y-audit.js` prüft jede Seite des Plugins (alle sieben Einstellungs-Tabs, alle Schritte der
Einrichtung, Workflowliste, Editor, Läufe, Laufansicht, Abmeldeseiten) auf Deutsch und Englisch, bei 1280 und 390 Pixel
Breite:

- mit axe-core nach WCAG 2.0 bis 2.2, Stufe A und AA (Beschriftungen, Kontraste, Rollen, Landmarken);
- mit der Tab-Taste: jedes Bedienelement ist erreichbar und zeigt einen sichtbaren Fokus.

**Nicht** prüfen kann das Skript: was ein Screenreader wirklich vorliest, in welcher Reihenfolge, ob eine Meldung
angesagt wird, ob der Fokus nach dem Neuladen an einer sinnvollen Stelle landet und ob die Bedienung des Editors mit
Screenreader-Tasten klappt. Genau das prüft dieses Protokoll.

---

## 1. Vorbereitung der Testseite (einmal, 15–20 Minuten)

Nur auf einer **Testseite**, nie auf einer echten Website: Abschnitt 1.4 sperrt Einstellungen, und mehrere Aufgaben ändern
Einstellungen.

### 1.1 WordPress und Plugin

1. WordPress ab Version 7.0 mit PHP 8.5 (Mindestanforderung des Plugins). WooCommerce ist **nicht** nötig.
2. Workflow Captain installieren und aktivieren.
3. **Einstellungen → Allgemein → Sprache der Website:** „Deutsch“. Speichern. Damit lädt WordPress die deutsche
   Sprachdatei. Danach dieselbe Einstellung einmal auf „Deutsch (Sie)“ stellen, speichern und wieder auf „Deutsch“
   zurück: so sind beide Sprachpakete installiert (für Aufgabe 26 und die Abmeldeseite in Aufgabe 24).

### 1.2 Benutzer

1. **Testperson:** eigener Benutzer mit der Rolle „Administrator“, z. B. `sr-admin`. Im Profil dieses Benutzers
   (**Benutzer → Profil → Sprache**) „Deutsch“ wählen.
2. **Empfänger für die Abmeldeseite:** Benutzer `sr-empfaenger` (genau dieser Name), Rolle „Abonnent“, eine beliebige
   Testadresse. Im Profil dieses Benutzers **Sprache: „Deutsch (Sie)“**. Die Abmeldeseite spricht dann „Sie“.

### 1.3 Testmodus

**Workflow Captain → Einstellungen → Ausführung → Testmodus:** „Nichts ausführen, nur protokollieren“ wählen und
„Änderungen speichern“. So entsteht ein Lauf, ohne dass eine E-Mail verschickt werden muss.

### 1.4 Testhilfe einspielen (Datei `screenreader-test-locks.php`)

Die Datei liegt im Quellcode des Plugins unter `bin/e2e/mu-plugins/screenreader-test-locks.php`. Sie ist **nicht** im
ausgelieferten Plugin enthalten (der Ordner `bin/` ist per `.gitattributes` vom Release-ZIP ausgeschlossen).

**Einspielen:** die Datei per FTP oder Dateimanager in den Ordner `wp-content/mu-plugins/` der Testseite kopieren
(den Ordner anlegen, wenn es ihn nicht gibt). Sie wirkt sofort, aktivieren muss man nichts.

Was sie tut (nur solange die Datei dort liegt):

| Einstellung | Tab | Zustand | Erwarteter Hinweis am Feld |
|---|---|---|---|
| Laufzeit je Worker-Durchlauf in Sekunden | Ausführung | **gesperrt**, es gilt 30 | „Dieser Wert ist gesperrt (von der Netzwerkverwaltung) und kann hier nicht geändert werden. Es gilt: „30“.“ |
| Absendername | Nachrichten, Einrichtung Schritt 2 | **gesperrt**, es gilt „Testshop (gesperrt)“ | „Dieser Wert ist gesperrt (von der Netzwerkverwaltung) und kann hier nicht geändert werden. Es gilt: „Testshop (gesperrt)“.“ |
| Nachholgrenze in Stunden | Ausführung | durch einen Filter auf 48 gesetzt, nicht gesperrt | „Festgelegt von der Netzwerkverwaltung auf „48“. Der Wert im Feld bleibt gespeichert; er gilt erst wieder, wenn diese Festlegung aufgehoben ist.“ |

Außerdem gibt es unter **Werkzeuge → Screenreader-Test** eine kleine Hilfsseite mit:

- den drei Abmelde-Links für `sr-empfaenger` (gültig, Testnachricht, ungültig) – für die Aufgaben 24 und 25;
- dem Knopf „30 Testeinträge schreiben“ – füllt das Änderungsprotokoll, damit es zwei Seiten hat (Aufgabe 13).

**Jetzt einmal „30 Testeinträge schreiben“ drücken.**

**Entfernen nach dem Test:** die Datei `wp-content/mu-plugins/screenreader-test-locks.php` wieder löschen. Die
Einstellungen zeigen dann sofort wieder ihre gespeicherten Werte; die Hilfsseite verschwindet. Die 30 Testeinträge
bleiben im Änderungsprotokoll, bis sie von neueren verdrängt werden (sie schaden nicht).

### 1.5 Test-Workflow und ein Lauf

1. **Workflow Captain → Workflows → Neu.** Der Editor zeigt einen fertigen Ablauf: Auslöser
   `wordpress.user.registered` → „Nachricht an Betreiber“ → „Ende“.
2. Ins Feld **Name** `SR-Test` eintragen, dann **„Prüfen und veröffentlichen“**. Erwartet: „Veröffentlicht. Neue
   Läufe nutzen diese Version; laufende behalten ihre.“
3. **Benutzer → Neu hinzufügen:** einen weiteren Benutzer anlegen (z. B. `sr-ausloeser`). Das löst den Workflow aus.
4. 1–2 Minuten warten und ein paar Admin-Seiten aufrufen (WP-Cron läuft nur bei Seitenaufrufen). Unter
   **Workflow Captain → Läufe** steht dann ein Lauf „Erfolgreich“. Wer WP-CLI hat: `wp workflow-captain process`.

### 1.6 Einrichtung nicht abschließen

Den Hinweis „Workflow Captain: Grundlagen einrichten“ **nicht** ausblenden und die Einrichtung nicht vorab
durchklicken – das macht die Testperson in Aufgabe 14–18.

---

## 2. Screenreader einrichten (5 Minuten)

### 2.1 NVDA (Windows) mit Firefox oder Chrome

- NVDA ab Version 2024.1, Sprache Deutsch. Browser aktuell.
- **Sehr hilfreich:** NVDA-Menü (NVDA+N) → Werkzeuge → **Sprachausgabe-Betrachter**. Das Fenster zeigt alles, was NVDA
  sagt, als Text. Daraus kann man die Ansage für die Notiz kopieren.
- **Lesemodus und Fokusmodus:** Auf Webseiten ist NVDA meist im Lesemodus; dann fangen Pfeiltasten und Buchstaben
  (H, K, B, C, …) NVDA ab. Im Editor (Aufgaben 19–21) muss man für Pfeiltasten, C und Entf in den **Fokusmodus**
  wechseln: **NVDA+Leertaste**. NVDA sagt dabei „Fokusmodus“ bzw. „Lesemodus“.

| Was | Taste |
|---|---|
| NVDA-Taste | Einfg (oder Feststelltaste, je nach Einstellung) |
| Sprache anhalten | Strg |
| Fenstertitel vorlesen | NVDA+T |
| Aktuelles Element erneut vorlesen | NVDA+Tab |
| Nächste/vorige Überschrift | H / Umschalt+H; Ebene 1–3: Tasten 1–3 |
| Nächste Landmarke (Bereich) | D / Umschalt+D |
| Liste aller Links, Überschriften, Landmarken, Formularfelder | NVDA+F7 |
| Nächstes Formularfeld / nächster Schalter / nächster Link | F / B / K |
| Nächste Tabelle; in der Tabelle von Zelle zu Zelle | T; Strg+Alt+Pfeiltasten |
| Nächstes Kontrollkästchen / Kombinationsfeld | X / C |
| Weiterlesen ab hier | NVDA+Pfeil runter |
| Lesemodus ↔ Fokusmodus | NVDA+Leertaste |
| Element aktivieren | Eingabetaste oder Leertaste |

### 2.2 VoiceOver (macOS) mit Safari

- macOS und Safari aktuell, Systemsprache Deutsch.
- **Safari → Einstellungen → Erweitert:** „Mit Tabulatortaste alle Objekte einer Webseite hervorheben“ (sinngemäß:
  „Drücke die Tabulatortaste, um jedes Objekt auf einer Webseite hervorzuheben“) **einschalten**. Ohne diese
  Einstellung springt die Tab-Taste in Safari über Links und Schaltflächen hinweg.
- **Systemeinstellungen → Tastatur:** „Tastaturnavigation“ einschalten.
- **Hilfreich:** VoiceOver-Dienstprogramm → Visuelles → **„Untertitelfeld anzeigen“**. Es zeigt die Ansagen als Text.
- **Schnellnavigation ausschalten** im Editor (Aufgaben 19–21): sonst fängt VoiceOver Pfeiltasten und Buchstaben ab.
  Umschalten mit Pfeil links + Pfeil rechts gleichzeitig; Einzeltasten-Schnellnavigation mit VO+Q. Einzelne Taste
  an die Seite durchreichen: VO+Tab, dann die Taste.

| Was | Taste (VO = ctrl+option) |
|---|---|
| VoiceOver an/aus | cmd+F5 |
| Sprache anhalten | ctrl |
| Fenstertitel vorlesen | VO+F2 |
| Weiter / zurück | VO+Pfeil rechts / VO+Pfeil links |
| Rotor (Überschriften, Links, Landmarken, Formularfelder) | VO+U, dann Pfeil links/rechts für die Liste |
| Nächste Überschrift | VO+cmd+H |
| Element aktivieren | VO+Leertaste |
| In eine Tabelle oder Gruppe hinein / heraus | VO+Umschalt+Pfeil runter / VO+Umschalt+Pfeil hoch |
| Nächstes Formularfeld | VO+cmd+J |
| Ab hier vorlesen | VO+A |

### 2.3 Hinweis zu Ansagen

Die Wörter, mit denen ein Screenreader Rollen und Zustände benennt, unterscheiden sich je Screenreader und Version.
In diesem Protokoll steht deshalb meist **sinngemäß**, z. B.:

| Code | NVDA sagt etwa | VoiceOver sagt etwa |
|---|---|---|
| `aria-current="page"` | „aktuelle Seite“ | „aktuelle Seite“ |
| `aria-current="step"` | „aktueller Schritt“ | „aktueller Schritt“ |
| `aria-invalid="true"` | „ungültige Eingabe“ | „ungültige Daten“ |
| deaktiviertes Feld | „nicht verfügbar“ | „gedimmt“ |
| `readonly` | „schreibgeschützt“ | „schreibgeschützt“ |
| Zahlenfeld | „Drehfeld“ | „Wertänderer“ o. ä. |

**Wichtig sind die Texte des Plugins** (in „Anführungszeichen“), nicht das genaue Rollenwort. Ein Fehler ist es, wenn
ein Text fehlt, an der falschen Stelle kommt, doppelt und störend kommt, falsch ausgesprochen wird oder wenn man nicht
weiß, wo man ist.

---

## 3. So tragen Sie Ergebnisse ein

Unter jeder Aufgabe steht eine kleine Tabelle. Je Kombination ein Kreuz bei **ok** oder **Problem**, bei Problem eine
kurze Notiz: Was wurde gesagt (am besten aus dem Sprachausgabe-Betrachter bzw. Untertitelfeld kopiert), was fehlte,
wie schlimm ist es (stört nur / kostet Zeit / man kommt nicht weiter). Nicht getestet: Feld leer lassen und
„nicht getestet“ notieren.

Aufgaben mit **★** sind die Kernaufgaben für die Gegenprobe mit dem zweiten Screenreader (Abschnitt 5).

Bei jeder Aufgabe steht in Klammern, zu welchem TODO-Punkt sie gehört. „Erwartet“ beschreibt, was der Code vorsieht;
Texte stammen aus `languages/workflow-captain-de_DE.po` (du) bzw. `-de_DE_formal.po` (Sie).

---

## 4. Aufgaben

### A. Orientierung

#### Aufgabe 1 ★ – Seite, Überschrift, Landmarken (WF-SET-15, SET-WC-37)

1. **Workflow Captain → Einstellungen** öffnen (Tab „Allgemein“).
2. Fenstertitel vorlesen lassen (NVDA+T bzw. VO+F2).
3. Landmarken durchgehen (D bzw. Rotor „Orientierungspunkte“), dann Überschriften (H bzw. Rotor „Überschriften“).

**Erwartet:**

- Fenstertitel: „Allgemein ‹ Einstellungen ‹ *Name der Website* — WordPress“.
- Landmarken u. a.: Hauptmenü von WordPress, der Hauptbereich (main) und eine Navigation **„Bereiche der
  Einstellungen“** (die Tab-Leiste).
- Überschrift Ebene 1: „Einstellungen“.
- Im Tab „Allgemein“: Tabelle mit „Zeitzone“, „Datumsformat“, „Speicherung“; Link „Zeitzone und Datumsformat in
  WordPress ändern“; Kontrollkästchen „Pro-Hinweise zeigen“ mit Hilfetext („Zeigt eine graue Textzeile …“).

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome (welcher?) | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 2 ★ – Tab-Leiste und aktueller Tab (WF-SET-15, SET-WC-37)

1. Mit Tab bzw. K in die Tab-Leiste gehen und alle sieben Einträge anhören.
2. „Ausführung“ aktivieren. Nach dem Neuladen wieder in die Tab-Leiste gehen.
3. Fenstertitel vorlesen lassen.

**Erwartet:**

- Sieben Links in dieser Reihenfolge: „Allgemein“, „Ausführung“, „Nachrichten“, „Benachrichtigungen“,
  „Datenschutz & Aufbewahrung“, „Rollen & Rechte“, „Status“. Das „&“ wird als „und“ oder „Und-Zeichen“ gesprochen.
- Der geöffnete Tab wird als **„aktuelle Seite“** angesagt (nach Schritt 2 bei „Ausführung“, nicht mehr bei
  „Allgemein“).
- Fenstertitel nach Schritt 2: „Ausführung ‹ Einstellungen ‹ …“.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

### B. Einstellungen

#### Aufgabe 3 ★ – Felder mit Hilfetext im Tab „Ausführung“ (SET-WC-26, WF-SET-15)

1. Im Tab „Ausführung“ mit **Tab** von Feld zu Feld gehen (nicht mit Pfeiltasten lesen).

**Erwartet** – beim Ankommen in jedem Feld zuerst die Beschriftung, dann Feldart und Wert, dann der Hilfetext:

- „Ereignisse und Schritte je Worker-Durchlauf“, Zahlenfeld, 25, „Mehr je Durchlauf arbeitet einen Rückstau schneller
  ab, macht aber jeden Durchlauf länger. Bei wenig Speicher oder kurzen Laufzeiten des Hosters kleiner wählen. Erlaubt:
  1 bis 200. Standard: 25.“
- „Höchstens gleichzeitig laufende Schritte auf dieser Website“, 5, „Schützt den Server, wenn viele Ereignisse auf
  einmal kommen. Weitere Schritte warten, bis ein Platz frei wird. Erlaubt: 1 bis 20. Standard: 5.“
- „Höchstens gleichzeitig laufende Schritte je Workflow“, 2, „Verhindert, dass ein einzelner Workflow alle Plätze
  belegt; die anderen kommen weiter dran. Erlaubt: 1 bis 10. Standard: 2.“
- „Nachholgrenze in Stunden“, 24, Hilfetext „Ein Schritt, der länger überfällig ist …“. **Zusätzlich gewünscht:** der
  Hinweis „Festgelegt von der Netzwerkverwaltung auf „48“. …“ (siehe Aufgabe 4).
- Danach springt Tab **über** „Laufzeit je Worker-Durchlauf in Sekunden“ hinweg (gesperrt, siehe Aufgabe 4) zu
  „Testmodus“, Kombinationsfeld, „Nichts ausführen, nur protokollieren“, Hilfetext „Für Testumgebungen und zum
  Ausprobieren. …“.
- Weiter: „Wiederholungen nach einem vorübergehenden Fehler“, „Schrittprotokoll“, „Höchste Tiefe einer Kette von
  Workflows“, dann die Knöpfe „Änderungen speichern“ und „Standardwerte dieses Tabs“.
- Darunter Überschrift Ebene 2 „So läuft die Ausführung“ mit drei Absätzen.

Bitte notieren: Ist der Hilfetext jeweils zu lang zum Zuhören? Wird „Erlaubt: 1 bis 200. Standard: 25.“ verständlich
gesprochen?

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 4 ★ – Gesperrtes und festgelegtes Feld (SET-WC-37, WF-SET-15)

Voraussetzung: Testhilfe aus 1.4 ist eingespielt.

1. Im Tab „Ausführung“ im **Lesemodus** (NVDA) bzw. mit VO+Pfeil rechts zu „Laufzeit je Worker-Durchlauf in Sekunden“
   lesen.
2. Ebenso den Absatz unter „Nachholgrenze in Stunden“ lesen.
3. Mit Tab auf „Nachholgrenze in Stunden“ gehen und hören, ob der Hinweis zur Festlegung mitgesagt wird.

**Erwartet:**

- Gesperrtes Feld: Beschriftung, „nicht verfügbar“ bzw. „gedimmt“, gespeicherter Wert (20), Hilfetext, danach
  **„Dieser Wert ist gesperrt (von der Netzwerkverwaltung) und kann hier nicht geändert werden. Es gilt: „30“.“**
  Man muss verstehen können, dass hier 30 gilt, obwohl im Feld 20 steht.
- Mit Tab ist das gesperrte Feld nicht erreichbar (so gebaut). Notieren, ob man beim Durchtabben merkt, dass hier ein
  Feld fehlt.
- Festgelegtes Feld: unter dem Feld der Absatz „Festgelegt von der Netzwerkverwaltung auf „48“. Der Wert im Feld bleibt
  gespeichert; er gilt erst wieder, wenn diese Festlegung aufgehoben ist.“ Notieren, ob er auch beim **Tab** ins Feld
  gesagt wird (vermutlich nicht, siehe Befund F2 am Ende).

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 5 – Fehler, den der Browser meldet (WF-SET-15)

1. Im Tab „Ausführung“ in „Höchstens gleichzeitig laufende Schritte je Workflow“ den Wert `50` eintragen.
2. „Änderungen speichern“ aktivieren.

**Erwartet:** Die Seite wird **nicht** abgeschickt. Der Fokus springt ins Feld, der Browser sagt seine eigene Meldung
(Text kommt vom Browser, nicht vom Plugin), z. B. Firefox „Bitte wählen Sie einen Wert, der nicht größer ist als 10.“
oder Chrome „Der Wert muss kleiner oder gleich 10 sein.“ Danach den Wert auf `3` ändern (nicht zurück auf 2 – Aufgabe 11
braucht eine Änderung).

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 6 ★ – Speichern und Erfolgsmeldung (WF-SET-15)

1. Mit dem Wert `3` aus Aufgabe 5 „Änderungen speichern“ aktivieren.

**Erwartet:** Die Seite lädt neu. Der Fokus steht **auf der Meldung** „Einstellungen gespeichert.“ und sie wird sofort
vorgelesen, ohne dass man suchen muss. Danach mit Tab weiter: man landet in der Tab-Leiste oder den Feldern, nicht
irgendwo am Seitenende.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 7 ★ – Fehler vom Server: Fehlermeldung vor dem Hilfetext (SET-WC-37, SET-WC-26, WF-SET-15)

1. Tab „Nachrichten“ öffnen. In der Gruppe „Sendetage“ **alle sieben Tage abwählen** (Montag … Sonntag).
2. Den ersten Knopf „Änderungen speichern“ (unter „Nachrichten je Kunde und Tag“ / „Wenn das Limit erreicht ist“)
   aktivieren.

**Erwartet:**

- Oben eine Fehlermeldung „Wähle mindestens einen Sendetag. Die Tage wurden nicht geändert.“
- Der Fokus steht **auf der Gruppe „Sendetage“**. Angesagt werden der Name der Gruppe, „ungültig“ (wenn der
  Screenreader es bei Gruppen sagt), dann **zuerst die Fehlermeldung**, **danach** der Hilfetext „An anderen Tagen
  warten Nachrichten an Kunden bis zum nächsten Sendetag. Mindestens ein Tag.“
- Die Tage sind wieder angehakt (es wurde nichts geändert).

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 8 – Absender: ungültige Adresse und gesperrter Absendername (SET-WC-37, WF-SET-15)

1. Im Tab „Nachrichten“ zur Überschrift „Absender, Fußzeile und Zeitzone“ springen.
2. Das Feld „Absendername“ lesen (gesperrt).
3. In „Absenderadresse“ `test@localhost` eintragen (der Browser lässt das durch, der Server nicht) und den zweiten
   Knopf „Änderungen speichern“ aktivieren.

**Erwartet:**

- „Absendername“: „nicht verfügbar“, danach Hilfetext „Name, der als Absender von Nachrichten aus Workflows erscheint.
  Gilt zusammen mit der Absenderadresse.“ und „Dieser Wert ist gesperrt (von der Netzwerkverwaltung) und kann hier
  nicht geändert werden. Es gilt: „Testshop (gesperrt)“.“
- Nach dem Speichern steht der Fokus im Feld „Absenderadresse“: Beschriftung, „ungültig“, Wert, dann **„„test@localhost“
  ist keine gültige E-Mail-Adresse und wurde nicht gespeichert.“**, dann der Hilfetext („Leer: der Absender, den
  WordPress oder dein Mail-Plugin setzt …“).
- Danach das Feld leeren und speichern, damit kein Fehler stehen bleibt.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 9 – Benachrichtigungen: Empfänger, Gruppen, Testnachricht (WF-SET-15)

1. Tab „Benachrichtigungen“. In „Empfänger“ `keine-adresse` eintragen, unter „Empfänger und Arten“ „Änderungen
   speichern“.
2. Die Gruppen „Arten“ und „Rollen als Empfänger von „Nachricht an Betreiber““ mit Tab durchgehen.
3. „Testnachricht senden“ aktivieren.

**Erwartet:**

- Nach 1: Fokus im Feld „Empfänger“, „ungültig“, dann „Nicht gespeichert (ungültig oder mehr als zehn Adressen):
  keine-adresse. Die übrigen Adressen wurden gespeichert.“, dann der Hilfetext „Bis zu zehn Adressen, durch Komma
  getrennt. Leer: die Adresse der Website. Derzeit ist das …“.
- Nach 2: Beim ersten Kästchen jeder Gruppe wird der Gruppenname mitgesagt („Arten“ bzw. „Rollen als Empfänger …“),
  z. B. „Läufe, die eine Entscheidung brauchen, Kontrollkästchen, aktiviert“.
- Nach 3: Fokus auf der Meldung „Testnachricht übergeben. Kommt sie nicht an, prüf den Mailversand der Website.“ (oder
  der Fehlermeldung, wenn die Testseite keine Mails verschicken kann – beides ist für diesen Test ok).
- Danach „Empfänger“ leeren und speichern.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 10 – Datenschutz: Bestätigungswort und Rollen-Tabelle (SET-WC-37, WF-SET-15)

1. Tab „Datenschutz & Aufbewahrung“. Die Felder mit Tab durchgehen.
2. „Beim Löschen des Plugins alle Daten entfernen“ ankreuzen, **ohne** etwas in „Zum Einschalten LÖSCHEN eintragen:“ zu
   schreiben, und speichern. **Nicht** LÖSCHEN eintragen.
3. Tab „Rollen & Rechte“: in die Tabelle gehen und ein paar Kästchen anhören. Dann „Änderungen speichern“ ohne
   Änderung.

**Erwartet:**

- Nach 2: Fokus auf dem Kästchen, „ungültig“, Meldung „„Beim Löschen des Plugins alle Daten entfernen“ wurde nicht
  eingeschaltet: Bitte zur Bestätigung LÖSCHEN eintragen.“ Das Kästchen ist wieder leer. Notieren, wie „LÖSCHEN“
  gesprochen wird (als Wort oder buchstabiert).
- Nach 3: Jedes Kästchen nennt **Recht und Rolle**, z. B. „Läufe und Ereignisse ansehen – Redakteur,
  Kontrollkästchen, nicht aktiviert“. Bei „Administrator“: „nicht verfügbar“. Unter der Tabelle: „Administratoren
  haben immer alle Rechte. …“. Nach dem Speichern Fokus auf „Keine Rechte geändert.“
- Notieren, ob die Tabelle selbst einen Namen hat, wenn man mit T hineinspringt (vermutlich nicht, Befund F4).

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 11 ★ – Bestätigungsdialoge, Zurücksetzen und Rückgängig (SET-WC-37, WF-SET-15)

1. Tab „Ausführung“: „Standardwerte dieses Tabs“ aktivieren.
2. Im Dialog **„Abbrechen“** wählen. Noch einmal, diesmal **„OK“**.
3. Ohne zu speichern auf den Tab „Status“ wechseln. Im Dialog des Browsers „Auf Seite bleiben“ / „Abbrechen“ wählen,
   dann die Seite neu laden lassen bzw. „Verlassen“ wählen.
4. Tab „Status“, Überschrift Ebene 3 „Zurücksetzen“: Bereich „Ausführung“ wählen, „Auf Standard setzen“, im Dialog „OK“.
5. Den Knopf „Rückgängig: Stand vom … wiederherstellen“ aktivieren, im Dialog „OK“.

**Erwartet:**

- Nach 1: Dialog mit dem Text „Alle Felder dieses Tabs auf die Standardwerte setzen? Gespeichert wird erst mit
  „Änderungen speichern“.“ und den Knöpfen OK/Abbrechen.
- Nach 2 (OK): Der Fokus steht im ersten Feld „Ereignisse und Schritte je Worker-Durchlauf“. Es gibt keine eigene
  Ansage „zurückgesetzt“ – notieren, ob das fehlt.
- Nach 3: Der Browser fragt nach ungespeicherten Änderungen (Text vom Browser, z. B. „Diese Seite verlassen? …“). Der
  Text des Plugins erscheint hier nicht, das ist normal.
- Nach 4: Dialog „Die Einstellungen des gewählten Bereichs auf die Standardwerte setzen? Rückgängig ist 30 Tage lang
  möglich, bis zum nächsten Import oder Zurücksetzen.“ Nach dem Neuladen Fokus auf der Meldung „1 Einstellung auf
  Standard gesetzt. Rückgängig ist 30 Tage lang möglich, …“ (Zahl kann abweichen).
- Der neue Knopf heißt „Rückgängig: Stand vom *Datum Uhrzeit* wiederherstellen“; Datum und Uhrzeit werden verständlich
  gesprochen. Gegebenenfalls darunter: „Rückgängig behält den aktuellen Wert von: … (seitdem erneut geändert oder
  gesperrt).“
- Nach 5: Dialog „Die damals geänderten Einstellungen auf den Stand vom … zurücksetzen? Seitdem erneut geänderte
  Einstellungen behalten ihren aktuellen Wert. Danach gibt es kein weiteres Rückgängig.“ Danach Fokus auf „1
  Einstellung wiederhergestellt.“

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 12 – Import-Vorschau und Länderprofil (SET-WC-37)

1. Tab „Status“, Überschrift „Einstellungen übertragen“: „Einstellungen exportieren“ (Datei wird gespeichert).
2. Im Tab „Ausführung“ „Höchstens gleichzeitig laufende Schritte je Workflow“ auf `4` setzen und speichern.
3. Tab „Status“: „Datei mit Einstellungen“ – die Datei aus 1 wählen, „Vorschau anzeigen“.
4. In der Vorschau „Verwerfen“ aktivieren.
5. Unter „Länderprofil“: Profil „Deutschland (DE)“ wählen, „Vorschlag anzeigen“. **Nicht** übernehmen.

**Erwartet:**

- Nach 3: Fokus **im Bereich „Vorschau des Imports“**; Tabelle „Änderungen durch den Import“ mit Spalten „Einstellung“,
  „Bisher“, „Neu“ und einer Zeile „Höchstens gleichzeitig laufende Schritte je Workflow max_workflow“, 4 → 3 (bzw. der
  Wert aus der Datei). Knöpfe „Übernehmen“ und „Verwerfen“.
- Nach 4: Fokus auf „Import verworfen. Nichts wurde geändert.“
- Nach 5: Ein Bereich „Vorschlag des Profils Deutschland“ mit Tabelle „Vorgeschlagene Änderungen des Länderprofils“:
  Spalten „Übernehmen“, „Einstellung“, „Aktuell“, „Vorgeschlagen“, „Prüfung“. Jedes Kästchen trägt den Namen der
  Einstellung; Werte mit rechtlichem Gewicht tragen „ungeprüft – rechtliche Prüfung“. **Notieren, wo der Fokus nach
  dem Neuladen steht** und wie lange man braucht, um den Vorschlag zu finden (vermutlich Seitenanfang, Befund F3).

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 13 ★ – Änderungsprotokoll blättern (SET-WC-37, WF-SET-15)

Voraussetzung: „30 Testeinträge schreiben“ aus 1.4 wurde gedrückt.

1. Tab „Status“, zur Überschrift „Letzte sicherheitsrelevante Änderungen“ springen.
2. Mit T in die Tabelle, eine Zeile von links nach rechts lesen.
3. Unter der Tabelle die Navigation „Seiten des Änderungsprotokolls“ finden, „Ältere Einträge“ aktivieren.
4. Auf Seite 2 „Neuere Einträge“ aktivieren.

**Erwartet:**

- Tabelle mit dem Namen „Letzte sicherheitsrelevante Änderungen“, Spalten „Zeit (*Zeitzone*)“, „Benutzer“, „Änderung“,
  „Einzelheiten“; beim Wechsel der Zelle wird die Spaltenüberschrift genannt. Beispielzeile: „Einstellungen geändert“,
  „Höchstens gleichzeitig laufende Schritte auf dieser Website: 5 → 6“.
- Navigation „Seiten des Änderungsprotokolls“: „Seite 1 von 2“ (aktuelle Seite), Link „Ältere Einträge“.
- Nach 3 lädt die Seite neu und springt zur Überschrift „Letzte sicherheitsrelevante Änderungen“; der Screenreader liest
  von dort (nicht vom Seitenanfang). „Seite 2 von 2“, Link „Neuere Einträge“.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

### C. Einrichtung (Setup-Assistent)

#### Aufgabe 14 ★ – Start und Schrittanzeige (WF-SET-15, SET-WC-37)

1. **Workflow Captain → Einrichtung** öffnen.
2. Fenstertitel vorlesen lassen, dann die Liste der Schritte lesen.

**Erwartet:** Fenstertitel „Länderprofil ‹ Einrichtung ‹ …“. Überschrift 1 „Einrichtung“. Eine nummerierte Liste mit
4 Einträgen: „Länderprofil“ (**aktueller Schritt**), „Absender und Fußzeile“, „Erstes Rezept“, „Zusammenfassung“.
Überschrift 2 „Länderprofil“, Kombinationsfeld „Profil“ mit „– kein Profil –“, Knopf „Vorschlag anzeigen“. Unten
Knöpfe „Weiter“ und „Schritt überspringen“ und der Link „Einrichtung abbrechen – nichts wird geändert“.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 15 – Länderprofil wählen (WF-SET-15)

1. Profil „Deutschland (DE)“ wählen, „Vorschlag anzeigen“.
2. Den Vorschlag lesen, ein Kästchen an- und wieder abwählen. Dann „Weiter“.

**Erwartet:** Bereich „Vorschlag des Profils Deutschland“ mit Tabelle „Vorgeschlagene Änderungen des Länderprofils“
(wie Aufgabe 12). Unter der Tabelle: „Ausgewählte Werte werden erst übernommen, wenn du am Ende die Zusammenfassung
bestätigst. Beginn und Ende der Ruhezeit werden nur zusammen übernommen.“ Notieren, wo der Fokus nach „Vorschlag
anzeigen“ steht. Nach „Weiter“: Fenstertitel „Absender und Fußzeile ‹ Einrichtung ‹ …“, aktueller Schritt „Absender und
Fußzeile“.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 16 – Schritt 2: gesperrtes Feld, Browserprüfung, Zurück und Überspringen (WF-SET-15)

1. Das Feld „Absendername“ anhören.
2. In „Absenderadresse“ `kein-at-zeichen` eintragen und „Weiter“ aktivieren.
3. Ohne das Feld zu korrigieren „Zurück“ aktivieren. Dann wieder „Weiter“ bis Schritt 2.

**Erwartet:**

- Nach 1: „Absendername“, Eingabefeld, **schreibgeschützt**, „Testshop (gesperrt)“, Hilfetext „Name, der als Absender …“
  und „Dieser Wert ist gesperrt (von der Netzwerkverwaltung) …“.
- Nach 2: Der Browser hält das Formular an und sagt seine Meldung (z. B. „Bitte geben Sie eine E-Mail-Adresse ein.“ bzw.
  „Fügen Sie der E-Mail-Adresse ein „@“ hinzu. …“); Fokus im Feld.
- Nach 3: „Zurück“ funktioniert **trotz** der ungültigen Adresse, man ist wieder bei „Länderprofil“ (aktueller
  Schritt). Nach „Weiter“ steht `kein-at-zeichen` noch im Feld.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 17 ★ – Fehlerübersicht mit Fokus (WF-SET-15)

1. In Schritt 2 „Absenderadresse“ auf `test@localhost` ändern, „Weiter“.
2. Den Link in der Fehlerübersicht aktivieren.
3. Das Feld leeren, „Weiter“.

**Erwartet:**

- Nach 1: Man bleibt in Schritt 2. **Sofort** wird ein Kasten angesagt: „Bitte Folgendes korrigieren:“ mit dem Link
  „Absenderadresse: ungültige Adresse“; der Fokus steht auf diesem Kasten. Notieren, ob die Ansage **doppelt** kommt
  (einmal als Meldung, einmal durch den Fokus) und ob das stört.
- Nach 2: Der Fokus (oder bei VoiceOver der Cursor) steht im Feld „Absenderadresse“: „ungültig“, „test@localhost“,
  **zuerst** „ungültige Adresse“, **dann** der Hilfetext. Notieren, ob man direkt tippen kann oder erst noch Tab
  drücken muss.
- Nach 3: Schritt „Erstes Rezept“.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 18 – Rezept, Zusammenfassung, Abschluss (WF-SET-15)

1. In „Erstes Rezept“ die Optionsfelder anhören, „Kein Rezept“ wählen, „Weiter“.
2. Die Zusammenfassung lesen, dann „Übernehmen und Einrichtung abschließen“.

**Erwartet:**

- Nach 1: Gruppe „Erstes Rezept“ mit Optionsfeldern („Kein Rezept“ und die Rezeptnamen, jeweils mit „verfügbar“ oder
  „nicht verfügbar – …“). Absatz „Ein Rezept wird als Entwurf angelegt und läuft nie von selbst. Prüf es, starte einen
  Testlauf und veröffentliche es dann.“
- Nach 2: Überschrift „Zusammenfassung“, Tabelle „Änderungen der Einrichtung“ mit „Einstellung“, „Aktuell“, „Neu“,
  „Prüfung“; „Es wird kein Rezept angelegt.“ (bzw. der Satz mit dem Rezeptnamen). Knopf „Übernehmen und Einrichtung abschließen“, dazu
  „Zurück“.
- Nach dem Abschließen: „Die Einrichtung ist abgeschlossen.“, Liste „… Einstellungen geändert.“, Link „Einstellungen →
  Status (Rückgängig, Änderungsprotokoll)“. Notieren, ob die Meldung von selbst angesagt wird.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

### D. Workflow-Editor

Für diese Aufgaben NVDA in den **Fokusmodus** (NVDA+Leertaste) bzw. bei VoiceOver die **Schnellnavigation aus**
(Abschnitt 2), sobald der Fokus auf einem Knoten steht.

#### Aufgabe 19 ★ – Editor öffnen, Werkzeugleiste, Knoten wählen (WF-BUILDER-09)

1. **Workflow Captain → Workflows**: Tabelle „Workflows, neueste zuerst“, Link „SR-Test“ aktivieren.
2. Fenstertitel vorlesen lassen. Mit Tab zur Werkzeugleiste gehen, dort mit **Pfeil rechts/links**, **Pos1** und
   **Ende** wandern.
3. Mit Tab weiter zu den Knoten. Jeden Knoten anhören.
4. Auf „Nachricht an Betreiber“ die **Eingabetaste** drücken. Dann zur Überschrift Ebene 3 im Bearbeitungsbereich
   springen (H bzw. VO+cmd+H).

**Erwartet:**

- Fenstertitel „SR-Test ‹ Workflows ‹ …“; Überschrift 2 „SR-Test“; darunter „Aktiv · Version 1 veröffentlicht“ und
  „Auslöser wordpress.user.registered von …“.
- Werkzeugleiste „Bausteine“: „+ Auslöser“, „+ Wenn/Sonst“, „+ Aktion“, „+ Warten“, „+ Ende“, „Rückgängig“ (nicht
  verfügbar), „Wiederholen“ (nicht verfügbar), „Anordnen“, „Verkleinern“, „100 % – Zoom zurücksetzen“, „Vergrößern“.
  Pfeiltasten gehen von Knopf zu Knopf (am Ende wieder zum Anfang), Pos1/Ende zum ersten/letzten. Beim „+“-Knopf der
  Hinweis „Bausteine anklicken oder auf den Ablauf ziehen. Tastatur: Enter fügt den Baustein unter dem gewählten Knoten
  ein, die Pfeiltasten verschieben ihn.“
- Knoten in der Gruppe „Ablauf“, je als Schaltfläche, z. B. „WordPress · Auslöser: wordpress.user.registered“,
  „Workflow Captain · Aktion: Nachricht an Betreiber, Neuer Benutzer {{subject.id}}“, „Ende“ (Herkunft kann anders
  heißen). Danach der Tastenhinweis „Eingabetaste: bearbeiten. Pfeiltasten: verschieben (mit Umschalt um 50 px). C,
  dann Eingabetaste auf einem anderen Knoten: verbinden. Entf: entfernen.“ Notieren, wie „{{subject.id}}“ gesprochen
  wird.
- Nach 4: Der Fokus bleibt auf dem Knoten. Im Bearbeitungsbereich rechts Überschrift 3 „Nachricht an Betreiber“,
  darunter „Herkunft: … · ID: mail“ und die Felder („Aktion“, „Betreff“, „Nachricht“, „Empfänger“ …). Notieren, ob man
  merkt, dass sich der Bearbeitungsbereich geändert hat, und wie man ihn am schnellsten erreicht (Befund F6).

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 20 ★ – Knoten hinzufügen, einstellen, verbinden (WF-BUILDER-09)

1. Knoten „Nachricht an Betreiber“ ist gewählt (Aufgabe 19). In der Werkzeugleiste „+ Aktion“ aktivieren.
2. Den neuen Knoten anhören (der Fokus sollte darauf stehen).
3. Im Bearbeitungsbereich im Kombinationsfeld „Aktion“ „Markierung setzen“ wählen (NVDA: Alt+Pfeil runter öffnet die
   Liste). Im Feld „Markierung“ `Ungültig Tag!` eintragen und mit Tab das Feld verlassen.
4. Verbinden mit der Tastatur: zurück auf den Knoten „Nachricht an Betreiber“, **C** drücken, mit Tab zum neuen Knoten,
   **Eingabetaste**.
5. Auf dem neuen Knoten **C**, mit Umschalt+Tab/Tab zum Knoten „Ende“, **Eingabetaste**.
6. Die Liste „Schritte der Reihe nach“ (unter dem Ablauf, aufklappbar) öffnen und lesen.

**Erwartet:**

- Nach 1: Ansage „Knoten hinzugefügt: *Name der Aktion*“; Fokus auf dem neuen Knoten. Sein Name endet mit „Warnung:
  Der Ausgang ist nicht verbunden. Verbinden oder mit „Ende“ abschließen. Nicht mit dem Auslöser verbunden.“
- Nach 3: Nach jeder Änderung bleibt der Fokus im Bearbeitungsbereich (nicht Seitenanfang). Notieren, ob das Wechseln
  der Aktion mit den Pfeiltasten jedes Mal neu aufbaut und dadurch stört.
- Nach 4: Nach C die Ansage „Ziel wählen.“, nach der Eingabetaste „Verbunden.“ Nach 5 ebenso. Notieren: Gibt es einen
  Hinweis, dass der Verbindungsmodus noch aktiv ist? Lässt er sich abbrechen (z. B. Escape)? (Befund F5.)
- Nach 6: „Schritte der Reihe nach“: Auslöser, „Nachricht an Betreiber“, „Markierung setzen“, „Ende“ – in dieser
  Reihenfolge, ohne „Nicht verbunden:“.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 21 – Verschieben, Entfernen, Rückgängig (WF-BUILDER-09)

1. „+ Warten“ aktivieren. Auf dem neuen Knoten „Warten: 1 h“ ein paarmal **Pfeil rechts** und **Umschalt+Pfeil runter**.
2. **Entf** drücken.
3. In der Werkzeugleiste „Rückgängig“, dann noch einmal „Rückgängig“ und „Wiederholen“.

**Erwartet:**

- Nach 1: Der Fokus bleibt auf dem Knoten, die Seite scrollt nicht weg. (Eine Ansage der Position ist nicht vorgesehen.)
- Nach 2: Der Knoten ist weg, der Fokus steht auf dem Knoten davor (oder dem Auslöser), dessen Name wird gesagt. Eine
  eigene Ansage „entfernt“ gibt es nicht – notieren, ob man trotzdem versteht, was passiert ist.
- Nach 3: Der Knoten „Warten“ ist wieder da bzw. wieder weg. Notieren, ob man das ohne Hinsehen merkt.
- Am Ende sollen nur die vier Knoten aus Aufgabe 20 übrig sein (sonst mit Entf entfernen).

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 22 ★ – Prüfen und veröffentlichen mit Fehler, „Im Editor zeigen“ (WF-BUILDER-09)

1. „Prüfen und veröffentlichen“ aktivieren (oben oder unten).
2. Nach dem Neuladen die Fehlermeldung suchen und lesen.
3. Den Link „Im Editor zeigen“ der Fehlerzeile aktivieren.
4. Im Feld `Ungültig Tag!` durch `sr-test` ersetzen, Tab, dann „Prüfen und veröffentlichen“.

**Erwartet:**

- Nach 2: Ein Kasten „Der Workflow kann so nicht veröffentlicht werden:“ mit einer Liste. Eintrag etwa: „Knoten
  „action1“ (Aktion workflow.tag.set): Markierung: 1 bis 64 Kleinbuchstaben, Ziffern, _ oder -, am Anfang ein
  Buchstabe oder eine Ziffer. *Code*“ und Link „Im Editor zeigen (Knoten action1)“. **Notieren, wo der Fokus nach dem
  Neuladen steht und wie man die Meldung findet** (vermutlich Seitenanfang, keine Ansage, Befund F1).
- Nach 3: Ohne Neuladen springt der Fokus in das Feld „Markierung“: Beschriftung, „ungültig“, „Ungültig Tag!“, dann
  „Fehler beim letzten Prüfen: Markierung: 1 bis 64 …“.
- Nach 4: „Veröffentlicht. Neue Läufe nutzen diese Version; laufende behalten ihre.“ – ebenfalls notieren, ob es
  angesagt wird.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

### E. Läufe

#### Aufgabe 23 ★ – Laufliste und Laufansicht (WF-BUILDER-09, WF-SET-15)

1. **Workflow Captain → Läufe**. Die Filterlinks oben und die Tabelle lesen.
2. In der ersten Zeile den Link mit der Laufnummer aktivieren.
3. Fenstertitel, Überschriften und beide Tabellen lesen; „Ereignisdaten (redigiert)“ aufklappen.
4. In der Zeitleiste „Im Editor zeigen“ aktivieren.

**Erwartet:**

- Nach 1: Überschrift 1 „Läufe“; Filterlinks „Alle (*Zahl*)“ als **aktuelle Seite**, dazu z. B. „Erfolgreich (1)“;
  Tabelle „Läufe, neueste zuerst“; der Link heißt „Lauf 1 ansehen“ (Zahl je nach Lauf). Unten Navigation „Seiten der
  Laufliste“.
- Nach 3: Fenstertitel „Lauf 1: Erfolgreich ‹ Läufe ‹ …“; Link „← Alle Läufe“; Überschrift 2 „Lauf 1: Erfolgreich“;
  Link „Lauf exportieren (JSON, redigiert)“; Tabelle „Angaben zum Lauf“ (Zeilen „Workflow“, „Version“, „Ereignis“,
  „Objekt“, „Begonnen“, …); Überschrift 3 „Zeitleiste der Schritte“; Tabelle „Schritte des Laufs in ihrer Reihenfolge,
  Zeiten in *Zeitzone*“ mit Spalten „Schritt“, „Zustand“, „Angelegt (…)“ …; Zeiten werden verständlich gesprochen.
  „Ereignisdaten (redigiert)“ ist aufklappbar; darin ein Bereich „Ereignisdaten (redigiert) als JSON“.
- Nach 4: Der Editor öffnet sich. Gewünscht: Ansage „Knoten aus dem Lauf markiert: Nachricht an Betreiber“ (notieren,
  ob sie kommt – vermutlich nicht, Befund F7). Der Name dieses Knotens endet mit „, aus dem Lauf“; im
  Bearbeitungsbereich steht „Dieser Knoten ist der Schritt aus dem Lauf. Der Lauf nutzte die veröffentlichte Version;
  der Entwurf kann abweichen.“; in „Schritte der Reihe nach“ ist er als **aktueller Schritt** markiert.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

### F. Abmeldeseite (als Empfänger, nicht angemeldet)

Ein **privates Fenster** öffnen. Die Links stehen unter **Werkzeuge → Screenreader-Test** (Adresse kopieren und im
privaten Fenster einfügen).

#### Aufgabe 24 ★ – Gültiger Link (SET-WC-37, WF-SET-15)

1. „Gültiger Link für sr-empfaenger“ im privaten Fenster öffnen.
2. Fenstertitel, Landmarken und Text lesen, dann „Abmelden“ aktivieren.

**Erwartet:**

- Die Seite spricht **Deutsch mit „Sie“** (Sprache des Empfängers aus 1.2), mit deutscher Stimme.
- Fenstertitel „Abmelden“; Landmarke Hauptbereich (main); Überschrift 1 „Abmelden“; Text „Möchten Sie keine
  Werbenachrichten dieser Website mehr erhalten?“; Knopf „Abmelden“.
- Danach: Überschrift „Abmelden“, Text „Sie erhalten keine Werbenachrichten dieser Website mehr. Nachrichten zu Ihren
  Bestellungen und Buchungen sind davon nicht betroffen.“ Notieren, ob man ohne Suchen erfährt, dass es geklappt hat.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

#### Aufgabe 25 – Ungültiger Link und Link einer Testnachricht (SET-WC-37)

1. „Ungültiger Link“ im privaten Fenster öffnen.
2. „Link einer Testnachricht“ öffnen.

**Erwartet:** Je Überschrift 1 „Abmelden“ im Hauptbereich und der Text „Dieser Abmelde-Link ist nicht (mehr) gültig.“
bzw. „Dies ist der Link einer Testnachricht. Es wurde nichts geändert.“ Notieren, wie „(mehr)“ gesprochen wird.

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

### G. du und Sie

#### Aufgabe 26 – Aussprache und Anrede in „Deutsch (Sie)“ (SET-WC-37)

1. Im eigenen Profil (**Benutzer → Profil → Sprache**) „Deutsch (Sie)“ wählen, speichern.
2. Aufgabe 7 wiederholen (alle Sendetage abwählen, speichern).
3. Tab „Benachrichtigungen“: „Testnachricht senden“.
4. **Workflow Captain → Einrichtung** bis Schritt „Erstes Rezept“ (überspringen genügt) und den Absatz lesen.
5. Danach die Profilsprache wieder auf „Deutsch“ stellen.

**Erwartet:** Überall „Sie“, nirgends „du“, „dein“ oder Imperativ ohne „Sie“:

- „Wählen Sie mindestens einen Sendetag. Die Tage wurden nicht geändert.“ (in „Deutsch“: „Wähle mindestens …“)
- „Testnachricht übergeben. Kommt sie nicht an, prüfen Sie den Mailversand der Website.“
- „Ein Rezept wird als Entwurf angelegt und läuft nie von selbst. Prüfen Sie es, starten Sie einen Testlauf und
  veröffentlichen Sie es dann.“

Notieren: Wird etwas auffällig falsch betont oder ausgesprochen (z. B. „Worker“, „Workflow“, „Add-on“, „Rezept“,
„redigiert“, „LÖSCHEN“, „&“, „→“, „‹“)?

| Kombination | ok | Problem | Notiz |
|---|---|---|---|
| NVDA + Firefox/Chrome | ☐ | ☐ | |
| VoiceOver + Safari | ☐ | ☐ | |

---

## 5. Gegenprobe mit dem zweiten Screenreader (15–20 Minuten)

Nur die Aufgaben mit **★**: 1, 2, 3, 4, 6, 7, 11, 13, 14, 17, 19, 20, 22, 23, 24. Vorher:

- Testhilfe ist noch eingespielt; „30 Testeinträge schreiben“ nicht noch einmal nötig.
- Für Aufgabe 11 vorher einen Wert ändern und speichern (z. B. „Höchstens gleichzeitig laufende Schritte je Workflow“
  auf 5), damit „Auf Standard setzen“ etwas zu tun hat.
- Für Aufgabe 14 und 17 öffnet man die Einrichtung einfach erneut (Menü **Einrichtung**).
- Für Aufgabe 20 und 22 einen neuen Workflow anlegen (**Workflows → Neu**, Name `SR-Test 2`, erst „Als Entwurf
  speichern“) oder in `SR-Test` die Markierung wieder ungültig machen.
- Für Aufgabe 24 `sr-empfaenger` löschen und neu anlegen (die Hilfsseite sagt, wenn er schon abgemeldet ist).

---

## 6. Abschluss

### 6.1 Zusammenfassung

| Aufgabe | TODO | NVDA ok/Problem | VoiceOver ok/Problem | Schwerstes Problem (Stichwort) |
|---|---|---|---|---|
| 1 ★ Seite, Landmarken | WF-SET-15, SET-WC-37 | | | |
| 2 ★ Tab-Leiste | WF-SET-15, SET-WC-37 | | | |
| 3 ★ Hilfetexte Ausführung | SET-WC-26, WF-SET-15 | | | |
| 4 ★ Gesperrt/festgelegt | SET-WC-37, WF-SET-15 | | | |
| 5 Browserprüfung | WF-SET-15 | | | |
| 6 ★ Speichern | WF-SET-15 | | | |
| 7 ★ Fehler vor Hilfe | SET-WC-37, SET-WC-26 | | | |
| 8 Absender | SET-WC-37, WF-SET-15 | | | |
| 9 Benachrichtigungen | WF-SET-15 | | | |
| 10 Datenschutz, Rollen | SET-WC-37, WF-SET-15 | | | |
| 11 ★ Dialoge, Rückgängig | SET-WC-37, WF-SET-15 | | | |
| 12 Import, Länderprofil | SET-WC-37 | | | |
| 13 ★ Änderungsprotokoll | SET-WC-37, WF-SET-15 | | | |
| 14 ★ Einrichtung Start | WF-SET-15, SET-WC-37 | | | |
| 15 Länderprofil | WF-SET-15 | | | |
| 16 Schritt 2 | WF-SET-15 | | | |
| 17 ★ Fehlerübersicht | WF-SET-15 | | | |
| 18 Abschluss Einrichtung | WF-SET-15 | | | |
| 19 ★ Editor, Werkzeugleiste | WF-BUILDER-09 | | | |
| 20 ★ Knoten, Verbinden | WF-BUILDER-09 | | | |
| 21 Verschieben, Entfernen | WF-BUILDER-09 | | | |
| 22 ★ Prüfen, Im Editor zeigen | WF-BUILDER-09 | | | |
| 23 ★ Läufe | WF-BUILDER-09, WF-SET-15 | | | |
| 24 ★ Abmelden gültig | SET-WC-37, WF-SET-15 | | | |
| 25 Abmelden ungültig/Test | SET-WC-37 | | | |
| 26 du/Sie | SET-WC-37 | | | |

Getestet von: ________ am: ________ NVDA-Version/Browser: ________ macOS/Safari-Version: ________
Plugin-Stand (Version oder Commit): ________

### 6.2 Aufräumen

1. `wp-content/mu-plugins/screenreader-test-locks.php` löschen.
2. Testmodus wieder auf „Aus“ (falls die Testseite weiter genutzt wird).
3. Testbenutzer `sr-empfaenger`, `sr-ausloeser` löschen, wenn sie nicht mehr gebraucht werden.

### 6.3 Ergebnis zurückgeben

Das ausgefüllte Protokoll (oder die Zusammenfassung mit den Notizen) an das Entwicklungsteam geben. Die TODO-Punkte
hakt das Team ab, nicht die Testperson. Jedes „Problem“ wird dort als eigener Punkt mit Aufgabennummer eingetragen.

---

## 7. Bekannte Verdachtsstellen (aus dem Code, vor dem Test)

Beim Schreiben dieses Protokolls im Code aufgefallen. Sie sind **nicht** behoben; der Test soll zeigen, wie sehr sie
stören. Die Testperson muss diesen Abschnitt nicht lesen.

- **F1 – Meldung nach „Prüfen und veröffentlichen“ ohne Fokus** (`src/Admin/WorkflowsPage.php`, `violation_notice()`
  und `render_workflows()`): Der Kasten „Der Workflow kann so nicht veröffentlicht werden:“ hat keine Rolle und
  bekommt nach dem Neuladen keinen Fokus; auch „Veröffentlicht. …“ nicht. In den Einstellungen macht das
  `assets/js/settings.js` (Fokus auf Fehler/Meldung), im Editor fehlt es. Aufgabe 22.
- **F2 – Hinweis „Festgelegt von … auf …“ nicht am Feld** (`src/Admin/SettingsPage.php`, `override_note()`): Der
  Hinweis zu einem durch Filter überschriebenen Wert hat keine ID und das Feld verweist nicht per
  `aria-describedby` darauf. Beim Tab ins Feld hört man ihn nicht. (Der Hinweis zu gesperrten Feldern ist verknüpft.)
  Aufgabe 4.
- **F3 – Vorschlag des Länderprofils ohne Fokus** (`SettingsPage.php`, `profiles()`, und `SetupWizard.php`,
  `step_profile()`): Der Bereich „Vorschlag des Profils …“ hat in den Einstellungen `tabindex="-1"`, aber kein
  `data-wfc-focus`, und „Vorschlag anzeigen“ ist ein GET ohne `settings-updated` – `settings.js` setzt den Fokus also
  nicht. In der Einrichtung ebenso kein Fokus. Nach dem Neuladen beginnt man oben. Aufgaben 12, 15.
- **F4 – Tabelle „Rollen & Rechte“ ohne Namen** (`SettingsPage.php`, `roles()`): `<table tabindex="0">` ohne
  `<caption>` oder `aria-label`; alle anderen Tabellen haben eine Beschriftung. Wer mit Tab auf die Tabelle kommt,
  hört nur „Tabelle“. Aufgabe 10.
- **F5 – Verbindungsmodus im Editor nicht sichtbar und nicht abbrechbar** (`assets/js/builder.js`, `keyNode()` und
  `clickNode()`): Nach C gibt es nur die einmalige Ansage „Ziel wählen.“; kein Zustand am Knoten, kein Escape. Drückt
  man Eingabetaste auf demselben Knoten, bleibt der Modus aktiv, und die nächste Eingabetaste/der nächste Klick auf
  einen anderen Knoten verbindet ohne Rückfrage. Aufgabe 20.
- **F6 – Eingabetaste auf einem Knoten lässt den Fokus auf dem Knoten** (`builder.js`, `clickNode()`): Der Tastenhinweis
  sagt „Eingabetaste: bearbeiten“, der Bearbeitungsbereich ändert sich aber still; man muss über alle weiteren Knoten
  tabben oder per Überschrift springen. Aufgabe 19.
- **F7 – Ansagen gehen verloren** (`builder.js`, `announce()`, `render()`, `showFocus()`): Die Live-Region wird beim
  ersten Aufbau angelegt und im selben Moment befüllt („Knoten aus dem Lauf markiert: …“) – Screenreader sagen so
  etwas beim Laden meist nicht an. Außerdem setzt `announce()` nur `textContent`: derselbe Text zweimal hintereinander
  (zweimal „Verbunden.“ oder „Ziel wählen.“) ist keine Änderung und wird nicht erneut gesagt. Aufgaben 20, 23.
- **F8 – Tasten des Editors im Lesemodus** (`builder.js`, `canvas()`): Knoten sind `role="button"`; NVDA bleibt dort im
  Lesemodus und fängt Pfeiltasten und C ab (C springt zum nächsten Kombinationsfeld). Ohne NVDA+Leertaste funktioniert
  nur die Eingabetaste. Der Tastenhinweis sagt das nicht. Aufgaben 19–21.
- **F9 – `aria-invalid` auf einer Gruppe** (`SettingsPage.php`, Feldart Wochentage, `<fieldset … aria-invalid="true">`):
  Gruppen unterstützen `aria-invalid` nach ARIA 1.2 nicht (der Editor vermeidet es deshalb, siehe Kommentar in
  `builder.js`, `markField()`). Die Fehlermeldung kommt trotzdem über `aria-describedby`; „ungültig“ wird vermutlich
  nicht gesagt. Aufgabe 7.
- **F10 – Fehlerübersicht der Einrichtung: Rolle `alert` und Fokus zugleich** (`SetupWizard.php`, `error_summary()`):
  kann doppelte Ansage geben. Ob der Link der Übersicht das Feld wirklich fokussiert, hängt vom Browser ab (Sprung zu
  einer Textmarke). Aufgabe 17.
