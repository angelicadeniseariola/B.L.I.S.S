CREATE OR REPLACE PROCEDURE sp_create_customer(
  p_name VARCHAR, p_phone VARCHAR, p_address VARCHAR, INOUT p_id INT)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_dup INT;
BEGIN
  IF p_name IS NULL OR TRIM(p_name) = '' THEN
    RAISE EXCEPTION 'Customer name is required';
  END IF;
  IF NULLIF(TRIM(p_phone), '') IS NOT NULL AND TRIM(p_phone) !~ '^[0-9 +()-]{7,20}$' THEN
    RAISE EXCEPTION 'Enter a valid mobile number (7 to 20 digits)';
  END IF;

  SELECT id INTO v_dup FROM customers
   WHERE lower(name) = lower(TRIM(p_name))
     AND COALESCE(phone, '') = COALESCE(NULLIF(TRIM(p_phone), ''), '')
   ORDER BY id LIMIT 1;
  IF FOUND THEN
    RAISE EXCEPTION 'Customer "%" already exists (CUS-%). Search for the customer instead of adding again.',
      TRIM(p_name), LPAD(v_dup::text, 4, '0');
  END IF;
  INSERT INTO customers (name, phone, address)
  VALUES (TRIM(p_name), NULLIF(TRIM(p_phone), ''), NULLIF(TRIM(p_address), ''))
  RETURNING id INTO p_id;
END $$;

CREATE OR REPLACE PROCEDURE sp_update_customer(
  p_id INT, p_name VARCHAR, p_phone VARCHAR, p_address VARCHAR)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_dup INT;
BEGIN
  IF p_name IS NULL OR TRIM(p_name) = '' THEN
    RAISE EXCEPTION 'Customer name is required';
  END IF;
  IF NULLIF(TRIM(p_phone), '') IS NOT NULL AND TRIM(p_phone) !~ '^[0-9 +()-]{7,20}$' THEN
    RAISE EXCEPTION 'Enter a valid mobile number (7 to 20 digits)';
  END IF;
  SELECT id INTO v_dup FROM customers
   WHERE id <> p_id AND lower(name) = lower(TRIM(p_name))
     AND COALESCE(phone, '') = COALESCE(NULLIF(TRIM(p_phone), ''), '')
   LIMIT 1;
  IF FOUND THEN
    RAISE EXCEPTION 'Another customer with the same name and phone number already exists (CUS-%).', LPAD(v_dup::text, 4, '0');
  END IF;
  UPDATE customers
     SET name = TRIM(p_name), phone = NULLIF(TRIM(p_phone), ''), address = NULLIF(TRIM(p_address), '')
   WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Customer % not found', p_id;
  END IF;
END $$;

CREATE OR REPLACE PROCEDURE sp_delete_customer(p_id INT)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  DELETE FROM customers WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Customer % not found', p_id;
  END IF;
EXCEPTION
  WHEN foreign_key_violation THEN
    RAISE EXCEPTION 'Cannot delete customer %: the customer still has orders', p_id;
END $$;

CREATE OR REPLACE PROCEDURE sp_register_customer_account(
  p_name VARCHAR, p_phone VARCHAR, p_address VARCHAR,
  p_email VARCHAR, p_password VARCHAR, INOUT p_customer_id INT)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_existing INT;
BEGIN
  IF p_email IS NULL OR p_email NOT LIKE '%_@_%.__%' THEN
    RAISE EXCEPTION 'Please enter a valid email';
  END IF;
  IF p_password IS NULL OR LENGTH(p_password) < 20 THEN
    RAISE EXCEPTION 'Password must be hashed before saving';
  END IF;
  SELECT id INTO v_existing FROM customers
   WHERE lower(name) = lower(TRIM(p_name)) AND phone = NULLIF(TRIM(p_phone), '')
   ORDER BY id LIMIT 1;
  IF v_existing IS NOT NULL THEN
    IF EXISTS (SELECT 1 FROM customer_accounts WHERE customer_id = v_existing) THEN
      RAISE EXCEPTION 'You already have an account. Please log in instead.';
    END IF;
    p_customer_id := v_existing;
  ELSE
    CALL sp_create_customer(p_name, p_phone, p_address, p_customer_id);
  END IF;
  INSERT INTO customer_accounts (customer_id, email, password)
  VALUES (p_customer_id, LOWER(TRIM(p_email)), p_password);
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'Email % is already registered', p_email;
END $$;

