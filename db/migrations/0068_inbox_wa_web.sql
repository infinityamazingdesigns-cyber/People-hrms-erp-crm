-- Inbox WhatsApp, chat-screen upgrade: what a media message points at (Meta's media id, type, file name — the file itself
-- is never kept; it is fetched from Meta when opened), whether a read receipt went, and each login's saved quick replies.
ALTER TABLE ib_wa_msg ADD COLUMN media_id VARCHAR(80) NOT NULL DEFAULT '' AFTER body,
  ADD COLUMN mime VARCHAR(80) NOT NULL DEFAULT '' AFTER media_id,
  ADD COLUMN fname VARCHAR(160) NOT NULL DEFAULT '' AFTER mime,
  ADD COLUMN read_sent TINYINT NOT NULL DEFAULT 0 AFTER seen;
CREATE TABLE IF NOT EXISTS ib_wa_quick (
  id INT AUTO_INCREMENT PRIMARY KEY, uid INT NOT NULL, shortcut VARCHAR(30) NOT NULL, text VARCHAR(1000) NOT NULL,
  active TINYINT NOT NULL DEFAULT 1, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, updated_at DATETIME NULL,
  KEY k_uid (uid, active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
