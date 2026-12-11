-- 09_users_email_fix.sql
-- The PHP pages (login.php, register.php, inventory.php) use users.email and users.name,
-- but 01 schema created users.username and users.full_name. Run this ONCE on an existing
-- database (as postgres, in pgAdmin's Query Tool). It keeps your existing rows.

BEGIN;

DO $$
BEGIN
  IF EXISTS (SELECT 1 FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = 'users' AND column_name = 'username') THEN
    ALTER TABLE users RENAME COLUMN username TO email;
  END IF;
  IF EXISTS (SELECT 1 FROM information_schema.columns
             WHERE table_schema = 'public' AND table_name = 'users' AND column_name = 'full_name') THEN
    ALTER TABLE users RENAME COLUMN full_name TO name;
  END IF;
END $$;

ALTER TABLE users ALTER COLUMN email TYPE VARCHAR(120);

-- the procedure still pointed at the old column names
DROP PROCEDURE IF EXISTS sp_register_user(VARCHAR, VARCHAR, VARCHAR, VARCHAR);

CREATE PROCEDURE sp_register_user(
  p_email VARCHAR, p_name VARCHAR, p_password VARCHAR,
  p_role VARCHAR DEFAULT 'staff')
LANGUAGE plpgsql SECURITY DEFINER SET search_path = public AS $$
BEGIN
  IF p_email IS NULL OR TRIM(p_email) = '' THEN
    RAISE EXCEPTION 'Email is required';
  END IF;
  IF p_password IS NULL OR LENGTH(p_password) < 20 THEN
    RAISE EXCEPTION 'Password must be hashed before saving';
  END IF;
  INSERT INTO users (email, name, password, role)
  VALUES (LOWER(TRIM(p_email)), TRIM(p_name), p_password, p_role);
EXCEPTION
  WHEN unique_violation THEN
    RAISE EXCEPTION 'Email % is already registered', p_email;
  WHEN check_violation THEN
    RAISE EXCEPTION 'Role must be admin or staff';
END $$;

COMMIT;

-- Old staff rows that used a plain username (like 'admin') cannot log in through the email box.
-- Give them an email, for example:
--   UPDATE users SET email = 'admin@bliss.local' WHERE email = 'admin';
-- Check with:  SELECT id, name, email, role FROM users;
