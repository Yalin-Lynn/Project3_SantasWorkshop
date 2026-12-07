<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/adaptive.php';
require_once __DIR__ . '/game_rewards.php';
require_once __DIR__ . '/game_story.php';

$userId = require_auth();
$conn = db();

/**
 * Convert a stored game session into API data.
 */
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

        'state_version' =>
            (int)$row['state_version'],

        'moves' =>
            (int)$row['moves'],

        'elapsed_seconds' =>
            (int)$row['elapsed_seconds'],

        'assistance_used' =>
            (bool)$row['assistance_used'],

        'run_status' =>
            $row['run_status'],

        'story_chapter_id' =>
            $row['story_chapter_id'] === null
                ? null
                : (int)$row['story_chapter_id'],

        'story_state_version' =>
            $row['story_state_version'] === null
                ? null
                : (int)$row['story_state_version']
    ];
}

/**
 * Read a game owned by the authenticated user.
 */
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

    $row = $stmt
        ->get_result()
        ->fetch_assoc();

    $stmt->close();

    return $row ?: null;
}

/**
 * G6: Shared adaptive difficulty engine.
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

/**
 * Roll back an invalid transaction.
 */
function reject_transaction(
    mysqli $conn,
    string $message,
    int $code = 400
): void
{
    $conn->rollback();

    fail($message, $code);
}

/**
 * Serialize game writes for the same user.
 *
 * This also prevents two game completion
 * transactions from awarding gifts concurrently
 * for the same account.
 */
function lock_game_user(
    mysqli $conn,
    int $userId
): void
{
    $stmt = $conn->prepare(
        "SELECT user_id
         FROM p3_users
         WHERE user_id = ?
         FOR UPDATE"
    );

    $stmt->bind_param('i', $userId);

    $stmt->execute();

    $found = $stmt
        ->get_result()
        ->fetch_assoc();

    $stmt->close();

    if (!$found) {
        reject_transaction(
            $conn,
            'User not found.',
            401
        );
    }
}

$inTransaction = false;

