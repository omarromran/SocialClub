-- Idempotent moderation migration for installations created before the
-- moderation columns/tables were added to database/schema.sql.
DROP PROCEDURE IF EXISTS apply_admin_moderation_migration;
DELIMITER $$
CREATE PROCEDURE apply_admin_moderation_migration()
BEGIN
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'is_removed') THEN
    ALTER TABLE posts ADD COLUMN is_removed TINYINT(1) NOT NULL DEFAULT 0;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'removed_at') THEN
    ALTER TABLE posts ADD COLUMN removed_at DATETIME NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'posts' AND COLUMN_NAME = 'removed_by') THEN
    ALTER TABLE posts ADD COLUMN removed_by INT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comments' AND COLUMN_NAME = 'is_removed') THEN
    ALTER TABLE comments ADD COLUMN is_removed TINYINT(1) NOT NULL DEFAULT 0;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comments' AND COLUMN_NAME = 'removed_at') THEN
    ALTER TABLE comments ADD COLUMN removed_at DATETIME NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'comments' AND COLUMN_NAME = 'removed_by') THEN
    ALTER TABLE comments ADD COLUMN removed_by INT NULL;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reports' AND COLUMN_NAME = 'comment_id') THEN
    ALTER TABLE reports ADD COLUMN comment_id INT NULL;
  END IF;
  ALTER TABLE reports MODIFY COLUMN post_id INT NULL;
  IF NOT EXISTS (SELECT 1 FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'reports' AND CONSTRAINT_NAME = 'fk_reports_comment') THEN
    ALTER TABLE reports ADD CONSTRAINT fk_reports_comment FOREIGN KEY (comment_id) REFERENCES comments(id) ON DELETE CASCADE;
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reports' AND INDEX_NAME = 'uq_report_post_user') THEN
    ALTER TABLE reports ADD UNIQUE KEY uq_report_post_user (reporter_id, post_id);
  END IF;
  IF NOT EXISTS (SELECT 1 FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'reports' AND INDEX_NAME = 'uq_report_comment_user') THEN
    ALTER TABLE reports ADD UNIQUE KEY uq_report_comment_user (reporter_id, comment_id);
  END IF;
  CREATE TABLE IF NOT EXISTS admin_actions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    admin_id INT NOT NULL,
    action VARCHAR(50) NOT NULL,
    target_type VARCHAR(30) NOT NULL,
    target_id INT NOT NULL,
    reason VARCHAR(255) NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES users(id) ON DELETE CASCADE,
    INDEX idx_admin_actions_target (target_type, target_id),
    INDEX idx_admin_actions_created (created_at)
  );
END$$
CALL apply_admin_moderation_migration()$$
DROP PROCEDURE apply_admin_moderation_migration$$
DELIMITER ;
