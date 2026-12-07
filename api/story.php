<?php
session_start();

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respond($success, $message, $data = [], $status = 200)
{
    http_response_code($status);

    echo json_encode([
        'success' => $success,
        'message' => $message,
        'data' => $data
    ], JSON_UNESCAPED_UNICODE);

    exit;
}


// Authentication

if (empty($_SESSION['user_id'])) {
    respond(false, 'Please log in first.', [], 401);
}

$userId = (int) $_SESSION['user_id'];

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


// Database connection

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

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

    $conn = new mysqli($host, $user, $pass, $db);
    $conn->set_charset('utf8mb4');

} catch (Throwable $e) {
    error_log('Story database connection failed.');

    respond(
        false,
        'Database unavailable. Please try again later.',
        [],
        503
    );
}


// Request validation

$action = $_GET['action'] ?? 'status';

if (!is_string($action) ||
    !in_array($action, [
        'status',
        'start',
        'choose',
        'restart'
    ], true)) {

    respond(false, 'Invalid action.', [], 400);
}

$method = $_SERVER['REQUEST_METHOD'];

if ($action === 'status' && $method !== 'GET') {
    respond(false, 'GET request required.', [], 405);
}

if ($action !== 'status' && $method !== 'POST') {
    respond(false, 'POST request required.', [], 405);
}

$input = [];

if ($method === 'POST') {

    $contentType = strtolower(
        trim(explode(
            ';',
            $_SERVER['CONTENT_TYPE'] ?? ''
        )[0])
    );

    if ($contentType !== 'application/json') {
        respond(false, 'JSON request required.', [], 415);
    }

    $decoded = json_decode(
        file_get_contents('php://input')
    );

    if (!is_object($decoded)) {
        respond(false, 'Invalid JSON request.', [], 400);
    }

    $input = (array) $decoded;

    $token = $input['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)) {

        respond(false, 'Invalid security token.', [], 403);
    }
}


// Read current story progress

function getProgress($conn, $userId, $lock = false)
{
    $sql = "
        SELECT
            p.current_chapter_id,
            p.selected_branch,
            p.puzzle_completed,
            p.story_completed,
            p.state_version,
            p.started_at,
            p.updated_at,
            c.chapter_code,
            c.title,
            c.narrative,
            c.icon,
            c.required_board_size,
            c.required_image_mode,
            c.is_ending
        FROM p3_story_progress p
        JOIN p3_story_chapters c
            ON p.current_chapter_id = c.chapter_id
        WHERE p.user_id = ?
    ";

    if ($lock) {
        $sql .= " FOR UPDATE";
    }

    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $userId);
    $stmt->execute();

    $result = $stmt->get_result();
    $progress = $result->fetch_assoc();

    $stmt->close();

    if (!$progress) {
        return null;
    }

    $progress['current_chapter_id'] =
        (int) $progress['current_chapter_id'];

    $progress['state_version'] =
        (int) $progress['state_version'];

    $progress['puzzle_completed'] =
        (bool) $progress['puzzle_completed'];

    $progress['story_completed'] =
        (bool) $progress['story_completed'];

    $progress['is_ending'] =
        (bool) $progress['is_ending'];

    $progress['required_board_size'] =
        $progress['required_board_size'] === null
        ? null
        : (int) $progress['required_board_size'];

    return $progress;
}


// Read available story choices

