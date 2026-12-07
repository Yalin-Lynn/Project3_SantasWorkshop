<?php
declare(strict_types=1);

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

define('P3_ALLOW_VISIT_ONLY', true);

require_once __DIR__ . '/db.php';

header('Cache-Control: no-store');

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int)$_SESSION['user_id'];

$username = htmlspecialchars(
    (string)($_SESSION['username'] ?? 'Player'),
    ENT_QUOTES,
    'UTF-8'
);

$csrfToken = htmlspecialchars(
    $_SESSION['csrf_token'],
    ENT_QUOTES,
    'UTF-8'
);

try {
    $stmt = $conn->prepare(
        "SELECT theme, image_mode, board_size,
                music_enabled, reduced_motion, auto_theme
         FROM p3_preferences
         WHERE user_id = ?"
    );

    $stmt->bind_param('i', $userId);
    $stmt->execute();

    $prefs = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();
} catch (mysqli_sql_exception $e) {
    error_log('Game preferences unavailable: ' . $e->getMessage());
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    header('Cache-Control: no-store');
    header('Location: offline.php', true, 303);
    exit;
}

$boardSize = (int)($prefs['board_size'] ?? 4);

if (!in_array($boardSize, [3, 4, 6, 8, 10], true)) {
    $boardSize = 4;
}

$imageMode = $prefs['image_mode'] ?? 'santa';

if (!in_array($imageMode, ['santa', 'snowman', 'tree'], true)) {
    $imageMode = 'santa';
}

$theme = ($prefs['theme'] ?? 'day') === 'night'
    ? 'night'
    : 'day';

$reducedMotion = (int)($prefs['reduced_motion'] ?? 0);

$autoTheme = (int)($prefs['auto_theme'] ?? 0);

