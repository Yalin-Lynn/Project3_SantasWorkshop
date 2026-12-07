<?php
declare(strict_types=1);

header('Cache-Control: no-store');
?>

<!DOCTYPE html>
<html lang="en"
      data-theme="day"
      data-reduced-motion="false"
      data-auto-theme="false">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Visit-only Mode | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/game.css">
    <link rel="stylesheet" href="css/offline.css">

    <script src="js/puzzle.js" defer></script>
    <script src="js/offline.js" defer></script>

</head>

<body>

<a class="skip-link" href="#main-content">
    Skip to main content
</a>

<header class="game-header">

    <div class="game-brand">

        <a href="offline.php">
            🎅 Santa's Workshop
        </a>

    </div>

    <nav aria-label="Main navigation">

        <a href="offline.php" aria-current="page">
            Visit-only Mode
        </a>

        <a href="game.php">
            Return to Online Game
        </a>

    </nav>

    <div class="game-user">
        Temporary Player
    </div>

</header>

<main id="main-content"
      class="game-page offline-page">

    <section class="game-intro">

        <p class="game-eyebrow">
            VISIT-ONLY GAME MODE
        </p>

        <h1>🎄 Santa's Temporary Workshop</h1>

        <p>
            Enjoy the Christmas sliding puzzle
            without a database connection.
        </p>

    </section>

    <section class="offline-notice"
             aria-labelledby="offline-notice-title">

        <h2 id="offline-notice-title">
            ⚠️ Temporary Game Mode
        </h2>

        <p>
            You are playing without database storage.
            Your progress exists only during this page visit.
        </p>

        <p>
            Scores, magic points, achievements,
            story progress and leaderboard records
            will not be saved or synchronized later.
        </p>

        <a href="game.php"
           class="game-button secondary">

            Retry Online Mode

        </a>

    </section>

    <div class="game-layout">

        <!-- Left panel -->

        <aside class="game-panel game-settings">

            <h2>Game Settings</h2>

            <div class="game-field">

                <label for="offline-size">
                    Board Size
                </label>

                <select id="offline-size">

                    <option value="3">3 × 3</option>
                    <option value="4" selected>4 × 4</option>
                    <option value="6">6 × 6</option>
                    <option value="8">8 × 8</option>
                    <option value="10">10 × 10</option>

                </select>

            </div>

            <div class="game-field">

                <label for="offline-image">
                    Christmas Picture
                </label>

                <select id="offline-image">

                    <option value="santa">
                        Santa Claus
                    </option>

                    <option value="snowman">
                        Snowman
                    </option>

                    <option value="tree">
                        Christmas Tree
                    </option>

                </select>

            </div>

            <div class="difficulty-box">

                <span>Difficulty</span>

                <strong>Normal</strong>

                <p>
                    Adaptive difficulty is unavailable
                    without saved game history.
                </p>

            </div>

            <button type="button"
                    id="offline-start"
                    class="game-button primary">

                Start Temporary Game

            </button>

            <button type="button"
                    id="offline-reset"
                    class="game-button secondary"
                    disabled>

                Reset Game

            </button>

            <button type="button"
                    id="offline-abandon"
                    class="game-button secondary"
                    disabled>

                Abandon Game

            </button>

            <label class="game-checkbox">

                <input type="checkbox"
                       id="offline-numbers"
                       checked>

                Show tile numbers

            </label>

            <h2>Accessibility</h2>

            <button type="button"
                    id="offline-theme"
                    class="game-button secondary"
                    aria-pressed="false">

                🌙 Night Mode

            </button>

            <label class="game-checkbox">

                <input type="checkbox"
                       id="offline-motion">

                Reduce motion

            </label>

        </aside>

        <!-- Center panel -->

        <section class="game-panel game-main">

            <div class="game-stats">

                <div class="game-stat">

                    <span>Moves</span>

                    <strong id="offline-moves">
                        0
                    </strong>

                </div>

                <div class="game-stat">

                    <span>Time</span>

                    <strong id="offline-timer">
                        00:00
                    </strong>

                </div>

                <div class="game-stat">

                    <span>Difficulty</span>

                    <strong>Normal</strong>

                </div>

            </div>

            <div class="puzzle-container">

                <div id="offline-board"
                     class="puzzle-board"
                     role="group"
                     aria-label="Temporary sliding puzzle">

                    <p class="puzzle-placeholder">
                        Choose your settings and
                        start a temporary game.
                    </p>

                </div>

            </div>

            <div id="offline-status"
                 class="game-status"
                 role="status"
                 aria-live="polite">

                Ready to play in visit-only mode.

            </div>

            <div id="offline-victory"
                 class="victory-message"
                 role="status"
                 hidden>

                <div class="victory-icon"
                     aria-hidden="true">
                    🎉
                </div>

                <h2>Congratulations!</h2>

                <p>
                    You restored the Christmas magic!
                </p>

                <p id="offline-victory-details"></p>

                <p>
                    This result is temporary
                    and has not been saved.
                </p>

            </div>

            <div class="keyboard-help">

                <strong>Keyboard Controls</strong>

                <p>
                    Use Tab to enter the puzzle.
                    Use arrow keys to focus a tile.
                    Press Enter or Space to move it.
                </p>

            </div>

        </section>

        <!-- Right panel -->

        <aside class="game-panel game-sidebar">

            <h2>Christmas Picture</h2>

            <img id="offline-reference"
                 class="reference-image"
                 src="images/santa.png"
                 alt="Completed Christmas puzzle">

            <h2>Current Visit Statistics</h2>

            <div class="player-stat">

                <span>Completed Games</span>

                <strong id="offline-completed">
                    0
                </strong>

            </div>

            <div class="player-stat">

                <span>Abandoned Games</span>

                <strong id="offline-abandoned">
                    0
                </strong>

            </div>

            <div class="player-stat">

                <span>Average Moves</span>

                <strong id="offline-average-moves">
                    —
                </strong>

            </div>

            <div class="player-stat">

                <span>Average Time</span>

                <strong id="offline-average-time">
                    —
                </strong>

            </div>

            <h2>Storage Status</h2>

            <div class="offline-storage-status">

                <strong>Visit-only</strong>

                <p>
                    No database writes.
                    No persistent game records.
                </p>

            </div>

            <h2>Unavailable Features</h2>

            <ul class="offline-feature-list">

                <li>Global leaderboard</li>

                <li>Magic resources</li>

                <li>Saved achievements</li>

                <li>Story progression</li>

                <li>Collaborative challenges</li>

                <li>Adaptive analytics</li>

            </ul>

        </aside>

    </div>

</main>

<footer class="game-footer">

    <p>
        Santa's Workshop |
        CSC 6370 Web Programming |
        Winter 2026
    </p>

    <p>
        Visit-only Mode · No Persistent Storage
    </p>

</footer>

</body>

</html>
