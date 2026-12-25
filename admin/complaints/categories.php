
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

$navUsername = escapeHtml(
    $_SESSION['username'] ?? 'Admin'
);

$successMessage = $_SESSION['complaint_category_success'] ?? '';
$errorMessage = $_SESSION['complaint_category_error'] ?? '';

unset(
    $_SESSION['complaint_category_success'],
    $_SESSION['complaint_category_error']
);

// Fetch complaint categories.
$result = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName,priorityDefault,targetResolution&order=categoryId.asc'
);

$categories = [];

if (
    !empty($result['success']) &&
    is_array($result['data'] ?? null)
) {
    $categories = $result['data'];
}

function priorityClass($priority): string
{
    return match (strtolower((string) $priority)) {
        'high' => 'priority-high',
        'medium' => 'priority-medium',
        'low' => 'priority-low',
        default => ''
    };
}

// Calculate category statistics.
$highCount = 0;
$mediumCount = 0;
$lowCount = 0;

foreach ($categories as $category) {

    $priority = strtolower(
        (string) ($category['priorityDefault'] ?? '')
    );

    if ($priority === 'high') {
        $highCount++;
    } elseif ($priority === 'medium') {
        $mediumCount++;
    } elseif ($priority === 'low') {
        $lowCount++;
    }
}

$totalCategories = count($categories);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Complaint Categories | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=6"
    >

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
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

            <a href="../dashboard.php" class="nav-link active">
                Home
            </a>

            <a href="../profile.php" class="nav-link">
                Profile
            </a>

            <a href="../../chat/index.php" class="nav-link">
                Chat
            </a>

            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $navUsername ?>
            </a>

        </nav>

    </div>

</header>

<main class="categories-page">

    <!-- Page Heading -->
    <section class="categories-heading">

        <div>
            <h1>Complaint Categories &amp; Priorities</h1>

            <p>
                Configure default priorities and target resolution times
                for residential maintenance issues.
            </p>
        </div>

        <div class="categories-heading-actions">

            <a href="index.php" class="btn btn-secondary">
                View Complaints
            </a>

            <a href="create_category.php" class="btn btn-primary">
                + Add Category
            </a>

        </div>

    </section>

    <!-- Success Message -->
    <?php if ($successMessage !== ''): ?>

        <div
            class="categories-alert categories-alert-success"
            role="status"
        >
            <?= escapeHtml($successMessage) ?>
        </div>

    <?php endif; ?>

    <!-- Error Message -->
    <?php if ($errorMessage !== ''): ?>

        <div
            class="categories-alert categories-alert-error"
            role="alert"
        >
            <?= escapeHtml($errorMessage) ?>
        </div>

    <?php endif; ?>

    <?php if (empty($result['success'])): ?>

        <section class="categories-panel">

            <div class="categories-empty">

                <strong>Unable to load complaint categories</strong>

                <p>
                    Please check your Supabase connection and refresh the page.
                </p>

                <p class="categories-status-message">
                    HTTP status:
                    <?= escapeHtml($result['status'] ?? 'Unknown') ?>
                </p>

            </div>

        </section>

    <?php else: ?>

        <!-- Category Statistics Chart -->
        <section class="categories-statistics-section">
            <div class="categories-chart-container">

                <div class="categories-chart-wrapper">
                    <canvas id="categoryStatisticsChart"></canvas>
                </div>

            </div>

        </section>

        <!-- Configured Categories -->
        <section class="categories-panel">

            <h2>Configured Categories</h2>

            <p class="categories-description">
                These settings will be used when evaluating newly submitted complaints.
            </p>

            <?php if (count($categories) > 0): ?>

                <div class="categories-table-wrap">

                    <table class="categories-table">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>Category Name</th>
                                <th>Default Priority</th>
                                <th>Target Resolution</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                            <?php foreach ($categories as $category): ?>

                                <tr>

                                    <td>
                                        <?= escapeHtml($category['categoryId'] ?? '') ?>
                                    </td>

                                    <td>
                                        <strong>
                                            <?= escapeHtml($category['categoryName'] ?? '') ?>
                                        </strong>
                                    </td>

                                    <td>

                                        <span class="priority-label <?= escapeHtml(
                                            priorityClass($category['priorityDefault'] ?? '')
                                        ) ?>">
                                            <?= escapeHtml($category['priorityDefault'] ?? '—') ?>
                                        </span>

                                    </td>

                                    <td>
                                        <?= escapeHtml($category['targetResolution'] ?? '—') ?>
                                        hours
                                    </td>

                                    <td>

                                        <a
                                            href="edit_category.php?id=<?= urlencode((string) $category['categoryId']) ?>"
                                            class="btn btn-secondary"
                                        >
                                            Edit
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php else: ?>

                <div class="categories-empty">

                    <strong>No complaint categories yet</strong>

                    <p>
                        Add a category to start configuring your complaint rules.
                    </p>

                </div>

            <?php endif; ?>

            <!-- Priority Explanation -->
            <div class="categories-note">

                <strong>How priority settings work</strong>

                <p>
                    Admin-configured priorities provide the default rules.
                    Residents can request an urgency level when submitting a complaint.
                    The system will compare the request against the configured rules
                    and flag mismatches for admin review. The admin can then review
                    and assign the appropriate priority.
                </p>

            </div>

        </section>

    <?php endif; ?>

</main>

<footer class="site-footer">

    <p>
        &copy; <?= date('Y') ?> aparcoCare+ |
        Residential Community Management
    </p>

</footer>

<!-- Category Statistics Chart -->
<script>

document.addEventListener('DOMContentLoaded', function () {

    const chartCanvas = document.getElementById(
        'categoryStatisticsChart'
    );

    if (chartCanvas) {

        new Chart(chartCanvas, {

            type: 'bar',

            data: {

                labels: [
                    'Total Categories',
                    'High Priority',
                    'Medium Priority',
                    'Low Priority'
                ],

                datasets: [{

                    label: 'Number of Categories',

                    data: [
                        <?= $totalCategories ?>,
                        <?= $highCount ?>,
                        <?= $mediumCount ?>,
                        <?= $lowCount ?>
                    ],

                    backgroundColor: [
                        '#A0A69F',
                        '#D9534F',
                        '#E9B949',
                        '#55A878'
                    ],

                    borderRadius: 7,
                    borderSkipped: false,
                    barThickness: 55

                }]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                plugins: {

                    legend: {
                        display: false
                    },

                    tooltip: {
                        enabled: true
                    }

                },

                scales: {

                    y: {

                        beginAtZero: true,

                        ticks: {
                            precision: 0,
                            stepSize: 1
                        },

                        title: {
                            display: true,
                            text: 'Number of Categories'
                        }

                    },

                    x: {

                        grid: {
                            display: false
                        }

                    }

                }

            }

        });

    }

    // Navigation menu.
    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (!menuToggle || !navMenu) {
        return;
    }

    function closeMenu() {

        navMenu.classList.remove('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            'false'
        );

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