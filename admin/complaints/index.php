
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

/**
 * Escape output before displaying it in HTML.
 */
function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

/**
 * Convert a Supabase response into a list of rows.
 */
function getRows($result): array
{
    if (!is_array($result)) {
        return [];
    }

    if (isset($result['data']) && is_array($result['data'])) {
        return $result['data'];
    }

    if (array_is_list($result)) {
        return $result;
    }

    return [];
}

/**
 * Convert priority values into CSS classes.
 */
function priorityClass($priority): string
{
    return match ($priority) {
        'High' => 'priority-high',
        'Medium' => 'priority-medium',
        'Low' => 'priority-low',
        default => 'priority-default'
    };
}

/**
 * Convert complaint statuses into CSS classes.
 */
function statusClass($status): string
{
    return match ($status) {
        'Submitted' => 'status-submitted',
        'Progressing' => 'status-progressing',
        'Fixed' => 'status-fixed',
        default => 'status-default'
    };
}

/**
 * Format a timestamp for display.
 */
function formatDate($value): string
{
    if (empty($value)) {
        return '—';
    }

    try {
        $date = new DateTime($value);
        return $date->format('d M Y, h:i A');
    } catch (Exception $e) {
        return '—';
    }
}

/*
|--------------------------------------------------------------------------
| Fetch complaints
|--------------------------------------------------------------------------
*/

$complaintResult = supabaseRequest(
    'GET',
    'complaint',
    null,
    '?select=complaintId,userId,categoryId,title,description,urgencyRequested,priorityAssigned,complaintStatus,createdTime,updatedTime&order=createdTime.desc'
);

$complaints = getRows($complaintResult);

$loadError = !(
    is_array($complaintResult) &&
    ($complaintResult['success'] ?? false) === true
);

/*
|--------------------------------------------------------------------------
| Fetch residents, units, and complaint categories
|--------------------------------------------------------------------------
*/

$userResult = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId,username,unitId'
);

$unitResult = supabaseRequest(
    'GET',
    'unit',
    null,
    '?select=unitId,unitNumber'
);

$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName,priorityDefault'
);

$users = getRows($userResult);
$units = getRows($unitResult);
$categories = getRows($categoryResult);

/*
|--------------------------------------------------------------------------
| Create lookup lists
|--------------------------------------------------------------------------
*/

$userLookup = [];

foreach ($users as $user) {
    $userLookup[(string) ($user['userId'] ?? '')] = $user;
}

$unitLookup = [];

foreach ($units as $unit) {
    $unitLookup[(string) ($unit['unitId'] ?? '')] = $unit;
}

$categoryLookup = [];

foreach ($categories as $category) {
    $categoryLookup[(string) ($category['categoryId'] ?? '')] = $category;
}

/*
|--------------------------------------------------------------------------
| Detect possible duplicate complaints
|--------------------------------------------------------------------------
| Complaints must have exactly the same:
| - Resident
| - Category
| - Title
| - Description
| - Requested urgency
|
| Only Submitted and Progressing complaints are checked.
| No records are merged or deleted.
|--------------------------------------------------------------------------
*/

$duplicateGroups = [];

foreach ($complaints as $complaint) {

    $status = $complaint['complaintStatus'] ?? '';

    if (!in_array($status, ['Submitted', 'Progressing'], true)) {
        continue;
    }

    $userId = (string) ($complaint['userId'] ?? '');
    $categoryId = (string) ($complaint['categoryId'] ?? '');
    $title = trim((string) ($complaint['title'] ?? ''));
    $description = trim((string) ($complaint['description'] ?? ''));
    $urgency = (string) ($complaint['urgencyRequested'] ?? '');

    if (
        $userId === '' ||
        $categoryId === '' ||
        $title === '' ||
        $description === '' ||
        $urgency === ''
    ) {
        continue;
    }

    $duplicateKey = hash(
        'sha256',
        json_encode(
            [
                $userId,
                $categoryId,
                $title,
                $description,
                $urgency
            ],
            JSON_UNESCAPED_UNICODE
        )
    );

    $complaintId = (string) ($complaint['complaintId'] ?? '');

    if ($complaintId !== '') {
        $duplicateGroups[$duplicateKey][] = $complaintId;
    }
}

/*
|--------------------------------------------------------------------------
| Identify duplicate complaint IDs
|--------------------------------------------------------------------------
*/

$duplicateComplaintIds = [];

