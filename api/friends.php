<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';

$userId = require_auth();
$conn = db();

/**
 * Return all friendship relationships
 * belonging to the authenticated user.
 */
function friend_list(mysqli $conn, int $userId): array
{
    $sql = "
        SELECT
            f.id AS friendship_id,
            f.requester_id,
            f.addressee_id,
            f.status,
            f.created_at,
            u.user_id,
            u.username
        FROM friendships f
        JOIN p3_users u
          ON u.user_id = CASE
              WHEN f.requester_id = ?
              THEN f.addressee_id
              ELSE f.requester_id
          END
        WHERE f.requester_id = ?
           OR f.addressee_id = ?
        ORDER BY f.created_at DESC, f.id DESC
    ";

    $stmt = $conn->prepare($sql);
    $stmt->bind_param("iii", $userId, $userId, $userId);
    $stmt->execute();

    $result = $stmt->get_result();

    $data = [
        'friends' => [],
        'incoming' => [],
        'outgoing' => [],
        'declined' => []
    ];

    while ($row = $result->fetch_assoc()) {
        $item = [
            'friendship_id' => (int)$row['friendship_id'],
            'user_id' => (int)$row['user_id'],
            'username' => $row['username'],
            'status' => $row['status'],
            'created_at' => $row['created_at']
        ];

        if ($row['status'] === 'accepted') {
            $data['friends'][] = $item;
        } elseif ($row['status'] === 'declined') {
            $data['declined'][] = $item;
        } elseif ((int)$row['addressee_id'] === $userId) {
            $data['incoming'][] = $item;
        } else {
            $data['outgoing'][] = $item;
        }
    }

    $stmt->close();

    return $data;
}

/**
 * Search users by username.
 * Never expose email addresses or password hashes.
 */
function friend_search(
    mysqli $conn,
    int $userId,
    string $query
): array {
    $pattern = '%' . $query . '%';

    $sql = "
        SELECT
            u.user_id,
            u.username,
            f.id AS friendship_id,
            f.status,
            f.requester_id
        FROM p3_users u
        LEFT JOIN friendships f
          ON f.pair_low = LEAST(u.user_id, ?)
         AND f.pair_high = GREATEST(u.user_id, ?)
        WHERE u.user_id <> ?
          AND u.username LIKE ?
        ORDER BY u.username ASC
        LIMIT 20
    ";

    $stmt = $conn->prepare($sql);

    $stmt->bind_param(
        "iiis",
        $userId,
        $userId,
        $userId,
        $pattern
    );

    $stmt->execute();
    $result = $stmt->get_result();

    $users = [];

    while ($row = $result->fetch_assoc()) {
        $relationship = 'none';

        if ($row['status'] === 'accepted') {
            $relationship = 'accepted';
        } elseif ($row['status'] === 'declined') {
            $relationship = 'declined';
        } elseif ($row['status'] === 'pending') {
            $relationship =
                (int)$row['requester_id'] === $userId
                ? 'outgoing'
                : 'incoming';
        }

        $users[] = [
            'user_id' => (int)$row['user_id'],
            'username' => $row['username'],
            'relationship' => $relationship,
            'friendship_id' =>
                $row['friendship_id'] === null
                ? null
                : (int)$row['friendship_id']
        ];
    }

    $stmt->close();

    return $users;
}

/**
 * Roll back before returning a rejected request.
 */
function friend_reject(
    mysqli $conn,
    string $message,
    int $code
): void {
    $conn->rollback();
    fail($message, $code);
}

/**
 * Main request handler.
 */
