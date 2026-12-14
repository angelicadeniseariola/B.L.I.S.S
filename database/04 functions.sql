CREATE OR REPLACE VIEW v_order_detail AS
SELECT o.*, c.name AS customer, c.phone, s.name AS service, s.unit,
       (SELECT p.method FROM payments p WHERE p.order_id = o.id ORDER BY p.paid_at DESC LIMIT 1) AS paid_via,
       (SELECT n.message    FROM customer_notifications n WHERE n.order_id = o.id ORDER BY n.id DESC LIMIT 1) AS last_msg,
       (SELECT n.created_at FROM customer_notifications n WHERE n.order_id = o.id ORDER BY n.id DESC LIMIT 1) AS last_at
  FROM orders o
  JOIN customers c ON c.id = o.customer_id
  JOIN services  s ON s.id = o.service_id;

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

CREATE OR REPLACE FUNCTION fn_list_services()
RETURNS SETOF services
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM services ORDER BY category, name;
$$;

CREATE OR REPLACE FUNCTION fn_order_history(p_order INT)
RETURNS TABLE (old_status VARCHAR, new_status VARCHAR, changed_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT l.old_status, l.new_status, l.changed_at
    FROM order_status_log l
   WHERE l.order_id = p_order
   ORDER BY l.changed_at, l.id;
$$;

CREATE OR REPLACE FUNCTION fn_order_payments(p_order INT)
RETURNS TABLE (id INT, amount NUMERIC, method VARCHAR, kind VARCHAR, note VARCHAR,
               received_by_name VARCHAR, paid_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT p.id, p.amount, p.method, p.kind, p.note, u.name, p.paid_at
    FROM payments p LEFT JOIN users u ON u.id = p.received_by
   WHERE p.order_id = p_order
   ORDER BY p.paid_at, p.id;
$$;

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

-- ---------------- accounts ----------------
CREATE OR REPLACE FUNCTION fn_user_count()
RETURNS BIGINT
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT COUNT(*) FROM users;
$$;

CREATE OR REPLACE FUNCTION fn_list_users()
RETURNS TABLE (id INT, name VARCHAR, email VARCHAR, role VARCHAR)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT id, name, email, role FROM users ORDER BY id;
$$;

CREATE OR REPLACE FUNCTION fn_session_ok(p_type TEXT, p_id INT, p_name TEXT)
RETURNS BOOLEAN
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT CASE WHEN p_type = 'staff' THEN EXISTS (SELECT 1 FROM users WHERE id = p_id AND name = p_name)
              ELSE EXISTS (SELECT 1 FROM customers WHERE id = p_id AND name = p_name) END;
$$;

-- ---------------- orders ----------------
CREATE OR REPLACE FUNCTION fn_get_order(p_id INT)
RETURNS SETOF v_order_detail
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM v_order_detail WHERE id = p_id;
$$;

CREATE OR REPLACE FUNCTION fn_order_by_ref(p_ref TEXT, p_customer INT DEFAULT NULL)
RETURNS SETOF v_order_detail
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM v_order_detail
   WHERE ref = upper(TRIM(p_ref)) AND (p_customer IS NULL OR customer_id = p_customer);
$$;

CREATE OR REPLACE FUNCTION fn_customer_orders(p_customer INT)
RETURNS SETOF v_order_detail
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM v_order_detail WHERE customer_id = p_customer ORDER BY id DESC;
$$;

CREATE OR REPLACE FUNCTION fn_search_orders(
  p_search TEXT DEFAULT NULL, p_status TEXT DEFAULT NULL, p_unpaid BOOLEAN DEFAULT FALSE,
  p_limit INT DEFAULT 25, p_offset INT DEFAULT 0)
RETURNS SETOF v_order_detail
LANGUAGE plpgsql STABLE SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_q     TEXT := NULLIF(TRIM(p_search), '');
  v_where TEXT := 'TRUE';
  v_ref   TEXT;
  v_ids   INT[];
BEGIN
  IF v_q IS NOT NULL THEN
    IF v_q ~* '^(BLS-?)?[0-9]{1,9}$' THEN
      v_ref := regexp_replace(v_q, '[^0-9]', '', 'g');
      v_ref := 'BLS-' || CASE WHEN length(v_ref) < 4 THEN LPAD(v_ref, 4, '0') ELSE v_ref END;
    END IF;

    IF v_ref IS NULL OR v_q ~ '^[0-9]{4,}$' THEN
      SELECT COALESCE(array_agg(c.id), '{}') INTO v_ids
        FROM customers c WHERE c.name ILIKE '%' || v_q || '%' OR c.phone ILIKE '%' || v_q || '%';
    END IF;
    v_where := v_where || CASE
      WHEN v_ref IS NOT NULL AND v_ids IS NOT NULL THEN ' AND (ref = $1 OR customer_id = ANY($2))'
      WHEN v_ref IS NOT NULL                       THEN ' AND ref = $1'
      ELSE ' AND customer_id = ANY($2)' END;
  END IF;
  IF NULLIF(p_status, '') IS NOT NULL THEN v_where := v_where || ' AND status = $3'; END IF;
  IF p_unpaid THEN v_where := v_where || ' AND paid < total'; END IF;

  RETURN QUERY EXECUTE 'SELECT * FROM v_order_detail WHERE ' || v_where || ' ORDER BY id DESC LIMIT $4 OFFSET $5'
    USING v_ref, v_ids, p_status, p_limit, p_offset;
END
$$;

CREATE OR REPLACE FUNCTION fn_open_orders(p_limit INT DEFAULT 100)
RETURNS SETOF v_order_detail
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM v_order_detail WHERE status <> 'Claimed' ORDER BY id DESC LIMIT p_limit;
$$;

CREATE OR REPLACE FUNCTION fn_unpaid_total()
RETURNS NUMERIC
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT COALESCE(SUM(total - paid), 0) FROM orders WHERE paid < total;
$$;

CREATE OR REPLACE FUNCTION fn_unpaid_orders(p_limit INT DEFAULT NULL)
RETURNS TABLE (id INT, ref VARCHAR, customer VARCHAR, phone VARCHAR, status VARCHAR, total NUMERIC, paid NUMERIC, balance NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT o.id, o.ref, c.name, c.phone, o.status, o.total, o.paid, o.total - o.paid
    FROM orders o JOIN customers c ON c.id = o.customer_id
   WHERE o.paid < o.total
   ORDER BY o.id DESC
   LIMIT p_limit;
$$;

CREATE OR REPLACE FUNCTION fn_unclaimed_orders()
RETURNS TABLE (id INT, ref VARCHAR, customer VARCHAR, phone VARCHAR, balance NUMERIC, days_waiting INT, flagged BOOLEAN)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT o.id, o.ref, c.name, c.phone, o.total - o.paid,
         CURRENT_DATE - COALESCE(o.ready_at, o.created_at)::date,
         CURRENT_DATE - COALESCE(o.ready_at, o.created_at)::date >= 3
    FROM orders o JOIN customers c ON c.id = o.customer_id
   WHERE o.status = 'Ready for Pickup'
   ORDER BY 6 DESC, o.id;
$$;

-- ---------------- customers ----------------
CREATE OR REPLACE FUNCTION fn_find_customers(p_q TEXT, p_limit INT DEFAULT 10)
RETURNS SETOF VARCHAR
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT DISTINCT name FROM customers
   WHERE length(TRIM(p_q)) >= 2 AND name ILIKE '%' || TRIM(p_q) || '%'
   ORDER BY name LIMIT p_limit;
$$;

CREATE OR REPLACE FUNCTION fn_customer_by_name(p_name TEXT)
RETURNS SETOF customers
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT * FROM customers WHERE lower(name) = lower(TRIM(p_name)) ORDER BY id LIMIT 1;
$$;

CREATE OR REPLACE FUNCTION fn_customer_monthly(p_customer INT)
RETURNS TABLE (ym TEXT, n BIGINT, amt NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT to_char(created_at, 'YYYY-MM'), COUNT(*), COALESCE(SUM(total), 0)
    FROM orders
   WHERE customer_id = p_customer AND created_at >= date_trunc('month', CURRENT_DATE) - INTERVAL '5 months'
   GROUP BY 1;
$$;

CREATE OR REPLACE FUNCTION fn_customer_reviews(p_customer INT)
RETURNS TABLE (order_id INT, rating SMALLINT, comment VARCHAR)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT order_id, rating, comment FROM customer_reviews WHERE customer_id = p_customer;
$$;

CREATE OR REPLACE FUNCTION fn_customer_notifications(p_customer INT, p_limit INT DEFAULT 8)
RETURNS TABLE (id INT, message TEXT, is_read BOOLEAN, created_at TIMESTAMP, ref VARCHAR)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT n.id, n.message, n.is_read, n.created_at, o.ref
    FROM customer_notifications n LEFT JOIN orders o ON o.id = n.order_id
   WHERE n.customer_id = p_customer ORDER BY n.id DESC LIMIT p_limit;
$$;

CREATE OR REPLACE FUNCTION fn_unread_count(p_customer INT)
RETURNS BIGINT
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT COUNT(*) FROM customer_notifications WHERE customer_id = p_customer AND NOT is_read;
$$;

CREATE OR REPLACE FUNCTION fn_order_notifications(p_order INT, p_customer INT)
RETURNS TABLE (message TEXT, created_at TIMESTAMP)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT message, created_at FROM customer_notifications
   WHERE order_id = p_order AND customer_id = p_customer ORDER BY id DESC;
$$;

-- ---------------- reviews, stock, sales ----------------
CREATE OR REPLACE FUNCTION fn_review_summary()
RETURNS TABLE (avg_rating NUMERIC, n BIGINT)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT COALESCE(ROUND(AVG(rating), 1), 0), COUNT(*) FROM customer_reviews;
$$;

CREATE OR REPLACE FUNCTION fn_latest_reviews(p_limit INT DEFAULT 4)
RETURNS TABLE (rating SMALLINT, comment VARCHAR, created_at TIMESTAMP, customer VARCHAR, ref VARCHAR)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT r.rating, r.comment, r.created_at, c.name, o.ref
    FROM customer_reviews r JOIN orders o ON o.id = r.order_id JOIN customers c ON c.id = o.customer_id
   ORDER BY r.created_at DESC LIMIT p_limit;
$$;

CREATE OR REPLACE FUNCTION fn_recent_movements(p_limit INT DEFAULT 10)
RETURNS TABLE (qty_change NUMERIC, reason VARCHAR, created_at TIMESTAMP, name VARCHAR, unit VARCHAR, staff VARCHAR)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT m.qty_change, m.reason, m.created_at, i.name, i.unit, u.name
    FROM stock_movements m JOIN inventory i ON i.id = m.item_id LEFT JOIN users u ON u.id = m.created_by
   ORDER BY m.id DESC LIMIT p_limit;
$$;

CREATE OR REPLACE FUNCTION fn_sales_summary()
RETURNS TABLE (today NUMERIC, week NUMERIC, month NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE paid_at >= CURRENT_DATE),
         (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE paid_at >= date_trunc('week', CURRENT_DATE)),
         (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE paid_at >= date_trunc('month', CURRENT_DATE));
$$;

CREATE OR REPLACE FUNCTION fn_sales_by_method(p_from DATE, p_to DATE)
RETURNS TABLE (method VARCHAR, n BIGINT, total NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT method, COUNT(*), SUM(amount) FROM payments
   WHERE paid_at >= p_from AND paid_at < p_to + 1
   GROUP BY method ORDER BY 3 DESC;
$$;

CREATE OR REPLACE FUNCTION fn_daily_sales()
RETURNS TABLE (sale_date DATE, payments BIGINT, collected NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT date_trunc('day', paid_at)::date, COUNT(*), SUM(amount)
    FROM payments WHERE paid_at >= date_trunc('day', CURRENT_DATE) - INTERVAL '29 days'
   GROUP BY 1 ORDER BY 1 DESC;
$$;

CREATE OR REPLACE FUNCTION fn_weekly_sales()
RETURNS TABLE (week_start DATE, payments BIGINT, collected NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT date_trunc('week', paid_at)::date, COUNT(*), SUM(amount)
    FROM payments WHERE paid_at >= date_trunc('week', CURRENT_DATE) - INTERVAL '11 weeks'
   GROUP BY 1 ORDER BY 1 DESC;
$$;

CREATE OR REPLACE FUNCTION fn_monthly_sales()
RETURNS TABLE (month_start DATE, payments BIGINT, collected NUMERIC)
LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT date_trunc('month', paid_at)::date, COUNT(*), SUM(amount)
    FROM payments WHERE paid_at >= date_trunc('month', CURRENT_DATE) - INTERVAL '11 months'
   GROUP BY 1 ORDER BY 1 DESC;
$$;