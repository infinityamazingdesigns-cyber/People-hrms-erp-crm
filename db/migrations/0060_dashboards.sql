-- Each login's own preferences (dashboard cards and order …): one row per login and key.
CREATE TABLE IF NOT EXISTS user_pref (
  user_id INT NOT NULL, k VARCHAR(40) NOT NULL, v TEXT NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, k)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
