UPDATE posts SET media_type = NULL WHERE media_type = 'none';

ALTER TABLE posts
  MODIFY link_url VARCHAR(2048) NULL,
  MODIFY media_type ENUM('image','video') NULL DEFAULT NULL,
  ADD COLUMN media_mime VARCHAR(100) NULL AFTER media_type,
  ADD COLUMN media_size INT UNSIGNED NULL AFTER media_mime,
  ADD COLUMN media_alt VARCHAR(255) NULL AFTER media_size,
  ADD COLUMN link_title VARCHAR(255) NULL AFTER link_url,
  ADD COLUMN link_domain VARCHAR(255) NULL AFTER link_title;