$musicEnabled = (int)($prefs['music_enabled'] ?? 0);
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

    <meta name="csrf-token"
          content="<?= $csrfToken ?>">

    <title>Play | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">

    <link rel="stylesheet" href="css/game.css">

    <script src="js/themes.js" defer></script>

    <script src="js/puzzle.js" defer></script>

    <script src="js/audio.js" defer></script>
    <script src="js/magic.js" defer></script>
    <script src="js/game.js" defer></script>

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

        <a href="game.php" aria-current="page">
            Play
        </a>

        <a href="leaderboard.php">Leaderboard</a>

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
      class="game-page"
      data-music-preference="<?= $musicEnabled ?>">

    <section class="game-intro">

        <p class="game-eyebrow">
            WINTER PUZZLE CHALLENGE
        </p>

        <h1>Santa's Sliding Puzzle</h1>

        <p>
            Restore the magical Christmas picture
            by sliding tiles into their correct positions.
        </p>

    </section>

    <section id="visit-only-fallback"
             class="game-panel"
             style="margin-bottom: 20px;">
        <h2>Visit-only Mode</h2>
        <p id="fallback-message" class="magic-description"
           role="status" aria-live="polite">
            If the online game is unavailable, you can continue playing
            in temporary mode. Temporary scores and progress will not be saved.
        </p>
        <a id="visit-only-link" href="offline.php"
           class="game-button secondary">Play in Visit-only Mode</a>
    </section>

    <div class="game-layout">

        <!-- Left panel: game settings -->

        <aside class="game-panel game-settings">

            <h2>Game Settings</h2>

            <div class="game-field">

                <label for="board-size">
                    Board Size
                </label>

                <select id="board-size">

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

                <label for="image-mode">
                    Christmas Picture
                </label>

                <select id="image-mode">

                    <option value="santa"
                        <?= $imageMode === 'santa'
                            ? 'selected'
                            : '' ?>>

                        Santa Claus

                    </option>

                    <option value="snowman"
                        <?= $imageMode === 'snowman'
                            ? 'selected'
                            : '' ?>>

                        Snowman

                    </option>

                    <option value="tree"
                        <?= $imageMode === 'tree'
                            ? 'selected'
                            : '' ?>>

                        Christmas Tree

                    </option>

                </select>

            </div>

            <div class="difficulty-box">

                <span>Predicted Difficulty</span>

                <strong id="predicted-difficulty">
                    Normal
                </strong>

                <p id="prediction-explanation">
                    Difficulty adapts to your completed games.
                </p>

            </div>

            <button type="button"
                    id="start-game"
                    class="game-button primary">

                Start New Game

            </button>

            <button type="button"
                    id="reset-game"
                    class="game-button secondary"
                    disabled>

                Reset Game

            </button>

            <button type="button"
                    id="abandon-game"
                    class="game-button secondary"
                    disabled>

                Abandon Game

            </button>

            <h2>Game Assistance</h2>
            <p id="magic-uses" aria-live="polite">Start a game to see available assistance.</p>
            <p id="magic-status" role="status"></p>
            <p id="assistance-category">Leaderboard: Unassisted</p>
            <button type="button" id="magic-refresh" class="game-button secondary">Refresh Magic</button>

            <button type="button"
                    id="hint-button"
                    class="game-button secondary"
                    disabled>

                💡 Magic Hint (1 Point)

            </button>

            <button type="button"
                    id="preview-button"
                    class="game-button secondary"
                    disabled>

                🖼️ Picture Preview (2 Points)

            </button>

            <button type="button"
                    id="music-button"
                    class="game-button secondary"
                    aria-pressed="false">

                🎵 Music On

            </button>

            <label class="game-checkbox">

                <input type="checkbox"
                       id="show-numbers"
                       checked>

                Show tile numbers

            </label>

        </aside>

        <!-- Center panel: puzzle board -->

        <section class="game-panel game-main">

            <div class="game-stats">

                <div class="game-stat">

                    <span>Moves</span>

                    <strong id="move-count">0</strong>

                </div>

                <div class="game-stat">

                    <span>Time</span>

                    <strong id="game-timer">00:00</strong>

                </div>

                <div class="game-stat">

                    <span>Difficulty</span>

                    <strong id="current-difficulty">
                        Normal
                    </strong>

                </div>

            </div>

            <div id="puzzle-container"
                 class="puzzle-container">

                <div id="puzzle-board"
                     class="puzzle-board"
                     role="group"
                     aria-label="Sliding puzzle board">

                    <p class="puzzle-placeholder">
                        Select your settings and start a new game.
                    </p>

                </div>

                <div id="preview-overlay"
                     class="preview-overlay"
                     hidden>

                    <img id="preview-image"
                         src="images/<?= $imageMode ?>.png"
                         alt="Completed Christmas puzzle">

                </div>

            </div>

            <div id="game-status"
                 class="game-status"
                 role="status"
                 aria-live="polite">

                Ready to play!

            </div>

            <div id="victory-message"
                 class="victory-message"
                 role="status"
                 hidden>

                <div class="victory-icon">🎉</div>

                <h2>Congratulations!</h2>

                <p>You restored the Christmas magic!</p>

                <p id="victory-details"></p>

            </div>

            <div class="keyboard-help">

                <strong>Keyboard Controls</strong>

                <p>
                    Use Tab or arrow keys to focus a tile.
                    Press Enter or Space to move it.
                </p>

            </div>

        </section>

        <!-- Right panel: preview and player statistics -->

        <aside class="game-panel game-sidebar">

            <h2>Christmas Picture</h2>
            <p>Use Picture Preview to reveal the completed image temporarily.</p>

            <img id="reference-image"
                 class="reference-image" hidden
                 src="images/<?= $imageMode ?>.png"
                 alt="Christmas puzzle reference picture">

            <h2>Magic Resources</h2>

            <div class="magic-balance">

                <span>✨ Magic Points</span>

                <strong id="magic-balance" aria-live="polite">—</strong>

            </div>

            <p class="magic-description">
                Complete puzzles to earn magic points.
                Spend them on special assistance.
            </p>

            <h2>Your Statistics</h2>

            <div class="player-stat">

                <span>Completed Games</span>

                <strong id="completed-games">0</strong>

            </div>

            <div class="player-stat">

                <span>Average Moves</span>

                <strong id="average-moves">—</strong>

            </div>

            <div class="player-stat">

                <span>Average Time</span>

                <strong id="average-time">—</strong>

            </div>

            <div class="player-stat">

                <span>Abandoned Games</span>

                <strong id="abandoned-games">0</strong>

            </div>

            <h2>Recent Games</h2>

            <div id="recent-games">

                <p>No game history yet.</p>

            </div>

            <a href="leaderboard.php"
               class="game-button secondary">

                View Leaderboard

            </a>

        </aside>

    </div>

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