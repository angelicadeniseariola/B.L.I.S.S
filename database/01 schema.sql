CREATE TABLE IF NOT EXISTS users (
  id         SERIAL PRIMARY KEY,
  name       VARCHAR(100) NOT NULL,
  email      VARCHAR(120) NOT NULL,
  password   VARCHAR(255) NOT NULL,                       
  role       VARCHAR(10)  NOT NULL DEFAULT 'staff' CHECK (role IN ('admin','staff')),
  created_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_users_email ON users (lower(email));

CREATE TABLE IF NOT EXISTS customers (
  id         SERIAL PRIMARY KEY,
  name       VARCHAR(100) NOT NULL,
  phone      VARCHAR(20),
  address    VARCHAR(200),
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customer_accounts (
  id          SERIAL PRIMARY KEY,
  customer_id INT NOT NULL UNIQUE REFERENCES customers(id) ON DELETE CASCADE,
  email       VARCHAR(120) NOT NULL,
  password    VARCHAR(255) NOT NULL,
  created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE UNIQUE INDEX IF NOT EXISTS uq_customer_accounts_email ON customer_accounts (lower(email));

CREATE TABLE IF NOT EXISTS services (
  id       SERIAL PRIMARY KEY,
  name     VARCHAR(80) NOT NULL UNIQUE,
  category VARCHAR(30) NOT NULL DEFAULT 'Laundry',
  price    NUMERIC(10,2) NOT NULL CHECK (price >= 0),
  unit     VARCHAR(10) NOT NULL DEFAULT 'load' CHECK (unit IN ('load','pc','kg'))
);

CREATE TABLE IF NOT EXISTS orders (
  id           SERIAL PRIMARY KEY,
  ref          VARCHAR(20) NOT NULL UNIQUE,
  customer_id  INT NOT NULL REFERENCES customers(id),
  service_id   INT NOT NULL REFERENCES services(id),
  qty          NUMERIC(10,2) NOT NULL CHECK (qty > 0),     
  unit_price   NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (unit_price >= 0),
  extra_charge NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (extra_charge >= 0),
  extra_note   VARCHAR(100),
  total        NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (total >= 0),
  paid         NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (paid >= 0),
  status       VARCHAR(20) NOT NULL DEFAULT 'Received'
               CHECK (status IN ('Received','Washing','Drying','Folding/Pressing','Ready for Pickup','Claimed')),
  fulfillment  VARCHAR(10) NOT NULL DEFAULT 'pickup' CHECK (fulfillment IN ('pickup','delivery')),
  created_at   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ready_at     TIMESTAMP,
  claimed_at   TIMESTAMP,
  delivery_area VARCHAR(20),
  delivery_fee  NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (delivery_fee >= 0),
  same_day      BOOLEAN NOT NULL DEFAULT FALSE,
  pay_pref      VARCHAR(10) NOT NULL DEFAULT 'cash' CHECK (pay_pref IN ('cash','online')),
  pay_reference VARCHAR(40)
);

CREATE TABLE IF NOT EXISTS payments (
  id          SERIAL PRIMARY KEY,
  order_id    INT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  amount      NUMERIC(10,2) NOT NULL CHECK (amount > 0),
  method      VARCHAR(20) NOT NULL DEFAULT 'Cash'
              CHECK (method IN ('Cash','GCash','QRPh','Credit Card','Debit Card','Maya','Bank Transfer','Other')),
  kind        VARCHAR(10) NOT NULL DEFAULT 'payment' CHECK (kind IN ('deposit','payment')),
  note        VARCHAR(100),
  received_by INT REFERENCES users(id) ON DELETE SET NULL,
  paid_at     TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS order_status_log (
  id         SERIAL PRIMARY KEY,
  order_id   INT NOT NULL REFERENCES orders(id) ON DELETE CASCADE,
  old_status VARCHAR(20),
  new_status VARCHAR(20) NOT NULL,
  changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS inventory (
  id            SERIAL PRIMARY KEY,
  name          VARCHAR(80) NOT NULL UNIQUE,
  unit          VARCHAR(15) NOT NULL DEFAULT 'pc',
  stock         NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (stock >= 0),
  reorder_level NUMERIC(10,2) NOT NULL DEFAULT 0 CHECK (reorder_level >= 0),
  updated_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS stock_movements (
  id         SERIAL PRIMARY KEY,
  item_id    INT NOT NULL REFERENCES inventory(id) ON DELETE CASCADE,
  qty_change NUMERIC(10,2) NOT NULL CHECK (qty_change <> 0),
  reason     VARCHAR(12) NOT NULL CHECK (reason IN ('restock','used','adjustment')),
  note       VARCHAR(100),
  created_by INT REFERENCES users(id) ON DELETE SET NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS audit_log (
  id         SERIAL PRIMARY KEY,
  table_name VARCHAR(30) NOT NULL,
  record_id  INT,
  action     VARCHAR(30) NOT NULL,
  old_value  TEXT,
  new_value  TEXT,
  changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS customer_notifications (
  id          SERIAL PRIMARY KEY,
  customer_id INT          NOT NULL REFERENCES customers(id) ON DELETE CASCADE,
  order_id    INT          REFERENCES orders(id) ON DELETE CASCADE,
  message     TEXT         NOT NULL,
  is_read     BOOLEAN      NOT NULL DEFAULT FALSE,
  created_at  TIMESTAMP    NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_cust_notif_lookup
  ON customer_notifications (customer_id, is_read, id DESC);

CREATE TABLE IF NOT EXISTS customer_reviews (
  id          SERIAL PRIMARY KEY,
  order_id    INT          NOT NULL UNIQUE REFERENCES orders(id) ON DELETE CASCADE,  
  customer_id INT          NOT NULL REFERENCES customers(id) ON DELETE CASCADE,
  rating      SMALLINT     NOT NULL CHECK (rating BETWEEN 1 AND 5),
  comment     VARCHAR(500),
  created_at  TIMESTAMP    NOT NULL DEFAULT NOW()
);
CREATE INDEX IF NOT EXISTS idx_cust_reviews_customer ON customer_reviews (customer_id);

INSERT INTO services (name, category, price, unit) VALUES
  ('Wash & Fold',          'Laundry',       60, 'load'),
  ('Wash, Dry & Fold',     'Laundry',      170, 'load'),
  ('Wash Only',            'Laundry',      100, 'load'),
  ('Dry Only',             'Laundry',      100, 'load'),
  ('Handwash',             'Laundry',       25, 'pc'),
  ('Wash by Kilo',         'Laundry',       35, 'kg'),
  ('Comforter / Bedsheet', 'Laundry',      150, 'pc'),
  ('Pressing',             'Laundry',       15, 'pc'),
  ('Dry Cleaning',         'Dry Cleaning', 120, 'pc')
ON CONFLICT (name) DO NOTHING;

INSERT INTO inventory (name, unit, stock, reorder_level) VALUES
  ('Detergent powder',   'kg', 20,  5),
  ('Fabric conditioner', 'L',  10,  3),
  ('Bleach',             'L',  8,   2),
  ('Plastic bags',       'pc', 200, 50),
  ('Laundry tags',       'pc', 300, 100)
ON CONFLICT (name) DO NOTHING;