CREATE OR REPLACE PROCEDURE sp_register_user(
  p_name VARCHAR, p_email VARCHAR, p_password VARCHAR,
  p_role VARCHAR DEFAULT 'staff')
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_name IS NULL OR TRIM(p_name) = '' THEN
    RAISE EXCEPTION 'Name is required';
  END IF;
  IF p_email IS NULL OR p_email NOT LIKE '%_@_%.__%' THEN
    RAISE EXCEPTION 'Please enter a valid email';
  END IF;
  IF p_password IS NULL OR LENGTH(p_password) < 20 THEN
    RAISE EXCEPTION 'Password must be hashed before saving';
  END IF;
  INSERT INTO users (name, email, password, role)
  VALUES (TRIM(p_name), LOWER(TRIM(p_email)), p_password, p_role);
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'Email % is already registered', p_email;
  WHEN check_violation THEN
    RAISE EXCEPTION 'Role must be admin or staff';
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

-- services
CREATE OR REPLACE PROCEDURE sp_create_service(
  p_name VARCHAR, p_category VARCHAR, p_price NUMERIC, p_unit VARCHAR, INOUT p_id INT)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_name IS NULL OR TRIM(p_name) = '' THEN
    RAISE EXCEPTION 'Service name is required';
  END IF;
  INSERT INTO services (name, category, price, unit)
  VALUES (TRIM(p_name), COALESCE(NULLIF(TRIM(p_category), ''), 'Laundry'), p_price, p_unit)
  RETURNING id INTO p_id;
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'Service % already exists', p_name;
  WHEN check_violation OR not_null_violation THEN
    RAISE EXCEPTION 'Invalid price or unit (unit must be load, pc or kg)';
END $$;

CREATE OR REPLACE PROCEDURE sp_update_service(
  p_id INT, p_name VARCHAR, p_category VARCHAR, p_price NUMERIC, p_unit VARCHAR)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  UPDATE services
     SET name = TRIM(p_name), category = COALESCE(NULLIF(TRIM(p_category), ''), 'Laundry'),
         price = p_price, unit = p_unit
   WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Service % not found', p_id;
  END IF;
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'Service % already exists', p_name;
  WHEN check_violation OR not_null_violation THEN
    RAISE EXCEPTION 'Invalid price or unit (unit must be load, pc or kg)';
END $$;

CREATE OR REPLACE PROCEDURE sp_delete_service(p_id INT)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  DELETE FROM services WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Service % not found', p_id;
  END IF;
EXCEPTION
  WHEN foreign_key_violation THEN
    RAISE EXCEPTION 'Cannot delete service %: it is used by existing orders', p_id;
END $$;

CREATE OR REPLACE PROCEDURE sp_create_order(
  p_customer INT, p_service INT, p_qty NUMERIC, INOUT p_id INT,
  p_fulfillment VARCHAR DEFAULT 'pickup', p_extra NUMERIC DEFAULT 0, p_note VARCHAR DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_qty IS NULL OR p_qty <= 0 THEN
    RAISE EXCEPTION 'Quantity must be greater than 0';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM customers WHERE id = p_customer) THEN
    RAISE EXCEPTION 'Customer % does not exist', p_customer;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM services WHERE id = p_service) THEN
    RAISE EXCEPTION 'Service % does not exist', p_service;
  END IF;
  INSERT INTO orders (ref, customer_id, service_id, qty, extra_charge, extra_note, fulfillment, status)
  VALUES ('TMP', p_customer, p_service, p_qty, COALESCE(p_extra, 0), NULLIF(TRIM(p_note), ''), p_fulfillment, 'Received')
  RETURNING id INTO p_id;
EXCEPTION
  WHEN check_violation THEN
    RAISE EXCEPTION 'Invalid order data: %', SQLERRM;
END $$;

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

CREATE OR REPLACE PROCEDURE sp_update_order_status(p_id INT, p_status VARCHAR)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  UPDATE orders SET status = p_status WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Order % not found', p_id;
  END IF;
EXCEPTION
  WHEN check_violation THEN
    RAISE EXCEPTION 'Invalid status: %', p_status;
END $$;

