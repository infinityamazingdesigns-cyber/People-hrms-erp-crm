-- Background jobs: one row per job (last run, result, claim), and an append-only log of runs that did something or failed.
CREATE TABLE IF NOT EXISTS job_run (
  job VARCHAR(24) NOT NULL PRIMARY KEY,
  last_at DATETIME NULL,
  last_ok TINYINT(1) NULL,
  last_msg VARCHAR(255) NOT NULL DEFAULT '',
  last_ms INT NOT NULL DEFAULT 0,
  runs INT NOT NULL DEFAULT 0,
  fails INT NOT NULL DEFAULT 0,
  claim_until INT NOT NULL DEFAULT 0,
  next_at INT NOT NULL DEFAULT 0
) DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS job_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  job VARCHAR(24) NOT NULL,
  at DATETIME NOT NULL,
  ok TINYINT(1) NOT NULL,
  msg VARCHAR(255) NOT NULL DEFAULT '',
  ms INT NOT NULL DEFAULT 0,
  via VARCHAR(8) NOT NULL DEFAULT 'page',
  KEY k_job (job, id)
) DEFAULT CHARSET=utf8mb4;
