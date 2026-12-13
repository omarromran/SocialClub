<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireAdmin();
?>
<!doctype html>
<html lang="en" dir="ltr" data-theme="tech-saas">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;700&family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/tokens.css">
  <link rel="stylesheet" href="assets/css/base.css">
  <link rel="stylesheet" href="assets/css/components.css">
  <link rel="stylesheet" href="assets/css/layout.css">
  <link rel="stylesheet" href="assets/css/admin.css">
  <title>Admin Â· The Social Club</title>
</head>
<body>
  <div class="admin">
    <aside class="admin-side">
      <a class="app-brand admin-logo" href="index.php">The Social Club</a>
      <nav class="admin-nav" aria-label="Admin sections">
        <a href="#users">Manage users</a>
        <a href="#content">Moderate content</a>
        <a href="#features">Manage features</a>
        <a href="#trends">Analyze trends</a>
        <a href="#notice">System post</a>
      </nav>
      <div class="admin-side__foot"><form method="post" action="logout.php"><input type="hidden" name="csrf" value="<?= e(csrfToken()) ?>"><button class="btn" type="submit">Log out</button></form></div>
    </aside>

    <main class="admin-main">
      <header class="admin-top">
        <div><p class="eyebrow">Dashboard</p><h1>Admin dashboard</h1></div>
        <fieldset class="theme-picker" aria-label="Choose theme">
          <legend>Theme</legend>
          <label><input id="theme-tech" type="radio" name="theme" checked><span>Tech</span></label>
          <label><input id="theme-ocean" type="radio" name="theme"><span>Ocean</span></label>
          <label><input id="theme-forest" type="radio" name="theme"><span>Forest</span></label>
          <label><input id="theme-mocha" type="radio" name="theme"><span>Mocha</span></label>
          <label><input id="theme-sleek" type="radio" name="theme"><span>Dark</span></label>
        </fieldset>
      </header>

      <section class="panel" id="users">
        <h2>Manage users</h2>
        <p class="lede">User data is intentionally not loaded in this static dashboard.</p>
        <div class="toolbar">
          <input type="search" placeholder="Search name, username, email" disabled>
          <button class="chip" type="button" disabled>Refresh</button>
          <button class="chip chip--warn" type="button" disabled>Close sessions after password change (30 days)</button>
        </div>
        <div class="table-wrap"><table>
          <thead><tr><th>Member</th><th>Status</th><th>Sessions</th><th>Password changed</th><th></th></tr></thead>
          <tbody>
            <tr>
              <td><strong>Alex Morgan</strong><br><small>@alexmorgan</small></td>
              <td>Active</td>
              <td>2</td>
              <td>Oct 24, 2026</td>
              <td><button class="chip" type="button" disabled>Suspend</button></td>
            </tr>
            <tr>
              <td><strong>Jordan Lee</strong><br><small>@jordanlee</small></td>
              <td>Active</td>
              <td>1</td>
              <td>Oct 21, 2026</td>
              <td><button class="chip" type="button" disabled>Suspend</button></td>
            </tr>
            <tr>
              <td><strong>Sam Rivera</strong><br><small>@samrivera</small></td>
              <td>Suspended</td>
              <td>0</td>
              <td>Oct 18, 2026</td>
              <td><button class="chip" type="button" disabled>Restore</button></td>
            </tr>
          </tbody>
        </table></div>
      </section>

      <section class="panel" id="content">
        <h2>Moderate content</h2>
        <p class="lede">Remove posts or comments that should not stay on the platform.</p>
        <div class="split">
          <div><h2>Posts</h2><ul class="cards"><li>No content loaded.</li></ul></div>
          <div><h2>Comments</h2><ul class="cards"><li>No comments loaded.</li></ul></div>
        </div>
      </section>

      <section class="panel" id="features">
        <h2>Manage features</h2>
        <p class="lede">Turn platform features on or off. Members pick this up on their next visit.</p>
        <ul class="feature-list"><li>Feature data is not loaded.</li></ul>
      </section>

      <section class="panel" id="trends">
        <h2>Analyze trends</h2>
        <p class="lede">Quick numbers on engagement, plus the posts people are actually reacting to.</p>
        <div class="stats">
          <div class="stat"><strong>â€”</strong><span>Users</span></div>
          <div class="stat"><strong>â€”</strong><span>Posts</span></div>
          <div class="stat"><strong>â€”</strong><span>Engagement</span></div>
        </div>
        <div class="toolbar"><h2>Popular content</h2><button class="chip" type="button" disabled>Download report</button></div>
        <ol class="rank"><li>Trend data is not loaded.</li></ol>
      </section>

      <section class="panel" id="notice">
        <h2>System post</h2>
        <p class="lede">If people cannot log in or post, publish a site-wide notice from here. It is saved as a system post.</p>
        <form class="notice-form" action="#notice" method="get">
          <label class="field">Notice<textarea name="caption" maxlength="500" required placeholder="We're fixing login issues. Hang tight â€” your posts are safe."></textarea></label>
          <label class="field">Optional image<input type="file" name="image" accept="image/*"></label>
          <button class="btn" type="submit" disabled>Publish notice</button>
        </form>
        <ul class="cards"><li>No system posts loaded.</li></ul>
      </section>
    </main>
  </div>
</body>
</html>
