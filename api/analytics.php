<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/adaptive.php';

require_method('GET');

$userId = require_auth();

$conn = db();

/**
 * Calculate evaluation metrics.
 *
 * Empty datasets return null metrics instead of
 * misleading zero accuracy or zero error.
 */
function analytics_metrics(
    array $rows,
    string $predictionKey
): array
{
    $count = count($rows);

    if ($count === 0) {
        return [
            'evaluated_runs' => 0,
            'correct_predictions' => 0,
            'incorrect_predictions' => 0,
            'accuracy_pct' => null,
            'error_rate_pct' => null,
            'mae' => null
        ];
    }

    $correct = 0;
    $absoluteError = 0;

    foreach ($rows as $row) {

        $prediction = $row[$predictionKey];

        $target = $row['target_difficulty'];

        if ($prediction === $target) {
            $correct++;
        }

        $absoluteError += abs(
            adaptive_level($prediction) -
            adaptive_level($target)
        );
    }

    $incorrect = $count - $correct;

    return [
        'evaluated_runs' => $count,

        'correct_predictions' => $correct,

        'incorrect_predictions' => $incorrect,

        'accuracy_pct' => round(
            $correct / $count * 100,
            2
        ),

        'error_rate_pct' => round(
            $incorrect / $count * 100,
            2
        ),

        'mae' => round(
            $absoluteError / $count,
            4
        )
    ];
}

/**
 * Read overall game statistics.
 *
 * Only the authenticated user's data is returned.
 */
function analytics_summary(
    mysqli $conn,
    int $userId
): array
{
    $stmt = $conn->prepare(
        "SELECT
            COUNT(*) AS total_sessions,

            COALESCE(
                SUM(run_status = 'completed'),
                0
            ) AS completed_games,

            COALESCE(
                SUM(run_status = 'abandoned'),
                0
            ) AS abandoned_games,

            COALESCE(
                SUM(run_status = 'playing'),
                0
            ) AS active_games,

            AVG(
                CASE
                    WHEN run_status = 'completed'
                    THEN moves
                END
            ) AS average_moves,

            AVG(
                CASE
                    WHEN run_status = 'completed'
                    THEN elapsed_seconds
                END
            ) AS average_seconds,

            COALESCE(
                SUM(
                    run_status = 'completed'
                    AND assistance_used = 1
                ),
                0
            ) AS assisted_games

         FROM game_sessions

         WHERE user_id = ?"
    );

    $stmt->bind_param('i', $userId);

    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return [
        'total_sessions' =>
            (int)$row['total_sessions'],

        'completed_games' =>
            (int)$row['completed_games'],

        'abandoned_games' =>
            (int)$row['abandoned_games'],

        'active_games' =>
            (int)$row['active_games'],

        'average_moves' =>
            $row['average_moves'] === null
                ? null
                : round(
                    (float)$row['average_moves'],
                    2
                ),

        'average_seconds' =>
            $row['average_seconds'] === null
                ? null
                : round(
                    (float)$row['average_seconds'],
                    2
                ),

        'assisted_games' =>
            (int)$row['assisted_games']
    ];
}

/**
 * Read the latest 30 completed games.
 *
 * Returned in chronological order for charts.
 */
function analytics_performance(
    mysqli $conn,
    int $userId
): array
{
    $stmt = $conn->prepare(
        "SELECT
            id,
            size,
            difficulty,
            image_mode,
            moves,
            elapsed_seconds,
            assistance_used,
            updated_at

         FROM game_sessions

         WHERE user_id = ?
         AND run_status = 'completed'

         ORDER BY updated_at DESC, id DESC

         LIMIT 30"
    );

    $stmt->bind_param('i', $userId);

    $stmt->execute();

    $result = $stmt->get_result();

    $rows = [];

    while ($row = $result->fetch_assoc()) {

        $rows[] = [
            'session_id' => (int)$row['id'],

            'size' => (int)$row['size'],

            'difficulty' => $row['difficulty'],

            'image_mode' => $row['image_mode'],

            'moves' => (int)$row['moves'],

            'elapsed_seconds' =>
                (int)$row['elapsed_seconds'],

            'assistance_used' =>
                (bool)$row['assistance_used'],

            'completed_at' =>
                $row['updated_at']
        ];
    }

    $stmt->close();

    return array_reverse($rows);
}

/**
 * Read prediction events and match them to games.
 *
 * Predictions are recorded before game completion.
 * Never recompute historical predictions using
 * future game results.
 */
