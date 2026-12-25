
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../../config/supabase.php';

function escapeHtml($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function formatDate($value, string $format = 'd M Y, h:i A'): string
{
    if (empty($value)) {
        return '-';
    }

    $timestamp = strtotime($value);

    return $timestamp !== false
        ? date($format, $timestamp)
        : '-';
}

$userId = (int) $_SESSION['user_id'];

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Resident',
    ENT_QUOTES,
    'UTF-8'
);

/*
|--------------------------------------------------------------------------
| 1. Load this resident's complaints
|--------------------------------------------------------------------------
*/

$result = supabaseRequest(
    'GET',
    'complaint',
    null,
    '?select=complaintId,title,description,urgencyRequested,priorityAssigned,complaintStatus,createdTime,categoryId,resolutionNotes,complaint_category(categoryName)'
    . '&userId=eq.' . $userId
    . '&order=createdTime.desc'
);

$complaints = (
    ($result['success'] ?? false) &&
    is_array($result['data'] ?? null)
) ? $result['data'] : [];

$loadError = !($result['success'] ?? false);

/*
|--------------------------------------------------------------------------
| 2. Count complaint statuses
|--------------------------------------------------------------------------
*/

$totalComplaints = count($complaints);
$submittedCount = 0;
$progressingCount = 0;
$fixedCount = 0;

foreach ($complaints as $complaint) {
    switch ($complaint['complaintStatus'] ?? '') {
        case 'Submitted':
            $submittedCount++;
            break;

        case 'Progressing':
            $progressingCount++;
            break;

        case 'Fixed':
            $fixedCount++;
            break;
    }
}

/*
|--------------------------------------------------------------------------
| 3. Load maintenance tasks linked to these complaints
|--------------------------------------------------------------------------
*/

$maintenanceTasks = [];
$taskLoadError = false;

if (!$loadError && !empty($complaints)) {

    $complaintIds = [];

    foreach ($complaints as $complaint) {
        if (isset($complaint['complaintId'])) {
            $complaintIds[] = (int) $complaint['complaintId'];
        }
    }

    if (!empty($complaintIds)) {

        $idList = implode(',', array_unique($complaintIds));

        $taskResult = supabaseRequest(
            'GET',
            'maintenance_task',
            null,
            '?select=taskId,complaintId,taskPriority,taskStatus,deadline,assignedTo,contractorId,taskTitle,taskDescription'
            . '&complaintId=in.(' . $idList . ')'
            . '&order=createdAt.desc'
        );

        if (
            ($taskResult['success'] ?? false) &&
            is_array($taskResult['data'] ?? null)
        ) {

            foreach ($taskResult['data'] as $task) {

                $linkedComplaintId = (int) ($task['complaintId'] ?? 0);

                if ($linkedComplaintId > 0) {
                    $maintenanceTasks[$linkedComplaintId][] = $task;
                }
            }

        } else {
            $taskLoadError = true;
        }
    }
}

/*
|--------------------------------------------------------------------------
| 4. Load staff names and contractor names
|--------------------------------------------------------------------------
*/

$staffNames = [];
$contractors = [];

$staffResult = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId,username'
);

if (
    !empty($staffResult['success']) &&
    is_array($staffResult['data'] ?? null)
) {
    foreach ($staffResult['data'] as $staff) {
        $staffNames[(int) $staff['userId']] = $staff['username'];
    }
}

$contractorResult = supabaseRequest(
    'GET',
    'contractor',
    null,
    '?select=contractorId,contractorName,contractorStatus'
);

