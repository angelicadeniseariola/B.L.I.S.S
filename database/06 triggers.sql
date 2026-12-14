CREATE OR REPLACE FUNCTION fn_orders_before() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF TG_OP = 'INSERT' OR NEW.service_id IS DISTINCT FROM OLD.service_id THEN
    SELECT price INTO NEW.unit_price FROM services WHERE id = NEW.service_id;
  END IF;

  NEW.total := ROUND(NEW.unit_price * NEW.qty, 2) + COALESCE(NEW.extra_charge, 0);

  IF TG_OP = 'INSERT' THEN
    NEW.ref := 'BLS-' || CASE WHEN NEW.id < 10000 THEN LPAD(NEW.id::text, 4, '0') ELSE NEW.id::text END;
  END IF;

  IF TG_OP = 'UPDATE' AND NEW.status IS DISTINCT FROM OLD.status AND NEW.total - NEW.paid > 0.005 THEN
    IF NEW.pay_pref = 'online' AND OLD.status = 'Received' THEN
      RAISE EXCEPTION 'This is an online-payment order. Verify and record the payment before moving it forward.';
    END IF;
    IF NEW.fulfillment = 'delivery' AND NEW.status = 'Claimed' THEN
      RAISE EXCEPTION 'Record the payment collected by the rider before marking this order as Delivered.';
    END IF;
  END IF;

  IF NEW.status = 'Ready for Pickup' AND (TG_OP = 'INSERT' OR OLD.status IS DISTINCT FROM NEW.status) THEN
    NEW.ready_at := CURRENT_TIMESTAMP;
  END IF;
  IF NEW.status = 'Claimed' AND (TG_OP = 'INSERT' OR OLD.status IS DISTINCT FROM NEW.status) THEN
    NEW.claimed_at := CURRENT_TIMESTAMP;
  END IF;
  RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_orders_before ON orders;
CREATE TRIGGER trg_orders_before BEFORE INSERT OR UPDATE ON orders
  FOR EACH ROW EXECUTE FUNCTION fn_orders_before();

CREATE OR REPLACE FUNCTION fn_orders_log_status() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF TG_OP = 'INSERT' THEN
    INSERT INTO order_status_log (order_id, old_status, new_status) VALUES (NEW.id, NULL, NEW.status);
  ELSIF OLD.status IS DISTINCT FROM NEW.status THEN
    INSERT INTO order_status_log (order_id, old_status, new_status) VALUES (NEW.id, OLD.status, NEW.status);
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_orders_log_status ON orders;
CREATE TRIGGER trg_orders_log_status AFTER INSERT OR UPDATE OF status ON orders
  FOR EACH ROW EXECUTE FUNCTION fn_orders_log_status();

CREATE OR REPLACE FUNCTION fn_orders_audit_delete() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  INSERT INTO audit_log (table_name, record_id, action, old_value)
  VALUES ('orders', OLD.id, 'delete', OLD.ref || ' | total ' || OLD.total || ' | ' || OLD.status);
  RETURN OLD;
END $$;

DROP TRIGGER IF EXISTS trg_orders_audit_delete ON orders;
CREATE TRIGGER trg_orders_audit_delete AFTER DELETE ON orders
  FOR EACH ROW EXECUTE FUNCTION fn_orders_audit_delete();

CREATE OR REPLACE FUNCTION fn_payments_guard() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE o RECORD;
BEGIN
  SELECT total, paid INTO o FROM orders WHERE id = NEW.order_id FOR UPDATE;
  IF FOUND AND o.paid + NEW.amount > o.total THEN
    RAISE EXCEPTION 'Payment of % is more than the remaining balance of %', NEW.amount, o.total - o.paid;
  END IF;
  RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_payments_guard ON payments;
CREATE TRIGGER trg_payments_guard BEFORE INSERT ON payments
  FOR EACH ROW EXECUTE FUNCTION fn_payments_guard();

CREATE OR REPLACE FUNCTION fn_payments_sync() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE v_new INT; v_old INT;
BEGIN
  IF TG_OP <> 'DELETE' THEN v_new := NEW.order_id; END IF;
  IF TG_OP <> 'INSERT' THEN v_old := OLD.order_id; END IF;

  IF v_new IS NOT NULL THEN
    UPDATE orders SET paid = (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE order_id = v_new)
     WHERE id = v_new;
  END IF;
  IF v_old IS NOT NULL AND v_old IS DISTINCT FROM v_new THEN
    UPDATE orders SET paid = (SELECT COALESCE(SUM(amount), 0) FROM payments WHERE order_id = v_old)
     WHERE id = v_old;
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_payments_sync ON payments;
CREATE TRIGGER trg_payments_sync AFTER INSERT OR UPDATE OR DELETE ON payments
  FOR EACH ROW EXECUTE FUNCTION fn_payments_sync();

