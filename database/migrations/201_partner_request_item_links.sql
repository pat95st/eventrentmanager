-- Overbooking overview: links the articles of an outgoing partner material
-- request (article ids of the partner installation) to our own articles.
-- Kept in a table of its own because partner_requests.items is exchanged
-- with the partner and overwritten on every status sync. Once the request
-- is accepted, the linked quantities count towards the availability of our
-- article on every day of the request period (like subrentals).

CREATE TABLE partner_request_item_links (
    id                 CHAR(36)    NOT NULL PRIMARY KEY,
    partner_request_id CHAR(36)    NOT NULL,
    partner_article_id VARCHAR(36) NOT NULL,
    article_id         CHAR(36)    NOT NULL,
    created_at         DATETIME    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT uq_partner_request_item_links UNIQUE (partner_request_id, partner_article_id),
    CONSTRAINT fk_partner_request_item_links_request
        FOREIGN KEY (partner_request_id) REFERENCES partner_requests (id) ON DELETE CASCADE,
    CONSTRAINT fk_partner_request_item_links_article
        FOREIGN KEY (article_id) REFERENCES articles (id) ON DELETE CASCADE,
    INDEX idx_partner_request_item_links_article (article_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
