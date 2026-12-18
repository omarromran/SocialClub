-- Bring installations created from the original schema up to the
-- recommendation schema used by the application.
DROP PROCEDURE IF EXISTS apply_user_interests_compatibility;
DELIMITER $$
CREATE PROCEDURE apply_user_interests_compatibility()
BEGIN
  IF EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_interests' AND COLUMN_NAME = 'interest'
  ) AND NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_interests' AND COLUMN_NAME = 'topic'
  ) THEN
    ALTER TABLE user_interests CHANGE COLUMN interest topic VARCHAR(50) NOT NULL;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_interests' AND COLUMN_NAME = 'weight'
  ) THEN
    ALTER TABLE user_interests ADD COLUMN weight DECIMAL(8,2) NOT NULL DEFAULT 0 AFTER topic;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_interests' AND COLUMN_NAME = 'updated_at'
  ) THEN
    ALTER TABLE user_interests ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER weight;
  END IF;

  IF NOT EXISTS (
    SELECT 1 FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'user_interests' AND INDEX_NAME = 'idx_interests_user_weight'
  ) THEN
    ALTER TABLE user_interests ADD INDEX idx_interests_user_weight (user_id, weight);
  END IF;
END$$
CALL apply_user_interests_compatibility()$$
DROP PROCEDURE apply_user_interests_compatibility$$
DELIMITER ;
