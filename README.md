# Materialverleih Software

Lagerhaltung für einen Veranstaltungstechnik-Verleih: Artikel- und
Kategorienverwaltung, Hersteller, Inventurnummern und eine RMA-/
Wartungsverwaltung inkl. Dokumenten-Upload (Rechnungen, E-Mail-PDFs, …).

## Architektur

- **PHP** (>= 8.1), ohne Framework — ein schlanker Front-Controller
  (`public/index.php`) + eigener Router.
- **CQRS mit UseCases**: Jede Aktion ist ein eigener **Command** (schreibend)
  oder eine **Query** (lesend) mit genau einem **Handler**
  (`src/Application/<Bereich>/{Command,Query}/…`). Controller schicken
  Commands/Queries über einen simplen `CommandBus`/`QueryBus`
  (`src/Application/Command`, `src/Application/Query`) an die Handler.
- **Domain** (`src/Domain/...`): Entitäten und Repository-Interfaces,
  frei von Infrastruktur-Details.
- **Infrastructure** (`src/Infrastructure/...`): MariaDB-Repositories (PDO),
  lokaler Datei-Storage für Bilder/Dokumente, HTTP-Layer (Router, Request,
  Response, View, Controller).
- **MariaDB** als Datenbank, Schema in `database/schema.sql`.
- **Tailwind CSS** für die Oberfläche, lokal gebaut (kein CDN, siehe
  Hinweis unten) inkl. umschaltbarem Dark-Mode.

```
src/
  Domain/            Entitäten + Repository-Interfaces je Bereich
  Application/        Commands, Queries und ihre Handler (CQRS/UseCases)
  Infrastructure/
    Persistence/Pdo/   MariaDB-Repository-Implementierungen
    FileStorage/        Lokale Datei-Ablage für Bilder & RMA-Dokumente
    Http/               Router, Request/Response, Controller, Views-Bridge
resources/views/     PHP-Templates (Tailwind-Klassen)
database/schema.sql  Datenbankschema
storage/uploads/     Hochgeladene Artikelbilder & RMA-Dokumente (nicht in public/)
```

## Fachlicher Umfang

- **Kategorien**: Name + optionale Elternkategorie (beliebig tiefer Baum).
- **Hersteller**: eigene Verwaltung, im Artikel auswählbar, mit einem
  kurzen Präfix (z. B. „BOS“ für Bosch).
- **Artikel**: Name, Hersteller, Kategorie, Beschreibung, Gewicht,
  Abmessungen, optionaler Einkaufspreis, beliebig viele Bilder, ebenfalls
  mit einem kurzen Präfix (z. B. „AKS“ für Akkuschrauber). Auf der
  Artikel-Detailseite zusätzlich: kommende/vergangene Vermietungen, ein
  Verfügbarkeits-Ampelkalender (grün = frei, gelb = teilweise vermietet,
  rot = ausgebucht, je Tag) sowie eine **Zubehör**-Verwaltung (Zubehör ohne
  eigene Inventurnummer, nur Anzahl + Bezeichnung, z. B. „2× Netzkabel“).
- **Inventurnummern**: mehrere pro Artikel, je mit Anschaffungszeitpunkt und
  optional einem eigenen Einkaufspreis (falls abweichend vom Artikel). Die
  Nummer selbst wird standardisiert und automatisch vergeben:
  `(Hersteller-Präfix)-(Artikel-Präfix)-(laufende Nummer)`, z. B.
  `BOS-AKS-0001`. Die laufende Nummer zählt je Artikel hoch; eine manuelle
  Eingabe ist nicht mehr möglich. Jede Inventurnummer hat eine eigene
  Detailseite (Klick auf die Nummer) mit ihrer Vermietungshistorie.
- **Verkauf einzelner Artikel-Exemplare**: auf der Detailseite einer
  Inventurnummer lässt sich das Exemplar einzeln aus dem Bestand verkaufen
  — mit händisch angegebenem Verkaufspreis und optional zusätzlich
  abgerechneten Versandkosten. Der Kunde ist dabei optional (Barverkauf ohne
  hinterlegten Kunden ist möglich). Beim Verkauf wird automatisch eine
  echte Rechnung (Entwurf, Position „Verkauf Inventarnummer …“) mit
  derselben fortlaufenden Rechnungsnummern-Sequenz wie alle anderen
  Rechnungen angelegt. Eine einmal verkaufte Inventarnummer bleibt
  dauerhaft als Datensatz erhalten (kein Löschen mehr möglich), wird nie
  wieder neu vergeben und steht nicht mehr für die Vermietung/Ausgabe zur
  Verfügung — weder per Dropdown noch per Barcode-Scanner. In der
  Inventurnummern-Liste auf der Artikel-Detailseite werden bereits
  verkaufte Exemplare deutlich markiert („Verkauft am … für … €“) angezeigt.
- **RMA-Verwaltung**: pro Inventurnummer beliebig viele Wartungs-/
  RMA-Vorgänge mit Abschick- und Rücklieferdatum, Grund, Dienstleister,
  RMA-Referenz, Notizen sowie angehängten Dokumenten (PDF, Bilder, .eml).
  Der Status (Offen/Unterwegs/Abgeschlossen) wird aus den beiden Datumsfeldern
  abgeleitet, nie redundant gespeichert.
- **Schadensmodul** (Migration 192, Menü „Veranstaltungen“ → „Schäden“):
  Schäden werden aus der Rückgabe-Checkliste, frei an einer Veranstaltung
  oder intern (ohne Veranstaltung, mit Inventarnummer) gemeldet, mit Fotos
  und Dateien. Status gemeldet → bewertet → abgerechnet → erledigt (oder
  verworfen), Haftung Kunde/Kulanz/intern, geschätzter und tatsächlicher
  Betrag, Vorschlag bei Verlust/Totalschaden aus dem neuen Artikelfeld
  „Wiederbeschaffungswert“ (sonst Einkaufspreis). Ein offener Schaden kann
  das Exemplar für die Ausgabe sperren; aus dem Schaden lässt sich ein
  RMA-Vorgang anlegen, dessen Abschluss die Sperre aufhebt. Exemplare lassen
  sich ausmustern (und das wieder aufheben). Bewertete Kundenschäden einer
  Veranstaltung werden als Rechnung der Art „Schadensabrechnung“
  abgerechnet, standardmäßig ohne Umsatzsteuer (Einstellungen →
  „Kautionen & Schäden“). Recht „Kautionen und Schäden“; melden dürfen auch
  Benutzer mit „Ausgabe/Rücknahme“.
- **Fehlendes Zubehör bei der Rückgabe** (Migration 209): In der
  Rückgabe-Checkliste wird je Exemplar erfasst, wie viele Stücke jedes
  Zubehörs zurückkamen (z. B. „1 von 2 Netzkabeln“). Für jede Zubehörzeile
  mit fehlenden Stücken entsteht ein Schaden mit dem Ersatzwert (neues Feld
  „Ersatzwert je Stück“ am Zubehör, in der Checkliste überschreibbar).
  Standardmäßig ist der Schaden **vorläufig**: Der Kunde kann das Zubehör bis
  zur Nachlieferfrist (Einstellungen → „Kautionen & Schäden“, Standard 14
  Tage) nachliefern; erst nach „Bestätigen“ wird er abrechenbar. Eine
  Nachlieferung wird am Schaden erfasst (Teilmengen reduzieren Menge und
  Betrag, vollständig → verworfen, Sperre aufgehoben, offener RMA
  abgeschlossen). Optional werden das Exemplar gesperrt und ein RMA angelegt.
  Dazu: Liste „Fehlendes Zubehör“ auf der Veranstaltung mit E-Mail an den
  Kunden, Hinweis bei der nächsten Ausgabe eines unvollständigen Exemplars,
  Filter und Dashboard-Kachel „Nachlieferung überfällig“, Rückfrage beim
  Erstatten einer Kaution mit offenen Schäden.
- **Kautionen** (Migration 194, Menü „Veranstaltungen“ → „Kautionen“ und
  Button „Kaution“ auf der Veranstaltung): Der Betrag ergibt sich aus
  manuellem Betrag > Einstellung am Kunden > Regel der Kundenart (z. B. nur
  Privatkunden, Pauschale, Rundung, Mindest-/Höchstbetrag) > Summe der
  „Kaution je Stück“ der Artikel. Kassieren (bar, Überweisung,
  SumUp-Terminal) mit Quittung, ganz oder teilweise erstatten, mit einer
  Schadensabrechnung verrechnen („abzüglich verrechnete Kaution“ auf der
  Rechnung); alle Buchungen in einem Kautionsbuch mit Storno. Online per
  Zahlungslink: PayPal reserviert den Betrag nur (Einzug bei Verrechnung,
  sonst Freigabe), SumUp belastet und erstattet über die Schnittstelle.
  Hinweis bzw. Sperre auf der Ausgabe-Checkliste, Hinweis auf Angebot,
  Auftragsbestätigung und Ladeliste. Eine Kaution ist kein Umsatz.
- **Fremdanmietungen** (Migration 199, Menü „Einkauf“ → „Fremdanmietungen“,
  Recht „Fremdanmietungen“): Material bei Dritten anmieten, die keine
  Partner-Instanz sind. Bestellung beim Lieferanten (Lieferanten der Art
  „Zumietung“ zuerst) mit Mietzeitraum, „Rückgabe bis“ (Datum und Uhrzeit),
  Positionen aus dem Katalog (zählen zur Verfügbarkeit) oder als Freitext
  (nur Kosten), Preis pauschal oder je Tag, Nebenkosten und Seriennummern
  des Lieferanten; neue Artikel ohne eigenen Bestand lassen sich direkt
  anlegen (Inventurnummern sind für sie optional). Ab „Bestellt“ zählt das
  Material vom Mietbeginn bis zum Mietende zur Verfügbarkeit (Ampelkalender
  „davon X fremd“). Bestell-PDF und E-Mail an den Lieferanten,
  Teil-Wareneingang und Teil-Rückgabe je Position, Ausgabe und Rücknahme auf
  den Checklisten nur über die Menge, eigene Zeilen auf Pack- und
  Ladeliste. Kosten (geplant oder laut verknüpftem Beleg) fließen in die
  neue Kalkulation der Veranstaltung (Deckungsbeitrag, nur Administration);
  optional rechnet der Lieferant direkt mit dem Veranstalter ab (Hinweis
  auf Angebot und Auftragsbestätigung). Überbuchungen sind erlaubt, werden
  aber deutlich gemeldet; der Fehlmengen-Assistent auf der Veranstaltung
  legt eine passende Fremdanmietung an. Warnungen bei Rückgabefristen
  (Dashboard-Kachel, Veranstaltung, E-Mail/Push per Cronjob) und eine
  Auswertung häufig fremd angemieteter Artikel mit Kaufvergleich (CSV).
- **Überbuchungen** (Menü „Einkauf“ → „Überbuchungen“, sichtbar mit
  „Fremdanmietungen“, „Artikelverwaltung“ oder „Ausgabe & Rücknahme“, dazu
  eine Dashboard-Kachel): alle Veranstaltungen, bei denen Material an einem
  Tag des belegten Zeitraums nicht reicht, mit Lösungsvorschlägen (freie
  Alternativen per Klick umbuchen, Verfügbarkeit bei Partnern abfragen und
  anfragen, bei bisherigen Lieferanten fremd anmieten). Zugesagtes
  Partner-Material, das eigenen Artikeln zugeordnet ist (Migration 201),
  zählt wie eine Fremdanmietung zum Bestand. Details: `docs/ueberbuchungen.md`.
