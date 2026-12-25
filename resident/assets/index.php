
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$username = $_SESSION['username'] ?? 'Resident';

$result = supabaseRequest(
    'GET',
    'asset',
    null,
    '?select=assetId,assetName,assetCategory,assetLocation,purchaseDate,installationDate,warrantyExpiry,lastServiceDate,nextServiceDate,serviceHistory,assetStatus&order=assetName.asc'
);

$assets = [];

if (
    isset($result['success']) &&
    $result['success'] === true &&
    isset($result['data']) &&
    is_array($result['data'])
) {
    $assets = $result['data'];
}

function assetEscape($value)
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function assetFormatDate($value)
{
    if (empty($value)) {
        return 'Not recorded';
    }

    $timestamp = strtotime($value);

    return $timestamp ? date('d M Y', $timestamp) : 'Not recorded';
}

function assetStatusClass($status)
{
    switch ($status) {
        case 'Active':
            return 'status-active';

        case 'Under Maintenance':
            return 'status-maintenance';

        case 'Retired':
            return 'status-retired';

        default:
            return '';
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Equipment & Infrastructure | aparcoCare+</title>

    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=7">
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
                Logout, <?= assetEscape(ucfirst($username)) ?>
            </a>

        </nav>

    </div>
</header>


<!-- Main Content -->
<main class="page-container profile-page-container">
    
   
    <section class="profile-card asset-records-panel">

    <div class="profile-heading">
        <h1>Equipment & Infrastructure</h1>
    </div>
        <div class="section-heading">
            <div>
                <h2>Asset Records</h2>

                <p>
                    <?= count($assets) ?> asset record(s) available
                </p>
            </div>
        </div>


        <?php if (empty($assets)): ?>

            <div class="empty-state">
                <h3>No asset records available</h3>

                <p>
                    Equipment and infrastructure records will appear here
                    when management adds them.
                </p>
            </div>

        <?php else: ?>

            <div class="asset-card-grid">

                <?php foreach ($assets as $asset): ?>

                    <article class="asset-card">

                        <div class="asset-card-header">

                            <div>
                                <h3>
                                    <?= assetEscape($asset['assetName'] ?? '') ?>
                                </h3>

                                <p class="asset-category">
                                    <?= assetEscape($asset['assetCategory'] ?? 'Uncategorised') ?>
                                </p>
                            </div>

                            <span class="asset-status <?= assetStatusClass($asset['assetStatus'] ?? '') ?>">
                                <?= assetEscape($asset['assetStatus'] ?? 'Unknown') ?>
                            </span>

                        </div>


                        <div class="asset-details">

                            <div>
                                <span class="asset-detail-label">Location</span>
                                <p>
                                    <?= assetEscape($asset['assetLocation'] ?? 'Not recorded') ?>
                                </p>
                            </div>

                            <div>
                                <span class="asset-detail-label">Installation Date</span>
                                <p>
                                    <?= assetFormatDate($asset['installationDate'] ?? null) ?>
                                </p>
                            </div>

                            <div>
                                <span class="asset-detail-label">Warranty Expiry</span>
                                <p>
                                    <?= assetFormatDate($asset['warrantyExpiry'] ?? null) ?>
                                </p>
                            </div>

                            <div>
                                <span class="asset-detail-label">Last Service</span>
                                <p>
                                    <?= assetFormatDate($asset['lastServiceDate'] ?? null) ?>
                                </p>
                            </div>

                            <div>
                                <span class="asset-detail-label">Next Scheduled Service</span>
                                <p>
                                    <?= assetFormatDate($asset['nextServiceDate'] ?? null) ?>
                                </p>
                            </div>

                            <div>
                                <span class="asset-detail-label">Purchase Date</span>
                                <p>
                                    <?= assetFormatDate($asset['purchaseDate'] ?? null) ?>
                                </p>
                            </div>

                        </div>


                        <div class="asset-history">

                            <h4>Service History</h4>

                            <?php if (!empty(trim((string) ($asset['serviceHistory'] ?? '')))): ?>

                                <p>
                                    <?= nl2br(assetEscape($asset['serviceHistory'])) ?>
                                </p>

                            <?php else: ?>

                                <p class="muted-text">
                                    No service history has been recorded.
                                </p>

                            <?php endif; ?>

                        </div>

                    </article>

                <?php endforeach; ?>

            </div>

        <?php endif; ?>

    </section>
    
</main>


<!-- Footer -->
<footer class="site-footer">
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

    navMenu.querySelectorAll('a').forEach(function (link) {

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