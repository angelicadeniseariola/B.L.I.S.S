BEGIN;
DO $$
DECLARE c0 INT; o0 INT;
BEGIN
  IF (SELECT COUNT(*) FROM orders WHERE status = 'Claimed') >= 990000 THEN
    RAISE NOTICE 'The 1,000,000 orders are already loaded. Skipping.';
    RETURN;
  END IF;

  ALTER TABLE orders   DISABLE TRIGGER USER;
  ALTER TABLE payments DISABLE TRIGGER USER;

  SELECT COALESCE(MAX(id), 0) INTO c0 FROM customers;
  SELECT COALESCE(MAX(id), 0) INTO o0 FROM orders;

  INSERT INTO customers (id, name, phone, address)
  SELECT c0 + g,
         (ARRAY['Maria','Juan','Ana','Jose','Rosa','Pedro','Liza','Mark','Grace','Carlo',
                'Joy','Paolo','Angel','Ramon','Cristina','Miguel','Jenny','Noel','Bea','Rico'])[1 + g % 20]
         || ' ' || chr(65 + (g / 20) % 26) || '. ' ||
         (ARRAY['Santos','Reyes','Cruz','Bautista','Garcia','Mendoza','Torres','Flores','Ramos','Aquino',
                'Castillo','Villanueva','Navarro','Delos Reyes','Manalo','Dimaculangan','Macalalad','Carandang','Malabanan','Lat'])[1 + (g / 520) % 20],
         '09' || LPAD((170000000 + g)::text, 9, '0'),
         'Brgy. ' || (1 + g % 30) || ', Sto. Tomas, Batangas'
    FROM generate_series(1, 20000) AS g;

  WITH s AS (
    SELECT array_agg(id ORDER BY id) AS ids, array_agg(price ORDER BY id) AS prices FROM services
  ), base AS MATERIALIZED (
    SELECT g,
           c0 + 1 + floor(random() * 20000)::int AS customer_id,
           random() AS r_service, 1 + floor(random() * 5)::int AS qty,
           random() AS r_status, random() AS r_deliv,
           LOCALTIMESTAMP - (1000000 - g) * INTERVAL '31.5 seconds' AS created_at   
      FROM generate_series(1, 1000000) AS g
  ), t AS (
    SELECT b.*, s.ids[1 + floor(b.r_service * cardinality(s.ids))::int]    AS service_id,
                s.prices[1 + floor(b.r_service * cardinality(s.ids))::int] AS unit_price,
           CASE WHEN b.g <= 999000     THEN 'Claimed'
                WHEN b.r_status < 0.30 THEN 'Ready for Pickup'
                WHEN b.r_status < 0.45 THEN 'Folding/Pressing'
                WHEN b.r_status < 0.60 THEN 'Drying'
                WHEN b.r_status < 0.80 THEN 'Washing'
                ELSE 'Received' END AS status,
           CASE WHEN b.r_deliv < 0.20 THEN 'delivery' ELSE 'pickup' END AS fulfillment
      FROM base b CROSS JOIN s
  ), u AS (
    SELECT t.*, CASE WHEN fulfillment = 'delivery' THEN 30 ELSE 0 END AS fee FROM t
  )
  INSERT INTO orders (id, ref, customer_id, service_id, qty, unit_price, extra_charge, total, paid, status,
                      fulfillment, delivery_area, delivery_fee, created_at, ready_at, claimed_at)
  SELECT o0 + g,
         'BLS-' || CASE WHEN o0 + g < 10000 THEN LPAD((o0 + g)::text, 4, '0') ELSE (o0 + g)::text END,
         customer_id, service_id, qty, unit_price, fee,
         unit_price * qty + fee,
         CASE WHEN status = 'Claimed' THEN unit_price * qty + fee ELSE 0 END,
         status, fulfillment, CASE WHEN fee > 0 THEN 'poblacion' END, fee, created_at,
         CASE WHEN status IN ('Ready for Pickup','Claimed') THEN LEAST(created_at + INTERVAL '2 days', LOCALTIMESTAMP) END,
         CASE WHEN status = 'Claimed' THEN LEAST(created_at + INTERVAL '3 days', LOCALTIMESTAMP) END
    FROM u;

  INSERT INTO payments (order_id, amount, method, kind, paid_at)
  SELECT id, paid, (ARRAY['Cash','GCash','QRPh','Maya'])[1 + id % 4], 'payment', claimed_at
    FROM orders WHERE id > o0 AND paid > 0;

  PERFORM setval(pg_get_serial_sequence('customers', 'id'), (SELECT MAX(id) FROM customers));
  PERFORM setval(pg_get_serial_sequence('orders', 'id'),    (SELECT MAX(id) FROM orders));

  ALTER TABLE orders   ENABLE TRIGGER USER;
  ALTER TABLE payments ENABLE TRIGGER USER;
END $$;
COMMIT;

ANALYZE;

SELECT 'customers' AS tbl, COUNT(*) AS rows FROM customers
UNION ALL SELECT 'orders',   COUNT(*) FROM orders
UNION ALL SELECT 'payments', COUNT(*) FROM payments;