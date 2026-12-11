<?php

declare(strict_types=1);

namespace App\Domain\Mail;

/**
 * Kategorie einer ausgehenden E-Mail, genutzt zur Steuerung, welche Mails
 * bei gesetzter Archivierungsadresse per BCC archiviert werden (siehe
 * SmtpSettings::shouldArchive(), SmtpMailer::send()). Überschneidet sich
 * bewusst fast, aber nicht ganz mit EmailTemplateKey: TestMail hat keine
 * Vorlage (SendTestMailHandler bleibt hart kodiert), soll aber trotzdem
 * einzeln archivierbar/nicht-archivierbar sein.
 */
enum MailCategory: string
{
    case LoginOtp = 'login_otp';
    case PasswordSetupInvite = 'password_setup_invite';
    case PasswordReset = 'password_reset';
    case OfferPdf = 'offer_pdf';
    case PackingListPdf = 'packing_list_pdf';
    case InvoicePdf = 'invoice_pdf';
    case DunningNotice = 'dunning_notice';
    case InvoiceCorrection = 'invoice_correction';
    case TestMail = 'test_mail';
    case ReceiptInboxNotification = 'receipt_inbox_notification';
    case RentalPickupReminder = 'rental_pickup_reminder';
    case RentalReturnReminder = 'rental_return_reminder';
    case RentalCustomerChecklist = 'rental_customer_checklist';
    case NoticeDocuments = 'notice_documents';
    case TechnicianNotification = 'technician_notification';
    case DatevExport = 'datev_export';
    case StorageFolderShare = 'storage_folder_share';
    case InspectionNotification = 'inspection_notification';
    case SubrentalOrder = 'subrental_order';
    case SubrentalReminder = 'subrental_reminder';
    // Online offer acceptance (Migration 205)
    case OrderConfirmationAccepted = 'order_confirmation_accepted';
    case OfferCustomerResponse = 'offer_customer_response';
    // Customer portal (Migration 206)
    case CustomerPortalLogin = 'customer_portal_login';
    case InquiryReceived = 'inquiry_received';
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
            self::InvoiceCorrection => 'Rechnungskorrektur per E-Mail',
            self::TestMail => 'SMTP-Test-Mail',
            self::ReceiptInboxNotification => 'Neue Beleg-E-Mail im Posteingang',
            self::RentalPickupReminder => 'Erinnerung: Abholung',
            self::RentalReturnReminder => 'Erinnerung: Rückgabe',
            self::RentalCustomerChecklist => 'Kunden-Checkliste (Vollständigkeitsprüfung)',
            self::NoticeDocuments => 'Hinweisdokumente per E-Mail',
            self::TechnicianNotification => 'Techniker-Anfragen und -Einplanungen',
            self::DatevExport => 'DATEV-Export an den Steuerberater',
            self::StorageFolderShare => 'Ordner-Freigabe an den Kunden',
            self::InspectionNotification => 'Prüfungen: nicht bestanden und Wochenübersicht',
            self::SubrentalOrder => 'Fremdanmietung: Bestellung an den Lieferanten',
            self::SubrentalReminder => 'Fremdanmietung: Rückgabe an den Lieferanten fällig',
            self::OrderConfirmationAccepted => 'Auftragsbestätigung nach Online-Annahme',
            self::OfferCustomerResponse => 'Intern: Rückmeldung eines Kunden zu einem Angebot',
            self::CustomerPortalLogin => 'Anmeldelink zum Kundenportal',
            self::InquiryReceived => 'Intern: Neue Anfrage',
            self::MissingAccessories => 'Fehlendes Zubehör nach der Rückgabe',
        };
    }
}