- **Kundenverwaltung** (eigener Menüpunkt „Kunden“): Art (Privat/Geschäftlich),
  Firmenname (nur bei Geschäftlich, dann Pflichtfeld), Vorname, Nachname,
  Straße/Hausnummer, Adresszusatz, PLZ, Ort, Telefon, E-Mail-Adresse.
  Liste mit Freitextsuche (Name/Firma/Ort/E-Mail) sowie separater
  Anlegen-/Bearbeiten-Formularseite.
- **Bühnen je Veranstaltungsort** (Migration 149): Auf der Bearbeiten-Seite
  eines Veranstaltungsorts lassen sich beliebig viele Bühnen hinterlegen —
  je mit Name, Breite × Tiefe, Bühnenhöhe (alle Maße in Metern, 0 =
  ebenerdig) und Bauart (fest installiert oder mobil). Zu jedem
  Stromanschluss des Veranstaltungsorts kann pro Bühne die Entfernung in
  Metern eingetragen werden (leer = nicht erfasst). Diese Daten sind die
  Grundlage für Bühnenpläne an Veranstaltungen.
  **Mobile Bühnen aus Bühnenelementen** (Migration 150): Eine mobile Bühne
  wird entweder über ihre Abmessungen angegeben — dann wird berechnet, wie
  viele Bühnenelemente welcher Größe dafür nötig sind (Varianten „möglichst
  wenige Elemente“, „nur 2 × 1 m“, „nur 1 × 1 m“) — oder über den vorhandenen
  Bestand an Elementen; dann werden die daraus baubaren Bühnengrößen
  vorgeschlagen (je Bühnentiefe die breiteste, mit verwendeten und übrigen
  Elementen). Jeder Vorschlag zeigt eine maßstäbliche Draufsicht. Unterstützte
  Elementgrößen: 2 × 1 m, 1 × 1 m, 2 × 0,5 m und 1 × 0,5 m (erweiterbar in
  `App\Domain\Venue\StageElementSize`); gerechnet wird lückenlos im
  0,5-m-Raster, siehe `App\Domain\Venue\StageElementPlanner`.
  **Riser** (Migration 151): Auf jeder Bühne mit festen Abmessungen lassen
  sich Riser frei platzieren — je mit optionaler Bezeichnung, Form
  (Rechteck, Kreis, Halbkreis, Dreieck), den zur Form passenden Maßen
  (Breite × Tiefe bzw. Durchmesser), Höhe und Drehung. Der Bühnenplan zeigt
  die Bühne maßstäblich in der Draufsicht (Publikum unten); Riser werden
  dort per Maus, Finger oder Pfeiltasten verschoben und die Position sofort
  gespeichert (`public/assets/js/stage-riser-editor.js`). Gespeichert wird
  der Mittelpunkt des Risers relativ zur linken Kante und zur Hinterkante.
- **Ordner im Dateiablagesystem** (Migration 148): Für Veranstaltungen und
  Kunden lässt sich per Haken im jeweiligen Formular ein Ordner auf einem
  Ziellaufwerk anlegen (Einstellungen › Ziellaufwerke, dort je Laufwerk
  „für Ordner anbieten“ aktivieren). Namensregeln und Pfade sind je
  Ziellaufwerk als Vorlagen mit Platzhaltern einstellbar (Veranstaltungs-
  ordner, Kundenordner, Veranstaltung als Unterordner des Kundenordners).
  Hat der Kunde einen Ordner, kann die Veranstaltung als dessen Unterordner
  angelegt werden. Bei den Protokollen **Nextcloud** und **ownCloud** kann
  der Ordner zusätzlich mit dem Kunden geteilt werden (Berechtigung je
  Veranstaltung/Kunde wählbar: ansehen, bearbeiten, nur hochladen).
  Nextcloud teilt dabei nativ „per E-Mail“ und verschickt die Einladung
  selbst; ownCloud kennt diesen Freigabetyp nicht, dort entsteht ein
  Freigabe-Link, den die Anwendung über die E-Mail-Vorlage „Ordner-Freigabe“
  verschickt. Je Ziellaufwerk lässt sich festlegen, dass Freigaben immer ein
  automatisch erzeugtes Passwort bekommen, und nach welcher Richtlinie
  (Länge, Zeichenarten). Das Passwort wird nur einmalig nach dem Speichern
  angezeigt und nicht gespeichert; dabei wird gefragt, ob und auf welchem
  beim Kunden hinterlegten Weg (E-Mail, Telegram, Signal) es verschickt
  werden soll – ohne Auswahl geht nichts raus. Beim Bearbeiten lässt sich
  ein neues Passwort erzeugen. Ändert sich durch das Bearbeiten der Name
  laut Namensregel, wird gefragt, ob der Ordner mit umbenannt werden soll
  (Unterordner und Freigabe bleiben erhalten); beim Löschen einer
  Veranstaltung/eines Kunden wird gefragt, ob auch der Ordner samt Inhalt
  gelöscht werden soll. Umbenennen geht mit allen Protokollen außer S3,
  Löschen mit Nextcloud/ownCloud/WebDAV, SFTP und SCP. Wird nur der Haken
  entfernt, wird die Freigabe aufgehoben, der Ordner bleibt bestehen.
- **Cloud-Speicher als Ziellaufwerk** (Migration 153): Neben WebDAV,
  Nextcloud/ownCloud, FTPS, SFTP, SCP und S3 lassen sich unter
  Einstellungen › Ziellaufwerke auch **Dropbox**, **Microsoft OneDrive**,
  **Google Drive** und **Box** anbinden. Dafür beim Anbieter eine eigene App
  registrieren (die Einstellungsseite nennt je Dienst die nötigen
  Berechtigungen und die einzutragende Weiterleitungs-URI
  `<Basis-URL>/einstellungen/speicherziele/oauth/callback`; die Basis-URL
  kommt aus Einstellungen › Integrationen), Client-ID und Client-Secret
  speichern und anschließend „Mit … verbinden“ klicken. Die Tokens werden
  automatisch erneuert. Google Drive nutzt den Bereich `drive.file`: die
  Anwendung sieht nur selbst angelegte Ordner und Dateien; der
  OAuth-Zustimmungsbildschirm muss auf „In Produktion“ stehen, sonst laufen
  Verbindungen nach 7 Tagen ab. Gelöschte Ordner landen bei Google Drive und
  Box im Papierkorb. **iCloud Drive** bietet keine Schnittstelle für Server
  und wird daher als lokal synchronisierter Ordner angebunden (absoluter
  Pfad auf dem Server, z. B. der iCloud-Drive-Ordner eines Macs oder ein per
  rclone eingebundenes iCloud Drive); der Webserver braucht Schreibrechte.
  Freigabe-Links an Kunden gibt es weiterhin nur für Nextcloud/ownCloud.
- **Cases** (Menüpunkt „Cases“, im Untermenü von „Artikel“): ein Case ist
  ein Transport-/Flightcase-Modell, das funktional wie ein Artikel behandelt
  wird — mit Hersteller (aus derselben Herstellerliste wie Artikel), eigenem
  Präfix und Beschreibung. Von jedem Case-Modell gibt es beliebig viele
  physische **Exemplare**, jedes mit eigener, automatisch vergebener
  Inventurnummer nach demselben Schema wie bei Artikeln:
  `(Hersteller-Präfix)-(Case-Präfix)-(laufende Nummer)`, z. B. `BOS-RCK-0001`.
  Jedem einzelnen Case-Exemplar (nicht dem Case-Modell als Ganzes) können
  beliebig viele Artikel zugeordnet werden — auf **Artikel-Ebene mit Menge**
  (z. B. „5× Kabel XLR“), nicht gebunden an eine konkrete Inventurnummer des
  Artikels selbst. Wird derselbe Artikel einem Case-Exemplar erneut
  hinzugefügt, wird die Menge auf den bestehenden Eintrag addiert statt eine
  zweite Zeile anzulegen. Ein Hersteller lässt sich nicht löschen, solange er
  noch von einem Case verwendet wird; ein Artikel lässt sich nicht löschen,
  solange er noch in einem Case-Exemplar gepackt ist (jeweils analog zur
  bestehenden Sperre bei Artikeln).
- **Lieferanten** (eigener Menüpunkt „Lieferanten“): Name, Adresse
  (Straße/Hausnummer, PLZ, Ort), Telefon (optional), E-Mail (optional), eine
  optionale eigene Kundennummer bei diesem Lieferanten sowie eine
  Art-Unterscheidung „Kauf“/„Zumietung“. Jeder Inventurnummer eines Artikels
  kann optional ein Lieferant zugeordnet werden.
- **Fahrzeuge** (eigener Menüpunkt „Fahrzeuge“): Fuhrpark-Stammdaten,
  kategorisiert als „Auto“ oder „Anhänger“. Jedes Fahrzeug speichert
  Bezeichnung, Kennzeichen (optional), Zuladung (kg) und Länge/Breite/Höhe
  der Ladefläche (jeweils in cm, einzeln erfasst); statt einer Höhe kann
  auch „offene Ladefläche“ angegeben werden (kein Aufbau, keine
  Höhenbegrenzung). Bei „Auto“ zusätzlich: ob eine Anhängekupplung
  vorhanden ist und, falls ja, die Anhängelast (kg). Bei „Anhänger“
  zusätzlich: das Leergewicht (kg). Außerdem Kilometerkosten (€/km,
  Migration 181): ohne eigenen Wert gilt der Standard der Kategorie aus
  „Einstellungen › Fahrzeuge“ (Auto 0,30 €, Anhänger 0,15 €, beide
  änderbar). Touren rechnen damit ihre Fahrtkosten ab (Migration 182):
  abgerechnete Kilometer der Route × Summe der Kilometerkosten der geplanten
  Fahrzeuge zzgl. Aufschlag (Standard 0 %, „Einstellungen › Fahrzeuge“), auf
  Cent gerundet; als Sammelposten oder einzelne Fahrten in Angeboten,
  Auftragsbestätigungen und Rechnungen. Ein Fahrzeug lässt sich nicht löschen,
  solange es noch in einer Beladungsliste oder einer Zugfahrzeug-Zuordnung
  verwendet wird.
