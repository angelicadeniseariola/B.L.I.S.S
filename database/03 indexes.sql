-- 03_indexes.sql
-- run AFTER the 1M rows are loaded

-- test BEFORE the indexes (screenshot the time):
-- EXPLAIN ANALYZE SELECT * FROM orders WHERE status = 'Ready for Pickup' ORDER BY id DESC LIMIT 20;
-- EXPLAIN ANALYZE SELECT * FROM customers WHERE name ILIKE '%santos%';
-- EXPLAIN ANALYZE SELECT * FROM orders WHERE customer_id = 100;

CREATE EXTENSION IF NOT EXISTS pg_trgm;

-- orders (ref is already indexed because it is UNIQUE)
CREATE INDEX IF NOT EXISTS idx_orders_status_id ON orders (status, id DESC);
CREATE INDEX IF NOT EXISTS idx_orders_customer  ON orders (customer_id);
CREATE INDEX IF NOT EXISTS idx_orders_service   ON orders (service_id);
CREATE INDEX IF NOT EXISTS idx_orders_created   ON orders (created_at);
CREATE INDEX IF NOT EXISTS idx_orders_ready     ON orders (ready_at) WHERE status = 'Ready for Pickup';

-- customers (partial name / phone search)
CREATE INDEX IF NOT EXISTS idx_customers_name_trgm  ON customers USING gin (name  gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_customers_phone_trgm ON customers USING gin (phone gin_trgm_ops);

-- payments and logs
CREATE INDEX IF NOT EXISTS idx_payments_order   ON payments (order_id);
CREATE INDEX IF NOT EXISTS idx_payments_paid_at ON payments (paid_at);
CREATE INDEX IF NOT EXISTS idx_stock_item       ON stock_movements (item_id);
CREATE INDEX IF NOT EXISTS idx_status_log_order ON order_status_log (order_id);
CREATE INDEX IF NOT EXISTS idx_audit_record     ON audit_log (table_name, record_id);

ANALYZE;

-- test AFTER the indexes (same queries, compare the time):
-- EXPLAIN ANALYZE SELECT * FROM orders WHERE status = 'Ready for Pickup' ORDER BY id DESC LIMIT 20;
-- EXPLAIN ANALYZE SELECT * FROM customers WHERE name ILIKE '%santos%';
-- EXPLAIN ANALYZE SELECT * FROM orders WHERE customer_id = 100;