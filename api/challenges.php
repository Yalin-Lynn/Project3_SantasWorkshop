<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

$userId = require_auth();
$conn = db();

/*
 * G5 Social & Collaborative Challenges
 * Developer: Yunxue Wu
 */

function challenge_reject(
    mysqli $conn,
    string $message,
    int $code
): void {
    $conn->rollback();
    fail($message, $code);
}

/*
 * Find a challenge.
 */
function challenge_find(
    mysqli $conn,
    int $challengeId,
    bool $lock = false
): ?array {
    $sql = "
        SELECT *
        FROM challenges
        WHERE id = ?
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("i", $challengeId);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $row ?: null;
}

/*
 * Find the current user's membership.
 */
function challenge_membership(
    mysqli $conn,
    int $challengeId,
    int $userId,
    bool $lock = false
): ?array {
    $sql = "
        SELECT *
        FROM challenge_participants
        WHERE challenge_id = ?
          AND user_id = ?
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        "ii",
        $challengeId,
        $userId
    );

    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $row ?: null;
}

/*
 * Return the authoritative shared state.
 */
function challenge_data(
    mysqli $conn,
    array $challenge,
    int $userId
): array {
    $challengeId = (int)$challenge['id'];
    $size = (int)$challenge['size'];

    $board = json_decode(
        $challenge['current_board'],
        true
    );

    if (!valid_board($board, $size)) {
        throw new RuntimeException(
            'Invalid stored challenge board.'
        );
    }

    $stmt = $conn->prepare("
        SELECT
            p.user_id,
            p.invitation_status,
            p.last_moves,
            u.username
        FROM challenge_participants p
        JOIN p3_users u
          ON u.user_id = p.user_id
        WHERE p.challenge_id = ?
        ORDER BY p.user_id ASC
    ");

    $stmt->bind_param("i", $challengeId);
    $stmt->execute();

    $result = $stmt->get_result();

    $participants = [];
    $myStatus = null;

    while ($row = $result->fetch_assoc()) {
        $participantId = (int)$row['user_id'];

        if ($participantId === $userId) {
            $myStatus = $row['invitation_status'];
        }

        $participants[] = [
            'user_id' => $participantId,
            'username' => $row['username'],
            'invitation_status' =>
                $row['invitation_status'],
            'moves' => (int)$row['last_moves'],
            'is_owner' =>
                $participantId ===
                (int)$challenge['owner_id'],
            'is_current_user' =>
                $participantId === $userId
        ];
    }

    $stmt->close();

    if ($myStatus === null) {
        throw new RuntimeException(
            'Challenge membership unavailable.'
        );
    }

    return [
        'challenge_id' => $challengeId,
        'owner_id' => (int)$challenge['owner_id'],
        'size' => $size,
        'image_mode' => $challenge['image_mode'],
        'board' => $myStatus === 'accepted'
            ? $board
            : null,
        'total_moves' =>
            (int)$challenge['total_moves'],
        'state_version' =>
            (int)$challenge['state_version'],
        'status' => $challenge['status'],
        'my_invitation_status' => $myStatus,
        'participants' => $participants,
        'can_move' =>
            $challenge['status'] === 'active' &&
            $myStatus === 'accepted',
        'created_at' => $challenge['created_at'],
        'updated_at' => $challenge['updated_at']
    ];
}

/*
 * List challenges belonging to the current user.
 */
function challenge_list(
    mysqli $conn,
    int $userId
): array {
    $stmt = $conn->prepare("
        SELECT
            c.id AS challenge_id,
            c.owner_id,
            c.size,
            c.image_mode,
            c.total_moves,
            c.state_version,
            c.status,
            c.created_at,
            c.updated_at,
            p.invitation_status,
            u.username AS owner_username
        FROM challenge_participants p
        JOIN challenges c
          ON c.id = p.challenge_id
        JOIN p3_users u
          ON u.user_id = c.owner_id
        WHERE p.user_id = ?
        ORDER BY c.updated_at DESC, c.id DESC
        LIMIT 50
    ");

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $result = $stmt->get_result();

    $data = [
        'incoming' => [],
        'waiting' => [],
        'active' => [],
        'completed' => [],
        'declined' => []
    ];

    while ($row = $result->fetch_assoc()) {
        $item = [
            'challenge_id' =>
                (int)$row['challenge_id'],
            'owner_id' => (int)$row['owner_id'],
            'owner_username' =>
                $row['owner_username'],
            'size' => (int)$row['size'],
            'image_mode' => $row['image_mode'],
            'total_moves' =>
                (int)$row['total_moves'],
            'state_version' =>
                (int)$row['state_version'],
            'status' => $row['status'],
            'my_invitation_status' =>
                $row['invitation_status'],
            'created_at' => $row['created_at'],
            'updated_at' => $row['updated_at']
        ];

        if ($row['invitation_status'] === 'declined') {
            $data['declined'][] = $item;

        } elseif (
            $row['invitation_status'] === 'pending'
        ) {
            $data['incoming'][] = $item;

        } elseif ($row['status'] === 'done') {
            $data['completed'][] = $item;

        } elseif ($row['status'] === 'active') {
            $data['active'][] = $item;

        } else {
            $data['waiting'][] = $item;
        }
    }

    $stmt->close();

    return $data;
}

/*
 * Check whether two users are accepted friends.
 */
function challenge_are_friends(
    mysqli $conn,
    int $firstId,
    int $secondId
): bool {
    $low = min($firstId, $secondId);
    $high = max($firstId, $secondId);

    $stmt = $conn->prepare("
        SELECT id
        FROM friendships
        WHERE pair_low = ?
          AND pair_high = ?
          AND status = 'accepted'
        FOR UPDATE
    ");

    $stmt->bind_param("ii", $low, $high);
    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    return $row !== null;
}

/*
 * Read an integer challenge ID from GET.
 */
function challenge_get_id(): int
{
    $raw = $_GET['challenge_id'] ?? '';

    if (
        !is_string($raw) ||
        !preg_match('/^[1-9][0-9]{0,9}$/D', $raw)
    ) {
        fail('Invalid challenge ID.', 400);
    }

    $id = (int)$raw;

    if ($id > 2147483647) {
        fail('Invalid challenge ID.', 400);
    }

    return $id;
}

/*
 * Main API handler.
 */
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    /*
     * GET requests.
     */
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';

        if (!is_string($action)) {
            fail('Invalid action.', 400);
        }

        if ($action === 'list') {
            success(
                challenge_list($conn, $userId)
            );
        }

        if ($action === 'status') {
            $challengeId = challenge_get_id();

            /*
             * Read a consistent state while preventing
             * concurrent changes during this response.
             */
            $conn->begin_transaction();

            $challenge = challenge_find(
                $conn,
                $challengeId,
                true
            );

            if (!$challenge) {
                challenge_reject(
                    $conn,
                    'Challenge not found.',
                    404
                );
            }

            $membership = challenge_membership(
                $conn,
                $challengeId,
                $userId
            );

            if (!$membership) {
                challenge_reject(
                    $conn,
                    'You are not a participant.',
                    403
                );
            }

            $data = challenge_data(
                $conn,
                $challenge,
                $userId
            );

            $conn->commit();

            success($data);
        }

        fail('Unknown action.', 400);
    }

    /*
     * POST requests.
     */
    if ($method !== 'POST') {
        fail('Method not allowed.', 405);
    }

    $body = read_json_body();

    $action = $body['action'] ?? '';

    if (!is_string($action)) {
        fail('Invalid action.', 400);
    }

    /*
     * Release the PHP session lock after authentication
     * and CSRF validation.
     */
    session_write_close();

    /*
     * CREATE CHALLENGE
     */
    if ($action === 'create') {
        $friendId = $body['friend_id'] ?? null;
        $size = $body['size'] ?? null;
        $imageMode = $body['image_mode'] ?? 'santa';

        if (!valid_id($friendId)) {
            fail('Invalid friend ID.', 400);
        }

        if ($friendId === $userId) {
            fail('You cannot invite yourself.', 400);
        }

        if (!valid_size($size)) {
            fail('Invalid puzzle size.', 400);
        }

        if (!valid_image_mode($imageMode)) {
            fail('Invalid image mode.', 400);
        }

        /*
         * The board is generated by the server.
         */
        $board = shuffled_board($size, 'normal');

        $boardJson = json_encode(
            $board,
            JSON_THROW_ON_ERROR
        );

        $conn->begin_transaction();

        /*
         * Only accepted friends can create challenges.
         */
        if (
            !challenge_are_friends(
                $conn,
                $userId,
                $friendId
            )
        ) {
            challenge_reject(
                $conn,
                'You can only invite accepted friends.',
                403
            );
        }

        /*
         * Prevent duplicate outstanding challenges
         * between the same two players.
         */
        $stmt = $conn->prepare("
            SELECT c.id
            FROM challenges c
            JOIN challenge_participants p1
              ON p1.challenge_id = c.id
            JOIN challenge_participants p2
              ON p2.challenge_id = c.id
            WHERE p1.user_id = ?
              AND p2.user_id = ?
              AND p1.invitation_status <> 'declined'
              AND p2.invitation_status <> 'declined'
              AND c.status IN ('open', 'active')
            LIMIT 1
            FOR UPDATE
        ");

        $stmt->bind_param(
            "ii",
            $userId,
            $friendId
        );

        $stmt->execute();

        $existing =
            $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if ($existing) {
            challenge_reject(
                $conn,
                'An unfinished challenge already exists.',
                409
            );
        }

        /*
         * Create authoritative challenge state.
         */
        $stmt = $conn->prepare("
            INSERT INTO challenges (
                owner_id,
                size,
                image_mode,
                seed_board,
                current_board,
                total_moves,
                state_version,
                status
            )
            VALUES (?, ?, ?, ?, ?, 0, 0, 'open')
        ");

        $stmt->bind_param(
            "iisss",
            $userId,
            $size,
            $imageMode,
            $boardJson,
            $boardJson
        );

        $stmt->execute();

        $challengeId = (int)$conn->insert_id;

        $stmt->close();

        /*
         * The creator is automatically accepted.
         * The invited friend starts as pending.
         */
        $stmt = $conn->prepare("
            INSERT INTO challenge_participants (
                challenge_id,
                user_id,
                invitation_status,
                last_board,
                last_moves
            )
            VALUES
                (?, ?, 'accepted', ?, 0),
                (?, ?, 'pending', NULL, 0)
        ");

        $stmt->bind_param(
            "iisii",
            $challengeId,
            $userId,
            $boardJson,
            $challengeId,
            $friendId
        );

        $stmt->execute();
        $stmt->close();

        $challenge = challenge_find(
            $conn,
            $challengeId
        );

        $data = challenge_data(
            $conn,
            $challenge,
            $userId
        );

        $data['message'] =
            'Challenge invitation sent.';

        $conn->commit();

        success($data);
    }

    /*
     * Validate actions involving existing challenges.
     */
    if (
        !in_array(
            $action,
            ['accept', 'decline', 'move'],
            true
        )
    ) {
        fail('Unknown action.', 400);
    }

    $challengeId = $body['challenge_id'] ?? null;

    if (
        !valid_id($challengeId) ||
        $challengeId > 2147483647
    ) {
        fail('Invalid challenge ID.', 400);
    }

    /*
     * All state changes lock the challenge first.
     */
    $conn->begin_transaction();

    $challenge = challenge_find(
        $conn,
        $challengeId,
        true
    );

    if (!$challenge) {
        challenge_reject(
            $conn,
            'Challenge not found.',
            404
        );
    }

    $membership = challenge_membership(
        $conn,
        $challengeId,
        $userId,
        true
    );

    if (!$membership) {
        challenge_reject(
            $conn,
            'You are not a participant.',
            403
        );
    }

    /*
     * ACCEPT OR DECLINE INVITATION
     */
    if (
        $action === 'accept' ||
        $action === 'decline'
    ) {
        if (
            (int)$challenge['owner_id'] === $userId
        ) {
            challenge_reject(
                $conn,
                'The owner cannot respond to this invitation.',
                403
            );
        }

        if (
            $membership['invitation_status']
            !== 'pending'
        ) {
            challenge_reject(
                $conn,
                'This invitation has already been processed.',
                409
            );
        }

        if ($challenge['status'] !== 'open') {
            challenge_reject(
                $conn,
                'This invitation is no longer available.',
                409
            );
        }

        $newStatus = $action === 'accept'
            ? 'accepted'
            : 'declined';

        $lastBoard = $action === 'accept'
            ? $challenge['current_board']
            : null;

        $stmt = $conn->prepare("
            UPDATE challenge_participants
            SET invitation_status = ?,
                last_board = ?
            WHERE challenge_id = ?
              AND user_id = ?
              AND invitation_status = 'pending'
        ");

        $stmt->bind_param(
            "ssii",
            $newStatus,
            $lastBoard,
            $challengeId,
            $userId
        );

        $stmt->execute();

        $affected = $stmt->affected_rows;

        $stmt->close();

        if ($affected !== 1) {
            challenge_reject(
                $conn,
                'Invitation state changed.',
                409
            );
        }

        /*
         * The challenge becomes active only
         * after the invited player accepts.
         */
        if ($action === 'accept') {
            $stmt = $conn->prepare("
                UPDATE challenges
                SET status = 'active',
                    state_version = state_version + 1
                WHERE id = ?
            ");

        } else {
            /*
             * Keep the declined invitation for history.
             */
            $stmt = $conn->prepare("
                UPDATE challenges
                SET state_version = state_version + 1
                WHERE id = ?
            ");
        }

        $stmt->bind_param("i", $challengeId);
        $stmt->execute();
        $stmt->close();

        $updated = challenge_find(
            $conn,
            $challengeId
        );

        $data = challenge_data(
            $conn,
            $updated,
            $userId
        );

        $data['message'] = $action === 'accept'
            ? 'Challenge accepted.'
            : 'Challenge declined.';

        $conn->commit();

        success($data);
    }

    /*
     * MOVE A TILE
     */
    if ($action === 'move') {
        if (
            $membership['invitation_status']
            !== 'accepted'
        ) {
            challenge_reject(
                $conn,
                'You must accept the invitation first.',
                403
            );
        }

        if ($challenge['status'] !== 'active') {
            challenge_reject(
                $conn,
                'This challenge is not active.',
                409
            );
        }

        $version = $body['state_version'] ?? null;
        $tileIndex = $body['tile_index'] ?? null;

        if (
            !is_int($version) ||
            $version < 0 ||
            $version > 4294967295
        ) {
            challenge_reject(
                $conn,
                'Invalid state version.',
                400
            );
        }

        /*
         * Reject stale requests before applying a move.
         */
        if (
            $version !==
            (int)$challenge['state_version']
        ) {
            challenge_reject(
                $conn,
                'Challenge state changed. Refresh and try again.',
                409
            );
        }

        $size = (int)$challenge['size'];

        if (
            !is_int($tileIndex) ||
            $tileIndex < 0 ||
            $tileIndex >= $size * $size
        ) {
            challenge_reject(
                $conn,
                'Invalid tile index.',
                400
            );
        }

        /*
         * Load the authoritative server board.
         */
        $board = json_decode(
            $challenge['current_board'],
            true
        );

        if (!valid_board($board, $size)) {
            challenge_reject(
                $conn,
                'Stored board is invalid.',
                503
            );
        }

        $blank = array_search(
            0,
            $board,
            true
        );

        if (
            $blank === false ||
            !legal_move($tileIndex, $blank, $size)
        ) {
            challenge_reject(
                $conn,
                'Illegal puzzle move.',
                400
            );
        }

        /*
         * Apply the legal move on the server.
         */
        $board[$blank] = $board[$tileIndex];
        $board[$tileIndex] = 0;

        $boardJson = json_encode(
            $board,
            JSON_THROW_ON_ERROR
        );

        $completed = is_solved($board, $size);

        $newStatus = $completed
            ? 'done'
            : 'active';

        /*
         * Atomically update shared state.
         */
        $stmt = $conn->prepare("
            UPDATE challenges
            SET current_board = ?,
                total_moves = total_moves + 1,
                state_version = state_version + 1,
                status = ?
            WHERE id = ?
              AND state_version = ?
              AND status = 'active'
        ");

        $stmt->bind_param(
            "ssii",
            $boardJson,
            $newStatus,
            $challengeId,
            $version
        );

        $stmt->execute();

        $affected = $stmt->affected_rows;

        $stmt->close();

        if ($affected !== 1) {
            challenge_reject(
                $conn,
                'Concurrent move detected.',
                409
            );
        }

        /*
         * Record the current player's contribution.
         */
        $stmt = $conn->prepare("
            UPDATE challenge_participants
            SET last_board = ?,
                last_moves = last_moves + 1
            WHERE challenge_id = ?
              AND user_id = ?
              AND invitation_status = 'accepted'
        ");

        $stmt->bind_param(
            "sii",
            $boardJson,
            $challengeId,
            $userId
        );

        $stmt->execute();

        $affected = $stmt->affected_rows;

        $stmt->close();

        if ($affected !== 1) {
            challenge_reject(
                $conn,
                'Participant state changed.',
                409
            );
        }

        /*
         * Read back the updated authoritative state.
         */
        $updated = challenge_find(
            $conn,
            $challengeId
        );

        $data = challenge_data(
            $conn,
            $updated,
            $userId
        );

        $data['completed'] = $completed;

        $data['message'] = $completed
            ? 'Congratulations! Challenge completed.'
            : 'Move accepted.';

        $conn->commit();

        success($data);
    }

    challenge_reject(
        $conn,
        'Unknown action.',
        400
    );

} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
        // Preserve the original error.
    }

    error_log(
        'Challenges API: ' . $e->getMessage()
    );

    if ($e instanceof mysqli_sql_exception) {
        $errorCode = (int)$e->getCode();

        if (
            in_array(
                $errorCode,
                [1062, 1205, 1213],
                true
            )
        ) {
            fail(
                'Concurrent update detected. Refresh and try again.',
                409
            );
        }
    }

    fail(
        'Challenge service temporarily unavailable.',
        503
    );
}