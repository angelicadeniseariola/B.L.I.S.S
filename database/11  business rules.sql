CREATE OR REPLACE FUNCTION fn_delivery_fee(
  p_area TEXT, p_qty NUMERIC, p_unit TEXT, p_same_day BOOLEAN DEFAULT FALSE)
RETURNS NUMERIC
LANGUAGE sql IMMUTABLE SET search_path = public AS $$
  SELECT (CASE WHEN COALESCE(p_same_day, FALSE) THEN 50 ELSE 0 END)
       + CASE p_area
           WHEN 'poblacion' THEN CASE WHEN p_unit = 'load' AND p_qty >= 2 THEN 0 ELSE 30 END
           WHEN 'sto_tomas' THEN 50
           WHEN 'outside'   THEN 100
           ELSE 0
         END;
$$;

CREATE OR REPLACE PROCEDURE sp_set_delivery(
  p_order int, p_customer int, p_area varchar, p_fee numeric, p_same_day boolean)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  o      orders%ROWTYPE;
  v_unit TEXT;
  v_area TEXT := NULLIF(TRIM(p_area), '');
  v_same BOOLEAN := COALESCE(p_same_day, FALSE);
  v_fee  NUMERIC;
BEGIN
  IF v_area IS NOT NULL AND v_area NOT IN ('poblacion', 'sto_tomas', 'outside') THEN
    RAISE EXCEPTION 'Choose a valid delivery area.';
  END IF;

  SELECT * INTO o FROM orders WHERE id = p_order AND customer_id = p_customer FOR UPDATE;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Order not found.';
  END IF;
  SELECT unit INTO v_unit FROM services WHERE id = o.service_id;

  IF o.fulfillment <> 'delivery' THEN      
    v_area := NULL; v_same := FALSE; v_fee := 0;
  ELSE
    v_fee := fn_delivery_fee(v_area, o.qty, v_unit, v_same);
  END IF;

  UPDATE orders
     SET delivery_area = v_area,
         delivery_fee  = v_fee,
         same_day      = v_same,
         extra_charge  = GREATEST(0, extra_charge - COALESCE(p_fee, 0)) + v_fee
   WHERE id = p_order;
END $$;


DO $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM pg_constraint WHERE conname = 'orders_qty_max_chk') THEN
    ALTER TABLE orders ADD CONSTRAINT orders_qty_max_chk CHECK (qty <= 100);
  END IF;
END $$;


CREATE OR REPLACE PROCEDURE sp_submit_pay_reference(p_order int, p_customer int, p_ref varchar)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_ref IS NULL
     OR p_ref !~ '^[A-Za-z0-9 -]{6,40}$'
     OR replace(p_ref, ' ', '') !~ '[0-9]{6}'
     OR upper(p_ref) LIKE 'BLS%' THEN
    RAISE EXCEPTION 'Enter the reference number from your GCash or QRPh receipt, not your order number.';
  END IF;
  UPDATE orders SET pay_reference = TRIM(p_ref)
   WHERE id = p_order AND customer_id = p_customer AND pay_pref = 'online' AND total > paid;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'This order is not waiting for an online payment.';
  END IF;
END $$;