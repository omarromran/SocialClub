# Explainable recommendations

The For you feed is a deterministic ranking layer. It uses only local PDO/MySQL data: post age, likes, comments, shares, follows, post topics, privacy state, hidden posts, and the viewer's learned interests.

For each candidate:

`score = 1.0 * engagement + 4.0 * interest_match + 3.0 * from_followed_author + 2.0 * friend_of_friend_author + 1.5 * new_post_boost - 0.15 * age_hours`

`engagement = log(1 + likes + 2*comments + 3*shares) * 3` dampens viral posts. Interest match is the sum of decayed topic weights, capped at 5 (`sum / 5`). Followed authors receive the strongest social signal; friends-of-friends receive a smaller discovery signal. The new-post boost prevents zero-engagement posts from being invisible, while the age penalty keeps the feed fresh.

Interest weights are learned from likes (+1), comments (+3), shares (+4), new posts (+2), searches (+2), follows (+2 for the followed user's top topics), and “Not interested” (-5). Weights are capped at 50 and decay by `0.95^days_since_updated`; values below 0.1 are ignored.

The candidate set excludes the viewer's posts, removed/suspended content, already liked/commented posts, hidden posts, and private authors without an accepted follow. Pages use `id DESC` as a stable tiebreaker. Diversity caps each author at two posts and prevents more than three consecutive posts with the same top topic. A user with no interests and no follows gets the trending-style score and a cold-start banner.

Example: post A has engagement 4, interest match 2, followed author 1, age 2 hours: `4 + 8 + 3 + 0 + 1.5 - .3 = 16.2`. Post B has engagement 8, interest match 0, no social relation, age 1 hour: `8 + 0 + 0 + 0 + 1.5 - .15 = 9.35`; A ranks first because personalization is deliberate.

Suggested users use `mutual follows * 3 + shared topics * 2 + log(1 + followers) * 0.5`, excluding self, admins, suspended users, pending/already-followed users, and blocked users when blocking is added.

Limitations: this is content and graph based, so it cannot discover latent tastes or solve popularity bias. Future work includes collaborative filtering, embeddings, controlled A/B tests, and a dismissal history for suggestions.

Performance note: run `EXPLAIN` on the query in `includes/recommendation.php` after applying migration 006. The schema includes the post/engagement/follow/topic indexes needed for the seeded workload; benchmark locally with 1,000+ posts because hardware and MySQL configuration affect the 200 ms target.
