<?php
declare(strict_types=1);

// G6: Shared adaptive difficulty engine.
// Developer: Yunxue Wu
// Model: Recent-3 Rule-Based Difficulty v1

const ADAPTIVE_MODEL = 'recent_3_rule_v1';
const ADAPTIVE_WINDOW = 3;

/**
 * Calculate a difficulty prediction using
 * previously completed game sessions.
 *
 * History must be ordered newest first.
 */
function adaptive_predict(array $history): array
{
    $history = array_slice(
        $history,
        0,
        ADAPTIVE_WINDOW
    );

    $count = count($history);

    $totalMoves = 0;
    $totalSeconds = 0;

    foreach ($history as $row) {
        $totalMoves += (int)$row['moves'];
        $totalSeconds += (int)$row['elapsed_seconds'];
    }

    $avgMoves = $count > 0
        ? $totalMoves / $count
        : null;

    $avgSeconds = $count > 0
        ? $totalSeconds / $count
        : null;

    $difficulty = 'normal';

    $reason = 'Performance is within the normal range.';

    if ($count === 0) {

        $difficulty = 'normal';

        $reason =
            'Cold start: no completed game history.';

    } elseif (
        $avgMoves < 60 &&
        $avgSeconds < 120
    ) {

        $difficulty = 'hard';

        $reason =
            'Average moves below 60 and time below 120 seconds.';

    } elseif (
        $avgMoves > 120 ||
        $avgSeconds > 300
    ) {

        $difficulty = 'easy';

        $reason =
            'Average moves above 120 or time above 300 seconds.';
    }

    return [
        'model' => ADAPTIVE_MODEL,

        'window_size' => ADAPTIVE_WINDOW,

        'history_count' => $count,

        'cold_start' => $count === 0,

        'average_moves' => $avgMoves === null
            ? null
            : round($avgMoves, 2),

        'average_seconds' => $avgSeconds === null
            ? null
            : round($avgSeconds, 2),

        'predicted_difficulty' => $difficulty,

        'baseline_difficulty' => 'normal',

        'reason' => $reason,

        'history' => $history
    ];
}

/**
 * Load the player's three most recent
 * completed game sessions.
 */
function adaptive_recent_history(
    mysqli $conn,
    int $userId
): array
{
    $stmt = $conn->prepare(
        "SELECT
            id,
            size,
            difficulty,
            moves,
            elapsed_seconds,
            assistance_used,
            updated_at
         FROM game_sessions
         WHERE user_id = ?
           AND run_status = 'completed'
         ORDER BY updated_at DESC, id DESC
         LIMIT 3"
    );

    $stmt->bind_param('i', $userId);

    $stmt->execute();

    $result = $stmt->get_result();

    $history = [];

    while ($row = $result->fetch_assoc()) {

        $history[] = [
            'session_id' => (int)$row['id'],

            'size' => (int)$row['size'],

            'difficulty' => $row['difficulty'],

            'moves' => (int)$row['moves'],

            'elapsed_seconds' =>
                (int)$row['elapsed_seconds'],

            'assistance_used' =>
                (bool)$row['assistance_used'],

            'completed_at' => $row['updated_at']
        ];
    }

    $stmt->close();

    return $history;
}

/**
 * Generate the next difficulty prediction
 * directly from stored player history.
 */
function adaptive_for_user(
    mysqli $conn,
    int $userId
): array
{
    return adaptive_predict(
        adaptive_recent_history(
            $conn,
            $userId
        )
    );
}

/**
 * Derive a proxy target difficulty from
 * one completed game's observed performance.
 *
 * This is an evaluation proxy,
 * not an independently verified ideal difficulty.
 */
function adaptive_target(
    int $moves,
    int $seconds
): string
{
    if ($moves < 60 && $seconds < 120) {
        return 'hard';
    }

    if ($moves > 120 || $seconds > 300) {
        return 'easy';
    }

    return 'normal';
}

/**
 * Convert difficulty categories into
 * ordinal numerical values.
 */
function adaptive_level(
    string $difficulty
): int
{
    return match ($difficulty) {
        'easy' => 0,
        'normal' => 1,
        'hard' => 2,
        default => throw new InvalidArgumentException(
            'Invalid difficulty.'
        )
    };
}