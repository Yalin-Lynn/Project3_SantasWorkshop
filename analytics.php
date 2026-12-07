<?php
declare(strict_types=1);

session_start();

if (empty($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/api/db.php';

$userId = (int)$_SESSION['user_id'];
$conn = db();

$theme = 'day';
$reducedMotion = false;
$autoTheme = false;

$stmt = $conn->prepare(
    "SELECT theme, reduced_motion, auto_theme
     FROM p3_preferences
     WHERE user_id = ?"
);

$stmt->bind_param('i', $userId);
$stmt->execute();

$preferences = $stmt->get_result()->fetch_assoc();

$stmt->close();

if ($preferences) {
    $theme = $preferences['theme'] === 'night'
        ? 'night'
        : 'day';

    $reducedMotion =
        (bool)$preferences['reduced_motion'];

    $autoTheme =
        (bool)$preferences['auto_theme'];
}

session_write_close();
?>
<!DOCTYPE html>
<html lang="en"
      data-theme="<?= htmlspecialchars($theme, ENT_QUOTES, 'UTF-8') ?>"
      data-reduced-motion="<?= $reducedMotion ? 'true' : 'false' ?>"
      data-auto-theme="<?= $autoTheme ? 'true' : 'false' ?>">

<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Player Analytics | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">
    <link rel="stylesheet" href="css/analytics.css">

    <script src="js/themes.js" defer></script>
    <script src="js/analytics.js" defer></script>
</head>

<body>

<a class="analytics-skip-link" href="#main-content">
    Skip to main content
</a>

<header class="analytics-header">

    <a href="index.php" class="analytics-brand">
        🎄 Santa's Workshop
    </a>

    <nav class="analytics-nav" aria-label="Main navigation">
    <?php require __DIR__ . '/includes/navigation.php'; ?>
</nav>

        <a href="index.php">Home</a>

        <a href="game.php">Play</a>

        <a href="leaderboard.php">Leaderboard</a>

        <a href="rewards.php">Rewards</a>

        <a href="story.php">Story</a>

        <a href="friends.php">Friends</a>

        <a href="analytics.php" aria-current="page">
            Analytics
        </a>

        <a href="profile.php">Profile</a>

    </nav>

</header>

<main id="main-content" class="analytics-main">

    <!-- PAGE INTRODUCTION -->

    <section class="analytics-hero">

        <div>
            <p class="analytics-eyebrow">
                PLAYER INSIGHTS · G6
            </p>

            <h1>📊 Player Analytics</h1>

            <p>
                Explore your puzzle performance,
                adaptive difficulty predictions,
                and model evaluation results.
            </p>
        </div>

        <button type="button"
                id="refreshAnalytics"
                class="analytics-button">
            Refresh Data
        </button>

    </section>

    <!-- REQUEST STATUS -->

    <div id="analyticsStatus"
         class="analytics-status"
         role="status"
         aria-live="polite">
        Loading your analytics...
    </div>

    <div id="analyticsError"
         class="analytics-error"
         role="alert"
         hidden>
    </div>

    <div id="analyticsContent"
         aria-busy="true"
         hidden>

        <!-- SUMMARY CARDS -->

        <section aria-labelledby="summaryHeading">

            <h2 id="summaryHeading">
                Performance Overview
            </h2>

            <div class="analytics-stat-grid">

                <article class="analytics-stat">
                    <span class="stat-icon">🏆</span>
                    <h3>Completed Games</h3>
                    <strong id="completedGames">—</strong>
                </article>

                <article class="analytics-stat">
                    <span class="stat-icon">🎯</span>
                    <h3>Next Difficulty</h3>
                    <strong id="nextDifficulty">—</strong>
                </article>

                <article class="analytics-stat">
                    <span class="stat-icon">🧩</span>
                    <h3>Average Moves</h3>
                    <strong id="averageMoves">—</strong>
                </article>

                <article class="analytics-stat">
                    <span class="stat-icon">⏱️</span>
                    <h3>Average Time</h3>
                    <strong id="averageTime">—</strong>
                </article>

                <article class="analytics-stat">
                    <span class="stat-icon">🎮</span>
                    <h3>Total Sessions</h3>
                    <strong id="totalSessions">—</strong>
                </article>

                <article class="analytics-stat">
                    <span class="stat-icon">🚪</span>
                    <h3>Abandoned Games</h3>
                    <strong id="abandonedGames">—</strong>
                </article>

                <article class="analytics-stat">
                    <span class="stat-icon">✨</span>
                    <h3>Assisted Games</h3>
                    <strong id="assistedGames">—</strong>
                </article>

                <article class="analytics-stat">
                    <span class="stat-icon">📈</span>
                    <h3>Evaluated Runs</h3>
                    <strong id="evaluatedRuns">—</strong>
                </article>

            </div>

        </section>

        <!-- CURRENT PREDICTION -->

        <section class="analytics-panel"
                 aria-labelledby="predictionHeading">

            <h2 id="predictionHeading">
                Adaptive Difficulty Prediction
            </h2>

            <p class="analytics-description">
                The next puzzle difficulty is predicted
                using up to three recently completed games.
            </p>

            <div class="prediction-grid">

                <div>
                    <span>Model</span>
                    <strong id="modelName">—</strong>
                </div>

                <div>
                    <span>History Count</span>
                    <strong id="historyCount">—</strong>
                </div>

                <div>
                    <span>Cold Start</span>
                    <strong id="coldStart">—</strong>
                </div>

                <div>
                    <span>Baseline</span>
                    <strong id="baselineDifficulty">—</strong>
                </div>

                <div>
                    <span>Recent Average Moves</span>
                    <strong id="recentAverageMoves">—</strong>
                </div>

                <div>
                    <span>Recent Average Time</span>
                    <strong id="recentAverageTime">—</strong>
                </div>

            </div>

            <div class="prediction-reason">
                <h3>Prediction Reason</h3>
                <p id="predictionReason">—</p>
            </div>

            <h3>Difficulty Rules</h3>

            <div class="difficulty-rule-grid">

                <article class="difficulty-rule easy">
                    <h4>Easy</h4>
                    <p>
                        Average moves above 120
                        or average time above 300 seconds.
                    </p>
                </article>

                <article class="difficulty-rule normal">
                    <h4>Normal</h4>
                    <p>
                        Cold start or performance outside
                        the Easy and Hard thresholds.
                    </p>
                </article>

                <article class="difficulty-rule hard">
                    <h4>Hard</h4>
                    <p>
                        Average moves below 60
                        and average time below 120 seconds.
                    </p>
                </article>

            </div>

            <h3>Recent Completed Games</h3>

            <div class="analytics-table-wrapper"
                 tabindex="0"
                 role="region"
                 aria-label="Recent completed games">

                <table class="analytics-table">

                    <thead>
                        <tr>
                            <th scope="col">Session</th>
                            <th scope="col">Size</th>
                            <th scope="col">Difficulty</th>
                            <th scope="col">Moves</th>
                            <th scope="col">Time</th>
                            <th scope="col">Assisted</th>
                        </tr>
                    </thead>

                    <tbody id="recentHistoryBody">
                    </tbody>

                </table>

            </div>

        </section>

        <!-- PERFORMANCE CHARTS -->

        <section class="analytics-panel"
                 aria-labelledby="performanceHeading">

            <h2 id="performanceHeading">
                Performance History
            </h2>

            <p class="analytics-description">
                Your latest 30 completed games,
                displayed in chronological order.
            </p>

            <div class="analytics-chart-grid">

                <article class="analytics-chart-card">

                    <h3>Moves per Game</h3>

                    <div id="movesChart"
                         class="analytics-chart"
                         role="img"
                         aria-label="Game move history chart">
                    </div>

                </article>

                <article class="analytics-chart-card">

                    <h3>Completion Time</h3>

                    <div id="timeChart"
                         class="analytics-chart"
                         role="img"
                         aria-label="Game completion time chart">
                    </div>

                </article>

            </div>

            <details class="analytics-details">

                <summary>View performance data</summary>

                <div class="analytics-table-wrapper"
                     tabindex="0"
                     role="region"
                     aria-label="Performance history data">

                    <table class="analytics-table">

                        <thead>
                            <tr>
                                <th scope="col">Session</th>
                                <th scope="col">Size</th>
                                <th scope="col">Difficulty</th>
                                <th scope="col">Moves</th>
                                <th scope="col">Time</th>
                                <th scope="col">Assisted</th>
                            </tr>
                        </thead>

                        <tbody id="performanceHistoryBody">
                        </tbody>

                    </table>

                </div>

            </details>

        </section>

        <!-- MODEL COMPARISON -->

        <section class="analytics-panel"
                 aria-labelledby="comparisonHeading">

            <h2 id="comparisonHeading">
                Adaptive vs. Baseline
            </h2>

            <p class="analytics-description">
                Compare recorded adaptive predictions
                against a fixed Normal baseline using
                completed-game performance proxy labels.
            </p>

            <div class="analytics-comparison-grid">

                <article class="analytics-model-card">

                    <h3>Adaptive Model</h3>

                    <p id="adaptiveModelName">
                        recent_3_rule_v1
                    </p>

                    <dl class="analytics-metrics">

                        <div>
                            <dt>Accuracy</dt>
                            <dd id="adaptiveAccuracy">—</dd>
                        </div>

                        <div>
                            <dt>Error Rate</dt>
                            <dd id="adaptiveErrorRate">—</dd>
                        </div>

                        <div>
                            <dt>Ordinal MAE</dt>
                            <dd id="adaptiveMAE">—</dd>
                        </div>

                    </dl>

                </article>

                <article class="analytics-model-card">

                    <h3>Baseline Model</h3>

                    <p id="baselineModelName">
                        fixed_normal_v1
                    </p>

                    <dl class="analytics-metrics">

                        <div>
                            <dt>Accuracy</dt>
                            <dd id="baselineAccuracy">—</dd>
                        </div>

                        <div>
                            <dt>Error Rate</dt>
                            <dd id="baselineErrorRate">—</dd>
                        </div>

                        <div>
                            <dt>Ordinal MAE</dt>
                            <dd id="baselineMAE">—</dd>
                        </div>

                    </dl>

                </article>

            </div>

            <div class="analytics-chart-grid">

                <article class="analytics-chart-card">
                    <h3>Accuracy Comparison</h3>
                    <div id="accuracyChart"
                         class="analytics-chart">
                    </div>
                </article>

                <article class="analytics-chart-card">
                    <h3>Mean Absolute Error</h3>
                    <div id="maeChart"
                         class="analytics-chart">
                    </div>
                </article>

            </div>

            <div class="prediction-grid">

                <div>
                    <span>Accuracy Difference</span>
                    <strong id="accuracyDifference">—</strong>
                </div>

                <div>
                    <span>MAE Difference</span>
                    <strong id="maeDifference">—</strong>
                </div>

                <div>
                    <span>MAE Reduction</span>
                    <strong id="maeReduction">—</strong>
                </div>

            </div>

            <p id="comparisonConclusion"
               class="analytics-conclusion">
            </p>

        </section>

        <!-- EVALUATION DATA ACCOUNTING -->

        <section class="analytics-panel"
                 aria-labelledby="accountingHeading">

            <h2 id="accountingHeading">
                Evaluation Data Accounting
            </h2>

            <div class="prediction-grid">

                <div>
                    <span>Prediction Events</span>
                    <strong id="predictionEvents">—</strong>
                </div>

                <div>
                    <span>Evaluated Runs</span>
                    <strong id="accountingEvaluatedRuns">—</strong>
                </div>

                <div>
                    <span>Excluded Abandoned</span>
                    <strong id="excludedAbandoned">—</strong>
                </div>

                <div>
                    <span>Excluded Playing</span>
                    <strong id="excludedPlaying">—</strong>
                </div>

                <div>
                    <span>Excluded Invalid</span>
                    <strong id="excludedInvalid">—</strong>
                </div>

                <div>
                    <span>Excluded Duplicate</span>
                    <strong id="excludedDuplicate">—</strong>
                </div>

            </div>

            <p class="analytics-description">
                Only valid prediction events associated
                with completed games contribute to
                model evaluation metrics.
            </p>

        </section>

        <!-- PER-RUN EVALUATION -->

        <section class="analytics-panel"
                 aria-labelledby="evaluationHeading">

            <h2 id="evaluationHeading">
                Prediction Evaluation History
            </h2>

            <p class="analytics-description">
                Up to 50 recent evaluated games.
                Error 0 means a matching prediction;
                error 1 means a mismatch.
            </p>

            <div class="analytics-table-wrapper"
                 tabindex="0"
                 role="region"
                 aria-label="Prediction evaluation history">

                <table class="analytics-table">

                    <thead>
                        <tr>
                            <th scope="col">Session</th>
                            <th scope="col">Moves</th>
                            <th scope="col">Time</th>
                            <th scope="col">History</th>
                            <th scope="col">Adaptive</th>
                            <th scope="col">Baseline</th>
                            <th scope="col">Target</th>
                            <th scope="col">Adaptive Error</th>
                            <th scope="col">Baseline Error</th>
                            <th scope="col">Adaptive AE</th>
                            <th scope="col">Baseline AE</th>
                        </tr>
                    </thead>

                    <tbody id="evaluationHistoryBody">
                    </tbody>

                </table>

            </div>

        </section>

        <!-- LATEST PREDICTION EVENT -->

        <section class="analytics-panel"
                 aria-labelledby="latestPredictionHeading">

            <h2 id="latestPredictionHeading">
                Latest Recorded Prediction
            </h2>

            <p class="analytics-description">
                The most recent prediction saved
                when a game was created.
            </p>

            <div class="prediction-grid">

                <div>
                    <span>Event ID</span>
                    <strong id="latestEventId">—</strong>
                </div>

                <div>
                    <span>Session ID</span>
                    <strong id="latestSessionId">—</strong>
                </div>

                <div>
                    <span>Predicted Difficulty</span>
                    <strong id="latestPredictedDifficulty">—</strong>
                </div>

                <div>
                    <span>Recorded At</span>
                    <strong id="latestPredictionTime">—</strong>
                </div>

            </div>

            <details class="analytics-details">

                <summary>View saved prediction snapshot</summary>

                <pre id="latestPredictionSnapshot"
                     class="analytics-json">
                </pre>

            </details>

        </section>

        <!-- METHODOLOGY -->

        <section class="analytics-panel"
                 aria-labelledby="methodHeading">

            <h2 id="methodHeading">
                Evaluation Methodology
            </h2>

            <div class="analytics-method-grid">

                <article>
                    <h3>Sequential Evaluation</h3>
                    <p>
                        Predictions are recorded before
                        the current game is completed.
                        Later outcomes are used only
                        to calculate evaluation errors.
                    </p>
                </article>

                <article>
                    <h3>Accuracy</h3>
                    <p>
                        Correct predictions divided
                        by evaluated runs.
                    </p>
                </article>

                <article>
                    <h3>Error Rate</h3>
                    <p>
                        Incorrect predictions divided
                        by evaluated runs.
                    </p>
                </article>

                <article>
                    <h3>Ordinal MAE</h3>
                    <p>
                        Easy = 0, Normal = 1, Hard = 2.
                        Mean absolute difference between
                        prediction and proxy target.
                    </p>
                </article>

            </div>

        </section>

        <!-- LIMITATIONS -->

        <section class="analytics-panel"
                 aria-labelledby="limitationsHeading">

            <h2 id="limitationsHeading">
                Model Limitations
            </h2>

            <ul id="modelLimitations"
                class="analytics-limitations">
            </ul>

        </section>

        <footer class="analytics-data-footer">

            <p>
                Data generated at:
                <span id="generatedAt">—</span>
            </p>

            <a href="game.php"
               class="analytics-button">
                Return to Workshop
            </a>

        </footer>

    </div>

</main>

<footer class="analytics-footer">
    <p>
        Santa's Workshop · Player Analytics ·
        CSC 6370 Project 3
    </p>
</footer>

</body>
</html>
