<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Ein Schlüssel je Stelle im Code, an der eine E-Mail mit einer im
 * Admin-Bereich bearbeitbaren Vorlage (siehe EmailTemplate/
 * EmailTemplateRepositoryInterface) verschickt wird. NICHT dabei: die
 * SMTP-Test-Mail (SendTestMailHandler) — die bleibt bewusst fest im Code,
 * um die SMTP-Konfiguration unabhängig von eventuell fehlerhaften Vorlagen
 * testen zu können.
 */
enum EmailTemplateKey: string
{
    case LoginOtp = 'login_otp';
    case PasswordSetupInvite = 'password_setup_invite';
    case PasswordReset = 'password_reset';
    case OfferPdf = 'offer_pdf';
    case PackingListPdf = 'packing_list_pdf';
    case InvoicePdf = 'invoice_pdf';
    case DunningNotice = 'dunning_notice';
    case InvoiceCorrection = 'invoice_correction';
    case RentalPickupReminder = 'rental_pickup_reminder';
    case RentalReturnReminder = 'rental_return_reminder';
    case RentalCustomerChecklist = 'rental_customer_checklist';
    // Techniker-Einsatzplanung (Migration 134)
    case TechnicianRequest = 'technician_request';
    case TechnicianReminder = 'technician_reminder';
    case TechnicianAssigned = 'technician_assigned';
    // Ordner im Dateiablagesystem (Migration 148)
    case StorageFolderShare = 'storage_folder_share';
    case StorageFolderSharePassword = 'storage_folder_share_password';
    // Online-Annahme von Angeboten (Migration 205)
    case OrderConfirmationAccepted = 'order_confirmation_accepted';
    case OfferCustomerResponse = 'offer_customer_response';
    // Kundenportal (Migration 206)
    case CustomerPortalLogin = 'customer_portal_login';
    case InquiryReceived = 'inquiry_received';
    // Missing accessories at return (migration 209)
    case MissingAccessories = 'missing_accessories';

