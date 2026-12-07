<?php
// Santa's Workshop - Graduate G2 Gift API
// Author: Yalin Zhang

session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// ================================
// 1. JSON Response Helper
// ================================

function respond($success, $message, $data = [], $status = 200) {

    http_response_code($status);

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ], JSON_UNESCAPED_UNICODE);

    exit;
}

// ================================
// 2. Authentication
// ================================

if (!isset($_SESSION['user_id'])) {

    respond(
        false,
        'Please log in first.',
        [],
        401
    );
}

$userId = (int)$_SESSION['user_id'];

// ================================
// 3. Database Connection
// ================================

mysqli_report(
    MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT
);

try {

    $path = realpath(__DIR__);

if (
    !$path ||
    !preg_match(
        '#^(/home/[^/]+)/public_html/#',
        $path,
        $matches
    )
) {
    throw new RuntimeException(
        'Database configuration unavailable.'
    );
}

require $matches[1] . '/db_credentials.php';

    $conn = new mysqli(
        $host,
        $user,
        $pass,
        $db
    );

    $conn->set_charset('utf8mb4');

} catch (Throwable $e) {

    error_log('Gift API database connection failed.');

    respond(
        false,
        'Database temporarily unavailable.',
        [],
        503
    );
}

// ================================
// 4. Request Validation
// ================================

$method = $_SERVER['REQUEST_METHOD'];

$action = $_GET['action'] ?? 'list';

if (!is_string($action)) {

    respond(false, 'Invalid action.', [], 400);
}

$readActions = [
    'list',
    'players',
    'compare'
];

$writeActions = [
    'share',
    'unshare'
];

if (
    !in_array($action, $readActions, true) &&
    !in_array($action, $writeActions, true)
) {

    respond(false, 'Unknown action.', [], 400);
}

if (
    in_array($action, $readActions, true) &&
    $method !== 'GET'
) {

    respond(false, 'GET required.', [], 405);
}

if (
    in_array($action, $writeActions, true) &&
    $method !== 'POST'
) {

    respond(false, 'POST required.', [], 405);
}

$input = [];

if ($method === 'POST') {

    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';

    if (
        strtolower(trim(explode(';', $contentType)[0]))
        !== 'application/json'
    ) {

        respond(
            false,
            'JSON content required.',
            [],
            415
        );
    }

    $raw = file_get_contents('php://input');

    $input = json_decode($raw);

    if (
        json_last_error() !== JSON_ERROR_NONE ||
        !is_object($input)
    ) {

        respond(false, 'Invalid JSON.', [], 400);
    }

    $input = (array)$input;

    $token = $input['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {

        respond(
            false,
            'Invalid security token.',
            [],
            403
        );
    }
}

// ================================
// 5. Gift Collection Helper
// ================================

function getCollection($conn, $userId) {

    $stmt = $conn->prepare(
        "SELECT
            g.gift_id,
            g.gift_code,
            g.gift_name,
            g.description,
            g.icon,
            ug.user_gift_id,
            ug.earned_at,
            gs.shared_at
         FROM p3_gifts g

         LEFT JOIN p3_user_gifts ug
            ON g.gift_id = ug.gift_id
            AND ug.user_id = ?

         LEFT JOIN p3_gift_shares gs
            ON ug.user_gift_id = gs.user_gift_id

         ORDER BY g.gift_id"
    );

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $stmt->bind_result(
        $giftId,
        $giftCode,
        $giftName,
        $description,
        $icon,
        $userGiftId,
        $earnedAt,
        $sharedAt
    );

    $gifts = [];

    while ($stmt->fetch()) {

        $gifts[] = [
            'gift_id' => (int)$giftId,
            'gift_code' => $giftCode,
            'gift_name' => $giftName,
            'description' => $description,
            'icon' => $icon,

            'user_gift_id' => $userGiftId !== null
                ? (int)$userGiftId
                : null,

            'unlocked' => $userGiftId !== null,
            'shared' => $sharedAt !== null,
            'earned_at' => $earnedAt,
            'shared_at' => $sharedAt
        ];
    }

    $stmt->close();

    return $gifts;
}