if (
    !empty($contractorResult['success']) &&
    is_array($contractorResult['data'] ?? null)
) {
    foreach ($contractorResult['data'] as $contractor) {
        $contractors[(int) $contractor['contractorId']] = $contractor;
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>My Complaints | aparcoCare+</title>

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


<!-- Main Content -->
<main class="dashboard-container">

    <!-- Page Hero -->
    <section class="dashboard-hero">

        <div class="hero-content">

            <div>

                <h1>My Complaints & Maintenance</h1>

                <p>
                    Track your complaints, maintenance jobs,
                    priorities and scheduled deadlines.
                </p>

                <a href="create.php" class="btn btn-primary">
                    + Submit Complaint
                </a>

            </div>

        </div>

    </section>


    <?php if ($loadError): ?>

        <section class="dashboard-section">

            <h2>Unable to load complaints</h2>

            <p>
                Please refresh the page or try again later.
            </p>

        </section>

    <?php else: ?>


        <!-- Complaint Statistics Chart -->
        <section class="dashboard-section">

            <div class="section-heading">
                <div>
                    <h2>Complaint Statistics</h2>
                </div>
            </div>

            <canvas
                id="complaintStatusChart"
                width="900"
                height="320"
                aria-label="Chart showing total, submitted, progressing and fixed complaints"
                role="img"
            ></canvas>

        </section>


        <!-- Complaint History -->
        <section class="dashboard-section">

            <div class="section-heading">
                <div>
                    <h2>Complaint History</h2>
                </div>
            </div>


            <?php if ($taskLoadError): ?>

                <p>
                    Maintenance information could not be loaded.
                    Your complaint history is still available.
                </p>

            <?php endif; ?>


            <?php if (empty($complaints)): ?>

                <div class="empty-state">

                    <h3>No complaints yet</h3>

                    <p>
                        Your submitted complaints will appear here.
                    </p>

                    <a href="create.php" class="btn btn-primary">
                        Submit Your First Complaint
                    </a>

                </div>

            <?php else: ?>

                <div class="table-container">

                    <table>

                        <thead>
                            <tr>
                                <th>Complaint</th>
                                <th>Category</th>
                                <th>Urgency</th>
                                <th>Priority</th>
                                <th>Status</th>
                                <th>Date Submitted</th>
                                <th>Maintenance Details</th>
                            </tr>
                        </thead>

                        <tbody>

                        <?php foreach ($complaints as $complaint): ?>

                            <?php

                            $complaintId = (int) ($complaint['complaintId'] ?? 0);

                            $status = $complaint['complaintStatus'] ?? 'Submitted';
                            $priority = $complaint['priorityAssigned'] ?? 'Medium';

                            $categoryData = $complaint['complaint_category'] ?? [];
                            $categoryName = $categoryData['categoryName'] ?? 'Unknown';

                            $tasks = $maintenanceTasks[$complaintId] ?? [];

                            ?>

                            <tr>

                                <td>

                                    <strong>
                                        ID:
                                        <?= $complaintId ?>

                                        <?= escapeHtml($complaint['title'] ?? '') ?>
                                    </strong>

                                    <p>
                                        <?= nl2br(escapeHtml($complaint['description'] ?? '')) ?>
                                    </p>

                                    <?php if (!empty($complaint['resolutionNotes'])): ?>

                                        <p>
                                            <strong>Resolution Notes:</strong><br>
                                            <?= nl2br(escapeHtml($complaint['resolutionNotes'])) ?>
                                        </p>

                                    <?php endif; ?>

                                </td>


                                <td>
                                    <?= escapeHtml($categoryName) ?>
                                </td>


                                <td>
                                    <?= escapeHtml($complaint['urgencyRequested'] ?? '-') ?>
                                </td>


                                <td>
                                    <?= escapeHtml($priority) ?>
                                </td>


                                <td>
                                    <?= escapeHtml($status) ?>
                                </td>


                                <td>
                                    <?= escapeHtml(
                                        formatDate($complaint['createdTime'] ?? '')
                                    ) ?>
                                </td>


                                <td>

                                    <?php if (empty($tasks)): ?>

                                        <span>Not scheduled yet</span>

                                    <?php else: ?>

                                        <?php foreach ($tasks as $task): ?>

                                            <?php

                                            $assignedStaffId = $task['assignedTo'] ?? null;

                                            $assignedStaffName = $assignedStaffId !== null
                                                ? ($staffNames[(int) $assignedStaffId] ?? null)
                                                : null;

                                            $assignedContractorId = $task['contractorId'] ?? null;

                                            $assignedContractor = $assignedContractorId !== null
                                                ? ($contractors[(int) $assignedContractorId] ?? null)
                                                : null;

                                            ?>

                                            <div>

                                                <strong>
                                                    <?= escapeHtml(
                                                        !empty($task['taskTitle'])
                                                            ? $task['taskTitle']
                                                            : 'Maintenance Task ' . ($task['taskId'] ?? '')
                                                    ) ?>
                                                </strong>


                                                <?php if (!empty($task['taskDescription'])): ?>

                                                    <p>
                                                        <?= nl2br(
                                                            escapeHtml($task['taskDescription'])
                                                        ) ?>
                                                    </p>

                                                <?php endif; ?>


                                                <p>
                                                    <strong>Status:</strong>
                                                    <?= escapeHtml($task['taskStatus'] ?? '-') ?>
                                                </p>


                                                <p>
                                                    <strong>Priority:</strong>
                                                    <?= escapeHtml($task['taskPriority'] ?? '-') ?>
                                                </p>


                                                <p>
                                                    <strong>Deadline:</strong>
                                                    <?= escapeHtml(
                                                        formatDate($task['deadline'] ?? '')
                                                    ) ?>
                                                </p>


                                                <p>
                                                    <strong>Assigned Staff:</strong>

                                                    <?php if ($assignedStaffName !== null): ?>

                                                        <?= escapeHtml($assignedStaffName) ?>

                                                    <?php else: ?>

                                                        Not assigned yet

                                                    <?php endif; ?>

                                                </p>


                                                <p>
                                                    <strong>Assigned Contractor:</strong>

                                                    <?php if ($assignedContractor !== null): ?>

                                                        <?= escapeHtml(
                                                            $assignedContractor['contractorName']
                                                        ) ?>

                                                        <?php if (
                                                            ($assignedContractor['contractorStatus'] ?? '')
                                                            === 'Inactive'
                                                        ): ?>

                                                            (Inactive)

                                                        <?php endif; ?>

                                                    <?php else: ?>

                                                        Not assigned yet

                                                    <?php endif; ?>

                                                </p>

                                            </div>

                                        <?php endforeach; ?>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</main>


<!-- Footer -->
<footer class="site-footer">

    <p>
        &copy; <?= date('Y') ?> aparcoCare+. All rights reserved.
    </p>

</footer>


<!-- Navigation and Chart -->
<script>

// Navigation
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


// Complaint Statistics Chart
const complaintChartElement = document.getElementById('complaintStatusChart');

if (complaintChartElement && typeof Chart !== 'undefined') {

    new Chart(complaintChartElement, {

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
                    '#AEB5AE',
                    '#DC3545',
                    '#F0C84B',
                    '#82977C'
                ],

                borderColor: [
                    '#8D968D',
                    '#DC3545',
                    '#D6AD32',
                    '#354B38'
                ],

                borderWidth: 1,

                borderRadius: 7,

                maxBarThickness: 75

            }]

        },

        options: {

            responsive: true,

            maintainAspectRatio: true,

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
                        precision: 0
                    },

                    title: {
                        display: true,
                        text: 'Number of Complaints'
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
</script>
</body>
</html>