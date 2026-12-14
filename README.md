# B.L.I.S.S. - Bubbles Laundry Information and Service System
PHP 8 + PostgreSQL + Bootstrap 5.

## Setup (PostgreSQL + pgAdmin 4 + XAMPP)

### A. Database (pgAdmin 4)

1. Sa pgAdmin, gumawa ng database na **`bliss`** (Databases > Create > Database).
2. Buksan ang **Query Tool** sa `bliss` (as `postgres`) at i-run **nang sunod-sunod** ang mga file sa folder na `database/`.
   Huwag laktawan at huwag ibahin ang pagkakasunod-sunod.

| # | File | Gamit | Paalala |
|---|---|---|---|
| 0 | `00_fresh_start.sql` | Burahin ang LAHAT sa database | Kung bago pa lang ang database, laktawan ito |
| 1 | `01_schema.sql` | Tables at starting data (services, inventory) | |
| 2 | `02_generate_series.sql` | 20,000 customers at 1,000,000 orders (generate_series) | Isang query tab lang, mga 1-3 minuto. Huwag pindutin ulit ang F5 |
| 3 | `02b_vacuum.sql` | VACUUM ANALYZE para sa mabilis na reports | I-run nang **isa-isang statement** (hindi puwede sa loob ng transaction) |
| 4 | `03_indexes.sql` | Indexes | |
| 5 | `04_functions.sql` | Lahat ng SELECT (data retrieval) | |
| 6 | `05_procedures.sql` | Lahat ng INSERT / UPDATE / DELETE | |
| 7 | `06_triggers.sql` | Triggers (audit, auto-compute, notifications, stock) | |
| 8 | `11_business_rules.sql` | Delivery fee, qty limit, payment reference, admin guard | |
| 9 | `07_roles.sql` | Roles, GRANT at REVOKE | **Laging huli** (pagkatapos ng 11). I-run ulit kapag may bagong function o procedure |
| 10 | `set_passwords.sql` | Password ng mga bliss_* roles | Kopyahin mula sa `set_passwords.example.sql`; dapat kapareho ng `config/db.local.php` |

3. Tingnan kung tama ang data:
   ```sql
   SELECT COUNT(*), MIN(id), MAX(id) FROM orders;   -- 1000000, 1, 1000000
   ```

### B. Website (XAMPP)

4. Kopyahin ang `config/db.local.example.php` bilang `config/db.local.php` at ilagay ang parehong passwords sa `set_passwords.sql`.
   `DB_NAME` ay `bliss`. Huwag gamitin ang `postgres` bilang login ng website.
5. Sa `php.ini`, i-enable ang `extension=pdo_pgsql`, tapos i-restart ang Apache.
6. Kopyahin ang folder sa `htdocs/bliss`.
7. Buksan ang http://localhost/bliss/auth.php?mode=signup (o `register.php`) at gumawa ng account.
   Ang **pinakaunang** account ay nagiging owner / admin. Ang mga admin pagkatapos nito ay ginagawa lang ng admin sa `register.php`.

## Kung gusto ulit magsimula

| Gusto mo | I-run |
|---|---|
| Burahin ang LAHAT (pati accounts) at ulitin ang buong setup | `00_fresh_start.sql`, tapos ulitin ang A (1 hanggang 10) |
| I-reload lang ang 1M orders (panatilihin ang staff/admin accounts, services, inventory) | `02a_reset_orders.sql` > `02_generate_series.sql` > `02b_vacuum.sql` |
| Burahin ang lahat ng records pero panatilihin ang tables, functions, triggers, roles | `reset_data.sql`, tapos gumawa ulit ng account |

Kung bago ang database o may binago sa functions/procedures, i-run ulit ang `07_roles.sql` bilang huli.

## Database
- 1,000,000 orders sa mismong table na gamit ng website (`orders`)
- Lahat ng SELECT ay functions (`fn_...`); lahat ng pagbabago ay stored procedures (`sp_...`)
- Login roles: `bliss_guest`, `bliss_customer`, `bliss_staff`, `bliss_admin`, `bliss_report` (walang superuser, walang direct table access). Ang may-ari ng tables ay `bliss_owner` (NOLOGIN).
- Validation sa front end (form) at sa back end (procedures, triggers, CHECK constraints)
- High availability (primary at standby, manual failover): `database/08_ha_setup.md`
- Demo para sa presentation: `database/09_demo.sql`

## Mga file sa `database/`

```
00_fresh_start.sql       02a_reset_orders.sql     05_procedures.sql      09_demo.sql
01_schema.sql            02b_vacuum.sql           06_triggers.sql        11_business_rules.sql
02_generate_series.sql   03_indexes.sql           07_roles.sql           reset_data.sql
                         04_functions.sql         08_ha_setup.md         set_passwords.example.sql
```

## Paalala
- Huwag i-commit sa GitHub ang `config/db.local.php` at ang totoong `set_passwords.sql`.
- Kailangan ng internet ang website (Bootstrap, icons, charts at QR code ay galing sa CDN), maliban kung dinownload ang mga ito sa `assets/`.