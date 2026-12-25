<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

function escapeHtml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatDate($value): string
{
    if (empty($value)) {
        return '—';
    }

    try {
        return (new DateTimeImmutable($value))
            ->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))
            ->format('d M Y, h:i A');
    } catch (Exception $e) {
        return (string) $value;
    }
}

$username = $_SESSION['username'] ?? 'Admin';

$message = $_SESSION['news_message'] ?? '';
$error = $_SESSION['news_error'] ?? '';

unset($_SESSION['news_message'], $_SESSION['news_error']);

$result = supabaseRequest(
    'GET',
    'news_post',
    null,
    '?select=postId,title,content,createdBy,createdAt,updatedAt&order=createdAt.desc'
);

$posts = [];

if (
    !empty($result['success']) &&
    isset($result['data']) &&
    is_array($result['data'])
) {
    $posts = $result['data'];
} else {
    $error = 'Unable to load announcements. Please try again.';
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
        href="/aparcoCare+/assets/css/style.css?v=7"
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

            <a href="../dashboard.php" class="nav-link">
                Home
            </a>

            <a href="../profile.php" class="nav-link">
                Profile
            </a>

            <a href="../../chat/index.php" class="nav-link">
                Chat
            </a>

            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= escapeHtml($username) ?>
            </a>

        </nav>

    </div>
</header>

<main class="page-container">

    <div class="page-header">
        <div>
            <h1>News Board</h1>
            <p>
                Manage announcements, notices, and news for all residents.
            </p>
        </div>

        <a href="create.php" class="btn-primary">
            + Create Announcement
        </a>
    </div>

    <?php if ($message !== ''): ?>
        <div class="alert alert-success">
            <?= escapeHtml($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="alert alert-error">
            <?= escapeHtml($error) ?>
        </div>
    <?php endif; ?>

    <section class="content-panel">

        <div class="section-heading">
            <h2>All Announcements</h2>
            <p>
                <?= count($posts) ?>
                <?= count($posts) === 1 ? 'announcement' : 'announcements' ?>
            </p>
        </div>

        <div class="table-responsive">

            <table class="data-table">

                <thead>
                    <tr>
                        <th>ID</th>
                        <th>Title</th>
                        <th>Content</th>
                        <th>Created At (MYT)</th>
                        <th>Last Updated (MYT)</th>
                        <th>Actions</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (empty($posts)): ?>

                    <tr>
                        <td colspan="6" class="empty-state">
                            No announcements yet. Create your first announcement!
                        </td>
                    </tr>

                <?php else: ?>

                    <?php foreach ($posts as $post): ?>

                        <tr>

                            <td>
                                <?= (int) ($post['postId'] ?? 0) ?>
                            </td>

                            <td>
                                <strong>
                                    <?= escapeHtml($post['title'] ?? '') ?>
                                </strong>
                            </td>

                            <td>
                                <?= escapeHtml(
                                    mb_strimwidth(
                                        (string) ($post['content'] ?? ''),
                                        0,
                                        100,
                                        '...'
                                    )
                                ) ?>
                            </td>

                            <td>
                                <?= escapeHtml(
                                    formatDate($post['createdAt'] ?? null)
                                ) ?>
                            </td>

                            <td>
                                <?= escapeHtml(
                                    formatDate($post['updatedAt'] ?? null)
                                ) ?>
                            </td>

                            <td>
                                <div class="news-actions">

                                    <a
                                        href="edit.php?id=<?= (int) $post['postId'] ?>"
                                        class="btn-secondary"
                                    >
                                        Edit
                                    </a>

                                    <a
                                        href="delete.php?id=<?= (int) $post['postId'] ?>"
                                        class="btn-secondary"
                                    >
                                        Delete
                                    </a>

                                </div>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>
            </table>
        </div>
    </section>
</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (!menuToggle || !navMenu) {
        return;
    }

    menuToggle.addEventListener('click', function () {

        const isOpen = navMenu.classList.toggle('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            String(isOpen)
        );

    });

    navMenu.querySelectorAll('a').forEach(function (link) {

        link.addEventListener('click', function () {

            navMenu.classList.remove('is-open');

            menuToggle.setAttribute(
                'aria-expanded',
                'false'
            );

        });

    });

    window.addEventListener('resize', function () {

        if (window.innerWidth > 760) {

            navMenu.classList.remove('is-open');

            menuToggle.setAttribute(
                'aria-expanded',
                'false'
            );
        }
    });
});
</script>
</body>
</html>