# Änderungsprotokoll (Verfahrensdokumentation)

Dieses Dokument beschreibt, wie die Anwendung Änderungen an steuerlich
relevanten Daten protokolliert. Es ist Teil der Verfahrensdokumentation im
Sinne der GoBD (Nachvollziehbarkeit, Unveränderbarkeit, Aufbewahrung,
Datenzugriff). Stand: Migration 195.

## Was protokolliert wird

Jede Änderung wird als eigener Eintrag in der Tabelle `audit_log`
gespeichert, mit dem alten und dem neuen Wert jedes geänderten Feldes.

| Objekttyp (`entity_type`) | Erfasst |
|---|---|
| `invoice` | Rechnungen inkl. Entwürfe: Kopfdaten, Mietpositionen (`items[n]`), Arbeitszeiten (`labor_items[n]`), Freitext-Positionen (`free_text_items[n]`), Abschnittstexte (`section_texts[n]`); Finalisieren, Bezahlt, Storniert, Löschen; Versand per E-Mail (Empfänger, Anhänge) und per Messenger; Online-Zahlungen (`online_payments[<id>]`) |
| `invoice_correction` | Rechnungskorrekturen inkl. Zeilen (`lines[n]`): Anlegen, Ausstellen, Verrechnen, Ändern, Löschen, Versand per E-Mail |
| `offer` | Angebote inkl. Entwürfe und aller Positionsarten; Nummer vergeben (`finalized`), versendet (`issued`) |
| `order_confirmation` | Auftragsbestätigungen inkl. Positionen; Nummer vergeben, versendet, storniert |
| `purchase_order` | Bestellungen inkl. Positionen (`items[<id>]`, auch Wareneingang); bestellt (`issued`), storniert |
| `sale` | Verkäufe |
| `voucher` | Gutscheine, Kundeneinschränkung (`customers[<Kunden-ID>]`) und Einlösungen (`redemptions[<id>]`) |
| `account_transaction` | Buchungen der Kontoführung |
| `datev_export` | jeder DATEV-Export (Aktion `exported`: Zeitraum, Anlass, Empfänger, Anzahl) |
| `rental` | Veranstaltungen, nur preisrelevante Felder: Kunde, Veranstaltungsort, Zeitraum, Einsatztage, Reisekosten; gebuchte Artikel und Mengen (`items[<id>]`) |
| `customer` | Kunden inkl. Ansprechpartner (`contacts[<id>]`) |
| `supplier`, `article`, `labor_time_article`, `article_set` | Lieferanten, Artikel (inkl. Preise), Arbeitszeit-Artikel (Stunden-/Tagessätze), Sets (inkl. Inhalt, Regeln, Upgrades) |
| `bank_account`, `payment_method` | Bankverbindungen (inkl. Anfangsbestand), Zahlungsarten |
| `user` | Benutzer inkl. Berechtigungen (`permissions`), Beginn und Ende von „Als Benutzer anmelden“; reine Anzeige-Einstellungen (Sprache, Seitengröße, Dashboard) nicht |
| `api_token` | API-Tokens (Anlegen, Bereiche, Sperren, Löschen; nicht die letzte Nutzung) |
| `settings` | Systemeinstellungen; `entity_id` ist die Tabelle (z. B. `smtp_settings`, `invoice_settings`, `price_tiers` für die Preisstaffel, `document_numbering_settings` für Nummernkreise und nächste Nummern) |
| `logbook_entry` | Fahrtenbuch (bisher eigene Tabelle `logbook_entry_changes`, mit Migration 195 übernommen) |
| `audit_log` | Export des Protokolls, Bereinigung nach Ablauf der Aufbewahrungsfrist |
| `backup` | Einspielen einer Sicherung |

Zahlungszuordnungen sind an der Rechnung erkennbar: Wird eine Rechnung über
den Bankimport oder eine Online-Zahlung als bezahlt markiert, enthält der
Eintrag in `context` die Herkunft (`payment_source`: `bank_import` bzw.
`online_payment`) mit Buchungsdatum, Betrag, Gegenkonto und
Verwendungszweck bzw. Anbieter und Referenz.

Erfasst wird in der Speicherschicht: Jedes Repository der genannten Daten
ist mit einem protokollierenden Decorator umhüllt
(`src/Infrastructure/Persistence/Audit/`), der die Datenbankzeilen vor und
nach dem Schreiben vergleicht. Die Feldnamen sind deshalb die Spaltennamen.

