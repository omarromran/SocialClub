CREATE TABLE IF NOT EXISTS api_rate_limits (
  bucket_key VARCHAR(191) PRIMARY KEY,
  window_started_at DATETIME NOT NULL,
  request_count INT UNSIGNED NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS api_request_metrics (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id CHAR(24) NOT NULL,
  method VARCHAR(10) NOT NULL,
  path VARCHAR(255) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  user_id INT NULL,
  status_code SMALLINT UNSIGNED NOT NULL,
  duration_ms DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_api_request_id (request_id),
  INDEX idx_api_metrics_created (created_at),
  INDEX idx_api_metrics_status_created (status_code, created_at),
  INDEX idx_api_metrics_path_created (path, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);
