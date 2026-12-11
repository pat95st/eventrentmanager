-- Online offer acceptance: customers open an offer through a link with a
-- token, accept the rental terms and accept the offer with one click (or
-- decline it / ask for changes). Accepting creates a confirmed order
-- confirmation and the event (rental).
--
-- * rental_terms_versions: every change of the rental terms text
--   (legal_settings.rental_terms_markdown) is kept as an immutable version.
--   Online acceptances and the signature at issue reference the version the
--   customer agreed to. The current text becomes version 1.
-- * rentals.terms_version_id: terms version signed at issue.
-- * offers.online_acceptance_enabled: online acceptance can be switched off
--   per offer (default from offer_acceptance_settings).
-- * offer_acceptance_tokens: one token per offer, stored in plain text like
--   rental_customer_checklist_tokens so the link can be shown again.
-- * offer_customer_responses: accept/decline/change request as evidence,
--   incl. name, terms version, IP address and a snapshot of the offer.
-- * offer_acceptance_settings: default for new offers, the internal
--   notification address and whether offer PDFs carry an acceptance QR code.
-- * order_confirmation_labor_items / order_confirmation_sale_items: an order
--   confirmation now carries all item types of the offer, so it confirms the
--   same total the customer accepted.

CREATE TABLE rental_terms_versions (
    id             CHAR(36)     NOT NULL PRIMARY KEY,
    version_number INT UNSIGNED NOT NULL,
    terms_markdown MEDIUMTEXT   NOT NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_rental_terms_versions_number UNIQUE (version_number)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO rental_terms_versions (id, version_number, terms_markdown, created_at)
SELECT UUID(), 1, rental_terms_markdown, NOW()
FROM legal_settings
WHERE id = 1 AND rental_terms_markdown IS NOT NULL AND TRIM(rental_terms_markdown) <> '';

ALTER TABLE rentals
    ADD COLUMN terms_version_id CHAR(36) NULL AFTER terms_signature_file,
    ADD CONSTRAINT fk_rentals_terms_version
        FOREIGN KEY (terms_version_id) REFERENCES rental_terms_versions (id) ON DELETE RESTRICT;

ALTER TABLE offers
    ADD COLUMN online_acceptance_enabled TINYINT(1) NOT NULL DEFAULT 1;

CREATE TABLE offer_acceptance_tokens (
    id         CHAR(36)    NOT NULL PRIMARY KEY,
    offer_id   CHAR(36)    NOT NULL,
    token      VARCHAR(64) NOT NULL,
    created_at DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_offer_acceptance_tokens_offer UNIQUE (offer_id),
    CONSTRAINT uq_offer_acceptance_tokens_token UNIQUE (token),
    CONSTRAINT fk_offer_acceptance_tokens_offer
        FOREIGN KEY (offer_id) REFERENCES offers (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE offer_customer_responses (
    id                    CHAR(36)     NOT NULL PRIMARY KEY,
    offer_id              CHAR(36)     NOT NULL,
    kind                  VARCHAR(20)  NOT NULL,
    signer_name           VARCHAR(255) NULL,
    message               TEXT         NULL,
    terms_version_id      CHAR(36)     NULL,
    offer_snapshot        MEDIUMTEXT   NULL,
    order_confirmation_id CHAR(36)     NULL,
    rental_id             CHAR(36)     NULL,
    ip_address            VARCHAR(45)  NULL,
    user_agent            VARCHAR(500) NULL,
    created_at            DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_offer_customer_responses_kind CHECK (kind IN ('accepted', 'declined', 'change_requested')),
    CONSTRAINT fk_offer_customer_responses_offer
        FOREIGN KEY (offer_id) REFERENCES offers (id) ON DELETE CASCADE,
    CONSTRAINT fk_offer_customer_responses_terms_version
        FOREIGN KEY (terms_version_id) REFERENCES rental_terms_versions (id) ON DELETE RESTRICT,
    CONSTRAINT fk_offer_customer_responses_order_confirmation
        FOREIGN KEY (order_confirmation_id) REFERENCES order_confirmations (id) ON DELETE SET NULL,
    CONSTRAINT fk_offer_customer_responses_rental
        FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE SET NULL,
    INDEX idx_offer_customer_responses_offer (offer_id, created_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE offer_acceptance_settings (
    id                                TINYINT      NOT NULL PRIMARY KEY DEFAULT 1,
    default_online_acceptance_enabled TINYINT(1)   NOT NULL DEFAULT 1,
    notification_email                VARCHAR(255) NULL,
    pdf_qr_code_enabled               TINYINT(1)   NOT NULL DEFAULT 1,
    updated_at                        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_offer_acceptance_settings_singleton CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT INTO offer_acceptance_settings (id, default_online_acceptance_enabled, notification_email) VALUES (1, 1, NULL);

CREATE TABLE order_confirmation_labor_items (
    id                    CHAR(36)       NOT NULL PRIMARY KEY,
    order_confirmation_id CHAR(36)       NOT NULL,
    labor_time_article_id CHAR(36)       NOT NULL,
    user_id               CHAR(36)       NULL,
    hours                 DECIMAL(6, 2)  NOT NULL,
    unit_rate_per_hour    DECIMAL(10, 2) NOT NULL,
    billing_unit          ENUM('hour', 'day') NOT NULL DEFAULT 'hour',
    sort_order            INT UNSIGNED   NOT NULL DEFAULT 0,
    CONSTRAINT fk_order_confirmation_labor_items_oc
        FOREIGN KEY (order_confirmation_id) REFERENCES order_confirmations (id) ON DELETE CASCADE,
    CONSTRAINT fk_order_confirmation_labor_items_labor_time_article
        FOREIGN KEY (labor_time_article_id) REFERENCES labor_time_articles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_confirmation_labor_items_user
        FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL,
    INDEX idx_order_confirmation_labor_items_oc (order_confirmation_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE order_confirmation_sale_items (
    id                    CHAR(36)       NOT NULL PRIMARY KEY,
    order_confirmation_id CHAR(36)       NOT NULL,
    article_id            CHAR(36)       NOT NULL,
    inventory_number_id   CHAR(36)       NULL,
    quantity              INT UNSIGNED   NOT NULL DEFAULT 1,
    unit_price            DECIMAL(10, 2) NOT NULL,
    line_note             VARCHAR(255)   NULL,
    sort_order            INT UNSIGNED   NOT NULL DEFAULT 0,
    CONSTRAINT fk_order_confirmation_sale_items_oc
        FOREIGN KEY (order_confirmation_id) REFERENCES order_confirmations (id) ON DELETE CASCADE,
    CONSTRAINT fk_order_confirmation_sale_items_article
        FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE RESTRICT,
    CONSTRAINT fk_order_confirmation_sale_items_inventory_number
        FOREIGN KEY (inventory_number_id) REFERENCES inventory_numbers (id) ON DELETE RESTRICT,
    INDEX idx_order_confirmation_sale_items_oc (order_confirmation_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

-- Link to the online acceptance in the offer email: only templates that were
-- never customized (still the built-in default) get the new placeholder;
-- customized templates stay unchanged ({{accept_link_html}} can be added in
-- Einstellungen › E-Mail-Vorlagen).
UPDATE email_templates
SET body_html = '<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie unser Angebot.</p>\n<p>{{location_line}}Zeitraum: {{date_range}}<br>{{valid_until_line}}</p>\n{{accept_link_html}}\n{{note_html}}\n<p>Mit freundlichen Grüßen</p>'
WHERE template_key = 'offer_pdf'
  AND body_html = '<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie unser Angebot.</p>\n<p>{{location_line}}Zeitraum: {{date_range}}<br>{{valid_until_line}}</p>\n{{note_html}}\n<p>Mit freundlichen Grüßen</p>';
