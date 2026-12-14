-- Price book: a cost-plus price per product, a margin ladder (company → category → branch → customer → branch + customer)
-- with floors, commodity-built costs and a repricing review. Money in minor units (BIGINT), percentages in basis points,
-- recipe quantities in millionths of the commodity's unit. Nothing is deleted; revisions and rate history are append-only.
CREATE TABLE IF NOT EXISTS pb_item (
  id INT AUTO_INCREMENT PRIMARY KEY,
  product_id INT NOT NULL,
  cost BIGINT NOT NULL DEFAULT 0,
  printed BIGINT NOT NULL DEFAULT 0,               -- the list rate when there is no cost + margin
  margin_bps INT NOT NULL DEFAULT 0,
  cost_src VARCHAR(8) NOT NULL DEFAULT 'typed',    -- typed, recipe
  conv BIGINT NOT NULL DEFAULT 0,                  -- conversion / labour per unit (recipe items)
  bought BIGINT NOT NULL DEFAULT 0,                -- bought-out parts per unit (recipe items)
  valid_from DATE NULL,
  note VARCHAR(500) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  off_reason VARCHAR(300) NOT NULL DEFAULT '',
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by INT NULL, updated_at DATETIME NULL,
  UNIQUE KEY uk_product (product_id), KEY k_active (active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pb_rev (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  cost BIGINT NOT NULL DEFAULT 0, printed BIGINT NOT NULL DEFAULT 0, margin_bps INT NOT NULL DEFAULT 0,
  valid_from DATE NULL,
  note VARCHAR(300) NOT NULL DEFAULT '',
  by_user INT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_item (item_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pb_rule (
  id INT AUTO_INCREMENT PRIMARY KEY,
  scope VARCHAR(16) NOT NULL DEFAULT 'global',     -- global, category, branch, customer, branch_customer
  category VARCHAR(80) NOT NULL DEFAULT '',
  branch_id INT NOT NULL DEFAULT 0,
  customer_id INT NOT NULL DEFAULT 0,
  mode VARCHAR(6) NOT NULL DEFAULT 'set',          -- set (absolute margin), delta (+/- on the running margin)
  margin_bps INT NOT NULL DEFAULT 0,
  floor_bps INT NOT NULL DEFAULT 0,                -- the lowest margin a quotation may keep after discount
  note VARCHAR(300) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  off_reason VARCHAR(300) NOT NULL DEFAULT '', off_by INT NULL, off_at DATETIME NULL,
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_scope (scope, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pb_commodity (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  unit VARCHAR(12) NOT NULL DEFAULT 'kg',
  rate BIGINT NOT NULL DEFAULT 0,                  -- per unit
  source VARCHAR(120) NOT NULL DEFAULT '',
  active TINYINT(1) NOT NULL DEFAULT 1,
  off_reason VARCHAR(300) NOT NULL DEFAULT '',
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pb_commodity_rate (
  id INT AUTO_INCREMENT PRIMARY KEY,
  commodity_id INT NOT NULL,
  rate BIGINT NOT NULL,
  source VARCHAR(120) NOT NULL DEFAULT '',
  note VARCHAR(300) NOT NULL DEFAULT '',
  by_user INT NULL, at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY k_com (commodity_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pb_part (
  id INT AUTO_INCREMENT PRIMARY KEY,
  item_id INT NOT NULL,
  commodity_id INT NOT NULL,
  qty_micro BIGINT NOT NULL,                       -- millionths of the commodity's unit per item unit
  wastage_bps INT NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  KEY k_item (item_id), KEY k_com (commodity_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pb_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  by_user INT NULL,
  what VARCHAR(30) NOT NULL,
  ref VARCHAR(60) NOT NULL DEFAULT '',
  note VARCHAR(300) NOT NULL DEFAULT '',
  at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
