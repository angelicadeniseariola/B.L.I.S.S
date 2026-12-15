# B.L.I.S.S.
### Bubbles Laundry Information and Service System

A web-based system for Bubbles Laundry Services (Sto. Tomas City, Batangas). Customers can book orders, track them and pay online. Staff can run the whole laundry workflow, from receiving an order to the customer claiming it.

**PHP 8 · PostgreSQL 13+ · Bootstrap 5**

## Contents
- [Features](#features)
- [Tech stack](#tech-stack)
- [Setup](#setup)
  - [A. Database](#a-database-pgadmin-4)
  - [B. Website](#b-website-xampp)
- [Pages](#pages)
- [Order tracking and claim stub](#order-tracking-and-claim-stub)
- [Forgot password](#forgot-password)
- [Starting over](#starting-over)
- [Database design](#database-design)
- [Before deploying to a real server](#before-deploying-to-a-real-server)

## Features

**Customer**
- Create an account, book an order (pick-up or delivery) and choose cash or online payment
- Delivery fee calculated by area; free in Poblacion for 2 loads or more; same day option available
- Online payment (GCash / QRPh): enter the reference number from the receipt, then the shop confirms it
- Follow an order, receive notifications and rate a completed order
- Forgot password through an email link

**Staff**
- Orders: new orders, payments (deposit or full) and status changes: Received → Washing → Drying → Folding/Pressing → Ready for Pickup → Claimed
- Claim stub with a QR code
- Customer directory and inventory with low-stock alerts

**Admin**
- Everything staff can do, plus services and prices, staff accounts and deleting records
- Sales reports (daily, weekly, monthly, by payment method, by service), unpaid and unclaimed orders, with print and CSV export

**Guest**
- View services and prices, and track an order with the QR code or reference number

## Tech stack
| | |
|---|---|
| Backend | PHP 8 (PDO) |
| Database | PostgreSQL 13 or newer: stored functions, stored procedures, triggers |
| Frontend | Bootstrap 5, Bootstrap Icons, Chart.js, QRCode.js (loaded from CDN) |
| Local server | XAMPP + pgAdmin 4 |

## Setup

### A. Database (pgAdmin 4)

1. In pgAdmin, create a database named **`bliss`** (Databases > Create > Database).
2. Open the **Query Tool** on `bliss` (as `postgres`) and run the files in the `database/` folder **one after another, in this order**.
   Do not skip any file and do not change the order.

| # | File | Purpose | Notes |
|---|---|---|---|
| 0 | `00_fresh_start.sql` | Delete EVERYTHING in the database | Skip this on a brand new database |
| 1 | `01_schema.sql` | Tables and starting data (services, inventory) | |
| 2 | `02_generate_series.sql` | 20,000 customers and 1,000,000 orders (generate_series) | Use one query tab only, takes about 1-3 minutes. Do not press F5 again |
| 3 | `02b_vacuum.sql` | VACUUM ANALYZE for fast reports | Run **one statement at a time** (cannot run inside a transaction) |
| 4 | `03_indexes.sql` | Indexes | |
| 5 | `04_functions.sql` | All SELECTs (data retrieval) | |
| 6 | `05_procedures.sql` | All INSERT / UPDATE / DELETE | |
| 7 | `06_triggers.sql` | Triggers (audit, auto-compute, notifications, stock) | |
| 8 | `11_business_rules.sql` | Delivery fee, quantity limit, payment reference | |
| 9 | `12_password_reset.sql` | Forgot password (reset link table and procedures) | |
| 10 | `13_track_code.sql` | Track code for the claim stub QR | Adds a column to 1M orders, so it takes a few seconds up to a minute |
| 11 | `07_roles.sql` | Roles, GRANT and REVOKE | **Always last** (after 13) |
| 12 | `set_passwords.sql` | Passwords of the `bliss_*` roles | Must match `config/db.local.php` |

3. Check that the data is correct:
   ```sql
   SELECT COUNT(*), MIN(id), MAX(id) FROM orders;   -- 1000000, 1, 1000000
   ```

> **Why is `07_roles.sql` last?** It first removes every GRANT on functions and procedures, then gives back the ones that are needed. Whenever you add a new function or procedure, add its GRANT to `07_roles.sql` and run it again as the last step. Otherwise the website will not have access to that function.

### B. Website (XAMPP)

4. Create `config/db.local.php`. It is listed in `.gitignore`, so it will not be committed. The passwords in `DB_PASSWORDS` must be **exactly the same** as in `set_passwords.sql`.

   ```php
   <?php
   define('DB_HOST', 'localhost');
   define('DB_PORT', '5432');
   define('DB_NAME', 'bliss');
   define('DB_PASSWORDS', [
     'bliss_guest'    => 'change-me',
     'bliss_customer' => 'change-me',
     'bliss_staff'    => 'change-me',
     'bliss_admin'    => 'change-me',
   ]);
   define('STAFF_CODE', 'change-me');
   ```

   | Setting | Purpose |
   |---|---|
   | `DB_PASSWORDS` | The website only needs these four. `bliss_report` is for external reporting tools and is not used by the site |
   | `STAFF_CODE` | Access code a new staff member needs to sign up. If empty, nobody can sign up as staff except the very first account |
   | `RESET_SHOW_LINK` | `true` shows the reset link on screen (demo / localhost). Set it to `false` on a real server |
   | `MAIL_FROM` | From address of the reset email |
   | `PUBLIC_URL` | Web address of the site (e.g. `https://yourdomain.com/bliss`). Used in the reset link and in the claim stub QR. **Required on a real server** |

5. In `php.ini`, enable `extension=pdo_pgsql`, then restart Apache.
6. Copy the project folder to `htdocs/bliss`.
7. Open http://localhost/bliss/auth.php?mode=signup (or `register.php`) and create an account.
   The **very first** account becomes the owner / admin. Staff after that can sign up with the `STAFF_CODE`, or be created by the admin in `register.php`.

## Pages

| Page | Who | Purpose |
|---|---|---|
| `index.php` | Everyone | Landing page: services, prices, location |
| `auth.php` | Everyone | Log in and sign up (Customer or Staff / Admin) |
| `forgot.php`, `reset.php` | Everyone | Forgot password |
| `track.php` | Everyone | Order tracking |
| `account.php`, `pay.php`, `notify.php` | Customer | Book orders, rate, pay online, notifications |
| `dashboard.php`, `orders.php`, `stub.php` | Staff / Admin | Orders, payments, claim stub |
| `manage.php` | Staff / Admin | Customers and inventory. Services and prices are admin only |
| `reports.php`, `register.php` | Admin | Sales reports (print and CSV), staff accounts |

## Order tracking and claim stub
- The claim stub (`stub.php`) has a QR code that opens `track.php?t=<track code>`. The track code is a random 20-character string (`13_track_code.sql`), so unlike the reference number it cannot be guessed.
- If the QR cannot be scanned, a guest can enter the **reference number** and the **last 4 digits of the mobile number**.
- A guest only sees the service and the status. Payment and other details are for the logged-in customer.
- Limits per IP: 30 QR lookups every 5 minutes, and 8 reference lookups every 10 minutes.
- On localhost the QR uses the PC's LAN IP. For a phone to open it, the phone must be on the same Wi-Fi. On a real server, set `PUBLIC_URL`.

## Forgot password
- On the Log in page, click **Forgot password?**, choose Customer or Staff / Admin, and enter the email.
- A link (`reset.php?token=...`) is sent. It is valid for **30 minutes** and can be used only once.
- Only one request per 60 seconds for each email.
- Only the hash (SHA-256) of the token is stored in the database, not the token itself.
- The email is sent with PHP's `mail()`. If there is no mail server (common on XAMPP), the link is written to the Apache `error.log`, or shown on screen when `RESET_SHOW_LINK` is `true`.

## Starting over

| You want to | Run |
|---|---|
| Delete EVERYTHING (including accounts) and repeat the full setup | `00_fresh_start.sql`, then repeat A (steps 1 to 12) |
| Reload only the 1M orders (keep staff/admin accounts, services, inventory) | `02a_reset_orders.sql` > `02_generate_series.sql` > `02b_vacuum.sql` |
| Delete all records but keep tables, functions, triggers, roles | `reset_data.sql`, then create an account again |

Notes about `02a_reset_orders.sql`:
- It also deletes **customers and customer accounts** (only staff/admin accounts are kept) and `password_resets`. So `12_password_reset.sql` must already have been run.
- You do not need to run `13_track_code.sql` again after a reload.

If the database is new, or you changed any function or procedure, run `07_roles.sql` again as the last step.

## Database design
- 1,000,000 orders in the actual table the website uses (`orders`)
- Every SELECT is a function (`fn_...`); every change is a stored procedure (`sp_...`)
- Login roles: `bliss_guest`, `bliss_customer`, `bliss_staff`, `bliss_admin`, `bliss_report` (no superuser, no direct table access). The tables are owned by `bliss_owner` (NOLOGIN).
- Validation on the front end (forms) and on the back end (procedures, triggers, CHECK constraints)
- High availability (primary and standby, manual failover): `database/08_ha_setup.md`
- Demo for the presentation: `database/09_demo.sql`

### Files in `database/`

```
00_fresh_start.sql       02a_reset_orders.sql     05_procedures.sql      09_demo.sql
01_schema.sql            02b_vacuum.sql           06_triggers.sql        11_business_rules.sql
02_generate_series.sql   03_indexes.sql           07_roles.sql           12_password_reset.sql
                         04_functions.sql         08_ha_setup.md         13_track_code.sql
                                                                         reset_data.sql
                                                                         set_passwords.sql
```

`set_passwords.sql` and `config/db.local.php` are in `.gitignore`. If you clone the project on another PC, create your own copy of both.

## Before deploying to a real server
- Change every password in `set_passwords.sql` and `db.local.php`. Do not use the role name as the password.
- Set `RESET_SHOW_LINK` to `false`, and set `PUBLIC_URL` and `MAIL_FROM`.
- Choose a `STAFF_CODE` that is hard to guess.
- Use HTTPS.
- The website needs internet (Bootstrap, icons, charts and the QR code come from a CDN), unless you download them into `assets/`.