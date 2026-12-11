-- 04_views.sql
-- views used by dashboard.php and reports.php. run after 01 schema and 05 functions.
-- (this replaces the empty "04 functions.sql")

-- items at or below their reorder level
CREATE OR REPLACE VIEW v_low_stock AS
SELECT id, name, unit, stock, reorder_level
  FROM inventory
 WHERE stock <= reorder_level;

-- laundry that is Ready for Pickup and still not claimed.
-- flagged = waiting 3 days or more (change the 3 to whatever the shop wants)
CREATE OR REPLACE VIEW v_unclaimed_orders AS
SELECT o.id, o.ref, c.name AS customer, c.phone,
       o.total, o.paid, o.total - o.paid AS balance,
       COALESCE(o.ready_at, o.created_at) AS ready_at,
       GREATEST(0, CURRENT_DATE - COALESCE(o.ready_at, o.created_at)::date) AS days_waiting,
       (CURRENT_DATE - COALESCE(o.ready_at, o.created_at)::date) >= 3 AS flagged
  FROM orders o
  JOIN customers c ON c.id = o.customer_id
 WHERE o.status = 'Ready for Pickup';

-- orders that still have a balance
CREATE OR REPLACE VIEW v_unpaid_orders AS
SELECT o.id, o.ref, c.name AS customer, c.phone, o.status,
       o.total, o.paid, o.total - o.paid AS balance, o.created_at
  FROM orders o
  JOIN customers c ON c.id = o.customer_id
 WHERE o.total - o.paid > 0.005;

-- money collected per day / week / month (from payments)
CREATE OR REPLACE VIEW v_daily_sales AS
SELECT paid_at::date AS sale_date, COUNT(*) AS payments, SUM(amount) AS collected
  FROM payments
 GROUP BY paid_at::date;

CREATE OR REPLACE VIEW v_weekly_sales AS
SELECT date_trunc('week', paid_at)::date AS week_start, COUNT(*) AS payments, SUM(amount) AS collected
  FROM payments
 GROUP BY date_trunc('week', paid_at)::date;

CREATE OR REPLACE VIEW v_monthly_sales AS
SELECT date_trunc('month', paid_at)::date AS month_start, COUNT(*) AS payments, SUM(amount) AS collected
  FROM payments
 GROUP BY date_trunc('month', paid_at)::date;
