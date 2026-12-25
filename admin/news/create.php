
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Helper functions
|--------------------------------------------------------------------------
*/

function escapeHtml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$username = $_SESSION['username'] ?? 'Admin';
$adminId = $_SESSION['user_id'] ?? null;

$title = '';
$content = '';
$error = '';

/*
|--------------------------------------------------------------------------
| CSRF token
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

/*
|--------------------------------------------------------------------------
| Handle form submission
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';

    $title = trim($_POST['title'] ?? '');
    $content = trim($_POST['content'] ?? '');

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $error = 'Invalid request token. Please refresh the page.';
    } elseif ($title === '' || $content === '') {
        $error = 'Please enter both the announcement title and content.';
    } elseif (mb_strlen($title) > 200) {
        $error = 'The announcement title cannot exceed 200 characters.';
    } else {
        $postData = [
            'title' => $title,
            'content' => $content,
            'createdBy' => $adminId
        ];

        $result = supabaseRequest(
            'POST',
            'news_post',
            $postData,
            ''
        );

        if (
            !empty($result['success']) &&
            isset($result['status']) &&
            $result['status'] >= 200 &&
            $result['status'] < 300
        ) {
            $_SESSION['news_message'] =
                'Announcement created successfully!';

            header('Location: index.php');
            exit;
        }

        $error = 'Unable to create the announcement. Please try again.';
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create Announcement | aparcoCare+</title>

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
            <a href="../dashboard.php" class="nav-link active">Home</a>
            <a href="../profile.php" class="nav-link">Profile</a>
            <a href="../../chat/index.php" class="nav-link">Chat</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= escapeHtml($username) ?>
            </a>
        </nav>

    </div>
</header>

<main class="page-container profile-page-container">

    <section class="profile-card">
        <div class="profile-heading">
            <h1>Create Announcement</h1>
            <p>Publish an announcement for residents to read.</p>
        </div>
        <?php if ($error !== ''): ?>
            <div class="profile-error">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="create.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($csrfToken) ?>"
            >

            <div class="profile-form-group">
                <label for="title">Announcement Title</label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    maxlength="200"
                    value="<?= escapeHtml($title) ?>"
                    placeholder="e.g. Scheduled Water Supply Shutdown"
                    required
                >

                <small class="form-hint">
                    Maximum 200 characters.
                </small>
            </div>

            <div class="profile-form-group">
                <label for="content">Announcement Content</label>

                <textarea
                    id="content"
                    name="content"
                    rows="8"
                    placeholder="Write the announcement details here..."
                    required
                ><?= escapeHtml($content) ?></textarea>
            </div>

            <div class="profile-form-actions">

                <button
                    type="submit"
                    class="profile-update-button"
                >
                    Publish Announcement
                </button>

                <a href="index.php" class="btn-back">
                    Cancel
                </a>

            </div>

        </form>

    </section>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (menuToggle && navMenu) {
        menuToggle.addEventListener('click', function () {
            const isActive = navMenu.classList.toggle('active');

            menuToggle.setAttribute(
                'aria-expanded',
                String(isActive)
            );
        });

        navMenu.querySelectorAll('a').forEach(function (link) {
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
});
</script>
</body>
</html>