try {
    $method = $_SERVER['REQUEST_METHOD'] ?? '';

    /*
     * GET requests
     */
    if ($method === 'GET') {
        $action = $_GET['action'] ?? 'list';

        if (!is_string($action)) {
            fail('Invalid action.', 400);
        }

        if ($action === 'list') {
            success(friend_list($conn, $userId));
        }

        if ($action === 'search') {
            $query = $_GET['q'] ?? '';

            if (!is_string($query)) {
                fail('Invalid search query.', 400);
            }

            $query = trim($query);

            if ($query === '' || strlen($query) > 200) {
                fail('Enter a valid username.', 400);
            }

            success([
                'users' => friend_search(
                    $conn,
                    $userId,
                    $query
                )
            ]);
        }

        fail('Unknown action.', 400);
    }

    /*
     * POST requests
     * read_json_body() also validates CSRF.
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
     * Send a friend request.
     */
    if ($action === 'request') {
        $targetId = $body['user_id'] ?? null;

        if (!valid_id($targetId)) {
            fail('Invalid user ID.', 400);
        }

        if ($targetId === $userId) {
            fail('You cannot add yourself.', 400);
        }

        $low = min($userId, $targetId);
        $high = max($userId, $targetId);

        $conn->begin_transaction();

        /*
         * Lock both user records in consistent order.
         */
        $stmt = $conn->prepare("
            SELECT user_id
            FROM p3_users
            WHERE user_id = ?
            FOR UPDATE
        ");

        $lockId = $low;
        $stmt->bind_param("i", $lockId);
        $stmt->execute();

        $first = $stmt->get_result()->fetch_assoc();

        $lockId = $high;
        $stmt->execute();

        $second = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$first || !$second) {
            friend_reject(
                $conn,
                'User not found.',
                404
            );
        }

        /*
         * Check canonical friendship pair.
         */
        $stmt = $conn->prepare("
            SELECT id, status, requester_id
            FROM friendships
            WHERE pair_low = ?
              AND pair_high = ?
            FOR UPDATE
        ");

        $stmt->bind_param("ii", $low, $high);
        $stmt->execute();

        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($existing) {
            if ($existing['status'] === 'accepted') {
                friend_reject(
                    $conn,
                    'You are already friends.',
                    409
                );
            }

            if ($existing['status'] === 'pending') {
                friend_reject(
                    $conn,
                    'A friend request already exists.',
                    409
                );
            }

            friend_reject(
                $conn,
                'This friendship request was declined.',
                409
            );
        }

        /*
         * Create a pending relationship.
         */
        $stmt = $conn->prepare("
            INSERT INTO friendships (
                requester_id,
                addressee_id,
                status
            )
            VALUES (?, ?, 'pending')
        ");

        $stmt->bind_param("ii", $userId, $targetId);
        $stmt->execute();

        $friendshipId = (int)$conn->insert_id;

        $stmt->close();
        $conn->commit();

        success([
            'message' => 'Friend request sent.',
            'friendship_id' => $friendshipId,
            'status' => 'pending'
        ]);
    }

    /*
     * Accept or decline an incoming request.
     */
    if ($action === 'accept' || $action === 'decline') {
        $friendshipId = $body['friendship_id'] ?? null;

        if (!valid_id($friendshipId)) {
            fail('Invalid friendship ID.', 400);
        }

        $conn->begin_transaction();

        $stmt = $conn->prepare("
            SELECT id, requester_id, addressee_id, status
            FROM friendships
            WHERE id = ?
            FOR UPDATE
        ");

        $stmt->bind_param("i", $friendshipId);
        $stmt->execute();

        $friendship = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$friendship) {
            friend_reject(
                $conn,
                'Friend request not found.',
                404
            );
        }

        /*
         * Only the recipient can respond.
         */
        if ((int)$friendship['addressee_id'] !== $userId) {
            friend_reject(
                $conn,
                'You cannot respond to this request.',
                403
            );
        }

        if ($friendship['status'] !== 'pending') {
            friend_reject(
                $conn,
                'This request has already been processed.',
                409
            );
        }

        $newStatus = $action === 'accept'
            ? 'accepted'
            : 'declined';

        $stmt = $conn->prepare("
            UPDATE friendships
            SET status = ?
            WHERE id = ?
              AND addressee_id = ?
              AND status = 'pending'
        ");

        $stmt->bind_param(
            "sii",
            $newStatus,
            $friendshipId,
            $userId
        );

        $stmt->execute();

        $affected = $stmt->affected_rows;
        $stmt->close();

        if ($affected !== 1) {
            friend_reject(
                $conn,
                'Friend request state changed.',
                409
            );
        }

        $conn->commit();

        success([
            'message' => $action === 'accept'
                ? 'Friend request accepted.'
                : 'Friend request declined.',
            'friendship_id' => $friendshipId,
            'status' => $newStatus
        ]);
    }

    fail('Unknown action.', 400);

} catch (Throwable $e) {
    try {
        $conn->rollback();
    } catch (Throwable $ignored) {
        // Preserve the original error.
    }

    error_log('Friends API: ' . $e->getMessage());

    if (
        $e instanceof mysqli_sql_exception
        && (int)$e->getCode() === 1062
    ) {
        fail('A friendship already exists.', 409);
    }

    fail(
        'Friend service temporarily unavailable.',
        503
    );
}