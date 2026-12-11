<?php

declare(strict_types=1);

namespace App\Domain\User;

/**
 * Die Rechte, die einem Benutzer beliebig kombiniert zugewiesen werden
 * können (Mehrfachauswahl, siehe User::$permissions). "Administration"
 * schließt fachlich alle übrigen Rechte ein — das wird NICHT zusätzlich in
 * der Datenbank gespeichert, sondern zentral in User::has() geprüft, damit
 * ein Administrator nicht bei jeder neuen Berechtigung explizit
 * nachgepflegt werden muss.
 */
enum Permission: string
{
    case Administration = 'administration';
    case Artikelverwaltung = 'artikelverwaltung';
    case Kundenverwaltung = 'kundenverwaltung';
    case AusgabeRuecknahme = 'ausgabe_ruecknahme';
    // Eigenständiges, fünftes Recht (nicht unter AusgabeRuecknahme oder
    // Artikelverwaltung eingeordnet, da Minutenprogramme inhaltlich eher
    // zur Veranstaltungsplanung als zur Material-Logistik gehören, siehe
    // architektur-und-setup.md Abschnitt „Minutenprogramme“).
    case Minutenprogramme = 'minutenprogramme';
    // Inspections (migration 190, formerly "Elektroprüfung"): open the
    // inspection menu and see inspections and due dates. Recording a type
    // additionally needs one of its inspection rights (see
    // App\Application\Inspection\InspectionAccess); the user is entered as
    // inspector automatically.
    case Pruefungen = 'pruefungen';
    // Techniker (Migration 134): sieht nur Veranstaltungen, für die er
    // angefragt oder eingeplant ist (ohne Abrechnungsdaten), kann dort
    // Ausgabe/Rückgabe machen und RMA-Vorgänge anlegen.
    case Techniker = 'techniker';
    // Driver's logbook (migration 183): "Fahrer" records own trips,
    // "Fahrtenbuch verwalten" sees and edits all trips and configures the
    // logbook settings of the vehicles.
    case Fahrer = 'fahrer';
    case FahrtenbuchVerwalten = 'fahrtenbuch_verwalten';
    // Damages and deposits (migration 192): assess and bill damages, retire
    // units. Reporting a damage only needs "Ausgabe und Rücknahme".
    case KautionenSchaeden = 'kautionen_schaeden';
    // Subrentals (migration 199): manage subrentals and see the subrental
    // report. Receiving material and returning it to the supplier also
    // works with "Ausgabe und Rücknahme".
    case Fremdanmietungen = 'fremdanmietungen';
    // Audit log (migration 195): global page with filters, export and the
    // hash chain check, e.g. for bookkeeping or the tax advisor without
    // administration rights. The "Verlauf" of a single record is visible to
    // everyone who may open that record.
    case Aenderungsprotokoll = 'aenderungsprotokoll';
    // Inventory counts (migration 202): start counts, scan, close and
    // relocate units. Writing off missing units additionally needs the
    // retirement rights ("Artikelverwaltung" or "Kautionen und Schäden").
    case Inventur = 'inventur';

    public function label(): string
    {
        return match ($this) {
            self::Administration => 'Administration',
            self::Artikelverwaltung => 'Artikelverwaltung',
            self::Kundenverwaltung => 'Kundenverwaltung',
            self::AusgabeRuecknahme => 'Ausgabe und Rücknahme',
            self::Minutenprogramme => 'Minutenprogramme',
            self::Pruefungen => 'Prüfungen',
            self::Techniker => 'Techniker',
            self::Fahrer => 'Fahrer',
            self::FahrtenbuchVerwalten => 'Fahrtenbuch verwalten',
            self::KautionenSchaeden => 'Kautionen und Schäden',
            self::Fremdanmietungen => 'Fremdanmietungen',
            self::Aenderungsprotokoll => 'Änderungsprotokoll einsehen',
            self::Inventur => 'Inventur',
        };
    }

    /** @return Permission[] Alle Rechte in fester Anzeigereihenfolge. */
    public static function all(): array
    {
        return [self::Administration, self::Artikelverwaltung, self::Kundenverwaltung, self::AusgabeRuecknahme, self::Minutenprogramme, self::Pruefungen, self::Techniker, self::Fahrer, self::FahrtenbuchVerwalten, self::KautionenSchaeden, self::Fremdanmietungen, self::Inventur, self::Aenderungsprotokoll];
    }
}
