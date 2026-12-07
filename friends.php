<?php
declare(strict_types=1);

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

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

$stmt = $conn->prepare("
    SELECT theme, reduced_motion, auto_theme,
           board_size, image_mode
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

$boardSize = (int)($prefs['board_size'] ?? 4);

if (!in_array($boardSize, [3, 4, 6, 8, 10], true)) {
    $boardSize = 4;
}

$imageMode = $prefs['image_mode'] ?? 'santa';

if (!in_array($imageMode, ['santa', 'snowman', 'tree'], true)) {
    $imageMode = 'santa';
}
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

    <title>Friends | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/social.css">

    <script src="js/themes.js" defer></script>
    <script src="js/friends.js" defer></script>

</head>

<body>

<a class="skip-link" href="#main-content">
    Skip to main content
</a>

<header class="social-header">

    <h1>
        <a href="index.php">
            🎅 Santa's Workshop
        </a>
    </h1>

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

    <p class="social-welcome">
        Welcome, <?= $username ?>
    </p>

</header>

<main id="main-content" class="social-page">

    <section class="social-hero">

        <div class="social-hero-icon"
             aria-hidden="true">
            🤝
        </div>

        <h1>Friends &amp; Challenges</h1>

        <p>
            Connect with friends and restore
            Christmas magic together!
        </p>

    </section>

    <div id="social-status"
         class="social-status"
         role="status"
         aria-live="polite">

        Loading your friends...

    </div>

    <div class="social-statistics">

        <div class="social-stat">

            <span aria-hidden="true">👥</span>

            <strong id="friend-count">—</strong>

            <p>Friends</p>

        </div>

        <div class="social-stat">

            <span aria-hidden="true">📩</span>

            <strong id="incoming-count">—</strong>

            <p>Friend Requests</p>

        </div>

        <div class="social-stat">

            <span aria-hidden="true">🧩</span>

            <strong id="active-count">—</strong>

            <p>Active Challenges</p>

        </div>

        <div class="social-stat">

            <span aria-hidden="true">🏆</span>

            <strong id="completed-count">—</strong>

            <p>Completed Challenges</p>

        </div>

    </div>

    <div class="social-toolbar">

        <button type="button"
                id="refresh-social"
                class="social-button secondary">

            Refresh

        </button>

        <a href="#challenge-section"
           class="social-button secondary">

            My Challenges

        </a>

    </div>

    <!-- Find Friends -->

    <section class="social-panel">

        <h2>🔍 Find Friends</h2>

        <p>
            Search for another player by username.
        </p>

        <form id="friend-search-form">

            <label for="friend-search">
                Username
            </label>

            <div class="social-search-row">

                <input type="search"
                       id="friend-search"
                       maxlength="50"
                       placeholder="Enter username..."
                       required>

                <button type="submit"
                        class="social-button">

                    Search

                </button>

            </div>

        </form>

        <div id="search-results"
             class="social-list"
             aria-live="polite">

            <p class="social-empty">
                Search for a player to get started.
            </p>

        </div>

    </section>

    <!-- Friend Requests -->

    <div class="social-grid">

        <section class="social-panel">

            <h2>📥 Incoming Friend Requests</h2>

            <div id="incoming-friends"
                 class="social-list">

                <p class="social-empty">
                    Loading requests...
                </p>

            </div>

        </section>

        <section class="social-panel">

            <h2>📤 Outgoing Friend Requests</h2>

            <div id="outgoing-friends"
                 class="social-list">

                <p class="social-empty">
                    Loading requests...
                </p>

            </div>

        </section>

    </div>

    <!-- Accepted Friends -->

    <section class="social-panel">

        <h2>👥 My Friends</h2>

        <p>
            Invite an accepted friend to solve
            a shared Christmas puzzle.
        </p>

        <div id="accepted-friends"
             class="social-list">

            <p class="social-empty">
                Loading friends...
            </p>

        </div>

    </section>

    <!-- Create Challenge -->

    <section id="create-challenge-section"
             class="social-panel"
             hidden>

        <h2>🎄 Create Collaborative Challenge</h2>

        <form id="create-challenge-form">

            <p>
                Invite:
                <strong id="selected-friend-name"></strong>
            </p>

            <div class="social-grid">

                <div class="social-field">

                    <label for="challenge-size">
                        Board Size
                    </label>

                    <select id="challenge-size">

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

                <div class="social-field">

                    <label for="challenge-image">
                        Christmas Picture
                    </label>

                    <select id="challenge-image">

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

            </div>

            <p class="social-note">

                Both players will share the same
                server-controlled puzzle board.
                The challenge begins after your
                friend accepts the invitation.

            </p>

            <div class="social-actions">

                <button type="submit"
                        class="social-button">

                    Send Challenge Invitation

                </button>

                <button type="button"
                        id="cancel-challenge"
                        class="social-button secondary">

                    Cancel

                </button>

            </div>

        </form>

    </section>

    <!-- Challenge Invitations -->

    <section id="challenge-section"
             class="social-panel">

        <h2>🧩 Collaborative Challenges</h2>

        <p>
            Accept invitations, join active puzzles,
            and review completed challenges.
        </p>

        <h3>Incoming Challenge Invitations</h3>

        <div id="incoming-challenges"
             class="social-list">

            <p class="social-empty">
                Loading invitations...
            </p>

        </div>

        <h3>Waiting for Acceptance</h3>

        <div id="waiting-challenges"
             class="social-list">

            <p class="social-empty">
                Loading challenges...
            </p>

        </div>

        <h3>Active Challenges</h3>

        <div id="active-challenges"
             class="social-list">

            <p class="social-empty">
                Loading challenges...
            </p>

        </div>

        <h3>Completed Challenges</h3>

        <div id="completed-challenges"
             class="social-list">

            <p class="social-empty">
                Loading challenges...
            </p>

        </div>

        <h3>Declined Challenges</h3>

        <div id="declined-challenges"
             class="social-list">

            <p class="social-empty">
                Loading challenges...
            </p>

        </div>

    </section>

    <!-- Declined Friend Requests -->

    <section class="social-panel">

        <h2>Friend Request History</h2>

        <div id="declined-friends"
             class="social-list">

            <p class="social-empty">
                Loading history...
            </p>

        </div>

    </section>

</main>

<footer>

    <p>
        Santa's Workshop |
        CSC 6370 Web Programming |
        Winter 2026
    </p>

</footer>

</body>

</html>