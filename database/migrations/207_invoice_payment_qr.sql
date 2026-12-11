-- EPC QR code ("GiroCode") for banking apps on the invoice PDF: recipient,
-- IBAN, amount and remittance text are taken over by scanning it.
--
-- * payment_qr_enabled: print the QR code (on by default).
-- * payment_qr_purpose: remittance text template with placeholders like
--   {nummer}; NULL = "Rechnung {nummer}".

ALTER TABLE invoice_pdf_settings
    ADD COLUMN payment_qr_enabled TINYINT(1)   NOT NULL DEFAULT 1 AFTER closing_html,
    ADD COLUMN payment_qr_purpose VARCHAR(140) NULL AFTER payment_qr_enabled;
