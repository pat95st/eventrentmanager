<?php

declare(strict_types=1);

namespace App\Infrastructure\Http;

/**
 * Zentrales Verzeichnis aller "/einstellungen/..."-Unterseiten, gruppiert in
 * sieben thematische Bereiche (Firma & Steuern, Dokumente & PDF, Preise &
 * Zahlung, Kommunikation, Artikel & Technik, Veranstaltungen & Planung,
 * System).
 * Einzige Quelle der Wahrheit für zwei Stellen in resources/views/layout.php:
 *
 *  - die Hauptnavigation zeigt dort nur noch VIER Gruppen-Links (statt aller
 *    ~17 Einzelseiten direkt im Menü), je verlinkt auf die erste Seite der
 *    Gruppe;
 *  - jede Einstellungsseite selbst bekommt darunter eine Tab-Leiste mit
 *    allen Seiten IHRER Gruppe (siehe resources/views/settings/_tabs.php),
 *    damit man innerhalb eines Themenbereichs bequem zwischen den
 *    Unterseiten wechseln kann, ohne jedes Mal über das Hauptmenü zu gehen.
 *
 * Jede Controller-Methode, die eine "/einstellungen/..."-Seite rendert,
 * übergibt dafür einen eindeutigen `activeNav`-Wert (Präfix "settings-"),
 * der hier als Seiten-Schlüssel wiederverwendet wird — siehe groupKeyFor().
 * Zwei Seiten desselben Bereichs dürfen bewusst denselben Schlüssel teilen
 * (z. B. die Speicherziele-Liste und ihre Zuordnungen-Unterseite), dann wird
 * in der Tab-Leiste weiterhin derselbe Tab hervorgehoben.
 */
