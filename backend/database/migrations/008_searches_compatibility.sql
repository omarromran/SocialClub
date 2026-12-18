-- Align legacy search logs with the application column name.
DROP PROCEDURE IF EXISTS apply_searches_compatibility;
DELIMITER $$
CREATE PROCEDURE apply_searches_compatibility()
BEGIN
  IF EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'searches' AND COLUMN_NAME = 'term'
  ) AND NOT EXISTS (
    SELECT 1 FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'searches' AND COLUMN_NAME = 'query'
  ) THEN
    ALTER TABLE searches CHANGE COLUMN term query VARCHAR(100) NOT NULL;
  END IF;
END$$
CALL apply_searches_compatibility()$$
DROP PROCEDURE apply_searches_compatibility$$
DELIMITER ;
