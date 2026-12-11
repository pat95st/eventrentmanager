-- Article profitability report (Berichte › Artikel-Rentabilität): thresholds
-- in the "Auswertungen" settings.
-- * profitability_months: default period of the report (utilisation,
--   rentals, subrental costs), counted back from today.
-- * sell_threshold_percent: utilisation below which an article is listed as
--   a sell candidate.
-- * buy_threshold_percent: utilisation above which an article is listed as
--   a buy candidate.
-- * buy_payback_months: an article is also a buy candidate when buying it
--   would have paid for itself within this many months of subrental costs.

ALTER TABLE costing_settings
    ADD COLUMN profitability_months   SMALLINT UNSIGNED NOT NULL DEFAULT 12 AFTER standard_hours_per_day,
    ADD COLUMN sell_threshold_percent DECIMAL(5, 2)     NOT NULL DEFAULT 10.00 AFTER profitability_months,
    ADD COLUMN buy_threshold_percent  DECIMAL(5, 2)     NOT NULL DEFAULT 70.00 AFTER sell_threshold_percent,
    ADD COLUMN buy_payback_months     SMALLINT UNSIGNED NOT NULL DEFAULT 24 AFTER buy_threshold_percent;
