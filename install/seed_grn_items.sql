INSERT INTO goods_receipt_items 
  (grn_id, item_id, description, unit_id, qty_received, qty_accepted, qty_rejected, rate, taxable_amount, total_amount, line_order)
VALUES
  (1, 6,  'LED Monitor 24 inch',   1, 5.0000, 5.0000, 0.0000, 2200.0000, 11000.0000, 11000.0000, 1),
  (1, 7,  'Wireless Keyboard',     1, 10.0000,10.0000,0.0000,  850.0000,  8500.0000,  8500.0000, 2),
  (1, 8,  'Gaming Mouse',          1, 10.0000, 9.0000, 1.0000,  320.0000,  3200.0000,  3200.0000, 3),
  (1, 9,  'USB Cable 2m',          1, 50.0000,50.0000, 0.0000,   60.0000,  3000.0000,  3000.0000, 4);
