# Admin moderation manual checklist

- [ ] As a non-admin, opening `frontend/admin.php` redirects/returns 403; posting to `frontend/admin-actions.php` is blocked.
- [ ] Submit admin or moderation POST requests without a valid CSRF token; confirm a 403 response and no database change.
- [ ] Confirm an admin cannot suspend or delete their own account or another admin account.
- [ ] Suspend a normal user; confirm login shows “This account has been suspended” and an existing session is logged out on its next request.
- [ ] Remove a post and confirm it disappears from home, search, profile, post detail, activity, and new DM share previews.
- [ ] Restore that post and confirm it returns to normal views.
- [ ] Remove and restore a comment; confirm it disappears from all comment lists while removed.
- [ ] Report a post and comment as a normal user; confirm duplicate reports by the same user/item are rejected and the admin Reported tab can resolve them.
- [ ] Search users with `' OR 1=1 --`; confirm it is treated as plain text and does not alter results.
- [ ] Verify the admin action audit rows in `admin_actions` after each successful action.
