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

// Get active contractors
$contractorResult = supabaseRequest(
    'GET',
    'contractor',
    null,
    '?select=contractorId,contractorName,contactNumber,email,serviceType,address,contractorStatus'
    . '&contractorStatus=eq.Active'
    . '&order=contractorName.asc'
);

$contractors = [];
$categoriesByContractor = [];
$errorMessage = '';

if (
    !isset($contractorResult['success']) ||
    !$contractorResult['success']
) {
    $errorMessage = 'Unable to load trusted contractors. Please try again later.';
} else {
    $contractors = is_array($contractorResult['data'] ?? null)
        ? $contractorResult['data']
        : [];

    // Get contractor-category relationships
    $linkResult = supabaseRequest(
        'GET',
        'contractor_category',
        null,
        '?select=contractorId,categoryId'
    );

    // Get complaint categories
    $categoryResult = supabaseRequest(
        'GET',
        'complaint_category',
        null,
        '?select=categoryId,categoryName&order=categoryName.asc'
    );

    if (
        isset($linkResult['success'], $categoryResult['success']) &&
        $linkResult['success'] &&
        $categoryResult['success']
    ) {
        $categoryNames = [];

        foreach (($categoryResult['data'] ?? []) as $category) {
            $categoryNames[(string) $category['categoryId']] =
                $category['categoryName'];
        }

        foreach (($linkResult['data'] ?? []) as $link) {
            $contractorId = (string) $link['contractorId'];
            $categoryId = (string) $link['categoryId'];

            if (isset($categoryNames[$categoryId])) {
                $categoriesByContractor[$contractorId][] =
                    $categoryNames[$categoryId];
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Trusted Contractors | aparcoCare+</title>

    <link rel="stylesheet"
          href="/aparcoCare+/assets/css/style.css?v=2">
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

            <a href="../../chat/index.php" class="nav-link">Chat</a>

            <a href="../../auth/logout.php" class="nav-link">Log Out, <?= $username ?></a>
        </nav>

    </div>
</header>

<main class="contractors-page">
    <div class="contractors-heading" style="text-align: center;">
        <h1>Trusted Contractors</h1>
        <p>
            View available contractors and their services
            for your residential maintenance needs.
        </p>
    </div>

    <?php if ($errorMessage !== ''): ?>

        <div class="contractors-message error">
            <?= escapeHtml($errorMessage) ?>
        </div>

    <?php elseif (empty($contractors)): ?>

        <div class="contractors-message">
            No active contractors are available at the moment.
        </div>

    <?php else: ?>

        <div class="contractors-grid">

            <?php foreach ($contractors as $contractor): ?>

                <?php
                $contractorId = (string) $contractor['contractorId'];

                $categories = $categoriesByContractor[$contractorId] ?? [];
                ?>

                <article class="contractor-card">

                    <div class="contractor-card-header">
                        <div>
                            <h2>
                                <?= escapeHtml($contractor['contractorName']) ?>
                            </h2>

                            <p class="contractor-speciality">
                                <?= escapeHtml($contractor['serviceType']) ?>
                            </p>
                        </div>

                        <span class="contractor-status">
                            Active
                        </span>
                    </div>

                    <div class="contractor-detail">
                        <span class="contractor-detail-label">
                            Contact Number
                        </span>

                        <?php if (!empty($contractor['contactNumber'])): ?>
                            <a href="tel:<?= escapeHtml($contractor['contactNumber']) ?>">
                                <?= escapeHtml($contractor['contactNumber']) ?>
                            </a>
                        <?php else: ?>
                            <span>Not provided</span>
                        <?php endif; ?>
                    </div>

                    <div class="contractor-detail">
                        <span class="contractor-detail-label">
                            Email
                        </span>

                        <?php if (!empty($contractor['email'])): ?>
                            <a href="mailto:<?= escapeHtml($contractor['email']) ?>">
                                <?= escapeHtml($contractor['email']) ?>
                            </a>
                        <?php else: ?>
                            <span>Not provided</span>
                        <?php endif; ?>
                    </div>

                    <?php if (!empty($contractor['address'])): ?>
                        <div class="contractor-detail">
                            <span class="contractor-detail-label">
                                Address
                            </span>

                            <span>
                                <?= escapeHtml($contractor['address']) ?>
                            </span>
                        </div>
                    <?php endif; ?>

                    <div class="contractor-categories">
                        <span class="contractor-detail-label">
                            Handles These Complaint Categories
                        </span>

                        <div class="contractor-category-list">

                            <?php if (!empty($categories)): ?>

                                <?php foreach ($categories as $categoryName): ?>
                                    <span class="contractor-category">
                                        <?= escapeHtml($categoryName) ?>
                                    </span>
                                <?php endforeach; ?>

                            <?php else: ?>

                                <span class="contractor-category">
                                    Not specified
                                </span>

                            <?php endif; ?>

                        </div>
                    </div>

                </article>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>

<footer class="footer">
    <p>&copy; <?= date('Y') ?> aparcoCare+. All rights reserved.</p>
</footer>

<script>
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

menuToggle.addEventListener('click', function () {
    const isOpen = navMenu.classList.toggle('is-open');

    menuToggle.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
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
</script>
</body>
</html>