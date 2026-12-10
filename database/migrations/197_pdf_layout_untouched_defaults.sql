-- PDF layout editor: until now the editor showed its blocks at rough
-- placeholder positions (e.g. the invoice title at 30 mm from the top
-- although the documents print it at about 93 mm) and saved ALL blocks on
-- "Layout speichern", including the ones that were never moved. Those rows
-- pinned untouched blocks to the placeholder positions. The editor now
-- shows the real default positions and only saves blocks that were changed;
-- this removes rows that still hold exactly the old placeholder values, so
-- those blocks go back to the automatic layout of the documents.

DELETE FROM pdf_layout_elements
WHERE (document_type IN ('rechnung', 'angebot', 'auftragsbestaetigung', 'packliste')
        AND element_key = 'logo' AND x_mm = 14.00 AND y_mm = 14.00 AND width_mm <=> 42.00 AND font_size IS NULL)
   OR (document_type IN ('rechnung', 'angebot', 'auftragsbestaetigung', 'packliste')
        AND element_key = 'title' AND x_mm = 14.00 AND y_mm = 30.00 AND width_mm IS NULL AND font_size <=> 18.00)
   OR (document_type IN ('rechnung', 'angebot', 'auftragsbestaetigung')
        AND element_key = 'info_lines' AND x_mm = 150.00 AND y_mm = 30.00 AND width_mm <=> 46.00 AND font_size <=> 10.00)
   OR (document_type IN ('rechnung', 'angebot', 'auftragsbestaetigung')
        AND element_key = 'return_address' AND x_mm = 20.00 AND y_mm = 44.00 AND width_mm <=> 85.00 AND font_size <=> 7.00)
   OR (document_type IN ('rechnung', 'angebot', 'auftragsbestaetigung')
        AND element_key = 'customer_address' AND x_mm = 20.00 AND y_mm = 50.00 AND width_mm <=> 85.00 AND font_size <=> 10.00)
   OR (document_type IN ('rechnung', 'angebot')
        AND element_key = 'intro_text' AND x_mm = 14.00 AND y_mm = 95.00 AND width_mm <=> 182.00 AND font_size IS NULL)
   OR (document_type IN ('rechnung', 'angebot')
        AND element_key = 'closing_text' AND x_mm = 14.00 AND y_mm = 230.00 AND width_mm <=> 182.00 AND font_size IS NULL)
   OR (document_type = 'mahnung'
        AND element_key = 'title' AND x_mm = 17.00 AND y_mm = 20.00 AND width_mm IS NULL AND font_size <=> 16.00)
   OR (document_type = 'mahnung'
        AND element_key = 'return_address' AND x_mm = 17.00 AND y_mm = 18.00 AND width_mm <=> 85.00 AND font_size <=> 7.50)
   OR (document_type = 'mahnung'
        AND element_key = 'customer_address' AND x_mm = 17.00 AND y_mm = 30.00 AND width_mm <=> 90.00 AND font_size <=> 10.00)
   OR (document_type = 'packliste'
        AND element_key = 'info_lines' AND x_mm = 14.00 AND y_mm = 40.00 AND width_mm <=> 180.00 AND font_size <=> 10.00)
   OR (document_type = 'preisliste'
        AND element_key = 'logo' AND x_mm = 154.00 AND y_mm = 14.00 AND width_mm <=> 42.00 AND font_size IS NULL)
   OR (document_type = 'preisliste'
        AND element_key = 'title' AND x_mm = 14.00 AND y_mm = 14.00 AND width_mm IS NULL AND font_size <=> 18.00);
