<?php
declare(strict_types=1);

// api/db.php

function json_out(array $payload, int $code = 200): void
{
    http_response_code($code);

    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode(
        $payload,
        JSON_UNESCAPED_UNICODE |
        JSON_INVALID_UTF8_SUBSTITUTE
    );

    exit;
}

function success(array $data = []): void
{
    json_out([
        'ok' => true,
        'success' => true,
        'data' => $data
    ]);
}

function fail(string $message, int $code = 400): void
{
    json_out([
        'ok' => false,
        'success' => false,
        'error' => $message,
        'message' => $message
    ], $code);
}

function require_auth(): int
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $id = $_SESSION['user_id'] ?? null;

    if (!is_numeric($id) || (int)$id <= 0) {
        fail('Authentication required.', 401);
    }

    return (int)$id;
}

function db(): mysqli
{
    static $connection = null;

    if ($connection instanceof mysqli) {
        return $connection;
    }

    try {

        mysqli_report(
            MYSQLI_REPORT_ERROR |
            MYSQLI_REPORT_STRICT
        );

        $path = realpath(__DIR__);

        if (
            !$path ||
            !preg_match(
                '#^(/home/[^/]+)/public_html/#',
                $path,
                $matches
            )
        ) {
            fail('Database configuration unavailable.', 503);
        }

        require $matches[1] . '/db_credentials.php';

        $connection = new mysqli(
            $host,
            $user,
            $pass,
            $db
        );

        $connection->set_charset('utf8mb4');

        return $connection;

    } catch (Throwable $e) {

        error_log($e->getMessage());

        fail('Database unavailable.', 503);
    }
}

function require_method(string $method): void
{
    if ($_SERVER['REQUEST_METHOD'] !== $method) {
        fail('Method not allowed.', 405);
    }
}

function read_json_body(): array
{
    require_method('POST');

    $contentType = strtolower(
        trim(
            explode(
                ';',
                $_SERVER['CONTENT_TYPE'] ?? ''
            )[0]
        )
    );

    if ($contentType !== 'application/json') {
        fail('JSON content required.', 415);
    }

    $raw = file_get_contents('php://input');

    if (
        $raw === false ||
        strlen($raw) > 65536
    ) {
        fail('Invalid request body.', 400);
    }

    $object = json_decode($raw);

    if (
        json_last_error() !== JSON_ERROR_NONE ||
        !is_object($object)
    ) {
        fail('Malformed JSON.', 400);
    }

    $body = json_decode($raw, true);

    $token = $body['csrf_token'] ?? null;

    $expected = $_SESSION['csrf_token'] ?? null;

    if (
        !is_string($token) ||
        !is_string($expected) ||
        $expected === '' ||
        !hash_equals($expected, $token)
    ) {
        fail('Invalid CSRF token.', 403);
    }

    return $body;
}

function valid_size($size): bool
{
    return is_int($size) &&
        in_array($size, [3, 4, 6, 8, 10], true);
}

function valid_difficulty($difficulty): bool
{
    return is_string($difficulty) &&
        in_array(
            $difficulty,
            ['easy', 'normal', 'hard'],
            true
        );
}

function valid_image_mode($mode): bool
{
    return is_string($mode) &&
        in_array(
            $mode,
            ['santa', 'snowman', 'tree'],
            true
        );
}

function valid_id($id): bool
{
    return is_int($id) &&
        $id > 0 &&
        $id <= 4294967295;
}

function valid_run_id($id): bool
{
    return is_string($id) &&
        preg_match(
            '/^[a-zA-Z0-9_-]{1,64}$/D',
            $id
        ) === 1;
}

function solved_board(int $size): array
{
    $board = range(1, $size * $size - 1);

    $board[] = 0;

    return $board;
}

function valid_board($board, int $size): bool
{
    if (
        !valid_size($size) ||
        !is_array($board) ||
        count($board) !== $size * $size ||
        array_keys($board) !==
            range(0, $size * $size - 1)
    ) {
        return false;
    }

    foreach ($board as $value) {

        if (
            !is_int($value) ||
            $value < 0 ||
            $value >= $size * $size
        ) {
            return false;
        }
    }

    return count(array_unique($board))
        === $size * $size;
}

function legal_move(
    int $index,
    int $blank,
    int $size
): bool
{
    if (
        $index < 0 ||
        $blank < 0 ||
        $index >= $size * $size ||
        $blank >= $size * $size
    ) {
        return false;
    }

    return abs(
        intdiv($index, $size) -
        intdiv($blank, $size)
    ) + abs(
        $index % $size -
        $blank % $size
    ) === 1;
}

function is_solved(
    array $board,
    int $size
): bool
{
    return $board === solved_board($size);
}

function shuffled_board(
    int $size,
    string $difficulty
): array
{
    $board = solved_board($size);

    $blank = $size * $size - 1;

    $previous = -1;

    $multipliers = [
        'easy' => 5,
        'normal' => 12,
        'hard' => 20
    ];

    $steps = $size * $size *
        ($multipliers[$difficulty] ?? 12);

    for ($i = 0; $i < $steps; $i++) {

        $neighbors = [];

        foreach (
            [
                $blank - 1,
                $blank + 1,
                $blank - $size,
                $blank + $size
            ] as $index
        ) {

            if (
                legal_move($index, $blank, $size) &&
                $index !== $previous
            ) {
                $neighbors[] = $index;
            }
        }

        $next = $neighbors[
            random_int(0, count($neighbors) - 1)
        ];

        $board[$blank] = $board[$next];

        $board[$next] = 0;

        $previous = $blank;

        $blank = $next;
    }

    if (is_solved($board, $size)) {

        $board[$blank] = $board[$blank - 1];

        $board[$blank - 1] = 0;
    }

    return $board;
}