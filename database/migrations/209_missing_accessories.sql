-- Missing accessories at return ("Fehlendes Zubehör").
--
-- The return checklist records per returned unit how many pieces of each
-- accessory (article_accessories) came back, e.g. "1 of 2 power cables".
-- For every accessory line with missing pieces a damage is created with the
-- replacement value (missing quantity x value per piece), which can be
-- billed and offset against the deposit like any other damage.
--
-- Customers often leave accessories behind at the venue and bring them
-- later. Such a damage can therefore be created as provisional
-- (status 'vorlaeufig'): it counts as open but is not billable until it is
-- confirmed. A deadline for the late delivery (accessory_return_deadline,
-- default from damage_settings.accessory_return_days) marks overdue ones;
-- nothing changes automatically when it passes. A late delivery reduces the
-- missing quantity and the amount, a complete one discards the damage.
-- See App\Application\Damage\AccessoryDamages.
--
--  * article_accessories.replacement_value: value per piece, suggested at return;
--  * damages.accessory_*: accessory line the damage is about (description as
--    snapshot), missing quantity, value per piece and deadline;
--  * damage_settings.accessory_return_days: default deadline in days.

ALTER TABLE article_accessories
    ADD COLUMN replacement_value DECIMAL(10, 2) NULL AFTER description; -- per piece

ALTER TABLE damages
    ADD COLUMN accessory_id                CHAR(36)       NULL AFTER issued_item_id,
    ADD COLUMN accessory_description       VARCHAR(255)   NULL AFTER accessory_id,    -- snapshot, stays when the accessory is deleted
    ADD COLUMN accessory_quantity          INT UNSIGNED   NULL AFTER accessory_description, -- pieces still missing
    ADD COLUMN accessory_unit_value        DECIMAL(10, 2) NULL AFTER accessory_quantity,    -- replacement value per piece
    ADD COLUMN accessory_return_deadline   DATE           NULL AFTER accessory_unit_value,  -- late delivery expected until (provisional damages)
    ADD CONSTRAINT fk_damages_accessory
        FOREIGN KEY (accessory_id) REFERENCES article_accessories (id) ON DELETE SET NULL;

ALTER TABLE damage_settings
    ADD COLUMN accessory_return_days SMALLINT UNSIGNED NOT NULL DEFAULT 14 AFTER block_unit_default;
