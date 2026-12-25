
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

function escapeHtml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Fetch contractors.
$result = supabaseRequest(
    'GET',
    'contractor',
    null,
    '?select=contractorId,contractorName,contactNumber,email,serviceType,contractorStatus,createdAt&order=contractorId.desc'
);

$contractors = $result['success'] ? ($result['data'] ?? []) : [];

$error = !$result['success']
    ? 'Unable to load contractors. Please try again.'
    : '';

// Fetch contractor-category relationships.
$linkResult = supabaseRequest(
    'GET',
    'contractor_category',
    null,
    '?select=contractorId,categoryId'
);

$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName'
);

$contractorCategories = [];
$categoryNames = [];

if ($categoryResult['success']) {
    foreach (($categoryResult['data'] ?? []) as $category) {
        $categoryNames[(int) $category['categoryId']] =
            $category['categoryName'];
    }
} else {
    $error = 'Unable to load complaint categories. Please refresh the page.';
}

if ($linkResult['success']) {
    foreach (($linkResult['data'] ?? []) as $link) {
        $contractorId = (int) $link['contractorId'];
        $categoryId = (int) $link['categoryId'];

        if (isset($categoryNames[$categoryId])) {
            $contractorCategories[$contractorId][] =
                $categoryNames[$categoryId];
        }
    }
} else {
    $error = 'Unable to load contractor category assignments. Please refresh the page.';
}

// Contractor statistics.
$totalContractors = count($contractors);
$activeContractors = 0;
$inactiveContractors = 0;

foreach ($contractors as $contractor) {
    if (($contractor['contractorStatus'] ?? '') === 'Active') {
        $activeContractors++;
    } elseif (($contractor['contractorStatus'] ?? '') === 'Inactive') {
        $inactiveContractors++;
    }
}

// Search and status filters.
$search = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');

if ($search !== '') {
    $contractors = array_filter(
        $contractors,
        function ($contractor) use ($search, $contractorCategories) {
            $contractorId = (int) $contractor['contractorId'];

            $categoryText = implode(
                ' ',
                $contractorCategories[$contractorId] ?? []
            );

            return stripos($contractor['contractorName'] ?? '', $search) !== false
                || stripos($contractor['serviceType'] ?? '', $search) !== false
                || stripos($contractor['contactNumber'] ?? '', $search) !== false
                || stripos($contractor['email'] ?? '', $search) !== false
                || stripos($categoryText, $search) !== false;
        }
    );
}

if (in_array($statusFilter, ['Active', 'Inactive'], true)) {
    $contractors = array_filter(
        $contractors,
        function ($contractor) use ($statusFilter) {
            return ($contractor['contractorStatus'] ?? '') === $statusFilter;
        }
    );
}

// Success messages.
$successMessage = '';

