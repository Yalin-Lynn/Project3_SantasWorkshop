<?php
declare(strict_types=1);

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';

header('Cache-Control: no-store');

$challengeId = filter_input(
    INPUT_GET,
    'id',
    FILTER_VALIDATE_INT,
    [
        'options' => [
            'min_range' => 1,
            'max_range' => 2147483647
        ]
    ]
);

if (!$challengeId) {
    header('Location: friends.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] =
        bin2hex(random_bytes(32));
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

$stmt = $conn->prepare("
    SELECT theme, reduced_motion, auto_theme
    FROM p3_preferences
    WHERE user_id = ?
");

$stmt->bind_param('i', $userId);
$stmt->execute();

$prefs = $stmt->get_result()->fetch_assoc() ?: [];

$stmt->close();

$theme = ($prefs['theme'] ?? 'day') === 'night'
    ? 'night'
    : 'day';

$reducedMotion = (int)($prefs['reduced_motion'] ?? 0);
$autoTheme = (int)($prefs['auto_theme'] ?? 0);

session_write_close();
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

    <meta name="challenge-id"
          content="<?= (int)$challengeId ?>">

    <title>Collaborative Challenge | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/game.css">
    <link rel="stylesheet" href="css/social.css">

    <script src="js/themes.js" defer></script>
    <script src="js/puzzle.js" defer></script>
    <script src="js/challenge.js" defer></script>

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

        <a href="leaderboard.php">Leaderboard</a>

        <a href="rewards.php">Rewards</a>

        <a href="story.php">Story</a>

        <a href="friends.php" aria-current="page">
            Friends
        </a>

        <a href="analytics.php">Analytics</a>

        <a href="profile.php">Profile</a>

    </nav>

    <div class="game-user">
        Welcome, <?= $username ?>
    </div>

</header>

<main id="main-content"
      class="game-page challenge-page">

    <section class="game-intro">

        <p class="game-eyebrow">
            G5 · COLLABORATIVE PLAY
        </p>

        <h1>🎄 Christmas Team Challenge</h1>

        <p>
            Work together with your friend
            to complete the same Christmas puzzle.
        </p>

        <p>
            Challenge #<?= (int)$challengeId ?>
        </p>

    </section>

    <div class="challenge-layout">

        <!-- Left Panel -->

        <aside class="game-panel">

            <h2>👥 Team Members</h2>

            <div id="challenge-participants"
                 class="challenge-participants">

                <p>Loading players...</p>

            </div>

            <h2>Connection</h2>

            <div id="challenge-connection"
                 class="challenge-connection"
                 data-state="connecting">

                Connecting...

            </div>

            <p class="challenge-note">

                The shared puzzle automatically
                synchronizes with the server
                approximately every two seconds.

            </p>

            <button type="button"
                    id="challenge-refresh"
                    class="game-button secondary">

                Refresh Shared Board

            </button>

            <a href="friends.php"
               class="game-button secondary">

                Back to Friends

            </a>

            <div class="keyboard-help">

                <strong>Keyboard Controls</strong>

                <p>
                    Use Tab to enter the puzzle.
                    Use arrow keys to navigate tiles.
                    Press Enter or Space to move
                    a highlighted tile.
                </p>

            </div>

        </aside>

        <!-- Main Puzzle -->

        <section class="game-panel">

            <h2>🧩 Shared Puzzle Board</h2>

            <div class="game-stats">

                <div class="game-stat">

                    <span>Total Moves</span>

                    <strong id="challenge-moves">
                        —
                    </strong>

                </div>

                <div class="game-stat">

                    <span>State Version</span>

                    <strong id="challenge-version">
                        —
                    </strong>

                </div>

                <div class="game-stat">

                    <span>Status</span>

                    <strong id="challenge-state">
                        Loading
                    </strong>

                </div>

            </div>

            <div class="challenge-board-toolbar">

                <span id="challenge-size-label">
                    Board size: —
                </span>

                <label class="game-checkbox">

                    <input type="checkbox"
                           id="challenge-show-numbers"
                           checked>

                    Show tile numbers

                </label>

            </div>

            <div class="puzzle-container">

                <div id="challenge-board"
                     class="puzzle-board"
                     role="group"
                     aria-label="Collaborative sliding puzzle">

                    <p class="puzzle-placeholder">
                        Loading shared puzzle...
                    </p>

                </div>

            </div>

            <div id="challenge-message"
                 class="game-status"
                 role="status"
                 aria-live="polite">

                Connecting to the challenge server...

            </div>

            <div id="challenge-invitation"
                 class="challenge-invitation"
                 hidden>

                <h2>Challenge Invitation</h2>

                <p>
                    Accept the invitation to
                    begin playing together.
                </p>

                <button type="button"
                        id="challenge-accept"
                        class="game-button primary">

                    Accept Challenge

                </button>

                <button type="button"
                        id="challenge-decline"
                        class="game-button secondary">

                    Decline Challenge

                </button>

            </div>

            <div id="challenge-victory"
                 class="victory-message"
                 hidden>

                <div class="victory-icon"
                     aria-hidden="true">
                    🏆
                </div>

                <h2>Challenge Completed!</h2>

                <p id="challenge-victory-details"></p>

                <p>
                    You restored Christmas magic
                    through teamwork!
                </p>

                <a href="friends.php"
                   class="game-button primary">

                    Return to Friends

                </a>

            </div>

        </section>

        <!-- Right Panel -->

        <aside class="game-panel">

            <h2>🎁 Target Picture</h2>

            <img id="challenge-reference"
                 class="reference-image"
                 alt="Target Christmas puzzle picture"
                 hidden>

            <h2>Team Progress</h2>

            <div class="player-stat">

                <span>Your Moves</span>

                <strong id="challenge-my-moves">
                    —
                </strong>

            </div>

            <div class="player-stat">

                <span>Partner Moves</span>

                <strong id="challenge-partner-moves">
                    —
                </strong>

            </div>

            <h2>Challenge Rules</h2>

            <ul class="challenge-rules">

                <li>
                    Both players share one puzzle.
                </li>

                <li>
                    Only accepted participants
                    can move tiles.
                </li>

                <li>
                    Either player may move
                    a legal tile.
                </li>

                <li>
                    Outdated moves are rejected
                    by the server.
                </li>

                <li>
                    Collaborative results are
                    separate from solo rankings.
                </li>

            </ul>

        </aside>

    </div>

</main>

<footer class="game-footer">

    Santa's Workshop |
    CSC 6370 Web Programming |
    Winter 2026

</footer>

</body>

</html>