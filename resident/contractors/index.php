<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../../config/supabase.php';

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Resident',
    ENT_QUOTES,
    'UTF-8'
);

function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$contractors = [];
$contractorCategories = [];
$errorMessage = '';

try {

    // Retrieve active contractors using the original database columns.
    $response = supabaseRequest(
        'GET',
        'contractor',
        [
            'select' => 'contractorId,contractorName,contactNumber,email,serviceType,address,contractorStatus',
            'contractorStatus' => 'eq.Active',
            'order' => 'contractorName.asc'
        ]
    );

    if (isset($response['error'])) {
        $errorMessage = 'Unable to load contractors at the moment.';
    } elseif (is_array($response)) {
        $contractors = $response;
    }

    // Retrieve contractor service categories.
    if (empty($errorMessage) && !empty($contractors)) {

        $categoryResponse = supabaseRequest(
            'GET',
            'contractor_category',
            [
                'select' => 'contractorId,complaint_category(categoryName)'
            ]
        );

        if (is_array($categoryResponse) && !isset($categoryResponse['error'])) {

            foreach ($categoryResponse as $categoryLink) {

                $contractorId = $categoryLink['contractorId'] ?? null;

                $categoryName = $categoryLink['complaint_category']['categoryName'] ?? null;

                if ($contractorId !== null && !empty($categoryName)) {
                    $contractorCategories[$contractorId][] = $categoryName;
                }
            }
        }
    }

} catch (Throwable $e) {
    $errorMessage = 'Unable to load contractors at the moment.';
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Contractors | aparcoCare+</title>

    <link rel="stylesheet" href="../../assets/css/style.css?v=6">
</head>

<body>

<header class="topbar">

    <div class="nav-container">

        <a href="../dashboard.php" class="brand">
            aparcoCare+
        </a>

        <button
            class="menu-toggle"
            id="menuToggle"
            aria-label="Toggle navigation"
        >
            ☰
        </button>

        <nav class="nav-menu" id="navMenu">

            <a href="../dashboard.php" class="nav-link">Home</a>

            <a href="../profile.php" class="nav-link">Profile</a>

            <a href="../../chat/index.php" class="nav-link">Chat</a>

            <a href="../../auth/logout.php" class="nav-link">
                Logout, <?= $username ?>
            </a>

        </nav>

    </div>

</header>

<main class="contractors-page">

    <div class="contractors-heading">

        <h1>Our Contractors</h1>

        <p>
            View the contractors responsible for maintaining your residential community.
        </p>

    </div>

    <?php if (!empty($errorMessage)): ?>

        <div class="contractors-message error">
            <?= escapeHtml($errorMessage) ?>
        </div>

    <?php elseif (empty($contractors)): ?>

        <div class="contractors-message">
            No active contractors are currently available.
        </div>

    <?php else: ?>

        <div class="contractors-grid">

            <?php foreach ($contractors as $contractor): ?>

                <?php
                $contractorId = $contractor['contractorId'] ?? '';

                $categories = $contractorCategories[$contractorId] ?? [];

                $status = $contractor['contractorStatus'] ?? 'Not provided';

                $statusClass = strtolower(
                    preg_replace('/[^a-zA-Z0-9]+/', '-', $status)
                );

                $email = trim((string) ($contractor['email'] ?? ''));

                $contactNumber = trim(
                    (string) ($contractor['contactNumber'] ?? '')
                );
                ?>

                <div class="contractor-card">

                    <div class="contractor-card-header">

                        <div>

                            <h2>
                                <?= escapeHtml($contractor['contractorName'] ?? 'Unnamed Contractor') ?>
                            </h2>

                            <p class="contractor-speciality">
                                <?= escapeHtml($contractor['serviceType'] ?? 'Not provided') ?>
                            </p>

                        </div>

                        <span class="contractor-status <?= escapeHtml($statusClass) ?>">
                            <?= escapeHtml($status) ?>
                        </span>

                    </div>

                    <div class="contractor-detail">

                        <span class="contractor-detail-label">
                            Contact Number
                        </span>

                        <?php if (!empty($contactNumber)): ?>

                            <a href="tel:<?= escapeHtml($contactNumber) ?>">
                                <?= escapeHtml($contactNumber) ?>
                            </a>

                        <?php else: ?>

                            <span>Not provided</span>

                        <?php endif; ?>

                    </div>

                    <div class="contractor-detail">

                        <span class="contractor-detail-label">
                            Email
                        </span>

                        <?php if (
                            !empty($email) &&
                            filter_var($email, FILTER_VALIDATE_EMAIL)
                        ): ?>

                            <a href="mailto:<?= escapeHtml($email) ?>">
                                <?= escapeHtml($email) ?>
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
                            Service Categories
                        </span>

                        <div class="contractor-category-list">

                            <?php if (!empty($categories)): ?>

                                <?php foreach ($categories as $category): ?>

                                    <span class="contractor-category">
                                        <?= escapeHtml($category) ?>
                                    </span>

                                <?php endforeach; ?>

                            <?php else: ?>

                                <span>Not provided</span>

                            <?php endif; ?>

                        </div>

                    </div>

                </div>

            <?php endforeach; ?>

        </div>

    <?php endif; ?>

</main>

<footer class="footer">

    <p>
        &copy; <?= date('Y') ?> aparcoCare+. All rights reserved.
    </p>

</footer>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (menuToggle && navMenu) {

        menuToggle.addEventListener('click', function () {
            navMenu.classList.toggle('is-open');
        });

    }

});
</script>
</body>
</html>