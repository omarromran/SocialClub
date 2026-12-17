# Follow/private-account manual checklist

- [ ] Run `database/migrations/003_private_accounts.sql` in phpMyAdmin.
- [ ] Follow a public user; confirm the relationship is immediately accepted and one notification is created.
- [ ] Follow a private user; confirm the button becomes Requested and one pending request/notification exists.
- [ ] Repeat follow/cancel clicks; confirm no duplicate follow rows or notifications.
- [ ] Accept/reject a request as the target; confirm another user cannot forge the action and CSRF failures are rejected.
- [ ] Confirm accept sends `follow_accepted`; reject removes the request without a relationship.
- [ ] Remove an accepted follower from the owner's followers modal.
- [ ] Confirm public/private profile visibility, accepted-follow counts, and private-account messaging.
- [ ] Confirm non-followers cannot view private posts through profile, home, Following, search, direct post URL, activity, or shared DMs; followers and admins can.
- [ ] Forge like/comment/share POSTs against a private post as a non-follower; confirm 403.
- [ ] Confirm private-to-public auto-accepts pending requests and public-to-private keeps accepted followers.
- [ ] Confirm Following contains followed users plus the viewer's posts, excludes removed posts and suspended authors, and has the empty state.
- [ ] Test followers/following modal pagination, loading/error/empty states, Escape/backdrop close, XSS-safe usernames, and owner Remove buttons.
- [ ] Confirm suspended users cannot follow, self-follow is rejected, and profile counts only include accepted follows.
- [ ] Run `php -l` on all changed PHP files and `git diff --check`.
