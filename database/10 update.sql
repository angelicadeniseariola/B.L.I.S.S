-- 10_update.sql  Run once on your EXISTING database, then run 07_roles.sql again.
ALTER TABLE payments DROP CONSTRAINT IF EXISTS payments_method_check;
ALTER TABLE payments ADD CONSTRAINT payments_method_check
  CHECK (method IN ('Cash','GCash','QRPh','Credit Card','Debit Card','Maya','Bank Transfer','Other'));

DROP PROCEDURE IF EXISTS sp_update_order(INT, INT, NUMERIC, NUMERIC, VARCHAR, VARCHAR);

CREATE OR REPLACE PROCEDURE sp_update_order(
  p_id INT, p_service INT, p_qty NUMERIC, p_extra NUMERIC, p_note VARCHAR, p_fulfillment VARCHAR,
  p_customer INT DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_status VARCHAR;
BEGIN
  SELECT status INTO v_status FROM orders WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Order % not found', p_id;
  END IF;
  IF v_status = 'Claimed' THEN
    RAISE EXCEPTION 'Order % is already claimed and cannot be edited', p_id;
  END IF;
  IF p_qty IS NULL OR p_qty <= 0 THEN
    RAISE EXCEPTION 'Quantity must be greater than 0';
  END IF;
  UPDATE orders
     SET customer_id = COALESCE(p_customer, customer_id), service_id = p_service, qty = p_qty, extra_charge = COALESCE(p_extra, 0),
         extra_note = NULLIF(TRIM(p_note), ''), fulfillment = p_fulfillment
   WHERE id = p_id;
EXCEPTION
  WHEN check_violation THEN
    RAISE EXCEPTION 'Invalid order data: %', SQLERRM;
  WHEN foreign_key_violation THEN
    RAISE EXCEPTION 'Service % does not exist', p_service;
END $$;

CREATE OR REPLACE PROCEDURE sp_update_password(p_type VARCHAR, p_email VARCHAR, p_password VARCHAR)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_password IS NULL OR LENGTH(p_password) < 20 THEN
    RAISE EXCEPTION 'Password must be hashed before saving';
  END IF;
  IF p_type = 'staff' THEN
    UPDATE users SET password = p_password WHERE lower(email) = lower(TRIM(p_email));
  ELSE
    UPDATE customer_accounts SET password = p_password WHERE lower(email) = lower(TRIM(p_email));
  END IF;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Account not found';
  END IF;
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