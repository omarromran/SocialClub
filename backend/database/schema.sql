CREATE DATABASE IF NOT EXISTS socialclub
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE socialclub;

CREATE TABLE users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) UNIQUE NOT NULL,
  email VARCHAR(100) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  password_changed_at DATETIME NULL,
  role ENUM('user','admin') DEFAULT 'user',
  status ENUM('active','suspended') DEFAULT 'active',
  bio VARCHAR(255),
  avatar VARCHAR(255),
  is_private TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE posts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  content TEXT,
  genre VARCHAR(30) NOT NULL DEFAULT 'explore',
  media_url VARCHAR(255),
  media_type ENUM('image','video') NULL DEFAULT NULL,
  media_mime VARCHAR(100) NULL,
  media_size INT UNSIGNED NULL,
  media_alt VARCHAR(255) NULL,
  link_url VARCHAR(2048),
  link_title VARCHAR(255) NULL,
  link_domain VARCHAR(255) NULL,
  is_hidden TINYINT(1) DEFAULT 0,
  is_removed TINYINT(1) NOT NULL DEFAULT 0,
  removed_at DATETIME NULL,
  removed_by INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_posts_created (created_at),
  INDEX idx_posts_user (user_id), INDEX idx_posts_user_created (user_id, created_at)
);

