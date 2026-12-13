-- =====================================================================
-- 09_demo.sql   DEMO FOR THE PRESENTATION  (pgAdmin 4 > Query Tool as postgres)
-- Select ONE block, press F5, screenshot the result.
-- =====================================================================

-- A) the 1,000,000 rows exist (only visible here in pgAdmin)
-- SELECT COUNT(*) AS total_orders FROM bulk.orders;
-- SELECT COUNT(*) AS total_customers FROM bulk.customers;
-- SELECT * FROM bulk.fn_orders_by_status();
-- SELECT * FROM bulk.orders ORDER BY id LIMIT 20;

-- B) ...but the website does not see them
-- SELECT COUNT(*) AS orders_seen_by_website FROM orders;      -- only the real orders
-- SET ROLE bliss_app;
-- SELECT COUNT(*) FROM bulk.orders;                           -- ERROR: permission denied for schema bulk
-- RESET ROLE;

-- C) reports over the 1M rows
-- SELECT * FROM bulk.fn_sales_by_service(CURRENT_DATE - 365, CURRENT_DATE);
-- SELECT * FROM bulk.fn_sales_report(CURRENT_DATE - 30, CURRENT_DATE);

-- D) index before / after  (run the EXPLAIN, screenshot the time, then compare)
--    BEFORE: drop the indexes
-- DROP INDEX IF EXISTS bulk.idx_bulk_orders_status_id, bulk.idx_bulk_orders_customer,
--                      bulk.idx_bulk_customers_name_trgm, bulk.idx_bulk_orders_ready;
-- EXPLAIN ANALYZE SELECT * FROM bulk.orders WHERE status = 'Ready for Pickup' ORDER BY id DESC LIMIT 20;
-- EXPLAIN ANALYZE SELECT * FROM bulk.customers WHERE name ILIKE '%santos%';
-- EXPLAIN ANALYZE SELECT * FROM bulk.orders WHERE customer_id = 100;
--    AFTER: recreate them
-- CREATE INDEX idx_bulk_orders_status_id    ON bulk.orders (status, id DESC);
-- CREATE INDEX idx_bulk_orders_customer     ON bulk.orders (customer_id);
-- CREATE INDEX idx_bulk_customers_name_trgm ON bulk.customers USING gin (name gin_trgm_ops);
-- CREATE INDEX idx_bulk_orders_ready        ON bulk.orders (ready_at) WHERE status = 'Ready for Pickup';
-- ANALYZE;
-- (run the same 3 EXPLAIN ANALYZE again and compare)

-- E) roles (least privilege)
-- SET ROLE bliss_staff;
-- SELECT * FROM orders LIMIT 1;                     -- permission denied
-- SELECT * FROM fn_search_orders('BLS');            -- works
-- CALL sp_delete_order(1);                          -- permission denied
-- RESET ROLE;

-- F) triggers
-- CALL sp_create_customer('Trigger Test', '0900', 'test', NULL);
-- CALL sp_create_order((SELECT MAX(id) FROM customers), 1, 2, NULL);
-- SELECT * FROM orders ORDER BY id DESC LIMIT 1;                -- ref, unit_price, total filled by the trigger
-- CALL sp_update_order_status((SELECT MAX(id) FROM orders), 'Washing');
-- SELECT * FROM order_status_log ORDER BY id DESC LIMIT 5;      -- status change logged
-- CALL sp_record_payment((SELECT MAX(id) FROM orders), 50);     -- orders.paid updated
-- CALL sp_record_payment((SELECT MAX(id) FROM orders), 99999);  -- blocked (more than the balance)