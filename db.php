
<?php
declare(strict_types=1);

// Santa's Workshop
// Database connection and visit-only fallback

mysqli_report(
    MYSQLI_REPORT_ERROR |
    MYSQLI_REPORT_STRICT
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

    // Log the technical error on the server.
    // Do not expose database credentials
    // or internal configuration to users.

    error_log($e->getMessage());

    header('Cache-Control: no-store');

    // Visit-only fallback is enabled only
    // by pages that explicitly opt in.

    if (
        defined('P3_ALLOW_VISIT_ONLY') &&
        P3_ALLOW_VISIT_ONLY === true
    ) {

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_write_close();
        }

        header('Location: offline.php', true, 303);

        exit;
    }

    // Preserve the original behavior
    // for all other database-dependent pages.

    http_response_code(503);

    exit(
        'Database unavailable. Please try again later.'
    );
}