    public function label(): string
    {
        return match ($this) {
            self::LoginOtp => 'Anmeldecode (2FA per E-Mail)',
            self::PasswordSetupInvite => 'Neuer Benutzer: Passwort einrichten',
            self::PasswordReset => 'Passwort vergessen',
            self::OfferPdf => 'Angebot per E-Mail',
            self::PackingListPdf => 'Packliste per E-Mail',
            self::InvoicePdf => 'Rechnung per E-Mail',
            self::DunningNotice => 'Mahnung per E-Mail',
            self::InvoiceCorrection => 'Rechnungskorrektur / Stornorechnung per E-Mail',
            self::RentalPickupReminder => 'Erinnerung: Abholung',
            self::RentalReturnReminder => 'Erinnerung: Rückgabe',
            self::RentalCustomerChecklist => 'Kunden-Checkliste (Vollständigkeitsprüfung)',
            self::TechnicianRequest => 'Techniker: Anfrage für eine Veranstaltung',
            self::TechnicianReminder => 'Techniker: Erinnerung an offene Anfrage',
            self::TechnicianAssigned => 'Techniker: Einplanung für eine Veranstaltung',
            self::StorageFolderShare => 'Ordner-Freigabe (Nextcloud/ownCloud)',
            self::StorageFolderSharePassword => 'Ordner-Freigabe: Passwort',
            self::OrderConfirmationAccepted => 'Auftragsbestätigung nach Online-Annahme',
            self::OfferCustomerResponse => 'Intern: Rückmeldung eines Kunden zu einem Angebot',
            self::CustomerPortalLogin => 'Anmeldelink zum Kundenportal',
            self::InquiryReceived => 'Intern: Neue Anfrage',
            self::MissingAccessories => 'Fehlendes Zubehör nach der Rückgabe',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::LoginOtp => 'Wird verschickt, wenn sich ein Benutzer mit E-Mail-Code als zweitem Faktor anmeldet.',
            self::PasswordSetupInvite => 'Wird verschickt, wenn ein Administrator einen neuen Benutzer ohne Startpasswort anlegt.',
            self::PasswordReset => 'Wird verschickt, wenn ein Benutzer über "Passwort vergessen" ein neues Passwort anfordert.',
            self::OfferPdf => 'Wird verschickt, wenn ein Angebot als PDF an einen Kunden gemailt wird.',
            self::PackingListPdf => 'Wird verschickt, wenn die Packliste einer Veranstaltung als PDF an einen Kunden gemailt wird.',
            self::InvoicePdf => 'Wird verschickt, wenn eine Rechnung als PDF (inkl. XRechnung-XML-Anhang bei finalisierten Rechnungen) an einen Kunden gemailt wird.',
            self::DunningNotice => 'Wird verschickt, wenn für eine überfällige Rechnung eine Mahnung als PDF an einen Kunden gemailt wird (manuell oder automatisch, siehe Mahnwesen-Einstellungen).',
            self::InvoiceCorrection => 'Wird verschickt, wenn eine ausgestellte Rechnungskorrektur oder Stornorechnung als PDF (inkl. XRechnung-XML) an einen Kunden gemailt wird.',
            self::RentalPickupReminder => 'Wird automatisch verschickt, wenn der Abholtermin einer Vermietung innerhalb des eingestellten Vorlaufs bevorsteht (siehe Einstellungen -> Erinnerungen).',
            self::RentalReturnReminder => 'Wird automatisch verschickt, wenn der Rückgabetermin einer Vermietung innerhalb des eingestellten Vorlaufs bevorsteht (siehe Einstellungen -> Erinnerungen).',
            self::RentalCustomerChecklist => 'Enthält den Link zur Kunden-Checkliste (Vollständigkeitsprüfung vor dem Abbau) — manuell über die Veranstaltungs-Detailseite verschickt oder automatisch vor dem Rückgabetermin (siehe Einstellungen -> Erinnerungen).',
            self::TechnicianRequest => 'Wird an einen Techniker verschickt, der einer Veranstaltung erst zustimmen muss, sobald er angefragt wird. Enthält eine Termineinladung (.ics).',
            self::TechnicianReminder => 'Wird erneut verschickt, wenn ein angefragter Techniker nicht zu- oder abgesagt hat (Zeitpunkte unter Einstellungen › Techniker & Gewerke). Enthält eine Termineinladung (.ics).',
            self::TechnicianAssigned => 'Wird an einen direkt verplanbaren Techniker verschickt, sobald er einer Veranstaltung zugeteilt wird. Enthält eine Termineinladung (.ics).',
            self::StorageFolderShare => 'Wird an den Kunden verschickt, sobald der Ordner einer Veranstaltung oder eines Kunden per Link freigegeben wird. Das Freigabe-Passwort steht bewusst nicht in der E-Mail. Bei Nextcloud verschickt Nextcloud die Einladung selbst; diese Vorlage wird dort nur für „Link erneut senden“ verwendet.',
            self::StorageFolderSharePassword => 'Wird nur verschickt, wenn der Benutzer nach dem Erzeugen eines Freigabe-Passworts ausdrücklich „per E-Mail senden“ wählt.',
            self::OrderConfirmationAccepted => 'Wird an den Kunden verschickt, sobald er ein Angebot online angenommen hat. Enthält die Auftragsbestätigung als PDF.',
            self::OfferCustomerResponse => 'Wird an die interne Adresse aus Einstellungen › Online-Annahme verschickt, wenn ein Kunde ein Angebot online annimmt, ablehnt oder eine Änderung wünscht.',
            self::CustomerPortalLogin => 'Wird verschickt, wenn ein Kunde im Kundenportal einen Anmeldelink anfordert.',
            self::InquiryReceived => 'Wird an die interne Adresse aus Einstellungen › Online-Annahme verschickt, sobald über das Kundenportal oder das Anfrageformular eine neue Anfrage eingeht.',
            self::MissingAccessories => 'Listet das bei der Rückgabe fehlende Zubehör mit Ersatzwert und Nachlieferfrist auf — manuell über die Veranstaltungs-Detailseite verschickt.',
        };
    }

