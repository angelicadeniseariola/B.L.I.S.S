DO $$
DECLARE r TEXT;
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_owner') THEN CREATE ROLE bliss_owner NOLOGIN; END IF;
  FOREACH r IN ARRAY ARRAY['bliss_guest','bliss_customer','bliss_staff','bliss_admin','bliss_report'] LOOP
    IF NOT EXISTS (SELECT 1 FROM pg_roles WHERE rolname = r) THEN EXECUTE format('CREATE ROLE %I', r); END IF;
    EXECUTE format('ALTER ROLE %I LOGIN NOSUPERUSER NOCREATEDB NOCREATEROLE', r);
  END LOOP;
  IF EXISTS (SELECT 1 FROM pg_roles WHERE rolname = 'bliss_app') THEN ALTER ROLE bliss_app NOLOGIN; END IF;  
END $$;

GRANT USAGE, CREATE ON SCHEMA public TO bliss_owner;
DO $$
DECLARE x RECORD;
BEGIN
  FOR x IN SELECT c.relname, c.relkind FROM pg_class c
            WHERE c.relnamespace = 'public'::regnamespace AND c.relkind IN ('r','v') LOOP
    EXECUTE format('ALTER %s public.%I OWNER TO bliss_owner', CASE x.relkind WHEN 'v' THEN 'VIEW' ELSE 'TABLE' END, x.relname);
  END LOOP;
  FOR x IN SELECT p.oid::regprocedure AS sig FROM pg_proc p
            WHERE p.pronamespace = 'public'::regnamespace
              AND NOT EXISTS (SELECT 1 FROM pg_depend d WHERE d.objid = p.oid AND d.deptype = 'e') LOOP  
    EXECUTE format('ALTER ROUTINE %s OWNER TO bliss_owner', x.sig);
  END LOOP;
END $$;

REVOKE ALL ON ALL TABLES    IN SCHEMA public FROM PUBLIC, bliss_guest, bliss_customer, bliss_staff, bliss_admin, bliss_report;
REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM PUBLIC, bliss_guest, bliss_customer, bliss_staff, bliss_admin, bliss_report;
REVOKE EXECUTE ON ALL ROUTINES IN SCHEMA public FROM PUBLIC, bliss_guest, bliss_customer, bliss_staff, bliss_admin, bliss_report;
GRANT EXECUTE ON ALL ROUTINES IN SCHEMA public TO bliss_owner;
GRANT USAGE ON SCHEMA public TO bliss_guest, bliss_customer, bliss_staff, bliss_admin, bliss_report;

GRANT EXECUTE ON FUNCTION fn_list_services(), fn_order_by_ref(TEXT, INT), fn_get_user(TEXT),
  fn_get_customer_account(TEXT), fn_user_count(), fn_password_reset_valid(VARCHAR) TO bliss_guest;
GRANT EXECUTE ON PROCEDURE sp_register_user, sp_register_customer_account, sp_update_password,
  sp_create_password_reset, sp_reset_password TO bliss_guest;

GRANT EXECUTE ON FUNCTION fn_session_ok, fn_list_services(), fn_get_order(INT), fn_order_by_ref(TEXT, INT),
  fn_customer_orders(INT), fn_customer_monthly, fn_customer_reviews, fn_customer_notifications,
  fn_unread_count, fn_order_notifications TO bliss_customer;
GRANT EXECUTE ON PROCEDURE sp_create_order, sp_set_delivery, sp_set_payment_pref, sp_submit_pay_reference,
  sp_submit_review, sp_mark_notifications_read TO bliss_customer;

GRANT EXECUTE ON FUNCTION fn_session_ok, fn_list_services(), fn_get_order(INT), fn_order_by_ref(TEXT, INT),
  fn_search_orders, fn_open_orders, fn_orders_by_status(), fn_unpaid_total(), fn_unclaimed_orders(),
  fn_list_customers, fn_get_customer(INT), fn_find_customers, fn_customer_by_name, fn_list_inventory,
  fn_recent_movements, fn_review_summary(), fn_latest_reviews, fn_order_history, fn_order_payments TO bliss_staff;
GRANT EXECUTE ON PROCEDURE sp_create_customer, sp_update_customer, sp_create_order, sp_update_order,
  sp_update_order_status, sp_record_payment, sp_set_delivery, sp_confirm_online_payment,
  sp_reject_online_payment, sp_create_inventory_item, sp_update_inventory_item, sp_adjust_stock TO bliss_staff;

GRANT bliss_staff TO bliss_admin;
GRANT EXECUTE ON FUNCTION fn_user_count(), fn_list_users(), fn_sales_summary(), fn_sales_by_method,
  fn_sales_by_service, fn_sales_report, fn_daily_sales(), fn_weekly_sales(), fn_monthly_sales(),
  fn_unpaid_orders, fn_dashboard_stats(), fn_stock_movements TO bliss_admin;
GRANT EXECUTE ON PROCEDURE sp_register_user, sp_create_service, sp_update_service, sp_delete_service,
  sp_delete_order, sp_delete_customer, sp_delete_inventory_item TO bliss_admin;

GRANT EXECUTE ON FUNCTION fn_orders_by_status(), fn_sales_summary(), fn_sales_by_method, fn_sales_by_service,
  fn_sales_report, fn_daily_sales(), fn_weekly_sales(), fn_monthly_sales(), fn_unpaid_orders,
  fn_unclaimed_orders(), fn_dashboard_stats(), fn_list_inventory TO bliss_report;

DO $$
BEGIN
  IF to_regprocedure('fn_ref_by_code(varchar)') IS NOT NULL THEN
    GRANT EXECUTE ON FUNCTION fn_ref_by_code(varchar) TO bliss_guest, bliss_customer, bliss_staff, bliss_admin;
  END IF;
  IF to_regprocedure('fn_track_code(int)') IS NOT NULL THEN
    GRANT EXECUTE ON FUNCTION fn_track_code(int) TO bliss_customer, bliss_staff, bliss_admin;
  END IF;
END $$;