try {

    // ==========================================
    // GET: GAME HISTORY AND CURRENT STATE
    // ==========================================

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

            $stmt->close();

            success([
                'history' => $history,

                'next_difficulty' =>
                    choose_difficulty(
                        $conn,
                        $userId
                    )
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
                fail(
                    'Game session not found.',
                    404
                );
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

    // ==========================================
    // POST: REQUEST VALIDATION
    // ==========================================

    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        fail('POST required.', 405);
    }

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

        $imageMode =
            $body['image_mode'] ?? 'santa';

        if (!valid_size($size)) {
            fail('Invalid board size.');
        }

        if (!valid_image_mode($imageMode)) {
            fail('Invalid image mode.');
        }

        // ======================================
        // G4: OPTIONAL STORY PUZZLE CONTEXT
        // ======================================

        $storyChapterId =
            $body['story_chapter_id'] ?? null;

        $storyStateVersion =
            $body['story_state_version'] ?? null;

        $isStoryGame =
            $storyChapterId !== null ||
            $storyStateVersion !== null;

        if ($isStoryGame) {

            if (
                !is_int($storyChapterId) ||
                $storyChapterId <= 0 ||
                $storyChapterId > 4294967295 ||

                !is_int($storyStateVersion) ||
                $storyStateVersion < 0 ||
                $storyStateVersion > 4294967294
            ) {
                fail('Invalid story puzzle context.');
            }
        }

        $conn->begin_transaction();

        $inTransaction = true;

        // Serialize game writes for this user.

        lock_game_user(
            $conn,
            $userId
        );

        // ======================================
        // DUPLICATE START PROTECTION
        // ======================================

        $existing = find_session(
            $conn,
            $userId,
            $runId,
            true
        );

        if ($existing) {

            $existingChapterId =
                $existing['story_chapter_id'] === null
                    ? null
                    : (int)$existing['story_chapter_id'];

            $existingStoryVersion =
                $existing['story_state_version'] === null
                    ? null
                    : (int)$existing['story_state_version'];

            if (
                (int)$existing['size'] !== $size ||

                $existing['image_mode'] !==
                    $imageMode ||

                $existingChapterId !==
                    $storyChapterId ||

                $existingStoryVersion !==
                    $storyStateVersion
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
                'session' =>
                    session_data($existing),

                'duplicate' => true
            ]);
        }

        // ======================================
        // G4: VALIDATE STORY PROGRESS
        // ======================================

        if ($isStoryGame) {

            $storyValidation =
                game_story_validate_start(
                    $conn,
                    $userId,
                    $storyChapterId,
                    $storyStateVersion,
                    $size,
                    $imageMode
                );

            if (!$storyValidation['valid']) {

                reject_transaction(
                    $conn,
                    $storyValidation['message'],
                    409
                );
            }

            $storyChapterId =
                $storyValidation['chapter_id'];

            $storyStateVersion =
                $storyValidation['state_version'];
        }

        // ======================================
        // ABANDON PREVIOUS UNFINISHED GAMES
        // ======================================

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

        $stmt->close();

        // ======================================
        // G6: ADAPTIVE DIFFICULTY PREDICTION
        // ======================================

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

        $boardJson = json_encode(
            $board,
            JSON_THROW_ON_ERROR
        );

        // ======================================
        // CREATE GAME SESSION
        // ======================================

        $stmt = $conn->prepare(
            "INSERT INTO game_sessions (
                user_id,
                run_id,
                size,
                difficulty,
                image_mode,
                initial_board,
                current_board,
                story_chapter_id,
                story_state_version
             )
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)"
        );

        $stmt->bind_param(
            'isissssii',
            $userId,
            $runId,
            $size,
            $difficulty,
            $imageMode,
            $boardJson,
            $boardJson,
            $storyChapterId,
            $storyStateVersion
        );

        $stmt->execute();

        $newSessionId =
            (int)$conn->insert_id;

        $stmt->close();

        // ======================================
        // G6: PREDICTION EVENT LOGGING
        // ======================================

        $eventPayload = [

            'session_id' =>
                $newSessionId,

            'run_id' =>
                $runId,

            'size' =>
                $size,

            'image_mode' =>
                $imageMode,

            'model' =>
                $prediction['model'],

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
                $prediction['history'],

            'story_chapter_id' =>
                $storyChapterId,

            'story_state_version' =>
                $storyStateVersion
        ];

        $eventJson = json_encode(
            $eventPayload,
            JSON_UNESCAPED_UNICODE |
            JSON_THROW_ON_ERROR
        );

        $eventType =
            'difficulty_prediction';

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

        // Read the newly created session.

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

        // Game and prediction are saved atomically.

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

    $conn->begin_transaction();

    $inTransaction = true;

    // Use the same user-first locking order
    // for start, move, complete and abandon.

    lock_game_user(
        $conn,
        $userId
    );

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

        $score = $stmt
            ->get_result()
            ->fetch_assoc();

        $stmt->close();

        if (!$score) {

            reject_transaction(
                $conn,
                'Completion record unavailable.',
                500
            );
        }

        // Repeated completion requests do not
        // award magic, gifts or story progress again.

        $conn->commit();

        $inTransaction = false;

        success([
            'session' =>
                session_data($row),

            'completed' => true,

            'score_saved' => true,

            'magic_earned' => 0,

            'new_gifts' => [],

            'story_result' => null
        ]);
    }

    // ==========================================
    // DUPLICATE ABANDON PROTECTION
    // ==========================================

    if (
        $action === 'abandon' &&
        $row['run_status'] === 'abandoned'
    ) {

        $conn->commit();

        $inTransaction = false;

        success([
            'session' =>
                session_data($row),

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

    $expectedVersion =
        $body['state_version'] ?? null;

    if (
        !is_int($expectedVersion) ||
        $expectedVersion < 0 ||
        $expectedVersion > 4294967294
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

        $stmt->bind_param(
            'i',
            $sessionId
        );

        $stmt->execute();

        $stmt->close();

        $updated = find_session(
            $conn,
            $userId,
            $runId
        );

        if (!$updated) {

            reject_transaction(
                $conn,
                'Unable to read abandoned game.',
                500
            );
        }

        $conn->commit();

        $inTransaction = false;

        success([
            'session' =>
                session_data($updated)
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

    if (
        $blank === false ||
        !legal_move(
            $index,
            $blank,
            $size
        )
    ) {

        reject_transaction(
            $conn,
            'Illegal tile move.',
            409
        );
    }

    // Server performs the authoritative move.

    $board[$blank] = $board[$index];

    $board[$index] = 0;

    $moves = (int)$row['moves'] + 1;

    $elapsed = (int)$row['live_seconds'];

    $boardJson = json_encode(
        $board,
        JSON_THROW_ON_ERROR
    );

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

    $stmt->close();

    $magicEarned = 0;

    $newGifts = [];

    $storyResult = null;

    // ==========================================
    // SAVE COMPLETED GAME AND LEADERBOARD SCORE
    // ==========================================

    if ($completed) {

        $difficulty =
            $row['difficulty'];

        $assisted =
            (int)$row['assistance_used'];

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

        $stmt->close();

        // ======================================
        // G3: STRATEGIC MAGIC REWARDS
        // ======================================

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

        $stmt->close();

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

        $stmt->close();

        // ======================================
        // G2: AUTOMATIC GIFT REWARDS
        // ======================================

        // Eligibility is determined exclusively
        // from authoritative database records.

        $newGifts = award_game_rewards(
            $conn,
            $userId
        );

        // ======================================
        // G4: STORY PUZZLE COMPLETION
        // ======================================

        // Only a verified completed game with
        // matching chapter and story version
        // may advance story progress.

        $storyResult = game_story_complete(
            $conn,
            $userId,
            $sessionId
        );
    }

    // ==========================================
    // RETURN AUTHORITATIVE GAME STATE
    // ==========================================

    $updated = find_session(
        $conn,
        $userId,
        $runId
    );

    if (!$updated) {

        reject_transaction(
            $conn,
            'Unable to read updated game.',
            500
        );
    }

    // All writes are committed together:
    //
    // 1. Game session
    // 2. Leaderboard score
    // 3. Magic balance
    // 4. Magic ledger
    // 5. Gift achievements
    // 6. Story progress

    $conn->commit();

    $inTransaction = false;

    success([

        'session' =>
            session_data($updated),

        'completed' =>
            $completed,

        'score_saved' =>
            $completed,

        'magic_earned' =>
            $magicEarned,

        'new_gifts' =>
            $newGifts,

        'story_result' =>
            $storyResult
    ]);

} catch (Throwable $e) {

    if ($inTransaction) {

        try {

            $conn->rollback();

        } catch (Throwable $rollbackError) {

            error_log(
                'Game rollback failed: ' .
                $rollbackError->getMessage()
            );
        }
    }

    error_log(
        'Game session error: ' .
        $e->getMessage()
    );

    $errorCode = (int)$e->getCode();

    if ($errorCode === 1062) {

        fail(
            'Duplicate game request.',
            409
        );
    }

    if (
        $errorCode === 1205 ||
        $errorCode === 1213
    ) {

        fail(
            'Concurrent game update. Please recover the game and try again.',
            409
        );
    }

    fail(
        'Game service unavailable. Please try again.',
        503
    );
}