    /**
     * Verfügbare Platzhalter für diese Vorlage, als [Platzhalter => Erklärung].
     * {{company_name}} ist IMMER zusätzlich verfügbar (siehe EmailTemplateRenderer),
     * wird hier daher nicht extra aufgeführt.
     *
     * @return array<string, string>
     */
    public function availableVariables(): array
    {
        return match ($this) {
            self::LoginOtp => [
                'code' => 'Der sechsstellige Anmeldecode',
                'valid_minutes' => 'Gültigkeitsdauer des Codes in Minuten',
            ],
            self::PasswordSetupInvite, self::PasswordReset => [
                'link' => 'Der Link zum Festlegen des Passworts',
                'valid_hours' => 'Gültigkeitsdauer des Links in Stunden',
            ],
            self::OfferPdf => [
                'customer_name' => 'Name des Kunden (leer, falls kein Kunde verknüpft ist)',
                'location_line' => 'Zeile "Ort: ..." inkl. Zeilenumbruch, oder leer, falls kein Ort hinterlegt ist',
                'date_range' => 'Zeitraum des Angebots, formatiert (TT.MM.JJJJ - TT.MM.JJJJ)',
                'valid_until_line' => 'Zeile "Gültig bis: ..." inkl. Zeilenumbruch, oder leer, falls kein Datum gesetzt ist',
                'note_html' => 'Vom Versender frei eingegebene Anmerkung als HTML-Absatz, oder leer',
                'accept_link' => 'Link zur Online-Ansicht und -Annahme des Angebots, oder leer, falls die Online-Annahme für dieses Angebot nicht möglich ist',
                'accept_link_html' => 'Absatz mit dem Link zur Online-Annahme, oder leer, falls die Online-Annahme für dieses Angebot nicht möglich ist',
                'portal_link' => 'Link zum Kundenportal, oder leer, falls das Kundenportal ausgeschaltet ist',
                'portal_link_html' => 'Absatz mit dem Link zum Kundenportal, oder leer, falls das Kundenportal ausgeschaltet ist',
            ],
            self::PackingListPdf => [
                'event_name' => 'Name der Veranstaltung',
                'customer_name' => 'Name des Kunden',
                'location_line' => 'Zeile "Ort: ..." inkl. Zeilenumbruch, oder leer, falls kein Ort hinterlegt ist',
                'date_range' => 'Zeitraum der Veranstaltung, formatiert (TT.MM.JJJJ - TT.MM.JJJJ)',
                'note_html' => 'Vom Versender frei eingegebene Anmerkung als HTML-Absatz, oder leer',
            ],
            self::InvoicePdf => [
                'customer_name' => 'Name des Kunden (leer, falls kein Kunde verknüpft ist)',
                'location_line' => 'Zeile "Ort: ..." inkl. Zeilenumbruch, oder leer, falls kein Ort hinterlegt ist',
                'date_range' => 'Leistungszeitraum der Rechnung, formatiert (TT.MM.JJJJ - TT.MM.JJJJ)',
                'invoice_number' => 'Rechnungsnummer',
                'due_date' => 'Fälligkeitsdatum, formatiert (TT.MM.JJJJ)',
                'note_html' => 'Vom Versender frei eingegebene Anmerkung als HTML-Absatz, oder leer',
                'payment_link_html' => 'Absatz mit dem Link zur Online-Zahlung (PayPal/SumUp), oder leer, falls Online-Zahlung nicht eingerichtet ist',
                'portal_link' => 'Link zum Kundenportal, oder leer, falls das Kundenportal ausgeschaltet ist',
                'portal_link_html' => 'Absatz mit dem Link zum Kundenportal, oder leer, falls das Kundenportal ausgeschaltet ist',
            ],
            self::DunningNotice => [
                'customer_name' => 'Name des Kunden (leer, falls kein Kunde verknüpft ist)',
                'dunning_number' => 'Mahnungsnummer',
                'dunning_level_name' => 'Name der Mahnstufe (z. B. "Zahlungserinnerung", "1. Mahnung")',
                'invoice_number' => 'Nummer der gemahnten Rechnung',
                'due_date' => 'Ursprüngliches Fälligkeitsdatum der Rechnung, formatiert (TT.MM.JJJJ)',
                'total_due' => 'Gesamtbetrag inkl. Mahngebühr, formatiert (z. B. "123,45 €")',
            ],
            self::InvoiceCorrection => [
                'customer_name' => 'Name des Kunden mit führendem Komma (leer, falls kein Kunde verknüpft ist)',
                'document_title' => '"Rechnungskorrektur" oder "Stornorechnung"',
                'correction_number' => 'Nummer der Korrektur (z. B. RK-0001)',
                'invoice_number' => 'Nummer der korrigierten Rechnung',
                'invoice_date' => 'Datum der korrigierten Rechnung (TT.MM.JJJJ)',
                'reason' => 'Grund der Korrektur',
                'amount' => 'Korrekturbetrag brutto, formatiert (z. B. "-96,27 €")',
                'payment_line' => 'Hinweis zur Erstattung bzw. Zahlung (wie im PDF)',
                'note_html' => 'Vom Versender frei eingegebene Anmerkung als HTML-Absatz, oder leer',
            ],
            self::RentalPickupReminder => [
                'customer_name' => 'Name des Kunden',
                'event_name' => 'Name der Veranstaltung',
                'pickup_at' => 'Abholtermin, formatiert (TT.MM.JJJJ, HH:MM Uhr)',
                'warehouse_line' => 'Zeile "Abholort: ..." mit Name und Adresse des Lagerorts inkl. Zeilenumbruch, oder leer, falls kein Lagerort hinterlegt ist',
            ],
            self::RentalReturnReminder => [
                'customer_name' => 'Name des Kunden',
                'event_name' => 'Name der Veranstaltung',
                'return_at' => 'Rückgabetermin, formatiert (TT.MM.JJJJ, HH:MM Uhr)',
                'warehouse_line' => 'Zeile "Rückgabeort: ..." mit Name und Adresse des Lagerorts inkl. Zeilenumbruch, oder leer, falls kein Lagerort hinterlegt ist',
            ],
            self::RentalCustomerChecklist => [
                'customer_name' => 'Name des Kunden',
                'event_name' => 'Name der Veranstaltung',
                'return_at' => 'Rückgabetermin, formatiert (TT.MM.JJJJ, HH:MM Uhr), oder leer, falls kein Termin hinterlegt ist',
                'link' => 'Der Link zur Kunden-Checkliste',
            ],
            self::TechnicianRequest, self::TechnicianReminder, self::TechnicianAssigned => [
                'technician_name' => 'Vorname bzw. Name des Technikers',
                'event_name' => 'Name der Veranstaltung',
                'date_range' => 'Zeitraum der Veranstaltung (TT.MM.JJJJ – TT.MM.JJJJ)',
                'schedule_line' => 'Zeile "Abholung/Rückgabe: ..." inkl. Zeilenumbruch, oder leer',
                'location_line' => 'Zeile "Ort: ..." inkl. Zeilenumbruch, oder leer',
                'trades' => 'Gewerke, die der Techniker übernehmen soll (oder "–")',
                'note_line' => 'Hinweis zur Anfrage inkl. Zeilenumbruch, oder leer',
                'link' => 'Link zur Veranstaltung in der App (Login erforderlich)',
            ],
            self::StorageFolderShare => [
                'customer_name' => 'Name des Kunden',
                'folder_name' => 'Name des freigegebenen Ordners',
                'link' => 'Der Freigabe-Link',
                'permission' => 'Was der Kunde über den Link darf (z. B. "Nur ansehen und herunterladen")',
                'password_line' => 'Absatz mit dem Hinweis auf den Passwortschutz, oder leer, falls kein Passwort gesetzt ist',
            ],
            self::StorageFolderSharePassword => [
                'customer_name' => 'Name des Kunden',
                'folder_name' => 'Name des freigegebenen Ordners',
                'password' => 'Das Passwort der Freigabe',
            ],
            self::OrderConfirmationAccepted => [
                'customer_name' => 'Name des Kunden mit führendem Komma (leer, falls kein Kunde verknüpft ist)',
                'signer_name' => 'Name der Person, die das Angebot angenommen hat',
                'offer_number' => 'Nummer des angenommenen Angebots',
                'order_confirmation_number' => 'Nummer der Auftragsbestätigung',
                'location_line' => 'Zeile "Ort: ..." inkl. Zeilenumbruch, oder leer, falls kein Ort hinterlegt ist',
                'date_range' => 'Zeitraum der Veranstaltung, formatiert (TT.MM.JJJJ - TT.MM.JJJJ)',
                'link' => 'Link zur Online-Ansicht des Angebots',
                'portal_link' => 'Link zum Kundenportal, oder leer, falls das Kundenportal ausgeschaltet ist',
                'portal_link_html' => 'Absatz mit dem Link zum Kundenportal, oder leer, falls das Kundenportal ausgeschaltet ist',
            ],
            self::OfferCustomerResponse => [
                'offer_number' => 'Nummer des Angebots',
                'customer_name' => 'Name des Kunden',
                'response' => 'Art der Rückmeldung ("Angenommen", "Abgelehnt" oder "Änderungswunsch")',
                'signer_name_line' => 'Zeile "Angenommen von: ..." inkl. Zeilenumbruch, oder leer',
                'message_html' => 'Begründung bzw. Änderungswunsch des Kunden als HTML-Absatz, oder leer',
                'order_confirmation_line' => 'Zeile "Auftragsbestätigung: ..." inkl. Zeilenumbruch, oder leer',
                'link' => 'Link zum Angebot in der App (Login erforderlich)',
            ],
            self::CustomerPortalLogin => [
                'link' => 'Der Anmeldelink (einmal nutzbar)',
                'customer_name' => 'Name des Kunden',
                'company_name' => 'Name Ihrer Firma',
                'valid_minutes' => 'Gültigkeitsdauer des Links in Minuten',
            ],
            self::MissingAccessories => [
                'customer_name' => 'Name des Kunden',
                'event_name' => 'Name der Veranstaltung',
                'items_html' => 'Tabelle des fehlenden Zubehörs (Material, Anzahl, Ersatzwert, Nachlieferfrist) als HTML',
                'total_amount' => 'Summe der Ersatzwerte, formatiert mit Euro-Zeichen',
                'deadline_line' => 'Absatz mit der frühesten Nachlieferfrist, oder leer, falls keine Frist läuft',
            ],
            self::InquiryReceived => [
                'name' => 'Name bzw. Firma des Anfragenden',
                'source' => 'Herkunft ("Kundenportal" oder "Anfrageformular")',
                'details_html' => 'Eckdaten der Anfrage (Zeitraum, Ort, Art, Kontakt) als HTML',
                'items_html' => 'Liste der gewünschten Artikel als HTML, oder leer',
                'message_html' => 'Nachricht des Anfragenden als HTML-Absatz, oder leer',
                'link' => 'Link zur Anfrage in der App (Login erforderlich)',
            ],
        };
    }

