# Artikel-Rentabilität

Benutzermenü → „Artikel-Rentabilität“ (`/berichte/artikel-rentabilitaet`),
nur für Administratoren. Die Auswertung zeigt, welche Artikel sich
amortisiert haben und welche selten vermietet werden, als Hilfe beim Kauf
und Verkauf. Jede Zeile lässt sich über „Je Gerät“ in die einzelnen
Inventurnummern aufklappen. Verkaufte und ausgemusterte Geräte sind grau.
Auf der Artikelseite zeigt der Kasten „Amortisation“ dieselben Werte für den
Artikel. Der CSV-Export enthält je Artikel eine Summenzeile und darunter eine
Zeile je Gerät.

## Amortisation (gesamte Nutzungszeit)

Ein Gerät ist amortisiert, wenn **Mieterlös + Verkaufserlös ≥ Einkaufspreis +
Reparaturkosten**. Der Artikel summiert seine Geräte.

- **Mieterlös**: Mietpositionen versendeter oder bezahlter Rechnungen
  (keine Schadensabrechnungen). Pauschalpreis, Zubehörpauschale und Rabatt
  werden anteilig auf die Mietpositionen verteilt. Ausgestellte
  Rechnungskorrekturen ändern alle Positionen im Verhältnis zur Nettosumme der
  Rechnung. Bundle-Positionen werden nach Menge × Tagespreis auf die
  Bestandteile verteilt.
- Der fremd angemietete Anteil einer Veranstaltung zählt nicht: Bei
  3 berechneten Boxen, von denen 1 fremd angemietet war, gehen 2/3 an die
  eigenen Geräte.
- Innerhalb eines Artikels geht der Betrag zu gleichen Teilen an die Geräte,
  die für die Veranstaltung ausgegeben wurden. Ohne Ausgabe geht er an die
  Geräte, die am Rechnungsdatum im Bestand waren.
- **Verkaufserlös**: Verkaufspreis eines verkauften Geräts.
- **Reparaturkosten**: Belege an RMA-Vorgängen (netto = brutto / 1,19,
  bei Kleinunternehmern brutto; ein Beleg an mehreren RMAs wird geteilt),
  Stunden aus Eigenreparaturen × Standard-Kostensatz je Stunde
  (Einstellungen › Auswertungen) und Schäden auf Kulanz oder intern
  (Endbetrag, sonst Schätzung). Ein Schaden, aus dem ein RMA entstanden ist,
  zählt nur über das RMA. Ein Schaden ohne Gerät zählt für den Artikel.
- **Prognose**: Bei gleichbleibendem Mieterlös der letzten 12 Monate ist das
  Gerät in ca. X Monaten amortisiert. Für verkaufte und ausgemusterte Geräte
  gibt es keine Prognose.

## Auslastung (gewählter Zeitraum)

Standard ist der Zeitraum aus den Einstellungen (12 Monate bis heute).

- **Auslastung** = vermietete Gerätetage ÷ verfügbare Gerätetage.
- Verfügbar ist ein Gerät ab Anschaffung (sonst Anlagedatum) bis zur
  Ausmusterung oder zum Verkauf. Neue Geräte zählen also anteilig.
- Vermietet ist ein Gerät von der Ausgabe bis zur Rückgabe. Ist es noch
  nicht zurück, zählt es bis heute.
- Veranstaltungen, deren Geräte nie ausgegeben wurden, zählen mit der
  geplanten Stückzahl (ohne fremd angemietete) über den Veranstaltungszeitraum.
- RMA-Tage werden angezeigt, aber nicht abgezogen.
- Außerdem: Anzahl der Vermietungen im Zeitraum und Tage seit der letzten
  Vermietung.

## Empfehlungen

Die Schwellenwerte stehen unter Einstellungen › Auswertungen.

- **Verkaufen**: Auslastung unter der Verkaufsschwelle (Standard 10 %) und
  mindestens ein aktives Gerät.
- **Kaufen**: Auslastung über der Kaufschwelle (Standard 70 %) oder
  ein Kauf hätte sich mit den Fremdanmietkosten im Zeitraum innerhalb der
  eingestellten Monate amortisiert (Standard 24): Einkaufspreis ÷
  Fremdanmietkosten je Monat. Fremdanmietkosten sind die Positionen
  bestellter oder späterer Fremdanmietungen mit Mietbeginn im Zeitraum.
