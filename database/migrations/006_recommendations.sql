CREATE TABLE IF NOT EXISTS post_vectors (
  post_id INT PRIMARY KEY, vector JSON NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS post_neighbors (
  post_id INT NOT NULL, neighbor_id INT NOT NULL, similarity DECIMAL(5,4) NOT NULL,
  PRIMARY KEY (post_id, neighbor_id), INDEX idx_neighbors_neighbor (neighbor_id),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  FOREIGN KEY (neighbor_id) REFERENCES posts(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS user_persona (
  user_id INT PRIMARY KEY, vector JSON NOT NULL, interaction_count INT NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);
CREATE TABLE IF NOT EXISTS hidden_posts (
  user_id INT NOT NULL, post_id INT NOT NULL, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, post_id),
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);
ALTER TABLE posts ADD INDEX idx_posts_user_created (user_id, created_at);
ALTER TABLE comments ADD INDEX idx_comments_user_post (user_id, post_id);
ALTER TABLE shares ADD INDEX idx_shares_user_post (user_id, post_id);
INSERT IGNORE INTO features (name, feature_key, label, description, is_enabled)
VALUES ('recommendations', 'recommendations', 'Recommendations', 'Personalized For you feed and suggestions.', 1);
