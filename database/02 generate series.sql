-- =====================================================================
-- 02_generate_series.sql
-- 5,000 customers + 1,000,000 orders + payments using generate_series()
--
-- HIDDEN FROM THE WEBSITE: everything is created in its own schema "bulk"
-- (bulk.customers, bulk.orders, bulk.payments). The website only uses the
-- tables in schema "public", and the app login (bliss_app) has no access
-- to schema "bulk" (see 07_roles.sql). So the 1M rows can only be seen in
-- pgAdmin 4 as postgres.
--
-- Takes about 1-2 minutes. Safe to re-run (loads only once).
-- Run after 01_schema.sql (needs the services table).
-- =====================================================================

CREATE SCHEMA IF NOT EXISTS bulk;

CREATE TABLE IF NOT EXISTS bulk.customers (
  id         INT PRIMARY KEY,
  name       VARCHAR(100) NOT NULL,
  phone      VARCHAR(20),
  address    VARCHAR(200),
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS bulk.orders (
  id           INT PRIMARY KEY,
  ref          VARCHAR(20) NOT NULL,
  customer_id  INT NOT NULL,
  service_id   INT NOT NULL,
  qty          NUMERIC(10,2) NOT NULL CHECK (qty > 0),
  unit_price   NUMERIC(10,2) NOT NULL,
  extra_charge NUMERIC(10,2) NOT NULL DEFAULT 0,
  total        NUMERIC(10,2) NOT NULL,
  paid         NUMERIC(10,2) NOT NULL DEFAULT 0,
  status       VARCHAR(20) NOT NULL
               CHECK (status IN ('Received','Washing','Drying','Folding/Pressing','Ready for Pickup','Claimed')),
  fulfillment  VARCHAR(10) NOT NULL DEFAULT 'pickup' CHECK (fulfillment IN ('pickup','delivery')),
  created_at   TIMESTAMP NOT NULL,
  ready_at     TIMESTAMP,
  claimed_at   TIMESTAMP
);

CREATE TABLE IF NOT EXISTS bulk.payments (
  id       BIGSERIAL PRIMARY KEY,
  order_id INT NOT NULL,
  amount   NUMERIC(10,2) NOT NULL CHECK (amount > 0),
  method   VARCHAR(20) NOT NULL,
  kind     VARCHAR(10) NOT NULL DEFAULT 'payment',
  paid_at  TIMESTAMP NOT NULL
);

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM bulk.orders LIMIT 1) THEN
    RAISE NOTICE 'Bulk data already loaded, skipping.';
    RETURN;
  END IF;

  -- 5,000 customers
  INSERT INTO bulk.customers (id, name, phone, address)
  SELECT g,
         (ARRAY['Maria','Juan','Ana','Jose','Rosa','Pedro','Liza','Mark','Grace','Carlo'])[1 + g % 10]
         || ' ' ||
         (ARRAY['Santos','Reyes','Cruz','Bautista','Garcia','Mendoza','Torres','Flores','Ramos','Aquino'])[1 + (g / 10) % 10],
         '09' || LPAD((170000000 + g)::text, 9, '0'),
         'Brgy. ' || (1 + g % 20) || ', Sto. Tomas, Batangas'
    FROM generate_series(1, 5000) AS g;

  -- 1,000,000 orders (random customer, service, status, date)
  WITH s AS (
    SELECT array_agg(id ORDER BY id) AS ids, array_agg(price ORDER BY id) AS prices FROM public.services
  ), base AS MATERIALIZED (
    SELECT g AS id,
           1 + floor(random() * 5000)::int AS customer_id,
           random() AS r_service,
           1 + floor(random() * 5)::int    AS qty,
           random() AS r_status, random() AS r_date, random() AS r_extra, random() AS r_deliv
      FROM generate_series(1, 1000000) AS g
  ), typed AS (
    SELECT b.id, b.customer_id, b.qty,
           s.ids[1 + floor(b.r_service * cardinality(s.ids))::int]    AS service_id,
           s.prices[1 + floor(b.r_service * cardinality(s.ids))::int] AS unit_price,
           CASE WHEN b.r_extra < 0.10 THEN 20 ELSE 0 END AS extra_charge,
           CASE WHEN b.r_status < 0.90  THEN 'Claimed'
                WHEN b.r_status < 0.93  THEN 'Ready for Pickup'
                WHEN b.r_status < 0.95  THEN 'Folding/Pressing'
                WHEN b.r_status < 0.97  THEN 'Drying'
                WHEN b.r_status < 0.985 THEN 'Washing'
                ELSE 'Received' END AS status,
           CASE WHEN b.r_deliv < 0.20 THEN 'delivery' ELSE 'pickup' END AS fulfillment,
           -- claimed orders are spread over 1 year, unfinished ones are recent
           CASE WHEN b.r_status < 0.90 THEN now() - b.r_date * INTERVAL '365 days'
                ELSE now() - b.r_date * INTERVAL '10 days' END AS created_at
      FROM base b CROSS JOIN s
  )
  INSERT INTO bulk.orders (id, ref, customer_id, service_id, qty, unit_price, extra_charge, total, paid,
                           status, fulfillment, created_at, ready_at, claimed_at)
  SELECT t.id,
         'BLK-' || LPAD(t.id::text, 7, '0'),
         t.customer_id, t.service_id, t.qty, t.unit_price, t.extra_charge,
         ROUND(t.unit_price * t.qty, 2) + t.extra_charge,
         CASE WHEN t.status = 'Claimed' THEN ROUND(t.unit_price * t.qty, 2) + t.extra_charge ELSE 0 END,
         t.status, t.fulfillment, t.created_at,
         CASE WHEN t.status IN ('Ready for Pickup','Claimed') THEN LEAST(t.created_at + INTERVAL '2 days', now()) END,
         CASE WHEN t.status = 'Claimed' THEN LEAST(t.created_at + INTERVAL '3 days', now()) END
    FROM typed t;

  -- payments for the claimed (fully paid) orders
  INSERT INTO bulk.payments (order_id, amount, method, kind, paid_at)
  SELECT o.id, o.paid, (ARRAY['Cash','GCash','Maya'])[1 + o.id % 3], 'payment', o.claimed_at
    FROM bulk.orders o
   WHERE o.paid > 0;
