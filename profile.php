<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';

$userId = (int)$_SESSION['user_id'];
$error = '';
$success = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

function postText($key) {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

// Save profile and preferences
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = postText('csrf_token');
    $displayName = postText('display_name');
    $bio = postText('bio');
    $theme = postText('theme');
    $imageMode = postText('image_mode');
    $boardSize = postText('board_size');

    $music = isset($_POST['music_enabled']) ? 1 : 0;
    $reducedMotion = isset($_POST['reduced_motion']) ? 1 : 0;
    $autoTheme = isset($_POST['auto_theme']) ? 1 : 0;

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $error = 'Invalid request. Please try again.';

    } elseif (
        $displayName === '' ||
        mb_strlen($displayName) > 100
    ) {

        $error = 'Display name must contain 1-100 characters.';

    } elseif (mb_strlen($bio) > 500) {

        $error = 'Bio cannot exceed 500 characters.';

    } elseif (!in_array($theme, ['day', 'night'], true)) {

        $error = 'Invalid theme selection.';

    } elseif (!in_array(
        $imageMode,
        ['santa', 'snowman', 'tree'],
        true
    )) {

        $error = 'Invalid image mode.';

    } elseif (!in_array(
        $boardSize,
        ['3', '4', '6', '8', '10'],
        true
    )) {

        $error = 'Invalid board size.';

    } else {

        $boardSize = (int)$boardSize;

        try {
            $conn->begin_transaction();

            // Update personal profile
            $stmt = $conn->prepare(
                "UPDATE p3_profiles
                 SET display_name = ?, bio = ?
                 WHERE user_id = ?"
            );

            $stmt->bind_param(
                "ssi",
                $displayName,
                $bio,
                $userId
            );

            $stmt->execute();
            $stmt->close();

            // Update game preferences
            $stmt = $conn->prepare(
                "UPDATE p3_preferences
                 SET theme = ?,
                     image_mode = ?,
                     board_size = ?,
                     music_enabled = ?,
                     reduced_motion = ?,
                     auto_theme = ?
                 WHERE user_id = ?"
            );

            $stmt->bind_param(
                "ssiiiii",
                $theme,
                $imageMode,
                $boardSize,
                $music,
                $reducedMotion,
                $autoTheme,
                $userId
            );

            $stmt->execute();
            $stmt->close();

            $conn->commit();

            $_SESSION['profile_success'] =
                'Your profile and preferences have been saved!';

            header('Location: profile.php');
            exit;

        } catch (Throwable $e) {

            $conn->rollback();

            error_log('Project 3 profile update failed.');

            $error = 'Unable to save settings. Please try again.';
        }
    }
}

// Read saved profile and preferences
try {

    $stmt = $conn->prepare(
        "SELECT
            u.username,
            u.email,
            p.display_name,
            p.bio,
            pref.theme,
            pref.image_mode,
            pref.board_size,
            pref.music_enabled,
            pref.reduced_motion,
            pref.auto_theme
         FROM p3_users u
         JOIN p3_profiles p
            ON u.user_id = p.user_id
         JOIN p3_preferences pref
            ON u.user_id = pref.user_id
         WHERE u.user_id = ?"
    );

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $stmt->bind_result(
        $username,
        $email,
        $displayName,
        $bio,
        $theme,
        $imageMode,
        $boardSize,
        $music,
        $reducedMotion,
        $autoTheme
    );

    $found = $stmt->fetch();
    $stmt->close();

    if (!$found) {
        http_response_code(404);
        exit('User profile not found.');
    }

} catch (Throwable $e) {

    error_log('Project 3 profile read failed.');

    http_response_code(503);
    exit('Unable to load profile. Please try again later.');
}

$success = $_SESSION['profile_success'] ?? '';
unset($_SESSION['profile_success']);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <title>My Profile | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">
</head>

<body>

<header>
    <h1>🎄 Santa's Workshop</h1>

    <nav aria-label="Main navigation">
        <a href="index.php">Home</a>
        <a href="profile.php" aria-current="page">My Profile</a>
    </nav>
</header>

<main class="profile-container">

    <h2>My Profile</h2>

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

    <form method="POST" action="profile.php">

        <input type="hidden"
               name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']) ?>">

        <fieldset>

            <legend>Personal Information</legend>

            <label for="username">Username</label>

            <input type="text"
                   id="username"
                   value="<?= escape($username) ?>"
                   readonly>

            <label for="email">Email</label>

            <input type="email"
                   id="email"
                   value="<?= escape($email) ?>"
                   readonly>

            <label for="display_name">Display Name</label>

            <input type="text"
                   id="display_name"
                   name="display_name"
                   maxlength="100"
                   value="<?= escape($displayName) ?>"
                   required>

            <label for="bio">Bio</label>

            <textarea id="bio"
                      name="bio"
                      maxlength="500"
                      rows="4"><?= escape($bio) ?></textarea>

        </fieldset>

        <fieldset>

            <legend>Game Preferences</legend>

            <label for="theme">Theme</label>

            <select id="theme" name="theme">

                <option value="day"
                    <?= $theme === 'day' ? 'selected' : '' ?>>
                    Day Theme
                </option>

                <option value="night"
                    <?= $theme === 'night' ? 'selected' : '' ?>>
                    Night Theme
                </option>

            </select>

            <label for="image_mode">Image Mode</label>

            <select id="image_mode" name="image_mode">

                <option value="santa"
                    <?= $imageMode === 'santa' ? 'selected' : '' ?>>
                    Santa Claus
                </option>

                <option value="snowman"
                    <?= $imageMode === 'snowman' ? 'selected' : '' ?>>
                    Snowman
                </option>

                <option value="tree"
                    <?= $imageMode === 'tree' ? 'selected' : '' ?>>
                    Christmas Tree
                </option>

            </select>

            <label for="board_size">Board Size</label>

            <select id="board_size" name="board_size">

                <?php foreach ([3, 4, 6, 8, 10] as $size): ?>

                    <option value="<?= $size ?>"
                        <?= (int)$boardSize === $size
                            ? 'selected' : '' ?>>

                        <?= $size ?> × <?= $size ?>

                    </option>

                <?php endforeach; ?>

            </select>

            <div class="checkbox-group">

                <label>
                    <input type="checkbox"
                           name="music_enabled"
                           value="1"
                           <?= $music ? 'checked' : '' ?>>
                    Enable Background Music
                </label>

                <label>
                    <input type="checkbox"
                           name="reduced_motion"
                           value="1"
                           <?= $reducedMotion ? 'checked' : '' ?>>
                    Reduce Motion
                </label>

                <label>
                    <input type="checkbox"
                           name="auto_theme"
                           value="1"
                           <?= $autoTheme ? 'checked' : '' ?>>
                    Enable Automatic Theme
                </label>

            </div>

        </fieldset>

        <button type="submit">Save Preferences</button>

    </form>

    <p>
        <a href="index.php">Back to Home</a>
    </p>

</main>

</body>
</html>