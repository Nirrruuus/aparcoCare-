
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

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

$error = '';
$post = null;

/*
|--------------------------------------------------------------------------
| Get post ID
|--------------------------------------------------------------------------
*/

$postId = filter_var(
    $_GET['id'] ?? $_POST['postId'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$postId || $postId < 1) {
    $_SESSION['news_error'] = 'Invalid announcement ID.';
    header('Location: index.php');
    exit;
}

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
| Fetch existing announcement
|--------------------------------------------------------------------------
*/

$result = supabaseRequest(
    'GET',
    'news_post',
    null,
    '?select=postId,title,content,createdBy,createdAt,updatedAt&postId=eq.' . $postId
);

if (
    !empty($result['success']) &&
    isset($result['data']) &&
    is_array($result['data']) &&
    !empty($result['data'])
) {
    $post = $result['data'][0];
} else {
    $_SESSION['news_error'] = 'Announcement not found.';
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Set form values
|--------------------------------------------------------------------------
*/

$title = $post['title'] ?? '';
$content = $post['content'] ?? '';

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
        $updateData = [
            'title' => $title,
            'content' => $content,
            'updatedAt' => gmdate('Y-m-d\TH:i:s\Z')
        ];

        $updateResult = supabaseRequest(
            'PATCH',
            'news_post',
            $updateData,
            '?postId=eq.' . $postId
        );

        if (
            !empty($updateResult['success']) &&
            isset($updateResult['status']) &&
            $updateResult['status'] >= 200 &&
            $updateResult['status'] < 300
        ) {
            $_SESSION['news_message'] =
                'Announcement updated successfully!';

            header('Location: index.php');
            exit;
        }

        $error = 'Unable to update the announcement. Please try again.';
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Announcement | aparcoCare+</title>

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
                Log Out, <?= $username ?>
            </a>
        </nav>

    </div>
</header>

<main class="page-container profile-page-container">

    <section class="profile-card">
            <div class="profile-heading">
                 <h1>Edit Announcement</h1>
             </div>
        <?php if ($error !== ''): ?>
            <div class="profile-error">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="edit.php?id=<?= (int) $postId ?>">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="postId"
                value="<?= (int) $postId ?>"
            >

            <div class="profile-form-group">
                <label for="title">Announcement Title</label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    maxlength="200"
                    value="<?= escapeHtml($title) ?>"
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
                    required
                ><?= escapeHtml($content) ?></textarea>
            </div>

            <div class="profile-form-actions">

                <button
                    type="submit"
                    class="profile-update-button"
                >
                    Save Changes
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