<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/adaptive.php';

$userId = require_auth();
$conn = db();

function session_data(array $row): array
{
    return [
        'run_id' => $row['run_id'],
        'size' => (int)$row['size'],
        'difficulty' => $row['difficulty'],
        'image_mode' => $row['image_mode'],
        'board' => json_decode(
            $row['current_board'],
            true
        ),
        'state_version' => (int)$row['state_version'],
        'moves' => (int)$row['moves'],
        'elapsed_seconds' => (int)$row['elapsed_seconds'],
        'assistance_used' => (bool)$row['assistance_used'],
        'run_status' => $row['run_status']
    ];
}

function find_session(
    mysqli $conn,
    int $userId,
    string $runId,
    bool $lock = false
): ?array
{
    $sql = "SELECT *,
            GREATEST(
                0,
                TIMESTAMPDIFF(
                    SECOND,
                    created_at,
                    CURRENT_TIMESTAMP
                )
            ) AS live_seconds
            FROM game_sessions
            WHERE user_id = ?
            AND run_id = ?";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        'is',
        $userId,
        $runId
    );

    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    return $row ?: null;
}

/**
 * G6: Use the shared adaptive difficulty engine.
 */
function choose_difficulty(
    mysqli $conn,
    int $userId
): string
{
    $prediction = adaptive_for_user(
        $conn,
        $userId
    );

    return $prediction['predicted_difficulty'];
}

function reject_transaction(
    mysqli $conn,
    string $message,
    int $code = 400
): void
{
    $conn->rollback();

    fail($message, $code);
}

$inTransaction = false;

