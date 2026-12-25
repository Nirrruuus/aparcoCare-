
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

function escapeHtml($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatDate($value): string
{
    if (empty($value)) {
        return 'Not available';
    }

    try {
        return (new DateTime($value))->format('d M Y, h:i A');
    } catch (Exception $e) {
        return (string) $value;
    }
}

// Navigation username.
$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

// Fetch maintenance tasks.
$taskResult = supabaseRequest(
    'GET',
    'maintenance_task',
    null,
    '?select=taskId,complaintId,taskPriority,taskStatus,deadline,assignedTo,createdAt&order=deadline.asc'
);

// Fetch complaints.
$complaintResult = supabaseRequest(
    'GET',
    'complaint',
    null,
    '?select=complaintId,title,userId,categoryId,complaintStatus'
);

// Fetch users.
$userResult = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId,username,role,unitId'
);

// Fetch categories.
$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName'
);

// Fetch units.
$unitResult = supabaseRequest(
    'GET',
    'unit',
    null,
    '?select=unitId,unitNumber'
);

$tasks = [];
$complaints = [];
$users = [];
$categories = [];
$units = [];

$errorMessage = '';

if (
    empty($taskResult['success']) ||
    empty($complaintResult['success']) ||
    empty($userResult['success']) ||
    empty($categoryResult['success']) ||
    empty($unitResult['success'])
) {
    $errorMessage = 'Unable to load maintenance task information. Please check your Supabase connection and table permissions.';
} else {

    $tasks = is_array($taskResult['data'])
        ? $taskResult['data']
        : [];

    $complaintRows = is_array($complaintResult['data'])
        ? $complaintResult['data']
        : [];

    $userRows = is_array($userResult['data'])
        ? $userResult['data']
        : [];

    $categoryRows = is_array($categoryResult['data'])
        ? $categoryResult['data']
        : [];

    $unitRows = is_array($unitResult['data'])
        ? $unitResult['data']
        : [];

    foreach ($complaintRows as $complaint) {
        $complaints[$complaint['complaintId']] = $complaint;
    }

    foreach ($userRows as $user) {
        $users[$user['userId']] = $user;
    }

    foreach ($categoryRows as $category) {
        $categories[$category['categoryId']] = $category;
    }

    foreach ($unitRows as $unit) {
        $units[$unit['unitId']] = $unit;
    }
}

// Count task statuses.
$scheduledCount = 0;
$progressCount = 0;
$delayedCount = 0;
$completedCount = 0;
$invalidCount = 0;

foreach ($tasks as $task) {

    switch ($task['taskStatus'] ?? '') {

        case 'Scheduled':
            $scheduledCount++;
            break;

        case 'In Progress':
            $progressCount++;
            break;

        case 'Delayed':
            $delayedCount++;
            break;

        case 'Completed':
            $completedCount++;
            break;

        case 'Invalid':
            $invalidCount++;
            break;
    }
}

$totalTaskCount = count($tasks);

// Chart data.
$chartLabels = [
    'Scheduled',
    'In Progress',
    'Delayed',
    'Completed',
    'Invalid'
];

$chartValues = [
    $scheduledCount,
    $progressCount,
    $delayedCount,
    $completedCount,
    $invalidCount
];

$chartColors = [
    '#4B8FE8',
    '#E9B949',
    '#D9534F',
    '#55A878',
    '#A0A69F'
];

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Maintenance Tasks | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=7"
    >

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

</head>

<body>

<header class="topbar">

    <div class="nav-container">

        <a href="../dashboard.php" class="brand">
            aparco<span>Care+</span>
        </a>

        <button
            type="button"
            class="menu-toggle"
            id="menuToggle"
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
                Log Out, <?= $username ?>
            </a>

        </nav>

    </div>

</header>

