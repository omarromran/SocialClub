# Recommendation manual checklist

- Apply `database/migrations/006_recommendations.sql`, run the CLI smoke test, and run `php -l` on changed PHP files.
- Create two sports posts and one cooking post; backfill and confirm the sports posts are neighbors while sports/cooking are not.
- Give a user six sports likes. Confirm the For you page is mostly sports, has related results, and includes exploration when enough data exists.
- Confirm cold start (fewer than five interactions) shows trending posts and the personalization banner.
- Verify own, removed, hidden, already-liked/commented, suspended-author, and private-not-followed posts never appear.
- Try `page=-1`, `page=abc`, and a very large page; confirm safe fallback and no duplicate posts across pages.
- Click Not interested and confirm the post disappears and remains hidden after refresh.
- Disable the `recommendations` feature and confirm For you returns the old chronological feed.
- Seed 1,000 posts, time one feed request, and record the local result in the report.
