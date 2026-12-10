-- Configurable document footer (Settings › Fußzeile): instead of the
-- automatic footer built from company, tax and bank data, every column can
-- be filled with free text and placeholders such as {telefon} or {iban}.
-- columns_json holds a JSON list of up to 4 column templates (one line per
-- text line); custom = 0 keeps the automatic footer.

CREATE TABLE document_footer_settings (
    id           TINYINT    NOT NULL PRIMARY KEY DEFAULT 1,
    custom       TINYINT(1) NOT NULL DEFAULT 0,
    columns_json TEXT       NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO document_footer_settings (id, custom, columns_json) VALUES (1, 0, NULL);
