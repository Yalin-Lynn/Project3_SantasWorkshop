<?php
declare(strict_types=1);

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';

header('Cache-Control: no-store');

$userId = (int)$_SESSION['user_id'];

$username = htmlspecialchars(
    (string)($_SESSION['username'] ?? 'Player'),
    ENT_QUOTES,
    'UTF-8'
);

$stmt = $conn->prepare(
    "SELECT theme, board_size,
            reduced_motion, auto_theme
     FROM p3_preferences
     WHERE user_id = ?"
);

$stmt->bind_param('i', $userId);
$stmt->execute();

$prefs = $stmt->get_result()->fetch_assoc() ?: [];

$theme = ($prefs['theme'] ?? 'day') === 'night'
    ? 'night'
    : 'day';

$boardSize = (int)($prefs['board_size'] ?? 4);

if (!in_array($boardSize, [3, 4, 6, 8, 10], true)) {
    $boardSize = 4;
}

$reducedMotion = (int)($prefs['reduced_motion'] ?? 0);

$autoTheme = (int)($prefs['auto_theme'] ?? 0);
?>

<!DOCTYPE html>
<html lang="en"
      data-theme="<?= $theme ?>"
      data-reduced-motion="<?= $reducedMotion ?>"
      data-auto-theme="<?= $autoTheme ?>">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Leaderboard | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">

    <link rel="stylesheet" href="css/game.css">

    <script src="js/themes.js" defer></script>

    <script src="js/leaderboard.js" defer></script>

</head>

<body>

<a class="skip-link" href="#main-content">
    Skip to main content
</a>

<header class="game-header">

    <div class="game-brand">

        <a href="index.php">
            🎅 Santa's Workshop
        </a>

    </div>

    <nav aria-label="Main navigation">
    <?php require __DIR__ . '/includes/navigation.php'; ?>
</nav>

        <a href="index.php">Home</a>

        <a href="game.php">Play</a>

        <a href="leaderboard.php"
           aria-current="page">
            Leaderboard
        </a>

        <a href="rewards.php">Rewards</a>

        <a href="story.php">Story</a>

        <a href="friends.php">Friends</a>

        <a href="analytics.php">Analytics</a>

        <a href="profile.php">Profile</a>

    </nav>

    <div class="game-user">
        Welcome, <?= $username ?>
    </div>

</header>

<main id="main-content"
      class="game-page leaderboard-page">

    <section class="game-intro">

        <p class="game-eyebrow">
            WINTER HALL OF FAME
        </p>

        <h1>🏆 Santa's Leaderboard</h1>

        <p>
            Compare your puzzle performance
            with other players in Santa's Workshop.
        </p>

    </section>

    <!-- Leaderboard filters -->

    <section class="game-panel leaderboard-filters">

        <h2>Leaderboard Filters</h2>

        <div class="leaderboard-filter-grid">

            <div class="game-field">

                <label for="filter-size">
                    Board Size
                </label>

                <select id="filter-size">

                    <?php foreach ([3, 4, 6, 8, 10] as $size): ?>

                        <option
                            value="<?= $size ?>"
                            <?= $size === $boardSize
                                ? 'selected'
                                : '' ?>>

                            <?= $size ?> × <?= $size ?>

                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="game-field">

                <label for="filter-difficulty">
                    Difficulty
                </label>

                <select id="filter-difficulty">

                    <option value="easy">
                        Easy
                    </option>

                    <option value="normal" selected>
                        Normal
                    </option>

                    <option value="hard">
                        Hard
                    </option>

                </select>

            </div>

            <div class="game-field">

                <label for="filter-assistance">
                    Assistance
                </label>

                <select id="filter-assistance">

                    <option value="unassisted">
                        Unassisted
                    </option>

                    <option value="assisted">
                        Assisted
                    </option>

                </select>

            </div>

            <div class="game-field">

                <button type="button"
                        id="refresh-leaderboard"
                        class="game-button primary">

                    Refresh Rankings

                </button>

            </div>

        </div>

    </section>

    <!-- Personal best -->

    <section class="game-panel leaderboard-personal">

        <h2>⭐ Your Personal Best</h2>

        <div class="game-stats">

            <div class="game-stat">

                <span>Best Moves</span>

                <strong id="best-moves">—</strong>

            </div>

            <div class="game-stat">

                <span>Best Time</span>

                <strong id="best-time">—</strong>

            </div>

            <div class="game-stat">

                <span>Leaderboard Rank</span>

                <strong id="personal-rank">—</strong>

            </div>

        </div>

        <p id="personal-best-message"
           class="leaderboard-note">

            Complete a puzzle to establish
            your personal best.

        </p>

    </section>

    <!-- Ranking table -->

    <section class="game-panel leaderboard-results">

        <div class="leaderboard-heading">

            <h2>Global Rankings</h2>

            <span id="ranking-count">
                0 results
            </span>

        </div>

        <p id="ranking-category"
           class="leaderboard-note">

            Loading leaderboard...

        </p>

        <div id="leaderboard-status"
             class="game-status"
             role="status"
             aria-live="polite">

            Loading rankings...

        </div>

        <div class="leaderboard-table-wrapper">

            <table class="leaderboard-table">

                <caption class="leaderboard-note">

                    Rankings are ordered by moves,
                    completion time, and submission order.

                </caption>

                <thead>

                    <tr>

                        <th scope="col">Rank</th>

                        <th scope="col">Player</th>

                        <th scope="col">Moves</th>

                        <th scope="col">Time</th>

                        <th scope="col">Date</th>

                    </tr>

                </thead>

                <tbody id="leaderboard-body">

                    <tr>

                        <td colspan="5">
                            Loading...
                        </td>

                    </tr>

                </tbody>

            </table>

        </div>

    </section>

    <!-- Ranking explanation -->

    <section class="game-panel leaderboard-rules">

        <h2>How Rankings Work</h2>

        <ol>

            <li>
                Players are ranked by the fewest moves.
            </li>

            <li>
                If moves are equal, the fastest
                completion time ranks higher.
            </li>

            <li>
                If both are equal, earlier
                submissions rank higher.
            </li>

            <li>
                Assisted and unassisted games
                are ranked separately.
            </li>

            <li>
                Only verified completed games
                appear on the leaderboard.
            </li>

            <li>
                Each category displays up to
                50 completed game records.
            </li>

        </ol>

        <a href="game.php"
           class="game-button primary leaderboard-play">

            🎮 Play Another Game

        </a>

    </section>

</main>

<footer class="game-footer">

    <p>
        Santa's Workshop |
        CSC 6370 Web Programming |
        Winter 2026
    </p>

</footer>

</body>

</html>