# Features and Trends manual checklist

- [ ] Run `database/migrations/002_features_trends.sql` in phpMyAdmin.
- [ ] Open Admin → Features; confirm all eight feature keys appear enabled.
- [ ] Disable each feature and confirm its navigation/UI control disappears and its direct page/action request returns 403; re-enable it afterward.
- [ ] Disable posting and messaging; confirm the browser confirmation dialog appears.
- [ ] Submit a feature toggle without CSRF, as a logged-out user, and as a non-admin; confirm rejection.
- [ ] Confirm every successful toggle creates an `admin_actions` row.
- [ ] Empty the `features` table temporarily; confirm normal site requests still work (fail-open behavior).
- [ ] Open Trends and test 7-day, 30-day, and all-time ranges.
- [ ] Try `range=1;DROP TABLE users`; confirm it falls back to 7 days.
- [ ] Compare overview/daily/top-post counts with manual SQL; removed posts/comments and suspended users must be excluded.
- [ ] Confirm empty periods show “No data for this period” and charts show a fallback message if Chart.js cannot load.
- [ ] Export CSV and open it in Excel; confirm overview, top posts, and active users are present and cells beginning with `=`, `+`, `-`, or `@` are prefixed with an apostrophe.
- [ ] Run `php -l` on all changed PHP files and `git diff --check`.
