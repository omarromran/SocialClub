# Settings actions manual checklist

- Run `database/migrations/005_settings_actions.sql` in phpMyAdmin.
- Verify logged-out requests and invalid CSRF tokens are rejected.
- Change password with wrong/current, mismatched, short, same, and 100-character values; verify rate limiting after five failures and session ID rotation after success.
- Confirm the old password fails and the new password works.
- Submit valid/invalid feedback, including XSS text; verify it is escaped in admin and the sixth submission in an hour is rejected.
- As a non-admin, verify feedback admin actions are blocked. As an admin, mark feedback read/resolved and verify audit logging.
- Delete a normal account using the correct password and `DELETE`; verify session logout, user-owned rows/media/avatar cleanup, and no errors for other users' content.
- Verify admin accounts cannot self-delete.