    public function defaultSubject(): string
    {
        return match ($this) {
            self::LoginOtp => 'Ihr Anmeldecode für {{company_name}}',
            self::PasswordSetupInvite => 'Ihr Zugang zur {{company_name}}-Verwaltung',
            self::PasswordReset => 'Passwort zurücksetzen',
            self::OfferPdf => 'Ihr Angebot',
            self::PackingListPdf => 'Packliste für Ihre Veranstaltung',
            self::InvoicePdf => 'Ihre Rechnung {{invoice_number}}',
            self::DunningNotice => '{{dunning_level_name}}: Rechnung {{invoice_number}}',
            self::InvoiceCorrection => '{{document_title}} {{correction_number}} zu Rechnung {{invoice_number}}',
            self::RentalPickupReminder => 'Erinnerung: Abholung für {{event_name}}',
            self::RentalReturnReminder => 'Erinnerung: Rückgabe für {{event_name}}',
            self::RentalCustomerChecklist => 'Vollständigkeits-Checkliste für {{event_name}}',
            self::TechnicianRequest => 'Anfrage: {{event_name}} ({{date_range}})',
            self::TechnicianReminder => 'Erinnerung – bitte zu- oder absagen: {{event_name}} ({{date_range}})',
            self::TechnicianAssigned => 'Einplanung: {{event_name}} ({{date_range}})',
            self::StorageFolderShare => 'Ordner-Freigabe: {{folder_name}}',
            self::StorageFolderSharePassword => 'Passwort für Ihren Ordner {{folder_name}}',
            self::OrderConfirmationAccepted => 'Ihre Auftragsbestätigung {{order_confirmation_number}}',
            self::OfferCustomerResponse => 'Angebot {{offer_number}}: {{response}} ({{customer_name}})',
            self::CustomerPortalLogin => 'Ihr Anmeldelink zum Kundenportal',
            self::InquiryReceived => 'Neue Anfrage: {{name}}',
            self::MissingAccessories => 'Fehlendes Zubehör: {{event_name}}',
        };
    }

