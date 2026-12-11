-- Routine maintenance ("Routine-Wartungen") by operating hours, number of
-- rentals or a fixed time interval, complementing the time based inspections
-- (migration 190). See App\Domain\RoutineMaintenance.
--
-- * Templates (Settings › Routine-Wartungen) define thresholds (hours,
--   rentals, months; the first one reached makes the maintenance due), the
--   kind of the RMA that is created automatically, whether the hour counter
--   is reset to 0 when the maintenance is completed, the early warning in
--   percent, the behaviour at issue and an optional work instruction.
-- * Articles have named hour counters (e.g. "Lampe", "Gerät") and templates
--   assigned to them, with optional article specific thresholds. An hours
--   based rule watches exactly one counter of the article.
-- * Units may be marked as "no hour meter" with a fallback trigger
--   (rentals and/or months) that replaces the hours threshold.
-- * Counter readings are recorded at return, manually or when a maintenance
--   RMA is completed; rentals are counted from rental_issued_items.
-- * A maintenance cycle starts when the rule is assigned (or a last
--   maintenance is entered by hand) and restarts when the generated RMA is
--   completed. While that RMA is open no second one is created.

-- --- Templates ----------------------------------------------------------
-- on_due: 'allow' | 'warn' (confirm at issue) | 'block'.
-- rma_kind: kind of the generated RMA ('extern' | 'eigenreparatur').
CREATE TABLE routine_maintenance_templates (
    id               CHAR(36)       NOT NULL PRIMARY KEY,
    name             VARCHAR(150)   NOT NULL,
    instructions     TEXT           NULL,
    interval_hours   DECIMAL(10, 1) NULL,
    interval_rentals INT            NULL,
    interval_months  SMALLINT       NULL,
    rma_kind         VARCHAR(20)    NOT NULL DEFAULT 'eigenreparatur',
    reset_counter    TINYINT(1)     NOT NULL DEFAULT 0,
    warn_percent     TINYINT        NOT NULL DEFAULT 90,
    on_due           VARCHAR(10)    NOT NULL DEFAULT 'warn',
    is_active        TINYINT(1)     NOT NULL DEFAULT 1,
    sort_order       INT            NOT NULL DEFAULT 0,
    created_at       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Named hour counters of an article ------------------------------------
CREATE TABLE article_hour_counters (
    id                 CHAR(36)     NOT NULL PRIMARY KEY,
    article_id         CHAR(36)     NOT NULL,
    name               VARCHAR(100) NOT NULL,
    required_on_return TINYINT(1)   NOT NULL DEFAULT 0,
    sort_order         INT          NOT NULL DEFAULT 0,
    created_at         DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_article_hour_counters_article (article_id, sort_order),
    CONSTRAINT fk_article_hour_counters_article FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Templates assigned to articles ---------------------------------------
-- interval_*: article specific thresholds, NULL = template default.
-- counter_id: watched hour counter (required for hours based rules).
CREATE TABLE article_routine_maintenances (
    id               CHAR(36)       NOT NULL PRIMARY KEY,
    article_id       CHAR(36)       NOT NULL,
    template_id      CHAR(36)       NOT NULL,
    counter_id       CHAR(36)       NULL,
    interval_hours   DECIMAL(10, 1) NULL,
    interval_rentals INT            NULL,
    interval_months  SMALLINT       NULL,
    created_at       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_article_routine_maintenances (article_id, template_id),
    KEY idx_article_routine_maintenances_template (template_id),
    CONSTRAINT fk_article_routine_maintenances_article FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE,
    CONSTRAINT fk_article_routine_maintenances_template FOREIGN KEY (template_id) REFERENCES routine_maintenance_templates (id) ON DELETE CASCADE,
    CONSTRAINT fk_article_routine_maintenances_counter FOREIGN KEY (counter_id) REFERENCES article_hour_counters (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Unit specific settings -------------------------------------------------
-- no_hour_meter: the unit has no readable hour counter; hours based rules
-- use fallback_rentals / fallback_months instead (at least one is set).
CREATE TABLE inventory_number_maintenance_settings (
    inventory_number_id CHAR(36)   NOT NULL PRIMARY KEY,
    no_hour_meter       TINYINT(1) NOT NULL DEFAULT 0,
    fallback_rentals    INT        NULL,
    fallback_months     SMALLINT   NULL,
    updated_at          DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_inventory_number_maintenance_settings_unit FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Counter readings (history) -------------------------------------------
-- source: 'return' | 'manual' | 'rma'. is_reset: the counter was reset or
-- replaced, the reading starts a new segment (lower values are allowed).
CREATE TABLE hour_counter_readings (
    id                  CHAR(36)       NOT NULL PRIMARY KEY,
    inventory_number_id CHAR(36)       NOT NULL,
    counter_id          CHAR(36)       NOT NULL,
    reading             DECIMAL(10, 1) NOT NULL,
    is_reset            TINYINT(1)     NOT NULL DEFAULT 0,
    source              VARCHAR(10)    NOT NULL,
    rental_id           CHAR(36)       NULL,
    issued_item_id      CHAR(36)       NULL,
    rma_id              CHAR(36)       NULL,
    user_id             CHAR(36)       NULL,
    user_name           VARCHAR(255)   NULL,
    note                VARCHAR(500)   NULL,
    recorded_at         DATETIME       NOT NULL,
    KEY idx_hour_counter_readings_unit (inventory_number_id, counter_id, recorded_at),
    KEY idx_hour_counter_readings_issued_item (issued_item_id),
    CONSTRAINT fk_hour_counter_readings_unit FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE CASCADE,
    CONSTRAINT fk_hour_counter_readings_counter FOREIGN KEY (counter_id) REFERENCES article_hour_counters (id) ON DELETE CASCADE,
    CONSTRAINT fk_hour_counter_readings_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE SET NULL,
    CONSTRAINT fk_hour_counter_readings_issued_item FOREIGN KEY (issued_item_id) REFERENCES rental_issued_items (id) ON DELETE SET NULL,
    CONSTRAINT fk_hour_counter_readings_rma FOREIGN KEY (rma_id) REFERENCES rmas (id) ON DELETE SET NULL,
    CONSTRAINT fk_hour_counter_readings_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Current maintenance cycle per unit and template ----------------------
-- Missing row = the cycle started when the rule was assigned (or the unit
-- was created, whichever is later). baseline_reading: counter reading at the
-- start of the cycle (NULL = derived from the readings).
-- source: 'manual' (last maintenance entered by hand) | 'rma' (completed).
CREATE TABLE routine_maintenance_cycles (
    inventory_number_id CHAR(36)       NOT NULL,
    template_id         CHAR(36)       NOT NULL,
    started_at          DATETIME       NOT NULL,
    baseline_reading    DECIMAL(10, 1) NULL,
    source              VARCHAR(10)    NOT NULL,
    updated_at          DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (inventory_number_id, template_id),
    CONSTRAINT fk_routine_maintenance_cycles_unit FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE CASCADE,
    CONSTRAINT fk_routine_maintenance_cycles_template FOREIGN KEY (template_id) REFERENCES routine_maintenance_templates (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- RMAs created by a routine maintenance rule ---------------------------
CREATE TABLE routine_maintenance_rmas (
    rma_id              CHAR(36)     NOT NULL PRIMARY KEY,
    inventory_number_id CHAR(36)     NOT NULL,
    template_id         CHAR(36)     NOT NULL,
    trigger_summary     VARCHAR(255) NOT NULL,
    completed_at        DATETIME     NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_routine_maintenance_rmas_unit (inventory_number_id, template_id),
    CONSTRAINT fk_routine_maintenance_rmas_rma FOREIGN KEY (rma_id) REFERENCES rmas (id) ON DELETE CASCADE,
    CONSTRAINT fk_routine_maintenance_rmas_unit FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE CASCADE,
    CONSTRAINT fk_routine_maintenance_rmas_template FOREIGN KEY (template_id) REFERENCES routine_maintenance_templates (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Confirmed warnings at issue (one row per rental, unit and template) --
CREATE TABLE rental_routine_maintenance_confirmations (
    id                   CHAR(36) NOT NULL PRIMARY KEY,
    rental_id            CHAR(36) NOT NULL,
    inventory_number_id  CHAR(36) NOT NULL,
    template_id          CHAR(36) NOT NULL,
    confirmed_by_user_id CHAR(36) NULL,
    confirmed_at         DATETIME NOT NULL,
    UNIQUE KEY uq_rental_routine_maintenance_confirmations (rental_id, inventory_number_id, template_id),
    CONSTRAINT fk_rental_routine_maintenance_confirmations_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE CASCADE,
    CONSTRAINT fk_rental_routine_maintenance_confirmations_unit FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE CASCADE,
    CONSTRAINT fk_rental_routine_maintenance_confirmations_template FOREIGN KEY (template_id) REFERENCES routine_maintenance_templates (id) ON DELETE CASCADE,
    CONSTRAINT fk_rental_routine_maintenance_confirmations_user FOREIGN KEY (confirmed_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Settings (single row): daily digest ----------------------------------
CREATE TABLE routine_maintenance_settings (
    id                  TINYINT      NOT NULL PRIMARY KEY,
    digest_enabled      TINYINT(1)   NOT NULL DEFAULT 0,
    digest_user_ids     TEXT         NULL,
    digest_emails       TEXT         NULL,
    digest_last_sent_on DATE         NULL,
    last_check_at       DATETIME     NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO routine_maintenance_settings (id, digest_enabled) VALUES (1, 0);
