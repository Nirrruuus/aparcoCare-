
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Create CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$error = '';

// Get asset ID.
$assetId = filter_var(
    $_GET['id'] ?? $_POST['assetId'] ?? null,
    FILTER_VALIDATE_INT
);

if (!$assetId || $assetId < 1) {
    $_SESSION['asset_error'] = 'Invalid asset ID.';
    header('Location: index.php');
    exit;
}

function escapeAssetDelete($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Retrieve asset details.
$result = supabaseRequest(
    'GET',
    'asset',
    null,
    '?select=assetId,assetName,assetCategory,assetLocation,assetStatus&assetId=eq.' . $assetId
);

$asset = null;

if (
    !empty($result['success']) &&
    isset($result['data']) &&
    is_array($result['data']) &&
    count($result['data']) > 0
) {
    $asset = $result['data'][0];
}

if (!$asset) {
    $_SESSION['asset_error'] = 'Asset record not found.';
    header('Location: index.php');
    exit;
}

// Process confirmed deletion.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $error = 'Invalid security token. Please refresh the page and try again.';

    } elseif (($_POST['confirmDelete'] ?? '') !== 'yes') {

        $error = 'Please confirm that you want to delete this asset.';

    } else {

        $deleteResult = supabaseRequest(
            'DELETE',
            'asset',
            null,
            '?assetId=eq.' . $assetId
        );

        if (!empty($deleteResult['success'])) {
            $_SESSION['asset_message'] = 'Asset deleted successfully.';
        } else {
            $_SESSION['asset_error'] = 'Failed to delete the asset. Please try again.';
        }

        header('Location: index.php');
        exit;
    }
}

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

$assetName = escapeAssetDelete($asset['assetName'] ?? '');
$assetCategory = escapeAssetDelete($asset['assetCategory'] ?? '');
$assetLocation = escapeAssetDelete($asset['assetLocation'] ?? '');
$assetStatus = escapeAssetDelete($asset['assetStatus'] ?? '');

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Delete Asset | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=3"
    >
</head>

<body>

<!-- Navigation -->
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
            <a href="../../chat/index.php" class="nav-link">Chat</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>
        </nav>

    </div>
</header>

<main class="page-container profile-page-container">
    <!-- Centred Delete Card -->
    <section class="profile-card delete-panel">

     
    <div class="profile-heading">
        <h1>Delete Asset</h1>
    </div>
        <?php if ($error !== ''): ?>
            <div class="delete-error">
                <?= escapeAssetDelete($error) ?>
            </div>
        <?php endif; ?>

        <!-- Warning -->
        <div class="delete-warning">
            <strong>Warning:</strong>
            This action cannot be undone. The asset record will be
            permanently removed from the system. Make sure you have
            selected the correct asset before confirming deletion.
        </div>

        <!-- Asset Details -->
        <h2>Asset Details</h2>

        <div class="asset-details">

            <p>
                <strong>Asset ID:</strong>
                <?= (int) $assetId ?>
            </p>

            <p>
                <strong>Asset Name:</strong>
                <?= $assetName ?>
            </p>

            <p>
                <strong>Category:</strong>
                <?= $assetCategory ?>
            </p>

            <p>
                <strong>Location:</strong>
                <?= $assetLocation ?>
            </p>

            <p>
                <strong>Status:</strong>
                <?= $assetStatus ?>
            </p>

        </div>

        <!-- Confirmation Form -->
        <form method="POST" action="delete.php?id=<?= (int) $assetId ?>">

            <input
                type="hidden"
                name="assetId"
                value="<?= (int) $assetId ?>"
            >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeAssetDelete($csrfToken) ?>"
            >

            <label>
                <input
                    type="checkbox"
                    name="confirmDelete"
                    value="yes"
                    required
                >
                I confirm that I want to delete this asset.
            </label>

            <div class="delete-actions">

                <button type="submit" class="btn-danger">
                    Confirm Delete
                </button>

                <a href="index.php" class="btn-secondary">
                    Cancel
                </a>

            </div>

        </form>

    </section>

</main>

<footer class="site-footer">
    &copy; <?= date('Y') ?> aparcoCare+ Residential Management System
</footer>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (!menuToggle || !navMenu) {
        return;
    }

    function closeMenu() {
        navMenu.classList.remove('is-open');
        menuToggle.setAttribute('aria-expanded', 'false');
    }

    menuToggle.addEventListener('click', function () {
        const isOpen = navMenu.classList.toggle('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            isOpen ? 'true' : 'false'
        );
    });

    navMenu.querySelectorAll('a').forEach(function (link) {
        link.addEventListener('click', closeMenu);
    });

    window.addEventListener('resize', function () {
        if (window.innerWidth > 760) {
            closeMenu();
        }
    });

});
</script>
</body>
</html>