-- ZUGFeRD / Factur-X e-invoices: when enabled (Settings › Steuern &
-- Firmendaten), finalized invoices and invoice corrections are rendered as
-- PDF/A-3 with the structured invoice data (UN/CEFACT CII, profile
-- EN 16931) embedded as factur-x.xml.

ALTER TABLE invoice_settings
    ADD COLUMN zugferd_enabled TINYINT(1) NOT NULL DEFAULT 0 AFTER small_business_note;
