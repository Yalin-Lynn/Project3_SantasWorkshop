<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$username = htmlspecialchars(
    $_SESSION['username'],
    ENT_QUOTES,
    'UTF-8'
);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">
</head>

<body>

<header>

    <h1>🎄 Santa's Workshop</h1>

    <nav aria-label="Main navigation">
        <a href="index.php" aria-current="page">Home</a>
        <a href="profile.php">My Profile</a>
    </nav>

</header>

<main>

    <h2>Hello, <?= $username ?>!</h2>

    <p>Welcome to your winter puzzle adventure!</p>

    <p>
        Customize your profile and game preferences
        before starting your adventure.
    </p>

    <p>
        <a href="profile.php">Edit My Profile</a>
    </p>

    <form method="POST" action="logout.php">

        <input type="hidden"
               name="csrf_token"
               value="<?= htmlspecialchars(
                   $_SESSION['csrf_token'],
                   ENT_QUOTES,
                   'UTF-8'
               ) ?>">

        <button type="submit">Log Out</button>

    </form>

</main>

</body>
</html>