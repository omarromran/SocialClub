-- Shares are first-class notifications in the My Notifications center.
ALTER TABLE notifications
  MODIFY type ENUM('like','comment','share','follow','follow_request','follow_accepted','request','message') NOT NULL;
