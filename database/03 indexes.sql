CREATE EXTENSION IF NOT EXISTS pg_trgm;

CREATE INDEX IF NOT EXISTS idx_orders_status_id ON orders (status, id DESC);
DROP INDEX IF EXISTS idx_orders_customer;   
CREATE INDEX IF NOT EXISTS idx_orders_customer  ON orders (customer_id, id DESC);   
CREATE INDEX IF NOT EXISTS idx_orders_service   ON orders (service_id);
CREATE INDEX IF NOT EXISTS idx_orders_created   ON orders (created_at);
CREATE INDEX IF NOT EXISTS idx_orders_unpaid    ON orders (id DESC) WHERE paid < total;
CREATE INDEX IF NOT EXISTS idx_orders_open      ON orders (id DESC) WHERE status <> 'Claimed';

CREATE INDEX IF NOT EXISTS idx_customers_name_trgm  ON customers USING gin (name  gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_customers_phone_trgm ON customers USING gin (phone gin_trgm_ops);
CREATE INDEX IF NOT EXISTS idx_customers_lower_name ON customers (lower(name));

CREATE INDEX IF NOT EXISTS idx_payments_order   ON payments (order_id);
CREATE INDEX IF NOT EXISTS idx_payments_paid_at ON payments (paid_at) INCLUDE (amount, method);
CREATE INDEX IF NOT EXISTS idx_stock_item       ON stock_movements (item_id);
CREATE INDEX IF NOT EXISTS idx_status_log_order ON order_status_log (order_id);
CREATE INDEX IF NOT EXISTS idx_audit_record     ON audit_log (table_name, record_id);
CREATE INDEX IF NOT EXISTS idx_notif_order      ON customer_notifications (order_id);

ANALYZE;