CREATE TABLE follows (
  follower_id INT NOT NULL,
  following_id INT NOT NULL,
  status ENUM('pending','accepted') DEFAULT 'accepted',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (follower_id, following_id),
  FOREIGN KEY (follower_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (following_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_follows_following (following_id)
  ,INDEX idx_follows_followed_status (following_id, status)
  ,INDEX idx_follows_follower_status (follower_id, status)
);

CREATE TABLE likes (
  user_id INT NOT NULL,
  post_id INT NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  INDEX idx_likes_post (post_id)
);

CREATE TABLE comments (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  post_id INT NOT NULL,
  content VARCHAR(500) NOT NULL,
  is_removed TINYINT(1) NOT NULL DEFAULT 0,
  removed_at DATETIME NULL,
  removed_by INT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  INDEX idx_comments_post (post_id), INDEX idx_comments_user_post (user_id, post_id)
);

CREATE TABLE shares (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  post_id INT NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  INDEX idx_shares_post (post_id), INDEX idx_shares_user_post (user_id, post_id)
);

CREATE TABLE messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  sender_id INT NOT NULL,
  receiver_id INT NOT NULL,
  content TEXT NOT NULL,
  is_read TINYINT(1) DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (sender_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (receiver_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_messages_pair (sender_id, receiver_id, created_at)
);

CREATE TABLE notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  type ENUM('like','comment','share','follow','follow_request','follow_accepted','request','message') NOT NULL,
  from_user_id INT,
  post_id INT,
  is_read TINYINT(1) DEFAULT 0,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_notif_user (user_id, is_read)
);

CREATE TABLE searches (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  query VARCHAR(100) NOT NULL,
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_searches_user (user_id, created_at)
);

CREATE TABLE user_interests (
  user_id INT NOT NULL,
  topic VARCHAR(50) NOT NULL,
  weight DECIMAL(8,2) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, topic), INDEX idx_interests_user_weight (user_id, weight),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE user_genre_scores (
  user_id INT NOT NULL,
  genre VARCHAR(30) NOT NULL,
  score DECIMAL(8,2) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, genre),
  KEY idx_genre_score_user (user_id, score),
  CONSTRAINT fk_genre_score_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE post_vectors (
  post_id INT PRIMARY KEY, vector JSON NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);
CREATE TABLE post_neighbors (
  post_id INT NOT NULL, neighbor_id INT NOT NULL, similarity DECIMAL(5,4) NOT NULL,
  PRIMARY KEY (post_id, neighbor_id), INDEX idx_neighbors_neighbor (neighbor_id),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  FOREIGN KEY (neighbor_id) REFERENCES posts(id) ON DELETE CASCADE
);
CREATE TABLE user_persona (
  user_id INT PRIMARY KEY, vector JSON NOT NULL, interaction_count INT NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE post_topics (
  post_id INT NOT NULL, topic VARCHAR(50) NOT NULL,
  PRIMARY KEY (post_id, topic), INDEX idx_post_topics_topic (topic),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);

CREATE TABLE hidden_posts (
  user_id INT NOT NULL, post_id INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);

CREATE TABLE post_views (
  user_id INT NOT NULL, post_id INT NOT NULL, last_viewed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);

CREATE TABLE features (
  name VARCHAR(50) PRIMARY KEY,
  feature_key VARCHAR(50) UNIQUE NOT NULL,
  label VARCHAR(100) NOT NULL,
  description VARCHAR(255) NOT NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_by INT NULL,
  updated_at DATETIME NULL,
  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE reports (
  id INT AUTO_INCREMENT PRIMARY KEY,
  reporter_id INT NOT NULL,
  post_id INT NULL,
  comment_id INT NULL,
  reason VARCHAR(255),
  status ENUM('open','resolved') DEFAULT 'open',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (reporter_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  FOREIGN KEY (comment_id) REFERENCES comments(id) ON DELETE CASCADE,
  UNIQUE KEY uq_report_post_user (reporter_id, post_id),
  UNIQUE KEY uq_report_comment_user (reporter_id, comment_id)
);

CREATE TABLE admin_actions (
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

CREATE TABLE security_controls (
  id TINYINT UNSIGNED PRIMARY KEY,
  password_change_lock_enabled TINYINT(1) NOT NULL DEFAULT 0,
  password_change_lock_days INT UNSIGNED NOT NULL DEFAULT 7,
  login_disabled TINYINT(1) NOT NULL DEFAULT 0,
  session_generation BIGINT UNSIGNED NOT NULL DEFAULT 1,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO security_controls (id) VALUES (1);

CREATE TABLE feedback (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  category ENUM('bug','suggestion','account','other') NOT NULL,
  message TEXT NOT NULL,
  status ENUM('new','read','resolved') NOT NULL DEFAULT 'new',
  created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_feedback_status_created (status, created_at)
);

CREATE TABLE login_attempts (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
  success TINYINT(1) NOT NULL DEFAULT 0,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  INDEX idx_login_attempts_user_time (user_id, attempted_at, success)
);

CREATE TABLE api_rate_limits (
  bucket_key VARCHAR(191) PRIMARY KEY,
  window_started_at DATETIME NOT NULL,
  request_count INT UNSIGNED NOT NULL DEFAULT 0
);

CREATE TABLE api_request_metrics (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  request_id CHAR(24) NOT NULL,
  trace_id CHAR(32) NULL,
  root_span_id CHAR(16) NULL,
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
  INDEX idx_api_metrics_trace (trace_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE observability_spans (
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

CREATE TABLE observability_logs (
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

CREATE TABLE observability_alert_rules (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL UNIQUE,
  metric_key VARCHAR(40) NOT NULL,
  threshold DECIMAL(12,2) NOT NULL,
  window_minutes INT UNSIGNED NOT NULL DEFAULT 5,
  severity ENUM('info','warning','critical') NOT NULL DEFAULT 'warning',
  enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_by INT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
);

CREATE TABLE observability_alerts (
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

CREATE TABLE observability_incidents (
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

CREATE TABLE observability_settings (
  id TINYINT UNSIGNED PRIMARY KEY,
  retention_days INT UNSIGNED NOT NULL DEFAULT 30,
  updated_by INT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
);

INSERT INTO observability_settings (id, retention_days) VALUES (1, 30);

INSERT IGNORE INTO observability_alert_rules
  (name, metric_key, threshold, window_minutes, severity)
VALUES
  ('High server error rate', 'error_rate', 5, 5, 'critical'),
  ('High average latency', 'avg_latency_ms', 1000, 5, 'warning'),
  ('Excessive rate limiting', 'rate_limited', 25, 5, 'warning');

INSERT INTO features (name, feature_key, label, description, is_enabled) VALUES
  ('posting', 'posting', 'Posting', 'Create new posts.', 1),
  ('comments', 'comments', 'Comments', 'Reply to posts.', 1),
  ('likes', 'likes', 'Likes', 'Like and unlike posts.', 1),
  ('shares', 'shares', 'Shares', 'Share posts into messages.', 1),
  ('messaging', 'messaging', 'Messaging', 'Send direct messages.', 1),
  ('search', 'search', 'Search', 'Search people and posts.', 1),
  ('follow', 'follow', 'Following', 'Follow other members.', 1),
  ('media_uploads', 'media_uploads', 'Media uploads', 'Upload media attachments.', 1),
  ('recommendations', 'recommendations', 'Recommendations', 'Personalized For you feed and suggestions.', 1);
