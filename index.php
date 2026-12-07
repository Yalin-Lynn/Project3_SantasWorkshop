<?php
session_start();

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/includes/theme.php';

$userId = (int)$_SESSION['user_id'];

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

// Default user settings
$displayName = $_SESSION['username'];
$boardSize = 4;
$imageMode = 'santa';
$settingsError = '';

// Load saved profile and game preferences
try {

    $stmt = $conn->prepare(
        "SELECT p.display_name,
                pref.board_size,
                pref.image_mode
         FROM p3_profiles p
         JOIN p3_preferences pref
            ON p.user_id = pref.user_id
         WHERE p.user_id = ?"
    );

    $stmt->bind_param("i", $userId);
    $stmt->execute();

    $stmt->bind_result(
        $savedName,
        $savedSize,
        $savedImage
    );

    if ($stmt->fetch()) {

        $displayName = $savedName;
        $boardSize = $savedSize;
        $imageMode = $savedImage;

    } else {

        $settingsError =
            'Saved preferences could not be found.';
    }

    $stmt->close();

} catch (Throwable $e) {

    error_log('Unable to load homepage preferences.');

    $settingsError =
        'Saved preferences are temporarily unavailable.';
}

// Load shared advanced theme settings
$themeSettings = loadThemeSettings($conn, $userId);

$theme = $themeSettings['theme'];
$autoTheme = $themeSettings['auto_theme'];
$reducedMotion = $themeSettings['reduced_motion'];

if (isset($themeSettings['error'])) {
    $settingsError = $themeSettings['error'];
}

// Image mode display names
$imageNames = [
    'santa' => 'Santa Claus',
    'snowman' => 'Snowman',
    'tree' => 'Christmas Tree'
];

$imageName = $imageNames[$imageMode] ?? 'Santa Claus';

// Main website features
$features = [
    [
        'icon' => '🧩',
        'title' => 'Play Puzzle',
        'description' =>
            'Challenge yourself with festive sliding puzzles and adaptive difficulty.',
        'file' => 'game.php',
        'button' => 'Start Playing'
    ],
    [
        'icon' => '👤',
        'title' => 'My Profile',
        'description' =>
            'Customize your profile, themes, puzzle images, and game preferences.',
        'file' => 'profile.php',
        'button' => 'Edit Profile'
    ],
    [
        'icon' => '🏆',
        'title' => 'Leaderboard',
        'description' =>
            'Compare puzzle scores and celebrate the best winter puzzle players.',
        'file' => 'leaderboard.php',
        'button' => 'View Rankings'
    ],
    [
        'icon' => '🎁',
        'title' => 'Christmas Gifts',
        'description' =>
            'Earn special Christmas gifts by completing puzzles and achievements.',
        'file' => 'rewards.php',
        'button' => 'View Gifts'
    ],
    [
        'icon' => '📖',
        'title' => 'Christmas Story',
        'description' =>
            'Explore a magical winter story where your choices shape the adventure.',
        'file' => 'story.php',
        'button' => 'Read Story'
    ],
    [
        'icon' => '🤝',
        'title' => 'Friends & Challenges',
        'description' =>
            'Connect with friends and enjoy shared winter puzzle challenges.',
        'file' => 'friends.php',
        'button' => 'Find Friends'
    ]
];
?>

<!DOCTYPE html>
<html lang="en"
      data-theme="<?= escape($theme) ?>"
      data-auto-theme="<?= $autoTheme ? 'true' : 'false' ?>"
      data-reduced-motion="<?= $reducedMotion ? 'true' : 'false' ?>">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1.0">

    <meta name="description"
          content="Santa's Workshop is a festive adaptive winter puzzle adventure.">

    <title>Santa's Workshop | Home</title>

    <link rel="stylesheet" href="css/style.css">

    <script src="js/themes.js" defer></script>

</head>

<body>

<a class="skip-link" href="#main-content">
    Skip to main content
</a>

<!-- Website Header -->

<header>

    <h1>🎄 Santa's Workshop</h1>

    <nav aria-label="Main navigation">
    <?php require __DIR__ . '/includes/navigation.php'; ?>
</nav>

        <a href="index.php" aria-current="page">
            Home
        </a>

        <a href="profile.php">
            My Profile
        </a>
        <a href="team.html">
        Team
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

<!-- Main Content -->

<main id="main-content">

    <?php if ($settingsError !== ''): ?>

        <p class="error-message" role="alert">
            <?= escape($settingsError) ?>
        </p>

    <?php endif; ?>

    <!-- Welcome Section -->

    <section class="hero"
             aria-labelledby="hero-title">

        <div class="hero-icon" aria-hidden="true">
            🎅
        </div>

        <h2 id="hero-title">
            Welcome to Santa's Workshop!
        </h2>

        <p>
            Hello, <?= escape($displayName) ?>!
        </p>

        <p>
            Step into a magical winter adventure.
            Solve festive puzzles, collect Christmas gifts,
            discover enchanting stories, and challenge your friends.
        </p>

        <div class="hero-actions">

            <?php if (is_file(__DIR__ . '/game.php')): ?>

                <a class="button button-secondary"
                   href="game.php">

                    🧩 Start Adventure

                </a>

            <?php else: ?>

                <span class="coming-soon">
                    Puzzle Adventure — Coming Soon
                </span>

            <?php endif; ?>

            <a class="button" href="profile.php">

                ⚙️ Customize Experience

            </a>

        </div>

    </section>

    <!-- Personalized Game Settings -->

    <section aria-labelledby="settings-title">

        <h2 id="settings-title" class="section-title">
            Your Winter Experience
        </h2>

        <div class="settings-grid">

            <!-- Active Theme -->

            <div class="setting-item">

                <span aria-hidden="true">🎨</span>

                <strong>Theme</strong>

                <p id="active-theme">
                    <?= escape(ucfirst($theme)) ?>
                </p>

            </div>

            <!-- Board Size -->

            <div class="setting-item">

                <span aria-hidden="true">🧩</span>

                <strong>Board Size</strong>

                <p>
                    <?= (int)$boardSize ?>
                    ×
                    <?= (int)$boardSize ?>
                </p>

            </div>

            <!-- Image Mode -->

            <div class="setting-item">

                <span aria-hidden="true">🖼️</span>

                <strong>Image Mode</strong>

                <p>
                    <?= escape($imageName) ?>
                </p>

            </div>

            <!-- Reduced Motion -->

            <div class="setting-item">

                <span aria-hidden="true">✨</span>

                <strong>Reduced Motion</strong>

                <p id="active-motion">
                    <?= $reducedMotion ? 'Enabled' : 'Disabled' ?>
                </p>

            </div>

        </div>

    </section>

    <!-- Main Feature Cards -->

    <section aria-labelledby="features-title">

        <h2 id="features-title" class="section-title">
            Explore the Workshop
        </h2>

        <div class="feature-grid">

            <?php foreach ($features as $feature): ?>

                <article class="feature-card">

                    <div class="feature-icon"
                         aria-hidden="true">

                        <?= escape($feature['icon']) ?>

                    </div>

                    <h3>
                        <?= escape($feature['title']) ?>
                    </h3>

                    <p>
                        <?= escape($feature['description']) ?>
                    </p>

                    <?php if (is_file(
                        __DIR__ . '/' . $feature['file']
                    )): ?>

                        <a class="button"
                           href="<?= escape($feature['file']) ?>">

                            <?= escape($feature['button']) ?>

                        </a>

                    <?php else: ?>

                        <span class="coming-soon">
                            Coming Soon
                        </span>

                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </div>

    </section>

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

<!-- Website Footer -->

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