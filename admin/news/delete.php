
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Helper function
|--------------------------------------------------------------------------
*/

function escapeHtml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/*
|--------------------------------------------------------------------------
| Generate CSRF token
|--------------------------------------------------------------------------
*/

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

// Get username
$username = escapeHtml($_SESSION['username'] ?? 'Admin');

// Get announcement ID
$postId = filter_var(
    $_GET['id'] ?? $_POST['postId'] ?? null,
    FILTER_VALIDATE_INT
);

// Validate announcement ID
if (!$postId || $postId < 1) {
    $_SESSION['news_error'] = 'Invalid announcement ID.';
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Fetch announcement
|--------------------------------------------------------------------------
*/

$result = supabaseRequest(
    'GET',
    'news_post',
    null,
    '?select=postId,title,content,createdAt&postId=eq.' . $postId
);

$post = null;

if (
    !empty($result['success']) &&
    isset($result['data']) &&
    is_array($result['data']) &&
    count($result['data']) > 0
) {
    $post = $result['data'][0];
}

if (!$post) {
    $_SESSION['news_error'] = 'Announcement not found.';
    header('Location: index.php');
    exit;
}

/*
|--------------------------------------------------------------------------
| Handle deletion
|--------------------------------------------------------------------------
*/

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    $confirmation = $_POST['confirmDelete'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $error = 'Invalid security token. Please refresh the page.';
    } elseif ($confirmation !== 'yes') {
        $error = 'Please confirm that you want to delete this announcement.';
    } else {

        $deleteResult = supabaseRequest(
            'DELETE',
            'news_post',
            null,
            '?postId=eq.' . $postId
        );

        if (!empty($deleteResult['success'])) {
            $_SESSION['news_message'] =
                'Announcement deleted successfully.';

            header('Location: index.php');
            exit;
        } else {
            $error = 'Failed to delete the announcement. Please try again.';
        }
    }
}

/*
|--------------------------------------------------------------------------
| Prepare announcement details
|--------------------------------------------------------------------------
*/

$postTitle = escapeHtml($post['title'] ?? '');
$postContent = escapeHtml($post['content'] ?? '');

$createdAt = 'Not available';

if (!empty($post['createdAt'])) {
    $timestamp = strtotime($post['createdAt']);

    if ($timestamp !== false) {
        $createdAt = date('d M Y, H:i', $timestamp);
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Delete Announcement | aparcoCare+</title>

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
    <section class="profile-card delete-panel">
            <div class="profile-heading">
        <h1>Delete Announcement</h1>
        <p>Review the announcement before confirming deletion.</p>
    </div>
        <?php if ($error !== ''): ?>
            <div class="delete-error">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <div class="delete-warning">
            <strong>Are you sure you want to delete this announcement?</strong>

            <p>
                This action cannot be undone. Once deleted, this announcement
                will be permanently removed from the news board.
            </p>
        </div>

        <div class="asset-details">

            <h3>Announcement Details</h3>

            <p>
                <strong>Announcement ID:</strong>
                <?= (int) $postId ?>
            </p>

            <p>
                <strong>Title:</strong>
                <?= $postTitle ?>
            </p>

            <p>
                <strong>Content:</strong>
            </p>

            <div class="announcement-delete-content">
                <?= nl2br($postContent) ?>
            </div>

            <p>
                <strong>Created At:</strong>
                <?= escapeHtml($createdAt) ?>
            </p>

        </div>

        <form method="POST" action="delete.php?id=<?= (int) $postId ?>">

            <input
                type="hidden"
                name="postId"
                value="<?= (int) $postId ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
            >

            <div class="delete-confirmation">
                <label>
                    <input
                        type="checkbox"
                        name="confirmDelete"
                        value="yes"
                        required
                    >
                    I understand that this action cannot be undone.
                </label>
            </div>

            <div class="delete-actions">

                <button
                    type="submit"
                    class="btn-danger"
                >
                    Confirm Delete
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