Nicht protokolliert werden reine Lesezugriffe (Ausnahmen: Versand von
Belegen, DATEV-Export und Export des Protokolls) sowie operative Daten wie Lagerbestand
und Disposition.

### Aufbau eines Eintrags

- **Zeitpunkt** (`occurred_at`), **Objekt** (`entity_type`, `entity_id`,
  `entity_label` = z. B. Rechnungsnummer) und **Aktion** (`action`:
  `created`, `updated`, `deleted`, `finalized`, `paid`, `cancelled`,
  `issued`, `settled`, `emailed`, `messaged`, `impersonation_started`,
  `impersonation_ended`, `exported`, `backup_restored`, `purged`, …).
- **Änderungen** (`changes`, JSON): `{"feld": [alt, neu]}` mit technischen
  Feldnamen (Spaltennamen der Datenbank). Positionen werden nach ihrer
  Reihenfolge verglichen: `items[2].quantity` ist die Menge der zweiten
  Position, `items[3]: [null, {…}]` eine neu hinzugekommene Position.
  Ein Speichern ohne inhaltliche Änderung erzeugt keinen Eintrag.
- **Namen referenzierter Datensätze** (`refs`, JSON): zu IDs wie
  `customer_id` oder `article_id` wird der Name zum Zeitpunkt der Änderung
  festgehalten, damit der Eintrag auch nach dem Umbenennen oder Löschen des
  Datensatzes lesbar bleibt.
- **Details** (`context`, JSON), z. B. Empfänger einer E-Mail.
- **Wer**: Benutzer-ID und Name zum Zeitpunkt der Änderung; bei „Als
  Benutzer anmelden“ zusätzlich der tatsächlich handelnde Administrator
  (`impersonator_user_id`, `impersonator_name`).
- **Kanal** (`channel`): `web`, `api` (mit Token-Name), `mcp` (mit
  Token-Name), `federation` (Partner-Instanz) oder `system` (Cronjob,
  Kommandozeile, mit Skriptname). IP-Adressen und Browserkennungen werden
  nicht gespeichert.
- **Vorgang** (`correlation_id`): alle Einträge einer Anfrage bzw. eines
  Hintergrundlaufs tragen dieselbe ID. Die Übersicht fasst sie zu einer
  aufklappbaren Zeile zusammen.

### Vertrauliche Werte

- Passwörter, Schlüssel, Tokens und ähnliche Geheimnisse werden nie
  gespeichert, sondern nur als `***` („geändert“) vermerkt.
- IBANs werden maskiert gespeichert, nur Ländercode und die letzten vier
  Stellen bleiben sichtbar: `DE** **** **** **** **30 00`.

## Unveränderbarkeit

- Die Anwendung schreibt Einträge nur fort (append-only); es gibt keine
  Funktion zum Ändern oder Löschen einzelner Einträge. Einträge haben keine
  Fremdschlüssel und bleiben beim Löschen des Datensatzes erhalten.
- Jeder Eintrag ist über eine **Hash-Kette** (SHA-256) mit seinem Vorgänger
  verbunden: `payload_hash` sichert die JSON-Inhalte (`changes`, `refs`,
  `context`), `hash` sichert zusätzlich alle übrigen Felder und den Hash
  des Vorgängers (`prev_hash`). Der Kopf der Kette (letzte Nummer und
  letzter Hash) steht in `audit_log_head`. Das Fortschreiben sperrt diese
  Zeile, sodass die Reihenfolge auch bei gleichzeitigen Änderungen
  eindeutig ist. Läuft die Änderung in einer Datenbank-Transaktion, wird
  der Eintrag in derselben Transaktion geschrieben.
- Schlägt das Schreiben des Protokolleintrags fehl, schlägt auch die
  Änderung fehl.
- Die **Prüfung** rechnet alle Hashes nach und erkennt veränderte Inhalte
  oder Angaben, entfernte Einträge (auch am Anfang und am Ende der Kette)
  und nicht versiegelte Einträge. Sie läuft
  - täglich per Cronjob `bin/audit-log.php` (siehe README, Abschnitt
    Setup) und
  - auf Knopfdruck unter Änderungsprotokoll → „Hash-Kette prüfen“.

  Jedes Ergebnis wird in `audit_log_checks` gespeichert. Schlägt die
  Prüfung fehl, erscheint ein Warnhinweis auf dem Dashboard, und alle
  aktiven Benutzer mit dem Recht „Änderungsprotokoll einsehen“ erhalten
  eine E-Mail (sofern SMTP eingerichtet ist).
