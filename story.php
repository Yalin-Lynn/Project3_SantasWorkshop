<?php
session_start();

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/theme.php';

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escape($value)
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

$themeSettings = loadThemeSettings($conn, $userId);

$theme = $themeSettings['theme'] ?? 'day';
$autoTheme = !empty($themeSettings['auto_theme']);
$reducedMotion = !empty($themeSettings['reduced_motion']);

$username = $_SESSION['username'] ?? 'Player';

?>

<!DOCTYPE html>
<html lang="en"
      data-theme="<?= escape($theme) ?>"
      data-auto-theme="<?= $autoTheme ? '1' : '0' ?>"
      data-reduced-motion="<?= $reducedMotion ? '1' : '0' ?>">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="csrf-token"
          content="<?= escape($_SESSION['csrf_token']) ?>">

    <title>Christmas Story | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">

    <script src="js/themes.js" defer></script>
    <script src="js/story.js" defer></script>

</head>

<body>

<a class="skip-link" href="#main-content">
    Skip to main content
</a>

<header class="site-header">

    <nav class="navbar" aria-label="Main navigation">

        <a class="brand" href="index.php">
            🎅 Santa's Workshop
        </a>

        <div class="nav-links">

            <a href="index.php">Home</a>

            <?php if (is_file(__DIR__ . '/game.php')): ?>
                <a href="game.php">Play Puzzle</a>
            <?php endif; ?>

            <a href="profile.php">My Profile</a>

            <a href="rewards.php">Christmas Gifts</a>

            <a href="story.php" aria-current="page">
                Christmas Story
            </a>

        </div>

    </nav>

</header>


<main id="main-content" class="story-page">

    <?php if (!empty($themeSettings['error'])): ?>

        <p role="alert">
            Theme preferences could not be loaded.
            Default settings are being used.
        </p>

    <?php endif; ?>


    <!-- Story introduction -->

    <section class="hero story-hero">

        <div class="story-hero-icon" aria-hidden="true">
            ⭐
        </div>

        <h1>The Lost Christmas Star</h1>

        <p>
            Choose your adventure, solve magical puzzles,
            and help Santa save Christmas!
        </p>

        <p>
            Welcome, <?= escape($username) ?>!
        </p>

    </section>


    <!-- Status messages -->

    <div id="story-message"
         class="story-message"
         role="status"
         aria-live="polite"
         aria-atomic="true">
        Loading your Christmas adventure...
    </div>


    <!-- Story not started -->

    <section id="story-start-panel"
             class="story-panel"
             hidden>

        <div class="story-start-icon" aria-hidden="true">
            📖
        </div>

        <h2>Begin Your Christmas Adventure</h2>

        <p>
            The magical Christmas Star has disappeared.
            Santa needs your help to find it before
            Christmas morning.
        </p>

        <p>
            Your choices will determine your adventure,
            puzzle challenge, and story ending.
        </p>

        <button type="button"
                id="start-story"
                class="story-button">
            Start Adventure
        </button>

    </section>


    <!-- Story progress -->

    <section id="story-progress-panel"
             class="story-panel"
             aria-labelledby="progress-heading"
             hidden>

        <h2 id="progress-heading">
            Adventure Progress
        </h2>

        <div class="story-statistics">

            <div class="story-stat">

                <span>Current Chapter</span>

                <strong id="current-chapter">
                    Not started
                </strong>

            </div>

            <div class="story-stat">

                <span>Selected Route</span>

                <strong id="selected-branch">
                    Not selected
                </strong>

            </div>

            <div class="story-stat">

                <span>Story Status</span>

                <strong id="story-status">
                    Not started
                </strong>

            </div>

        </div>

        <div class="story-progress-container">

            <label for="story-progress">
                Story Progress
            </label>

            <progress id="story-progress"
                      max="100"
                      value="0">
                0%
            </progress>

            <span id="story-progress-text">
                0%
            </span>

        </div>

    </section>


    <!-- Current story chapter -->

    <section id="story-chapter-panel"
             class="story-panel story-chapter-panel"
             aria-labelledby="chapter-title"
             hidden>

        <div id="chapter-icon"
             class="chapter-icon"
             aria-hidden="true">
            🎅
        </div>

        <h2 id="chapter-title" tabindex="-1">
            Your Adventure
        </h2>

        <p id="chapter-narrative"
           class="chapter-narrative">
        </p>

    </section>


    <!-- Puzzle challenge -->

    <section id="story-puzzle-panel"
             class="story-panel story-puzzle-panel"
             aria-labelledby="puzzle-heading"
             hidden>

        <h2 id="puzzle-heading">
            🧩 Your Puzzle Challenge
        </h2>

        <p>
            Complete the required puzzle to unlock
            the next chapter of your adventure.
        </p>

        <div class="story-statistics">

            <div class="story-stat">

                <span>Board Size</span>

                <strong id="required-board-size">
                    —
                </strong>

            </div>

            <div class="story-stat">

                <span>Image Mode</span>

                <strong id="required-image-mode">
                    —
                </strong>

            </div>

            <div class="story-stat">

                <span>Challenge Status</span>

                <strong id="puzzle-status">
                    Not completed
                </strong>

            </div>

        </div>

        <div class="story-actions">

            <button type="button"
                    id="play-story-puzzle"
                    class="story-button"
                    disabled>
                Play Required Puzzle
            </button>

            <button type="button"
                    id="refresh-story"
                    class="story-button secondary">
                Refresh Progress
            </button>

        </div>

        <p id="puzzle-integration-note"
           class="story-note">
            Story puzzle integration is coming soon.
        </p>

    </section>


    <!-- Branch choices -->

    <section id="story-choices-panel"
             class="story-panel"
             aria-labelledby="choices-heading"
             hidden>

        <h2 id="choices-heading">
            Choose Your Next Step
        </h2>

        <p>
            Your choices will shape your Christmas adventure.
        </p>

        <div id="story-choices"
             class="story-choices-grid"
             aria-busy="false">
        </div>

    </section>


    <!-- Story ending -->

    <section id="story-ending-panel"
             class="story-panel story-ending-panel"
             hidden>

        <div class="story-ending-icon"
             aria-hidden="true">
            🎉
        </div>

        <h2>Christmas Saved!</h2>

        <p>
            Congratulations! You have completed
            your Christmas adventure.
        </p>

        <p>
            Restart the story to explore a different route.
        </p>

    </section>


    <!-- Story controls -->

    <section id="story-controls"
             class="story-controls"
             aria-label="Story controls"
             hidden>

        <button type="button"
                id="restart-story"
                class="story-button secondary">
            Restart Story
        </button>

        <a href="index.php"
           class="story-button secondary">
            Back to Home
        </a>

    </section>

    <noscript>

        <p role="alert">
            JavaScript is required to play
            the interactive Christmas story.
        </p>

    </noscript>

</main>


<footer class="site-footer">

    <p>
        Santa's Workshop — Christmas Adventure
    </p>

    <p>
        CSC 6370 Web Programming | Project 3
    </p>

</footer>

</body>

</html>