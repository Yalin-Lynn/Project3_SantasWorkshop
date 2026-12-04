<?php
session_start();
require_once __DIR__ . '/db.php';

$error = '';
$username = '';

$success = $_SESSION['registration_success'] ?? '';
unset($_SESSION['registration_success']);

if (isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escape($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = is_string($_POST['username'] ?? null)
        ? trim($_POST['username']) : '';

    $password = is_string($_POST['password'] ?? null)
        ? $_POST['password'] : '';

    $token = $_POST['csrf_token'] ?? '';

    if (!is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)) {

        $error = 'Invalid request. Please try again.';

    } elseif ($username === '' || $password === '') {

        $error = 'Please enter your username and password.';

    } else {

        try {
            $stmt = $conn->prepare(
                "SELECT user_id, username, password_hash
                 FROM p3_users
                 WHERE username = ?"
            );

            $stmt->bind_param("s", $username);
            $stmt->execute();

            $stmt->bind_result(
                $userId,
                $storedUsername,
                $passwordHash
            );

            $found = $stmt->fetch();
            $stmt->close();

            if ($found && password_verify($password, $passwordHash)) {

                session_regenerate_id(true);

                $_SESSION['user_id'] = $userId;
                $_SESSION['username'] = $storedUsername;
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                header('Location: index.php');
                exit;

            } else {
                $error = 'Invalid username or password.';
            }

        } catch (Throwable $e) {
            error_log('Project 3 login failed.');
            $error = 'Login unavailable. Please try again.';
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Login | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">
</head>

<body>

<main class="auth-container">

    <h1>🎄 Santa's Workshop</h1>

    <h2>Log In</h2>

    <?php if ($success !== ''): ?>
        <p class="success-message" role="status">
            <?= escape($success) ?>
        </p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p class="error-message" role="alert">
            <?= escape($error) ?>
        </p>
    <?php endif; ?>

    <form method="POST" action="login.php">

        <input type="hidden"
               name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']) ?>">

        <label for="username">Username</label>

        <input type="text"
               id="username"
               name="username"
               autocomplete="username"
               maxlength="50"
               value="<?= escape($username) ?>"
               required>

        <label for="password">Password</label>

        <input type="password"
               id="password"
               name="password"
               autocomplete="current-password"
               required>

        <button type="submit">Log In</button>

    </form>

    <p>
        Don't have an account?
        <a href="register.php">Register here</a>
    </p>

</main>

</body>
</html>