CREATE OR REPLACE PROCEDURE sp_delete_order(p_id INT)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF EXISTS (SELECT 1 FROM payments WHERE order_id = p_id) THEN
    RAISE EXCEPTION 'Cannot delete order %: it already has payments', p_id;
  END IF;
  DELETE FROM orders WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Order % not found', p_id;
  END IF;
END $$;

CREATE OR REPLACE PROCEDURE sp_record_payment(
  p_order INT, p_amount NUMERIC, p_method VARCHAR DEFAULT 'Cash',
  p_user INT DEFAULT NULL, p_kind VARCHAR DEFAULT 'payment')
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_amount IS NULL OR p_amount <= 0 THEN
    RAISE EXCEPTION 'Amount must be greater than 0';
  END IF;
  IF NOT EXISTS (SELECT 1 FROM orders WHERE id = p_order) THEN
    RAISE EXCEPTION 'Order % not found', p_order;
  END IF;
  INSERT INTO payments (order_id, amount, method, kind, received_by)
  VALUES (p_order, p_amount, p_method, p_kind, p_user);
EXCEPTION
  WHEN check_violation THEN
    RAISE EXCEPTION 'Invalid payment method or type';
END $$;

-- inventory
CREATE OR REPLACE PROCEDURE sp_create_inventory_item(
  p_name VARCHAR, p_unit VARCHAR, p_stock NUMERIC, p_reorder NUMERIC, INOUT p_id INT)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_name IS NULL OR TRIM(p_name) = '' THEN
    RAISE EXCEPTION 'Item name is required';
  END IF;
  INSERT INTO inventory (name, unit, stock, reorder_level)
  VALUES (TRIM(p_name), COALESCE(NULLIF(TRIM(p_unit), ''), 'pc'), COALESCE(p_stock, 0), COALESCE(p_reorder, 0))
  RETURNING id INTO p_id;
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'Item % already exists', p_name;
  WHEN check_violation THEN
    RAISE EXCEPTION 'Stock and reorder level cannot be negative';
END $$;

CREATE OR REPLACE PROCEDURE sp_update_inventory_item(
  p_id INT, p_name VARCHAR, p_unit VARCHAR, p_reorder NUMERIC)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  UPDATE inventory
     SET name = TRIM(p_name), unit = COALESCE(NULLIF(TRIM(p_unit), ''), 'pc'),
         reorder_level = COALESCE(p_reorder, 0), updated_at = CURRENT_TIMESTAMP
   WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Item % not found', p_id;
  END IF;
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'Item % already exists', p_name;
  WHEN check_violation THEN
    RAISE EXCEPTION 'Reorder level cannot be negative';
END $$;

CREATE OR REPLACE PROCEDURE sp_delete_inventory_item(p_id INT)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  DELETE FROM inventory WHERE id = p_id;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Item % not found', p_id;
  END IF;
END $$;

