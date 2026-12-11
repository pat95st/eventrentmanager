-- Order date of an invoice: the date the customer placed the order.
-- Optional and edited in the invoice form; the PDF info block offers it as
-- the placeholder {auftragsdatum}.

ALTER TABLE invoices
    ADD COLUMN order_date DATE NULL DEFAULT NULL AFTER due_date;
