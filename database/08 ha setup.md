# 08 - High Availability (primary + standby, streaming replication)

Two PostgreSQL servers on the same PC:

| | Port | Data folder |
|---|---|---|
| Primary | 5432 | `C:\Program Files\PostgreSQL\16\data` (change to your own) |
| Standby | 5433 | `C:\pgdata\standby` |

Run the commands in PowerShell / CMD inside the PostgreSQL `bin` folder
(`C:\Program Files\PostgreSQL\16\bin`). Change the paths and version to match your install.

## 1. Setup the primary

Check the settings (these are already the default in PostgreSQL 16, but show it in the demo):

```sql
SHOW wal_level;        -- replica
SHOW max_wal_senders;  -- 10
SHOW hot_standby;      -- on
```

Create the replication user and a replication slot (so the primary keeps the WAL the standby still needs):

```sql
CREATE ROLE replicator WITH REPLICATION LOGIN PASSWORD 'your_password_here';
SELECT pg_create_physical_replication_slot('standby1_slot');
```

Allow it in `pg_hba.conf` of the primary (add this line if it is not there), then reload:

```
host    replication     replicator      127.0.0.1/32            scram-sha-256
```

```
pg_ctl reload -D "C:\Program Files\PostgreSQL\16\data"
```

## 2. Make the standby (copy of the primary)

```
pg_basebackup -h 127.0.0.1 -p 5432 -U replicator -D "C:\pgdata\standby" -R -X stream -S standby1_slot -P
```

`-R` creates `standby.signal` and the `primary_conninfo` setting for us.

Open `C:\pgdata\standby\postgresql.conf` and change the port, because the copy still has 5432:

```
port = 5433
```

Start the standby:

```
pg_ctl -D "C:\pgdata\standby" -l "C:\pgdata\standby.log" start
```

## 3. Check the replication (screenshots for the documentation)

On the primary (`psql -p 5432 -U postgres -d <dbname>`):

```sql
SELECT client_addr, state, sent_lsn, replay_lsn, sync_state FROM pg_stat_replication;
-- state should be: streaming

SELECT application_name, pg_wal_lsn_diff(sent_lsn, replay_lsn) AS lag_bytes, replay_lag
FROM pg_stat_replication;
```

On the standby (`psql -p 5433 -U postgres -d <dbname>`):

```sql
SELECT pg_is_in_recovery();        -- true = standby
SELECT COUNT(*) FROM bulk.orders;  -- 1,000,000 rows, same as primary
```

Test the sync: add a row on the primary, then read it on the standby.

```sql
-- primary (5432)
CALL sp_create_customer('Replica Test', '0900', 'test', NULL);
-- standby (5433)
SELECT * FROM customers WHERE name = 'Replica Test';
-- standby is read-only, this must fail:
INSERT INTO customers (name) VALUES ('x');   -- ERROR: cannot execute INSERT in a read-only transaction
```

## 4. Simulate the failure of the primary

Stop the primary like it crashed:

```
pg_ctl -D "C:\Program Files\PostgreSQL\16\data" stop -m immediate
```

(if it runs as a Windows service, you can also stop it in `services.msc`)

Show that the web app can't connect anymore (refresh the page, screenshot the error).

## 5. Promote the standby

```
pg_ctl promote -D "C:\pgdata\standby"
```

or in SQL on the standby: `SELECT pg_promote();`

```sql
SELECT pg_is_in_recovery();   -- false = this is now the primary
CALL sp_create_customer('After Failover', '0901', 'test', NULL);   -- writing works now
```

## 6. Restore the app connection

Change the port in `config/db.local.php` from `5432` to `5433`, then refresh the website. The pages work again with all the data.

Optional (the app tries both servers by itself): put both ports in the connection string.

```php
$dsn = "pgsql:host=127.0.0.1,127.0.0.1;port=5432,5433;dbname=YOUR_DB;target_session_attrs=read-write";
```

`read-write` makes it skip the standby while it is still read-only, so the app goes to whichever server accepts writes.

## How to explain it (oral)

- The primary writes every change to the WAL (write-ahead log).
- The standby is connected through streaming replication, it receives the WAL in real time and replays it, so it has a copy of the data (`pg_stat_replication` shows `streaming`).
- The replication slot keeps the WAL on the primary until the standby has received it.
- The standby is read-only (hot standby) while the primary is alive.
- If the primary fails, we promote the standby: it becomes read-write and the app connects to it. This is a manual failover.
- Replication here is asynchronous, so the last few transactions can be lost if the primary dies at the exact moment. Synchronous replication avoids this but makes writes slower.
- The old primary can't just be turned on again, it has to be rebuilt as a new standby with `pg_basebackup`.