foreach ($duplicateGroups as $groupComplaintIds) {

    if (count($groupComplaintIds) >= 2) {

        foreach ($groupComplaintIds as $complaintId) {
            $duplicateComplaintIds[$complaintId] = true;
        }
    }
}

/*
|--------------------------------------------------------------------------
| Complaint statistics
|--------------------------------------------------------------------------
*/

$totalComplaints = count($complaints);
$submittedCount = 0;
$progressingCount = 0;
$fixedCount = 0;

foreach ($complaints as $complaint) {

    $status = $complaint['complaintStatus'] ?? '';

    if ($status === 'Submitted') {
        $submittedCount++;
    } elseif ($status === 'Progressing') {
        $progressingCount++;
    } elseif ($status === 'Fixed') {
        $fixedCount++;
    }
}

/*
|--------------------------------------------------------------------------
| Navigation username
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$navUsername = escapeHtml($_SESSION['username'] ?? 'Admin');

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Complaint Management | aparcoCare+</title>

    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=6">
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


<!-- Complaint Dashboard Hero -->
<section class="complaint-dashboard-hero">

    <div class="complaint-hero-overlay"></div>

    <div class="complaint-hero-content">

        <span class="complaint-hero-label">
            ADMINISTRATION
        </span>

        <h1>Complaint Management</h1>

        <p>
            Review resident complaints, monitor their status,
            and keep track of maintenance issues.
        </p>

    </div>

</section>


<main class="complaint-dashboard-container">

    <section class="complaint-dashboard-section">

        <!-- Page Heading -->
        <div class="complaint-page-heading">

            <div>
                <span class="complaint-section-label">
                    COMPLAINT OVERVIEW
                </span>

                <h2>All Complaints</h2>

                <p>
                    View complaint details, requested urgency,
                    assigned priority, and current status.
                </p>
            </div>

            <a href="categories.php" class="complaint-category-button">
                Manage Categories
            </a>

        </div>


        <!-- Load Error -->
        <?php if ($loadError): ?>

            <div class="page-notice" role="alert">
                Unable to load complaints from Supabase.
                Please check your connection and table configuration.
            </div>

        <?php endif; ?>


        <!-- Complaint Statistics Chart -->
        <section class="complaint-chart-card">

            <div class="complaint-chart-heading">

                <div>
                    <h3>Complaint Statistics</h3>

                    <p>
                        Overview of all submitted complaints and their statuses.
                    </p>
                </div>

            </div>

            <div class="complaint-chart-container">

                <canvas
                    id="complaintStatisticsChart"
                    aria-label="Complaint statistics chart"
                    role="img"
                ></canvas>

            </div>

        </section>


        <!-- Complaint Table -->
        <section class="complaint-list-section">

            <div class="complaint-list-heading">

                <div>
                    <h3>Complaint Records</h3>

                    <p>
                        All resident complaints are listed below.
                    </p>
                </div>

                <span class="complaint-record-count">
                    <?= $totalComplaints ?>
                    <?= $totalComplaints === 1 ? 'Complaint' : 'Complaints' ?>
                </span>

            </div>


            <div class="complaint-table-wrap">

                <table class="complaint-table">

                    <thead>
                        <tr>
                            <th>Unit</th>
                            <th>Complaint Details</th>
                            <th>Resident</th>
                            <th>Category</th>
                            <th>Requested Urgency</th>
                            <th>Assigned Priority</th>
                            <th>Status</th>
                            <th>Date Submitted</th>
                            <th>Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($complaints)): ?>

                        <tr>
                            <td colspan="9">

                                <div class="empty-state">

                                    <strong>No complaints yet</strong>

                                    Resident complaints will appear here
                                    once they have been submitted.

                                </div>

                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($complaints as $complaint): ?>

                            <?php

                            $complaintUserId = (string) (
                                $complaint['userId'] ?? ''
                            );

                            $complaintCategoryId = (string) (
                                $complaint['categoryId'] ?? ''
                            );

                            $resident = $userLookup[$complaintUserId] ?? [];

                            $category = $categoryLookup[$complaintCategoryId] ?? [];

                            $residentUnitId = (string) (
                                $resident['unitId'] ?? ''
                            );

                            $unit = $unitLookup[$residentUnitId] ?? [];

                            $houseNumber = $unit['unitNumber'] ?? '—';

                            $urgency = $complaint['urgencyRequested'] ?? '';

                            $priority = $complaint['priorityAssigned'] ?? '';

                            $status = $complaint['complaintStatus'] ?? '';

                            $categoryPriority = $category['priorityDefault'] ?? '';

                            $urgencyMismatch = (
                                $urgency !== '' &&
                                $categoryPriority !== '' &&
                                $urgency !== $categoryPriority
                            );

                            $complaintId = (string) (
                                $complaint['complaintId'] ?? ''
                            );

                            $isDuplicate = isset(
                                $duplicateComplaintIds[$complaintId]
                            );

                            ?>

                            <tr class="<?= $isDuplicate ? 'complaint-duplicate-row' : '' ?>">

                                <!-- Unit -->
                                <td>
                                    <strong>
                                        <?= escapeHtml($houseNumber) ?>
                                    </strong>
                                </td>


                                <!-- Complaint Details -->
                                <td>

                                    <div class="complaint-title">
                                        <?= escapeHtml(
                                            $complaint['title'] ?? 'Untitled'
                                        ) ?>
                                    </div>

                                    <div class="complaint-description">
                                        <?= escapeHtml(
                                            $complaint['description'] ?? ''
                                        ) ?>
                                    </div>

                                    <?php if ($isDuplicate): ?>

                                        <div class="duplicate-warning-label">
                                            Possible duplicate
                                        </div>

                                    <?php endif; ?>

                                </td>


                                <!-- Resident -->
                                <td>
                                    <?= escapeHtml(
                                        $resident['username'] ?? 'Unknown resident'
                                    ) ?>
                                </td>


                                <!-- Category -->
                                <td>
                                    <?= escapeHtml(
                                        $category['categoryName'] ?? 'Unknown category'
                                    ) ?>
                                </td>


                                <!-- Requested Urgency -->
                                <td>

                                    <span class="priority-label <?= escapeHtml(priorityClass($urgency)) ?>">
                                        <?= escapeHtml($urgency ?: '—') ?>
                                    </span>

                                    <?php if ($urgencyMismatch): ?>

                                        <div class="urgency-review-label">
                                            TO REVIEW
                                        </div>

                                    <?php endif; ?>

                                </td>


                                <!-- Assigned Priority -->
                                <td>

                                    <span class="priority-label <?= escapeHtml(priorityClass($priority)) ?>">
                                        <?= escapeHtml($priority ?: '—') ?>
                                    </span>

                                </td>


                                <!-- Status -->
                                <td>

                                    <span class="status-label <?= escapeHtml(statusClass($status)) ?>">
                                        <?= escapeHtml($status ?: '—') ?>
                                    </span>

                                </td>


                                <!-- Date Submitted -->
                                <td>
                                    <?= escapeHtml(
                                        formatDate($complaint['createdTime'] ?? null)
                                    ) ?>
                                </td>


                                <!-- Action -->
                                <td>

                                    <a
                                        href="view.php?id=<?= urlencode($complaintId) ?>"
                                        class="action-button"
                                    >
                                        View
                                    </a>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </section>


       <div class="complaint-dashboard-back">
            <a href="../complaints_maintenance.php" class="btn-back">
             Back
            </a>
        </div>

    </section>

</main>


<footer class="site-footer">

    &copy; <?= date('Y') ?> aparcoCare+ Residential Management System

</footer>


<!-- Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>

/*
|--------------------------------------------------------------------------
| Complaint Statistics Chart
|--------------------------------------------------------------------------
*/

document.addEventListener('DOMContentLoaded', function () {

    const chartCanvas = document.getElementById(
        'complaintStatisticsChart'
    );

    if (chartCanvas && typeof Chart !== 'undefined') {

        new Chart(chartCanvas, {

            type: 'bar',

            data: {

                labels: [
                    'Total Complaints',
                    'Submitted',
                    'Progressing',
                    'Fixed'
                ],

                datasets: [{

                    label: 'Number of Complaints',

                    data: [
                        <?= (int) $totalComplaints ?>,
                        <?= (int) $submittedCount ?>,
                        <?= (int) $progressingCount ?>,
                        <?= (int) $fixedCount ?>
                    ],

                    backgroundColor: [
                        '#A0A69F',
                        '#D9534F',
                        '#E9B949',
                        '#55A878'
                    ],

                    borderRadius: 7,

                    borderSkipped: false,

                    barPercentage: 0.65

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

                        grid: {
                            color: '#EDF0EA'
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


    /*
    |--------------------------------------------------------------------------
    | Mobile Navigation
    |--------------------------------------------------------------------------
    */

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
