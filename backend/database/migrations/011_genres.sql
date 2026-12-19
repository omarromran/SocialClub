ALTER TABLE posts ADD COLUMN genre VARCHAR(30) NULL AFTER content;

CREATE TABLE IF NOT EXISTS user_genre_scores (
  user_id INT NOT NULL,
  genre VARCHAR(30) NOT NULL,
  score DECIMAL(8,2) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, genre),
  KEY idx_genre_score_user (user_id, score),
  CONSTRAINT fk_genre_score_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

UPDATE posts SET genre = 'explore' WHERE genre IS NULL OR genre = '' OR genre = 'general';
ALTER TABLE posts MODIFY genre VARCHAR(30) NOT NULL DEFAULT 'explore';
