<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';
require_once __DIR__ . '/../../includes/complaint_mining.php';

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
| Complaint Text Mining and Filters
|--------------------------------------------------------------------------
*/

$searchKeyword = is_string($_GET['keyword'] ?? null)
    ? trim($_GET['keyword'])
    : '';

$filterCategory = is_string($_GET['category'] ?? null)
    ? $_GET['category']
    : '';

$filterUrgency = is_string($_GET['urgency'] ?? null)
    ? $_GET['urgency']
    : '';

$filterPriority = is_string($_GET['priority'] ?? null)
    ? $_GET['priority']
    : '';

$filterStatus = is_string($_GET['status'] ?? null)
    ? $_GET['status']
    : '';

// Perform keyword matching and TF-IDF analysis.
$miningResult = complaintMiningSearch(
    $complaints,
    $categories,
    $searchKeyword
);

/*
|--------------------------------------------------------------------------
| Integrate Semantic Search Results
|--------------------------------------------------------------------------
*/

$semanticRequested = (
    $searchKeyword !== '' &&
    ($_GET['semanticSearch'] ?? '') === '1'
);

$semanticCategoryIds = [];
$semanticCategoryNames = [];

if ($semanticRequested) {

    $rawSemanticIds = is_string($_GET['semanticCategoryIds'] ?? null)
        ? $_GET['semanticCategoryIds']
        : '';

    $requestedIds = array_slice(
        array_unique(
            explode(',', $rawSemanticIds)
        ),
        0,
        3
    );

    // Validate semantic category IDs against existing categories.
    foreach ($categories as $category) {

        $categoryId = (string) ($category['categoryId'] ?? '');

        if (
            $categoryId !== '' &&
            in_array($categoryId, $requestedIds, true)
        ) {

            $semanticCategoryIds[] = $categoryId;

            $semanticCategoryNames[] =
                $category['categoryName'] ?? '';

        }

    }

    // Identify complaints already matched by existing text mining.
    $existingMatchedIds = [];

    foreach ($miningResult['complaints'] as $complaint) {

        $complaintId = (string) ($complaint['complaintId'] ?? '');

        $existingMatchedIds[$complaintId] = true;

    }

    // Combine text-mining and semantic search results.
    $combinedComplaints = [];

    foreach ($complaints as $complaint) {

        $complaintId = (string) ($complaint['complaintId'] ?? '');

        $categoryId = (string) ($complaint['categoryId'] ?? '');

        $existingMatch = isset(
            $existingMatchedIds[$complaintId]
        );

        $semanticMatch = in_array(
            $categoryId,
            $semanticCategoryIds,
            true
        );

        if ($existingMatch || $semanticMatch) {

            $combinedComplaints[] = $complaint;

        }

    }

    $miningResult['complaints'] = $combinedComplaints;

}

/*
|--------------------------------------------------------------------------
| Apply Additional Complaint Filters
|--------------------------------------------------------------------------
*/

$filteredComplaints = array_values(
    array_filter(
        $miningResult['complaints'],
        function ($complaint) use (
            $filterCategory,
            $filterUrgency,
            $filterPriority,
            $filterStatus
        ) {

            $matchesCategory = (
                $filterCategory === '' ||
                (string) ($complaint['categoryId'] ?? '') === $filterCategory
            );

            $matchesUrgency = (
                $filterUrgency === '' ||
                ($complaint['urgencyRequested'] ?? '') === $filterUrgency
            );

            $matchesPriority = (
                $filterPriority === '' ||
                ($complaint['priorityAssigned'] ?? '') === $filterPriority
            );

            $matchesStatus = (
                $filterStatus === '' ||
                ($complaint['complaintStatus'] ?? '') === $filterStatus
            );

            return
                $matchesCategory &&
                $matchesUrgency &&
                $matchesPriority &&
                $matchesStatus;

        }
    )
);