END $$;

-- valid relationships for the generated rows (foreign keys)
DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_bulk_orders_customer') THEN
    ALTER TABLE bulk.orders ADD CONSTRAINT fk_bulk_orders_customer FOREIGN KEY (customer_id) REFERENCES bulk.customers(id);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_bulk_orders_service') THEN
    ALTER TABLE bulk.orders ADD CONSTRAINT fk_bulk_orders_service FOREIGN KEY (service_id) REFERENCES public.services(id);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'fk_bulk_payments_order') THEN
    ALTER TABLE bulk.payments ADD CONSTRAINT fk_bulk_payments_order FOREIGN KEY (order_id) REFERENCES bulk.orders(id);
  END IF;
END $$;

ANALYZE bulk.customers;
ANALYZE bulk.orders;
ANALYZE bulk.payments;

-- ---------------------------------------------------------------------
-- Report functions over the 1M rows (for the pgAdmin demo only)
-- ---------------------------------------------------------------------
CREATE OR REPLACE FUNCTION bulk.fn_orders_by_status()
RETURNS TABLE (status VARCHAR, orders_count BIGINT)
LANGUAGE sql STABLE AS $$
  SELECT o.status, COUNT(*) FROM bulk.orders o GROUP BY o.status ORDER BY 2 DESC;
$$;

CREATE OR REPLACE FUNCTION bulk.fn_sales_report(p_from DATE, p_to DATE)
RETURNS TABLE (sale_date DATE, orders_count BIGINT, total_billed NUMERIC, total_paid NUMERIC)
LANGUAGE sql STABLE AS $$
  SELECT o.created_at::date, COUNT(*), SUM(o.total), SUM(o.paid)
    FROM bulk.orders o
   WHERE o.created_at >= p_from AND o.created_at < p_to + 1
   GROUP BY o.created_at::date
   ORDER BY 1;
$$;

CREATE OR REPLACE FUNCTION bulk.fn_sales_by_service(p_from DATE, p_to DATE)
RETURNS TABLE (service_name VARCHAR, orders_count BIGINT, total_qty NUMERIC, total_billed NUMERIC)
LANGUAGE sql STABLE AS $$
  SELECT s.name, COUNT(*), SUM(o.qty), SUM(o.total)
    FROM bulk.orders o JOIN public.services s ON s.id = o.service_id
   WHERE o.created_at >= p_from AND o.created_at < p_to + 1
   GROUP BY s.name
   ORDER BY 4 DESC;
$$;

-- checks (the last result shows in pgAdmin)
SELECT 'bulk.customers' AS tbl, COUNT(*) AS rows FROM bulk.customers
UNION ALL SELECT 'bulk.orders',   COUNT(*) FROM bulk.orders
UNION ALL SELECT 'bulk.payments', COUNT(*) FROM bulk.payments
UNION ALL SELECT 'public.orders (website)', COUNT(*) FROM public.orders;