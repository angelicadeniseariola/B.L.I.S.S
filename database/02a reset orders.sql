SELECT COUNT(*) AS orders, MIN(id) AS min_id, MAX(id) AS max_id FROM orders;

TRUNCATE customers, customer_accounts, orders, payments, order_status_log,
         customer_notifications, customer_reviews, audit_log, password_resets
         RESTART IDENTITY CASCADE;