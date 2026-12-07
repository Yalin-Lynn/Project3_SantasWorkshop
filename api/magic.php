<?php

declare(strict_types=1);

require_once __DIR__ . '/db.php';

$userId = require_auth();
$conn = db();

// ========================================
// Magic configuration
// ========================================

function magic_rules(string $difficulty): array
{
    $rules = [
        'easy' => [
            'hint_limit' => 5,
            'hint_seconds' => 5,
            'preview_limit' => 3,
            'preview_seconds' => 8
        ],
        'normal' => [
            'hint_limit' => 3,
            'hint_seconds' => 3,
            'preview_limit' => 2,
            'preview_seconds' => 5
        ],
        'hard' => [
            'hint_limit' => 1,
            'hint_seconds' => 2,
            'preview_limit' => 1,
            'preview_seconds' => 3
        ]
    ];

    return $rules[$difficulty] ?? $rules['normal'];
}

// ========================================
// Balance
// ========================================

function magic_balance(
    mysqli $conn,
    int $userId,
    bool $lock = false
): int {

    $sql = "
        SELECT balance
        FROM magic_balances
        WHERE user_id = ?
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);

    $stmt->bind_param('i', $userId);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    return (int)($row['balance'] ?? 0);
}

// ========================================
// Game session lookup
// ========================================

function magic_session(
    mysqli $conn,
    int $userId,
    string $runId,
    bool $lock = false
): ?array {

    $sql = "
        SELECT *
        FROM game_sessions
        WHERE user_id = ?
        AND run_id = ?
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);

    $stmt->bind_param('is', $userId, $runId);
    $stmt->execute();

    return $stmt->get_result()->fetch_assoc()
        ?: null;
}

// ========================================
// Assistance usage
// ========================================

