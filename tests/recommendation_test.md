# Recommendation manual checklist

- Apply `database/migrations/006_recommendations.sql`, run `php tools/backfill_topics.php`, then seed a clean database.
- Verify hashtag priority, stopwords, duplicate removal, eight-topic cap, Arabic text, and emoji input.
- Like, unlike, comment, share, post, search, and follow; confirm the expected interest deltas and feed change.
- Confirm cold-start banner, feature-off chronological fallback, stable paging, no duplicates, and the end message.
- Confirm own/removed/suspended/hidden/already-interacted/private-inaccessible posts never appear, including invalid page values.
- Verify the hand-calculated score, two-post author cap, and topic streak cap.
- Verify suggestions exclude self, followed, pending, suspended, and admin users; confirm Follow works and private accounts produce requests.
- Test CSRF failures and logged-out requests for recommendation actions.
- Run `EXPLAIN` and benchmark with 1,000+ posts.
