-- =====================================================================
-- 04_functions.sql   VIEWS + FUNCTIONS (data retrieval)
-- Views are used by the PHP pages (dashboard, reports).
-- Functions (fn_...) are SECURITY DEFINER so the roles in 07 can read data
-- without direct table access. They only read the website tables (public),
-- never the 1M rows in schema "bulk".
-- =====================================================================

-- ---------------------------- VIEWS ----------------------------------

CREATE OR REPLACE VIEW v_low_stock AS
SELECT id, name, unit, stock, reorder_level
  FROM inventory
 WHERE stock <= reorder_level;

CREATE OR REPLACE VIEW v_unpaid_orders AS
SELECT o.id, o.ref, c.name AS customer, c.phone, o.status,
       o.total, o.paid, o.total - o.paid AS balance, o.created_at
  FROM orders o JOIN customers c ON c.id = o.customer_id
 WHERE o.paid < o.total;

-- ready orders waiting to be claimed; flagged = waiting 3 days or more
CREATE OR REPLACE VIEW v_unclaimed_orders AS
SELECT o.id, o.ref, c.name AS customer, c.phone, o.total - o.paid AS balance,
       (CURRENT_DATE - COALESCE(o.ready_at, o.created_at)::date)       AS days_waiting,
       (CURRENT_DATE - COALESCE(o.ready_at, o.created_at)::date) >= 3  AS flagged
  FROM orders o JOIN customers c ON c.id = o.customer_id
 WHERE o.status = 'Ready for Pickup';

CREATE OR REPLACE VIEW v_daily_sales AS
SELECT paid_at::date AS sale_date, COUNT(*) AS payments, SUM(amount) AS collected
  FROM payments GROUP BY paid_at::date;

CREATE OR REPLACE VIEW v_weekly_sales AS
SELECT date_trunc('week', paid_at)::date AS week_start, COUNT(*) AS payments, SUM(amount) AS collected
  FROM payments GROUP BY 1;

CREATE OR REPLACE VIEW v_monthly_sales AS
SELECT date_trunc('month', paid_at)::date AS month_start, COUNT(*) AS payments, SUM(amount) AS collected
  FROM payments GROUP BY 1;

-- --------------------------- FUNCTIONS -------------------------------

-- login lookups
CREATE OR REPLACE FUNCTION fn_get_user(p_email TEXT)
RETURNS SETOF users
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM users WHERE lower(email) = lower(TRIM(p_email));
$$;

CREATE OR REPLACE FUNCTION fn_get_customer_account(p_email TEXT)
RETURNS TABLE (customer_id INT, name VARCHAR, email VARCHAR, password VARCHAR)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT a.customer_id, c.name, a.email, a.password
    FROM customer_accounts a JOIN customers c ON c.id = a.customer_id
   WHERE lower(a.email) = lower(TRIM(p_email));
$$;

-- customers
CREATE OR REPLACE FUNCTION fn_list_customers(
  p_search TEXT DEFAULT NULL, p_limit INT DEFAULT 50, p_offset INT DEFAULT 0)
RETURNS TABLE (id INT, name VARCHAR, phone VARCHAR, address VARCHAR, created_at TIMESTAMP, order_count BIGINT)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT c.id, c.name, c.phone, c.address, c.created_at,
         (SELECT COUNT(*) FROM orders o WHERE o.customer_id = c.id)
    FROM customers c
   WHERE p_search IS NULL OR p_search = ''
      OR c.name ILIKE '%' || p_search || '%' OR c.phone ILIKE '%' || p_search || '%'
   ORDER BY c.id DESC
   LIMIT p_limit OFFSET p_offset;
$$;

CREATE OR REPLACE FUNCTION fn_get_customer(p_id INT)
RETURNS SETOF customers
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM customers WHERE id = p_id;
$$;

-- services
CREATE OR REPLACE FUNCTION fn_list_services()
RETURNS SETOF services
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM services ORDER BY category, name;
$$;

-- orders: search / filter / paging
CREATE OR REPLACE FUNCTION fn_search_orders(
  p_search TEXT DEFAULT NULL, p_status TEXT DEFAULT NULL,
  p_limit INT DEFAULT 50, p_offset INT DEFAULT 0)
