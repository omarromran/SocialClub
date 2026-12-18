# Social Club MVP audit

Audit baseline: current checkout at `1198177` (`git status` was clean before this audit). This report records only evidence found in the repository; it does not claim browser/database results that were not run.

Final implementation commit: `142a2b0` (`fix: complete MVP link posts and audit`).

## Requirements checklist

| Requirement | Status | Main implementation | Verification |
|---|---|---|---|
| Profile creation/customization | Implemented | `frontend/signup.php`, `frontend/edit-profile.php`, `frontend/profile.php` | Register, edit bio/avatar, reload profile |
| Text posts | Implemented | `frontend/newPost.php`, `backend/app/Controllers/post-actions.php` | Authenticated POST, feed/profile display |
| Image/video posts | Implemented | `frontend/newPost.php`, `renderPostMedia()` | Valid/invalid MIME, size and content tests; browser playback |
| Link posts | Fixed in this audit | `frontend/newPost.php`, `normalizeExternalUrl()` | Valid HTTP(S), invalid scheme/credentials, rendered link |
| Following/friend requests | Implemented | `backend/app/Controllers/follow-actions.php`, `frontend/profile.php` | Public follow and private-account pending/accept flow |
| Likes/comments/shares | Implemented | `backend/app/Controllers/post-actions.php`, `frontend/*` feed pages | Normal, duplicate, invalid ID, private-post cases |
| Privacy management | Implemented | `users.is_private`, `canViewUserContent()`, feed/profile queries | Owner/follower/guest visibility checks |
| Private messaging | Implemented | `frontend/messages.php`, `messages` table | Send/read conversation and direct URL access checks |
| Admin user management | Implemented | `frontend/admin.php`, `backend/app/Controllers/admin-actions.php` | Admin suspend/restore/delete; normal-user denial |
| Post/comment moderation | Implemented | reports and moderation actions | Report, remove, restore, audit row |
| Feature enable/disable | Implemented | `features`, `requireFeature()`, feature controller | Disable in admin and call endpoint directly |
| Reports/popular content | Implemented | `frontend/admin.php`, `admin-insights.php`, `analytics.php` | Admin-only report/insight pages |
| Personalized feed | Implemented | `recommender.php` | Persona/genre/vector scoring and visibility filters |
| Search | Implemented | `search.php`, `Bm25SearchService.php` | SQL-visible rows only; BM25 fallback |
| Notifications/activity | Implemented | notifications queries and `activity.php` | Like/comment/follow/message activity |

## Security review

- Prepared statements are used for user-controlled values in reviewed request paths. Recommendation SQL interpolates only validated integer IDs and bounded constants; it does not concatenate user text.
- Output uses `e()` or `renderLinkifiedText()` for posts, comments, usernames, messages, profiles, search results, and error messages.
- State-changing forms require session CSRF tokens. The gateway additionally checks POST tokens and same-origin requests.
- Login regenerates the session ID. Suspended users are rejected by `currentUser()`; administrator session generation can invalidate sessions.
- Admin actions call `requireAdmin()` at the handler boundary, so direct endpoint access is protected.
- Media uploads use server-side MIME detection, image-content validation, size limits, generated filenames, and an allow-listed storage prefix.
- Remaining deployment responsibility: keep uploads non-executable at the Apache configuration level and move database credentials out of source for deployment.

## Search and recommendation findings

The active recommendation engine is `backend/app/Models/recommender.php`. It combines normalized text vectors, post-neighbor cosine similarity, user persona vectors, genre scores, follow state, freshness, and engagement. `backend/app/Models/recommendation.php` is a separate older/topic-based feed helper. The active home page calls `getRecommendedFeed()` and uses `getSuggestedUsers()`; the older helper is retained because it remains a callable fallback/compatibility implementation. No external AI, embeddings, or vector database was introduced.

Search first restricts rows with parameterized SQL and visibility predicates, then optionally orders those allowed rows with BM25. If TNTSearch is unavailable or fails, the SQL result remains the fallback.

## Design patterns actually present

- MVC-style separation: frontend views, controller handlers, models/services, and middleware.
- Front Controller/router: root `index.php` and `backend/routes/web.php` dispatch public routes.
- Middleware: authentication, admin, CSRF, input normalization, and gateway controls compose request checks.
- Repository/query abstraction: `Model`, `User`, and the small `QueryBuilder` reduce repeated CRUD mechanics.

These patterns solve existing separation and authorization problems; no additional pattern was forced into the MVP.

## Tests and limitations

- PHP syntax check: PASS for all PHP files in this checkout.
- PHPUnit: BLOCKED in this environment because `vendor/bin/phpunit` is absent. Composer installation could not finish because the CLI PHP lacks ZIP and the machine has no `unzip`/`7z`; a source install also stalled and was stopped.
- MySQL integration, upload execution, browser flows, and destructive admin tests were not run because no isolated test database/browser session was available.
- Focused tests added in `tests/ValidationTest.php` cover URL validation and escaped rendering; they require PHPUnit to execute.

## Changes in this audit

- Added `normalizeExternalUrl()` for strict HTTP(S) link validation.
- Added link input/storage to `frontend/newPost.php`; link-only posts are now allowed and domain text is included in topic extraction.
- Added `tests/ValidationTest.php`.
- Added root installation/verification README and this evidence-based audit report.

No legacy files or user data were deleted. No database migration was required because the existing `posts.link_url`, `link_title`, and `link_domain` columns already support the fix.