    public function defaultBodyHtml(): string
    {
        return match ($this) {
            self::LoginOtp => "<p>Ihr Anmeldecode lautet: <strong>{{code}}</strong></p>\n<p>Der Code ist {{valid_minutes}} Minuten gültig. Falls Sie diesen Code nicht angefordert haben, ignorieren Sie diese E-Mail.</p>",
            self::PasswordSetupInvite => "<p>Hallo,</p>\n<p>für Sie wurde ein Benutzerkonto in der {{company_name}}-Verwaltung angelegt. Bitte legen Sie über folgenden Link Ihr Passwort fest:</p>\n<p><a href=\"{{link}}\">{{link}}</a></p>\n<p>Der Link ist {{valid_hours}} Stunden gültig.</p>",
            self::PasswordReset => "<p>Hallo,</p>\n<p>für Ihr Konto in der {{company_name}}-Verwaltung wurde ein neues Passwort angefordert. Über folgenden Link können Sie ein neues Passwort festlegen:</p>\n<p><a href=\"{{link}}\">{{link}}</a></p>\n<p>Der Link ist {{valid_hours}} Stunden gültig. Falls Sie diese Anfrage nicht gestellt haben, können Sie diese E-Mail ignorieren — es ändert sich nichts an Ihrem Konto.</p>",
            self::OfferPdf => "<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie unser Angebot.</p>\n<p>{{location_line}}Zeitraum: {{date_range}}<br>{{valid_until_line}}</p>\n{{accept_link_html}}\n{{portal_link_html}}\n{{note_html}}\n<p>Mit freundlichen Grüßen</p>",
            self::PackingListPdf => "<p>Guten Tag,</p>\n<p>im Anhang finden Sie die Packliste für folgende Veranstaltung:</p>\n<p>Veranstaltung: {{event_name}}<br>Kunde: {{customer_name}}<br>{{location_line}}Zeitraum: {{date_range}}</p>\n{{note_html}}\n<p>Mit freundlichen Grüßen</p>",
            self::InvoicePdf => "<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie Ihre Rechnung {{invoice_number}} (inkl. XRechnung-XML zur elektronischen Weiterverarbeitung).</p>\n<p>{{location_line}}Leistungszeitraum: {{date_range}}<br>Fällig am: {{due_date}}</p>\n{{note_html}}\n{{payment_link_html}}\n{{portal_link_html}}\n<p>Mit freundlichen Grüßen</p>",
            self::DunningNotice => "<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie eine {{dunning_level_name}} zu unserer Rechnung {{invoice_number}}, die am {{due_date}} fällig war.</p>\n<p>Offener Gesamtbetrag: {{total_due}}</p>\n<p>Bitte begleichen Sie den Betrag umgehend. Sollte dies bereits geschehen sein, betrachten Sie diese E-Mail als gegenstandslos.</p>\n<p>Mit freundlichen Grüßen</p>",
            self::InvoiceCorrection => "<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie unsere {{document_title}} {{correction_number}} zur Rechnung {{invoice_number}} vom {{invoice_date}} (inkl. E-Rechnung als XML zur elektronischen Weiterverarbeitung).</p>\n<p>Grund: {{reason}}<br>Betrag: {{amount}}</p>\n<p>{{payment_line}}</p>\n{{note_html}}\n<p>Mit freundlichen Grüßen</p>",
            self::RentalPickupReminder => "<p>Guten Tag {{customer_name}},</p>\n<p>wir möchten Sie an die bevorstehende Abholung für folgende Veranstaltung erinnern:</p>\n<p>Veranstaltung: {{event_name}}<br>Abholtermin: {{pickup_at}}<br>{{warehouse_line}}</p>\n<p>Mit freundlichen Grüßen</p>",
            self::RentalReturnReminder => "<p>Guten Tag {{customer_name}},</p>\n<p>wir möchten Sie an die bevorstehende Rückgabe für folgende Veranstaltung erinnern:</p>\n<p>Veranstaltung: {{event_name}}<br>Rückgabetermin: {{return_at}}<br>{{warehouse_line}}</p>\n<p>Mit freundlichen Grüßen</p>",
            self::RentalCustomerChecklist => "<p>Guten Tag {{customer_name}},</p>\n<p>bitte prüfen Sie vor dem Abbau über folgenden Link, ob alle für Ihre Veranstaltung ausgegebenen Artikel vollständig vorhanden sind:</p>\n<p><a href=\"{{link}}\">{{link}}</a></p>\n<p>Veranstaltung: {{event_name}}<br>Rückgabetermin: {{return_at}}</p>\n<p>Mit freundlichen Grüßen</p>",
            self::TechnicianRequest => "<p>Hallo {{technician_name}},</p>\n<p>wir möchten dich für folgende Veranstaltung anfragen:</p>\n<p>Veranstaltung: {{event_name}}<br>Zeitraum: {{date_range}}<br>{{schedule_line}}{{location_line}}Gewerke: {{trades}}</p>\n{{note_line}}\n<p>Bitte sag uns über deinen Login zu oder ab:<br><a href=\"{{link}}\">{{link}}</a></p>\n<p>Die Termineinladung findest du im Anhang.</p>\n<p>Viele Grüße<br>{{company_name}}</p>",
            self::TechnicianReminder => "<p>Hallo {{technician_name}},</p>\n<p>zu folgender Veranstaltung haben wir noch keine Rückmeldung von dir:</p>\n<p>Veranstaltung: {{event_name}}<br>Zeitraum: {{date_range}}<br>{{schedule_line}}{{location_line}}Gewerke: {{trades}}</p>\n{{note_line}}\n<p>Bitte sag uns über deinen Login zu oder ab:<br><a href=\"{{link}}\">{{link}}</a></p>\n<p>Viele Grüße<br>{{company_name}}</p>",
            self::TechnicianAssigned => "<p>Hallo {{technician_name}},</p>\n<p>du bist für folgende Veranstaltung eingeplant:</p>\n<p>Veranstaltung: {{event_name}}<br>Zeitraum: {{date_range}}<br>{{schedule_line}}{{location_line}}Gewerke: {{trades}}</p>\n{{note_line}}\n<p>Alle Details findest du in der App:<br><a href=\"{{link}}\">{{link}}</a></p>\n<p>Die Termineinladung findest du im Anhang.</p>\n<p>Viele Grüße<br>{{company_name}}</p>",
            self::StorageFolderShare => "<p>Guten Tag {{customer_name}},</p>\n<p>wir haben einen Ordner für Sie freigegeben:</p>\n<p>Ordner: {{folder_name}}<br>Berechtigung: {{permission}}</p>\n<p><a href=\"{{link}}\">{{link}}</a></p>\n{{password_line}}\n<p>Mit freundlichen Grüßen</p>",
            self::StorageFolderSharePassword => "<p>Guten Tag {{customer_name}},</p>\n<p>das Passwort für den freigegebenen Ordner „{{folder_name}}“ lautet:</p>\n<p><strong>{{password}}</strong></p>\n<p>Den Link zum Ordner haben Sie in einer separaten E-Mail erhalten.</p>\n<p>Mit freundlichen Grüßen</p>",
            self::OrderConfirmationAccepted => "<p>Guten Tag{{customer_name}},</p>\n<p>vielen Dank für Ihren Auftrag! {{signer_name}} hat unser Angebot {{offer_number}} online angenommen. Im Anhang finden Sie die Auftragsbestätigung {{order_confirmation_number}}.</p>\n<p>{{location_line}}Zeitraum: {{date_range}}</p>\n<p>Angebot und Auftragsbestätigung können Sie jederzeit hier abrufen:<br><a href=\"{{link}}\">{{link}}</a></p>\n{{portal_link_html}}\n<p>Mit freundlichen Grüßen</p>",
            self::OfferCustomerResponse => "<p>Rückmeldung zu Angebot {{offer_number}}: <strong>{{response}}</strong></p>\n<p>Kunde: {{customer_name}}<br>{{signer_name_line}}{{order_confirmation_line}}</p>\n{{message_html}}\n<p><a href=\"{{link}}\">{{link}}</a></p>",
            self::CustomerPortalLogin => "<p>Guten Tag,</p>\n<p>über folgenden Link melden Sie sich im Kundenportal von {{company_name}} an ({{customer_name}}):</p>\n<p><a href=\"{{link}}\">{{link}}</a></p>\n<p>Der Link ist {{valid_minutes}} Minuten gültig und kann nur einmal verwendet werden. Falls Sie keinen Anmeldelink angefordert haben, können Sie diese E-Mail ignorieren.</p>\n<p>Mit freundlichen Grüßen</p>",
            self::MissingAccessories => "<p>Guten Tag {{customer_name}},</p>\n<p>vielen Dank für die Rückgabe des Materials zu Ihrer Veranstaltung {{event_name}}. Bei der Rücknahme haben wir festgestellt, dass folgendes Zubehör fehlt:</p>\n{{items_html}}\n<p>Summe der Ersatzwerte: <strong>{{total_amount}}</strong></p>\n{{deadline_line}}\n<p>Sollte das Zubehör nicht zurückkommen, stellen wir Ihnen den Ersatzwert in Rechnung bzw. verrechnen ihn mit Ihrer Kaution.</p>\n<p>Mit freundlichen Grüßen<br>{{company_name}}</p>",
            self::InquiryReceived => "<p>Neue Anfrage über {{source}}: <strong>{{name}}</strong></p>\n{{details_html}}\n{{items_html}}\n{{message_html}}\n<p><a href=\"{{link}}\">{{link}}</a></p>",
        };
    }
}
