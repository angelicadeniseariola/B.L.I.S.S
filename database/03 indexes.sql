-- =====================================================================
-- 03_indexes.sql
-- Run AFTER the 1M rows are loaded (02), so the demo can show before / after.
--
-- Want the BEFORE timing? Run these 3 first (screenshot the time), THEN run this file:
--   EXPLAIN ANALYZE SELECT * FROM bulk.orders WHERE status = 'Ready for Pickup' ORDER BY id DESC LIMIT 20;
--   EXPLAIN ANALYZE SELECT * FROM bulk.customers WHERE name ILIKE '%santos%';
--   EXPLAIN ANALYZE SELECT * FROM bulk.orders WHERE customer_id = 100;
-- =====================================================================

CREATE EXTENSION IF NOT EXISTS pg_trgm;

-- ---------- bulk (the 1M rows) ----------
CREATE UNIQUE INDEX IF NOT EXISTS uq_bulk_orders_ref      ON bulk.orders (ref);
CREATE INDEX IF NOT EXISTS idx_bulk_orders_status_id      ON bulk.orders (status, id DESC);
CREATE INDEX IF NOT EXISTS idx_bulk_orders_customer       ON bulk.orders (customer_id);
CREATE INDEX IF NOT EXISTS idx_bulk_orders_service        ON bulk.orders (service_id);
CREATE INDEX IF NOT EXISTS idx_bulk_orders_created        ON bulk.orders (created_at);
CREATE INDEX IF NOT EXISTS idx_bulk_orders_ready          ON bulk.orders (ready_at) WHERE status = 'Ready for Pickup';
CREATE INDEX IF NOT EXISTS idx_bulk_customers_name_trgm   ON bulk.customers USING gin (name  gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_bulk_customers_phone_trgm  ON bulk.customers USING gin (phone gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_bulk_payments_order        ON bulk.payments (order_id);
CREATE INDEX IF NOT EXISTS idx_bulk_payments_paid_at      ON bulk.payments (paid_at);

-- ---------- public (the website tables; ref is already indexed because it is UNIQUE) ----------
CREATE INDEX IF NOT EXISTS idx_orders_status_id ON orders (status, id DESC);
CREATE INDEX IF NOT EXISTS idx_orders_customer  ON orders (customer_id);
CREATE INDEX IF NOT EXISTS idx_orders_service   ON orders (service_id);
CREATE INDEX IF NOT EXISTS idx_orders_created   ON orders (created_at);
CREATE INDEX IF NOT EXISTS idx_orders_ready     ON orders (ready_at) WHERE status = 'Ready for Pickup';

CREATE INDEX IF NOT EXISTS idx_customers_name_trgm  ON customers USING gin (name  gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_customers_phone_trgm ON customers USING gin (phone gin_trgm_ops);

CREATE INDEX IF NOT EXISTS idx_payments_order   ON payments (order_id);
CREATE INDEX IF NOT EXISTS idx_payments_paid_at ON payments (paid_at);
CREATE INDEX IF NOT EXISTS idx_stock_item       ON stock_movements (item_id);
CREATE INDEX IF NOT EXISTS idx_status_log_order ON order_status_log (order_id);
CREATE INDEX IF NOT EXISTS idx_audit_record     ON audit_log (table_name, record_id);

ANALYZE;

-- AFTER: run the same 3 EXPLAIN ANALYZE again and compare the time.