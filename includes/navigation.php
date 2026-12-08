<?php
// Santa's Workshop - Shared Navigation

$currentPage = basename(
    $_SERVER['SCRIPT_NAME'] ?? 'index.php'
);

$navigationItems = [
    'index.php'       => 'Home',
    'game.php'        => 'Play',
    'leaderboard.php' => 'Leaderboard',
    'rewards.php'     => 'Rewards',
    'story.php'       => 'Story',
    'friends.php'     => 'Friends',
    'analytics.php'   => 'Analytics',
    'profile.php'     => 'Profile',
    'team.html'       => 'Team'
];

foreach ($navigationItems as $file => $label):

    $isCurrent = $currentPage === $file;

    if (
        $currentPage === 'challenge.php'
        && $file === 'friends.php'
    ) {
        $isCurrent = true;
    }
?>
    <a href="<?= htmlspecialchars($file, ENT_QUOTES, 'UTF-8') ?>"
       <?= $isCurrent ? 'aria-current="page"' : '' ?>>
        <?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?>
    </a>
<?php endforeach; ?>