<?php
// Santa's Workshop - User Profile and Preferences
// Author: Yalin Zhang

session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/theme.php';

$userId = (int)$_SESSION['user_id'];

$error = '';
$success = '';

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Escape HTML output
function escape($value) {
    return htmlspecialchars(
        (string)$value,
        ENT_QUOTES,
        'UTF-8'
    );
}

// Safely read form input
function postText($key) {
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

// ================================
// 1. Save Profile and Preferences
// ================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = postText('csrf_token');
    $displayName = postText('display_name');
    $bio = postText('bio');
    $theme = postText('theme');
    $imageMode = postText('image_mode');
    $boardSize = postText('board_size');

    $music = isset($_POST['music_enabled']) ? 1 : 0;

    $reducedMotion =
        isset($_POST['reduced_motion']) ? 1 : 0;

    $autoTheme =
        isset($_POST['auto_theme']) ? 1 : 0;

    $invalidCheckbox = false;

    foreach (
        ['music_enabled', 'reduced_motion', 'auto_theme']
        as $key
    ) {
        if (
            isset($_POST[$key]) &&
            $_POST[$key] !== '1'
        ) {
            $invalidCheckbox = true;
        }
    }

    // Server-side validation

    if (!hash_equals($_SESSION['csrf_token'], $token)) {

        $error = 'Invalid request. Please try again.';

    } elseif (
        $displayName === '' ||
        mb_strlen($displayName, 'UTF-8') > 100
    ) {

        $error =
            'Display name must contain 1-100 characters.';

    } elseif (mb_strlen($bio, 'UTF-8') > 500) {

        $error = 'Bio cannot exceed 500 characters.';

    } elseif (!in_array(
        $theme,
        ['day', 'night'],
        true
    )) {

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

    } elseif ($invalidCheckbox) {

        $error = 'Invalid preference selection.';

    } else {

        $boardSize = (int)$boardSize;

        try {

            $conn->begin_transaction();

            // Update personal profile

            $stmt = $conn->prepare(
                "UPDATE p3_profiles
                 SET display_name = ?,
                     bio = ?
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

            try {
                $conn->rollback();
            } catch (Throwable $rollbackError) {
                error_log('Profile rollback failed.');
            }

            error_log('Project 3 profile update failed.');

            $error =
                'Unable to save settings. Please try again.';
        }
    }
}

// ================================
// 2. Read Saved User Information
// ================================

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

    exit(
        'Unable to load profile. Please try again later.'
    );
}

// ================================
// 3. Success Message
// ================================

$success = $_SESSION['profile_success'] ?? '';

unset($_SESSION['profile_success']);

// ================================
// 4. Load Advanced Theme Settings
// ================================

$themeSettings = loadThemeSettings($conn, $userId);

if (
    isset($themeSettings['error']) &&
    $error === ''
) {
    $error = $themeSettings['error'];
}

?>

<!DOCTYPE html>

<html lang="en"
      data-theme="<?= escape($themeSettings['theme']) ?>"
      data-auto-theme="<?= $themeSettings['auto_theme'] ? 'true' : 'false' ?>"
      data-reduced-motion="<?= $themeSettings['reduced_motion'] ? 'true' : 'false' ?>">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="Customize your Santa's Workshop profile and game preferences.">

    <title>My Profile | Santa's Workshop</title>

    <link rel="stylesheet" href="css/style.css">

    <script src="js/themes.js" defer></script>

</head>

<body>

<a class="skip-link" href="#main-content">
    Skip to main content
</a>

<!-- ================================
     Website Header
================================ -->

<header>

    <h1>🎄 Santa's Workshop</h1>

    <nav aria-label="Main navigation">
    <?php require __DIR__ . '/includes/navigation.php'; ?>
</nav>

        <a href="index.php">
            Home
        </a>

        <a href="profile.php" aria-current="page">
            My Profile
        </a>

        <?php if (is_file(__DIR__ . '/game.php')): ?>

            <a href="game.php">
                Play Game
            </a>

        <?php endif; ?>

        <?php if (is_file(__DIR__ . '/leaderboard.php')): ?>

            <a href="leaderboard.php">
                Leaderboard
            </a>

        <?php endif; ?>

        <?php if (is_file(__DIR__ . '/rewards.php')): ?>

            <a href="rewards.php">
                Gifts
            </a>

        <?php endif; ?>

        <?php if (is_file(__DIR__ . '/story.php')): ?>

            <a href="story.php">
                Story
            </a>

        <?php endif; ?>

        <?php if (is_file(__DIR__ . '/friends.php')): ?>

            <a href="friends.php">
                Friends
            </a>

        <?php endif; ?>

    </nav>

</header>

<!-- ================================
     Main Profile Content
================================ -->