final class SettingsSections
{
    /**
     * @return array<string, array{label: string, pages: list<array{key: string, href: string, label: string}>}>
     */
    public static function groups(): array
    {
        // Neu gegliedert (Nutzerwunsch "zusammengehörige Einstellungen
        // finden"): sechs Themenbereiche statt vier, Steuer- und Bankdaten
        // bei der Firma, alles zur Dokumentgestaltung beisammen, Preise und
        // Zahlung getrennt von der PDF-Gestaltung, technische Einstellungen
        // unter System. 'desc' erscheint auf der Übersichtsseite /einstellungen.
        $page = static fn (string $key, string $href, string $label, string $desc) => ['key' => $key, 'href' => $href, 'label' => $label, 'desc' => $desc];

        return [
            'company' => [
                'label' => 'Firma & Steuern',
                'desc' => 'Firmendaten, Logo, Steuern, Bankverbindungen und Rechtliches',
                'pages' => [
                    $page('settings-firma', '/einstellungen/firma', 'Firma', 'Name, Anschrift, Kontakt, Logo, Favicon und Hintergründe'),
                    $page('settings-rechnung', '/einstellungen/rechnung', 'Steuern & Firmendaten', 'Kleinunternehmer/Umsatzsteuer, Steuernummer, USt-IdNr., Handelsregister, Geschäftsführung, Befreiungshinweis'),
                    $page('settings-umsatzziele', '/einstellungen/umsatzziele', t('nav.revenue_goals'), 'Umsatzziele und -grenzen je Jahr, z. B. Liebhabereigrenze'),
                    $page('settings-abschreibungen', '/einstellungen/abschreibungen', t('nav.depreciation_settings'), 'Nutzungsdauer, GWG-Grenze und Berechnung der AfA'),
                    $page('settings-auswertungen', '/einstellungen/auswertungen', 'Auswertungen', 'Interne Kostensätze für den Deckungsbeitrag je Veranstaltung'),
                    $page('settings-bankverbindungen', '/einstellungen/bankverbindungen', t('nav.bank_accounts'), 'Firmenkonten für Dokumente und Kontoführung'),
                    $page('settings-rechtliches', '/einstellungen/rechtliches', t('nav.legal_settings'), 'Vermietbedingungen, Impressum, Datenschutz'),
                ],
            ],
            'documents' => [
                'label' => 'Dokumente & PDF',
                'desc' => 'Nummern, Vorlagen, Texte, Gestaltung und Ablage der Dokumente',
                'pages' => [
                    $page('settings-nummerierung', '/einstellungen/nummerierung', t('nav.numbering_settings'), 'Nummernkreise für Angebote, Rechnungen usw.'),
                    $page('settings-pdf-design', '/einstellungen/pdf-design', t('nav.pdf_design_settings'), 'Akzentfarbe, Logo-Position, Währungsanzeige'),
                    $page('settings-pdf-layout', '/einstellungen/pdf-layout', t('nav.pdf_layout_settings'), 'Anordnung der Blöcke und Fußzeile der PDFs'),
                    $page('settings-schriften', '/einstellungen/schriften', t('nav.pdf_fonts'), 'Schriften für Dokumente und Oberfläche'),
                    $page('settings-rechnungsvorlage', '/einstellungen/rechnungsvorlage', t('nav.invoice_pdf_template'), 'Einleitungs- und Schlusstext auf Rechnungen'),
                    $page('settings-angebotsvorlage', '/einstellungen/angebotsvorlage', t('nav.offer_pdf_template'), 'Einleitungs- und Schlusstext auf Angeboten'),
                    $page('settings-starttexte', '/einstellungen/starttexte', t('nav.intro_texts'), 'Vorbelegte Starttexte je Dokumentart'),
                    $page('settings-textvorlagen', '/einstellungen/textvorlagen', t('nav.closing_text_templates'), 'Wiederverwendbare Textbausteine'),
                    $page('settings-speicherziele', '/einstellungen/speicherziele', t('nav.document_storage'), 'Automatische Ablage der PDFs auf Laufwerken'),
                ],
            ],
            'billing' => [
                'label' => 'Preise & Zahlung',
                'desc' => 'Preisregeln, Zahlungsarten, Mahnwesen und Erinnerungen',
                'pages' => [
                    $page('settings-preisstaffelung', '/einstellungen/preisstaffelung', t('nav.price_tiers'), 'Faktor je Einsatztag und Preisrundung'),
                    $page('settings-dry-hire', '/einstellungen/dry-hire-staffel', 'Dry-Hire-Staffel', 'Staffel „ab Tag X“ für Dry-Hire-Kunden (Miete ohne Personal)'),
                    $page('settings-preise', '/einstellungen/preise', t('nav.pricing_settings'), 'Zubehörpauschale'),
                    $page('settings-ueberziehung', '/einstellungen/ueberziehung', t('nav.overage_settings'), 'Pauschale bei verspäteter Rückgabe'),
                    $page('settings-gutscheine', '/einstellungen/gutscheine', t('nav.voucher_settings'), 'Gültigkeit von Gutscheinen'),
                    $page('settings-zahlungsarten', '/einstellungen/zahlungsarten', t('nav.payment_methods'), 'Zahlungsarten und Zahlungsziele'),
                    $page('settings-online-zahlung', '/einstellungen/online-zahlung', 'Online-Zahlung', 'PayPal und SumUp für Rechnungen'),
                    $page('settings-online-annahme', '/einstellungen/online-annahme', t('settings.offer_acceptance.title'), 'Online-Annahme von Angeboten durch den Kunden, Benachrichtigung'),
                    $page('settings-kundenportal', '/einstellungen/kundenportal', t('settings.customer_portal.title'), 'Kundenportal, Anfrageformular, Katalog für Kunden'),
                    $page('settings-kautionen-schaeden', '/einstellungen/kautionen-schaeden', 'Kautionen & Schäden', 'Steuerliche Behandlung von Schadensabrechnungen, Sperre beschädigter Exemplare'),
                    $page('settings-mahnwesen', '/einstellungen/mahnwesen', t('nav.dunning_levels'), 'Mahnstufen, Gebühren, automatischer Versand'),
                    $page('settings-rechnungserinnerungen', '/einstellungen/rechnungserinnerungen', t('nav.invoice_due_reminder_settings'), 'Erinnerung vor Fälligkeit'),
                ],
            ],
            'communication' => [
                'label' => t('nav.settings_group_communication'),
                'desc' => 'E-Mail-Versand, Vorlagen, Posteingang, Push und Messenger',
                'pages' => [
                    $page('settings-smtp', '/einstellungen/smtp', t('nav.smtp_settings'), 'Ausgangsserver für E-Mails'),
                    $page('settings-email-vorlagen', '/einstellungen/email-vorlagen', t('nav.email_templates'), 'Texte der versendeten E-Mails'),
                    $page('settings-erinnerungen', '/einstellungen/erinnerungen', t('nav.rental_reminder_settings'), 'Erinnerungen zu Abholung, Rückgabe und Checkliste'),
                    $page('settings-mailserver', '/einstellungen/mailserver', t('nav.mailbox_settings'), 'Belege per E-Mail empfangen'),
                    $page('settings-push', '/einstellungen/push', t('nav.push_settings'), 'Benachrichtigungen auf Geräte'),
                    $page('settings-messenger', '/einstellungen/messenger', t('nav.messaging_settings'), 'WhatsApp, Telegram & Co.'),
                    $page('settings-messenger-vorlagen', '/einstellungen/messenger-vorlagen', t('nav.messaging_templates'), 'Texte der Messenger-Nachrichten'),
                ],
            ],
            // Split by topic (user request): technical master data used by
            // articles and inventory numbers vs. planning of events.
            'equipment' => [
                'label' => 'Artikel & Technik',
                'desc' => 'Technische Angaben für Artikel und Inventarnummern',
                'pages' => [
                    $page('settings-leitungen', '/einstellungen/leitungen', 'Leitungen', 'Leitungstypen und Steckverbinder'),
                    $page('settings-digitale-protokolle', '/einstellungen/digitale-protokolle', 'Digitale Protokolle', 'Audioprotokolle für Stageboxen und Tonmischpulte, z. B. Dante oder MADI'),
                    $page('settings-netzwerke', '/einstellungen/netzwerke', 'Netzwerke', 'IP-Netzwerke, VLANs und Adressbereiche der Geräte'),
                    $page('settings-etikettendrucker', '/einstellungen/etikettendrucker', t('nav.label_printers'), 'Drucker für Inventur-Etiketten'),
                ],
            ],
            // Inspections (migration 190): configurable inspection types and everything around them.
            'inspections' => [
                'label' => 'Prüfungen & Wartung',
                'desc' => 'Prüfungstypen mit Prüfwerten, Regelungen, Prüfdienstleister, Prüfrechte, Wochenübersicht und Routine-Wartungen',
                'pages' => [
                    $page('settings-pruefungstypen', '/einstellungen/pruefungen', 'Prüfungstypen', 'Zu erfassende Werte, Grenzwerte, Intervalle und Aktionen bei nicht bestandener Prüfung'),
                    $page('settings-pruefregelungen', '/einstellungen/pruefungen/regelungen', 'Regelungen', 'Vorschriften und Normen, z. B. DGUV Vorschrift 3'),
                    $page('settings-pruefdienstleister', '/einstellungen/pruefungen/dienstleister', 'Prüfdienstleister', 'Externe Prüfer wie TÜV oder Elektrofachbetriebe'),
                    $page('settings-pruefrechte', '/einstellungen/pruefungen/pruefrechte', 'Prüfrechte', 'Befähigungen, die Benutzer zum Erfassen bestimmter Prüfungen brauchen'),
                    $page('settings-pruefungen-wochenuebersicht', '/einstellungen/pruefungen/wochenuebersicht', 'Wochenübersicht', 'Wöchentliche E-Mail mit bald fälligen Prüfungen'),
                    // Routine maintenance (migration 208)
                    $page('settings-routine-wartungen', '/einstellungen/routine-wartungen', 'Routine-Wartungen', 'Wartung nach Betriebsstunden, Vermietungen oder Zeitintervall, z. B. Lampenwechsel'),
                    $page('settings-routine-wartungen-uebersicht', '/einstellungen/routine-wartungen/uebersicht', 'Wartungs-Übersicht', 'Tägliche E-Mail mit fälligen Routine-Wartungen'),
                ],
            ],
            'operations' => [
                'label' => 'Veranstaltungen & Planung',
                'desc' => 'Techniker, Betriebsurlaub, Kalender, Durchsagen, Displays und Fahrzeuge',
                'pages' => [
                    $page('settings-techniker', '/einstellungen/techniker', 'Techniker & Gewerke', 'Gewerke und Erinnerungen bei offenen Techniker-Anfragen'),
                    $page('settings-betriebsurlaub', '/einstellungen/betriebsurlaub', 'Betriebsurlaub', 'Zeiträume ohne Ausgabe und Rücknahme'),
                    $page('settings-kalender', '/einstellungen/kalender', t('nav.calendar_settings'), 'Kalender-Abos (CalDAV/ICS)'),
                    $page('settings-veranstaltungs-audio', '/einstellungen/veranstaltungs-audio', 'Veranstaltungs-Audio', 'Abspielgeräte (Raspberry Pi), Gong und Sprachausgabe für Durchsagen'),
                    $page('settings-displays', '/einstellungen/displays', 'Stage- & FOH-Displays', 'Bühnen- und Regie-Displays mit Countdown, Ablauf und Hinweisen'),
                    $page('settings-fremdanmietungen', '/einstellungen/fremdanmietungen', 'Fremdanmietungen', 'Vorlauf der Erinnerung an Rückgaben an Lieferanten, Push-Benachrichtigungen'),
                    $page('settings-fahrzeuge', '/einstellungen/fahrzeuge', 'Fahrzeuge', 'Standard-Kilometerkosten für Autos und Anhänger'),
                    $page('settings-fahrtenbuch', '/einstellungen/fahrtenbuch', 'Fahrtenbuch', 'Wie lange Fahrer eigene Fahrten ändern dürfen'),
                    $page('settings-routenplanung', '/einstellungen/routenplanung', 'Routenplanung', 'Straßenrouten und Fahrzeiten für Touren (OpenRouteService)'),
                ],
            ],
            'system' => [
                'label' => 'System & Integrationen',
                'desc' => 'Sicherheit, Schnittstellen, Partner-Instanzen, Cronjobs, Datensicherung',
                'pages' => [
                    $page('settings-sicherheit', '/einstellungen/sicherheit', 'Sicherheit', 'Automatische Abmeldung, Rückfragen überspringen'),
                    $page('settings-anmeldung', '/einstellungen/anmeldung', 'Anmeldung (LDAP/OAuth)', 'Anmeldeverfahren: lokal, LDAP / Active Directory oder OAuth 2.0 / OpenID Connect'),
                    $page('settings-integrationen', '/einstellungen/integrationen', t('nav.integration_settings'), 'Google, WhatsApp, DATEV und Basis-URL'),
                    $page('settings-api', '/einstellungen/api', t('nav.api_settings'), 'REST-API und Zugriffs-Tokens'),
                    $page('settings-partner', '/einstellungen/partner', 'Partner-Instanzen', 'Mit anderen Firmen befreunden: Materialpool, Anfragen, Techniker und Rabatte'),
                    $page('settings-bildoptimierung', '/einstellungen/bildoptimierung', t('nav.image_optimization_settings'), 'Hochgeladene Bilder mit ImageMagick komprimieren'),
                    $page('settings-ki-werbebilder', '/einstellungen/ki-werbebilder', t('nav.ai_ad_image_settings'), 'KI-Dienst für Werbebilder'),
                    $page('settings-dashboard-vorlagen', '/einstellungen/dashboard-vorlagen', t('nav.dashboard_templates'), 'Vorlagen für die Startseite, die sich Benutzer übernehmen können'),
                    $page('settings-cronjobs', '/einstellungen/cronjobs', 'Cronjobs', 'Einzurichtende Cronjobs mit Ausführungszeit im Crontab-Format'),
                    $page('settings-sicherung', '/einstellungen/sicherung', t('nav.backup_settings'), 'Export und Import der Daten'),
                ],
            ],
        ];
    }

    /** Gruppenschlüssel (z. B. "billing"), zu dem $activeNav gehört, oder null außerhalb der Einstellungen. */
    public static function groupKeyFor(string $activeNav): ?string
    {
        foreach (self::groups() as $groupKey => $group) {
            foreach ($group['pages'] as $page) {
                if ($page['key'] === $activeNav) {
                    return $groupKey;
                }
            }
        }

        return null;
    }
}
