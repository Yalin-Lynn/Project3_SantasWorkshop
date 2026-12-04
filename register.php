<?php
session_start();
require_once __DIR__ . '/db.php';

$error = '';
$username = '';
$email = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escape($value) {
    return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $username = trim($_POST['username'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';
    $token = $_POST['csrf_token'] ?? '';

    if (!hash_equals($_SESSION['csrf_token'], $token)) {
        $error = 'Invalid request. Please try again.';

    } elseif (!preg_match('/^[a-zA-Z0-9_]{3,50}$/', $username)) {
        $error = 'Username must contain 3-50 letters, numbers, or underscores.';

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 255) {
        $error = 'Please enter a valid email address.';

    } elseif (strlen($password) < 8 || strlen($password) > 72) {
        $error = 'Password must contain 8-72 bytes.';

    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';

    } else {

        try {
            $conn->begin_transaction();

            $hash = password_hash($password, PASSWORD_DEFAULT);

            // Create user account
            $stmt = $conn->prepare(
                "INSERT INTO p3_users
                (username, email, password_hash)
                VALUES (?, ?, ?)"
            );

            $stmt->bind_param("sss", $username, $email, $hash);
            $stmt->execute();

            $userId = $conn->insert_id;
            $stmt->close();

            // Create default profile
            $stmt = $conn->prepare(
                "INSERT INTO p3_profiles
                (user_id, display_name)
                VALUES (?, ?)"
            );

            $stmt->bind_param("is", $userId, $username);
            $stmt->execute();
            $stmt->close();

            // Create default preferences
            $stmt = $conn->prepare(
                "INSERT INTO p3_preferences (user_id)
                VALUES (?)"
            );

            $stmt->bind_param("i", $userId);
            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $_SESSION['registration_success'] =
                'Registration successful! Please log in.';

            header('Location: login.php');
            exit;

        } catch (Throwable $e) {

            $conn->rollback();

            if ((int)$e->getCode() === 1062) {
                $error = 'Username or email already exists.';
            } else {
                error_log('Project 3 registration failed.');
                $error = 'Registration failed. Please try again.';
            }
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

    <title>Register | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">
</head>

<body>

<main class="auth-container">

    <h1>🎄 Santa's Workshop</h1>

    <h2>Create an Account</h2>

    <?php if ($error !== ''): ?>
        <p class="error-message" role="alert">
            <?= escape($error) ?>
        </p>
    <?php endif; ?>

    <form method="POST" action="register.php">

        <input type="hidden"
               name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']) ?>">

        <label for="username">Username</label>

        <input type="text"
               id="username"
               name="username"
               minlength="3"
               maxlength="50"
               pattern="[a-zA-Z0-9_]{3,50}"
               autocomplete="username"
               value="<?= escape($username) ?>"
               required>

        <label for="email">Email</label>

        <input type="email"
               id="email"
               name="email"
               maxlength="255"
               autocomplete="email"
               value="<?= escape($email) ?>"
               required>

        <label for="password">Password</label>

        <input type="password"
               id="password"
               name="password"
               minlength="8"
               autocomplete="new-password"
               required>

        <label for="confirm_password">Confirm Password</label>

        <input type="password"
               id="confirm_password"
               name="confirm_password"
               minlength="8"
               autocomplete="new-password"
               required>

        <button type="submit">Register</button>

    </form>

    <p>
        Already have an account?
        <a href="login.php">Log in</a>
    </p>

</main>

</body>
</html>