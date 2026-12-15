-- Interviews: hiring track + named round + length, scored evaluations (points per track, strengths, concerns,
-- entered by HR for an interviewer), Interview / Evaluate tasks per panel member, and "CV shared with another agency".
-- Nothing is deleted: agency lines are switched off with a reason.
ALTER TABLE rc_interview
  ADD COLUMN track VARCHAR(20) NOT NULL DEFAULT '' AFTER round,
  ADD COLUMN round_name VARCHAR(80) NOT NULL DEFAULT '' AFTER track,
  ADD COLUMN mins SMALLINT NOT NULL DEFAULT 45 AFTER at,
  ADD COLUMN updated_at DATETIME NULL;

ALTER TABLE rc_feedback
  ADD COLUMN scores TEXT NULL AFTER verdict,
  ADD COLUMN strengths VARCHAR(500) NOT NULL DEFAULT '' AFTER scores,
  ADD COLUMN concerns VARCHAR(500) NOT NULL DEFAULT '' AFTER strengths,
  ADD COLUMN entered_by INT NULL,
  ADD COLUMN updated_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS rc_iv_task (
  interview_id INT NOT NULL, user_id INT NOT NULL, kind VARCHAR(4) NOT NULL, task_id INT NOT NULL,
  PRIMARY KEY (interview_id, user_id, kind), KEY k_task (task_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rc_agency_share (
  id INT AUTO_INCREMENT PRIMARY KEY, candidate_id INT NOT NULL, agency VARCHAR(60) NOT NULL, shared_on DATE NULL,
  note VARCHAR(300) NOT NULL DEFAULT '', created_by INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  off_at DATETIME NULL, off_by INT NULL, off_reason VARCHAR(200) NOT NULL DEFAULT '',
  KEY k_cand (candidate_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
