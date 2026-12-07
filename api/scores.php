<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

$userId = require_auth();

require_method('GET');

$conn = db();

$sizeParam = $_GET['size'] ?? '4';

$difficulty = $_GET['difficulty'] ?? 'normal';

$assistance = $_GET['assistance'] ?? 'unassisted';

// Validate board size.

if (
    !is_string($sizeParam) ||
    !in_array(
        $sizeParam,
        ['3', '4', '6', '8', '10'],
        true
    )
) {
    fail('Invalid board size.', 400);
}

$size = (int)$sizeParam;

// Validate difficulty.

if (!valid_difficulty($difficulty)) {
    fail('Invalid difficulty.', 400);
}

// Validate assistance category.

if (
    !is_string($assistance) ||
    !in_array(
        $assistance,
        ['unassisted', 'assisted'],
        true
    )
) {
    fail('Invalid assistance category.', 400);
}

$assisted = $assistance === 'assisted' ? 1 : 0;

try {

    // Retrieve the top 50 verified scores.

    $stmt = $conn->prepare(
        "SELECT
            s.id,
            s.user_id,
            u.username,
            s.size,
            s.difficulty,
            s.moves,
            s.elapsed_seconds,
            s.assistance_used,
            s.created_at
         FROM scores AS s
         INNER JOIN p3_users AS u
            ON u.user_id = s.user_id
         INNER JOIN game_sessions AS g
            ON g.id = s.session_id
            AND g.user_id = s.user_id
         WHERE s.size = ?
            AND s.difficulty = ?
            AND s.assistance_used = ?
            AND g.run_status = 'completed'
         ORDER BY
            s.moves ASC,
            s.elapsed_seconds ASC,
            s.created_at ASC,
            s.id ASC
         LIMIT 50"
    );

    $stmt->bind_param(
        'isi',
        $size,
        $difficulty,
        $assisted
    );

    $stmt->execute();

    $result = $stmt->get_result();

    $scores = [];

    $rank = 1;

    while ($row = $result->fetch_assoc()) {

        $scores[] = [
            'rank' => $rank++,
            'username' => $row['username'],
            'size' => (int)$row['size'],
            'difficulty' => $row['difficulty'],
            'moves' => (int)$row['moves'],
            'elapsed_seconds' =>
                (int)$row['elapsed_seconds'],
            'assistance_used' =>
                (bool)$row['assistance_used'],
            'created_at' => $row['created_at'],
            'is_current_user' =>
                (int)$row['user_id'] === $userId
        ];
    }

    // Retrieve the current player's best score.

    $stmt = $conn->prepare(
        "SELECT
            s.moves,
            s.elapsed_seconds,
            s.created_at
         FROM scores AS s
         INNER JOIN game_sessions AS g
            ON g.id = s.session_id
            AND g.user_id = s.user_id
         WHERE s.user_id = ?
            AND s.size = ?
            AND s.difficulty = ?
            AND s.assistance_used = ?
            AND g.run_status = 'completed'
         ORDER BY
            s.moves ASC,
            s.elapsed_seconds ASC,
            s.created_at ASC,
            s.id ASC
         LIMIT 1"
    );

    $stmt->bind_param(
        'iisi',
        $userId,
        $size,
        $difficulty,
        $assisted
    );

    $stmt->execute();

    $best = $stmt
        ->get_result()
        ->fetch_assoc();

    $personalBest = null;

    if ($best) {

        $personalBest = [
            'moves' => (int)$best['moves'],
            'elapsed_seconds' =>
                (int)$best['elapsed_seconds'],
            'created_at' => $best['created_at']
        ];
    }

    success([
        'filters' => [
            'size' => $size,
            'difficulty' => $difficulty,
            'assistance' => $assistance
        ],
        'scores' => $scores,
        'personal_best' => $personalBest,
        'total_displayed' => count($scores)
    ]);

} catch (Throwable $e) {

    error_log($e->getMessage());

    fail(
        'Leaderboard unavailable. Please try again.',
        503
    );
}