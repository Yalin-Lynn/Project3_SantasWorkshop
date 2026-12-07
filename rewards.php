<?php
// Santa's Workshop - Graduate G2 Gift Collection
// Author: Yalin Zhang

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/theme.php';

$userId = (int)$_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$themeSettings = loadThemeSettings($conn, $userId);
?>

<!DOCTYPE html>
<html lang="en"
      data-theme="<?= escape($themeSettings['theme']) ?>"
      data-auto-theme="<?= $themeSettings['auto_theme'] ? 'true' : 'false' ?>"
      data-reduced-motion="<?= $themeSettings['reduced_motion'] ? 'true' : 'false' ?>">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="<?= escape($_SESSION['csrf_token']) ?>">

    <title>Christmas Gifts | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">

    <script src="js/themes.js" defer></script>

    <script src="js/rewards.js" defer></script>

</head>

<body>

<a class="skip-link" href="#main-content">
    Skip to main content
</a>

<header>

    <h1>🎄 Santa's Workshop</h1>

    <nav aria-label="Main navigation">
    <?php require __DIR__ . '/includes/navigation.php'; ?>
</nav>

        <a href="index.php">Home</a>

        <a href="profile.php">My Profile</a>

        <?php if (is_file(__DIR__ . '/game.php')): ?>
            <a href="game.php">Play Game</a>
        <?php endif; ?>

        <?php if (is_file(__DIR__ . '/leaderboard.php')): ?>
            <a href="leaderboard.php">Leaderboard</a>
        <?php endif; ?>

        <a href="rewards.php" aria-current="page">
            Gifts
        </a>

        <?php if (is_file(__DIR__ . '/story.php')): ?>
            <a href="story.php">Story</a>
        <?php endif; ?>

        <?php if (is_file(__DIR__ . '/friends.php')): ?>
            <a href="friends.php">Friends</a>
        <?php endif; ?>

    </nav>

</header>

<main id="main-content" class="rewards-page">

    <?php if (isset($themeSettings['error'])): ?>

        <p class="error-message" role="alert">
            <?= escape($themeSettings['error']) ?>
        </p>

    <?php endif; ?>

    <!-- Welcome Banner -->

    <section class="hero gift-hero"
             aria-labelledby="gift-title">

        <div class="hero-icon" aria-hidden="true">
            🎁
        </div>

        <h2 id="gift-title">
            Christmas Gift Collection
        </h2>

        <p>
            Complete winter puzzles, unlock magical gifts,
            and celebrate your achievements with other players!
        </p>

    </section>

    <!-- API Status -->

    <p id="gift-message"
       class="gift-message"
       role="status"
       aria-live="polite">
        Loading your gift collection...
    </p>

    <noscript>

        <p class="error-message">
            Please enable JavaScript to use the gift collection.
        </p>

    </noscript>

    <!-- Gift Statistics -->

    <section aria-labelledby="statistics-title">

        <h2 id="statistics-title" class="section-title">
            Your Collection Progress
        </h2>

        <div class="gift-statistics">

            <div class="setting-item">

                <span aria-hidden="true">🎁</span>

                <strong>Total Gifts</strong>

                <p id="total-gifts">—</p>

            </div>

            <div class="setting-item">

                <span aria-hidden="true">🔓</span>

                <strong>Unlocked</strong>

                <p id="unlocked-gifts">—</p>

            </div>

            <div class="setting-item">

                <span aria-hidden="true">🔒</span>

                <strong>Locked</strong>

                <p id="locked-gifts">—</p>

            </div>

            <div class="setting-item">

                <span aria-hidden="true">🌟</span>

                <strong>Shared</strong>

                <p id="shared-gifts">—</p>

            </div>

        </div>

        <div class="gift-progress-container">

            <label for="gift-progress">
                Collection Progress
            </label>

            <progress id="gift-progress"
                      value="0"
                      max="100">
                0%
            </progress>

            <p id="progress-text">
                Loading...
            </p>

        </div>

    </section>

    <!-- Gift Collection -->

    <section aria-labelledby="collection-title">

        <h2 id="collection-title" class="section-title">
            My Christmas Gifts
        </h2>

        <div class="gift-toolbar">

            <label for="gift-filter">
                Filter Gifts
            </label>

            <select id="gift-filter">

                <option value="all">
                    All Gifts
                </option>

                <option value="unlocked">
                    Unlocked Gifts
                </option>

                <option value="locked">
                    Locked Gifts
                </option>

                <option value="shared">
                    Shared Gifts
                </option>

            </select>

            <button type="button"
                    id="refresh-gifts">
                Refresh Collection
            </button>

        </div>

        <div id="gift-grid"
             class="gift-grid"
             aria-busy="true">
        </div>

    </section>

    <!-- Player Comparison -->

    <section class="comparison-section"
             aria-labelledby="comparison-title">

        <h2 id="comparison-title">
            🤝 Compare Gift Collections
        </h2>

        <p>
            Select another player to compare your collection
            with their publicly shared gifts.
        </p>

        <form id="comparison-form">

            <label for="player-select">
                Select a Player
            </label>

            <select id="player-select" required>

                <option value="">
                    Loading players...
                </option>

            </select>

            <button type="submit"
                    id="compare-button"
                    disabled>
                Compare Collections
            </button>

        </form>

        <p id="comparison-message"
           role="status"
           aria-live="polite">
        </p>

        <div id="comparison-result"
             class="comparison-result">
        </div>

    </section>

    <p class="gift-back-link">

        <a href="index.php">
            ← Back to Home
        </a>

    </p>

</main>

<footer>

    <p>
        🎄 Santa's Workshop — Adaptive Winter Fifteen Puzzle
    </p>

    <p>
        CSC 6370 | Fall 2026 | Georgia State University
    </p>

    <p>
        Developed by Yalin Zhang &amp; Yunxue Wu
    </p>

</footer>

</body>
</html>