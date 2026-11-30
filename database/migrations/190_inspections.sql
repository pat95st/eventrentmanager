-- Configurable inspections ("Prüfungen") for articles. Replaces the
-- hard-wired electrical inspection (electrical_inspections, the article
-- flag requires_electrical_inspection and the flag of the same name on cable
-- types) with inspection types maintained under Settings › Prüfungen:
-- values to record (number with unit and limits, yes/no, text), default
-- interval, actions on failure, regulations (e.g. DGUV V3), inspection
-- rights and inspection service providers. See App\Domain\Inspection.
--
-- Existing electrical inspections are migrated into the new tables (same ids)
-- and become inspections of the shipped type "Elektroprüfung". A second type
-- "TÜV-Prüfung Traversenlift" is shipped but not assigned to any article.

-- --- Regulations (e.g. DGUV Vorschrift 3) -------------------------------
CREATE TABLE inspection_regulations (
    id          CHAR(36)     NOT NULL PRIMARY KEY,
    code        VARCHAR(100) NOT NULL,
    title       VARCHAR(255) NULL,
    url         VARCHAR(500) NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order  INT          NOT NULL DEFAULT 0,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Inspection rights (e.g. "Elektrofachkraft"), assigned to users --------
CREATE TABLE inspection_rights (
    id          CHAR(36)     NOT NULL PRIMARY KEY,
    name        VARCHAR(150) NOT NULL,
    description TEXT         NULL,
    is_active   TINYINT(1)   NOT NULL DEFAULT 1,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- valid_until: optional end of the qualification (e.g. after a training).
CREATE TABLE user_inspection_rights (
    user_id             CHAR(36) NOT NULL,
    inspection_right_id CHAR(36) NOT NULL,
    valid_until         DATE     NULL,
    PRIMARY KEY (user_id, inspection_right_id),
    CONSTRAINT fk_user_inspection_rights_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_user_inspection_rights_right FOREIGN KEY (inspection_right_id) REFERENCES inspection_rights (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Inspection types ---------------------------------------------------
-- interval_months NULL = no fixed interval (no due date, no block on expiry).
-- on_expired: 'allow' | 'warn' (confirm at issue) | 'block'.
-- system_key marks shipped types the code refers to ('electrical' for the
-- deprecated /electrical-inspections API, protection class of power
-- distributors).
CREATE TABLE inspection_types (
    id                     CHAR(36)     NOT NULL PRIMARY KEY,
    system_key             VARCHAR(50)  NULL,
    name                   VARCHAR(150) NOT NULL,
    description            TEXT         NULL,
    interval_months        SMALLINT     NULL,
    due_soon_days          SMALLINT     NOT NULL DEFAULT 28,
    on_fail_block          TINYINT(1)   NOT NULL DEFAULT 1,
    on_fail_create_rma     TINYINT(1)   NOT NULL DEFAULT 0,
    on_fail_rma_kind       VARCHAR(20)  NULL,
    on_fail_notify         TINYINT(1)   NOT NULL DEFAULT 0,
    notify_rights_holders  TINYINT(1)   NOT NULL DEFAULT 0,
    notify_admins          TINYINT(1)   NOT NULL DEFAULT 1,
    notify_emails          TEXT         NULL,
    on_expired             VARCHAR(10)  NOT NULL DEFAULT 'warn',
    is_active              TINYINT(1)   NOT NULL DEFAULT 1,
    sort_order             INT          NOT NULL DEFAULT 0,
    created_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_inspection_types_system_key (system_key)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE inspection_type_regulations (
    inspection_type_id CHAR(36) NOT NULL,
    regulation_id      CHAR(36) NOT NULL,
    PRIMARY KEY (inspection_type_id, regulation_id),
    CONSTRAINT fk_inspection_type_regulations_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id) ON DELETE CASCADE,
    CONSTRAINT fk_inspection_type_regulations_regulation FOREIGN KEY (regulation_id) REFERENCES inspection_regulations (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- A user may record a type if they hold at least one of its rights (types
-- without rights: permission "Prüfungen" or "Artikelverwaltung" suffices).
CREATE TABLE inspection_type_rights (
    inspection_type_id  CHAR(36) NOT NULL,
    inspection_right_id CHAR(36) NOT NULL,
    PRIMARY KEY (inspection_type_id, inspection_right_id),
    CONSTRAINT fk_inspection_type_rights_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id) ON DELETE CASCADE,
    CONSTRAINT fk_inspection_type_rights_right FOREIGN KEY (inspection_right_id) REFERENCES inspection_rights (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Values to record. field_type: 'number' | 'boolean' | 'text'.
-- protection_classes: comma separated (I,II,III), NULL = asked for every class.
-- class_limits: optional JSON with limits per protection class, e.g.
-- {"I":{"min":"1"},"II":{"min":"2"}}; overrides min_value/max_value.
-- legacy_key: column name in the former electrical_inspections table.
CREATE TABLE inspection_fields (
    id                 CHAR(36)       NOT NULL PRIMARY KEY,
    inspection_type_id CHAR(36)       NOT NULL,
    label              VARCHAR(255)   NOT NULL,
    field_type         VARCHAR(10)    NOT NULL,
    unit               VARCHAR(20)    NULL,
    min_value          DECIMAL(14, 4) NULL,
    max_value          DECIMAL(14, 4) NULL,
    expected_bool      TINYINT(1)     NULL,
    protection_classes VARCHAR(20)    NULL,
    class_limits       TEXT           NULL,
    is_required        TINYINT(1)     NOT NULL DEFAULT 0,
    sort_order         INT            NOT NULL DEFAULT 0,
    is_active          TINYINT(1)     NOT NULL DEFAULT 1,
    legacy_key         VARCHAR(50)    NULL,
    created_at         DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_inspection_fields_type (inspection_type_id, sort_order),
    CONSTRAINT fk_inspection_fields_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Inspection service providers ---------------------------------------
CREATE TABLE inspection_providers (
    id             CHAR(36)     NOT NULL PRIMARY KEY,
    name           VARCHAR(255) NOT NULL,
    contact_person VARCHAR(255) NULL,
    street         VARCHAR(255) NULL,
    postal_code    VARCHAR(20)  NULL,
    city           VARCHAR(100) NULL,
    phone          VARCHAR(50)  NULL,
    email          VARCHAR(255) NULL,
    notes          TEXT         NULL,
    is_active      TINYINT(1)   NOT NULL DEFAULT 1,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE inspection_provider_types (
    provider_id        CHAR(36) NOT NULL,
    inspection_type_id CHAR(36) NOT NULL,
    PRIMARY KEY (provider_id, inspection_type_id),
    CONSTRAINT fk_inspection_provider_types_provider FOREIGN KEY (provider_id) REFERENCES inspection_providers (id) ON DELETE CASCADE,
    CONSTRAINT fk_inspection_provider_types_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Assignment to articles and cable types -----------------------------
-- interval_months: optional article-specific interval (overrides the type).
CREATE TABLE article_inspection_types (
    article_id         CHAR(36) NOT NULL,
    inspection_type_id CHAR(36) NOT NULL,
    interval_months    SMALLINT NULL,
    PRIMARY KEY (article_id, inspection_type_id),
    KEY idx_article_inspection_types_type (inspection_type_id),
    CONSTRAINT fk_article_inspection_types_article FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE,
    CONSTRAINT fk_article_inspection_types_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE cable_type_inspection_types (
    cable_type_id      CHAR(36) NOT NULL,
    inspection_type_id CHAR(36) NOT NULL,
    PRIMARY KEY (cable_type_id, inspection_type_id),
    CONSTRAINT fk_cable_type_inspection_types_cable FOREIGN KEY (cable_type_id) REFERENCES cable_types (id) ON DELETE CASCADE,
    CONSTRAINT fk_cable_type_inspection_types_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Recorded inspections -----------------------------------------------
-- override_reason: why the inspection counts as passed although a limit was
-- violated. Exactly one of inspector_user_id / provider_id is usually set,
-- inspector_name is the name of the inspecting person.
CREATE TABLE inspections (
    id                  CHAR(36)     NOT NULL PRIMARY KEY,
    inventory_number_id CHAR(36)     NOT NULL,
    inspection_type_id  CHAR(36)     NOT NULL,
    inspected_at        DATE         NOT NULL,
    interval_months     SMALLINT     NULL,
    passed              TINYINT(1)   NOT NULL DEFAULT 1,
    override_reason     TEXT         NULL,
    inspector_user_id   CHAR(36)     NULL,
    inspector_name      VARCHAR(255) NULL,
    provider_id         CHAR(36)     NULL,
    notes               TEXT         NULL,
    created_by_user_id  CHAR(36)     NULL,
    created_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_inspections_unit (inventory_number_id, inspection_type_id, inspected_at),
    KEY idx_inspections_inspected (inspected_at),
    CONSTRAINT fk_inspections_inventory_number FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE CASCADE,
    CONSTRAINT fk_inspections_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id),
    CONSTRAINT fk_inspections_provider FOREIGN KEY (provider_id) REFERENCES inspection_providers (id) ON DELETE SET NULL,
    CONSTRAINT fk_inspections_inspector FOREIGN KEY (inspector_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Recorded values with a snapshot of label, unit and the limits that applied
-- (already resolved for the protection class of the article), so old
-- protocols stay correct after the configuration changes.
CREATE TABLE inspection_values (
    id            CHAR(36)       NOT NULL PRIMARY KEY,
    inspection_id CHAR(36)       NOT NULL,
    field_id      CHAR(36)       NULL,
    label         VARCHAR(255)   NOT NULL,
    field_type    VARCHAR(10)    NOT NULL,
    unit          VARCHAR(20)    NULL,
    min_value     DECIMAL(14, 4) NULL,
    max_value     DECIMAL(14, 4) NULL,
    expected_bool TINYINT(1)     NULL,
    value         VARCHAR(1000)  NULL,
    sort_order    INT            NOT NULL DEFAULT 0,
    KEY idx_inspection_values_inspection (inspection_id, sort_order),
    CONSTRAINT fk_inspection_values_inspection FOREIGN KEY (inspection_id) REFERENCES inspections (id) ON DELETE CASCADE,
    CONSTRAINT fk_inspection_values_field FOREIGN KEY (field_id) REFERENCES inspection_fields (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Files under storage/uploads/inspections/<inspection id>/ (reports, photos).
CREATE TABLE inspection_attachments (
    id                CHAR(36)     NOT NULL PRIMARY KEY,
    inspection_id     CHAR(36)     NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename   VARCHAR(255) NOT NULL,
    mime_type         VARCHAR(100) NOT NULL,
    size_bytes        INT          NOT NULL,
    uploaded_at       DATETIME     NOT NULL,
    KEY idx_inspection_attachments_inspection (inspection_id),
    CONSTRAINT fk_inspection_attachments_inspection FOREIGN KEY (inspection_id) REFERENCES inspections (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Releases of blocked units by an administrator ----------------------
-- scope: 'rental' (only for rental_id), 'until_date' (up to valid_until) or
-- 'until_next_inspection' (until the next inspection of this type is recorded).
CREATE TABLE inspection_releases (
    id                  CHAR(36)    NOT NULL PRIMARY KEY,
    inventory_number_id CHAR(36)    NOT NULL,
    inspection_type_id  CHAR(36)    NOT NULL,
    scope               VARCHAR(30) NOT NULL,
    rental_id           CHAR(36)    NULL,
    valid_until         DATE        NULL,
    reason              TEXT        NOT NULL,
    released_by_user_id CHAR(36)    NULL,
    released_at         DATETIME    NOT NULL,
    KEY idx_inspection_releases_unit (inventory_number_id, inspection_type_id),
    CONSTRAINT fk_inspection_releases_inventory_number FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE CASCADE,
    CONSTRAINT fk_inspection_releases_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id) ON DELETE CASCADE,
    CONSTRAINT fk_inspection_releases_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE CASCADE,
    CONSTRAINT fk_inspection_releases_user FOREIGN KEY (released_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Confirmed warnings at issue (inspection expired, missing or expiring
-- during the rental), one row per rental, unit and type.
CREATE TABLE rental_inspection_confirmations (
    id                   CHAR(36)    NOT NULL PRIMARY KEY,
    rental_id            CHAR(36)    NOT NULL,
    inventory_number_id  CHAR(36)    NOT NULL,
    inspection_type_id   CHAR(36)    NOT NULL,
    issue                VARCHAR(20) NOT NULL,
    confirmed_by_user_id CHAR(36)    NULL,
    confirmed_at         DATETIME    NOT NULL,
    UNIQUE KEY uq_rental_inspection_confirmations (rental_id, inventory_number_id, inspection_type_id),
    CONSTRAINT fk_rental_inspection_confirmations_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE CASCADE,
    CONSTRAINT fk_rental_inspection_confirmations_inventory FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE CASCADE,
    CONSTRAINT fk_rental_inspection_confirmations_type FOREIGN KEY (inspection_type_id) REFERENCES inspection_types (id) ON DELETE CASCADE,
    CONSTRAINT fk_rental_inspection_confirmations_user FOREIGN KEY (confirmed_by_user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- --- Weekly digest of due inspections (singleton) -----------------------
-- digest_weekday: 1 = Monday … 7 = Sunday. digest_user_ids: comma separated.
CREATE TABLE inspection_settings (
    id                  TINYINT    NOT NULL PRIMARY KEY,
    digest_enabled      TINYINT(1) NOT NULL DEFAULT 0,
    digest_weekday      TINYINT    NOT NULL DEFAULT 1,
    digest_user_ids     TEXT       NULL,
    digest_emails       TEXT       NULL,
    digest_last_sent_on DATE       NULL,
    CONSTRAINT chk_inspection_settings_singleton CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO inspection_settings (id) VALUES (1);

-- --- Shipped configuration ----------------------------------------------
INSERT INTO inspection_regulations (id, code, title, url, sort_order) VALUES
    ('a1e1c7a0-0000-4000-8000-000000000201', 'DGUV Vorschrift 3', 'Elektrische Anlagen und Betriebsmittel', NULL, 10),
    ('a1e1c7a0-0000-4000-8000-000000000202', 'DIN EN 50678 (VDE 0701)', 'Überprüfung elektrischer Geräte nach der Reparatur', NULL, 20),
    ('a1e1c7a0-0000-4000-8000-000000000203', 'DIN EN 50699 (VDE 0702)', 'Wiederholungsprüfung elektrischer Geräte', NULL, 30),
    ('a1e1c7a0-0000-4000-8000-000000000204', 'DGUV Vorschrift 54', 'Winden, Hub- und Zuggeräte', NULL, 40),
    ('a1e1c7a0-0000-4000-8000-000000000205', 'DGUV Vorschrift 17/18', 'Veranstaltungs- und Produktionsstätten für szenische Darstellung', NULL, 50),
    ('a1e1c7a0-0000-4000-8000-000000000206', 'DIN 56950-1', 'Veranstaltungstechnik – Maschinentechnische Einrichtungen – Sicherheitstechnische Anforderungen und Prüfung', NULL, 60);

INSERT INTO inspection_rights (id, name, description) VALUES
    ('a1e1c7a0-0000-4000-8000-000000000101', 'Elektrofachkraft', 'Elektrofachkraft bzw. elektrotechnisch unterwiesene Person (EuP) für die Prüfung ortsveränderlicher Geräte'),
    ('a1e1c7a0-0000-4000-8000-000000000102', 'Sachkundiger Hebezeuge', 'Zur Prüfung von Hebezeugen und Traversenliften befähigte Person (Sachkundiger/Sachverständiger)');

INSERT INTO inspection_types
    (id, system_key, name, description, interval_months, due_soon_days, on_fail_block, on_fail_create_rma, on_fail_rma_kind, on_fail_notify, notify_rights_holders, notify_admins, on_expired, sort_order)
VALUES
    ('a1e1c7a0-0000-4000-8000-000000000001', 'electrical', 'Elektroprüfung', 'Prüfung ortsveränderlicher elektrischer Betriebsmittel', 12, 28, 1, 0, NULL, 1, 1, 1, 'warn', 10),
    ('a1e1c7a0-0000-4000-8000-000000000002', 'truss_lift', 'TÜV-Prüfung Traversenlift', 'Wiederkehrende Prüfung von Traversenliften durch einen Sachkundigen', 12, 28, 1, 1, 'extern', 1, 1, 1, 'block', 20);

INSERT INTO inspection_type_regulations (inspection_type_id, regulation_id) VALUES
    ('a1e1c7a0-0000-4000-8000-000000000001', 'a1e1c7a0-0000-4000-8000-000000000201'),
    ('a1e1c7a0-0000-4000-8000-000000000001', 'a1e1c7a0-0000-4000-8000-000000000202'),
    ('a1e1c7a0-0000-4000-8000-000000000001', 'a1e1c7a0-0000-4000-8000-000000000203'),
    ('a1e1c7a0-0000-4000-8000-000000000002', 'a1e1c7a0-0000-4000-8000-000000000204'),
    ('a1e1c7a0-0000-4000-8000-000000000002', 'a1e1c7a0-0000-4000-8000-000000000205'),
    ('a1e1c7a0-0000-4000-8000-000000000002', 'a1e1c7a0-0000-4000-8000-000000000206');

INSERT INTO inspection_type_rights (inspection_type_id, inspection_right_id) VALUES
    ('a1e1c7a0-0000-4000-8000-000000000001', 'a1e1c7a0-0000-4000-8000-000000000101'),
    ('a1e1c7a0-0000-4000-8000-000000000002', 'a1e1c7a0-0000-4000-8000-000000000102');

INSERT INTO inspection_fields
    (id, inspection_type_id, label, field_type, unit, min_value, max_value, expected_bool, protection_classes, class_limits, is_required, sort_order, legacy_key)
VALUES
    ('a1e1c7a0-0000-4000-8000-000000000301', 'a1e1c7a0-0000-4000-8000-000000000001', 'Sichtprüfung i. O.', 'boolean', NULL, NULL, NULL, 1, NULL, NULL, 1, 10, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000302', 'a1e1c7a0-0000-4000-8000-000000000001', 'Schutzleiterwiderstand', 'number', 'Ω', NULL, 1.0, NULL, 'I', NULL, 0, 20, 'protective_conductor_resistance_ohm'),
    ('a1e1c7a0-0000-4000-8000-000000000303', 'a1e1c7a0-0000-4000-8000-000000000001', 'Isolationswiderstand', 'number', 'MΩ', NULL, NULL, NULL, NULL, '{"I":{"min":"1"},"II":{"min":"2"},"III":{"min":"0.25"}}', 0, 30, 'insulation_resistance_mohm'),
    ('a1e1c7a0-0000-4000-8000-000000000304', 'a1e1c7a0-0000-4000-8000-000000000001', 'Schutzleiterstrom/Ableitstrom', 'number', 'mA', NULL, 3.5, NULL, 'I', NULL, 0, 40, 'protective_conductor_current_ma'),
    ('a1e1c7a0-0000-4000-8000-000000000305', 'a1e1c7a0-0000-4000-8000-000000000001', 'Berührungsstrom', 'number', 'mA', NULL, 0.5, NULL, NULL, NULL, 0, 50, 'touch_current_ma'),
    ('a1e1c7a0-0000-4000-8000-000000000306', 'a1e1c7a0-0000-4000-8000-000000000001', 'Funktionsprüfung i. O.', 'boolean', NULL, NULL, NULL, 1, NULL, NULL, 1, 60, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000311', 'a1e1c7a0-0000-4000-8000-000000000002', 'Prüfbericht-/Plakettennummer', 'text', NULL, NULL, NULL, NULL, NULL, NULL, 1, 10, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000312', 'a1e1c7a0-0000-4000-8000-000000000002', 'Struktur/Schweißnähte i. O.', 'boolean', NULL, NULL, NULL, 1, NULL, NULL, 1, 20, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000313', 'a1e1c7a0-0000-4000-8000-000000000002', 'Drahtseil i. O.', 'boolean', NULL, NULL, NULL, 1, NULL, NULL, 1, 30, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000314', 'a1e1c7a0-0000-4000-8000-000000000002', 'Winde und Bremse i. O.', 'boolean', NULL, NULL, NULL, 1, NULL, NULL, 1, 40, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000315', 'a1e1c7a0-0000-4000-8000-000000000002', 'Sicherungsbolzen und Fallsicherung i. O.', 'boolean', NULL, NULL, NULL, 1, NULL, NULL, 1, 50, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000316', 'a1e1c7a0-0000-4000-8000-000000000002', 'Typenschild/Tragfähigkeit lesbar', 'boolean', NULL, NULL, NULL, 1, NULL, NULL, 1, 60, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000317', 'a1e1c7a0-0000-4000-8000-000000000002', 'Funktionsprüfung i. O.', 'boolean', NULL, NULL, NULL, 1, NULL, NULL, 1, 70, NULL),
    ('a1e1c7a0-0000-4000-8000-000000000318', 'a1e1c7a0-0000-4000-8000-000000000002', 'Prüflast', 'number', 'kg', NULL, NULL, NULL, NULL, NULL, 0, 80, NULL);

-- --- Migrate the former electrical inspections ---------------------------
INSERT INTO inspections (id, inventory_number_id, inspection_type_id, inspected_at, interval_months, passed, inspector_name, notes, created_at, updated_at)
SELECT id, inventory_number_id, 'a1e1c7a0-0000-4000-8000-000000000001', inspected_at, validity_years * 12, passed, inspector, notes, created_at, updated_at
FROM electrical_inspections;

INSERT INTO inspection_values (id, inspection_id, field_id, label, field_type, unit, min_value, max_value, value, sort_order)
SELECT UUID(), id, 'a1e1c7a0-0000-4000-8000-000000000302', 'Schutzleiterwiderstand', 'number', 'Ω', NULL, 1.0, CAST(protective_conductor_resistance_ohm AS CHAR), 20
FROM electrical_inspections WHERE protective_conductor_resistance_ohm IS NOT NULL;

INSERT INTO inspection_values (id, inspection_id, field_id, label, field_type, unit, min_value, max_value, value, sort_order)
SELECT UUID(), ei.id, 'a1e1c7a0-0000-4000-8000-000000000303', 'Isolationswiderstand', 'number', 'MΩ',
       CASE a.protection_class WHEN 'I' THEN 1 WHEN 'II' THEN 2 WHEN 'III' THEN 0.25 ELSE NULL END,
       NULL, CAST(ei.insulation_resistance_mohm AS CHAR), 30
FROM electrical_inspections ei
JOIN inventory_numbers n ON n.id = ei.inventory_number_id
JOIN articles a ON a.id = n.article_id
WHERE ei.insulation_resistance_mohm IS NOT NULL;

INSERT INTO inspection_values (id, inspection_id, field_id, label, field_type, unit, min_value, max_value, value, sort_order)
SELECT UUID(), id, 'a1e1c7a0-0000-4000-8000-000000000304', 'Schutzleiterstrom/Ableitstrom', 'number', 'mA', NULL, 3.5, CAST(protective_conductor_current_ma AS CHAR), 40
FROM electrical_inspections WHERE protective_conductor_current_ma IS NOT NULL;

INSERT INTO inspection_values (id, inspection_id, field_id, label, field_type, unit, min_value, max_value, value, sort_order)
SELECT UUID(), id, 'a1e1c7a0-0000-4000-8000-000000000305', 'Berührungsstrom', 'number', 'mA', NULL, 0.5, CAST(touch_current_ma AS CHAR), 50
FROM electrical_inspections WHERE touch_current_ma IS NOT NULL;

-- Articles and cable types that required an electrical inspection.
INSERT INTO article_inspection_types (article_id, inspection_type_id)
SELECT id, 'a1e1c7a0-0000-4000-8000-000000000001' FROM articles WHERE requires_electrical_inspection = 1;

INSERT INTO cable_type_inspection_types (cable_type_id, inspection_type_id)
SELECT id, 'a1e1c7a0-0000-4000-8000-000000000001' FROM cable_types
WHERE requires_electrical_inspection = 1 AND is_analog_multicore = 0;

-- Everyone who could record electrical inspections so far keeps that ability:
-- holders of the former permission "Elektroprüfung" and "Artikelverwaltung"
-- get the inspection right "Elektrofachkraft".
INSERT INTO user_inspection_rights (user_id, inspection_right_id)
SELECT id, 'a1e1c7a0-0000-4000-8000-000000000101' FROM users
WHERE FIND_IN_SET('elektropruefung', permissions) > 0 OR FIND_IN_SET('artikelverwaltung', permissions) > 0;

-- The permission "Elektroprüfung" becomes the general permission "Prüfungen".
UPDATE users SET permissions = REPLACE(permissions, 'elektropruefung', 'pruefungen')
WHERE FIND_IN_SET('elektropruefung', permissions) > 0;

UPDATE external_login_settings SET default_permissions = REPLACE(default_permissions, 'elektropruefung', 'pruefungen')
WHERE FIND_IN_SET('elektropruefung', default_permissions) > 0;

DROP TABLE electrical_inspections;

ALTER TABLE articles DROP COLUMN requires_electrical_inspection;

ALTER TABLE cable_types DROP COLUMN requires_electrical_inspection;