function analytics_evaluation(
    mysqli $conn,
    int $userId
): array
{
    $stmt = $conn->prepare(
        "SELECT
            a.id AS event_id,
            a.payload,
            a.created_at AS predicted_at,

            g.id AS session_id,
            g.run_id,
            g.size,
            g.difficulty,
            g.moves,
            g.elapsed_seconds,
            g.assistance_used,
            g.run_status,
            g.updated_at

         FROM analytics_events a

         LEFT JOIN game_sessions g

            ON g.user_id = a.user_id

            AND g.run_id = JSON_UNQUOTE(
                JSON_EXTRACT(
                    a.payload,
                    '$.run_id'
                )
            )

         WHERE a.user_id = ?

         AND a.event_type =
             'difficulty_prediction'

         ORDER BY a.id ASC"
    );

    $stmt->bind_param('i', $userId);

    $stmt->execute();

    $result = $stmt->get_result();

    $evaluated = [];

    $predictionEvents = 0;

    $excludedAbandoned = 0;

    $excludedPlaying = 0;

    $excludedInvalid = 0;

    $excludedDuplicate = 0;

    $seen = [];

    while ($row = $result->fetch_assoc()) {

        $predictionEvents++;

        $payload = json_decode(
            $row['payload'],
            true
        );

        // Validate the prediction snapshot.

        if (
            !is_array($payload) ||
            $row['session_id'] === null ||
            ($payload['model'] ?? null)
                !== ADAPTIVE_MODEL ||
            ($payload['session_id'] ?? null)
                !== (int)$row['session_id']
        ) {
            $excludedInvalid++;
            continue;
        }

        $adaptive =
            $payload['predicted_difficulty']
            ?? null;

        $baseline =
            $payload['baseline_difficulty']
            ?? null;

        $historyCount =
            $payload['history_count']
            ?? null;

        if (
            !is_string($adaptive) ||
            !valid_difficulty($adaptive) ||
            $baseline !== 'normal' ||
            $adaptive !== $row['difficulty'] ||
            !is_int($historyCount) ||
            $historyCount < 0 ||
            $historyCount > ADAPTIVE_WINDOW ||
            !isset($payload['history']) ||
            !is_array($payload['history']) ||
            count($payload['history'])
                !== $historyCount
        ) {
            $excludedInvalid++;
            continue;
        }

        $sessionId = (int)$row['session_id'];

        // Defensive duplicate protection.

        if (isset($seen[$sessionId])) {
            $excludedDuplicate++;
            continue;
        }

        $seen[$sessionId] = true;

        // Incomplete games have no observed target.

        if ($row['run_status'] === 'abandoned') {
            $excludedAbandoned++;
            continue;
        }

        if ($row['run_status'] === 'playing') {
            $excludedPlaying++;
            continue;
        }

        if ($row['run_status'] !== 'completed') {
            $excludedInvalid++;
            continue;
        }

        $moves = (int)$row['moves'];

        $seconds =
            (int)$row['elapsed_seconds'];

        // Observed performance proxy.
        // This is not an independent skill label.

        $target = adaptive_target(
            $moves,
            $seconds
        );

        $evaluated[] = [
            'session_id' => $sessionId,

            'event_id' => (int)$row['event_id'],

            'run_id' => $row['run_id'],

            'size' => (int)$row['size'],

            'moves' => $moves,

            'elapsed_seconds' => $seconds,

            'assistance_used' =>
                (bool)$row['assistance_used'],

            'history_count' => $historyCount,

            'cold_start' => $historyCount === 0,

            'adaptive_prediction' => $adaptive,

            'baseline_prediction' => $baseline,

            'target_difficulty' => $target,

            'adaptive_error' =>
                $adaptive === $target ? 0 : 1,

            'baseline_error' =>
                $baseline === $target ? 0 : 1,

            'adaptive_absolute_error' => abs(
                adaptive_level($adaptive) -
                adaptive_level($target)
            ),

            'baseline_absolute_error' => abs(
                adaptive_level($baseline) -
                adaptive_level($target)
            ),

            'predicted_at' =>
                $row['predicted_at'],

            'completed_at' =>
                $row['updated_at']
        ];
    }

    $stmt->close();

    $adaptiveMetrics = analytics_metrics(
        $evaluated,
        'adaptive_prediction'
    );

    $baselineMetrics = analytics_metrics(
        $evaluated,
        'baseline_prediction'
    );

    $accuracyDifference = null;

    $maeDifference = null;

    $maeReduction = null;

    if (count($evaluated) > 0) {

        $accuracyDifference = round(
            (
                $adaptiveMetrics[
                    'correct_predictions'
                ] -
                $baselineMetrics[
                    'correct_predictions'
                ]
            ) / count($evaluated) * 100,
            2
        );

        $adaptiveErrorSum = array_sum(
            array_column(
                $evaluated,
                'adaptive_absolute_error'
            )
        );

        $baselineErrorSum = array_sum(
            array_column(
                $evaluated,
                'baseline_absolute_error'
            )
        );

        $maeDifference = round(
            (
                $baselineErrorSum -
                $adaptiveErrorSum
            ) / count($evaluated),
            4
        );

        if ($baselineErrorSum > 0) {

            $maeReduction = round(
                (
                    $baselineErrorSum -
                    $adaptiveErrorSum
                ) / $baselineErrorSum * 100,
                2
            );
        }
    }

    return [
        'method' =>
            'sequential_logged_prediction',

        'target_definition' =>
            'observed_performance_proxy',

        'adaptive_model' => ADAPTIVE_MODEL,

        'baseline_model' => 'fixed_normal_v1',

        'prediction_events' =>
            $predictionEvents,

        'evaluated_runs' =>
            count($evaluated),

        'excluded_abandoned' =>
            $excludedAbandoned,

        'excluded_playing' =>
            $excludedPlaying,

        'excluded_invalid' =>
            $excludedInvalid,

        'excluded_duplicate' =>
            $excludedDuplicate,

        'adaptive' => $adaptiveMetrics,

        'baseline' => $baselineMetrics,

        'accuracy_difference_pp' =>
            $accuracyDifference,

        'mae_difference' =>
            $maeDifference,

        'mae_reduction_pct' =>
            $maeReduction,

        // Limit table display to the latest 50
        // evaluated runs. Metrics use all valid runs.

        'rows' => array_slice(
            array_reverse($evaluated),
            0,
            50
        ),

        'display_limit' => 50
    ];
}