<main class="profile-container"
      id="main-content">

    <h2>👤 My Profile</h2>

    <p>
        Personalize your winter adventure and create
        your own magical Christmas experience.
    </p>

    <!-- Success Message -->

    <?php if ($success !== ''): ?>

        <p class="success-message" role="status">

            <?= escape($success) ?>

        </p>

    <?php endif; ?>

    <!-- Error Message -->

    <?php if ($error !== ''): ?>

        <p class="error-message" role="alert">

            <?= escape($error) ?>

        </p>

    <?php endif; ?>

    <!-- Profile Form -->

    <form method="POST" action="profile.php">

        <input type="hidden"
               name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']) ?>">

        <!-- ================================
             Personal Information
        ================================ -->

        <fieldset>

            <legend>
                👤 Personal Information
            </legend>

            <label for="username">
                Username
            </label>

            <input type="text"
                   id="username"
                   value="<?= escape($username) ?>"
                   readonly>

            <label for="email">
                Email
            </label>

            <input type="email"
                   id="email"
                   value="<?= escape($email) ?>"
                   readonly>

            <label for="display_name">
                Display Name
            </label>

            <input type="text"
                   id="display_name"
                   name="display_name"
                   maxlength="100"
                   value="<?= escape($displayName) ?>"
                   required>

            <label for="bio">
                Bio
            </label>

            <textarea id="bio"
                      name="bio"
                      maxlength="500"
                      rows="4"
                      placeholder="Tell us about yourself..."><?= escape($bio) ?></textarea>

        </fieldset>

        <!-- ================================
             Game Preferences
        ================================ -->

        <fieldset>

            <legend>
                🧩 Game Preferences
            </legend>

            <label for="image_mode">
                Puzzle Image Mode
            </label>

            <select id="image_mode"
                    name="image_mode">

                <option value="santa"
                    <?= $imageMode === 'santa'
                        ? 'selected' : '' ?>>

                    Santa Claus

                </option>

                <option value="snowman"
                    <?= $imageMode === 'snowman'
                        ? 'selected' : '' ?>>

                    Snowman

                </option>

                <option value="tree"
                    <?= $imageMode === 'tree'
                        ? 'selected' : '' ?>>

                    Christmas Tree

                </option>

            </select>

            <label for="board_size">
                Preferred Board Size
            </label>

            <select id="board_size"
                    name="board_size">

                <?php foreach (
                    [3, 4, 6, 8, 10] as $size
                ): ?>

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

            </div>

            <p>
                Music will require a user action
                before playback begins.
            </p>

        </fieldset>

        <!-- ================================
             Advanced Themes - Graduate G1
        ================================ -->

        <fieldset>

            <legend>
                🎨 Advanced Theme Settings
            </legend>

            <label for="theme">
                Preferred Theme
            </label>

            <select id="theme"
                    name="theme"
                    aria-describedby="theme-rules">

                <option value="day"
                    <?= $theme === 'day'
                        ? 'selected' : '' ?>>

                    ☀️ Day Theme

                </option>

                <option value="night"
                    <?= $theme === 'night'
                        ? 'selected' : '' ?>>

                    🌙 Night Theme

                </option>

            </select>

            <div class="checkbox-group">

                <label>

                    <input type="checkbox"
                           name="auto_theme"
                           value="1"
                           aria-describedby="theme-rules"
                           <?= $autoTheme ? 'checked' : '' ?>>

                    Enable Automatic Theme

                </label>

                <label>

                    <input type="checkbox"
                           name="reduced_motion"
                           value="1"
                           aria-describedby="theme-rules"
                           <?= $reducedMotion
                               ? 'checked' : '' ?>>

                    Reduce Motion and Disable Snow Animation

                </label>

            </div>

            <!-- Current Theme Status -->

            <div class="settings-grid">

                <div class="setting-item">

                    <span aria-hidden="true">
                        🎨
                    </span>

                    <strong>
                        Active Theme
                    </strong>

                    <p id="active-theme">

                        <?= escape(
                            ucfirst($themeSettings['theme'])
                        ) ?>

                    </p>

                </div>

                <div class="setting-item">

                    <span aria-hidden="true">
                        ✨
                    </span>

                    <strong>
                        Reduced Motion
                    </strong>

                    <p id="active-motion">

                        <?= $themeSettings['reduced_motion']
                            ? 'Enabled' : 'Disabled' ?>

                    </p>

                </div>

            </div>

            <!-- Theme Priority Rules -->

            <div class="theme-note"
                 id="theme-rules">

                <h3>
                    Theme Rules
                </h3>

                <p>
                    <strong>Manual Theme:</strong>
                    Choose your preferred day or night theme.
                </p>

                <p>
                    <strong>Automatic Theme:</strong>
                    Day mode is active from 7:00 AM
                    until 7:00 PM. Night mode is active
                    during the remaining hours.
                </p>

                <p>
                    <strong>Theme Priority:</strong>
                    Automatic theme overrides the manual
                    theme selection when enabled.
                </p>

                <p>
                    <strong>Reduced Motion:</strong>
                    Snow animations and decorative transitions
                    are disabled when reduced motion is enabled.
                </p>

                <p>
                    <strong>Accessibility:</strong>
                    System reduced-motion preferences
                    are also respected.
                </p>

            </div>

        </fieldset>

        <!-- Save Button -->

        <button type="submit">

            💾 Save Preferences

        </button>

    </form>

    <p>

        <a href="index.php">

            ← Back to Home

        </a>

    </p>

    <!-- Logout -->

    <form class="logout-form"
          method="POST"
          action="logout.php">

        <input type="hidden"
               name="csrf_token"
               value="<?= escape($_SESSION['csrf_token']) ?>">

        <button type="submit"
                class="button-secondary">

            Log Out

        </button>

    </form>

</main>

<!-- ================================
     Website Footer
================================ -->

<footer>

    <p>
        🎄 Santa's Workshop — Adaptive Winter Fifteen Puzzle
    </p>

    <p>
        CSC 6370 | Fall 2026 | Georgia State University
    </p>

    <p>
        Developed by Yalin Zhang &amp; Yunxue Wu
    </p>

</footer>

</body>

</html>