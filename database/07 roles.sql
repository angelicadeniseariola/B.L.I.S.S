-- =====================================================================
-- 07_roles.sql   ROLES, GRANT and REVOKE   (run LAST)
--
--  bliss_app     LOGIN role used by the PHP website. It can use the website
--                tables (schema public) but has NO access at all to schema
--                "bulk", so the 1,000,000 rows can never appear on the site.
--  bliss_admin   demo role: only functions / procedures (everything)
--  bliss_staff   demo role: functions / procedures except the delete ones
--  bliss_report  demo role: read-only functions and report views
--
-- Set the app password on your own machine (do not put it in github), then
-- use bliss_app in config/db.local.php:
--   ALTER ROLE bliss_app PASSWORD 'your_password_here';
-- Safe to re-run (run it again after you add new tables / functions).
-- =====================================================================

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_admin')  THEN CREATE ROLE bliss_admin  NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_staff')  THEN CREATE ROLE bliss_staff  NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_report') THEN CREATE ROLE bliss_report NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_app')    THEN CREATE ROLE bliss_app    LOGIN;   END IF;
END $$;

-- 1) start clean: remove every direct access
REVOKE ALL ON ALL TABLES    IN SCHEMA public FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;
REVOKE EXECUTE ON ALL ROUTINES IN SCHEMA public FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;

-- 2) the 1M rows (schema bulk): nobody but the owner (postgres in pgAdmin)
REVOKE ALL ON SCHEMA bulk                 FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;
REVOKE ALL ON ALL TABLES    IN SCHEMA bulk FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA bulk FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;
REVOKE EXECUTE ON ALL ROUTINES IN SCHEMA bulk FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;

GRANT USAGE ON SCHEMA public TO bliss_admin, bliss_staff, bliss_report, bliss_app;

-- 3) demo roles: functions / procedures only (no table access)
-- admin: everything
GRANT EXECUTE ON ALL ROUTINES IN SCHEMA public TO bliss_admin;

-- staff: everything except the delete procedures
GRANT EXECUTE ON ALL ROUTINES IN SCHEMA public TO bliss_staff;
REVOKE EXECUTE ON PROCEDURE sp_delete_order(INT), sp_delete_customer(INT),
                            sp_delete_service(INT), sp_delete_inventory_item(INT) FROM bliss_staff;

-- report: read-only (no procedures, no login lookups)
GRANT EXECUTE ON ALL ROUTINES IN SCHEMA public TO bliss_report;
REVOKE EXECUTE ON ALL PROCEDURES IN SCHEMA public FROM bliss_report;
REVOKE EXECUTE ON FUNCTION fn_get_user(TEXT), fn_get_customer_account(TEXT) FROM bliss_report;
GRANT SELECT ON v_low_stock, v_unpaid_orders, v_unclaimed_orders,
                v_daily_sales, v_weekly_sales, v_monthly_sales TO bliss_report;

-- 4) the website login: can READ and CALL only. No direct INSERT / UPDATE / DELETE,
--    so every change goes through the stored procedures (SECURITY DEFINER).
GRANT SELECT  ON ALL TABLES   IN SCHEMA public TO bliss_app;
GRANT EXECUTE ON ALL ROUTINES IN SCHEMA public TO bliss_app;

-- demo (see 09_demo.sql):
-- SET ROLE bliss_app;   SELECT COUNT(*) FROM bulk.orders;    -- permission denied for schema bulk
-- SET ROLE bliss_staff; SELECT * FROM orders LIMIT 1;        -- permission denied
-- RESET ROLE;