RETURNS TABLE (id INT, ref VARCHAR, customer_id INT, customer_name VARCHAR, phone VARCHAR,
               service_name VARCHAR, qty NUMERIC, total NUMERIC, paid NUMERIC, balance NUMERIC,
               status VARCHAR, fulfillment VARCHAR, created_at TIMESTAMP, ready_at TIMESTAMP, claimed_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT o.id, o.ref, o.customer_id, c.name, c.phone, s.name, o.qty, o.total, o.paid,
         o.total - o.paid, o.status, o.fulfillment, o.created_at, o.ready_at, o.claimed_at
    FROM orders o
    JOIN customers c ON c.id = o.customer_id
    JOIN services  s ON s.id = o.service_id
   WHERE (p_status IS NULL OR p_status = '' OR o.status = p_status)
     AND (p_search IS NULL OR p_search = ''
          OR o.ref ILIKE '%' || p_search || '%'
          OR c.name ILIKE '%' || p_search || '%'
          OR c.phone ILIKE '%' || p_search || '%')
   ORDER BY o.id DESC
   LIMIT p_limit OFFSET p_offset;
$$;

CREATE OR REPLACE FUNCTION fn_get_order(p_id INT)
RETURNS SETOF orders
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM orders WHERE id = p_id;
$$;

CREATE OR REPLACE FUNCTION fn_customer_orders(p_customer INT)
RETURNS TABLE (id INT, ref VARCHAR, service_name VARCHAR, qty NUMERIC, total NUMERIC, paid NUMERIC,
               status VARCHAR, created_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT o.id, o.ref, s.name, o.qty, o.total, o.paid, o.status, o.created_at
    FROM orders o JOIN services s ON s.id = o.service_id
   WHERE o.customer_id = p_customer
   ORDER BY o.id DESC;
$$;

-- track page (by reference number)
CREATE OR REPLACE FUNCTION fn_track_order(p_ref TEXT)
RETURNS TABLE (ref VARCHAR, customer_name VARCHAR, service_name VARCHAR, qty NUMERIC, total NUMERIC,
               paid NUMERIC, status VARCHAR, fulfillment VARCHAR, created_at TIMESTAMP,
               ready_at TIMESTAMP, claimed_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT o.ref, c.name, s.name, o.qty, o.total, o.paid, o.status, o.fulfillment,
         o.created_at, o.ready_at, o.claimed_at
    FROM orders o
    JOIN customers c ON c.id = o.customer_id
    JOIN services  s ON s.id = o.service_id
   WHERE o.ref = upper(TRIM(p_ref));
$$;

CREATE OR REPLACE FUNCTION fn_order_history(p_order INT)
RETURNS TABLE (old_status VARCHAR, new_status VARCHAR, changed_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT l.old_status, l.new_status, l.changed_at
    FROM order_status_log l
   WHERE l.order_id = p_order
   ORDER BY l.changed_at, l.id;
$$;

-- payments of one order
CREATE OR REPLACE FUNCTION fn_order_payments(p_order INT)
RETURNS TABLE (id INT, amount NUMERIC, method VARCHAR, kind VARCHAR, note VARCHAR,
               received_by_name VARCHAR, paid_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT p.id, p.amount, p.method, p.kind, p.note, u.name, p.paid_at
    FROM payments p LEFT JOIN users u ON u.id = p.received_by
   WHERE p.order_id = p_order
   ORDER BY p.paid_at, p.id;
$$;

-- orders that still have a balance
CREATE OR REPLACE FUNCTION fn_unpaid_orders(p_limit INT DEFAULT 100)
RETURNS TABLE (id INT, ref VARCHAR, customer_name VARCHAR, total NUMERIC, paid NUMERIC, balance NUMERIC, status VARCHAR)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT o.id, o.ref, c.name, o.total, o.paid, o.total - o.paid, o.status
    FROM orders o JOIN customers c ON c.id = o.customer_id
   WHERE o.paid < o.total
   ORDER BY o.id DESC
   LIMIT p_limit;
$$;

-- inventory
CREATE OR REPLACE FUNCTION fn_list_inventory(p_low_only BOOLEAN DEFAULT FALSE)
RETURNS SETOF inventory
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM inventory
   WHERE NOT p_low_only OR stock <= reorder_level
   ORDER BY name;
$$;

CREATE OR REPLACE FUNCTION fn_stock_movements(p_item INT, p_limit INT DEFAULT 50)
RETURNS TABLE (id INT, qty_change NUMERIC, reason VARCHAR, note VARCHAR, created_by_name VARCHAR, created_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT m.id, m.qty_change, m.reason, m.note, u.name, m.created_at
    FROM stock_movements m LEFT JOIN users u ON u.id = m.created_by
   WHERE m.item_id = p_item
   ORDER BY m.id DESC
   LIMIT p_limit;
$$;

-- dashboard numbers
CREATE OR REPLACE FUNCTION fn_dashboard_stats()
RETURNS TABLE (orders_today BIGINT, pending_orders BIGINT, ready_for_pickup BIGINT,
               revenue_today NUMERIC, unpaid_balance NUMERIC, low_stock_items BIGINT)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT (SELECT COUNT(*) FROM orders WHERE created_at >= CURRENT_DATE),
         (SELECT COUNT(*) FROM orders WHERE status <> 'Claimed'),
         (SELECT COUNT(*) FROM orders WHERE status = 'Ready for Pickup'),
         (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE paid_at >= CURRENT_DATE),
         (SELECT COALESCE(SUM(total - paid), 0) FROM orders),
         (SELECT COUNT(*) FROM inventory WHERE stock <= reorder_level);
$$;

-- reports
CREATE OR REPLACE FUNCTION fn_sales_report(p_from DATE, p_to DATE)
RETURNS TABLE (sale_date DATE, orders_count BIGINT, total_billed NUMERIC, total_paid NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT o.created_at::date, COUNT(*), SUM(o.total), SUM(o.paid)
    FROM orders o
   WHERE o.created_at >= p_from AND o.created_at < p_to + 1
   GROUP BY o.created_at::date
   ORDER BY 1;
$$;

CREATE OR REPLACE FUNCTION fn_sales_by_service(p_from DATE, p_to DATE)
RETURNS TABLE (service_name VARCHAR, orders_count BIGINT, total_qty NUMERIC, total_billed NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT s.name, COUNT(*), SUM(o.qty), SUM(o.total)
    FROM orders o JOIN services s ON s.id = o.service_id
   WHERE o.created_at >= p_from AND o.created_at < p_to + 1
   GROUP BY s.name
   ORDER BY 4 DESC;
$$;

CREATE OR REPLACE FUNCTION fn_orders_by_status()
RETURNS TABLE (status VARCHAR, orders_count BIGINT)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT o.status, COUNT(*) FROM orders o GROUP BY o.status ORDER BY 2 DESC;
$$;