if (isset($_GET['success'])) {
    if ($_GET['success'] === 'created') {
        $successMessage = 'Contractor created successfully!';
    } elseif ($_GET['success'] === 'updated') {
        $successMessage = 'Contractor updated successfully!';
    } elseif ($_GET['success'] === 'deleted') {
        $successMessage = 'Contractor deleted successfully!';
    }
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Contractor Management | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=8"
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
            <a href="../dashboard.php" class="nav-link active">Home</a>
            <a href="../profile.php" class="nav-link">Profile</a>
            <a href="../../chat/index.php" class="nav-link">Chat</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>
        </nav>

    </div>
</header>


<main class="page-container contractor-management-page">

    <div class="contractor-page-heading">
        <h1>CONTRACTOR MANAGEMENT</h1>
    </div>

    <?php if ($successMessage !== ''): ?>
        <p class="alert alert-success">
            <?= escapeHtml($successMessage) ?>
        </p>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <p class="alert alert-error">
            <?= escapeHtml($error) ?>
        </p>
    <?php endif; ?>


    <div class="contractor-management-layout">

        <!-- Left statistics panel -->
        <aside class="contractor-stats-panel">

            <div class="contractor-statistics-heading">
                <h2>Contractor Statistics</h2>
                <p>Overview of registered contractors</p>
            </div>

            <div class="contractor-chart-wrapper">
                <canvas id="contractorStatisticsChart"></canvas>
            </div>

            <div class="contractor-chart-legend">

                <div class="contractor-legend-item">
                    <span class="contractor-legend-dot total"></span>
                    <span>Total Contractors</span>
                    <strong><?= number_format($totalContractors) ?></strong>
                </div>

                <div class="contractor-legend-item">
                    <span class="contractor-legend-dot active"></span>
                    <span>Active Contractors</span>
                    <strong><?= number_format($activeContractors) ?></strong>
                </div>

                <div class="contractor-legend-item">
                    <span class="contractor-legend-dot inactive"></span>
                    <span>Inactive Contractors</span>
                    <strong><?= number_format($inactiveContractors) ?></strong>
                </div>

            </div>

        </aside>


        <!-- Right content panel -->
        <section class="content-panel contractor-content-panel">

            <div class="contractor-toolbar">
                <a href="create.php" class="btn-primary">
                    + Add Contractor
                </a>
            </div>


            <!-- Search and filters -->
            <form
                method="GET"
                action="index.php"
                class="contractor-search-form"
            >

                <div class="contractor-search-row">

                    <div class="form-group contractor-search-field">
                        <label for="search">Search Contractors</label>

                        <input
                            type="search"
                            id="search"
                            name="search"
                            value="<?= escapeHtml($search) ?>"
                            placeholder="Search name, service, contact or category"
                        >
                    </div>

                    <button
                        type="submit"
                        class="btn-primary contractor-search-button"
                    >
                        Search
                    </button>

                </div>

                <div class="form-group contractor-status-filter">
                    <label for="status">Contractor Status</label>

                    <select name="status" id="status">
                        <option value="">All statuses</option>

                        <option
                            value="Active"
                            <?= $statusFilter === 'Active' ? 'selected' : '' ?>
                        >
                            Active
                        </option>

                        <option
                            value="Inactive"
                            <?= $statusFilter === 'Inactive' ? 'selected' : '' ?>
                        >
                            Inactive
                        </option>
                    </select>
                </div>

            </form>


            <h2 class="contractor-list-heading">
                Registered Contractors
            </h2>

            <?php if (empty($contractors)): ?>

                <p>No contractors found matching your search or filter.</p>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="users-table">

                        <thead>
                            <tr>
                                <th>Name</th>
                                <th>Speciality</th>
                                <th>Supported Categories</th>
                                <th>Contact</th>
                                <th>Email</th>
                                <th>Status</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($contractors as $contractor): ?>

                            <?php
                            $contractorId = (int) $contractor['contractorId'];

                            $linkedCategories =
                                $contractorCategories[$contractorId] ?? [];
                            ?>

                            <tr>

                                <td>
                                    <strong>
                                        <?= escapeHtml($contractor['contractorName'] ?? '') ?>
                                    </strong>
                                </td>

                                <td>
                                    <?= escapeHtml($contractor['serviceType'] ?? '—') ?>
                                </td>

                                <td>
                                    <?php if (!empty($linkedCategories)): ?>
                                        <?= escapeHtml(implode(', ', $linkedCategories)) ?>
                                    <?php else: ?>
                                        <span>Not assigned</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <?= escapeHtml($contractor['contactNumber'] ?? '—') ?>
                                </td>

                                <td>
                                    <?= escapeHtml($contractor['email'] ?? '—') ?>
                                </td>

                                <td>
                                    <?= escapeHtml($contractor['contractorStatus'] ?? '') ?>
                                </td>

                                <td class="contractor-actions">

                                    <a
                                        href="edit.php?id=<?= $contractorId ?>"
                                        class="btn-secondary"
                                    >
                                        Edit
                                    </a>

                                    <a
                                        href="delete.php?id=<?= $contractorId ?>"
                                        class="btn-danger"
                                    >
                                        Delete
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>


            <!-- Back button -->
            <div class="contractor-back-container">
                <a href="../dashboard.php" class="btn-secondary">
                    &larr; Back
                </a>
            </div>

        </section>

    </div>

</main>


<!-- Contractor Statistics Chart -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    const canvas = document.getElementById('contractorStatisticsChart');

    if (!canvas || typeof Chart === 'undefined') {
        return;
    }

    const activeCount = <?= (int) $activeContractors ?>;
    const inactiveCount = <?= (int) $inactiveContractors ?>;

    const existingChart = Chart.getChart(canvas);

    if (existingChart) {
        existingChart.destroy();
    }

    new Chart(canvas, {
        type: 'doughnut',

        data: {
            labels: [
                'Active Contractors',
                'Inactive Contractors'
            ],

            datasets: [{
                data: [activeCount, inactiveCount],

                backgroundColor: [
                    '#55A878',
                    '#D9534F'
                ],

                borderWidth: 0,
                hoverOffset: 0
            }]
        },

        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '73%',
            animation: false,
            events: [],

            plugins: {
                legend: {
                    display: false
                },

                tooltip: {
                    enabled: false
                }
            }
        }
    });

});
</script>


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