<?php
require_once __DIR__ . '/../includes/auth.php';
$user = requireLogin();
?>
<!doctype html>
<html lang="en" dir="ltr">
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
        <title>Search Â· The Social Club</title>
    </head>
<body>
    <div class="app-shell">
        <?php require __DIR__ . '/../includes/nav.php'; ?>
        <main class="app-main">
            <div class="app-main__content">
                <section class="page-panel">
                    <h1 class="page-panel__title">Search</h1>
                    <form class="page-form">
                        <label class="field">Search<input type="search" placeholder="Search people and posts"></label>
                        <button class="btn" type="submit">Search</button>
                    </form>
                </section>
            </div>
        </main>
    </div>
    <script src="theme.js"></script>
</body>
</html>
