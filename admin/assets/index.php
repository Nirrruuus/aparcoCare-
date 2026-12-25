
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// Retrieve assets, newest records first
$result = supabaseRequest(
    'GET',
    'asset',
    null,
    '?select=assetId,assetName,assetCategory,assetLocation,purchaseDate,installationDate,warrantyExpiry,lastServiceDate,nextServiceDate,serviceHistory,assetStatus,createdAt,updatedAt&order=assetId.desc'
);

$assets = [];
$errorMessage = '';

if (
    !empty($result['success']) &&
    isset($result['data']) &&
    is_array($result['data'])
) {
    $assets = $result['data'];
} else {
    $errorMessage = 'Unable to load asset records. Please try again.';
}

// Display messages from other asset pages
$successMessage = $_SESSION['asset_message'] ?? '';
$errorNotice = $_SESSION['asset_error'] ?? '';

unset($_SESSION['asset_message'], $_SESSION['asset_error']);

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

function escapeAsset($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function formatAssetDate($date)
{
    if (empty($date)) {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp !== false
        ? date('d M Y', $timestamp)
        : '—';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Asset Inventory | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=4"
    >

    <style>
        /* Asset Records heading and Add New Asset button */
        .asset-page .section-heading {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 15px;
        }

        .asset-page .section-heading .btn-primary {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 11px 20px;
            background: #82977C;
            color: #ffffff;
            border: none;
            border-radius: 8px;
            font-weight: 600;
            text-decoration: none;
            white-space: nowrap;
            transition: background 0.2s ease;
        }

        .asset-page .section-heading .btn-primary:hover {
            background: #354B38;
        }

        @media (max-width: 600px) {
            .asset-page .section-heading {
                align-items: flex-start;
                flex-direction: column;
            }
        }
    </style>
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

<main class="page-container asset-page">

    <!-- Page Heading -->
    <section class="page-header">
        <div>
            <h1>Equipment &amp; Infrastructure Inventory</h1>
            <p>
                Manage community assets, locations, warranty information,
                and maintenance service dates.
            </p>
        </div>
    </section>

    <!-- Asset Records -->
    <section class="content-panel">

        <div class="section-heading">

            <div>
                <h2>Asset Records</h2>
                <p>
                    <?= number_format(count($assets)) ?> asset record(s) found
                </p>
            </div>

            <a href="create.php" class="btn-primary">
                + Add New Asset
            </a>

        </div>

        <?php if ($successMessage !== ''): ?>
            <p class="success-message">
                <?= escapeAsset($successMessage) ?>
            </p>
        <?php endif; ?>

        <?php if ($errorNotice !== ''): ?>
            <p class="error-message">
                <?= escapeAsset($errorNotice) ?>
            </p>
        <?php endif; ?>

        <?php if ($errorMessage !== ''): ?>

            <p class="error-message">
                <?= escapeAsset($errorMessage) ?>
            </p>

        <?php elseif (empty($assets)): ?>

            <p>
                No asset records have been added yet.
                Click "Add New Asset" to create the first record.
            </p>

        <?php else: ?>

            <div class="table-responsive">
                <table class="data-table">

                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Asset Name</th>
                            <th>Category</th>
                            <th>Location</th>
                            <th>Installation Date</th>
                            <th>Warranty Expiry</th>
                            <th>Next Service</th>
                            <th>Status</th>
                            <th>Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                        <?php foreach ($assets as $asset): ?>

                            <tr>
                                <td>
                                    <?= (int) ($asset['assetId'] ?? 0) ?>
                                </td>

                                <td>
                                    <?= escapeAsset($asset['assetName'] ?? '') ?>
                                </td>

                                <td>
                                    <?= escapeAsset($asset['assetCategory'] ?? '') ?>
                                </td>

                                <td>
                                    <?= escapeAsset($asset['assetLocation'] ?? '') ?>
                                </td>

                                <td>
                                    <?= formatAssetDate(
                                        $asset['installationDate'] ?? null
                                    ) ?>
                                </td>

                                <td>
                                    <?= formatAssetDate(
                                        $asset['warrantyExpiry'] ?? null
                                    ) ?>
                                </td>

                                <td>
                                    <?= formatAssetDate(
                                        $asset['nextServiceDate'] ?? null
                                    ) ?>
                                </td>

                                <td>
                                    <?= escapeAsset($asset['assetStatus'] ?? '') ?>
                                </td>

                                <td>
                                    <div class="users-actions">

                                        <a
                                            href="edit.php?id=<?= (int) $asset['assetId'] ?>"
                                            class="btn-secondary"
                                        >
                                            Edit
                                        </a>

                                        <a
                                            href="delete.php?id=<?= (int) $asset['assetId'] ?>"
                                            class="btn-delete"
                                        >
                                            Delete
                                        </a>

                                    </div>
                                </td>
                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                </table>
            </div>

        <?php endif; ?>

        <!-- Back Button -->
        <div class="maintenance-back-container">
            <a href="../dashboard.php" class="btn-back">
                &larr; Back
            </a>
        </div>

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