$filteredCount = count($filteredComplaints);
$matchedCategories = $miningResult['matchedCategories'];
$miningMethod = $miningResult['method'];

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

    <link rel="stylesheet" href="/assets/css/style.css?v=7">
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


            <!-- Complaint Text Mining Search -->
            <div class="admin-complaint-search">

                <h3>Search &amp; Filter Complaints</h3>

                <form
                    method="GET"
                    action="index.php"
                    id="complaintSearchForm"
                >

                    <!-- Semantic Search Hidden Fields -->
                    <input
                        type="hidden"
                        name="semanticSearch"
                        id="semanticSearch"
                        value=""
                    >

                    <input
                        type="hidden"
                        name="semanticCategoryIds"
                        id="semanticCategoryIds"
                        value=""
                    >


                    <!-- Keyword Search -->
                    <div class="admin-complaint-keyword">

                        <label for="keyword">
                            Search by Keyword
                        </label>

                        <input
                            type="search"
                            id="keyword"
                            name="keyword"
                            placeholder="Search keywords or describe a maintenance issue..."
                            value="<?= escapeHtml($searchKeyword) ?>"
                            maxlength="150"
                        >

                    </div>


                    <div class="admin-complaint-filter-grid">

                        <!-- Category Filter -->
                        <div class="admin-complaint-filter-group">

                            <label for="category">
                                Category
                            </label>

                            <select name="category" id="category">

                                <option value="">
                                    All Categories
                                </option>

                                <?php foreach ($categories as $category): ?>

                                    <option
                                        value="<?= escapeHtml($category['categoryId']) ?>"
                                        <?= $filterCategory === (string) $category['categoryId']
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= escapeHtml($category['categoryName']) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- Requested Urgency Filter -->
                        <div class="admin-complaint-filter-group">

                            <label for="urgency">
                                Requested Urgency
                            </label>

                            <select name="urgency" id="urgency">

                                <option value="">
                                    All Urgency
                                </option>

                                <?php foreach (['High', 'Medium', 'Low'] as $option): ?>

                                    <option
                                        value="<?= escapeHtml($option) ?>"
                                        <?= $filterUrgency === $option
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= escapeHtml($option) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- Assigned Priority Filter -->
                        <div class="admin-complaint-filter-group">

                            <label for="priority">
                                Assigned Priority
                            </label>

                            <select name="priority" id="priority">

                                <option value="">
                                    All Priorities
                                </option>

                                <?php foreach (['High', 'Medium', 'Low'] as $option): ?>

                                    <option
                                        value="<?= escapeHtml($option) ?>"
                                        <?= $filterPriority === $option
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= escapeHtml($option) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>


                        <!-- Status Filter -->
                        <div class="admin-complaint-filter-group">

                            <label for="status">
                                Status
                            </label>

                            <select name="status" id="status">

                                <option value="">
                                    All Statuses
                                </option>

                                <?php foreach (
                                    ['Submitted', 'Progressing', 'Fixed'] as $option
                                ): ?>

                                    <option
                                        value="<?= escapeHtml($option) ?>"
                                        <?= $filterStatus === $option
                                            ? 'selected'
                                            : '' ?>
                                    >
                                        <?= escapeHtml($option) ?>
                                    </option>

                                <?php endforeach; ?>

                            </select>

                        </div>

                    </div>


                    <!-- Search Actions -->
                    <div class="admin-complaint-filter-actions">

                        <button
                            type="submit"
                            class="admin-complaint-search-button"
                        >
                            Search &amp; Filter
                        </button>

                        <button
                            type="button"
                            id="semanticSearchButton"
                            class="admin-complaint-search-button"
                            disabled
                        >
                            Semantic Search
                        </button>

                        <a
                            href="index.php"
                            class="admin-complaint-reset-button"
                        >
                            Reset Filters
                        </a>

                    </div>


                    <!-- Semantic Search Progress -->
                    <p
                        id="semanticSearchProgress"
                        role="status"
                        aria-live="polite"
                        hidden
                    ></p>

                </form>


                <!-- Search Results Summary -->
                <?php if (
                    !$loadError &&
                    (
                        $searchKeyword !== '' ||
                        $filterCategory !== '' ||
                        $filterUrgency !== '' ||
                        $filterPriority !== '' ||
                        $filterStatus !== ''
                    )
                ): ?>

                    <div
                        class="admin-complaint-search-result"
                        role="status"
                    >

                        <?php if ($searchKeyword !== ''): ?>

                            <p>
                                Search keyword:
                                <strong>
                                    <?= escapeHtml($searchKeyword) ?>
                                </strong>
                            </p>

                            <?php if (!empty($matchedCategories)): ?>

                                <p>
                                    Related categories:
                                    <strong>
                                        <?= escapeHtml(
                                            implode(', ', $matchedCategories)
                                        ) ?>
                                    </strong>
                                </p>

                            <?php endif; ?>

                            <p>
                                Search method:

                                <strong>

                                    <?= escapeHtml(
                                        $miningMethod ?: 'Direct text matching'
                                    ) ?>

                                    <?php if ($semanticRequested): ?>

                                        + Semantic Similarity

                                    <?php endif; ?>

                                </strong>
                            </p>


                            <!-- Semantic Search Results -->
                            <?php if ($semanticRequested): ?>

                                <?php if (!empty($semanticCategoryNames)): ?>

                                    <p>
                                        Semantic category matches:

                                        <strong>
                                            <?= escapeHtml(
                                                implode(', ', $semanticCategoryNames)
                                            ) ?>
                                        </strong>
                                    </p>

                                <?php else: ?>

                                    <p>
                                        No sufficiently relevant semantic
                                        categories found.
                                    </p>

                                <?php endif; ?>

                            <?php endif; ?>

                        <?php endif; ?>

                        <p>
                            Showing
                            <strong><?= $filteredCount ?></strong>
                            of
                            <strong><?= $totalComplaints ?></strong>
                            complaints.
                        </p>

                    </div>

                <?php endif; ?>

            </div>


            <!-- Complaint Records Table -->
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

                    <?php elseif (empty($filteredComplaints)): ?>

                        <tr>
                            <td colspan="9">

                                <div class="empty-state">

                                    <strong>
                                        No matching complaints found
                                    </strong>

                                    <p>
                                        Try another keyword or change
                                        the selected filters.
                                    </p>

                                </div>

                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($filteredComplaints as $complaint): ?>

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

                                    <span class="priority-label <?= escapeHtml(
                                        priorityClass($urgency)
                                    ) ?>">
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

                                    <span class="priority-label <?= escapeHtml(
                                        priorityClass($priority)
                                    ) ?>">
                                        <?= escapeHtml($priority ?: '—') ?>
                                    </span>

                                </td>


                                <!-- Status -->
                                <td>

                                    <span class="status-label <?= escapeHtml(
                                        statusClass($status)
                                    ) ?>">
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


