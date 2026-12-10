-- Dokument-Layout page, part 2:
--
-- 1. Info block of the documents: per document type the lines can be
--    replaced by own templates with placeholders such as {nummer} or
--    {faellig_am} (lines_json, NULL = automatic lines), shown as plain
--    lines or as a two-column table (style), with an optional heading, and
--    the document number can follow the title (number_in_title). A document
--    type without a row keeps the automatic info block.
--
-- 2. Blocks can be hidden (e.g. the page number), and continuation pages
--    (page 2 onwards) have their own blocks, stored with the element_key
--    prefix "continuation." (e.g. "continuation.page_number"). A row may
--    now only change the visibility: x_mm/y_mm NULL = automatic position.

CREATE TABLE pdf_info_blocks (
    document_type   VARCHAR(40)  NOT NULL PRIMARY KEY,
    lines_json      TEXT         NULL DEFAULT NULL,
    style           VARCHAR(10)  NOT NULL DEFAULT 'lines',
    heading         VARCHAR(100) NULL DEFAULT NULL,
    number_in_title TINYINT(1)   NOT NULL DEFAULT 0,
    updated_at      DATETIME     NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE pdf_layout_elements
    MODIFY x_mm DECIMAL(6, 2) NULL,
    MODIFY y_mm DECIMAL(6, 2) NULL,
    ADD COLUMN hidden TINYINT(1) NULL DEFAULT NULL AFTER font_size;
