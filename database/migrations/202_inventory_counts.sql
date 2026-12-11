-- Inventory counts ("Inventur"): count the units of a warehouse with a
-- barcode scanner (phone camera or hand scanner, see
-- App\Domain\InventoryCount) and reconcile target and actual stock.
--
-- * inventory_numbers.warehouse_id: home warehouse of a unit = target
--   location for inventory counts. Not changed by rentals (a return to
--   another warehouse shows up as "wrong location" in the next count). If
--   there is exactly one warehouse, all active units are assigned to it.
-- * inventory_numbers.retirement_type: kind of disposal (verloren |
--   verschrottet | sonstiges). Every retirement now counts as a disposal in
--   the depreciation (AfA), not only sales. Existing retirements become
--   'sonstiges'. retired_inventory_count_id: the count a loss was written
--   off from.
-- * inventory_counts: one count per warehouse (only one open count per
--   warehouse, checked when starting a count). status: offen |
--   abgeschlossen | abgebrochen. warehouse_name is a snapshot for the log.
--   not_seen_months: threshold for "not seen for X months".
-- * inventory_count_scans: every scan with user and time; unknown codes
--   keep inventory_number_id NULL. client_scan_id makes resubmitting the
--   offline queue of the PWA idempotent.
-- * inventory_count_items: the reconciliation frozen when the count is
--   closed (category gefunden | fehlend | falscher_ort | ohne_lager |
--   erwartet_abwesend | unstimmigkeit | wieder_aufgetaucht | unbekannt) and
--   what was done with each row (resolution ausgebucht | umgebucht |
--   zugeordnet | storniert).
-- * inventory_count_settings: global default for not_seen_months.
--
-- Also added: the permission "inventur" (granted to users with
-- "artikelverwaltung" or "ausgabe_ruecknahme").

ALTER TABLE inventory_numbers
    ADD COLUMN warehouse_id CHAR(36) NULL DEFAULT NULL AFTER storage_location,
    ADD COLUMN retirement_type VARCHAR(20) NULL DEFAULT NULL AFTER retired_reason,
    ADD COLUMN retired_inventory_count_id CHAR(36) NULL DEFAULT NULL AFTER retirement_type,
    ADD CONSTRAINT fk_inventory_numbers_warehouse
        FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE SET NULL,
    ADD INDEX idx_inventory_numbers_warehouse (warehouse_id);

UPDATE inventory_numbers SET retirement_type = 'sonstiges'
WHERE retired_at IS NOT NULL AND retirement_type IS NULL;

UPDATE inventory_numbers n
    JOIN (SELECT MIN(id) AS id FROM warehouses HAVING COUNT(*) = 1) w
SET n.warehouse_id = w.id
WHERE n.warehouse_id IS NULL
  AND n.retired_at IS NULL
  AND NOT EXISTS (SELECT 1 FROM sales s WHERE s.inventory_number_id = n.id);

CREATE TABLE inventory_counts (
    id                  CHAR(36)         NOT NULL PRIMARY KEY,
    warehouse_id        CHAR(36)         NULL,
    warehouse_name      VARCHAR(255)     NOT NULL,
    status              VARCHAR(20)      NOT NULL DEFAULT 'offen',
    not_seen_months     TINYINT UNSIGNED NOT NULL DEFAULT 12,
    note                VARCHAR(500)     NULL,
    started_at          DATETIME         NOT NULL,
    started_by_user_id  CHAR(36)         NULL,
    started_by_name     VARCHAR(255)     NULL,
    closed_at           DATETIME         NULL,
    closed_by_user_id   CHAR(36)         NULL,
    closed_by_name      VARCHAR(255)     NULL,
    CONSTRAINT fk_inventory_counts_warehouse
        FOREIGN KEY (warehouse_id) REFERENCES warehouses (id) ON DELETE SET NULL,
    INDEX idx_inventory_counts_status (status, started_at),
    INDEX idx_inventory_counts_warehouse_status (warehouse_id, status)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE inventory_count_scans (
    id                   CHAR(36)     NOT NULL PRIMARY KEY,
    inventory_count_id   CHAR(36)     NOT NULL,
    code                 VARCHAR(255) NOT NULL,
    inventory_number_id  CHAR(36)     NULL,
    client_scan_id       VARCHAR(64)  NULL,
    scanned_at           DATETIME     NOT NULL,
    received_at          DATETIME     NOT NULL,
    user_id              CHAR(36)     NULL,
    user_name            VARCHAR(255) NULL,
    CONSTRAINT fk_inventory_count_scans_count
        FOREIGN KEY (inventory_count_id) REFERENCES inventory_counts (id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_count_scans_unit
        FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE SET NULL,
    CONSTRAINT uq_inventory_count_scans_client UNIQUE (inventory_count_id, client_scan_id),
    INDEX idx_inventory_count_scans_unit (inventory_number_id, scanned_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE inventory_count_items (
    id                       CHAR(36)     NOT NULL PRIMARY KEY,
    inventory_count_id       CHAR(36)     NOT NULL,
    category                 VARCHAR(30)  NOT NULL,
    inventory_number_id      CHAR(36)     NULL,
    code                     VARCHAR(255) NOT NULL,
    article_label            VARCHAR(500) NULL,
    last_seen_at             DATETIME     NULL,
    absence_reason           VARCHAR(20)  NULL,
    expected_warehouse_id    CHAR(36)     NULL,
    expected_warehouse_name  VARCHAR(255) NULL,
    resolution               VARCHAR(20)  NULL,
    resolved_at              DATETIME     NULL,
    resolved_by_name         VARCHAR(255) NULL,
    CONSTRAINT fk_inventory_count_items_count
        FOREIGN KEY (inventory_count_id) REFERENCES inventory_counts (id) ON DELETE CASCADE,
    CONSTRAINT fk_inventory_count_items_unit
        FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE SET NULL,
    INDEX idx_inventory_count_items_count (inventory_count_id, category)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE inventory_count_settings (
    id                       TINYINT          NOT NULL PRIMARY KEY DEFAULT 1,
    default_not_seen_months  TINYINT UNSIGNED NOT NULL DEFAULT 12,
    CONSTRAINT chk_inventory_count_settings_singleton CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT IGNORE INTO inventory_count_settings (id, default_not_seen_months) VALUES (1, 12);

UPDATE users SET permissions = CONCAT(permissions, ',inventur')
WHERE (FIND_IN_SET('artikelverwaltung', permissions) > 0 OR FIND_IN_SET('ausgabe_ruecknahme', permissions) > 0)
  AND FIND_IN_SET('inventur', permissions) = 0;