- **Versicherungsliste** (je Veranstaltung unter „Dokumente › Versicherungsliste“,
  `/veranstaltungen/{id}/versicherungsliste`, Migration 144): listet alle
  ausgegebenen Exemplare (optional auch die nur geplanten, noch nicht
  ausgegebenen Stückzahlen ohne Inventarnummer) und exportiert sie als **CSV**
  (Semikolon, Dezimalkomma, UTF-8 mit BOM) oder **PDF** (Aufbau wie die
  Packliste, mit Gesamtsummen von Zeitwert und Anschaffungspreisen). Die
  Spalten sind frei wählbar (Artikelkategorie, Hersteller und Modell,
  Inventarnummer, Anschaffungsjahr, geschätzter Zeitwert, Anschaffungspreis);
  die Auswahl kann als Standard gemerkt werden. Fehlende Werte bleiben leer.
  Der **Zeitwert** wird direkt an der Inventarnummer gespeichert (Spalte
  `inventory_numbers.current_value`, gepflegt über „Bearbeiten“ der
  Inventarnummer auf der Artikel-Detailseite); die Versicherungsliste liest ihn
  nur. Zusätzlich kann je Artikel ein
  **fester Zeitwert** hinterlegt werden (Artikelformular, z. B. für XLR-Kabel),
  der für alle Exemplare ohne eigenen Wert gilt. Per **KI** (OpenAI, Schlüssel
  aus Einstellungen › KI-Werbebilder) lässt sich der Zeitwert einzelner Geräte
  (Detailseite der Inventarnummer) oder aller noch fehlenden Geräte einer
  Veranstaltung schätzen – das Ergebnis landet ebenfalls an der Inventarnummer; gleichartige
  Exemplare (gleicher Artikel, gleiches Anschaffungsjahr, gleicher Preis)
  werden dabei nur einmal angefragt. Der Anschaffungspreis ist der abweichende
  Einkaufspreis der Inventarnummer, sonst der des Artikels.
  Zusätzlich lassen sich **Fahrzeuge** aus dem Fuhrpark auf die Liste setzen
  (Abschnitt „Fahrzeuge“ der Versicherungsliste, einzeln oder alle Fahrzeuge
  der Beladungsliste auf einmal; Migration 170, Tabelle
  `rental_insurance_vehicles`). Sie erscheinen nach den Geräten, mit dem
  Kennzeichen in der Spalte Inventarnummer; Anschaffungsjahr,
  Anschaffungspreis und Zeitwert werden im Fahrzeugformular gepflegt.
- **Startseite anordnen** (Profil › Dashboard, `/profil/dashboard`, Migration
  147): Jeder Benutzer ordnet die Bereiche seiner Startseite selbst an –
  Hauptbereich (breite Spalte), Seitenleiste, untere Reihe oder ausgeblendet –
  per Ziehen oder über Auswahlfeld und Pfeile. Auch die Statistik-Diagramme
  sind einzeln verschieb- und ausblendbar. Die Anordnung gilt nur für den
  jeweiligen Benutzer. **Vorlagen** legt ein Administrator unter
  Einstellungen › System & Integrationen › Dashboard-Vorlagen
  (`/einstellungen/dashboard-vorlagen`) an; Benutzer übernehmen sie als Kopie
  und können sie weiter anpassen. **Rechte:** Jeder Bereich verlangt ein Recht
  (siehe `App\Application\Dashboard\DashboardTileCatalog`). Ohne dieses Recht
  erscheint er weder auf der Startseite noch im Editor noch in einer Vorlage –
  weder eine eigene Anordnung noch eine Vorlage schaltet Bereiche frei.
- **Umsatzziele** (Einstellungen › Firma & Steuern › Umsatzziele,
  `/einstellungen/umsatzziele`, Migration 146): frei benennbare Umsatzziele
  und -grenzen, z. B. „Liebhabereigrenze“ oder „Kleinunternehmergrenze“. Jedes
  Ziel hat einen **Standardbetrag, der für jedes Jahr gilt**, und lässt sich
  **je Jahr anpassen** (Jahr oben wählen, Betrag in der Spalte „Betrag
  {Jahr}“ eintragen; leer = Standardbetrag). Die Art unterscheidet ein Ziel,
  das erreicht werden soll, von einer Grenze, die eingehalten werden soll
  (Warnung ab 80 %). Der Stand je Ziel steht im Bericht **Einnahmen und
  Ausgaben** (`/berichte/einnahmen-ausgaben`) für das dort gewählte Jahr,
  gemessen an den Einnahmen (bezahlte Rechnungen, brutto).
- **Abschreibungen (AfA)** (Bericht `/berichte/abschreibungen`, Migration
  146): lineare Abschreibung je Inventarnummer aus Anschaffungsdatum und
  Einkaufspreis (eigener Preis der Inventarnummer, sonst der des Artikels) —
  je Jahr Abschreibung, Buchwert am Jahresanfang/-ende und Summen, mit
  CSV-Export. Verkaufte Exemplare werden bis zum Monat vor dem Verkauf
  abgeschrieben, der Restbuchwert wird im Verkaufsjahr ausgebucht. Exemplare
  ohne Anschaffungsdatum oder Einkaufspreis werden gesondert aufgelistet. Die
  Detailseite jeder Inventarnummer zeigt ihren vollständigen
  Abschreibungsplan. Die Werte werden nicht gespeichert, sondern stets neu
  berechnet (`App\Domain\Depreciation\DepreciationCalculator`).
  **Einstellungen** unter Firma & Steuern › Abschreibungen
  (`/einstellungen/abschreibungen`): Standard-Nutzungsdauer, abweichende
  Nutzungsdauer je Artikelkategorie (vererbt sich auf Unterkategorien),
  GWG-Grenze für die Sofortabschreibung (Standard 800 €, 0 = aus),
  Anschaffungsjahr monatsgenau oder mit voller Jahresrate sowie ein
  Erinnerungswert. Cases/Racks sind nicht enthalten.
- **Beladungsliste** (je Veranstaltung über „Beladungsliste“ auf der
  Veranstaltungs-Detailseite, `/veranstaltungen/{id}/beladung`): ordnet die
  bereits **ausgegebenen** Posten einer Veranstaltung (konkrete
  Inventarnummer, siehe Ausgabe-Checkliste) einzeln einem Fahrzeug zu — rein
  geplante Artikel+Menge-Posten ohne Ausgabe erscheinen hier bewusst nicht.
  Je Fahrzeug wird aus den Artikelgewichten (`Article::$weightValue`/
  `$weightUnit`) automatisch das Gesamtgewicht berechnet und gegen die
  Zuladung geprüft; fehlt ein Gewicht oder die Zuladung, wird das klar als
  „unbekannt“ statt als „nicht überladen“ angezeigt. Für Anhänger lässt
  sich zusätzlich ein ziehendes Auto zuordnen (nur Autos mit vorhandener
  Anhängekupplung werden zur Auswahl angeboten); dabei wird geprüft, ob
  Leergewicht + Beladung des Anhängers die Anhängelast des Zugfahrzeugs
  überschreitet. Die gesamte Berechnung steckt in der reinen, von der
  Datenbank unabhängigen Klasse `App\Domain\Vehicle\VehicleLoadCalculator`
  (plus `App\Domain\Article\WeightConverter` für die g/kg-Umrechnung).
- **Vermietung an Endkunden** (Menüpunkt „Vermietung“): eine Vermietung hat
  einen Kunden, Start-/Enddatum, Veranstaltungsname, Veranstaltungsort sowie
  editierbare Einsatztage (gedeckelt auf die Anzahl Tage zwischen Start- und
  Enddatum). Artikel werden **auf Artikel-Ebene mit Menge** geplant (analog
  zu Cases), noch ohne konkrete Inventurnummer. Für die tatsächliche
  **Ausgabe** gibt es eine eigene Checkliste (`/vermietungen/{id}/ausgabe`):
  dort wird das tatsächlich verliehene Material anhand der Inventarnummer
  erfasst — entweder per Dropdown oder über ein eigenes, autofokussiertes
  Barcode-Scanner-Eingabefeld (Inventarnummer scannen/eintippen, Enter),
  inklusive Sperre gegen doppelte/überlappende Vergabe derselben
  Inventarnummer an zwei sich zeitlich überschneidende Vermietungen. Hat ein
  Artikel Zubehör hinterlegt, muss dessen Vollständigkeit vor der Ausgabe in
  einem Modal bestätigt werden. Für die **Rückgabe** gibt es eine analoge
  Checkliste (`/vermietungen/{id}/rueckgabe`, ebenfalls per Dropdown oder
  Barcode-Scanner) inkl. Bestätigung eines Funktionstests je Rückgabe; ist
  der Funktionstest nicht erfolgreich, wird ein Schaden gemeldet (siehe
  „Schadensmodul“) und auf Wunsch ein RMA-Vorgang für die betroffene
  Inventarnummer angelegt. Ein **Kalender** (`/kalender`)
  zeigt monatsweise, welches Material an welchem Tag unterwegs ist.
- **Kunden-Checkliste** (Vollständigkeitsprüfung beim Abbau): auf jeder
  Veranstaltungs-Detailseite lässt sich ein öffentlicher, geheimer Link
  erzeugen (`/kundencheckliste/{token}`), über den der Kunde — ganz ohne
  eigenes Benutzerkonto — die für ihn aktuell ausgegebenen Artikel selbst
  abhaken kann. Der Link kann manuell geteilt UND/ODER automatisch per
  E-Mail verschickt werden (Vorlauf + Ein/Aus-Schalter unter Einstellungen
  -> Erinnerungen, versendet über denselben Cronjob wie die Abhol-/
  Rückgabe-Erinnerungen, siehe `bin/send-rental-reminders.php`). Der Link
  wird automatisch ungültig, sobald alle Artikel der Veranstaltung
  zurückgegeben wurden. Die Bestätigungen des Kunden sind bewusst eine
  reine Kundenansicht und werden NICHT in der internen Rückgabe-Checkliste
  angezeigt.
- **DATEV-Export für den Steuerberater** (Einstellungen → Integrationen →
  DATEV): erzeugt für einen Zeitraum ein ZIP-Paket mit einem
  DATEV-Buchungsstapel im offiziellen DATEV-Format (EXTF, CSV,
  Formatversion 13) und den Belegen als PDF. Enthalten sind alle
  finalisierten Ausgangsrechnungen (nach Rechnungsdatum),
  Rechnungskorrekturen/Stornorechnungen und optional die Eingangsbelege aus
  der Belege-Verwaltung. Ausgangsrechnungen werden brutto vom Debitor
  (Sammelkonto oder Einzelkonto je Kunde aus der Kundennummer) an das
  passende Erlöskonto gebucht (19 %/7 %/steuerfrei/Kleinunternehmer,
  Vorschlagskonten für SKR 03/SKR 04, frei überschreibbar), Eingangsbelege
  vom Aufwandskonto der Belegkategorie an das Kreditoren-Sammelkonto. Der
  Stapel wird nicht festgeschrieben, Auffälligkeiten (z. B. unbekannter
  Steuersatz, fehlende Belegdatei) stehen in `Hinweise.txt`. Das Paket kann
  heruntergeladen, per Knopfdruck an die hinterlegte E-Mail-Adresse des
  Steuerberaters geschickt oder monatlich/vierteljährlich automatisch
  versendet werden (Cronjob `bin/send-datev-export.php`, siehe unten).