/**
 * Return the latest recorded prediction event.
 */
function analytics_latest_prediction(
    mysqli $conn,
    int $userId
): ?array
{
    $stmt = $conn->prepare(
        "SELECT
            id,
            payload,
            created_at

         FROM analytics_events

         WHERE user_id = ?

         AND event_type =
             'difficulty_prediction'

         ORDER BY id DESC

         LIMIT 1"
    );

    $stmt->bind_param('i', $userId);

    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$row) {
        return null;
    }

    $payload = json_decode(
        $row['payload'],
        true
    );

    if (!is_array($payload)) {
        return null;
    }

    return [
        'event_id' => (int)$row['id'],

        'created_at' => $row['created_at'],

        'prediction' => $payload
    ];
}

// ==============================================
// MAIN API HANDLER
// ==============================================

$inTransaction = false;

try {

    // Consistent read snapshot across all queries.

    $conn->query(
        "SET TRANSACTION ISOLATION LEVEL
         REPEATABLE READ"
    );

    $conn->begin_transaction(
        MYSQLI_TRANS_START_READ_ONLY
    );

    $inTransaction = true;

    $summary = analytics_summary(
        $conn,
        $userId
    );

    $prediction = adaptive_for_user(
        $conn,
        $userId
    );

    $performance = analytics_performance(
        $conn,
        $userId
    );

    $evaluation = analytics_evaluation(
        $conn,
        $userId
    );

    $latestPrediction =
        analytics_latest_prediction(
            $conn,
            $userId
        );

    $conn->commit();

    $inTransaction = false;

    success([
        'summary' => $summary,

        'current_prediction' => $prediction,

        'performance_history' => $performance,

        'evaluation' => $evaluation,

        'latest_prediction_event' =>
            $latestPrediction,

        'limitations' => [
            'Small sample sizes limit conclusions.',

            'Target difficulty is a rule-based '
            . 'performance proxy, not an '
            . 'independent skill label.',

            'Different board sizes may require '
            . 'different numbers of moves.',

            'Hints and previews may affect '
            . 'observed performance.',

            'Elapsed time may include idle time.',

            'Abandoned and unfinished games '
            . 'are excluded from error metrics.',

            'Assigned difficulty influences '
            . 'the observed game performance.',

            'Logged sequential evaluation does '
            . 'not establish causal improvement.'
        ],

        'generated_at' => gmdate('c')
    ]);

} catch (Throwable $e) {

    if ($inTransaction) {
        $conn->rollback();
    }

    error_log(
        'Analytics API: ' . $e->getMessage()
    );

    fail(
        'Analytics service unavailable. '
        . 'Please try again.',
        503
    );
}
