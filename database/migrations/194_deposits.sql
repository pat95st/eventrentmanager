-- Deposits ("Kautionen") per event.
--
-- The required amount of an event is calculated (manual amount on the
-- deposit > setting of the customer > rule of the customer type > sum of the
-- article deposits, rounded and limited per customer type, see
-- deposit_settings and App\Application\Deposit\DepositCalculator). What was
-- collected, pre-authorized, refunded, offset against a damage invoice or
-- released is kept in an append-only ledger (deposit_transactions); a
-- mistake is corrected with a reversal entry. A deposit is never revenue:
-- it does not create an invoice and is not part of reports or DATEV.
--
-- Online deposits (public payment link /kaution/{token}): PayPal only
-- pre-authorizes the amount (captured on offset, otherwise voided), SumUp
-- charges it and refunds it via the API (deposit_online_payments).
--
-- Also added here:
--  * articles.deposit_amount: deposit per piece of an article;
--  * customers.deposit_mode/deposit_amount: deposit setting of a customer
--    (default = rule of the customer type, none, fixed amount).

ALTER TABLE articles
    ADD COLUMN deposit_amount DECIMAL(10, 2) NULL DEFAULT NULL;

ALTER TABLE customers
    ADD COLUMN deposit_mode VARCHAR(10) NOT NULL DEFAULT 'default', -- default | none | fixed
    ADD COLUMN deposit_amount DECIMAL(10, 2) NULL DEFAULT NULL;     -- with deposit_mode = fixed

CREATE TABLE deposit_settings (
    id                     TINYINT        NOT NULL PRIMARY KEY DEFAULT 1,
    enabled                TINYINT(1)     NOT NULL DEFAULT 1,
    issue_policy           VARCHAR(10)    NOT NULL DEFAULT 'warn', -- allow | warn | block: issuing while the deposit is not secured
    private_required       TINYINT(1)     NOT NULL DEFAULT 1,
    private_fixed_amount   DECIMAL(10, 2) NULL, -- NULL = sum of the article deposits
    private_rounding       DECIMAL(10, 2) NULL, -- round up to a multiple of this amount
    private_min_amount     DECIMAL(10, 2) NULL,
    private_max_amount     DECIMAL(10, 2) NULL,
    business_required      TINYINT(1)     NOT NULL DEFAULT 0,
    business_fixed_amount  DECIMAL(10, 2) NULL,
    business_rounding      DECIMAL(10, 2) NULL,
    business_min_amount    DECIMAL(10, 2) NULL,
    business_max_amount    DECIMAL(10, 2) NULL,
    document_note          VARCHAR(500)   NULL, -- hint on offers and order confirmations, {betrag} = amount
    refund_hint            VARCHAR(500)   NULL, -- shown when recording a refund
    updated_at             DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO deposit_settings (id) VALUES (1);

CREATE TABLE deposits (
    id               CHAR(36)       NOT NULL PRIMARY KEY,
    rental_id        CHAR(36)       NOT NULL,
    amount_override  DECIMAL(10, 2) NULL, -- manual amount, wins over all rules
    override_reason  VARCHAR(500)   NULL,
    payment_token    CHAR(64)       NULL, -- public payment link /kaution/{token}
    note             TEXT           NULL,
    created_at       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at       DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_deposits_rental
        FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE CASCADE,
    UNIQUE KEY uq_deposits_rental (rental_id),
    UNIQUE KEY uq_deposits_payment_token (payment_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE deposit_online_payments (
    id                  CHAR(36)       NOT NULL PRIMARY KEY,
    deposit_id          CHAR(36)       NOT NULL,
    provider            VARCHAR(20)    NOT NULL, -- paypal | sumup
    provider_reference  VARCHAR(255)   NULL,     -- PayPal order id / SumUp checkout id
    transaction_id      VARCHAR(255)   NULL,     -- PayPal authorization id / SumUp transaction id
    amount              DECIMAL(10, 2) NOT NULL,
    currency            CHAR(3)        NOT NULL DEFAULT 'EUR',
    status              VARCHAR(20)    NOT NULL DEFAULT 'pending', -- pending | authorized | completed | closed | failed | cancelled
    failure_reason      VARCHAR(500)   NULL,
    expires_at          DATETIME       NULL,     -- end of a PayPal authorization
    created_at          DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    completed_at        DATETIME       NULL,
    CONSTRAINT fk_deposit_online_payments_deposit
        FOREIGN KEY (deposit_id) REFERENCES deposits (id) ON DELETE CASCADE,
    INDEX idx_deposit_online_payments_reference (provider, provider_reference)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE deposit_transactions (
    id                  CHAR(36)       NOT NULL PRIMARY KEY,
    deposit_id          CHAR(36)       NOT NULL,
    type                VARCHAR(20)    NOT NULL, -- collected | authorized | refunded | offset | released | reversal
    amount              DECIMAL(10, 2) NOT NULL, -- always positive, the type gives the direction
    method              VARCHAR(20)    NULL,     -- bar | ueberweisung | sumup_terminal | paypal | sumup_online
    invoice_id          CHAR(36)       NULL,     -- offset: damage invoice
    online_payment_id   CHAR(36)       NULL,
    reverses_id         CHAR(36)       NULL,     -- reversal: the reversed entry
    reference           VARCHAR(255)   NULL,
    note                VARCHAR(500)   NULL,
    booked_on           DATE           NOT NULL,
    created_by_user_id  CHAR(36)       NULL,
    created_by_name     VARCHAR(255)   NULL,     -- snapshot, stays when the user is deleted
    created_at          DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_deposit_transactions_deposit
        FOREIGN KEY (deposit_id) REFERENCES deposits (id) ON DELETE CASCADE,
    CONSTRAINT fk_deposit_transactions_invoice
        FOREIGN KEY (invoice_id) REFERENCES invoices (id) ON DELETE SET NULL,
    CONSTRAINT fk_deposit_transactions_online_payment
        FOREIGN KEY (online_payment_id) REFERENCES deposit_online_payments (id) ON DELETE SET NULL,
    CONSTRAINT fk_deposit_transactions_user
        FOREIGN KEY (created_by_user_id) REFERENCES users (id) ON DELETE SET NULL,
    INDEX idx_deposit_transactions_deposit (deposit_id),
    INDEX idx_deposit_transactions_invoice (invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
