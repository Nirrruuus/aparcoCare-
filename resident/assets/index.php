
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../../config/supabase.php';

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Resident',
    ENT_QUOTES,
    'UTF-8'
);

function escapeHtml($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function formatAssetDate($value)
{
    if (empty($value)) {
        return 'Not recorded';
    }

    $timestamp = strtotime($value);

    return $timestamp ? date('d M Y', $timestamp) : 'Not recorded';
}

// Get asset records
$assetResult = supabaseRequest(
    'GET',
    'asset',
    null,
    '?select=assetId,assetName,assetCategory,assetLocation,purchaseDate,installationDate,warrantyExpiry,lastServiceDate,nextServiceDate,serviceHistory,assetStatus'
    . '&order=assetName.asc'
);

$assets = [];
$errorMessage = '';

if (
    !isset($assetResult['success']) ||
    !$assetResult['success']
) {
    $errorMessage = 'Unable to load asset records. Please try again later.';
} else {
    $assets = is_array($assetResult['data'] ?? null)
        ? $assetResult['data']
        : [];
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Equipment & Infrastructure | aparcoCare+</title>

    <link rel="stylesheet"
          href="/assets/css/style.css?v=2">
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
                Logout, <?= $username ?>
            </a>

        </nav>

    </div>
</header>


<!-- Main Content -->
<main class="contractors-page">

    <div class="contractors-heading" style="text-align: center;">

        <h1>Equipment & Infrastructure</h1>

        <p>
            View available equipment and infrastructure records
            within your residential community.
        </p>

    </div>


    <?php if ($errorMessage !== ''): ?>

        <div class="contractors-message error">
            <?= escapeHtml($errorMessage) ?>
        </div>


    <?php elseif (empty($assets)): ?>

        <div class="contractors-message">
            No asset records are available at the moment.
        </div>


    <?php else: ?>

        <div class="contractors-grid">

            <?php foreach ($assets as $asset): ?>

                <article class="contractor-card">

                    <!-- Asset Header -->
                    <div class="contractor-card-header">

                        <div>

                            <h2>
                                <?= escapeHtml($asset['assetName'] ?? 'Unnamed Asset') ?>
                            </h2>

                            <p class="contractor-speciality">
                                <?= escapeHtml($asset['assetCategory'] ?? 'Uncategorised') ?>
                            </p>

                        </div>

                        <span class="contractor-status <?= strtolower(str_replace(' ', '-', $asset['assetStatus'] ?? 'unknown')) ?>">
                            <?= escapeHtml($asset['assetStatus'] ?? 'Unknown') ?>
                        </span>

                    </div>


                    <!-- Asset Location -->
                    <div class="contractor-detail">

                        <span class="contractor-detail-label">
                            Location
                        </span>

                        <span>
                            <?= escapeHtml($asset['assetLocation'] ?? 'Not recorded') ?>
                        </span>

                    </div>


                    <!-- Installation Date -->
                    <div class="contractor-detail">

                        <span class="contractor-detail-label">
                            Installation Date
                        </span>

                        <span>
                            <?= formatAssetDate($asset['installationDate'] ?? null) ?>
                        </span>

                    </div>


                    <!-- Purchase Date -->
                    <div class="contractor-detail">

                        <span class="contractor-detail-label">
                            Purchase Date
                        </span>

                        <span>
                            <?= formatAssetDate($asset['purchaseDate'] ?? null) ?>
                        </span>

                    </div>


                    <!-- Warranty Expiry -->
                    <div class="contractor-detail">

                        <span class="contractor-detail-label">
                            Warranty Expiry
                        </span>

                        <span>
                            <?= formatAssetDate($asset['warrantyExpiry'] ?? null) ?>
                        </span>

                    </div>


                    <!-- Last Service -->
                    <div class="contractor-detail">

                        <span class="contractor-detail-label">
                            Last Service
                        </span>

                        <span>
                            <?= formatAssetDate($asset['lastServiceDate'] ?? null) ?>
                        </span>

                    </div>


                    <!-- Next Service -->
                    <div class="contractor-detail">

                        <span class="contractor-detail-label">
                            Next Scheduled Service
                        </span>

                        <span>
                            <?= formatAssetDate($asset['nextServiceDate'] ?? null) ?>
                        </span>

                    </div>


                    <!-- Service History -->
                    <div class="contractor-categories">

                        <span class="contractor-detail-label">
                            Service History
                        </span>

                        <div class="contractor-category-list">

                            <?php if (!empty(trim((string) ($asset['serviceHistory'] ?? '')))): ?>

                                <span class="contractor-category">
                                    <?= nl2br(escapeHtml($asset['serviceHistory'])) ?>
                                </span>

                            <?php else: ?>

                                <span class="contractor-category">
                                    No service history recorded
                                </span>

                            <?php endif; ?>

                        </div>

                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>


<!-- Footer -->
<footer class="footer">

    <p>
        &copy; <?= date('Y') ?> aparcoCare+. All rights reserved.
    </p>

</footer>


<!-- Navigation Script -->
<script>

const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {

    menuToggle.addEventListener('click', function () {

        const isOpen = navMenu.classList.toggle('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            isOpen ? 'true' : 'false'
        );

    });

    navMenu.querySelectorAll('.nav-link').forEach(function (link) {

        link.addEventListener('click', function () {

            navMenu.classList.remove('is-open');

            menuToggle.setAttribute('aria-expanded', 'false');

        });

    });

    window.addEventListener('resize', function () {

        if (window.innerWidth > 760) {

            navMenu.classList.remove('is-open');

            menuToggle.setAttribute('aria-expanded', 'false');

        }

    });

}

</script>
</body>
</html>