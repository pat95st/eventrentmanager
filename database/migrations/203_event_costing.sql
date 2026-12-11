-- Contribution margin per event ("Deckungsbeitrag"), part 1: internal costs.
--
-- * costing_settings: singleton with the global internal cost rates of the
--   staff (per hour and/or per day; NULL = not set) and the standard hours
--   per day used to turn an hourly rate into a day for planned values.
-- * user_cost_rates: individual internal cost rates of a user (technician);
--   if a user has neither rate, the global rates of costing_settings apply.
-- * rental_work_times: time actually worked by a technician at an event,
--   in hours or days. rate = internal cost per unit at the time of saving
--   (snapshot, so later rate changes do not alter past events); NULL means
--   no rate was known then and the current rate is used.
-- * rental_extra_costs: additional costs of an event entered by hand
--   (net), e.g. freelancers, hotel or catering. category decides the column
--   of the contribution margin: personnel | travel | other. receipt_id is an
--   optional reference to the receipt (Beleg), the amount stays manual.

CREATE TABLE costing_settings (
    id                     TINYINT       NOT NULL PRIMARY KEY DEFAULT 1,
    default_hourly_rate    DECIMAL(10, 2) NULL,
    default_daily_rate     DECIMAL(10, 2) NULL,
    standard_hours_per_day DECIMAL(4, 2) NOT NULL DEFAULT 10.00,
    updated_at             DATETIME      NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_costing_settings_singleton CHECK (id = 1)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

INSERT IGNORE INTO costing_settings (id) VALUES (1);

CREATE TABLE user_cost_rates (
    user_id     CHAR(36)       NOT NULL PRIMARY KEY,
    hourly_rate DECIMAL(10, 2) NULL,
    daily_rate  DECIMAL(10, 2) NULL,
    updated_at  DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_user_cost_rates_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE rental_work_times (
    id                 CHAR(36)       NOT NULL PRIMARY KEY,
    rental_id          CHAR(36)       NOT NULL,
    user_id            CHAR(36)       NOT NULL,
    work_date          DATE           NULL,
    unit               VARCHAR(4)     NOT NULL DEFAULT 'hour', -- hour | day
    quantity           DECIMAL(6, 2)  NOT NULL,
    rate               DECIMAL(10, 2) NULL,
    note               VARCHAR(255)   NULL,
    created_by_user_id CHAR(36)       NULL,
    created_at         DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at         DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rental_work_times_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE CASCADE,
    CONSTRAINT fk_rental_work_times_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    INDEX idx_rental_work_times_rental (rental_id),
    INDEX idx_rental_work_times_user (user_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;

CREATE TABLE rental_extra_costs (
    id         CHAR(36)       NOT NULL PRIMARY KEY,
    rental_id  CHAR(36)       NOT NULL,
    category   VARCHAR(20)    NOT NULL DEFAULT 'other', -- personnel | travel | other
    label      VARCHAR(255)   NOT NULL,
    amount     DECIMAL(10, 2) NOT NULL,
    receipt_id CHAR(36)       NULL,
    created_at DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_rental_extra_costs_rental FOREIGN KEY (rental_id) REFERENCES rentals (id) ON DELETE CASCADE,
    CONSTRAINT fk_rental_extra_costs_receipt FOREIGN KEY (receipt_id) REFERENCES receipts (id) ON DELETE SET NULL,
    INDEX idx_rental_extra_costs_rental (rental_id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_unicode_ci;
