-- Subrentals ("Fremdanmietungen"): material rented from third parties that
-- are not partner instances (see App\Domain\Subrental).
--
-- * subrentals: one order at a supplier with a rental period (rent_from to
--   rent_until), a return deadline to the supplier (return_due_at, defaults
--   to the end of the period), optional link to ONE event (rental_id) and
--   additional costs (transport, insurance, ...). direct_billing = the
--   supplier invoices the event organizer directly (only with a linked
--   event); the costs then do not reduce the margin of the event and no
--   receipt can be linked. receipt_id/actual_cost: the supplier invoice
--   (Beleg) and the net amount that replaces the planned costs in the
--   calculation of the event. Status: draft | ordered | received |
--   returned | completed | cancelled. From "ordered" on (except cancelled)
--   the article positions count towards the availability of their article
--   for every day of the rental period.
-- * subrental_items: positions; either an article (counts towards the
--   availability) or a free text (costs only). pricing_mode 'flat' = price
--   per piece for the whole period, 'daily' = price per piece and day.
--   received_quantity/returned_quantity: partial deliveries and partial
--   returns to the supplier. supplier_serials: optional free text with the
--   serial/inventory numbers of the supplier.
-- * subrental_issues: foreign quantities handed out to an event and taken
--   back from the customer (no inventory numbers), per event and position.
-- * subrental_settings: lead time of the return reminder.
--
-- Also added: the numbering "subrental" (FA-2026-0001) and the permission
-- "fremdanmietungen" (granted to users with "artikelverwaltung").

CREATE TABLE subrentals (
    id                     CHAR(36)       NOT NULL PRIMARY KEY,
    subrental_number       VARCHAR(32)    NOT NULL,
    supplier_id            CHAR(36)       NOT NULL,
    rental_id              CHAR(36)       NULL,
    status                 VARCHAR(20)    NOT NULL DEFAULT 'draft',
    rent_from              DATE           NOT NULL,
    rent_until             DATE           NOT NULL,
    return_due_at          DATETIME       NOT NULL,
    direct_billing         TINYINT(1)     NOT NULL DEFAULT 0,
    extra_costs            DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    extra_costs_note       VARCHAR(255)   NULL,
    receipt_id             CHAR(36)       NULL,
    actual_cost            DECIMAL(10, 2) NULL,
    note                   TEXT           NULL,
    ordered_at             DATETIME       NULL,
    returned_at            DATETIME       NULL,
    due_reminder_sent_at   DATETIME       NULL,
    overdue_reminder_sent_at DATETIME     NULL,
    created_at             DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_subrentals_number UNIQUE (subrental_number),
    CONSTRAINT fk_subrentals_supplier
        FOREIGN KEY (supplier_id) REFERENCES suppliers (id) ON DELETE RESTRICT,
    CONSTRAINT fk_subrentals_rental
        FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE SET NULL,
    CONSTRAINT fk_subrentals_receipt
        FOREIGN KEY (receipt_id) REFERENCES receipts (id) ON DELETE SET NULL,
    INDEX idx_subrentals_supplier (supplier_id),
    INDEX idx_subrentals_rental (rental_id),
    INDEX idx_subrentals_status (status),
    INDEX idx_subrentals_period (rent_from, rent_until),
    INDEX idx_subrentals_return_due (return_due_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE subrental_items (
    id                 CHAR(36)       NOT NULL PRIMARY KEY,
    subrental_id       CHAR(36)       NOT NULL,
    sort_order         INT UNSIGNED   NOT NULL DEFAULT 0,
    article_id         CHAR(36)       NULL,     -- NULL = free text position (costs only)
    description        VARCHAR(255)   NULL,     -- label of a free text position
    quantity           INT UNSIGNED   NOT NULL,
    pricing_mode       VARCHAR(10)    NOT NULL DEFAULT 'flat', -- flat | daily
    unit_price         DECIMAL(10, 2) NOT NULL DEFAULT 0.00,  -- net, per piece (and day with 'daily')
    received_quantity  INT UNSIGNED   NOT NULL DEFAULT 0,
    returned_quantity  INT UNSIGNED   NOT NULL DEFAULT 0,
    supplier_serials   TEXT           NULL,
    CONSTRAINT fk_subrental_items_subrental
        FOREIGN KEY (subrental_id) REFERENCES subrentals (id) ON DELETE CASCADE,
    CONSTRAINT fk_subrental_items_article
        FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE RESTRICT,
    INDEX idx_subrental_items_subrental (subrental_id),
    INDEX idx_subrental_items_article (article_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE subrental_issues (
    id                 CHAR(36)     NOT NULL PRIMARY KEY,
    rental_id          CHAR(36)     NOT NULL,
    subrental_item_id  CHAR(36)     NOT NULL,
    article_id         CHAR(36)     NOT NULL,
    quantity_issued    INT UNSIGNED NOT NULL DEFAULT 0,
    quantity_returned  INT UNSIGNED NOT NULL DEFAULT 0,
    issued_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT uq_subrental_issues_rental_item UNIQUE (rental_id, subrental_item_id),
    CONSTRAINT fk_subrental_issues_rental
        FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE CASCADE,
    CONSTRAINT fk_subrental_issues_item
        FOREIGN KEY (subrental_item_id) REFERENCES subrental_items (id) ON DELETE CASCADE,
    INDEX idx_subrental_issues_item (subrental_item_id),
    INDEX idx_subrental_issues_article (article_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE subrental_settings (
    id                    TINYINT          NOT NULL PRIMARY KEY DEFAULT 1,
    reminder_days_before  TINYINT UNSIGNED NOT NULL DEFAULT 2,
    push_enabled          TINYINT(1)       NOT NULL DEFAULT 1,
    CONSTRAINT chk_subrental_settings_singleton CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT IGNORE INTO subrental_settings (id, reminder_days_before, push_enabled) VALUES (1, 2, 1);

INSERT IGNORE INTO document_numbering_settings (document_type, scheme, prefix, `separator`, digit_count) VALUES
    ('subrental', 'yearly', 'FA', '-', 4);

UPDATE users SET permissions = CONCAT(permissions, ',fremdanmietungen')
WHERE FIND_IN_SET('artikelverwaltung', permissions) > 0 AND FIND_IN_SET('fremdanmietungen', permissions) = 0;
