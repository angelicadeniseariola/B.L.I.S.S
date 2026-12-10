-- 02_generate_series.sql
-- 5,000 customers + 1,000,000 orders + payments using generate_series()
-- run after 01_schema.sql (before the triggers/indexes so loading is fast)

BEGIN;

-- triggers off while loading (only matters if you re-run this later)
ALTER TABLE orders   DISABLE TRIGGER USER;
ALTER TABLE payments DISABLE TRIGGER USER;

-- customers
INSERT INTO customers (name, phone, address)
SELECT (ARRAY['Maria','Juan','Ana','Jose','Rosa','Pedro','Liza','Mark','Grace','Carlo'])[1 + g % 10]
       || ' ' ||
       (ARRAY['Santos','Reyes','Cruz','Bautista','Garcia','Mendoza','Torres','Flores','Ramos','Aquino'])[1 + (g / 10) % 10],
       '09' || LPAD((170000000 + g)::text, 9, '0'),
       'Brgy. ' || (1 + g % 20) || ', Sto. Tomas, Batangas'
FROM generate_series(1, 5000) AS g;

-- orders (random customer, service, status, date)
WITH c AS (
  SELECT array_agg(id) AS ids FROM customers
), s AS (
  SELECT array_agg(id ORDER BY id) AS ids, array_agg(price ORDER BY id) AS prices FROM services
), base AS (
  SELECT nextval(pg_get_serial_sequence('orders', 'id'))::int AS id,
         1 + floor(random() * cardinality(c.ids))::int        AS ci,
         1 + floor(random() * cardinality(s.ids))::int        AS si,
         1 + floor(random() * 5)::int                         AS qty,
         random() AS r_status, random() AS r_date, random() AS r_extra, random() AS r_deliv
    FROM generate_series(1, 1000000), c, s
), typed AS (
  SELECT b.id,
         c.ids[b.ci]    AS customer_id,
         s.ids[b.si]    AS service_id,
         b.qty,
         s.prices[b.si] AS unit_price,
         CASE WHEN b.r_extra < 0.10 THEN 20 ELSE 0 END AS extra_charge,
         CASE WHEN b.r_status < 0.90 THEN 'Claimed'
              WHEN b.r_status < 0.93 THEN 'Ready for Pickup'
              WHEN b.r_status < 0.95 THEN 'Folding/Pressing'
              WHEN b.r_status < 0.97 THEN 'Drying'
              WHEN b.r_status < 0.985 THEN 'Washing'
              ELSE 'Received' END AS status,
         CASE WHEN b.r_deliv < 0.20 THEN 'delivery' ELSE 'pickup' END AS fulfillment,
         -- claimed orders are spread over 1 year, unfinished ones are recent
         CASE WHEN b.r_status < 0.90 THEN now() - b.r_date * INTERVAL '365 days'
              ELSE now() - b.r_date * INTERVAL '10 days' END AS created_at
    FROM base b, c, s
)
INSERT INTO orders (id, ref, customer_id, service_id, qty, unit_price, extra_charge, total, paid,
                    status, fulfillment, created_at, ready_at, claimed_at)
SELECT t.id,
       'BLS-' || CASE WHEN t.id < 10000 THEN LPAD(t.id::text, 4, '0') ELSE t.id::text END,
       t.customer_id, t.service_id, t.qty, t.unit_price, t.extra_charge,
       ROUND(t.unit_price * t.qty, 2) + t.extra_charge,
       CASE WHEN t.status = 'Claimed' THEN ROUND(t.unit_price * t.qty, 2) + t.extra_charge ELSE 0 END,
       t.status, t.fulfillment, t.created_at,
       CASE WHEN t.status IN ('Ready for Pickup','Claimed') THEN LEAST(t.created_at + INTERVAL '2 days', now()) END,
       CASE WHEN t.status = 'Claimed' THEN LEAST(t.created_at + INTERVAL '3 days', now()) END
  FROM typed t;

-- payments for the claimed (fully paid) orders
INSERT INTO payments (order_id, amount, method, kind, paid_at)
SELECT o.id, o.paid, (ARRAY['Cash','GCash','Maya'])[1 + o.id % 3], 'payment', o.claimed_at
  FROM orders o
 WHERE o.paid > 0
   AND NOT EXISTS (SELECT 1 FROM payments p WHERE p.order_id = o.id);

ALTER TABLE orders   ENABLE TRIGGER USER;
ALTER TABLE payments ENABLE TRIGGER USER;

COMMIT;

ANALYZE customers;
ANALYZE orders;
ANALYZE payments;

-- checks
SELECT COUNT(*) AS total_orders FROM orders;
SELECT status, COUNT(*) FROM orders GROUP BY status ORDER BY 2 DESC;