- **Backup-Export/-Import**: unter „Einstellungen → Sicherung" lässt sich
  jederzeit eine vollständige ZIP-Sicherung herunterladen (gesamte
  Datenbank + alle Dateien aus `storage/uploads/`) und — nach einer
  deutlich markierten Sicherheitsabfrage, da das **unwiderruflich alle
  aktuellen Daten ersetzt** — auch wieder einspielen. Dieselbe
  Wiederherstellung steht alternativ auch direkt im Installations-
  Assistenten zur Verfügung (siehe „Setup" oben). Details siehe Abschnitt
  „Backup / Sicherung" unten.
- **Partner-Instanzen** (Migration 160): Installationen dieser Software
  lassen sich miteinander befreunden (*Einstellungen › Partner-Instanzen*).
  Eine Seite erstellt einen Einladungslink, die andere gibt ihn ein und legt
  Rabatt und Einstellungen fest, danach bestätigt die einladende Seite.
  Standard ist der gleiche Rabatt in beide Richtungen; unterschiedliche
  Rabatte und jede spätere Änderung gelten erst nach Zustimmung beider
  Seiten. Unter *Veranstaltungen › Partner* (und in der Box „Partner“ auf
  jeder Veranstaltung) lässt sich der Materialpool eines Partners mit
  Verfügbarkeit und rabattierten Preisen ansehen und Material anfragen; je
  Partner ist einstellbar, ob dessen Anfragen automatisch als Veranstaltung
  eingetragen und zugesagt werden. Techniker des Partners lassen sich mit
  Gewerk, Anzahl und Wunsch-Techniker anfragen. Rechnungen aus solchen
  Veranstaltungen übernehmen den Partnerrabatt. Für die Verbindung muss die
  Basis-URL unter *Einstellungen › Integrationen* gesetzt und von der
  anderen Instanz aus erreichbar sein. Protokoll und Details:
  `docs/partner-instanzen-api.md`.
- **Online-Zahlung per PayPal oder SumUp** (Migration 163): unter
  *Einstellungen › Online-Zahlung* lassen sich PayPal (REST-App: Client-ID +
  Secret, wahlweise Sandbox) und SumUp (API-Schlüssel + Händlercode, Bezahlung
  per Karte/Apple Pay/Google Pay über die SumUp-Bezahlseite) aktivieren. Jede
  versendete Rechnung bekommt dann einen geheimen Zahlungslink
  `/zahlung/{token}` (ohne Login erreichbar), der auf der Rechnungs-
  Detailseite angezeigt und über den Platzhalter `{{payment_link_html}}`
  automatisch in die Rechnungs-E-Mail eingefügt wird. Der Betrag wird immer
  serverseitig berechnet (Brutto inkl. ausgestellter Rechnungskorrekturen).
  Nach der Rückkehr vom Anbieter bzw. per SumUp-Webhook
  (`/api/payments/sumup/webhook`) fragt die Anwendung den Zahlungsstatus beim
  Anbieter ab und markiert die Rechnung bei vollständiger Zahlung automatisch
  als bezahlt; alle Zahlungsversuche erscheinen auf der Rechnungs-
  Detailseite. Voraussetzung: Basis-URL unter *Einstellungen › Integrationen*.
- **Seitentitel**: jede Funktionsseite setzt einen passenden HTML-`<title>`
  nach dem Schema „(Funktionalität) - Materialverleih Verwaltung“
  (`View::page()`/`resources/views/layout.php`).

## Setup

**Empfohlener Weg für eine neue Installation: der Web-Installer.** Statt der
manuellen Schritte unten kann eine leere, bereits angelegte Datenbank (z. B.
über das Hosting-Panel erstellt) über `public/install.php` eingerichtet
werden — ähnlich dem Installer von WordPress. Der Assistent prüft die
Systemvoraussetzungen, nimmt die Datenbankzugangsdaten entgegen, spielt dabei
automatisch **alle** Migrationen aus `database/migrations/` der Reihe nach
ein (über `App\Infrastructure\Migrations\MigrationRunner`, idempotent — ein
Fehlschlag mitten im Lauf lässt sich nach Behebung einfach durch erneutes
Aufrufen von `install.php` fortsetzen) und legt anschließend einen
frei wählbaren Administrator-Zugang an (E-Mail/Passwort), statt des früher
fest hinterlegten Seed-Admins. Die Konfiguration wird automatisch unter
`storage/database.yaml` abgelegt (fällt der Installer beim Schreiben auf ein
Berechtigungsproblem, zeigt er den YAML-Inhalt zum manuellen Kopieren an).
Nach erfolgreichem Abschluss hinterlegt der Installer eine Sperrdatei
(`storage/installed.lock`) und verweigert danach jeden weiteren Aufruf —
ein erneutes Setup (z. B. um ein vergessenes Admin-Passwort zurückzusetzen)
ist nur durch gezieltes Löschen dieser Datei auf Dateisystemebene möglich.
Ruft man `public/` unkonfiguriert auf (kein `storage/database.yaml`
vorhanden), leitet die Anwendung automatisch zu `/install.php` weiter.
In Schritt 2 lässt sich zudem optional eine **SSL-CA-Zertifikatsdatei**
hochladen, um die Datenbankverbindung verschlüsselt (TLS/SSL) aufzubauen —
siehe Abschnitt „DB-Zugangsdaten konfigurieren" weiter unten für Details.

**Alternative in Schritt 2: aus einer Sicherung wiederherstellen.** Statt
die Datenbank frisch einzurichten, kann im Installer stattdessen eine zuvor
unter „Einstellungen → Sicherung" exportierte Backup-ZIP hochgeladen werden
(z. B. bei einem Server-Umzug) — siehe Abschnitt „Backup / Sicherung"
unten. Enthält die Sicherung bereits eigene Administrator-Zugänge, fragt
der Assistent danach, ob zusätzlich noch ein weiterer angelegt werden soll.

**Schritt 4: Integrationen (optional).** Nach dem Administrator-Zugang führt
der Assistent nacheinander durch alle Integrationen: Basis-URL,
Online-Zahlungen (PayPal, SumUp), KI-Funktionen (OpenAI-API-Schlüssel und
Bildmodell), Routenplanung (OpenRouteService-Schlüssel und Puffer), Google
Merchant Center, Google Unternehmensprofil (Client-ID/-Secret), WhatsApp
Business und DATEV-Export (Grunddaten). Jeder Schritt kann gespeichert oder übersprungen werden,
„Alle weiteren Integrationen überspringen" beendet den Assistenten sofort.
Die Installation selbst (inkl. `storage/installed.lock`) ist zu diesem
Zeitpunkt bereits abgeschlossen; nur die Sitzung, die sie abgeschlossen hat,
darf diese Schritte noch durchlaufen. Alles, was eine Anmeldung voraussetzt
(Upload der Google-Service-Account-Datei, „Mit Google verbinden",
„Verbindung testen" der Routenplanung, DATEV-Kontenzuordnung und
automatischer Versand), bleibt in den Einstellungen.

**Hinweis zur Testabdeckung:** `MigrationRunner` und die Installer-Logik
(Konfigurationsdatei schreiben/lesen, Admin-Anlage) wurden ausführlich gegen
SQLite sowie per Lint/Regex-Prüfung gegen alle realen Migrationsdateien
getestet; ein vollständiger Durchlauf aller Migrationen gegen einen echten
MariaDB-/MySQL-Server konnte in der Entwicklungsumgebung jedoch nicht
durchgeführt werden (kein DB-Server verfügbar). Vor dem produktiven Einsatz
daher einmal gegen eine Test-/Wegwerf-Datenbank durchlaufen lassen.

**Künftige Migrationen bei einer bestehenden Installation:** statt die
Dateien weiterhin einzeln per Hand mit `mysql -u root -p < ...` einzuspielen
(siehe die Liste unten, die aus historischen Gründen weiterhin funktioniert),
kann ab jetzt einfach

```bash
php bin/migrate.php
```

ausgeführt werden — zieht automatisch alle noch fehlenden Migrationen aus
`database/migrations/` nach (nutzt denselben `MigrationRunner` wie der
Installer, über die bestehende `storage/database.yaml`-Konfiguration).

**Migrationen bisher per Hand eingespielt?** Dann fehlen sie in der Tabelle
`schema_migrations`, und `php bin/migrate.php` würde sie erneut ausführen.
Einmalig vorher

```bash
php bin/mark-applied-migrations.php
```

ausführen: Das Skript leitet aus jeder noch nicht eingetragenen Migration die
erwarteten Tabellen, Spalten (inkl. Typ bei `MODIFY`), Indizes und
Constraints ab und vergleicht sie mit `information_schema`. Ohne Option wird
nur berichtet; mit `--apply` werden die nachweislich eingespielten Migrationen
eingetragen. Reine Daten-Migrationen (nur `INSERT`/`UPDATE`) lassen sich nicht
am Schema prüfen und werden nur mit `--include-unverifiable` mit eingetragen.
Als „TEILWEISE“ oder „FEHLT“ gemeldete Migrationen bleiben offen und müssen
vor `php bin/migrate.php` geprüft bzw. von Hand vervollständigt werden.

---

**Manueller Weg (alternativ, z. B. für eine komplett neue Installation ohne
den Installer):**

1. **Datenbank anlegen**

   ```bash
   mysql -u root -p -e "CREATE DATABASE materialverleih CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"
   mysql -u root -p --default-character-set=utf8mb4 materialverleih < database/schema.sql
   ```

   (`schema.sql` legt die Datenbank nicht selbst an, sondern wird in die
   angegebene Datenbank geladen.)

   `schema.sql` vermerkt in `schema_migrations`, welche Migrationen es
   bereits enthält. Sobald `storage/database.yaml` eingerichtet ist (Schritt
   weiter unten), zieht `php bin/migrate.php` alle neueren Migrationen nach,
   falls der Snapshot einmal hinter `database/migrations/` zurückliegt.

   **Bestehende Installation aktualisieren:** Wer die Software bereits im
   Einsatz hat (vor Einführung der Hersteller-/Artikel-Präfixe für
   Inventurnummern), führt stattdessen die Migration aus, statt die
   Datenbank neu anzulegen:

   ```bash
   mysql -u root -p materialverleih < database/migrations/001_add_prefixes.sql
   ```

   Vorher unbedingt ein Backup anlegen. Bestehende Hersteller und Artikel
   haben danach zunächst kein Präfix; die Anwendung fordert es beim
   nächsten Speichern über „Hersteller“ bzw. „Artikel bearbeiten“ ein.
   Bereits vergebene Inventurnummern bleiben unverändert nutzbar, auch
   wenn sie (noch) nicht dem neuen Format entsprechen.

   Wer die Software bereits **vor Einführung der Kundenverwaltung** im
   Einsatz hat, führt zusätzlich diese Migration aus (legt nur die neue
   Tabelle `customers` an, keine bestehenden Daten betroffen):

   ```bash
   mysql -u root -p materialverleih < database/migrations/002_add_customers.sql
   ```

   Wer die Software bereits **vor Einführung der Cases** im Einsatz hat,
   führt zusätzlich diese Migration aus (legt nur die drei neuen Tabellen
   `case_items`, `case_inventory_numbers` und `case_content_items` an, keine
   bestehenden Daten betroffen):

   ```bash
   mysql -u root -p materialverleih < database/migrations/003_add_cases.sql
   ```

   Wer die Software bereits **vor Einführung der Lieferantenverwaltung** im
   Einsatz hat, führt zusätzlich diese Migration aus (legt die Tabelle
   `suppliers` an und ergänzt `inventory_numbers` um die optionale Spalte
   `supplier_id`):

   ```bash
   mysql -u root -p materialverleih < database/migrations/004_add_suppliers.sql
   ```

   Wer die Software bereits **vor Einführung der Vermietung** im Einsatz
   hat, führt zusätzlich diese Migration aus (legt die drei neuen Tabellen
   `rentals`, `rental_items` und `rental_issued_items` an, keine
   bestehenden Daten betroffen):

   ```bash
   mysql -u root -p materialverleih < database/migrations/005_add_rentals.sql
   ```

   Wer die Software bereits **vor Einführung der Einkaufspreise/Kundennummer**
   im Einsatz hat, führt zusätzlich diese Migration aus (ergänzt
   `suppliers.customer_number`, `articles.purchase_price` und
   `inventory_numbers.purchase_price`, keine bestehenden Daten betroffen):

   ```bash
   mysql -u root -p materialverleih < database/migrations/006_add_prices_and_customer_number.sql
   ```

   Wer die Software bereits **vor Einführung von Artikel-Zubehör und der
   Rückgabe-Checkliste** im Einsatz hat, führt zusätzlich diese Migration aus
   (legt die neue Tabelle `article_accessories` an und ergänzt `rental_items`
   um `accessory_checked` sowie `rental_issued_items` um `returned_at`/
   `function_test_passed`, keine bestehenden Daten betroffen):

   ```bash
   mysql -u root -p materialverleih < database/migrations/007_add_accessories_and_returns.sql
   ```

   Wer die Software bereits **vor Einführung der Benutzerverwaltung/
   Authentifizierung** im Einsatz hat, führt zusätzlich diese Migration aus
   (legt die neuen Tabellen `users`, `login_challenges` und `smtp_settings`
   an und seedet einen Standard-Administrator, keine bestehenden Daten
   betroffen):

   ```bash
   mysql -u root -p materialverleih < database/migrations/008_add_users_and_auth.sql
   ```

   **Wichtig:** Ab dieser Migration verlangt die Anwendung einen Login (siehe
   Abschnitt „Anmeldung / Benutzerverwaltung“ unten). Der seed-Administrator
   (E-Mail `admin@materialverleih.local`, Passwort `ChangeMe!2026`) muss nach
   dem ersten Login umgehend durch ein eigenes Passwort ersetzt werden — die
   Anwendung erzwingt das ohnehin (`must_change_password`), aber die
   Zugangsdaten sind öffentlich bekannt und dürfen nicht produktiv bestehen
   bleiben.

   **Weitere Migrationen für bereits bestehende Installationen:** jede
   nachträglich eingeführte Funktion bringt ihre eigene, nummerierte
   Migration mit, die bei einem Update **manuell** nachgezogen werden muss
   (die Anwendung führt keine Migrationen automatisch aus). Nach einem
   `git pull`/Code-Update immer prüfen, welche der folgenden Dateien noch
   nicht eingespielt wurden, und sie **der Reihe nach** ausführen:

   ```bash
   mysql -u root -p materialverleih < database/migrations/009_add_electrical_inspection_flag.sql
   mysql -u root -p materialverleih < database/migrations/010_add_electrical_inspections.sql
   mysql -u root -p materialverleih < database/migrations/011_add_venues.sql
   mysql -u root -p materialverleih < database/migrations/012_add_billing_fields.sql
   mysql -u root -p materialverleih < database/migrations/013_add_price_tiers.sql
   mysql -u root -p materialverleih < database/migrations/014_make_event_location_nullable.sql
   mysql -u root -p materialverleih < database/migrations/015_add_company_settings.sql
   mysql -u root -p materialverleih < database/migrations/016_add_legal_settings.sql
   mysql -u root -p materialverleih < database/migrations/017_add_webauthn_credentials.sql
   mysql -u root -p materialverleih < database/migrations/018_add_user_default_page_size.sql
   mysql -u root -p materialverleih < database/migrations/019_add_user_locale.sql
   mysql -u root -p materialverleih < database/migrations/020_add_label_printers.sql
   mysql -u root -p materialverleih < database/migrations/021_add_offers.sql
   mysql -u root -p materialverleih < database/migrations/022_add_company_logo_options.sql
   mysql -u root -p materialverleih < database/migrations/023_add_user_names_password_setup_and_two_factor_enforcement.sql
   mysql -u root -p materialverleih < database/migrations/024_add_venue_power_connections.sql
   mysql -u root -p materialverleih < database/migrations/025_add_user_sessions.sql
   mysql -u root -p materialverleih < database/migrations/026_add_company_brand_name.sql
   mysql -u root -p materialverleih < database/migrations/027_add_smtp_reply_to_and_archive_bcc.sql
   mysql -u root -p materialverleih < database/migrations/028_add_email_templates.sql
   mysql -u root -p materialverleih < database/migrations/029_add_smtp_archive_categories.sql
   mysql -u root -p materialverleih < database/migrations/030_add_offer_pdf_template.sql
   ```

   **Weitere, neuere Migrationen (031–063)** ergänzen u. a. Rechnungen,
   Preisstaffeln, CalDAV-Kalender und API-Tokens — siehe `database/migrations/`
   für die vollständige, fortlaufend nummerierte Liste; jede bestehende
   Installation zieht beim Update alle noch fehlenden Dateien in
   aufsteigender Reihenfolge nach.

   **Migration 064 (`database/migrations/064_convert_pdf_settings_to_rich_html.sql`)
   ist für jede bestehende Installation mit bereits gepflegten
   Angebots-/Rechnungsvorlagen-Texten Pflicht**, sobald die neue
   Rich-Text-Bearbeitung (fett/kursiv/unterstrichen/Überschriften/Listen/
   Ausrichtung, ähnlich Word/LibreOffice Writer) für die PDF-Einleitungs-/
   Schlusstexte genutzt werden soll: sie benennt `intro_markdown`/
   `closing_markdown` in `intro_html`/`closing_html` um (Speicherformat
   wechselt von Markdown zu einem vom neuen Editor gelieferten HTML-Fragment,
   siehe `App\Infrastructure\RichText\HtmlSanitizer`). Bestehende Texte gehen
   dabei nicht verloren, erscheinen aber zunächst als ein einzelner,
   unformatierter Absatz und können danach im neuen Editor bei Bedarf manuell
   nachformatiert werden:

   ```
   mysql -u root -p materialverleih < database/migrations/064_convert_pdf_settings_to_rich_html.sql
   ```

   Kurzüberblick, was jede davon bringt (Details im jeweiligen Datei-Kopf):

   | Migration | Funktion |
   |---|---|
   | 009 | Flag „Elektroprüfung nötig“ je Artikel |
   | 010 | Tabelle für Elektroprüfungen (DGUV V3) je Inventurnummer |
   | 011 | Veranstaltungsorte (Stammdaten, optional mit Karte) |
   | 012 | Abrechnungs-Flag + Preis pro Einsatztag je Artikel |
   | 013 | Preisstaffelung (Aufschlag % je Einsatztage) |
   | 014 | Veranstaltungsort-Feld optional (ein Feld statt zwei) |
   | 015 | Firmeneinstellungen (Name/Adresse/Logo) |
   | 016 | Vermietbedingungen/Impressum/Datenschutzerklärung |
   | 017 | Passkey-/WebAuthn-Anmeldung |
   | 018 | Standard-Seitengröße für paginierte Listen (pro Benutzer) |
   | 019 | Sprachpräferenz Deutsch/Englisch (pro Benutzer) — **ohne diese Migration bleibt der Sprachumschalter „DE \| EN“ im Header wirkungslos** |
   | 020 | Etikettendrucker-Verwaltung (Brother P-touch u. a.) |
   | 021 | Angebote (Kostenvoranschläge), unabhängig von Veranstaltungen |
   | 022 | Logo-Optionen: maximale Höhe im Header, optionales Dark-Mode-Logo |
   | 023 | Vor-/Nachname je Benutzer, passwortloses Anlegen mit Passwort-Einrichtungslink, erzwungene 2FA-Einrichtung |
   | 024 | Stromanschlüsse je Veranstaltungsort (Typ, Leitungsschutzschalter, RCD-Auslösestrom, Ort) + optionaler Hausmeister-Kontakt |
   | 025 | Aktive Sitzungen je Benutzer (Geräte-/Browser-Info, einzeln oder gesammelt beendbar) |
   | 026 | Optionaler Markenname in den Firmeneinstellungen (Alt-Text des Logos) |
   | 027 | SMTP: optionale Reply-To-Adresse + optionale Archivierungsadresse (BCC bei jeder ausgehenden Mail) |
   | 028 | Admin-bearbeitbare E-Mail-Vorlagen (Betreff + HTML-Inhalt) für alle vom System versendeten Mails |
   | 029 | SMTP: Steuerung, welche Mail-Kategorien bei gesetzter Archivierungsadresse tatsächlich per BCC archiviert werden |
   | 030 | Admin-bearbeitbarer Einleitungs-/Schlusstext im Angebots-PDF-Dokument selbst |
   | 031 | Rechnungseinstellungen (Kleinunternehmer-Regelung, Steuersatz, Rechnungsnummern-Präfix, Zahlungsziel, Bankverbindung) + Sequenz-Tabelle für die fortlaufende Rechnungsnummer |
   | 032 | Admin-bearbeitbarer Einleitungs-/Schlusstext im Rechnungs-PDF-Dokument selbst |
   | 033 | Rechnungen (unabhängig von Angeboten und Veranstaltungen, optional aus beiden erstellbar) |
   | 034 | Admin-bearbeitbare "Rechnung per E-Mail"-Vorlage + neue Mail-Archivierungskategorie dafür |
   | 035 | Belege (eingehende Lieferantenrechnungen/-quittungen als PDF-Upload, je einem Lieferanten zugeordnet) |
   | 036 | Optionale Verknüpfung von Inventurnummern mit einem Beleg (inventory_numbers.receipt_id), sodass mehrere Inventurnummern denselben Lieferanten über einen gemeinsamen Beleg beziehen können, statt ihn einzeln anzugeben |
   | 037 | Preis-Einstellungen (Zubehörpauschale, gilt für Angebote UND Rechnungen) + Zubehörpauschale-Snapshot/Kombirabatt-Spalten auf invoices |
   | 038 | Zubehörpauschale-Snapshot/Kombirabatt-Spalten auf offers (analog zu Migration 037) |
   | 039 | Verbindungseinstellungen für den Beleg-Posteingang (E-Mail-Postfach, IMAP/POP3) |
   | 040 | Allow-Liste der Absenderadressen für den Beleg-Posteingang |
   | 041 | Eingesammelte Beleg-Posteingang-Nachrichten und ihre Anhänge |
   | 042 | Optionale Benutzer-Benachrichtigung per E-Mail bei neuen Beleg-Posteingang-Nachrichten |
   | 043 | VAPID-Schlüssel/Einstellungen + Browser-Push-Subscriptions (Web Push, zusätzlich zur E-Mail-Benachrichtigung bei neuen Beleg-Posteingang-Nachrichten) |
   | 044 | Ziellaufwerke (externe Speicherziele: WebDAV/Nextcloud, FTPS, SFTP, SCP, S3) für den automatischen Dokument-Push |
   | 045 | Zuordnung Dokumenttyp (Rechnung/Angebot/Packliste/Beleg) -> Ziellaufwerk(e) + Ablagepfad-Vorlage |
   | 046 | Protokoll jedes automatischen Dokument-Pushs (Erfolg/Fehlschlag je Ziellaufwerk) |
   | 047 | Reparatur-Art (`kind`: extern/eigenreparatur) + Arbeitszeit (`worked_hours`) bei RMA-Vorgängen |
   | 048 | Verknüpfung von Belegen (Ersatzteil-Einkäufen) zu einem RMA-Vorgang (`rma_receipts`) |
   | 049 | Stammdaten-Katalog für abrechenbare Arbeitszeit-Typen (`labor_time_articles`) |
   | 050 | Arbeitszeit-Positionen eines Angebots (`offer_labor_items`) |
   | 051 | Arbeitszeit-Positionen einer Rechnung (`invoice_labor_items`) |
   | 066 | Gemeinsames PDF-Design (Akzentfarbe/Logo-Position) für Angebot/Rechnung (`pdf_design_settings`) |
   | 067 | Automatische Abhol-/Rückgabe-Erinnerungen: Vorlauf-Einstellung + Versand-Log (`rental_reminder_settings`, `rental_reminders`) |
   | 072 | Verkauf einzelner Artikel-Exemplare aus dem Bestand (`sales`) + optionale Versandkosten auf Rechnungen (`invoices.shipping_amount`) |

   **Beleg-Posteingang per Cronjob (WICHTIG nach Migration 039–042):** der
   automatische Import läuft NICHT im Web-Request, sondern muss zusätzlich
   als Cronjob eingerichtet werden — `bin/import-receipt-emails.php`, siehe
   Einstellungen → Mailserver im Admin-Bereich für den auf dem jeweiligen
   Server tatsächlich gültigen Pfad und eine fertige Beispiel-Cronjob-Zeile.
   Ohne eingerichteten Cronjob (oder solange "Import aktivieren" nicht
   angehakt ist) bleibt der Posteingang leer, es passiert aber auch sonst
   nichts Schädliches.

   **Abhol-/Rückgabe-Erinnerungen per Cronjob (nach Migration 067):** erinnert
   Kunden automatisch per E-Mail an den Abhol- bzw. Rückgabetermin einer
   Vermietung (Voraussetzung: der jeweilige Termin ist unter "Logistik" bei
   der Vermietung hinterlegt, siehe `pickup_at`/`return_at`). Läuft NICHT im
   Web-Request, sondern muss als Cronjob eingerichtet werden —
   `bin/send-rental-reminders.php`, empfohlen **stündlich**, da der Vorlauf
   in Stunden konfiguriert wird (Einstellungen → Erinnerungen):

   ```
   0 * * * * /usr/bin/php /pfad/zum/projekt/bin/send-rental-reminders.php >> /pfad/zum/projekt/storage/logs/rental-reminders.log 2>&1
   ```

   Ohne eingerichteten Cronjob bleiben Vermietungen einfach unerinnert, es
   passiert sonst nichts Schädliches. Jede Erinnerungsart wird pro
   Vermietung nur einmal automatisch verschickt (siehe `rental_reminders`).

   **DATEV-Export per Cronjob (nach Migration 143):** schickt den letzten
   abgeschlossenen Monat bzw. das letzte Quartal automatisch als DATEV-Paket
   an den Steuerberater (Einstellungen → Integrationen → DATEV → „Export
   automatisch per E-Mail senden“, SMTP muss eingerichtet sein). Empfohlen
   **täglich** — versendet wird erst ab dem eingestellten Tag des
   Folgemonats und jeder Zeitraum nur einmal (Protokoll `datev_exports`):

   ```
   15 6 * * * /usr/bin/php /pfad/zum/projekt/bin/send-datev-export.php >> /pfad/zum/projekt/storage/logs/datev-export.log 2>&1
   ```

   Mit `--force` lässt sich der Zeitraum erneut bzw. vor dem Versandtag
   verschicken.

   **Wochenübersicht der Prüfungen per Cronjob (nach Migration 190):**
   verschickt optional einmal pro Woche eine E-Mail mit allen Prüfungen, die
   bald fällig, abgelaufen, noch nicht durchgeführt oder nicht bestanden sind
   (Einstellungen → Prüfungen → Wochenübersicht, SMTP muss eingerichtet
   sein). Empfohlen **täglich** — verschickt wird nur am gewählten Wochentag
   und höchstens einmal pro Tag; `--force` verschickt sofort:

   ```
   0 7 * * * /usr/bin/php /pfad/zum/projekt/bin/send-inspection-digest.php >> /pfad/zum/projekt/storage/logs/inspection-digest.log 2>&1
   ```

   **Rückgaben an Lieferanten per Cronjob (nach Migration 199):** erinnert
   alle aktiven Benutzer mit dem Recht „Fremdanmietungen“ per E-Mail (und
   optional Push) an fällige Rückgaben von fremd angemietetem Material und
   warnt einmal bei überschrittener Frist. Der Vorlauf in Tagen steht unter
   Einstellungen → Fremdanmietungen. Empfohlen **stündlich**:

   ```
   0 * * * * /usr/bin/php /pfad/zum/projekt/bin/send-subrental-reminders.php >> /pfad/zum/projekt/storage/logs/subrental-reminders.log 2>&1
   ```

   **Bildoptimierung (nach Migration 191, optional):** braucht ImageMagick
   auf dem Server (`apt install imagemagick`, Befehl `magick` oder
   `convert`). Unter Einstellungen → Bildoptimierung lassen sich neue Bilder
   beim Hochladen automatisch komprimieren (Stufe gering/mittel/stark) und
   bestehende Bilder nachträglich optimieren. Bei sehr vielen Bildern geht
   das auch ohne Zeitlimit auf der Kommandozeile (`--again` komprimiert
   bereits optimierte Bilder erneut); KI-Werbebilder bleiben unverändert:

   ```
   /usr/bin/php /pfad/zum/projekt/bin/optimize-images.php
   ```

   **Automatische Sicherung per Cronjob (nach Migration 156):** überträgt die
   vollständige Sicherungs-ZIP regelmäßig auf die ausgewählten Speicherziele
   der Dokumentablage (Einstellungen → Sicherung → „Automatische Sicherung
   auf Speicherziele“). Die Seite zeigt die zum gewählten Rhythmus passende,
   fertige Crontab-Zeile mit den auf diesem Server gültigen Pfaden, z. B.
   täglich um 03:15:

   ```
   15 3 * * * /usr/bin/php /pfad/zum/projekt/bin/run-automatic-backup.php >> /pfad/zum/projekt/storage/logs/automatic-backup.log 2>&1
   ```

   Jeder Lauf wird in `backup_runs` protokolliert und auf der Seite
   angezeigt. Mit `--force` läuft die Sicherung auch bei deaktivierter
   Einstellung.

   **Änderungsprotokoll prüfen und bereinigen (nach Migration 195):**
   prüft täglich die Hash-Kette des Änderungsprotokolls, löscht Einträge
   nach Ablauf der Aufbewahrungsfrist von 10 Jahren und benachrichtigt bei
   einer Unstimmigkeit alle Benutzer mit dem Recht „Änderungsprotokoll
   einsehen“ per E-Mail (Details: `docs/aenderungsprotokoll.md`).
   `--verify` bzw. `--no-purge` prüft nur, ohne zu bereinigen:

   ```
   45 3 * * * /usr/bin/php /pfad/zum/projekt/bin/audit-log.php >> /pfad/zum/projekt/storage/logs/audit-log.log 2>&1
   ```

   Ein bequemer Weg, offene Migrationen zu finden: die Namen der bereits
   angelegten Tabellen mit `SHOW TABLES;` gegen die obige Liste abgleichen,
   oder einfach alle Dateien ab der zuletzt bekannten Nummer der Reihe nach
   ausführen — bereits vorhandene Spalten/Tabellen führen zu einem Fehler,
   den man dann für genau diese eine Datei ignorieren kann.

2. **DB-Zugangsdaten konfigurieren (außerhalb des Projekt-Wurzelverzeichnisses)**

   Die Zugangsdaten liegen bewusst **nicht** im Projektordner (der z. B. beim
   Shared Hosting oft als DocumentRoot/Vhost-Ziel dient), sondern in einer
   eigenen `database.yaml` daneben. Vorlage kopieren und **außerhalb** des
   Projektordners ablegen:

   ```bash
   cp database.example.yaml /usr/home/patricya/material_database.yaml
   # danach mit den echten Zugangsdaten befüllen
   ```

   Der feste Standardpfad ist in `src/bootstrap.php` hinterlegt:

   ```
   /usr/home/patricya/material_database.yaml
   ```

   Soll die Datei an einem anderen Ort liegen (z. B. auf einem anderen
   Deployment/einer anderen Umgebung), den absoluten Pfad stattdessen über
   die Umgebungsvariable `DATABASE_CONFIG_PATH` setzen — z. B. in der
   Apache-Vhost-Konfiguration (`SetEnv DATABASE_CONFIG_PATH /pfad/zur/database.yaml`)
   oder vor dem Start des Entwicklungsservers:

   ```bash
   export DATABASE_CONFIG_PATH=/pfad/zur/database.yaml
   ```

   Format von `database.yaml` (nur flache `schluessel: wert`-Zeilen, siehe
   `database.example.yaml`):

   ```yaml
   host: 127.0.0.1
   port: 3306
   database: materialverleih
   username: materialverleih_app
   password: "ein-geheimes-passwort"
   charset: utf8mb4
   ```

   **Optional: verschlüsselte (TLS/SSL) Verbindung zur Datenbank** — z. B. bei
   einer verwalteten MariaDB/MySQL-Instanz eines Hosting-Anbieters, oder wenn
   Datenbank und Webserver nicht auf derselben Maschine laufen. Dafür den
   Pfad zu einer CA-Zertifikatsdatei (PEM-Format, vom Anbieter bereitgestellt)
   zusätzlich in `database.yaml` eintragen:

   ```yaml
   ssl_ca: /pfad/zur/ca.pem
   ```

   Mit gesetztem `ssl_ca` wird die Verbindung verschlüsselt UND das
   Server-Zertifikat serverseitig gegen diese CA geprüft
   (`PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT`, siehe
   `App\Infrastructure\Persistence\Pdo\Connection`). Nur in Ausnahmefällen
   nötig (z. B. ein selbstsigniertes Zertifikat ohne zum Hostnamen passendem
   CN/SAN): diese Prüfung lässt sich einzeln abschalten, die Verbindung
   bleibt dabei trotzdem verschlüsselt:

   ```yaml
   ssl_verify_server_cert: false
   ```

   Fehlt `ssl_ca` (Standard), bleibt die Verbindung wie bisher
   unverschlüsselt — reine Opt-in-Funktion, bestehende Installationen sind
   nicht betroffen. Beim **Web-Installer** (siehe unten) lässt sich die
   CA-Zertifikatsdatei direkt im Browser hochladen; sie wird dann automatisch
   unter `storage/database-ssl-ca.pem` abgelegt und der Pfad in die neu
   geschriebene `database.yaml` eingetragen.

3. **Upload-Verzeichnis beschreibbar machen**

   ```bash
   chmod -R 775 storage/uploads
   ```

4. **Entwicklungsserver starten** (kein Composer/Build nötig — es gibt
   bewusst keine externen Abhängigkeiten, ein eigener Autoloader lädt
   `App\…`-Klassen aus `src/`):

   ```bash
   php -S localhost:8000 -t public router.php
   ```

   Wichtig ist das `-t public`: es setzt das Docroot des eingebauten
   Servers auf `public/`, damit statische Dateien (z. B. `public/assets/css/app.css`)
   auch tatsächlich von dort ausgeliefert werden. Ohne `-t public` sucht der
   eingebaute Server sie fälschlich im Projekt-Wurzelverzeichnis und liefert
   404, obwohl die Datei existiert.

   (`router.php` sorgt dafür, dass alle Pfade – außer echten Dateien unter
   `public/` – beim Front-Controller `public/index.php` landen; für
   Apache im Produktivbetrieb `public/` als DocumentRoot setzen, das
   mitgelieferte `public/.htaccess` übernimmt dort dasselbe.)

   Dann [http://localhost:8000](http://localhost:8000) öffnen (leitet auf
   `/artikel` weiter).

### Composer (optional)

`composer.json` deklariert nur das PSR-4-Autoload-Mapping (praktisch für
IDEs) — zum Ausführen der App wird **kein** `composer install` benötigt.
Sollen später echte Pakete ergänzt werden (z. B. `ramsey/uuid`,
PHPUnit, ein Tailwind-Build), einfach normal per Composer/NPM hinzufügen.

### Tailwind: lokal gebaut (kein CDN mehr)

Tailwind wird **nicht** mehr über das CDN-Skript eingebunden. Ausgeliefert
wird eine fertig kompilierte, lokale CSS-Datei unter
`public/assets/css/app.css`, die `resources/views/layout.php` und
`resources/views/errors/404.php` per `<link rel="stylesheet" href="/assets/css/app.css">`
einbinden. Zur Laufzeit besteht damit keinerlei Abhängigkeit mehr von
`cdn.tailwindcss.com` oder einem anderen externen Server — auf dem
Produktivserver (auch per Shared-Hosting) wird **kein Node.js/npm**
benötigt, die fertige CSS-Datei liegt bereits im Repository.

Quelle für einen Rebuild ist `resources/css/app.css` (Tailwind-Direktiven
`@tailwind base/components/utilities` + ein kleines `@layer base` für
Formularfelder) zusammen mit `tailwind.config.js` (u. a. `darkMode: 'class'`
und die eigene `brand`-Farbpalette). Sobald in den Templates neue
Tailwind-Klassen verwendet werden, die noch nicht in `public/assets/css/app.css`
enthalten sind, muss neu gebaut werden — auf einer Maschine mit Node.js:

```bash
npm install
npm run build:css
```

Das schreibt die aktualisierte, minifizierte CSS-Datei nach
`public/assets/css/app.css`. Für die aktuell ausgelieferte Version dieser
Datei stand in der Entwicklungsumgebung kein Zugriff auf npm/CDN-Server zur
Verfügung; sie wurde deshalb händisch anhand der offiziellen Tailwind-v3-
Design-Tokens für exakt die in den Templates verwendeten Klassen erzeugt
(funktional äquivalent zu einem echten `tailwindcss`-Build). Sobald neue
Utility-Klassen hinzukommen, sollte einmal reell mit `npm run build:css`
gebaut werden, damit garantiert alle Klassen (inkl. eventueller Sonderfälle)
korrekt abgedeckt sind.

### Dark-Mode

Ein Umschalt-Button (Sonne/Mond-Icon) oben rechts im Menü wechselt zwischen
hellem und dunklem Design. Technisch:

- `tailwind.config.js` nutzt `darkMode: 'class'` — der Dark-Mode wird also
  gezielt per CSS-Klasse `dark` auf `<html>` aktiviert, nicht nur anhand der
  Systemeinstellung.
- Die gewählte Einstellung wird in `localStorage` unter dem Schlüssel
  `theme` (`'dark'` oder `'light'`) gespeichert und bleibt so über Besuche
  hinweg erhalten.
- Ein kleines, blockierendes `<script>` direkt im `<head>` liest diesen
  Wert (fällt ohne gespeicherten Wert auf `prefers-color-scheme: dark`
  zurück) und setzt die `dark`-Klasse **bevor** die Seite sichtbar gerendert
  wird — so gibt es kein kurzes Aufblitzen im falschen Design beim Laden.
- Beim Klick auf den Toggle-Button wird die Klasse umgeschaltet und der neue
  Wert in `localStorage` gespeichert.

### Farbschema (Einstellungen)

Unter „Einstellungen" (Zahnrad-Icon oben rechts im Menü, Route `/einstellungen`)
lässt sich die Akzentfarbe der Oberfläche aus sechs Farbschemata wählen (Blau
[Standard], Grün, Violett, Orange, Rot, Türkis). Technisch nach demselben
Muster wie der Dark-Mode:

- Alle bisher fest verdrahteten `brand-*`-Farbwerte in
  `public/assets/css/app.css` wurden auf CSS-Custom-Properties (`--brand-50`
  bis `--brand-950`) umgestellt. Jedes Farbschema ist ein eigener
  `:root[data-scheme="…"]`-Block mit den passenden Werten; ohne Attribut
  (bzw. `data-scheme="blue"`) gilt weiterhin das bisherige Blau.
- Die Wahl wird in `localStorage` unter dem Schlüssel `colorScheme`
  gespeichert und per `data-scheme`-Attribut auf `<html>` gesetzt — das
  blockierende `<script>` im `<head>` (siehe Dark-Mode oben) setzt dieses
  Attribut ebenfalls schon vor dem ersten Rendern.
- Es gibt **keine** Speicherung in der Datenbank: da die Software keine
  Benutzerkonten hat, gilt die Wahl je Gerät/Browser, genau wie der
  Dark-Mode.

## REST API and API documentation

The REST API `/api/v1` can be switched on under *Einstellungen › API*
(Settings › API). Tokens are managed there as well, with scopes per area
(read/write, `invoices:finalize`, `email:send`), the „Nur lesen“ (read only)
switch, an IP filter and an individual request limit. Rate limiting counts
either in the database or in Redis (Unix socket, TCP or TLS; no PHP extension
needed, automatic fallback to the database on failure). Write requests are
logged for 90 days (migration 175).

All machine-readable interfaces (REST API v1, player device, run sheet,
stage/FOH displays, partner instances, SumUp webhook) are described in
`docs/openapi/` (OpenAPI 3). The specification is split into:

- `openapi.yaml`: entry point, description, tags
- `paths/*.yaml`: one file per area
- `components/common.yaml`: shared parameters, responses and schemas
- `components/generated.yaml`: generated from the domain classes and commands, do not edit by hand

The standalone documentation built from it with Redoc is `api-docs.html` in the
repository root and can be opened directly in the browser. The API
documentation is written in English; detailed descriptions of the device and
integration interfaces are in `docs/abspielgeraet-api.md`, `docs/display-api.md`,
`docs/stagedisplay-api.md` and `docs/partner-instanzen-api.md`.

- Rebuild with `bin/build-api-docs.sh`. The script requires Node.js/npx and
  also runs `bin/generate-api-schemas.php`.
- The routes are defined in `src/Infrastructure/Http/Api/ApiRoutes.php`.
- `ApiDocumentationTest` fails if a route is not documented or
  `generated.yaml` is stale.

### MCP server for AI assistants

Under *Einstellungen › API* the MCP server `/mcp` (Model Context Protocol) can
be switched on in addition to the REST API, optionally as „MCP nur lesen“
(read only). AI assistants such as Claude then use about 55 task-oriented
tools (customers, articles and availability, events, issue and return of
material, offers, invoices, receipts incl. their document, reports,
inventory) with an API token that has „Für MCP zulassen“;
scopes, IP filter, request limit and log of the token apply. Finalizing
invoices, sending e-mails and deleting are never offered. Clients such as
claude.ai and Claude Desktop connect via OAuth 2.1 with the user's normal
login and a consent page; only scopes matching the user's permissions can be
granted, and each user manages the connections under *Profil ›
KI-Assistenten*. Setup, tool list and conventions: `docs/mcp.md`
(migrations 188 and 189).

- Server: `src/Infrastructure/Mcp/McpServer.php`, tools: `McpToolbox.php`
  (wrappers around the REST API controllers); OAuth:
  `src/Application/OAuth/OAuthService.php`, `OAuthController.php`.
- `McpToolboxTest` fails if a tool is missing in `docs/mcp.md` or uses a
  controller action that is not a REST route.

## Statische Analyse (PHPStan)

Das Projekt ist auf PHPStan **Level max** konfiguriert (`phpstan.neon`,
prüft `src/`). Da an vielen Stellen bewusst mit `mixed` gearbeitet wird
(Rückgabetyp `handle(): mixed` der CQRS-Handler, PDO-Fetch-Ergebnisse ohne
Generics-Stubs), erzeugt Level max auf dem bestehenden Code sehr viele
Meldungen, die keine echten Fehler sind, sondern aus diesem bewussten
Architektur-Stil folgen. Diese sind in `phpstan-baseline.neon`
eingefroren (1313 Meldungen zum Zeitpunkt der Erstellung), sodass eine
normale Prüfung **sauber durchläuft** und nur *neue* Probleme in
künftigen Änderungen auffallen.

Ausführen (PHPStan ist kein Composer-Dependency dieses Repos, siehe unten):

```bash
composer require --dev phpstan/phpstan
vendor/bin/phpstan analyse --configuration=phpstan.neon
```

Alternativ ohne Composer, per PHAR (z. B. von
`https://github.com/phpstan/phpstan/releases/latest/download/phpstan.phar`):

```bash
php phpstan.phar analyse --configuration=phpstan.neon
```

Baseline nach größeren Aufräumarbeiten neu erzeugen:

```bash
vendor/bin/phpstan analyse --configuration=phpstan.neon --generate-baseline=phpstan-baseline.neon
```

Das Analyse-Cache-Verzeichnis `var/phpstan/` wird automatisch angelegt und
ist nicht Teil des Repositories (`.gitignore`).

## Tests (Codeception)

Unit- und Acceptance-Tests liegen vollständig unter `tests/` (über Composer
installiert, siehe `composer.json` → `require-dev`). Kurzfassung:

```bash
composer install        # installiert Codeception + führt `codecept build` aus
composer test:unit      # Unit-Tests: keine Datenbank/Anwendung nötig
composer test:acceptance # Acceptance-Tests: braucht eine laufende Instanz + Test-Datenbank
```

Ausführliche Anleitung (insbesondere Einrichtung der Test-Datenbank für die
Acceptance-Suite): siehe [`tests/README.md`](tests/README.md).

## Anmeldung / Benutzerverwaltung

Die Anwendung verlangt seit Migration `008_add_users_and_auth.sql` einen
Login (E-Mail + Passwort, optional zweiter Faktor). Details zu Rechten,
2FA und SMTP-Versand siehe Projektdokumentation. Standard-Administrator nach
Neuinstallation bzw. Migration:

- E-Mail: `admin@materialverleih.local`
- Passwort: `ChangeMe!2026`

Dieses Passwort **muss** nach dem ersten Login geändert werden — die
Anwendung erzwingt dies automatisch, bevor irgendeine andere Seite
aufgerufen werden kann.

**„Dem Gerät für die nächsten 10 Tage vertrauen“** (Migration
`145_trusted_devices.sql`): Ist der Haken beim Login (oder auf der
2FA-Seite) gesetzt, entfällt nach erfolgreicher Bestätigung des zweiten
Faktors auf diesem Browser 10 Tage lang die Code-Abfrage. Das Passwort
bleibt immer Pflicht. Ohne eingerichteten zweiten Faktor bewirkt der Haken
nichts.

- Der Browser erhält ein HttpOnly-Cookie (`mv_trusted_device`, SameSite=Lax,
  Secure bei HTTPS). In der Datenbank liegt davon nur ein SHA-256-Hash.
- Das Vertrauen gilt nur für den Benutzer, für den es ausgestellt wurde.
  Meldet sich am selben Gerät jemand anderes an, wird für ihn weiterhin der
  zweite Faktor abgefragt.
- Unter **Profil › Sicherheit** stehen alle vertrauten Geräte mit
  Ablaufdatum. Dort lässt sich allen Geräten das Vertrauen entziehen.
- Automatisch entzogen wird das Vertrauen, wenn das Passwort (selbst, durch
  einen Administrator oder über den Setup-Link) oder der zweite Faktor
  geändert wird, und wenn ein Administrator „Alle Sitzungen beenden“ nutzt.

### Anmeldung über LDAP oder OAuth 2.0 / OpenID Connect

Unter **Einstellungen › System & Integrationen › Anmeldung (LDAP/OAuth)**
(nur Administratoren, Migration 171) wählt der Administrator das
**Anmeldeverfahren**. Es ist immer genau eines aktiv:

- **Lokale Anmeldung** (Standard): wie bisher mit dem hier gespeicherten
  Passwort und optional Passkey.
- **LDAP / Active Directory** (benötigt die PHP-Erweiterung `ldap`): Der
  Benutzer gibt im Anmeldeformular seinen Verzeichnis-Benutzernamen (oder
  seine E-Mail-Adresse) und sein Verzeichnis-Passwort ein. Das Dienstkonto
  (Bind-DN) sucht den Eintrag über den Benutzerfilter (`%s` = Anmeldename,
  z. B. `(sAMAccountName=%s)` für Active Directory), anschließend wird das
  Passwort durch eine Anmeldung als dieser Eintrag geprüft. Verschlüsselung:
  STARTTLS oder LDAPS. LDAP lässt sich nur aktivieren, wenn die Verbindung
  funktioniert; „LDAP-Verbindung testen“ prüft die gespeicherten
  Einstellungen.
- **OAuth 2.0 / OpenID Connect** (z. B. Keycloak, Authentik, Microsoft Entra
  ID, Google): Die Anmeldeseite zeigt nur noch einen Button zum
  Identitätsanbieter. Verwendet wird der Authorization-Code-Flow mit PKCE;
  die Benutzerdaten kommen vom Userinfo-Endpunkt. Wird die Aussteller-URL
  (Issuer) angegeben, werden die drei Endpunkte beim Speichern automatisch
  ermittelt. Beim Identitätsanbieter muss die auf der Einstellungsseite
  angezeigte Weiterleitungs-Adresse `…/login/oauth/callback` eingetragen
  werden.

Die Angaben zu LDAP und OAuth können vorbereitet werden, solange noch die
lokale Anmeldung gewählt ist. Ist LDAP oder OAuth aktiv, **ersetzt** es die
lokale Anmeldung: Passwort, Passkey und „Passwort vergessen“ stehen normalen
Benutzern nicht mehr zur Verfügung.

- **Notfallzugang**: Administratoren können sich weiterhin mit lokalem
  Passwort oder Passkey unter `/login/lokal` anmelden (auf der Anmeldeseite
  verlinkt), damit ein ausgefallener oder falsch eingerichteter Dienst
  niemanden endgültig aussperrt. Mindestens ein Administrator sollte dafür
  ein lokales Passwort behalten.
- **Zuordnung**: Das externe Konto wird über die **E-Mail-Adresse** dem
  Benutzerkonto zugeordnet (LDAP-Attribut bzw. Userinfo-Feld einstellbar).
  Eine vom Identitätsanbieter als unbestätigt gemeldete Adresse
  (`email_verified: false`) wird abgelehnt.
- **Unbekannte Benutzer** werden standardmäßig abgelehnt. Optional legt die
  erste erfolgreiche Anmeldung das Benutzerkonto automatisch an, mit den
  dafür ausgewählten Rechten (nie „Administration“) und ohne lokales
  Passwort.
- **Zweiter Faktor**: Ein hier eingerichteter zweiter Faktor wird auch nach
  LDAP- und OAuth-Anmeldung abgefragt, bei OAuth außer die Option „Zweiten
  Faktor nach OAuth-Anmeldung nicht erneut abfragen“ ist gesetzt.

## Progressive Web App (PWA)

Die Anwendung ist als installierbare PWA nutzbar (z. B. für den Einsatz auf
Tablets/Smartphones beim Be-/Entladen oder bei der Ausgabe/Rücknahme vor
Ort):

- `public/manifest.webmanifest` — Name, Farben, Icons
  (`public/assets/img/icons/`, austauschbar gegen das eigene Firmenlogo,
  siehe `public/assets/img/icons/README.md`).
- `public/sw.js` — Service Worker, cacht **ausschließlich** die echt
  statischen Dateien (CSS, JS, Icons, Manifest) für schnellen und
  Offline-Zugriff auf das App-Shell. Alle dynamischen Inhalte (jede
  serverseitig gerenderte Seite inkl. CSRF-Token, alle API-Antworten sowie
  sämtliche Bilder — Firmenlogo, Hintergrundbild, Artikel-/RMA-Anhänge aus
  der Datenbank bzw. `storage/uploads/`) werden bewusst **nicht** gecacht
  und immer frisch vom Server nachgeladen. Der Worker wird bereits auf den
  Login-/2FA-/Passwort-Seiten registriert (siehe `resources/views/
  _pwa_head.php`), die PWA ist also schon vor der Anmeldung installierbar.
- Nach Änderungen an `app.css`/`barcode-scanner.js` die `CACHE_VERSION` in
  `public/sw.js` erhöhen, damit bereits installierte Geräte die neue Version
  zeitnah übernehmen (Stale-while-revalidate aktualisiert sonst erst beim
  übernächsten Aufruf im Hintergrund).
- PWA-Installation benötigt HTTPS (lokal ist `localhost` ausgenommen) — auf
  einem Produktivserver ohne gültiges TLS-Zertifikat bietet der Browser
  "Installieren"/"Zum Startbildschirm hinzufügen" nicht an, die Anwendung
  selbst funktioniert davon unabhängig aber ganz normal weiter.

## Backup / Sicherung

Unter „Einstellungen → Sicherung" (nur für Administratoren):

- **Export**: erzeugt eine ZIP-Datei mit einem vollständigen SQL-Dump aller
  Tabellen (`App\Infrastructure\Persistence\Pdo\MariadbDatabaseDumper`,
  Schema per `SHOW CREATE TABLE` + Daten als `INSERT`-Anweisungen — bewusst
  dasselbe Format, das sich wie eine Migration einspielen lässt) sowie
  einer 1:1-Kopie von `storage/uploads/` und bietet sie direkt zum Download
  an. **Enthält bewusst NICHT** `storage/database.yaml` (die
  Datenbank-Zugangsdaten der Quell-Installation) — ein Import erfolgt immer
  gegen eine bereits verbundene Zieldatenbank, deren eigene Zugangsdaten
  nicht überschrieben werden sollen.
- **Import**: spielt eine solche ZIP wieder ein — sowohl über die
  Admin-Oberfläche (erfordert das Eintippen des Bestätigungstexts „DATEN
  ERSETZEN") als auch alternativ im Installations-Assistenten (Schritt 2,
  „Stattdessen eine vorhandene Sicherung wiederherstellen"). **Ersetzt dabei
  vollständig** den Inhalt jeder im Dump enthaltenen Tabelle (`DROP TABLE` +
  `CREATE TABLE` + `INSERT`, kein Zusammenführen mit bestehenden Daten) und
  den kompletten Inhalt von `storage/uploads/` (alte, nicht im Backup
  enthaltene Dateien werden entfernt). Im Anschluss zieht
  `App\Infrastructure\Migrations\MigrationRunner` automatisch alle
  Migrationen nach, die zum Zeitpunkt der Sicherung noch nicht existierten —
  eine ältere Sicherung lässt sich damit auch auf einer neueren
  Anwendungsversion wiederherstellen.
- **Automatische Sicherung auf Speicherziele** (Migration 156): dieselbe
  ZIP wird per Cronjob `bin/run-automatic-backup.php` erzeugt und auf die
  ausgewählten Speicherziele der Dokumentablage hochgeladen (WebDAV/Nextcloud,
  FTPS, SFTP, SCP, S3, Dropbox, OneDrive, Google Drive, Box, lokaler Ordner).
  Ablagepfad-Vorlage mit `{year}`, `{month}`, `{day}`, `{filename}`
  (Standard `Sicherungen/{year}/{filename}`). Rhythmus (täglich/wöchentlich/
  monatlich) und Uhrzeit bestimmen die im Admin-UI angezeigte
  Crontab-Zeile; geplant wird ausschließlich durch den Cron-Daemon des
  Servers. Ein fehlschlagendes Speicherziel verhindert nicht den Upload auf
  die übrigen; jeder Lauf landet in `backup_runs`. „Jetzt sichern“ führt
  denselben Lauf sofort aus. Grenzen: die ZIP wird für den Upload einmal
  vollständig in den Speicher gelesen (das Cron-Skript hebt dafür das
  PHP-Speicherlimit auf), und alte Sicherungen werden auf dem Speicherziel
  nicht automatisch gelöscht. Zuständig: `RunAutomaticBackupHandler`.
- Zuständige Klassen: `App\Infrastructure\Backup\BackupArchiveBuilder`
  (Export) und `App\Infrastructure\Backup\BackupArchiveImporter` (Import),
  jeweils über `App\Domain\Backup\DatabaseDumperInterface` bzw.
  `DatabaseRestorerInterface` von der konkreten MariaDB-Implementierung
  entkoppelt.

**Hinweis zur Testabdeckung:** `BackupArchiveBuilder`/`BackupArchiveImporter`
(ZIP-Aufbau, Asset-Ersetzung, Zusammenspiel mit `MigrationRunner`) sowie die
Bestätigungstext-Prüfung von `ImportBackupHandler` wurden end-to-end gegen
Fake-Implementierungen von `DatabaseDumperInterface`/`DatabaseRestorerInterface`
getestet. Die konkrete SQL-Erzeugung/-Wiedereinspielung in
`MariadbDatabaseDumper`/`MariadbDatabaseRestorer` (`SHOW CREATE TABLE`,
mehrzeilige `INSERT`-Anweisungen) ließ sich dagegen mangels echtem
MariaDB-/MySQL-Server in dieser Entwicklungsumgebung nicht gegen eine echte
Datenbank verifizieren (siehe Testabdeckungs-Hinweis zum Installer oben) —
vor dem produktiven Einsatz einmal Export und Import gegen eine
Test-/Wegwerf-Datenbank durchspielen.

## Bekannte Grenzen / nächste Schritte

- Keine automatisierten Tests (PHPUnit) hinterlegt; die CQRS-Struktur
  (Command/Query + Handler mit injizierten Repository-Interfaces) ist
  bewusst so geschnitten, dass sich Handler leicht isoliert mit
  In-Memory-Repository-Fakes testen lassen.
- RMA-Dokumente liegen unter `storage/uploads/rma/<rma_id>/…`, Artikelbilder
  unter `storage/uploads/articles/<article_id>/…` — beides außerhalb von
  `public/`, der Zugriff läuft ausschließlich über die jeweiligen
  Controller-Routen (`/artikel-bilder/…`, `/inventurnummern/.../rma/.../dokumente/...`).
- Inventurnummern werden beim Anlegen fest aus den zu diesem Zeitpunkt
  gültigen Präfixen gebildet. Wird ein Präfix später geändert, ändern sich
  bereits vergebene Inventurnummern nicht rückwirkend mit.
- Beim Löschen eines kompletten Artikels werden die RMA-Dokumente seiner
  Inventurnummern aktuell nicht automatisch von der Platte entfernt
  (nur die DB-Zeilen kaskadieren). Für den produktiven Einsatz empfiehlt
  sich ein aufräumender Hintergrundjob oder eine Erweiterung von
  `DeleteArticleHandler`.
- Der Upload einer Backup-ZIP beim Import (sowohl im Installer als auch
  über die Admin-Oberfläche) unterliegt den PHP-Grenzwerten
  `upload_max_filesize`/`post_max_size` aus der Server-Konfiguration. Bei
  sehr großen Datenmengen (viele/große Artikelbilder) müssen diese Werte in
  der `php.ini` entsprechend hochgesetzt werden.