// ================================
// 6. Gift Ownership Validation
// ================================

function ownsGift($conn, $userId, $userGiftId) {

    $stmt = $conn->prepare(
        "SELECT user_gift_id
         FROM p3_user_gifts
         WHERE user_gift_id = ?
         AND user_id = ?"
    );

    $stmt->bind_param(
        "ii",
        $userGiftId,
        $userId
    );

    $stmt->execute();

    $stmt->bind_result($foundId);

    $found = $stmt->fetch();

    $stmt->close();

    return (bool)$found;
}

// ================================
// 7. API Actions
// ================================

try {

    switch ($action) {

        // =========================
        // List My Gifts
        // =========================

        case 'list':

            $gifts = getCollection(
                $conn,
                $userId
            );

            $unlocked = 0;
            $shared = 0;

            foreach ($gifts as $gift) {

                if ($gift['unlocked']) {
                    $unlocked++;
                }

                if ($gift['shared']) {
                    $shared++;
                }
            }

            $total = count($gifts);

            respond(
                true,
                'Gift collection loaded.',
                [
                    'gifts' => $gifts,
                    'total' => $total,
                    'unlocked' => $unlocked,
                    'locked' => $total - $unlocked,
                    'shared' => $shared,

                    'progress' => $total > 0
                        ? round($unlocked / $total * 100)
                        : 0
                ]
            );

            break;

        // =========================
        // Share a Gift
        // =========================

        case 'share':

            $userGiftId =
                $input['user_gift_id'] ?? null;

            if (
                !is_int($userGiftId) ||
                $userGiftId <= 0 ||
                $userGiftId > 4294967295
            ) {

                respond(
                    false,
                    'Invalid gift ID.',
                    [],
                    400
                );
            }

            if (!ownsGift(
                $conn,
                $userId,
                $userGiftId
            )) {

                respond(
                    false,
                    'You do not own this gift.',
                    [],
                    403
                );
            }

            try {

                $stmt = $conn->prepare(
                    "INSERT INTO p3_gift_shares
                        (user_gift_id)
                     SELECT user_gift_id
                     FROM p3_user_gifts
                     WHERE user_gift_id = ?
                     AND user_id = ?"
                );

                $stmt->bind_param(
                    "ii",
                    $userGiftId,
                    $userId
                );

                $stmt->execute();

                $affected = $stmt->affected_rows;

                $stmt->close();

                if ($affected !== 1) {

                    respond(
                        false,
                        'Gift is unavailable.',
                        [],
                        403
                    );
                }

            } catch (mysqli_sql_exception $e) {

                if ((int)$e->getCode() === 1062) {

                    respond(
                        false,
                        'This gift has already been shared.',
                        [],
                        409
                    );
                }

                throw $e;
            }

            respond(
                true,
                'Gift shared successfully.'
            );

            break;

        // =========================
        // Unshare a Gift
        // =========================

        case 'unshare':

            $userGiftId =
                $input['user_gift_id'] ?? null;

            if (
                !is_int($userGiftId) ||
                $userGiftId <= 0 ||
                $userGiftId > 4294967295
            ) {

                respond(
                    false,
                    'Invalid gift ID.',
                    [],
                    400
                );
            }

            if (!ownsGift(
                $conn,
                $userId,
                $userGiftId
            )) {

                respond(
                    false,
                    'You do not own this gift.',
                    [],
                    403
                );
            }

            $stmt = $conn->prepare(
                "DELETE gs
                 FROM p3_gift_shares gs

                 JOIN p3_user_gifts ug
                    ON gs.user_gift_id = ug.user_gift_id

                 WHERE gs.user_gift_id = ?
                 AND ug.user_id = ?"
            );

            $stmt->bind_param(
                "ii",
                $userGiftId,
                $userId
            );

            $stmt->execute();

            $affected = $stmt->affected_rows;

            $stmt->close();

            if ($affected === 0) {

                respond(
                    false,
                    'This gift is not currently shared.',
                    [],
                    409
                );
            }

            respond(
                true,
                'Gift sharing removed successfully.'
            );

            break;

        // =========================
        // List Other Players
        // =========================

        case 'players':

            $stmt = $conn->prepare(
                "SELECT
                    u.user_id,
                    u.username,
                    p.display_name
                 FROM p3_users u

                 JOIN p3_profiles p
                    ON u.user_id = p.user_id

                 WHERE u.user_id != ?

                 ORDER BY p.display_name, u.user_id

                 LIMIT 100"
            );

            $stmt->bind_param("i", $userId);

            $stmt->execute();

            $stmt->bind_result(
                $playerId,
                $username,
                $displayName
            );

            $players = [];

            while ($stmt->fetch()) {

                $players[] = [
                    'user_id' => (int)$playerId,
                    'username' => $username,
                    'display_name' => $displayName
                ];
            }

            $stmt->close();

            respond(
                true,
                'Players loaded.',
                [
                    'players' => $players
                ]
            );

            break;

        // =========================
        // Compare Gift Collections
        // =========================

        case 'compare':

            $rawPlayerId = $_GET['player_id'] ?? '';

            if (!is_string($rawPlayerId)) {

                respond(
                    false,
                    'Invalid player ID.',
                    [],
                    400
                );
            }

            $playerId = filter_var(
                $rawPlayerId,
                FILTER_VALIDATE_INT,
                [
                    'options' => [
                        'min_range' => 1,
                        'max_range' => 4294967295
                    ]
                ]
            );

            if (
                $playerId === false ||
                $playerId === $userId
            ) {

                respond(
                    false,
                    'Select another valid player.',
                    [],
                    400
                );
            }

            // Verify target player

            $stmt = $conn->prepare(
                "SELECT display_name
                 FROM p3_profiles
                 WHERE user_id = ?"
            );

            $stmt->bind_param("i", $playerId);

            $stmt->execute();

            $stmt->bind_result($playerName);

            $found = $stmt->fetch();

            $stmt->close();

            if (!$found) {

                respond(
                    false,
                    'Player not found.',
                    [],
                    404
                );
            }

            // Load my own collection

            $myGifts = getCollection(
                $conn,
                $userId
            );

            $myCount = 0;

            foreach ($myGifts as $gift) {

                if ($gift['unlocked']) {
                    $myCount++;
                }
            }

            // Load only publicly shared gifts
            // from the other player

            $stmt = $conn->prepare(
                "SELECT
                    g.gift_id,
                    g.gift_name,
                    g.icon,
                    g.description,
                    gs.shared_at

                 FROM p3_gift_shares gs

                 JOIN p3_user_gifts ug
                    ON gs.user_gift_id = ug.user_gift_id

                 JOIN p3_gifts g
                    ON ug.gift_id = g.gift_id

                 WHERE ug.user_id = ?

                 ORDER BY g.gift_id"
            );

            $stmt->bind_param("i", $playerId);

            $stmt->execute();

            $stmt->bind_result(
                $giftId,
                $giftName,
                $icon,
                $description,
                $sharedAt
            );

            $playerGifts = [];

            while ($stmt->fetch()) {

                $playerGifts[] = [
                    'gift_id' => (int)$giftId,
                    'gift_name' => $giftName,
                    'icon' => $icon,
                    'description' => $description,
                    'shared_at' => $sharedAt
                ];
            }

            $stmt->close();

            respond(
                true,
                'Gift comparison loaded.',
                [
                    'my_unlocked_count' => $myCount,
                    'my_gifts' => $myGifts,

                    'player_id' => $playerId,
                    'player_name' => $playerName,

                    'player_shared_count' =>
                        count($playerGifts),

                    'player_gifts' => $playerGifts
                ]
            );

            break;
    }

} catch (Throwable $e) {

    error_log('Gift API operation failed.');

    respond(
        false,
        'Gift service temporarily unavailable.',
        [],
        503
    );
}