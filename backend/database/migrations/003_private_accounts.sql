ALTER TABLE users MODIFY is_private TINYINT(1) NOT NULL DEFAULT 0;
ALTER TABLE follows
  MODIFY status ENUM('accepted','pending') NOT NULL DEFAULT 'accepted',
  ADD INDEX idx_follows_followed_status (following_id, status),
  ADD INDEX idx_follows_follower_status (follower_id, status);
ALTER TABLE notifications MODIFY type ENUM('like','comment','follow','follow_request','follow_accepted','request','message') NOT NULL;
