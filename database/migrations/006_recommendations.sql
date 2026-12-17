ALTER TABLE user_interests CHANGE COLUMN interest topic VARCHAR(50) NOT NULL;
ALTER TABLE user_interests ADD COLUMN weight DECIMAL(8,2) NOT NULL DEFAULT 0 AFTER topic;
ALTER TABLE user_interests ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP;
ALTER TABLE user_interests ADD INDEX idx_interests_user_weight (user_id, weight);

CREATE TABLE IF NOT EXISTS post_topics (
  post_id INT NOT NULL, topic VARCHAR(50) NOT NULL,
  PRIMARY KEY (post_id, topic), INDEX idx_post_topics_topic (topic),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS hidden_posts (
  user_id INT NOT NULL, post_id INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id), FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);
ALTER TABLE searches CHANGE COLUMN term query VARCHAR(100) NOT NULL;
INSERT IGNORE INTO features (name, feature_key, label, description, is_enabled)
VALUES ('recommendations', 'recommendations', 'Recommendations', 'Personalized For you feed and suggestions.', 1);
