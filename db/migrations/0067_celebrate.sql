-- Celebration cards: birthday / work anniversary / other cards made by HR, private share links (only a hash of the
-- link is kept), and colleagues' wishes. Nothing is deleted: a card is archived with a reason, a link is withdrawn,
-- a wish is hidden.
CREATE TABLE IF NOT EXISTS cel_card (
  id INT AUTO_INCREMENT PRIMARY KEY,
  occasion VARCHAR(10) NOT NULL,                    -- birthday, work, other
  emp_code VARCHAR(32) NOT NULL DEFAULT '',
  person_name VARCHAR(120) NOT NULL,
  branch_id INT NULL,
  on_day DATE NOT NULL,
  years SMALLINT NOT NULL DEFAULT 0,                -- work anniversary only
  title VARCHAR(80) NOT NULL DEFAULT '',            -- other occasions
  design VARCHAR(16) NOT NULL,
  opening VARCHAR(10) NOT NULL,
  effect VARCHAR(10) NOT NULL,
  message TEXT NOT NULL,
  signed VARCHAR(160) NOT NULL DEFAULT '',
  wishes_open TINYINT(1) NOT NULL DEFAULT 0,
  wishes_till DATE NULL,
  live_key VARCHAR(80) NULL,                        -- one live card per person + occasion + year
  archived_at DATETIME NULL, archived_by INT NULL, archive_reason VARCHAR(255) NOT NULL DEFAULT '',
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_by INT NULL, updated_at DATETIME NULL,
  UNIQUE KEY uk_live (live_key), KEY k_day (on_day)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cel_link (
  id INT AUTO_INCREMENT PRIMARY KEY,
  card_id INT NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires DATE NOT NULL,
  views INT NOT NULL DEFAULT 0,
  withdrawn_at DATETIME NULL, withdrawn_by INT NULL,
  created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_hash (token_hash), KEY k_card (card_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cel_wish (
  id INT AUTO_INCREMENT PRIMARY KEY,
  card_id INT NOT NULL,
  user_id INT NOT NULL,
  author VARCHAR(120) NOT NULL,
  text VARCHAR(300) NOT NULL,
  shown TINYINT(1) NOT NULL DEFAULT 1,
  held TINYINT(1) NOT NULL DEFAULT 0,               -- a flagged word: waits for HR
  decided_by INT NULL, decided_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_one (card_id, user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
