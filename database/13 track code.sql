ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS track_code varchar(20) NOT NULL
  DEFAULT substr(replace(gen_random_uuid()::text, '-', ''), 1, 20);

CREATE UNIQUE INDEX IF NOT EXISTS orders_track_code_uq ON orders (track_code);

CREATE OR REPLACE FUNCTION fn_ref_by_code(p_code varchar)
RETURNS varchar
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = public, pg_temp
AS $$
  SELECT o.ref::varchar FROM orders o WHERE o.track_code = p_code LIMIT 1
$$;

CREATE OR REPLACE FUNCTION fn_track_code(p_order_id int)
RETURNS varchar
LANGUAGE sql STABLE SECURITY DEFINER
SET search_path = public, pg_temp
AS $$
  SELECT o.track_code FROM orders o WHERE o.id = p_order_id
$$;

ALTER FUNCTION fn_ref_by_code(varchar) OWNER TO bliss_owner;
ALTER FUNCTION fn_track_code(int)      OWNER TO bliss_owner;

REVOKE ALL ON FUNCTION fn_ref_by_code(varchar) FROM PUBLIC;
REVOKE ALL ON FUNCTION fn_track_code(int)      FROM PUBLIC;
GRANT EXECUTE ON FUNCTION fn_ref_by_code(varchar) TO bliss_guest, bliss_customer, bliss_staff, bliss_admin;
GRANT EXECUTE ON FUNCTION fn_track_code(int)      TO bliss_customer, bliss_staff, bliss_admin;