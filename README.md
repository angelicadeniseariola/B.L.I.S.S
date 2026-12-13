# B.L.I.S.S. - Bubbles Laundry Information and Service System
PHP 8 + PostgreSQL + Bootstrap 5.

## Run locally (PostgreSQL + pgAdmin 4)
1. In pgAdmin 4, create a database named `bliss`, open its Query Tool, and run `database/schema.sql`.
2. Edit `config/db.php` (host, port, user, password) to match your pgAdmin server.
3. Enable the PHP extension `pdo_pgsql` (in XAMPP: open php.ini, remove the `;` before `extension=pdo_pgsql`, restart Apache).
4. Copy this folder to `htdocs/bliss` and open http://localhost/bliss/register.php to create the first (admin) account, then log in at http://localhost/bliss/auth.php. Later staff accounts are added by the admin under Admin > Accounts.
5. The home page `index.php` is the public landing page (services, prices, location). Customers can track orders without logging in at `track.php`, or sign up at `auth.php?mode=signup` to book orders online.

## Structure
- `config/db.php` - database connection and shared helpers
- `includes/` - shared header and footer
- `assets/` - CSS and JS
- `database/schema.sql` - tables and sample services
- `index.php` - public landing page (home)
- `track.php` - public order tracking
- `auth.php` - log in, sign up and log out (`?mode=signup`, `?a=logout`)
- `account.php` - customer portal; `dashboard.php`, `orders.php`, `manage.php`, `reports.php`, `register.php` (accounts), `stub.php` - staff side