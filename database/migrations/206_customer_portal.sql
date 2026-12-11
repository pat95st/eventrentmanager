-- Customer portal: customers sign in with a one-time link sent by email and
-- see their offers, order confirmations, invoices, deposit receipts, events
-- and inquiries. New inquiries come from the portal or from a public form.
--
-- * customer_portal_settings: global switch (off by default) and the
--   public inquiry form.
-- * customer_portal_access: per-customer block of the portal access.
-- * customer_portal_login_tokens: one-time sign-in links (hash only, valid
--   for 15 minutes, single use).
-- * customer_portal_sessions: signed-in browsers (hash of the cookie value,
--   valid for 30 days).
-- * public_form_attempts: rate limit counters of the public portal forms.
-- * customer_portal_catalog_articles: articles shown in the portal catalog.
-- * inquiries / inquiry_items: inquiries with the requested articles; an
--   inquiry without customer keeps the contact data until an offer is made.
-- * email templates: the unchanged default bodies of the offer, invoice and
--   order confirmation mails get {{portal_link_html}}.

CREATE TABLE customer_portal_settings (
    id                     TINYINT    NOT NULL PRIMARY KEY DEFAULT 1,
    enabled                TINYINT(1) NOT NULL DEFAULT 0,
    public_inquiry_enabled TINYINT(1) NOT NULL DEFAULT 1,
    updated_at             DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_customer_portal_settings_singleton CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO customer_portal_settings (id, enabled, public_inquiry_enabled) VALUES (1, 0, 1);

CREATE TABLE customer_portal_access (
    customer_id CHAR(36)   NOT NULL PRIMARY KEY,
    blocked     TINYINT(1) NOT NULL DEFAULT 0,
    updated_at  DATETIME   NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_customer_portal_access_customer
        FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_portal_login_tokens (
    id          CHAR(36)     NOT NULL PRIMARY KEY,
    customer_id CHAR(36)     NOT NULL,
    email       VARCHAR(255) NOT NULL,
    token_hash  CHAR(64)     NOT NULL,
    expires_at  DATETIME     NOT NULL,
    used_at     DATETIME     NULL,
    created_at  DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_customer_portal_login_tokens_hash (token_hash),
    INDEX idx_customer_portal_login_tokens_expires (expires_at),
    CONSTRAINT fk_customer_portal_login_tokens_customer
        FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_portal_sessions (
    id           CHAR(36)     NOT NULL PRIMARY KEY,
    customer_id  CHAR(36)     NOT NULL,
    email        VARCHAR(255) NOT NULL,
    token_hash   CHAR(64)     NOT NULL,
    expires_at   DATETIME     NOT NULL,
    last_seen_at DATETIME     NOT NULL,
    ip_address   VARCHAR(45)  NULL,
    user_agent   VARCHAR(500) NULL,
    created_at   DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_customer_portal_sessions_hash (token_hash),
    INDEX idx_customer_portal_sessions_customer (customer_id),
    CONSTRAINT fk_customer_portal_sessions_customer
        FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE public_form_attempts (
    attempt_key  CHAR(64)    NOT NULL PRIMARY KEY,
    scope        VARCHAR(30) NOT NULL,
    counter      INT         NOT NULL DEFAULT 0,
    window_start DATETIME    NOT NULL,
    updated_at   DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_public_form_attempts_updated (updated_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE customer_portal_catalog_articles (
    article_id CHAR(36) NOT NULL PRIMARY KEY,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_customer_portal_catalog_articles_article
        FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inquiries (
    id             CHAR(36)     NOT NULL PRIMARY KEY,
    customer_id    CHAR(36)     NULL,
    source         VARCHAR(10)  NOT NULL, -- portal | public
    status         VARCHAR(20)  NOT NULL DEFAULT 'new', -- new | in_progress | offer_created | declined
    company_name   VARCHAR(255) NULL,
    first_name     VARCHAR(150) NOT NULL,
    last_name      VARCHAR(150) NOT NULL,
    email          VARCHAR(255) NOT NULL,
    phone          VARCHAR(50)  NULL,
    street         VARCHAR(255) NULL,
    postal_code    VARCHAR(20)  NULL,
    city           VARCHAR(150) NULL,
    event_type     VARCHAR(255) NULL,
    event_location VARCHAR(255) NULL,
    start_date     DATE         NULL,
    end_date       DATE         NULL,
    message        TEXT         NULL,
    offer_id       CHAR(36)     NULL,
    ip_address     VARCHAR(45)  NULL,
    created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_inquiries_status (status),
    INDEX idx_inquiries_customer (customer_id),
    CONSTRAINT chk_inquiries_source CHECK (source IN ('portal', 'public')),
    CONSTRAINT chk_inquiries_status CHECK (status IN ('new', 'in_progress', 'offer_created', 'declined')),
    CONSTRAINT fk_inquiries_customer
        FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL,
    CONSTRAINT fk_inquiries_offer
        FOREIGN KEY (offer_id) REFERENCES offers (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE inquiry_items (
    id           CHAR(36)     NOT NULL PRIMARY KEY,
    inquiry_id   CHAR(36)     NOT NULL,
    article_id   CHAR(36)     NULL,
    article_name VARCHAR(255) NOT NULL, -- snapshot, stays when the article is deleted
    quantity     INT UNSIGNED NOT NULL,
    sort_order   INT          NOT NULL DEFAULT 0,
    INDEX idx_inquiry_items_inquiry (inquiry_id),
    CONSTRAINT fk_inquiry_items_inquiry
        FOREIGN KEY (inquiry_id) REFERENCES inquiries (id) ON DELETE CASCADE,
    CONSTRAINT fk_inquiry_items_article
        FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE email_templates
SET body_html = '<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie unser Angebot.</p>\n<p>{{location_line}}Zeitraum: {{date_range}}<br>{{valid_until_line}}</p>\n{{accept_link_html}}\n{{portal_link_html}}\n{{note_html}}\n<p>Mit freundlichen Grüßen</p>'
WHERE template_key = 'offer_pdf'
  AND body_html = '<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie unser Angebot.</p>\n<p>{{location_line}}Zeitraum: {{date_range}}<br>{{valid_until_line}}</p>\n{{accept_link_html}}\n{{note_html}}\n<p>Mit freundlichen Grüßen</p>';

UPDATE email_templates
SET body_html = '<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie Ihre Rechnung {{invoice_number}} (inkl. XRechnung-XML zur elektronischen Weiterverarbeitung).</p>\n<p>{{location_line}}Leistungszeitraum: {{date_range}}<br>Fällig am: {{due_date}}</p>\n{{note_html}}\n{{payment_link_html}}\n{{portal_link_html}}\n<p>Mit freundlichen Grüßen</p>'
WHERE template_key = 'invoice_pdf'
  AND body_html = '<p>Guten Tag{{customer_name}},</p>\n<p>im Anhang finden Sie Ihre Rechnung {{invoice_number}} (inkl. XRechnung-XML zur elektronischen Weiterverarbeitung).</p>\n<p>{{location_line}}Leistungszeitraum: {{date_range}}<br>Fällig am: {{due_date}}</p>\n{{note_html}}\n{{payment_link_html}}\n<p>Mit freundlichen Grüßen</p>';

UPDATE email_templates
SET body_html = '<p>Guten Tag{{customer_name}},</p>\n<p>vielen Dank für Ihren Auftrag! {{signer_name}} hat unser Angebot {{offer_number}} online angenommen. Im Anhang finden Sie die Auftragsbestätigung {{order_confirmation_number}}.</p>\n<p>{{location_line}}Zeitraum: {{date_range}}</p>\n<p>Angebot und Auftragsbestätigung können Sie jederzeit hier abrufen:<br><a href="{{link}}">{{link}}</a></p>\n{{portal_link_html}}\n<p>Mit freundlichen Grüßen</p>'
WHERE template_key = 'order_confirmation_accepted'
  AND body_html = '<p>Guten Tag{{customer_name}},</p>\n<p>vielen Dank für Ihren Auftrag! {{signer_name}} hat unser Angebot {{offer_number}} online angenommen. Im Anhang finden Sie die Auftragsbestätigung {{order_confirmation_number}}.</p>\n<p>{{location_line}}Zeitraum: {{date_range}}</p>\n<p>Angebot und Auftragsbestätigung können Sie jederzeit hier abrufen:<br><a href="{{link}}">{{link}}</a></p>\n<p>Mit freundlichen Grüßen</p>';
