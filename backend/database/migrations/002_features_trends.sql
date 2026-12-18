ALTER TABLE features
  ADD COLUMN feature_key VARCHAR(50) NULL AFTER name,
  ADD COLUMN label VARCHAR(100) NULL AFTER feature_key,
  ADD COLUMN description VARCHAR(255) NULL AFTER label,
  ADD COLUMN updated_by INT NULL AFTER is_enabled,
  ADD COLUMN updated_at DATETIME NULL AFTER updated_by;

UPDATE features SET feature_key = name WHERE feature_key IS NULL;
UPDATE features SET label = name WHERE label IS NULL;
UPDATE features SET description = CONCAT('Enable or disable ', name, '.') WHERE description IS NULL;

ALTER TABLE features
  MODIFY feature_key VARCHAR(50) NOT NULL,
  MODIFY label VARCHAR(100) NOT NULL,
  MODIFY description VARCHAR(255) NOT NULL,
  ADD UNIQUE KEY uq_features_feature_key (feature_key),
  ADD CONSTRAINT fk_features_updated_by FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL;

INSERT IGNORE INTO features (name, feature_key, label, description, is_enabled) VALUES
  ('posting', 'posting', 'Posting', 'Create new posts.', 1),
  ('comments', 'comments', 'Comments', 'Reply to posts.', 1),
  ('likes', 'likes', 'Likes', 'Like and unlike posts.', 1),
  ('shares', 'shares', 'Shares', 'Share posts into messages.', 1),
  ('messaging', 'messaging', 'Messaging', 'Send direct messages.', 1),
  ('search', 'search', 'Search', 'Search people and posts.', 1),
  ('follow', 'follow', 'Following', 'Follow other members.', 1),
  ('media_uploads', 'media_uploads', 'Media uploads', 'Upload media attachments.', 1);