- Die mit Migration 195 aus dem Fahrtenbuch übernommenen Einträge werden
  beim ersten Schreiben oder Prüfen in ihrer ursprünglichen Reihenfolge
  versiegelt.

## Aufbewahrung und Bereinigung

Einträge werden **10 Jahre** aufbewahrt. `bin/audit-log.php` löscht
Einträge, die älter als 10 Jahre sind (Stichtag: heute vor 10 Jahren, 0:00
Uhr). Vor dem Löschen schreibt es einen **Ankereintrag** (`entity_type`
`audit_log`, Aktion `purged`) mit Stichtag, Anzahl, letzter gelöschter
Nummer und deren Hash. Die Prüfung setzt die Kette ab dem neuesten Anker
fort; die Bereinigung selbst ist damit Teil der Kette.

## Einspielen einer Sicherung

Beim Einspielen einer Sicherung wird die Datenbank, also auch das
Protokoll, ersetzt. Deshalb wird vorher das vollständige Protokoll als ZIP
(gleiches Format wie der Export) unter
`storage/audit-log-archive/aenderungsprotokoll-vor-wiederherstellung-<Datum>.zip`
abgelegt. Nach dem Einspielen wird das Ereignis `backup_restored` mit dem
Namen der Archivdatei protokolliert. Das Archiv ist mit der übrigen
Datensicherung des Servers aufzubewahren.

## Einsicht und Datenzugriff

- **Verlauf** auf der Detail- bzw. Bearbeitungsseite (Rechnung,
  Rechnungskorrektur, Angebot, Auftragsbestätigung, Bestellung,
  Veranstaltung, Artikel, Set, Kunde, Lieferant, Gutschein, Benutzer):
  sichtbar für alle, die den Datensatz sehen dürfen. Alle übrigen Objekte
  über die Übersicht mit dem Filter Objekttyp/Objekt-ID.
- **Übersicht** unter Benutzermenü → Änderungsprotokoll mit Filtern
  (Zeitraum, Benutzer, Objekttyp, Objekt-ID, Aktion, Vorgang): nur mit dem
  Recht „Änderungsprotokoll einsehen“; Administratoren haben es
  automatisch.
- **Export** („Exportieren (GDPdU)“, gleiches Recht): ZIP mit
  `audit_log.csv` (UTF-8 mit BOM, Semikolon, CRLF, eine Zeile je Eintrag,
  JSON-Spalten unverändert) und `index.xml` nach der
  Beschreibungsstandard-DTD `gdpdu-01-08-2002.dtd`, zur Übergabe an die
  Prüfsoftware der Finanzverwaltung (Z3-Zugriff). Es gelten die gesetzten
  Filter. Der Export wird selbst protokolliert (Anzahl der Einträge,
  SHA-256 der CSV-Datei, Filter).

REST-API und MCP bieten keinen Lesezugriff auf das Protokoll.

## Datenschutz

Personenbezogene Daten im Protokoll unterliegen der gesetzlichen
Aufbewahrungspflicht und werden nach 10 Jahren gelöscht.

Wird ein Kunde gelöscht, der **keine aufbewahrungspflichtigen Belege** hat
(keine Rechnungen, Verkäufe, Angebote oder Auftragsbestätigungen), werden
seine Einträge **geschwärzt**: Alle Werte der Einträge des Kunden (inkl.
Ansprechpartner) und sein Name in Verweisen anderer Einträge (z. B. bei
einem Gutschein) werden durch `[geschwärzt]` ersetzt; die Feldnamen
bleiben. Die Zeilen erhalten `redacted_at`. Das Schwärzen selbst wird als
Eintrag `redacted` mit den betroffenen Nummern protokolliert. Die
Hash-Kette bleibt prüfbar: Für geschwärzte Einträge wird nur der
Inhaltshash (`payload_hash`) nicht nachgerechnet, alle übrigen Angaben und
die Verkettung schon. Kunden mit Belegen bleiben ungeschwärzt, solange die
Belege aufzubewahren sind.
