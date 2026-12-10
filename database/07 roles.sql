-- 07_roles.sql
-- run LAST, after the PHP pages only use functions / procedures
-- set the app password on your own machine, don't put it in github:
--   ALTER ROLE bliss_app PASSWORD '...';

DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_admin')  THEN CREATE ROLE bliss_admin  NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_staff')  THEN CREATE ROLE bliss_staff  NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_report') THEN CREATE ROLE bliss_report NOLOGIN; END IF;
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_app')    THEN CREATE ROLE bliss_app    LOGIN;   END IF;
END $$;

-- remove direct access to tables and sequences
REVOKE ALL ON ALL TABLES    IN SCHEMA public FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM PUBLIC, bliss_admin, bliss_staff, bliss_report, bliss_app;

-- nobody can run functions / procedures unless granted
REVOKE EXECUTE ON ALL ROUTINES IN SCHEMA public FROM PUBLIC;
ALTER DEFAULT PRIVILEGES REVOKE EXECUTE ON ROUTINES FROM PUBLIC;

GRANT USAGE ON SCHEMA public TO bliss_admin, bliss_staff, bliss_report;

-- admin: everything
GRANT EXECUTE ON ALL ROUTINES IN SCHEMA public TO bliss_admin;

-- staff: everything except the delete procedures
GRANT EXECUTE ON ALL ROUTINES IN SCHEMA public TO bliss_staff;
REVOKE EXECUTE ON PROCEDURE sp_delete_order(INT), sp_delete_customer(INT),
                            sp_delete_service(INT), sp_delete_inventory_item(INT) FROM bliss_staff;

-- report: read-only functions (no procedures, no login lookups)
GRANT EXECUTE ON ALL ROUTINES IN SCHEMA public TO bliss_report;
REVOKE EXECUTE ON ALL PROCEDURES IN SCHEMA public FROM bliss_report;
REVOKE EXECUTE ON FUNCTION fn_get_user(TEXT), fn_get_customer_account(TEXT) FROM bliss_report;

-- the web app logs in as bliss_app (role checks of admin/staff pages are done in PHP)
GRANT bliss_admin TO bliss_app;

-- demo:
-- SET ROLE bliss_staff;
-- SELECT * FROM orders LIMIT 1;           -- permission denied
-- SELECT * FROM fn_search_orders('Santos');  -- works
-- CALL sp_delete_order(1);                -- permission denied
-- RESET ROLE;