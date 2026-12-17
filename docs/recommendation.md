# Content recommendations

The For you feed uses a small, explainable PHP recommender. It has no external API or library dependency.

## Pipeline

1. A post's caption, link title, and image alt text are tokenized into a bag of terms.
2. `indexPost()` stores an L2-normalized vector and compares it with the latest 500 vectors. The ten highest cosine similarities above `0.05` are stored in both directions in `post_neighbors`.
3. Likes, comments, shares, post creation, and Not interested update `user_persona`. The previous persona decays by `0.98`, the post vector is multiplied by the event weight, terms below `0.01` are removed, and the result is normalized.
4. Up to 500 visible posts from the last 30 days are scored by cosine similarity. Followed authors receive `+0.1`, capped at `1`.
5. Results are placed in LIKED (`>=0.25`), SIMILAR_LESS (`0.05–<0.25`), or EXPLORE (`<0.05` plus engagement or age under 24 hours). The target mix is 60/30/10, interleaved across the page.

For a cold-start user with fewer than five interactions, engagement is `likes + 2*comments + 3*shares`, newest first on ties, and the UI shows a personalization hint.

## Example

Post A has vector `{football: .8, sports: .6}`. Post B has `{cooking: 1.0}`. A user persona is `{football: .8, sports: .6}`. Cosine(A, persona) is `1.0`, so A is LIKED. Cosine(B, persona) is `0`, so B can only be EXPLORE when it is recent or has engagement. A like contributes `1 * A`; a comment contributes `3 * A`; a share contributes `4 * A`.

Visibility excludes own, removed, hidden, already-liked/commented posts, suspended authors, and private accounts without an accepted follow. These checks are applied before scoring.

## Limitations and future work

Bag-of-words ignores meaning and synonyms; media-only posts have weak vectors; brute-force scanning is suitable only for a few thousand posts. Future improvements include sentence embeddings, K-Means topic clusters, approximate nearest neighbors, and a scheduled indexing job. The backfill timing should be recorded during the local 1,000-post benchmark; the implementation is intentionally bounded to 500 candidate rows and 500 neighbor comparisons.

Run `php tools/backfill_recommender.php` from the project root after applying the migration.
