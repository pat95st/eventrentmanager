-- Damages ("Schäden"): damage reports for units, events and internal use.
--
-- A damage is recorded on the return checklist (for one issued unit), freely
-- on an event (e.g. "case dirty", "cable missing") or internally without an
-- event (warehouse, own use). It runs through the statuses
-- gemeldet → bewertet → abgerechnet → erledigt (or verworfen) and states who
-- is liable (kunde / kulanz / intern). Damages with liability "kunde" of one
-- event can be billed with a damage invoice (invoices.kind = 'damage'),
-- which is not taxable by default (real compensation for damages, see
-- damage_settings). See App\Domain\Damage.
--
-- Also added here:
--  * articles.replacement_value: replacement value per unit, suggested as
--    amount for a total loss (falls back to the purchase price);
--  * inventory_numbers.retired_at/retired_reason: retired units ("ausgemustert",
--    e.g. after a total loss) are no longer available for rentals;
--  * invoices.kind/not_taxable: damage invoices and their tax treatment.

CREATE TABLE damages (
    id                   CHAR(36)       NOT NULL PRIMARY KEY,
    rental_id            CHAR(36)       NULL, -- NULL = internal damage without event
    customer_id          CHAR(36)       NULL, -- taken over from the event
    article_id           CHAR(36)       NULL,
    inventory_number_id  CHAR(36)       NULL,
    issued_item_id       CHAR(36)       NULL, -- entry of the return checklist the damage was reported on
    title                VARCHAR(255)   NOT NULL,
    description          TEXT           NULL,
    status               VARCHAR(20)    NOT NULL DEFAULT 'gemeldet', -- gemeldet | bewertet | abgerechnet | erledigt | verworfen
    liability            VARCHAR(20)    NOT NULL DEFAULT 'kunde',    -- kunde | kulanz | intern
    is_total_loss        TINYINT(1)     NOT NULL DEFAULT 0,          -- loss or total loss of the unit
    estimated_amount     DECIMAL(10, 2) NULL,
    final_amount         DECIMAL(10, 2) NULL,                        -- actual cost; billed instead of the estimate
    blocks_unit          TINYINT(1)     NOT NULL DEFAULT 0,          -- unit blocked for rentals while the damage is open
    rma_id               CHAR(36)       NULL,                        -- RMA created from the damage; closing it lifts the block
    invoice_id           CHAR(36)       NULL,                        -- damage invoice
    reported_by_user_id  CHAR(36)       NULL,
    reported_by_name     VARCHAR(255)   NULL,                        -- snapshot, stays when the user is deleted
    reported_at          DATETIME       NOT NULL,
    discard_reason       VARCHAR(500)   NULL,
    created_at           DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at           DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_damages_rental
        FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE SET NULL,
    CONSTRAINT fk_damages_customer
        FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
    CONSTRAINT fk_damages_article
        FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE SET NULL,
    CONSTRAINT fk_damages_inventory_number
        FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE SET NULL,
    CONSTRAINT fk_damages_issued_item
        FOREIGN KEY (issued_item_id) REFERENCES rental_issued_items (id) ON DELETE SET NULL,
    CONSTRAINT fk_damages_rma
        FOREIGN KEY (rma_id) REFERENCES rmas (id) ON DELETE SET NULL,
    CONSTRAINT fk_damages_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE SET NULL,
    CONSTRAINT fk_damages_reported_by
        FOREIGN KEY (reported_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
    INDEX idx_damages_rental (rental_id),
    INDEX idx_damages_customer (customer_id),
    INDEX idx_damages_inventory_number (inventory_number_id),
    INDEX idx_damages_status (status),
    INDEX idx_damages_reported_at (reported_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Photos and other files of a damage, stored under storage/uploads/schaeden/<damageId>/.
CREATE TABLE damage_files (
    id                 CHAR(36)     NOT NULL PRIMARY KEY,
    damage_id          CHAR(36)     NOT NULL,
    original_filename  VARCHAR(255) NOT NULL,
    stored_filename    VARCHAR(255) NOT NULL,
    mime_type          VARCHAR(100) NOT NULL,
    size_bytes         INT UNSIGNED NOT NULL,
    uploaded_at        DATETIME     NOT NULL,
    CONSTRAINT fk_damage_files_damage
        FOREIGN KEY (damage_id) REFERENCES damages (id) ON DELETE CASCADE,
    INDEX idx_damage_files_damage (damage_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Settings › Schäden (singleton).
-- invoice_taxable = 0: damage invoices are issued without VAT (not taxable
-- compensation); not_taxable_note replaces the default note on the invoice.
-- block_unit_default: default of the checkbox "block unit" when reporting.
CREATE TABLE damage_settings (
    id                  TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
    invoice_taxable     TINYINT(1)       NOT NULL DEFAULT 0,
    not_taxable_note    VARCHAR(500)     NULL,
    block_unit_default  TINYINT(1)       NOT NULL DEFAULT 1,
    CONSTRAINT chk_damage_settings_singleton CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO damage_settings (id) VALUES (1);

ALTER TABLE articles
    ADD COLUMN replacement_value DECIMAL(10, 2) NULL AFTER purchase_price; -- replacement value per unit, suggested for a total loss

ALTER TABLE inventory_numbers
    ADD COLUMN retired_at     DATE         NULL AFTER storage_location, -- retired ("ausgemustert"), no longer available
    ADD COLUMN retired_reason VARCHAR(500) NULL AFTER retired_at;

ALTER TABLE invoices
    ADD COLUMN kind        VARCHAR(20) NOT NULL DEFAULT 'standard' AFTER status, -- standard | damage
    ADD COLUMN not_taxable TINYINT(1)  NOT NULL DEFAULT 0 AFTER vat_rate_percent; -- no VAT (e.g. compensation for damages)
