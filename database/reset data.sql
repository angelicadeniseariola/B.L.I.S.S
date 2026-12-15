BEGIN;
TRUNCATE users, customers, customer_accounts, services, orders, payments, order_status_log,
         inventory, stock_movements, audit_log, customer_notifications, customer_reviews,
         password_resets
         RESTART IDENTITY CASCADE;

INSERT INTO services (name, category, price, unit) VALUES
  ('Wash & Fold',          'Laundry',       60, 'load'),
  ('Wash, Dry & Fold',     'Laundry',      170, 'load'),
  ('Wash Only',            'Laundry',      100, 'load'),
  ('Dry Only',             'Laundry',      100, 'load'),
  ('Handwash',             'Laundry',       25, 'pc'),
  ('Wash by Kilo',         'Laundry',       35, 'kg'),
  ('Comforter / Bedsheet', 'Laundry',      150, 'pc'),
  ('Pressing',             'Laundry',       15, 'pc'),
  ('Dry Cleaning',         'Dry Cleaning', 120, 'pc')
ON CONFLICT (name) DO NOTHING;

INSERT INTO inventory (name, unit, stock, reorder_level) VALUES
  ('Detergent powder',   'kg', 20,  5),
  ('Fabric conditioner', 'L',  10,  3),
  ('Bleach',             'L',  8,   2),
  ('Plastic bags',       'pc', 200, 50),
  ('Laundry tags',       'pc', 300, 100)
ON CONFLICT (name) DO NOTHING;
COMMIT;
ANALYZE;  