function getChoices($conn, $progress)
{
    if (!$progress || $progress['story_completed']) {
        return [];
    }

    $chapterId = $progress['current_chapter_id'];

    $stmt = $conn->prepare("
        SELECT
            choice_code,
            choice_text,
            requires_completion
        FROM p3_story_choices
        WHERE chapter_id = ?
        ORDER BY choice_id
    ");

    $stmt->bind_param('i', $chapterId);
    $stmt->execute();

    $result = $stmt->get_result();

    $choices = [];

    while ($row = $result->fetch_assoc()) {

        $requiresCompletion =
            (bool) $row['requires_completion'];

        $available =
            !$requiresCompletion ||
            $progress['puzzle_completed'];

        $choices[] = [
            'choice_code' => $row['choice_code'],
            'choice_text' => $row['choice_text'],
            'requires_completion' => $requiresCompletion,
            'available' => $available,
            'locked_reason' => $available
                ? null
                : 'Complete the required puzzle first.'
        ];
    }

    $stmt->close();

    return $choices;
}


// Build response data

function getStoryData($conn, $userId)
{
    $progress = getProgress($conn, $userId);

    return [
        'started' => $progress !== null,
        'progress' => $progress,
        'choices' => getChoices($conn, $progress)
    ];
}


// Find introductory chapter

function getIntroId($conn)
{
    $result = $conn->query("
        SELECT chapter_id
        FROM p3_story_chapters
        WHERE chapter_code = 'intro'
    ");

    $row = $result->fetch_assoc();

    if (!$row) {
        throw new RuntimeException(
            'Introductory chapter missing.'
        );
    }

    return (int) $row['chapter_id'];
}


// Validate state version

function getExpectedVersion($input)
{
    $version = $input['state_version'] ?? null;

    if (!is_int($version) ||
        $version < 0 ||
        $version > 4294967294) {

        respond(false, 'Invalid state version.', [], 400);
    }

    return $version;
}


// API actions

$inTransaction = false;

try {

    // STATUS

    if ($action === 'status') {

        $conn->begin_transaction();
        $inTransaction = true;

        $data = getStoryData($conn, $userId);

        $conn->commit();
        $inTransaction = false;

        respond(true, 'Story status loaded.', $data);
    }


    // START

    if ($action === 'start') {

        $introId = getIntroId($conn);

        $conn->begin_transaction();
        $inTransaction = true;

        $stmt = $conn->prepare("
            INSERT INTO p3_story_progress (
                user_id,
                current_chapter_id
            )
            VALUES (?, ?)
            ON DUPLICATE KEY UPDATE
                user_id = VALUES(user_id)
        ");

        $stmt->bind_param('ii', $userId, $introId);
        $stmt->execute();
        $stmt->close();

        $data = getStoryData($conn, $userId);

        $conn->commit();
        $inTransaction = false;

        respond(true, 'Story ready.', $data);
    }


    // CHOOSE

    if ($action === 'choose') {

        $choiceCode = $input['choice_code'] ?? '';

        if (!is_string($choiceCode) ||
            !preg_match(
                '/^[a-z_]{1,50}$/',
                $choiceCode
            )) {

            respond(false, 'Invalid story choice.', [], 400);
        }

        $expectedVersion = getExpectedVersion($input);

        $conn->begin_transaction();
        $inTransaction = true;

        $progress = getProgress($conn, $userId, true);

        if (!$progress) {
            $conn->rollback();
            $inTransaction = false;

            respond(false, 'Start the story first.', [], 409);
        }

        if ($progress['state_version'] !== $expectedVersion) {
            $conn->rollback();
            $inTransaction = false;

            respond(
                false,
                'Story progress has changed. Refresh and try again.',
                [],
                409
            );
        }

        if ($progress['story_completed']) {
            $conn->rollback();
            $inTransaction = false;

            respond(false, 'Story already completed.', [], 409);
        }

        $chapterId = $progress['current_chapter_id'];

        $stmt = $conn->prepare("
            SELECT
                s.next_chapter_id,
                s.requires_completion,
                c.chapter_code,
                c.is_ending
            FROM p3_story_choices s
            JOIN p3_story_chapters c
                ON s.next_chapter_id = c.chapter_id
            WHERE s.chapter_id = ?
              AND s.choice_code = ?
        ");

        $stmt->bind_param('is', $chapterId, $choiceCode);
        $stmt->execute();

        $choice = $stmt->get_result()->fetch_assoc();

        $stmt->close();

        if (!$choice) {
            $conn->rollback();
            $inTransaction = false;

            respond(
                false,
                'This choice is unavailable in the current chapter.',
                [],
                409
            );
        }

        if ($choice['requires_completion'] &&
            !$progress['puzzle_completed']) {

            $conn->rollback();
            $inTransaction = false;

            respond(
                false,
                'Complete the required puzzle first.',
                [],
                409
            );
        }

        $nextChapterId = (int) $choice['next_chapter_id'];

        $branch = $progress['selected_branch'];

        if ($progress['chapter_code'] === 'intro') {
            $branch = $choice['chapter_code'];
        }

        $completed = (int) $choice['is_ending'];

        $stmt = $conn->prepare("
            UPDATE p3_story_progress
            SET
                current_chapter_id = ?,
                selected_branch = ?,
                puzzle_completed = 0,
                story_completed = ?,
                state_version = state_version + 1
            WHERE user_id = ?
              AND state_version = ?
        ");

        $stmt->bind_param(
            'isiii',
            $nextChapterId,
            $branch,
            $completed,
            $userId,
            $expectedVersion
        );

        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            $stmt->close();

            $conn->rollback();
            $inTransaction = false;

            respond(false, 'Story update conflict.', [], 409);
        }

        $stmt->close();

        $data = getStoryData($conn, $userId);

        $conn->commit();
        $inTransaction = false;

        respond(true, 'Story choice saved.', $data);
    }


    // RESTART

    if ($action === 'restart') {

        $expectedVersion = getExpectedVersion($input);

        $introId = getIntroId($conn);

        $conn->begin_transaction();
        $inTransaction = true;

        $progress = getProgress($conn, $userId, true);

        if (!$progress ||
            $progress['state_version'] !== $expectedVersion) {

            $conn->rollback();
            $inTransaction = false;

            respond(
                false,
                'Story progress has changed. Refresh and try again.',
                [],
                409
            );
        }

        $stmt = $conn->prepare("
            UPDATE p3_story_progress
            SET
                current_chapter_id = ?,
                selected_branch = NULL,
                puzzle_completed = 0,
                story_completed = 0,
                state_version = state_version + 1,
                started_at = CURRENT_TIMESTAMP
            WHERE user_id = ?
              AND state_version = ?
        ");

        $stmt->bind_param(
            'iii',
            $introId,
            $userId,
            $expectedVersion
        );

        $stmt->execute();

        if ($stmt->affected_rows !== 1) {
            $stmt->close();

            $conn->rollback();
            $inTransaction = false;

            respond(false, 'Story update conflict.', [], 409);
        }

        $stmt->close();

        $data = getStoryData($conn, $userId);

        $conn->commit();
        $inTransaction = false;

        respond(true, 'Story restarted.', $data);
    }

} catch (Throwable $e) {

    if ($inTransaction) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }
    }

    error_log('Story API request failed.');

    respond(
        false,
        'Story service unavailable. Please try again later.',
        [],
        503
    );
}