ALTER TABLE api_request_metrics
  ADD COLUMN trace_id CHAR(32) NULL AFTER request_id,
  ADD COLUMN root_span_id CHAR(16) NULL AFTER trace_id,
  ADD INDEX idx_api_metrics_trace (trace_id);

CREATE TABLE IF NOT EXISTS observability_spans (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trace_id CHAR(32) NOT NULL,
  span_id CHAR(16) NOT NULL,
  parent_span_id CHAR(16) NULL,
  service VARCHAR(80) NOT NULL,
  operation VARCHAR(160) NOT NULL,
  started_at DATETIME(6) NOT NULL,
  duration_ms DECIMAL(12,2) NOT NULL DEFAULT 0,
  status VARCHAR(20) NOT NULL DEFAULT 'ok',
  attributes_json JSON NULL,
  error_type VARCHAR(160) NULL,
  error_message VARCHAR(500) NULL,
  UNIQUE KEY uq_observability_span (trace_id, span_id),
  INDEX idx_observability_spans_trace (trace_id),
  INDEX idx_observability_spans_started (started_at),
  INDEX idx_observability_spans_operation (operation)
);

CREATE TABLE IF NOT EXISTS observability_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  trace_id CHAR(32) NULL,
  span_id CHAR(16) NULL,
  level VARCHAR(20) NOT NULL,
  event_name VARCHAR(120) NOT NULL,
  service VARCHAR(80) NOT NULL,
  operation VARCHAR(160) NULL,
  user_id INT NULL,
  message VARCHAR(1000) NOT NULL,
  context_json JSON NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_observability_logs_created (created_at),
  INDEX idx_observability_logs_trace (trace_id),
  INDEX idx_observability_logs_level (level, created_at),
  INDEX idx_observability_logs_event (event_name, created_at),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS observability_alert_rules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  metric_key VARCHAR(40) NOT NULL,
  threshold DECIMAL(12,2) NOT NULL,
  window_minutes INT UNSIGNED NOT NULL DEFAULT 5,
  severity ENUM('info','warning','critical') NOT NULL DEFAULT 'warning',
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_observability_rule_name (name),
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS observability_alerts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rule_id INT NOT NULL,
  severity ENUM('info','warning','critical') NOT NULL,
  status ENUM('open','acknowledged','resolved') NOT NULL DEFAULT 'open',
  observed_value DECIMAL(12,2) NOT NULL,
  message VARCHAR(500) NOT NULL,
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  acknowledged_at DATETIME NULL,
  resolved_at DATETIME NULL,
  INDEX idx_observability_alerts_status (status, opened_at),
  FOREIGN KEY (rule_id) REFERENCES observability_alert_rules(id) ON DELETE CASCADE
);

CREATE TABLE IF NOT EXISTS observability_incidents (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  alert_id BIGINT UNSIGNED NULL,
  title VARCHAR(160) NOT NULL,
  severity ENUM('info','warning','critical') NOT NULL DEFAULT 'warning',
  status ENUM('open','investigating','resolved') NOT NULL DEFAULT 'open',
  summary VARCHAR(500) NOT NULL,
  root_cause TEXT NULL,
  owner_id INT NULL,
  opened_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at DATETIME NULL,
  INDEX idx_observability_incidents_status (status, opened_at),
  FOREIGN KEY (alert_id) REFERENCES observability_alerts(id) ON DELETE SET NULL,
  FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE IF NOT EXISTS observability_settings (
  id TINYINT UNSIGNED PRIMARY KEY,
  retention_days INT UNSIGNED NOT NULL DEFAULT 30,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT IGNORE INTO observability_settings (id, retention_days) VALUES (1, 30);

INSERT IGNORE INTO observability_alert_rules
  (name, metric_key, threshold, window_minutes, severity)
VALUES
  ('High server error rate', 'error_rate', 5, 5, 'critical'),
  ('High average latency', 'avg_latency_ms', 1000, 5, 'warning'),
  ('Excessive rate limiting', 'rate_limited', 25, 5, 'warning');