CREATE OR REPLACE FUNCTION fn_stock_apply() RETURNS trigger LANGUAGE plpgsql AS $$
DECLARE i RECORD;
BEGIN
  UPDATE inventory SET stock = stock + NEW.qty_change, updated_at = CURRENT_TIMESTAMP
   WHERE id = NEW.item_id
  RETURNING name, stock, reorder_level INTO i;
  IF i.stock <= i.reorder_level THEN
    RAISE NOTICE 'LOW STOCK: % has % left (reorder level %)', i.name, i.stock, i.reorder_level;
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_stock_apply ON stock_movements;
CREATE TRIGGER trg_stock_apply AFTER INSERT ON stock_movements
  FOR EACH ROW EXECUTE FUNCTION fn_stock_apply();

CREATE OR REPLACE FUNCTION fn_services_audit() RETURNS trigger LANGUAGE plpgsql AS $$
BEGIN
  IF OLD.price IS DISTINCT FROM NEW.price THEN
    INSERT INTO audit_log (table_name, record_id, action, old_value, new_value)
    VALUES ('services', NEW.id, 'price change', OLD.price::text, NEW.price::text);
  END IF;
  RETURN NULL;
END $$;

DROP TRIGGER IF EXISTS trg_services_audit ON services;
CREATE TRIGGER trg_services_audit AFTER UPDATE ON services
  FOR EACH ROW EXECUTE FUNCTION fn_services_audit();
  
-- ---------- TRIGGER: order status changed -> notify the customer ----------
CREATE OR REPLACE FUNCTION tf_notify_status() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_del boolean := COALESCE(NEW.fulfillment, 'pickup') = 'delivery';
  v_msg text;
BEGIN
  v_msg := CASE NEW.status
    WHEN 'Received'         THEN 'We received your laundry (' || NEW.ref || ').'
    WHEN 'Washing'          THEN 'Your laundry (' || NEW.ref || ') is now being washed.'
    WHEN 'Drying'           THEN 'Your laundry (' || NEW.ref || ') is now being dried.'
    WHEN 'Folding/Pressing' THEN 'Your laundry (' || NEW.ref || ') is being folded and pressed.'
    WHEN 'Ready for Pickup' THEN CASE WHEN v_del
        THEN 'Your laundry (' || NEW.ref || ') is out for delivery.'
        ELSE 'Good news! Your laundry (' || NEW.ref || ') is ready for pick-up. We are open 7:00 AM to 7:00 PM.' END
    WHEN 'Claimed'          THEN CASE WHEN v_del
        THEN 'Your laundry (' || NEW.ref || ') was delivered. Thank you! Please rate our service.'
        ELSE 'Your laundry (' || NEW.ref || ') was claimed. Thank you! Please rate our service.' END
  END;

  IF v_msg IS NOT NULL THEN
    INSERT INTO customer_notifications (customer_id, order_id, message)
    VALUES (NEW.customer_id, NEW.id, v_msg);
  END IF;
  RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_notify_status ON orders;
CREATE TRIGGER trg_notify_status
  AFTER UPDATE OF status ON orders
  FOR EACH ROW
  WHEN (OLD.status IS DISTINCT FROM NEW.status)
  EXECUTE FUNCTION tf_notify_status();

-- ---------- TRIGGER: payment recorded -> notify the customer ----------
CREATE OR REPLACE FUNCTION tf_notify_payment() RETURNS trigger
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE
  v_cid int;
  v_ref text;
BEGIN
  SELECT customer_id, ref INTO v_cid, v_ref FROM orders WHERE id = NEW.order_id;
  IF FOUND THEN
    INSERT INTO customer_notifications (customer_id, order_id, message)
    VALUES (v_cid, NEW.order_id,
            'Payment of ₱' || to_char(NEW.amount, 'FM999,999,990.00') || ' received for ' || v_ref || '. Thank you!');
  END IF;
  RETURN NEW;
END $$;

DROP TRIGGER IF EXISTS trg_notify_payment ON payments;
CREATE TRIGGER trg_notify_payment
  AFTER INSERT ON payments
  FOR EACH ROW
  EXECUTE FUNCTION tf_notify_payment();