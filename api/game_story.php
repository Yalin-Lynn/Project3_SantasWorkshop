<?php
declare(strict_types=1);

/**
 * Santa's Workshop
 * G4: Story Puzzle Integration
 *
 * Story system: Yalin Zhang
 * Gameplay integration: Yunxue Wu
 *
 * All database operations must run inside
 * the caller's game transaction.
 */

if (
    isset($_SERVER['SCRIPT_FILENAME']) &&
    realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__
) {
    http_response_code(403);
    exit('Direct access is not allowed.');
}

/**
 * Read and lock the player's current story progress.
 */
function game_story_progress(
    mysqli $conn,
    int $userId
): ?array
{
    $stmt = $conn->prepare(
        "SELECT
            p.current_chapter_id,
            p.selected_branch,
            p.puzzle_completed,
            p.story_completed,
            p.state_version,
            c.chapter_code,
            c.title,
            c.required_board_size,
            c.required_image_mode,
            c.is_ending

         FROM p3_story_progress p

         INNER JOIN p3_story_chapters c
            ON p.current_chapter_id = c.chapter_id

         WHERE p.user_id = ?

         FOR UPDATE"
    );

    $stmt->bind_param('i', $userId);

    $stmt->execute();

    $row = $stmt->get_result()->fetch_assoc();

    $stmt->close();

    if (!$row) {
        return null;
    }

    return [
        'chapter_id' =>
            (int)$row['current_chapter_id'],

        'chapter_code' =>
            $row['chapter_code'],

        'title' =>
            $row['title'],

        'selected_branch' =>
            $row['selected_branch'],

        'puzzle_completed' =>
            (bool)$row['puzzle_completed'],

        'story_completed' =>
            (bool)$row['story_completed'],

        'state_version' =>
            (int)$row['state_version'],

        'required_board_size' =>
            $row['required_board_size'] === null
                ? null
                : (int)$row['required_board_size'],

        'required_image_mode' =>
            $row['required_image_mode'],

        'is_ending' =>
            (bool)$row['is_ending']
    ];
}

/**
 * Validate a new story puzzle request.
 *
 * Client values are treated only as requested
 * settings, never as authoritative progress.
 */
function game_story_validate_start(
    mysqli $conn,
    int $userId,
    int $chapterId,
    int $expectedVersion,
    int $size,
    string $imageMode
): array
{
    $progress = game_story_progress(
        $conn,
        $userId
    );

    if (!$progress) {
        return [
            'valid' => false,
            'message' => 'Start the story first.'
        ];
    }

    if (
        $progress['story_completed'] ||
        $progress['is_ending']
    ) {
        return [
            'valid' => false,
            'message' => 'The story is already completed.'
        ];
    }

    if ($progress['chapter_id'] !== $chapterId) {
        return [
            'valid' => false,
            'message' => 'The story chapter has changed.'
        ];
    }

    if (
        $progress['state_version'] !==
        $expectedVersion
    ) {
        return [
            'valid' => false,
            'message' => 'Story progress has changed. Refresh and try again.'
        ];
    }

    if ($progress['puzzle_completed']) {
        return [
            'valid' => false,
            'message' => 'This story puzzle is already completed.'
        ];
    }

    if (
        $progress['required_board_size'] === null ||
        $progress['required_image_mode'] === null
    ) {
        return [
            'valid' => false,
            'message' => 'This chapter does not require a puzzle.'
        ];
    }

    if (
        $progress['required_board_size'] !== $size ||
        $progress['required_image_mode'] !== $imageMode
    ) {
        return [
            'valid' => false,
            'message' => 'Puzzle settings do not match the story chapter.'
        ];
    }

    return [
        'valid' => true,

        'chapter_id' =>
            $progress['chapter_id'],

        'state_version' =>
            $progress['state_version'],

        'chapter_code' =>
            $progress['chapter_code'],

        'title' =>
            $progress['title'],

        'size' =>
            $progress['required_board_size'],

        'image_mode' =>
            $progress['required_image_mode']
    ];
}

/**
 * Mark a story puzzle as completed.
 *
 * Must only be called after the game server
 * has verified and saved a solved puzzle.
 */
