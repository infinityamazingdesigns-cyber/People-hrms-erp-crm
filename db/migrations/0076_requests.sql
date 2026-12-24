-- Request desk: a person asks HR / payroll / IT / admin for something and follows it to an answer. Requests are never
-- deleted; the event log only grows. Teams and categories below are neutral starting points the organisation edits.
CREATE TABLE IF NOT EXISTS rq_team (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  is_hr TINYINT(1) NOT NULL DEFAULT 0,                -- the team a confidential referral goes to
  active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uk_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_member (
  team_id INT NOT NULL, user_id INT NOT NULL,
  is_lead TINYINT(1) NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (team_id, user_id), KEY k_user (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_category (
  id INT AUTO_INCREMENT PRIMARY KEY,
  parent_id INT NULL,                                 -- null = category, else a topic inside it
  name VARCHAR(80) NOT NULL,
  team_id INT NULL,                                   -- categories only
  pay_only TINYINT(1) NOT NULL DEFAULT 0,             -- handled only by people who may see pay
  always_conf TINYINT(1) NOT NULL DEFAULT 0,          -- every request in it is confidential
  go_module VARCHAR(20) NOT NULL DEFAULT '',          -- a topic that has its own screen: no request is made
  sort INT NOT NULL DEFAULT 0, active TINYINT(1) NOT NULL DEFAULT 1,
  KEY k_parent (parent_id, sort)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_ticket (
  id INT AUTO_INCREMENT PRIMARY KEY,
  ref VARCHAR(24) NOT NULL, req_key CHAR(24) NULL,    -- req_key: a double tap returns the same request
  emp_id INT NULL, for_user INT NULL, raised_by INT NOT NULL, branch_id INT NULL,
  category_id INT NOT NULL, topic_id INT NULL, team_id INT NOT NULL, assignee_id INT NULL,
  subject VARCHAR(160) NOT NULL, body TEXT NOT NULL,
  priority VARCHAR(10) NOT NULL DEFAULT 'medium', status VARCHAR(20) NOT NULL DEFAULT 'new',
  confidential TINYINT(1) NOT NULL DEFAULT 0, referred TINYINT(1) NOT NULL DEFAULT 0,
  solution TEXT NULL, solved_at DATETIME NULL, closed_at DATETIME NULL, closed_how VARCHAR(12) NOT NULL DEFAULT '',
  reopen_n INT NOT NULL DEFAULT 0, rating TINYINT NULL, rating_note VARCHAR(500) NOT NULL DEFAULT '',
  clock_from DATETIME NOT NULL, paused_at DATETIME NULL, paused_min INT NOT NULL DEFAULT 0,
  answer_due DATETIME NULL, answered_at DATETIME NULL, solve_due DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY uk_ref (ref), UNIQUE KEY uk_key (raised_by, req_key),
  KEY k_team (team_id, status), KEY k_emp (emp_id), KEY k_user (for_user), KEY k_status (status, solve_due)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_event (
  id INT AUTO_INCREMENT PRIMARY KEY, ticket_id INT NOT NULL,
  by_user INT NULL, kind VARCHAR(16) NOT NULL,
  from_status VARCHAR(20) NOT NULL DEFAULT '', to_status VARCHAR(20) NOT NULL DEFAULT '',
  note TEXT NOT NULL, internal TINYINT(1) NOT NULL DEFAULT 0, at DATETIME NOT NULL,
  KEY k_ticket (ticket_id, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_file (
  id INT AUTO_INCREMENT PRIMARY KEY, ticket_id INT NOT NULL, event_id INT NOT NULL,
  name VARCHAR(120) NOT NULL, mime VARCHAR(40) NOT NULL, size INT NOT NULL, data LONGBLOB NOT NULL,
  KEY k_ticket (ticket_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_solution (
  id INT AUTO_INCREMENT PRIMARY KEY, category_id INT NULL,
  title VARCHAR(160) NOT NULL, body TEXT NOT NULL, uses INT NOT NULL DEFAULT 0,
  created_by INT NOT NULL, created_at DATETIME NOT NULL,
  off_by INT NULL, off_at DATETIME NULL, off_reason VARCHAR(300) NOT NULL DEFAULT '',
  KEY k_cat (category_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_link (
  a_id INT NOT NULL, b_id INT NOT NULL, kind VARCHAR(10) NOT NULL DEFAULT 'related', by_user INT NOT NULL, at DATETIME NOT NULL,
  PRIMARY KEY (a_id, b_id), KEY k_b (b_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_mark (                  -- a reminder or escalation step already sent
  ticket_id INT NOT NULL, step VARCHAR(12) NOT NULL, round INT NOT NULL, at DATETIME NOT NULL,
  PRIMARY KEY (ticket_id, step, round)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS rq_seq (fy VARCHAR(8) NOT NULL PRIMARY KEY, n INT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO rq_team (id, name, is_hr) VALUES (1, 'HR', 1), (2, 'Payroll', 0), (3, 'IT', 0), (4, 'Office & facilities', 0), (5, 'Accounts', 0);
INSERT IGNORE INTO rq_category (id, parent_id, name, team_id, pay_only, go_module, sort) VALUES
 (1, NULL, 'HR records & letters', 1, 0, '', 10), (2, NULL, 'Leave & attendance', 1, 0, '', 20), (3, NULL, 'Salary & payslips', 2, 1, '', 30),
 (4, NULL, 'IT & equipment', 3, 0, '', 40), (5, NULL, 'Office & facilities', 4, 0, '', 50), (6, NULL, 'Expenses & payments', 5, 0, '', 60),
 (7, NULL, 'Policy question', 1, 0, '', 70), (8, NULL, 'Workplace concern', 1, 0, '', 80), (9, NULL, 'Something else', 1, 0, '', 90),
 (11, 1, 'Correct my record', NULL, 0, 'profile', 1), (12, 1, 'A letter or certificate', NULL, 0, 'letters', 2), (13, 1, 'Something else about my record', NULL, 0, '', 3),
 (21, 2, 'Apply for leave', NULL, 0, 'leave', 1), (22, 2, 'Correct my attendance', NULL, 0, 'attendance', 2), (23, 2, 'Leave balance looks wrong', NULL, 0, '', 3),
 (31, 3, 'See my payslips', NULL, 0, 'payslips', 1), (32, 3, 'Salary looks wrong', NULL, 0, '', 2), (33, 3, 'Tax or deduction question', NULL, 0, '', 3),
 (41, 4, 'Something I hold is broken or lost', NULL, 0, 'assets', 1), (42, 4, 'Login or password', NULL, 0, '', 2), (43, 4, 'New equipment or software', NULL, 0, '', 3), (44, 4, 'Network or email', NULL, 0, '', 4),
 (51, 5, 'Stationery', NULL, 0, 'stationery', 1), (52, 5, 'Repair or cleaning', NULL, 0, '', 2), (53, 5, 'Seating or access card', NULL, 0, '', 3),
 (61, 6, 'Claim an expense', NULL, 0, 'claims', 1), (62, 6, 'A payment I am waiting for', NULL, 0, '', 2);
UPDATE rq_category SET always_conf = 1 WHERE id = 8;
