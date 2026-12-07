<?php
declare(strict_types=1);

/**
 * Santa's Workshop
 * G2: Automatic Gift Reward Integration
 *
 * Gift system: Yalin Zhang
 * Gameplay integration: Yunxue Wu
 *
 * This module must be called inside the existing
 * game completion database transaction.
 *
 * It does not commit or roll back transactions.
 * It does not accept reward claims from clients.
 */

if (
    isset($_SERVER['SCRIPT_FILENAME']) &&
    realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__
) {
    http_response_code(403);
    exit('Direct access is not allowed.');
}

/**
 * Read authoritative completed-game statistics.
 */
function game_reward_statistics(
    mysqli $conn,
    int $userId
): array
{
    $stmt = $conn->prepare(
        "SELECT
            COUNT(*) AS completed_count,

            COALESCE(
                MAX(
                    CASE
                        WHEN size = 4
                        AND assistance_used = 0
                        AND elapsed_seconds <= 60
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS speed_master,

            COALESCE(
                MAX(
                    CASE
                        WHEN size = 10
                        AND assistance_used = 0
                        THEN 1
                        ELSE 0
                    END
                ),
                0
            ) AS legendary_trophy

         FROM game_sessions

         WHERE user_id = ?
         AND run_status = 'completed'"
    );

    $stmt->bind_param('i', $userId);

    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$row) {
        throw new RuntimeException(
            'Unable to read gift eligibility.'
        );
    }

    return [
        'completed_count' =>
            (int)$row['completed_count'],

        'speed_master' =>
            (bool)$row['speed_master'],

        'legendary_trophy' =>
            (bool)$row['legendary_trophy']
    ];
}

/**
 * Determine eligible gift codes using the
 * original G2 achievement requirements.
 */
function game_reward_eligible_codes(
    array $statistics
): array
{
    $codes = [];

    $completed =
        $statistics['completed_count'];

    // Gift 1: Complete one puzzle.

    if ($completed >= 1) {
        $codes[] = 'first_gift';
    }

    // Gift 2: Complete three puzzles.

    if ($completed >= 3) {
        $codes[] = 'winter_explorer';
    }

    // Gift 3: Unassisted 4x4 within 60 seconds.

    if ($statistics['speed_master']) {
        $codes[] = 'speed_master';
    }

    // Gift 4: Complete ten puzzles.

    if ($completed >= 10) {
        $codes[] = 'christmas_champion';
    }

    // Gift 5: Complete an unassisted 10x10.

    if ($statistics['legendary_trophy']) {
        $codes[] = 'legendary_trophy';
    }

    return $codes;
}

/**
 * Award all eligible gifts that the user
 * has not already received.
 *
 * Returns only newly unlocked gifts.
 */
function award_game_rewards(
    mysqli $conn,
    int $userId
): array
{
    if ($userId <= 0) {
        throw new InvalidArgumentException(
            'Invalid reward user.'
        );
    }

    $statistics = game_reward_statistics(
        $conn,
        $userId
    );

    $eligibleCodes = game_reward_eligible_codes(
        $statistics
    );

    $newGifts = [];

    foreach ($eligibleCodes as $giftCode) {

        // Read the gift definition.

        $giftStmt = $conn->prepare(
            "SELECT
                gift_id,
                gift_code,
                gift_name,
                description,
                icon

             FROM p3_gifts

             WHERE gift_code = ?"
        );

        $giftStmt->bind_param(
            's',
            $giftCode
        );

        $giftStmt->execute();

        $gift = $giftStmt
            ->get_result()
            ->fetch_assoc();

        $giftStmt->close();

        if (!$gift) {
            throw new RuntimeException(
                'Required gift definition missing: '
                . $giftCode
            );
        }

        $giftId = (int)$gift['gift_id'];

        // Insert the achievement.
        // The unique user_id/gift_id constraint
        // prevents duplicate rewards.

        $insertStmt = $conn->prepare(
            "INSERT INTO p3_user_gifts (
                user_id,
                gift_id
            )
            VALUES (?, ?)"
        );

        try {

            $insertStmt->bind_param(
                'ii',
                $userId,
                $giftId
            );

            $insertStmt->execute();

            $userGiftId =
                (int)$conn->insert_id;

            $newGifts[] = [
                'user_gift_id' => $userGiftId,

                'gift_id' => $giftId,

                'gift_code' =>
                    $gift['gift_code'],

                'gift_name' =>
                    $gift['gift_name'],

                'description' =>
                    $gift['description'],

                'icon' =>
                    $gift['icon']
            ];

        } catch (mysqli_sql_exception $e) {

            // Duplicate gift: already unlocked.
            // This is an expected idempotent result.

            if ((int)$e->getCode() !== 1062) {
                throw $e;
            }

        } finally {

            $insertStmt->close();
        }
    }

    return $newGifts;
}