function magic_usage(
    mysqli $conn,
    int $userId,
    int $sessionId
): array {

    $stmt = $conn->prepare("
        SELECT reason, COUNT(*) AS total
        FROM magic_ledger
        WHERE user_id = ?
        AND session_id = ?
        AND reason IN ('hint', 'preview')
        AND delta < 0
        GROUP BY reason
    ");

    $stmt->bind_param(
        'ii',
        $userId,
        $sessionId
    );

    $stmt->execute();

    $result = $stmt->get_result();

    $usage = [
        'hint' => 0,
        'preview' => 0
    ];

    while ($row = $result->fetch_assoc()) {

        $usage[$row['reason']] =
            (int)$row['total'];
    }

    return $usage;
}

// ========================================
// Status response
// ========================================

function magic_status(
    mysqli $conn,
    int $userId,
    ?array $session = null
): array {

    $data = [
        'balance' => magic_balance(
            $conn,
            $userId
        ),
        'hint_cost' => 1,
        'preview_cost' => 2
    ];

    if ($session === null) {
        return $data;
    }

    $rules = magic_rules(
        $session['difficulty']
    );

    $usage = magic_usage(
        $conn,
        $userId,
        (int)$session['id']
    );

    $data['run_id'] = $session['run_id'];

    $data['difficulty'] =
        $session['difficulty'];

    $data['run_status'] =
        $session['run_status'];

    $data['state_version'] =
        (int)$session['state_version'];

    $data['assistance_used'] =
        (bool)$session['assistance_used'];

    $data['hint_used'] = $usage['hint'];

    $data['preview_used'] =
        $usage['preview'];

    $data['hint_remaining'] = max(
        0,
        $rules['hint_limit'] - $usage['hint']
    );

    $data['preview_remaining'] = max(
        0,
        $rules['preview_limit'] -
        $usage['preview']
    );

    $data['hint_seconds'] =
        $rules['hint_seconds'];

    $data['preview_seconds'] =
        $rules['preview_seconds'];

    return $data;
}

// ========================================
// Find a legal hint using Manhattan distance
// ========================================

function magic_hint(
    array $board,
    int $size
): int {

    $blank = array_search(0, $board, true);

    if ($blank === false) {
        throw new RuntimeException(
            'Invalid puzzle board.'
        );
    }

    $bestIndex = -1;
    $bestImprovement = -PHP_INT_MAX;

    foreach ($board as $index => $tile) {

        if ($tile === 0) {
            continue;
        }

        if (!legal_move(
            $index,
            $blank,
            $size
        )) {
            continue;
        }

        $goal = $tile - 1;

        $goalRow = intdiv($goal, $size);
        $goalCol = $goal % $size;

        $oldDistance =
            abs(intdiv($index, $size) - $goalRow)
            + abs($index % $size - $goalCol);

        $newDistance =
            abs(intdiv($blank, $size) - $goalRow)
            + abs($blank % $size - $goalCol);

        $improvement =
            $oldDistance - $newDistance;

        if ($improvement > $bestImprovement) {

            $bestImprovement = $improvement;
            $bestIndex = $index;
        }
    }

    if ($bestIndex < 0) {
        throw new RuntimeException(
            'No legal hint available.'
        );
    }

    return $bestIndex;
}

// ========================================
// Transaction rejection
// ========================================

function magic_reject(
    mysqli $conn,
    string $message,
    int $code = 400
): void {

    $conn->rollback();

    fail($message, $code);
}

// ========================================
// Main API
// ========================================

$transactionStarted = false;

try {

    // ====================================
    // GET: read balance and assistance status
    // ====================================

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {

        $runId = $_GET['run_id'] ?? null;

        if ($runId === null) {

            success(
                magic_status($conn, $userId)
            );
        }

        if (!valid_run_id($runId)) {

            fail('Invalid run ID.', 400);
        }

        $session = magic_session(
            $conn,
            $userId,
            $runId
        );

        if ($session === null) {

            fail('Game session not found.', 404);
        }

        success(
            magic_status(
                $conn,
                $userId,
                $session
            )
        );
    }

    // ====================================
    // POST: spend magic points
    // ====================================

    require_method('POST');

    $body = read_json_body();

    $action = $body['action'] ?? null;

    $runId = $body['run_id'] ?? null;

    $requestId = $body['request_id'] ?? null;

    $version = $body['state_version'] ?? null;

    if (!in_array(
        $action,
        ['hint', 'preview'],
        true
    )) {

        fail('Invalid magic action.', 400);
    }

    if (!valid_run_id($runId)) {

        fail('Invalid run ID.', 400);
    }

    if (!valid_run_id($requestId)) {

        fail('Invalid request ID.', 400);
    }

    if (
        !is_int($version) ||
        $version < 0
    ) {

        fail('Invalid state version.', 400);
    }

    $cost = $action === 'hint' ? 1 : 2;

    // ====================================
    // Start atomic transaction
    // ====================================

    $conn->begin_transaction();

    $transactionStarted = true;

    // Lock game session first.

    $session = magic_session(
        $conn,
        $userId,
        $runId,
        true
    );

    if ($session === null) {

        magic_reject(
            $conn,
            'Game session not found.',
            404
        );
    }

    $sessionId = (int)$session['id'];

    // Ensure balance record exists.

    $stmt = $conn->prepare("
        INSERT INTO magic_balances (
            user_id,
            balance
        )
        VALUES (?, 0)
        ON DUPLICATE KEY UPDATE
            user_id = VALUES(user_id)
    ");

    $stmt->bind_param('i', $userId);
    $stmt->execute();

    // Lock balance to prevent concurrent spending.

    $balance = magic_balance(
        $conn,
        $userId,
        true
    );

    // ====================================
    // Duplicate request protection
    // ====================================

    $stmt = $conn->prepare("
        SELECT
            session_id,
            reason,
            delta
        FROM magic_ledger
        WHERE user_id = ?
        AND request_id = ?
        FOR UPDATE
    ");

    $stmt->bind_param(
        'is',
        $userId,
        $requestId
    );

    $stmt->execute();

    $existing =
        $stmt->get_result()->fetch_assoc();

    if ($existing) {

        magic_reject(
            $conn,
            'This magic request has already been processed. '
            . 'Refresh the magic status.',
            409
        );
    }

    // ====================================
    // Validate game state
    // ====================================

    if ($session['run_status'] !== 'playing') {

        magic_reject(
            $conn,
            'Magic can only be used during an active game.',
            409
        );
    }

    if (
        (int)$session['state_version']
        !== $version
    ) {

        magic_reject(
            $conn,
            'Game state has changed. Recover the game first.',
            409
        );
    }

    $rules = magic_rules(
        $session['difficulty']
    );

    $usage = magic_usage(
        $conn,
        $userId,
        $sessionId
    );

    $limit = $action === 'hint'
        ? $rules['hint_limit']
        : $rules['preview_limit'];

    if ($usage[$action] >= $limit) {

        magic_reject(
            $conn,
            'Assistance limit reached for this game.',
            409
        );
    }

    if ($balance < $cost) {

        magic_reject(
            $conn,
            'Not enough magic points.',
            409
        );
    }

    // ====================================
    // Validate board and calculate effect
    // ====================================

    $size = (int)$session['size'];

    $board = json_decode(
        $session['current_board'],
        true
    );

    if (!valid_board($board, $size)) {

        magic_reject(
            $conn,
            'Invalid stored puzzle board.',
            500
        );
    }

    $hintIndex = null;

    if ($action === 'hint') {

        $hintIndex = magic_hint(
            $board,
            $size
        );
    }

    $duration = $action === 'hint'
        ? $rules['hint_seconds']
        : $rules['preview_seconds'];

    // ====================================
    // Deduct points
    // ====================================

    $stmt = $conn->prepare("
        UPDATE magic_balances
        SET balance = balance - ?
        WHERE user_id = ?
        AND balance >= ?
    ");

    $stmt->bind_param(
        'iii',
        $cost,
        $userId,
        $cost
    );

    $stmt->execute();

    if ($stmt->affected_rows !== 1) {

        magic_reject(
            $conn,
            'Unable to deduct magic points.',
            409
        );
    }

    // ====================================
    // Save ledger entry
    // ====================================

    $delta = -$cost;

    $stmt = $conn->prepare("
        INSERT INTO magic_ledger (
            user_id,
            session_id,
            delta,
            reason,
            request_id
        )
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->bind_param(
        'iiiss',
        $userId,
        $sessionId,
        $delta,
        $action,
        $requestId
    );

    $stmt->execute();

    // ====================================
    // Mark game as assisted
    // ====================================

    $stmt = $conn->prepare("
        UPDATE game_sessions
        SET assistance_used = 1,
            state_version = state_version + 1
        WHERE id = ?
        AND user_id = ?
        AND run_status = 'playing'
        AND state_version = ?
    ");

    $stmt->bind_param(
        'iii',
        $sessionId,
        $userId,
        $version
    );

    $stmt->execute();

    if ($stmt->affected_rows !== 1) {

        magic_reject(
            $conn,
            'Unable to update game assistance status.',
            409
        );
    }

    // ====================================
    // Read authoritative updated state
    // ====================================

    $updatedSession = magic_session(
        $conn,
        $userId,
        $runId,
        true
    );

    $data = magic_status(
        $conn,
        $userId,
        $updatedSession
    );

    $data['action'] = $action;

    $data['cost'] = $cost;

    $data['duration_seconds'] = $duration;

    $data['request_id'] = $requestId;

    if ($action === 'hint') {

        $data['hint_index'] = $hintIndex;
    }

    if ($action === 'preview') {

        $data['image_mode'] =
            $session['image_mode'];
    }

    $conn->commit();

    $transactionStarted = false;

    success($data);

} catch (Throwable $error) {

    if ($transactionStarted) {

        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
            // Connection may already be unavailable.
        }
    }

    error_log(
        'Magic API: ' . $error->getMessage()
    );

    if ((int)$error->getCode() === 1062) {

        fail(
            'Duplicate magic request.',
            409
        );
    }

    fail(
        'Magic service temporarily unavailable.',
        503
    );
}