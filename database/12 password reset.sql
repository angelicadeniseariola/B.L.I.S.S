CREATE TABLE IF NOT EXISTS password_resets (
  id           SERIAL PRIMARY KEY,
  account_type VARCHAR(10) NOT NULL CHECK (account_type IN ('staff','customer')),
  email        VARCHAR(120) NOT NULL,
  token_hash   CHAR(64)    NOT NULL UNIQUE,      
  expires_at   TIMESTAMP   NOT NULL,
  created_at   TIMESTAMP   NOT NULL DEFAULT LOCALTIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_pwreset_email ON password_resets (account_type, lower(email));

CREATE OR REPLACE PROCEDURE sp_create_password_reset(
  p_type varchar, p_email varchar, p_token_hash varchar, INOUT p_name varchar)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE v_email varchar;
BEGIN
  p_name := NULL;
  IF p_type = 'staff' THEN
    SELECT name, email INTO p_name, v_email FROM users
     WHERE lower(email) = lower(trim(p_email));
  ELSIF p_type = 'customer' THEN
    SELECT c.name, a.email INTO p_name, v_email
      FROM customer_accounts a JOIN customers c ON c.id = a.customer_id
     WHERE lower(a.email) = lower(trim(p_email));
  ELSE
    RAISE EXCEPTION 'Invalid account type.';
  END IF;
  IF p_name IS NULL THEN RETURN; END IF;

  IF EXISTS (SELECT 1 FROM password_resets
              WHERE account_type = p_type AND lower(email) = lower(v_email)
                AND created_at > LOCALTIMESTAMP - INTERVAL '60 seconds') THEN
    p_name := NULL;
    RETURN;
  END IF;

  DELETE FROM password_resets
   WHERE (account_type = p_type AND lower(email) = lower(v_email))
      OR expires_at < LOCALTIMESTAMP - INTERVAL '1 day';

  INSERT INTO password_resets (account_type, email, token_hash, expires_at)
  VALUES (p_type, v_email, p_token_hash, LOCALTIMESTAMP + INTERVAL '30 minutes');
END $$;

CREATE OR REPLACE FUNCTION fn_password_reset_valid(p_token_hash varchar)
RETURNS boolean LANGUAGE sql STABLE SECURITY DEFINER SET search_path = public AS $$
  SELECT EXISTS (SELECT 1 FROM password_resets
                  WHERE token_hash = p_token_hash AND expires_at > LOCALTIMESTAMP);
$$;

CREATE OR REPLACE PROCEDURE sp_reset_password(p_token_hash varchar, p_password varchar)
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
DECLARE r password_resets%ROWTYPE; n int;
BEGIN
  SELECT * INTO r FROM password_resets
   WHERE token_hash = p_token_hash AND expires_at > LOCALTIMESTAMP FOR UPDATE;
  IF NOT FOUND THEN
    RAISE EXCEPTION 'This reset link is invalid or has expired. Please request a new one.';
  END IF;

  IF r.account_type = 'staff' THEN
    UPDATE users SET password = p_password WHERE lower(email) = lower(r.email);
  ELSE
    UPDATE customer_accounts SET password = p_password WHERE lower(email) = lower(r.email);
  END IF;
  GET DIAGNOSTICS n = ROW_COUNT;
  IF n = 0 THEN RAISE EXCEPTION 'Account not found.'; END IF;

  DELETE FROM password_resets WHERE account_type = r.account_type AND lower(email) = lower(r.email);
END $$;