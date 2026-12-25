<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Get logged-in resident's username
$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Resident',
    ENT_QUOTES,
    'UTF-8'
);

// Retrieve announcements, newest first
$result = supabaseRequest(
    'GET',
    'news_post',
    null,
    '?select=postId,title,content,createdAt,updatedAt&order=createdAt.desc'
);

$posts = [];
$errorMessage = '';

if (
    !empty($result['success']) &&
    isset($result['data']) &&
    is_array($result['data'])
) {
    $posts = $result['data'];
} else {
    $errorMessage = 'Unable to load announcements. Please try again later.';
}

// Format timestamps in Malaysia Time (MYT)
function formatNewsDate($date)
{
    if (empty($date)) {
        return 'Not available';
    }

    try {
        $dateTime = new DateTime($date);
        $dateTime->setTimezone(
            new DateTimeZone('Asia/Kuala_Lumpur')
        );

        return $dateTime->format('d M Y, h:i A');
    } catch (Exception $e) {
        return 'Not available';
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>News Board | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=6"
    >
</head>

<body>

<header class="topbar">
    <div class="nav-container">

        <a href="../dashboard.php" class="brand">
            aparco<span>Care+</span>
        </a>

        <button
            class="menu-toggle"
            id="menuToggle"
            type="button"
            aria-label="Toggle navigation"
            aria-expanded="false"
        >
            ☰
        </button>

        <nav class="nav-menu" id="navMenu">
            <a href="../dashboard.php" class="nav-link">Home</a>
            <a href="../profile.php" class="nav-link">Profile</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>
        </nav>

    </div>
</header>

<main class="page-container">

    <section class="page-header">
        <h1>News Board</h1>
        <p>
            Stay updated with announcements, community events,
            maintenance notices, and important updates.
        </p>
    </section>

    <?php if ($errorMessage !== ''): ?>

        <section class="content-panel">
            <p><?= htmlspecialchars($errorMessage, ENT_QUOTES, 'UTF-8') ?></p>
        </section>

    <?php elseif (empty($posts)): ?>

        <section class="content-panel">
            <h2>No announcements yet</h2>
            <p>
                There are currently no announcements.
                Please check again later.
            </p>
        </section>

    <?php else: ?>

        <section class="news-list">

            <?php foreach ($posts as $post): ?>

                <article class="content-panel">

                    <h2>
                        <?= htmlspecialchars(
                            $post['title'] ?? '',
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </h2>

                    <p class="news-date">
                        Posted:
                        <?= htmlspecialchars(
                            formatNewsDate($post['createdAt'] ?? ''),
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </p>

                    <div class="news-content">
                        <?= nl2br(
                            htmlspecialchars(
                                $post['content'] ?? '',
                                ENT_QUOTES,
                                'UTF-8'
                            )
                        ) ?>
                    </div>

                    <?php
                    $createdAt = $post['createdAt'] ?? '';
                    $updatedAt = $post['updatedAt'] ?? '';

                    if (
                        $createdAt !== '' &&
                        $updatedAt !== '' &&
                        strtotime($updatedAt) > strtotime($createdAt)
                    ):
                    ?>
                        <p class="news-date">
                            Last updated:
                            <?= htmlspecialchars(
                                formatNewsDate($updatedAt),
                                ENT_QUOTES,
                                'UTF-8'
                            ) ?>
                        </p>
                    <?php endif; ?>

                </article>

            <?php endforeach; ?>

        </section>

    <?php endif; ?>

</main>

<script>
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {
    menuToggle.addEventListener('click', function () {
        navMenu.classList.toggle('active');

        const isExpanded = navMenu.classList.contains('active');
        menuToggle.setAttribute('aria-expanded', isExpanded);
    });

    navMenu.querySelectorAll('.nav-link').forEach(function (link) {
        link.addEventListener('click', function () {
            navMenu.classList.remove('active');
            menuToggle.setAttribute('aria-expanded', 'false');
        });
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 760) {
            navMenu.classList.remove('active');
            menuToggle.setAttribute('aria-expanded', 'false');
        }
    });
}
</script>
</body>
</html>