function game_story_complete(
    mysqli $conn,
    int $userId,
    int $sessionId
): array
{
    // Read the authoritative game session.

    $stmt = $conn->prepare(
        "SELECT
            id,
            user_id,
            size,
            image_mode,
            current_board,
            run_status,
            story_chapter_id,
            story_state_version

         FROM game_sessions

         WHERE id = ?
         AND user_id = ?

         FOR UPDATE"
    );

    $stmt->bind_param(
        'ii',
        $sessionId,
        $userId
    );

    $stmt->execute();

    $session = $stmt
        ->get_result()
        ->fetch_assoc();

    $stmt->close();

    if (!$session) {
        throw new RuntimeException(
            'Game session unavailable.'
        );
    }

    // Ordinary games do not advance the story.

    if (
        $session['story_chapter_id'] === null &&
        $session['story_state_version'] === null
    ) {
        return [
            'story_game' => false,
            'updated' => false,
            'reason' => 'not_story_game'
        ];
    }

    if (
        $session['story_chapter_id'] === null ||
        $session['story_state_version'] === null
    ) {
        throw new RuntimeException(
            'Incomplete story game binding.'
        );
    }

    // Abandoned or unfinished games are rejected.

    if ($session['run_status'] !== 'completed') {
        return [
            'story_game' => true,
            'updated' => false,
            'reason' => 'game_not_completed'
        ];
    }

    $size = (int)$session['size'];

    $board = json_decode(
        $session['current_board'],
        true
    );

    // Verify the saved board again.

    if (
        !in_array($size, [3, 4, 6, 8, 10], true) ||
        !is_array($board)
    ) {
        throw new RuntimeException(
            'Invalid completed puzzle.'
        );
    }

    $expectedBoard = range(
        1,
        $size * $size - 1
    );

    $expectedBoard[] = 0;

    if ($board !== $expectedBoard) {
        throw new RuntimeException(
            'Story puzzle is not solved.'
        );
    }

    // Read the current story state.

    $progress = game_story_progress(
        $conn,
        $userId
    );

    if (!$progress) {
        return [
            'story_game' => true,
            'updated' => false,
            'reason' => 'story_not_found'
        ];
    }

    $chapterId =
        (int)$session['story_chapter_id'];

    $expectedVersion =
        (int)$session['story_state_version'];

    // Prevent old games from unlocking a new story.

    if (
        $progress['chapter_id'] !== $chapterId ||
        $progress['state_version'] !== $expectedVersion
    ) {
        return [
            'story_game' => true,
            'updated' => false,
            'reason' => 'stale_story_context'
        ];
    }

    if (
        $progress['story_completed'] ||
        $progress['is_ending'] ||
        $progress['puzzle_completed']
    ) {
        return [
            'story_game' => true,
            'updated' => false,
            'reason' => 'story_already_unlocked'
        ];
    }

    // Confirm the game matches the chapter.

    if (
        $progress['required_board_size'] !== $size ||
        $progress['required_image_mode'] !==
            $session['image_mode']
    ) {
        return [
            'story_game' => true,
            'updated' => false,
            'reason' => 'puzzle_settings_mismatch'
        ];
    }

    // Update only the matching story version.

    $stmt = $conn->prepare(
        "UPDATE p3_story_progress

         SET puzzle_completed = 1,
             state_version = state_version + 1

         WHERE user_id = ?
         AND current_chapter_id = ?
         AND state_version = ?
         AND puzzle_completed = 0
         AND story_completed = 0"
    );

    $stmt->bind_param(
        'iii',
        $userId,
        $chapterId,
        $expectedVersion
    );

    $stmt->execute();

    $affected = $stmt->affected_rows;

    $stmt->close();

    if ($affected !== 1) {
        return [
            'story_game' => true,
            'updated' => false,
            'reason' => 'story_update_conflict'
        ];
    }

    return [
        'story_game' => true,
        'updated' => true,

        'chapter_id' => $chapterId,

        'chapter_code' =>
            $progress['chapter_code'],

        'chapter_title' =>
            $progress['title'],

        'puzzle_completed' => true,

        'state_version' =>
            $expectedVersion + 1,

        'message' =>
            'Story puzzle completed! Return to the story to continue your adventure.'
    ];
}
