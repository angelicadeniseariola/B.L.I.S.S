-- 00_fresh_start.sql   (OPTIONAL)
-- Wipes the whole "bliss" database so the other files can be run from zero.
-- WARNING: deletes ALL data (staff accounts, orders, customers...).
-- Use it when the database still has the old 1,000,000 rows mixed in the website tables.
-- Easier alternative: in pgAdmin right-click the database > Delete, then create an empty "bliss" again.

DROP SCHEMA IF EXISTS bulk   CASCADE;
DROP SCHEMA IF EXISTS public CASCADE;
CREATE SCHEMA public;
GRANT ALL   ON SCHEMA public TO postgres;
GRANT USAGE ON SCHEMA public TO PUBLIC;