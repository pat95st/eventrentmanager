-- Audit log (Änderungsprotokoll): one central, append-only table for changes
-- to invoices, prices, master data, users and other GoBD-relevant records.
--
--  - audit_log: one row per change or business event. entity_type/entity_id
--    name the record, entity_label is a snapshot of its display label (e.g.
--    the invoice number). changes holds the changed fields as JSON
--    {field: [old, new]} with technical field names; refs maps referenced ids
--    to their display name at the time of the change; context holds event
--    details (e.g. the e-mail recipient). Actor (user_id/user_name, plus the
--    real administrator while impersonating) and channel (web, api, mcp,
--    federation, system) are stored as snapshots, deliberately WITHOUT
--    foreign keys so entries survive the deletion of users and records.
--    correlation_id groups all rows written by one request or job.
--  - Hash chain: payload_hash = sha256 over the stored changes/refs/context,
--    hash = sha256 over prev_hash, the metadata and payload_hash (see
--    App\Domain\Audit\AuditHash). Rows are only ever appended; a purge after
--    the retention period writes an anchor row (action 'purged') first.
--    redacted_at marks rows whose payload was blacked out for data
--    protection reasons; their payload_hash is kept so the chain stays valid.
--  - audit_log_head: singleton with the hash of the newest row; locked
--    (SELECT ... FOR UPDATE) while appending so the chain stays linear.
--  - audit_log_checks: results of the chain verification (daily job and
--    manual check), the newest failed one is shown on the dashboard.
--
-- The trip changes of the driver's logbook (logbook_entry_changes, migration
-- 184) are taken over as entity_type 'logbook_entry'. They are copied
-- without hashes; the application seals them (in seq order) before it
-- appends the next row or verifies the chain.
CREATE TABLE audit_log (
    seq                    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    id                     CHAR(36)        NOT NULL,
    occurred_at            DATETIME        NOT NULL,
    entity_type            VARCHAR(50)     NOT NULL,
    entity_id              VARCHAR(64)     NULL,
    entity_label           VARCHAR(255)    NULL,
    action                 VARCHAR(40)     NOT NULL,
    changes                MEDIUMTEXT      NOT NULL,
    refs                   TEXT            NULL,
    context                TEXT            NULL,
    user_id                CHAR(36)        NULL,
    user_name              VARCHAR(150)    NULL,
    impersonator_user_id   CHAR(36)        NULL,
    impersonator_name      VARCHAR(150)    NULL,
    channel                VARCHAR(20)     NOT NULL,
    channel_detail         VARCHAR(150)    NULL,
    correlation_id         CHAR(36)        NOT NULL,
    prev_hash              CHAR(64)        NULL,
    payload_hash           CHAR(64)        NULL,
    hash                   CHAR(64)        NULL,
    redacted_at            DATETIME        NULL,
    UNIQUE KEY uq_audit_log_id (id),
    INDEX idx_audit_log_entity (entity_type, entity_id, seq),
    INDEX idx_audit_log_occurred (occurred_at),
    INDEX idx_audit_log_user (user_id, seq),
    INDEX idx_audit_log_correlation (correlation_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE audit_log_head (
    id        TINYINT         NOT NULL PRIMARY KEY DEFAULT 1,
    last_seq  BIGINT UNSIGNED NOT NULL DEFAULT 0,
    last_hash CHAR(64)        NOT NULL,
    CONSTRAINT chk_audit_log_head_singleton CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO audit_log_head (id, last_seq, last_hash) VALUES (1, 0, '0000000000000000000000000000000000000000000000000000000000000000');

CREATE TABLE audit_log_checks (
    id              CHAR(36)        NOT NULL PRIMARY KEY,
    checked_at      DATETIME        NOT NULL,
    ok              TINYINT(1)      NOT NULL,
    checked_entries INT UNSIGNED    NOT NULL DEFAULT 0,
    broken_seq      BIGINT UNSIGNED NULL,
    message         VARCHAR(1000)   NOT NULL,
    trigger_source  VARCHAR(20)     NOT NULL,
    INDEX idx_audit_log_checks_checked (checked_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO audit_log (id, occurred_at, entity_type, entity_id, entity_label, action, changes, refs, context,
                       user_id, user_name, impersonator_user_id, impersonator_name, channel, channel_detail, correlation_id)
SELECT c.id, c.created_at, 'logbook_entry', c.entry_id, NULL, c.action, c.changes, NULL, NULL,
       c.user_id, c.actor_name, NULL, NULL, 'web', 'logbook_entry_changes', c.id
FROM logbook_entry_changes c
ORDER BY c.created_at ASC, c.id ASC;

DROP TABLE logbook_entry_changes;