-- stock in / out (restock = +, used = -, adjustment = either)
CREATE OR REPLACE PROCEDURE sp_adjust_stock(
  p_item INT, p_qty NUMERIC, p_reason VARCHAR, p_user INT DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF NOT EXISTS (SELECT 1 FROM inventory WHERE id = p_item) THEN
    RAISE EXCEPTION 'Item % not found', p_item;
  END IF;
  IF p_qty IS NULL OR p_qty = 0 THEN
    RAISE EXCEPTION 'Quantity cannot be 0';
  END IF;
  IF p_reason = 'restock' AND p_qty < 0 THEN
    RAISE EXCEPTION 'Restock quantity must be positive';
  END IF;
  IF p_reason = 'used' AND p_qty > 0 THEN
    RAISE EXCEPTION 'Used quantity must be negative';
  END IF;
  INSERT INTO stock_movements (item_id, qty_change, reason, created_by)
  VALUES (p_item, p_qty, p_reason, p_user);
EXCEPTION
  WHEN check_violation THEN
    RAISE EXCEPTION 'Not enough stock, or invalid reason (restock, used, adjustment)';
END $$;
-- delivery, online payment, notifications, reviews
CREATE OR REPLACE PROCEDURE sp_set_delivery(p_order int, p_customer int, p_area varchar, p_fee numeric, p_same_day boolean)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  UPDATE orders SET delivery_area = p_area, delivery_fee = p_fee, same_day = p_same_day
   WHERE id = p_order AND customer_id = p_customer;
  IF NOT FOUND THEN RAISE EXCEPTION 'Order not found.'; END IF;
END $$;

CREATE OR REPLACE PROCEDURE sp_submit_pay_reference(p_order int, p_customer int, p_ref varchar)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  UPDATE orders SET pay_reference = p_ref
   WHERE id = p_order AND customer_id = p_customer AND pay_pref = 'online' AND total > paid;
  IF NOT FOUND THEN RAISE EXCEPTION 'This order is not waiting for an online payment.'; END IF;
END $$;

CREATE OR REPLACE PROCEDURE sp_set_payment_pref(p_order int, p_customer int, p_pref varchar)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_pref IS NULL OR p_pref NOT IN ('cash', 'online') THEN
    RAISE EXCEPTION 'Choose how you will pay.';
  END IF;
  UPDATE orders SET pay_pref = p_pref WHERE id = p_order AND customer_id = p_customer;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Order not found.';
  END IF;
END $$;

CREATE OR REPLACE PROCEDURE sp_confirm_online_payment(p_order int, p_method varchar, p_staff int, p_start boolean)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE o orders%ROWTYPE; v_bal numeric; v_next text;
BEGIN
  SELECT * INTO o FROM orders WHERE id = p_order FOR UPDATE;
  v_bal := o.total - o.paid;
  IF o.id IS NULL OR o.pay_pref <> 'online' OR o.pay_reference IS NULL OR v_bal <= 0 THEN
    RAISE EXCEPTION 'This order has no online payment waiting for confirmation.';
  END IF;

  CALL sp_record_payment(p_order, v_bal, p_method, p_staff, 'payment'::varchar);

  IF p_start AND o.status = 'Received' THEN
    CALL sp_update_order_status(p_order, 'Washing'::varchar);
    v_next := 'Your laundry is now being washed.';
  ELSIF o.status = 'Received' THEN
    v_next := 'We will start on your laundry soon.';
  ELSE
    v_next := 'We are working on your laundry.';
  END IF;

  INSERT INTO customer_notifications (customer_id, order_id, message)
  VALUES (o.customer_id, o.id, 'Payment confirmed! You paid ₱' || to_char(v_bal, 'FM999999990.00') || ' online for ' || o.ref || '. '
          || v_next || ' Thank you for choosing our service! Tap here to track your laundry and view your claim stub.');
END $$;

CREATE OR REPLACE PROCEDURE sp_reject_online_payment(p_order int)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE o orders%ROWTYPE;
BEGIN
  SELECT * INTO o FROM orders WHERE id = p_order FOR UPDATE;
  IF o.id IS NULL OR o.pay_reference IS NULL OR o.total <= o.paid THEN
    RAISE EXCEPTION 'This order has no online payment waiting for confirmation.';
  END IF;
  UPDATE orders SET pay_reference = NULL WHERE id = p_order;
  INSERT INTO customer_notifications (customer_id, order_id, message)
  VALUES (o.customer_id, o.id, 'We could not verify your payment for ' || o.ref || '. Please check your receipt and send the correct reference number.');
END $$;

CREATE OR REPLACE PROCEDURE sp_mark_notifications_read(p_customer int, p_id int DEFAULT NULL)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  UPDATE customer_notifications
     SET is_read = TRUE
   WHERE customer_id = p_customer
     AND NOT is_read
     AND (p_id IS NULL OR id = p_id);
END $$;

CREATE OR REPLACE PROCEDURE sp_submit_review(p_order int, p_customer int, p_rating int, p_comment varchar)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_status text;
BEGIN
  IF p_rating IS NULL OR p_rating NOT BETWEEN 1 AND 5 THEN
    RAISE EXCEPTION 'Please choose a rating from 1 to 5 stars.';
  END IF;

  SELECT status INTO v_status FROM orders WHERE id = p_order AND customer_id = p_customer;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'Order not found.';
  END IF;
  IF v_status <> 'Claimed' THEN
    RAISE EXCEPTION 'You can review an order once you have received it.';
  END IF;
  IF EXISTS (SELECT 1 FROM customer_reviews WHERE order_id = p_order) THEN
    RAISE EXCEPTION 'You already reviewed this order.';
  END IF;

  INSERT INTO customer_reviews (order_id, customer_id, rating, comment)
  VALUES (p_order, p_customer, p_rating, NULLIF(btrim(p_comment), ''));
END $$;