try {

    // GET: Read game history or current state.

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {

        $action = $_GET['action'] ?? 'history';

        if ($action === 'history') {

            $stmt = $conn->prepare(
                "SELECT *
                 FROM game_sessions
                 WHERE user_id = ?
                 ORDER BY created_at DESC, id DESC
                 LIMIT 50"
            );

            $stmt->bind_param('i', $userId);

            $stmt->execute();

            $result = $stmt->get_result();

            $history = [];

            while ($row = $result->fetch_assoc()) {

                $history[] = session_data($row);
            }

            success([
                'history' => $history,
                'next_difficulty' =>
                    choose_difficulty($conn, $userId)
            ]);
        }

        if ($action === 'status') {

            $runId = $_GET['run_id'] ?? '';

            if (!valid_run_id($runId)) {
                fail('Invalid run ID.');
            }

            $row = find_session(
                $conn,
                $userId,
                $runId
            );

            if (!$row) {
                fail('Game session not found.', 404);
            }

            if ($row['run_status'] === 'playing') {

                $row['elapsed_seconds'] =
                    (int)$row['live_seconds'];
            }

            success([
                'session' => session_data($row)
            ]);
        }

        fail('Unknown action.');
    }

    // POST: Validate JSON and CSRF token.

    $body = read_json_body();

    $action = $body['action'] ?? '';

    if (!is_string($action)) {
        fail('Invalid action.');
    }

    $runId = $body['run_id'] ?? '';

    if (!valid_run_id($runId)) {
        fail('Invalid run ID.');
    }

    // ==========================================
    // START GAME
    // ==========================================

    if ($action === 'start') {

        $size = $body['size'] ?? 4;

        $imageMode = $body['image_mode'] ?? 'santa';

        if (!valid_size($size)) {
            fail('Invalid board size.');
        }

        if (!valid_image_mode($imageMode)) {
            fail('Invalid image mode.');
        }

        $conn->begin_transaction();

        $inTransaction = true;

        // Serialize new game requests for this player.

        $stmt = $conn->prepare(
            "SELECT user_id
             FROM p3_users
             WHERE user_id = ?
             FOR UPDATE"
        );

        $stmt->bind_param('i', $userId);
        $stmt->execute();

        if (!$stmt->get_result()->fetch_assoc()) {

            reject_transaction(
                $conn,
                'User not found.',
                401
            );
        }

        // Duplicate start requests return existing state.
        // No duplicate prediction event is created.

        $existing = find_session(
            $conn,
            $userId,
            $runId,
            true
        );

        if ($existing) {

            if (
                (int)$existing['size'] !== $size ||
                $existing['image_mode'] !== $imageMode
            ) {
                reject_transaction(
                    $conn,
                    'Run ID already used with different settings.',
                    409
                );
            }

            $conn->commit();

            $inTransaction = false;

            success([
                'session' => session_data($existing),
                'duplicate' => true
            ]);
        }

        // Abandon previous unfinished games.

        $stmt = $conn->prepare(
            "UPDATE game_sessions
             SET run_status = 'abandoned',
                 state_version = state_version + 1,
                 elapsed_seconds = GREATEST(
                     0,
                     TIMESTAMPDIFF(
                         SECOND,
                         created_at,
                         CURRENT_TIMESTAMP
                     )
                 )
             WHERE user_id = ?
             AND run_status = 'playing'"
        );

        $stmt->bind_param('i', $userId);
        $stmt->execute();

        // ======================================
        // G6: ADAPTIVE DIFFICULTY PREDICTION
        // ======================================

        // Difficulty is determined by stored history.
        // The same model is shared with the analytics API.

        $prediction = adaptive_for_user(
            $conn,
            $userId
        );

        $difficulty =
            $prediction['predicted_difficulty'];

        $board = shuffled_board(
            $size,
            $difficulty
        );

        $boardJson = json_encode($board);

        $stmt = $conn->prepare(
            "INSERT INTO game_sessions (
                user_id,
                run_id,
                size,
                difficulty,
                image_mode,
                initial_board,
                current_board
             )
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        $stmt->bind_param(
            'isissss',
            $userId,
            $runId,
            $size,
            $difficulty,
            $imageMode,
            $boardJson,
            $boardJson
        );

        $stmt->execute();

        // ======================================
        // G6: PREDICTION EVENT LOGGING
        // ======================================

        // Capture the new session ID immediately.

        $newSessionId = (int)$conn->insert_id;

        // Store the exact prediction and historical
        // inputs used when creating this game.

        $eventPayload = [
            'session_id' => $newSessionId,

            'run_id' => $runId,

            'size' => $size,

            'image_mode' => $imageMode,

            'model' => $prediction['model'],

            'window_size' =>
                $prediction['window_size'],

            'history_count' =>
                $prediction['history_count'],

            'cold_start' =>
                $prediction['cold_start'],

            'average_moves' =>
                $prediction['average_moves'],

            'average_seconds' =>
                $prediction['average_seconds'],

            'predicted_difficulty' =>
                $prediction['predicted_difficulty'],

            'baseline_difficulty' =>
                $prediction['baseline_difficulty'],

            'reason' =>
                $prediction['reason'],

            'history' =>
                $prediction['history']
        ];

        $eventJson = json_encode(
            $eventPayload,
            JSON_UNESCAPED_UNICODE |
            JSON_THROW_ON_ERROR
        );

        $eventType = 'difficulty_prediction';

        $eventStmt = $conn->prepare(
            "INSERT INTO analytics_events (
                user_id,
                event_type,
                payload
             )
             VALUES (?, ?, ?)"
        );

        $eventStmt->bind_param(
            'iss',
            $userId,
            $eventType,
            $eventJson
        );

        $eventStmt->execute();

        $eventStmt->close();

        // Read back the newly created session.

        $row = find_session(
            $conn,
            $userId,
            $runId,
            true
        );

        if (!$row) {

            reject_transaction(
                $conn,
                'Unable to read newly created game.',
                500
            );
        }

        // The game session and prediction event
        // are committed in the same transaction.

        $conn->commit();

        $inTransaction = false;

        success([
            'session' => session_data($row)
        ]);
    }

    // ==========================================
    // VALIDATE REMAINING GAME ACTIONS
    // ==========================================

    if (!in_array(
        $action,
        ['move', 'complete', 'abandon'],
        true
    )) {
        fail('Unknown action.');
    }

    // Lock the current game session.

    $conn->begin_transaction();

    $inTransaction = true;

    $row = find_session(
        $conn,
        $userId,
        $runId,
        true
    );

    if (!$row) {

        reject_transaction(
            $conn,
            'Game session not found.',
            404
        );
    }

    $sessionId = (int)$row['id'];

    $size = (int)$row['size'];

    $board = json_decode(
        $row['current_board'],
        true
    );

    if (!valid_board($board, $size)) {

        reject_transaction(
            $conn,
            'Stored board is invalid.',
            500
        );
    }

    // ==========================================
    // COMPLETE: READ VERIFIED COMPLETION
    // ==========================================

    if ($action === 'complete') {

        if (
            $row['run_status'] !== 'completed' ||
            !is_solved($board, $size)
        ) {

            reject_transaction(
                $conn,
                'Puzzle has not been completed.',
                409
            );
        }

        $stmt = $conn->prepare(
            "SELECT id
             FROM scores
             WHERE session_id = ?
             AND user_id = ?"
        );

        $stmt->bind_param(
            'ii',
            $sessionId,
            $userId
        );

        $stmt->execute();

        if (!$stmt->get_result()->fetch_assoc()) {

            reject_transaction(
                $conn,
                'Completion record unavailable.',
                500
            );
        }

        $conn->commit();

        $inTransaction = false;

        success([
            'session' => session_data($row),
            'score_saved' => true,
            'magic_earned' => 0
        ]);
    }

    // Repeated abandon requests are harmless.

    if (
        $action === 'abandon' &&
        $row['run_status'] === 'abandoned'
    ) {

        $conn->commit();

        $inTransaction = false;

        success([
            'session' => session_data($row),
            'duplicate' => true
        ]);
    }

    if ($row['run_status'] !== 'playing') {

        reject_transaction(
            $conn,
            'Game is no longer active.',
            409
        );
    }

    // ==========================================
    // STATE VERSION VALIDATION
    // ==========================================

    // Reject stale browser state.

    $expectedVersion =
        $body['state_version'] ?? null;

    if (
        !is_int($expectedVersion) ||
        $expectedVersion < 0
    ) {

        reject_transaction(
            $conn,
            'Invalid state version.'
        );
    }

    if (
        $expectedVersion !==
        (int)$row['state_version']
    ) {

        reject_transaction(
            $conn,
            'Stale game state. Refresh game status.',
            409
        );
    }

    // ==========================================
    // ABANDON GAME
    // ==========================================

    if ($action === 'abandon') {

        $stmt = $conn->prepare(
            "UPDATE game_sessions
             SET run_status = 'abandoned',
                 state_version = state_version + 1,
                 elapsed_seconds = GREATEST(
                     0,
                     TIMESTAMPDIFF(
                         SECOND,
                         created_at,
                         CURRENT_TIMESTAMP
                     )
                 )
             WHERE id = ?"
        );

        $stmt->bind_param('i', $sessionId);

        $stmt->execute();

        $updated = find_session(
            $conn,
            $userId,
            $runId
        );

        $conn->commit();

        $inTransaction = false;

        success([
            'session' => session_data($updated)
        ]);
    }

    // ==========================================
    // MOVE TILE
    // ==========================================

    $index = $body['tile_index'] ?? null;

    if (
        !is_int($index) ||
        $index < 0 ||
        $index >= $size * $size
    ) {

        reject_transaction(
            $conn,
            'Invalid tile index.'
        );
    }

    $blank = array_search(
        0,
        $board,
        true
    );

    if (!legal_move($index, $blank, $size)) {

        reject_transaction(
            $conn,
            'Illegal tile move.',
            409
        );
    }

    // Server performs the move.

    $board[$blank] = $board[$index];

    $board[$index] = 0;

    $moves = (int)$row['moves'] + 1;

    $elapsed = (int)$row['live_seconds'];

    $boardJson = json_encode($board);

    $completed = is_solved(
        $board,
        $size
    );

    $status = $completed
        ? 'completed'
        : 'playing';

    $stmt = $conn->prepare(
        "UPDATE game_sessions
         SET current_board = ?,
             moves = ?,
             elapsed_seconds = ?,
             run_status = ?,
             state_version = state_version + 1
         WHERE id = ?"
    );

    $stmt->bind_param(
        'siisi',
        $boardJson,
        $moves,
        $elapsed,
        $status,
        $sessionId
    );

    $stmt->execute();

    $magicEarned = 0;

    // ==========================================
    // SAVE COMPLETED GAME AND LEADERBOARD SCORE
    // ==========================================

    // Save exactly one score when solved.

    if ($completed) {

        $difficulty = $row['difficulty'];

        $assisted = (int)$row['assistance_used'];

        $stmt = $conn->prepare(
            "INSERT INTO scores (
                session_id,
                user_id,
                size,
                difficulty,
                moves,
                elapsed_seconds,
                assistance_used
             )
             VALUES (?, ?, ?, ?, ?, ?, ?)"
        );

        $stmt->bind_param(
            'iiisiii',
            $sessionId,
            $userId,
            $size,
            $difficulty,
            $moves,
            $elapsed,
            $assisted
        );

        $stmt->execute();

        // ======================================
        // G3: STRATEGIC MAGIC REWARDS
        // ======================================

        // Award magic only on the verified
        // completion transition.
        //
        // The session row is already locked;
        // all writes share this transaction.

        $magicEarned = match ($difficulty) {
            'easy' => 3,
            'normal' => 5,
            'hard' => 8,
            default => throw new RuntimeException(
                'Invalid stored difficulty.'
            )
        };

        $stmt = $conn->prepare(
            "INSERT INTO magic_balances (
                user_id,
                balance
             )
             VALUES (?, ?)
             ON DUPLICATE KEY UPDATE
                 balance = balance + VALUES(balance)"
        );

        $stmt->bind_param(
            'ii',
            $userId,
            $magicEarned
        );

        $stmt->execute();

        $rewardRequestId =
            'completion:' . $sessionId;

        $stmt = $conn->prepare(
            "INSERT INTO magic_ledger (
                user_id,
                session_id,
                delta,
                reason,
                request_id
             )
             VALUES (?, ?, ?, 'completion', ?)"
        );

        $stmt->bind_param(
            'iiis',
            $userId,
            $sessionId,
            $magicEarned,
            $rewardRequestId
        );

        $stmt->execute();
    }

    // ==========================================
    // RETURN AUTHORITATIVE GAME STATE
    // ==========================================

    $updated = find_session(
        $conn,
        $userId,
        $runId
    );

    $conn->commit();

    $inTransaction = false;

    success([
        'session' => session_data($updated),
        'completed' => $completed,
        'score_saved' => $completed,
        'magic_earned' => $magicEarned
    ]);

} catch (Throwable $e) {

    if ($inTransaction) {

        $conn->rollback();
    }

    error_log($e->getMessage());

    if ((int)$e->getCode() === 1062) {

        fail('Duplicate game request.', 409);
    }

    fail(
        'Game service unavailable. Please try again.',
        503
    );
}
