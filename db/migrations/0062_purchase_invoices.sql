-- Purchase: vendor invoices booked against issued order lines, 3-way match (order rate, accepted quantity), payments.
-- Nothing is deleted: an invoice is cancelled and a payment voided with a reason.
CREATE TABLE IF NOT EXISTS pur_inv (
  id INT AUTO_INCREMENT PRIMARY KEY,
  vendor_id INT NOT NULL,
  branch_id INT NOT NULL,
  inv_no VARCHAR(60) NOT NULL,
  inv_date DATE NOT NULL,
  recv_date DATE NULL,
  sub DECIMAL(16,2) NOT NULL DEFAULT 0,
  tax DECIMAL(16,2) NOT NULL DEFAULT 0,
  round_off DECIMAL(8,2) NOT NULL DEFAULT 0,
  total DECIMAL(16,2) NOT NULL DEFAULT 0,
  pay_days INT NULL,
  due_date DATE NULL,
  small_biz TINYINT(1) NOT NULL DEFAULT 0,          -- the vendor is a small business with a legal credit cap
  match_state VARCHAR(10) NOT NULL DEFAULT 'open',  -- ok, rate, qty, mixed, open
  match_note VARCHAR(400) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'open',       -- open, paid, cancelled
  note VARCHAR(400) NOT NULL DEFAULT '',
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cancel_why VARCHAR(255) NOT NULL DEFAULT '', cancelled_by INT NULL, cancelled_at DATETIME NULL,
  UNIQUE KEY uk_vendor_no (vendor_id, inv_no), KEY k_due (due_date), KEY k_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pur_inv_line (
  id INT AUTO_INCREMENT PRIMARY KEY,
  inv_id INT NOT NULL,
  line_no INT NOT NULL,
  order_id INT NOT NULL,
  order_line_id INT NOT NULL,
  item VARCHAR(255) NOT NULL,
  uom VARCHAR(20) NOT NULL DEFAULT '',
  qty DECIMAL(14,3) NOT NULL,
  rate DECIMAL(14,2) NOT NULL,
  tax_pct DECIMAL(5,2) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  KEY k_inv (inv_id), KEY k_line (order_line_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pur_inv_pay (
  id INT AUTO_INCREMENT PRIMARY KEY,
  inv_id INT NOT NULL,
  d DATE NOT NULL,
  amount DECIMAL(16,2) NOT NULL,
  mode VARCHAR(40) NOT NULL DEFAULT '',
  ref VARCHAR(80) NOT NULL DEFAULT '',
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_by INT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  void_why VARCHAR(255) NOT NULL DEFAULT '', void_by INT NULL, void_at DATETIME NULL,
  KEY k_inv (inv_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