<!-- Semantic Search Integration -->
<script>

document.addEventListener('DOMContentLoaded', function () {

    const searchForm = document.getElementById(
        'complaintSearchForm'
    );

    const keywordInput = document.getElementById(
        'keyword'
    );

    const categorySelect = document.getElementById(
        'category'
    );

    const semanticButton = document.getElementById(
        'semanticSearchButton'
    );

    const progressMessage = document.getElementById(
        'semanticSearchProgress'
    );

    const semanticSearchInput = document.getElementById(
        'semanticSearch'
    );

    const semanticIdsInput = document.getElementById(
        'semanticCategoryIds'
    );

    if (
        !searchForm ||
        !keywordInput ||
        !categorySelect ||
        !semanticButton ||
        !progressMessage ||
        !semanticSearchInput ||
        !semanticIdsInput
    ) {
        return;
    }

    let semanticSubmitting = false;

    /*
    |--------------------------------------------------------------------------
    | Keep Conventional Search Working
    |--------------------------------------------------------------------------
    */

    searchForm.addEventListener('submit', function () {

        if (!semanticSubmitting) {

            semanticSearchInput.value = '';

            semanticIdsInput.value = '';

        }

    });

    // Check whether the browser supports Web Workers.
    if (typeof Worker === 'undefined') {
        return;
    }

    semanticButton.disabled = false;


    /*
    |--------------------------------------------------------------------------
    | Start Semantic Search
    |--------------------------------------------------------------------------
    */

    semanticButton.addEventListener('click', function () {

        const keyword = keywordInput.value.trim();

        progressMessage.hidden = false;

        if (keyword === '') {

            progressMessage.textContent =
                'Please enter a search keyword.';

            keywordInput.focus();

            return;
        }

        if (!searchForm.reportValidity()) {
            return;
        }

        semanticSearchInput.value = '';

        semanticIdsInput.value = '';


        /*
        |--------------------------------------------------------------------------
        | Retrieve Existing Complaint Categories
        |--------------------------------------------------------------------------
        */

        const categories = Array.from(
            categorySelect.options
        )
        .filter(function (option) {

            return option.value !== '';

        })
        .map(function (option) {

            return {
                id: option.value,
                name: option.textContent.trim()
            };

        });

        if (categories.length === 0) {

            progressMessage.textContent =
                'No complaint categories available.';

            return;
        }


        /*
        |--------------------------------------------------------------------------
        | Display Search Progress
        |--------------------------------------------------------------------------
        */

        semanticButton.disabled = true;

        semanticButton.textContent = 'Analysing...';

        progressMessage.textContent =
            'Preparing semantic search...';

        let worker;


        /*
        |--------------------------------------------------------------------------
        | Handle Semantic Search Failure
        |--------------------------------------------------------------------------
        */

        function handleError() {

            progressMessage.textContent =
                'Semantic search is unavailable. ' +
                'You can still use Search & Filter.';

            semanticButton.disabled = false;

            semanticButton.textContent = 'Semantic Search';

            if (worker) {

                worker.terminate();

            }

        }


        /*
        |--------------------------------------------------------------------------
        | Initialise Semantic Search Worker
        |--------------------------------------------------------------------------
        */

        try {

            worker = new Worker(
                '/assets/js/complaint_semantic_worker.js',
                {
                    type: 'module'
                }
            );

            worker.addEventListener('message', function (event) {

                const response = event.data;


                // Display model loading and analysis progress.
                if (response.type === 'progress') {

                    progressMessage.textContent =
                        response.message;

                    return;

                }


                // Process successfully matched categories.
                if (response.type === 'result') {

                    worker.terminate();

                    // Prevent using results from an outdated keyword.
                    if (keywordInput.value.trim() !== keyword) {

                        semanticButton.disabled = false;

                        semanticButton.textContent =
                            'Semantic Search';

                        progressMessage.textContent =
                            'The keyword has changed. Please search again.';

                        return;

                    }

                    const results = Array.isArray(response.data)
                        ? response.data
                        : [];

                    const categoryIds = results.map(
                        function (category) {

                            return category.categoryId;

                        }
                    );

                    semanticSearchInput.value = '1';

                    semanticIdsInput.value =
                        categoryIds.join(',');

                    semanticSubmitting = true;

                    progressMessage.textContent =
                        'Semantic analysis completed. Loading results...';

                    searchForm.requestSubmit();

                    semanticSubmitting = false;

                    semanticButton.disabled = false;

                    semanticButton.textContent =
                        'Semantic Search';

                    return;

                }


                // Handle model or semantic analysis errors.
                if (response.type === 'error') {

                    console.error(
                        'Semantic search error:',
                        response.message
                    );

                    handleError();

                }

            });


            worker.addEventListener('error', function (error) {

                console.error(
                    'Semantic worker error:',
                    error
                );

                handleError();

            });


            // Send the search input and existing categories
            // to the semantic search worker.
            worker.postMessage({
                keyword: keyword,
                categories: categories
            });

        } catch (error) {

            console.error(error);

            handleError();

        }

    });

});
</script>
</body>
</html>