<main class="page-container maintenance-page-container">

    <section class="page-header">

        <div>

            <h1>Maintenance Tasks</h1>

            <p>
                View and manage maintenance tasks generated
                from resident complaints.
            </p>

        </div>

    </section>

    <?php if ($errorMessage !== ''): ?>

        <div class="alert alert-error">
            <?= escapeHtml($errorMessage) ?>
        </div>

    <?php else: ?>

        <div class="maintenance-management-layout">

            <!-- LEFT: STATISTICS -->
            <aside class="maintenance-statistics-panel">

                <div class="maintenance-statistics-heading">

                    <h2>Maintenance Statistics</h2>

                    <p>
                        Overview of all maintenance task statuses.
                    </p>

                </div>

                <div class="maintenance-doughnut-wrapper">

                    <canvas id="maintenanceStatisticsChart"></canvas>

                </div>

                <div class="maintenance-chart-legend">

                    <div class="maintenance-legend-item">

                        <span class="maintenance-legend-dot scheduled"></span>

                        <span>Scheduled</span>

                        <strong>
                            <?= number_format($scheduledCount) ?>
                        </strong>

                    </div>

                    <div class="maintenance-legend-item">

                        <span class="maintenance-legend-dot progressing"></span>

                        <span>In Progress</span>

                        <strong>
                            <?= number_format($progressCount) ?>
                        </strong>

                    </div>

                    <div class="maintenance-legend-item">

                        <span class="maintenance-legend-dot delayed"></span>

                        <span>Delayed</span>

                        <strong>
                            <?= number_format($delayedCount) ?>
                        </strong>

                    </div>

                    <div class="maintenance-legend-item">

                        <span class="maintenance-legend-dot completed"></span>

                        <span>Completed</span>

                        <strong>
                            <?= number_format($completedCount) ?>
                        </strong>

                    </div>

                    <div class="maintenance-legend-item">

                        <span class="maintenance-legend-dot invalid"></span>

                        <span>Invalid</span>

                        <strong>
                            <?= number_format($invalidCount) ?>
                        </strong>

                    </div>

                </div>

            </aside>

            <!-- RIGHT: MAINTENANCE TABLE -->
            <section class="content-panel maintenance-table-panel">
                        <a href="create.php" class="btn-primary">
                             + Create Maintenance Task
                        </a>
                <div class="panel-header">
                    <div>
                        
                        <h2>All Maintenance Tasks</h2>

                        <p>
                            <?= number_format($totalTaskCount) ?>
                            task(s) found
                        </p>

                    </div>

                </div>

                <?php if (empty($tasks)): ?>

                    <div class="empty-state">

                        <h3>No maintenance tasks yet</h3>

                        <p>
                            Tasks will appear here when residents
                            submit complaints.
                        </p>

                    </div>

                <?php else: ?>

                    <div class="table-responsive">

                        <table class="data-table">

                            <thead>

                                <tr>

                                    <th>House Unit</th>
                                    <th>Complaint</th>
                                    <th>Name</th>
                                    <th>Category</th>
                                    <th>Priority</th>
                                    <th>Status</th>
                                    <th>Deadline</th>
                                    <th>Assigned To</th>
                                    <th>Action</th>

                                </tr>

                            </thead>

                            <tbody>

                            <?php foreach ($tasks as $task): ?>

                                <?php

                                $complaintId = $task['complaintId'] ?? null;

                                $complaint = $complaints[$complaintId] ?? null;

                                $residentId = $complaint['userId'] ?? null;

                                $resident = $users[$residentId] ?? null;

                                $categoryId = $complaint['categoryId'] ?? null;

                                $category = $categories[$categoryId] ?? null;

                                $unitId = $resident['unitId'] ?? null;

                                $unit = $units[$unitId] ?? null;

                                $assignedTo = $task['assignedTo'] ?? null;

                                $assignee = $assignedTo !== null
                                    ? ($users[$assignedTo] ?? null)
                                    : null;

                                $priority = $task['taskPriority'] ?? 'Unknown';

                                $status = $task['taskStatus'] ?? 'Unknown';

                                $priorityClass = strtolower($priority);

                                $statusClass = strtolower(
                                    str_replace(' ', '-', $status)
                                );

                                ?>

                                <tr>

                                    <td>
                                        <?= escapeHtml(
                                            $unit['unitNumber'] ?? 'Not assigned'
                                        ) ?>
                                    </td>

                                    <td>

                                        <?= escapeHtml(
                                            $complaint['title'] ?? 'Complaint unavailable'
                                        ) ?>

                                        (ID: <?= escapeHtml($complaintId ?? 'N/A') ?>)

                                    </td>

                                    <td>
                                        <?= escapeHtml(
                                            $resident['username'] ?? 'Unknown'
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml(
                                            $category['categoryName'] ?? 'Unknown'
                                        ) ?>
                                    </td>

                                    <td>

                                        <span class="task-badge priority-<?= escapeHtml($priorityClass) ?>">

                                            <?= escapeHtml($priority) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <span class="task-badge status-<?= escapeHtml($statusClass) ?>">

                                            <?= escapeHtml($status) ?>

                                        </span>

                                    </td>

                                    <td>
                                        <?= escapeHtml(
                                            formatDate($task['deadline'] ?? null)
                                        ) ?>
                                    </td>

                                    <td>
                                        <?= escapeHtml(
                                            $assignee['username'] ?? 'Unassigned'
                                        ) ?>
                                    </td>

                                    <td>

                                        <a
                                            href="edit.php?id=<?= (int) $task['taskId'] ?>"
                                            class="btn-secondary"
                                        >
                                            Edit
                                        </a>

                                        <?php if (in_array($status, ['Completed', 'Invalid'], true)): ?>

                                            <a
                                                href="delete.php?id=<?= (int) $task['taskId'] ?>"
                                                class="btn-secondary"
                                            >
                                                Delete
                                            </a>

                                        <?php endif; ?>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                            </tbody>

                        </table>

                    </div>

                <?php endif; ?>

            </section>

        </div>

        <!-- BACK BUTTON -->
        <div class="maintenance-back-container">

            <a href="../complaints_maintenance.php" class="btn-back">
                &larr; Back
            </a>

        </div>

    <?php endif; ?>

</main>

<script>

// Mobile navigation.
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {

    menuToggle.addEventListener('click', function () {

        navMenu.classList.toggle('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            navMenu.classList.contains('is-open')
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


// Maintenance doughnut chart.
const chartCanvas = document.getElementById(
    'maintenanceStatisticsChart'
);

if (chartCanvas) {

    const totalTasks = <?= (int) $totalTaskCount ?>;

    const chartValues = <?= json_encode(
        $chartValues,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const chartLabels = <?= json_encode(
        $chartLabels,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;

    const chartColors = <?= json_encode(
        $chartColors,
        JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP
    ) ?>;


    // Display total tasks in the centre of the doughnut.
    const doughnutCenterText = {

        id: 'doughnutCenterText',

        afterDraw(chart) {

            const {
                ctx,
                chartArea
            } = chart;

            if (!chartArea) {
                return;
            }

            const centerX =
                (chartArea.left + chartArea.right) / 2;

            const centerY =
                (chartArea.top + chartArea.bottom) / 2;

            ctx.save();

            ctx.textAlign = 'center';
            ctx.textBaseline = 'middle';

            ctx.fillStyle = '#354B38';

            ctx.font = 'bold 27px Arial';

            ctx.fillText(
                totalTasks.toLocaleString(),
                centerX,
                centerY - 8
            );

            ctx.fillStyle = '#777F76';

            ctx.font = '12px Arial';

            ctx.fillText(
                'Total Tasks',
                centerX,
                centerY + 17
            );

            ctx.restore();

        }

    };


    new Chart(chartCanvas, {

        type: 'doughnut',

        data: {

            labels: chartLabels,

            datasets: [{
                data: chartValues,
                backgroundColor: chartColors,
                borderWidth: 3,
                borderColor: '#FFFFFF',
                hoverOffset: 6
            }]
        },

        plugins: [doughnutCenterText],
        options: {

            responsive: true,
            maintainAspectRatio: false,
            cutout: '73%',
            plugins: {
                legend: {
                    display: false
                },

                tooltip: {

                    callbacks: {

                        label: function(context) {

                            const value = context.raw || 0;

                            const percentage = totalTasks > 0
                                ? ((value / totalTasks) * 100).toFixed(1)
                                : 0;

                            return ` ${context.label}: ${value.toLocaleString()} (${percentage}%)`;

                        }

                    }

                }

            }

        }

    });

}
</script>
</body>
</html>