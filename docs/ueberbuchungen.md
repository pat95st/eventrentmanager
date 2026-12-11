# Überbuchungen erkennen und Lösungen vorschlagen

Menü „Einkauf“ → „Überbuchungen“ (`/ueberbuchungen`). Die Seite zeigt alle
Veranstaltungen, bei denen eingeplantes Material an mindestens einem Tag
nicht reicht, und schlägt je fehlendem Artikel Lösungen vor.

## Wer sieht was?

- Die Übersicht sehen Benutzer mit einem der Rechte „Fremdanmietungen“,
  „Artikelverwaltung“ oder „Ausgabe & Rücknahme“ (Administratoren immer).
- Die Aktionen prüfen ihr jeweils bestehendes Recht; fehlt es, steht der
  Vorschlag da, aber ohne Button:
  - Alternative umbuchen und Partner anfragen: „Ausgabe & Rücknahme“
  - Fremd anmieten: „Fremdanmietungen“
- Dashboard-Kachel „Überbuchungen“: Anzahl betroffener Veranstaltungen der
  nächsten 90 Tage und die nächste davon, mit denselben Rechten wie die
  Übersicht.

## Wann gilt Material als knapp?

Gerechnet wird wie bei der Engpass-Prüfung auf der Veranstaltung
(`RentalShortageService`), aber für alle Veranstaltungen des Zeitraums auf
einmal (`App\Application\Overbooking\OverbookingOverviewService`):

- Je eingeplantem Artikel und **jedem Tag des belegten Zeitraums** (Abholung
  bis Rückgabe, also inklusive früherer Abholung und späterer Rückgabe):
  eigener Bestand (aktive, nicht verkaufte Inventarnummern) **plus**
  fremdes Material **minus** die Menge, die andere Veranstaltungen an diesem
  Tag verplant haben.
- Der knappste Tag entscheidet. Fehlt mindestens ein Stück, ist der Artikel
  überbucht (keine Warnstufe für „knappen Puffer“).
- Fremdes Material sind Fremdanmietungen ab Status „bestellt“ (wie bisher)
  und **zugesagte Partner-Anfragen, deren Positionen eigenen Artikeln
  zugeordnet sind** (siehe unten). Beides zählt an seinen Tagen für alle
  Veranstaltungen, nicht nur für die verknüpfte.
- Veranstaltungen haben keinen Status; jede Veranstaltung zählt.

Angezeigt werden Veranstaltungen, deren belegter Zeitraum den gewählten
Zeitraum berührt (Standard: heute plus 89 Tage, höchstens ein Jahr). Sie
konkurrieren aber auch mit Veranstaltungen außerhalb des Zeitraums.

Je knappem Artikel stehen außerdem:

- die **konkurrierenden Veranstaltungen** am knappsten Tag mit ihrer Menge,
- **Hinweise**, die (noch) nicht als Bestand zählen: offene Partner-Anfragen
  („angefragt: 4 bei Partner X“) und Fremdanmietungs-Entwürfe mit diesem
  Artikel, damit niemand doppelt anfragt.

## Vorschlag 1: Alternativen

Grundlage sind die Alternativen der Bundle-Bestandteile (Migration 111):
Jeder Artikel, der irgendwo als Alternative zu einem Bestandteil „X“
eingetragen ist, gilt als Ersatz für X, auch wenn X einzeln gebucht ist.
Die Beziehung gilt nur in eine Richtung (Hauptartikel → Alternative).
Vorgeschlagen werden nur Alternativen, die im ganzen belegten Zeitraum
mindestens ein Stück frei haben (auch Teilmengen).

„umbuchen“ (mit Rückfrage `overbooking.swap`) verschiebt die Menge vom
knappen Artikel auf die Alternative (`SwapRentalArticle`):

- Höchstens die geplante minus die bereits ausgegebene Menge.
- Zuerst werden Stück umgebucht, die zu keinem gebuchten Bundle oder Set
  gehören; reicht das nicht, werden die Zuordnungen gebuchter Bundles
  (zuerst die, deren Bestandteil diese Alternative anbietet) und danach die
  der Sets mit umgebucht.
- Bei Touren gibt es nur einen Hinweis mit Link, keine Umbuchung per Klick
  (die Zusatzmengen je Tourstop werden gesondert gepflegt).

## Vorschlag 2: Partner fragen

„Partner nach Verfügbarkeit fragen“ fragt auf Knopfdruck die Materialpools
aller aktiven Partner ab (Suche nach dem Artikelnamen, belegter Zeitraum der
Veranstaltung). Je Partner und Artikel erscheinen höchstens drei Treffer mit
freier Menge und rabattiertem Tagespreis. Zeitlimit 5 Sekunden je Partner;
ein Partner, der nicht antwortet, wird als „nicht erreichbar“ angezeigt.
Das Ergebnis wird 15 Minuten in der Sitzung zwischengespeichert („neu
abfragen“ erzwingt eine neue Abfrage).

„N anfragen …“ öffnet den Materialpool des Partners mit vorausgefüllter
Menge, Zeitraum und Verknüpfung zur Veranstaltung. Die Anfrage merkt sich,
welchen eigenen Artikel das Partner-Material ersetzt.

### Zuordnung Partner-Artikel → eigener Artikel (Migration 201)

Tabelle `partner_request_item_links` (Anfrage, Artikel-ID beim Partner,
eigener Artikel). Sie liegt bewusst nicht im `items`-JSON der Anfrage, weil
dieses mit dem Partner abgeglichen und überschrieben wird; die Zuordnung
wird nie an den Partner übertragen.

- Aus der Übersicht gestellte Anfragen werden automatisch zugeordnet.
- Bei anderen eigenen Material-Anfragen ordnet man auf der Detailseite der
  Anfrage („Eigenen Artikeln zuordnen“) je Position einen eigenen Artikel
  zu. Solange nichts gespeichert ist, wird ein aktiver Einzelartikel mit
  exakt gleichem Namen vorgeschlagen.
- Sobald der Partner zusagt, zählt die zugeordnete Menge an jedem Tag der
  Anfrage als Bestand des eigenen Artikels, auch im Ampelkalender („fremd“).
  Storniert oder abgelehnt zählt sie nicht mehr.

## Vorschlag 3: Fremd anmieten

Bis zu drei Lieferanten, bei denen der Artikel zuletzt fremd angemietet
wurde (nicht stornierte Fremdanmietungen, neueste zuerst), mit dem letzten
Stückpreis und der Preisart. „bei … anmieten“ öffnet den vorhandenen
Fehlmengen-Assistenten mit diesem Lieferanten; Preis und Preisart werden aus
dessen letzter Fremdanmietung des Artikels vorbelegt.

## Nebenbei geändert

Die Bundle-Planung (Wahl zwischen Hauptartikel und Alternative beim
Einplanen) prüft die Verfügbarkeit jetzt über den belegten Zeitraum
(Abholung bis Rückgabe) statt nur von Start bis Ende, wie die
Engpass-Prüfung.
