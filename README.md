# B.L.I.S.S. - Bubbles Laundry Information and Service System
PHP 8 + PostgreSQL + Bootstrap 5.

## Run locally (PostgreSQL + pgAdmin 4)
1. In pgAdmin 4, create a database named `bliss`, open its Query Tool, and run `database/schema.sql`.
2. Edit `config/db.php` (host, port, user, password) to match your pgAdmin server.
3. Enable the PHP extension `pdo_pgsql` (in XAMPP: open php.ini, remove the `;` before `extension=pdo_pgsql`, restart Apache).
4. Copy this folder to `htdocs/bliss` and open http://localhost/bliss/register.php. The first account you register is the admin; later ones are staff.
5. Customers can track orders without logging in at `track.php`.

## Structure
- `config/db.php` - database connection and shared helpers
- `includes/` - shared header and footer
- `assets/` - CSS and JS
- `database/schema.sql` - tables and sample services
- root `.php` files - one page per module
