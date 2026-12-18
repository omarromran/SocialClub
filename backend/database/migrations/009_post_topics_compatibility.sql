-- Add the topic index used by recommendations and analytics on legacy installs.
CREATE TABLE IF NOT EXISTS post_topics (
  post_id INT NOT NULL,
  topic VARCHAR(50) NOT NULL,
  PRIMARY KEY (post_id, topic),
  INDEX idx_post_topics_topic (topic),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
);
