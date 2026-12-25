<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);
require_once __DIR__ . '/../../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

date_default_timezone_set('Asia/Kuala_Lumpur');


function escapeHtml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function formatDate($value): string
{
    if (empty($value)) {
        return '—';
    }

    try {
        return (new DateTimeImmutable($value))
            ->setTimezone(new DateTimeZone('Asia/Kuala_Lumpur'))
            ->format('d M Y, h:i A');
    } catch (Exception $e) {
        return (string) $value;
    }
}

function cleanAlertText($text): string
{
    $text = (string) $text;

    return preg_replace(
        '/Complaint\s*#\s*(\d+)/i',
        'Complaint ID: $1',
        $text
    );
}

function getComplaintTitle($alert): string
{
    $title = trim((string) ($alert['alertTitle'] ?? ''));

    $title = preg_replace(
        '/^Unresolved Complaint\s*:\s*/i',
        '',
        $title
    );

    $title = cleanAlertText($title);

    return $title !== '' ? $title : '—';
}



if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

$message = '';
$error = '';


if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $error = 'Invalid request token. Please refresh the page.';
    } else {

        $alertId = filter_var(
            $_POST['alertId'] ?? null,
            FILTER_VALIDATE_INT
        );

        $action = $_POST['action'] ?? '';

        $allowedActions = [
            'dismiss' => 'Dismissed',
            'resolve' => 'Resolved',
            'expire' => 'Expired'
        ];

        if (!$alertId || !isset($allowedActions[$action])) {

            $error = 'Invalid alert action.';

        } else {

            $updateData = [
                'alertStatus' => $allowedActions[$action]
            ];

            if ($action === 'dismiss') {
                $updateData['dismissedAt'] = gmdate('Y-m-d\TH:i:s\Z');
            }

            $updateResult = supabaseRequest(
                'PATCH',
                'operational_alert',
                $updateData,
                '?alertId=eq.' . $alertId
            );

            if (
                !empty($updateResult['success']) &&
                isset($updateResult['status']) &&
                $updateResult['status'] >= 200 &&
                $updateResult['status'] < 300
            ) {
                $_SESSION['alert_flash_message'] =
                    'Alert updated successfully.';

                header('Location: index.php');
                exit;
            }

            $error = 'Unable to update the alert. Please try again.';
        }
    }
}


if (!empty($_SESSION['alert_flash_message'])) {
    $message = $_SESSION['alert_flash_message'];
    unset($_SESSION['alert_flash_message']);
}


$allowedTypes = [
    'Overdue Maintenance',
    'Unresolved Complaint',
    'Upcoming Maintenance'
];

$allowedStatuses = [
    'Pending',
    'Dismissed',
    'Resolved',
    'Expired'
];

$selectedType = $_GET['type'] ?? '';
$selectedStatus = $_GET['status'] ?? '';

if (!in_array($selectedType, $allowedTypes, true)) {
    $selectedType = '';
}

if (!in_array($selectedStatus, $allowedStatuses, true)) {
    $selectedStatus = '';
}


$result = supabaseRequest(
    'GET',
    'operational_alert',
    null,
    '?select=alertId,alertType,alertTitle,alertMessage,taskId,complaintId,alertStatus,scheduledFor,createdAt,dismissedAt&order=createdAt.desc'
);

$alerts = [];

if (
    !empty($result['success']) &&
    isset($result['data']) &&
    is_array($result['data'])
) {
    $alerts = $result['data'];
} else {
    $error = $error ?: 'Unable to load alerts. Please check your connection.';
}

$counts = [
    'Pending' => 0,
    'Dismissed' => 0,
    'Resolved' => 0,
    'Expired' => 0
];

foreach ($alerts as $alert) {

    $status = $alert['alertStatus'] ?? '';

    if (isset($counts[$status])) {
        $counts[$status]++;
    }
}

$filteredAlerts = array_filter(
    $alerts,
    function ($alert) use ($selectedType, $selectedStatus) {

        if (
            $selectedType !== '' &&
            ($alert['alertType'] ?? '') !== $selectedType
        ) {
            return false;
        }

        if (
            $selectedStatus !== '' &&
            ($alert['alertStatus'] ?? '') !== $selectedStatus
        ) {
            return false;
        }

        return true;
    }
);

$username = $_SESSION['username'] ?? 'Admin';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Operational Alerts | aparcoCare+</title>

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
                Log Out, <?= escapeHtml($username) ?>
            </a>

        </nav>

    </div>

</header>

<main class="page-container alerts-page">

    <!-- Page heading -->

    <div class="alerts-page-heading">

        <h1>Operational Alerts</h1>

        <p>
            Monitor maintenance reminders and unresolved complaints.
        </p>

    </div>

    <div class="alerts-toolbar">
        <a href="settings.php" class="alerts-btn">Alert Settings</a>
    </div>

    <!-- Success message -->

    <?php if ($message !== ''): ?>

        <p class="alert alert-success">
            <?= escapeHtml($message) ?>
        </p>

    <?php endif; ?>

    <!-- Error message -->

    <?php if ($error !== ''): ?>

        <p class="alert alert-error">
            <?= escapeHtml($error) ?>
        </p>

    <?php endif; ?>

    <!-- Alert statistics chart -->

    <section class="content-panel">

        <div class="section-heading">

            <h2>Alert Statistics</h2>

            <p>
                Overview of all operational alert statuses.
            </p>

        </div>

        <div class="alerts-chart-container">

            <canvas id="alertStatusChart"></canvas>

        </div>

    </section>

    <!-- Alert records -->

    <section class="content-panel">

        <div class="section-heading">

            <h2>Alert Records</h2>

            <p>
                All displayed timestamps use Malaysia Time (MYT).
            </p>

        </div>

        <!-- Filters -->

        <form
            method="GET"
            action="index.php"
            class="filter-form"
        >

            <div class="form-group">

                <label for="type">
                    Alert Type
                </label>

                <select name="type" id="type">

                    <option value="">
                        All Types
                    </option>

                    <?php foreach ($allowedTypes as $type): ?>

                        <option
                            value="<?= escapeHtml($type) ?>"
                            <?= $selectedType === $type ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($type) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="form-group">

                <label for="status">
                    Alert Status
                </label>

                <select name="status" id="status">

                    <option value="">
                        All Statuses
                    </option>

                    <?php foreach ($allowedStatuses as $status): ?>

                        <option
                            value="<?= escapeHtml($status) ?>"
                            <?= $selectedStatus === $status ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($status) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>

            <div class="filter-actions">

                <button type="submit" class="alerts-btn">
                    Apply Filters
                </button>

                <a href="index.php" class="alerts-btn">
                    Clear
                </a>

            </div>

        </form>

        <!-- Alert table -->

        <div class="table-responsive">

            <table class="data-table">

                <thead>

                    <tr>
                        <th>Alert Details</th>
                        <th>Type</th>
                        <th>ID</th>
                        <th>Created</th>
                        <th>Schedule</th>
                        <th>Status</th>
                        <th>Action</th>
                    </tr>

                </thead>

                <tbody>

                <?php if (empty($filteredAlerts)): ?>

                    <tr>

                        <td colspan="7" class="empty-state">
                            No alerts found.
                        </td>

                    </tr>

                <?php else: ?>

                    <?php foreach ($filteredAlerts as $alert): ?>

                        <?php

                        $alertId = (int) ($alert['alertId'] ?? 0);
                        $alertType = $alert['alertType'] ?? 'Unknown';
                        $alertStatus = $alert['alertStatus'] ?? 'Unknown';

                        $title = getComplaintTitle($alert);

                        $relatedIds = [];

                        if (!empty($alert['complaintId'])) {
                            $relatedIds[] =
                                'Complaint ID: ' .
                                (int) $alert['complaintId'];
                        }

                        if (!empty($alert['taskId'])) {
                            $relatedIds[] =
                                'Task ID: ' .
                                (int) $alert['taskId'];
                        }

                        $relatedRecord = !empty($relatedIds)
                            ? implode(' / ', $relatedIds)
                            : '—';

                        ?>

                        <tr>

                            <td>
                                <strong>Complaint:</strong>
                                <?= escapeHtml($title) ?>
                            </td>

                            <td>
                                <?= escapeHtml($alertType) ?>
                            </td>

                            <td>
                                <?= escapeHtml($relatedRecord) ?>
                            </td>

                            <td>
                                <?= escapeHtml(
                                    formatDate($alert['createdAt'] ?? null)
                                ) ?>
                            </td>

                            <td>
                                <?= escapeHtml(
                                    formatDate($alert['scheduledFor'] ?? null)
                                ) ?>
                            </td>

                            <td>

                                <span class="status-label status-<?= strtolower(
                                    preg_replace(
                                        '/[^a-zA-Z0-9]+/',
                                        '-',
                                        $alertStatus
                                    )
                                ) ?>">

                                    <?= escapeHtml($alertStatus) ?>

                                </span>

                            </td>

                            <td>

                                <?php if ($alertStatus === 'Pending'): ?>

                                    <div class="alert-actions">

                                        <!-- Resolve -->

                                        <form method="POST" action="index.php">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= escapeHtml($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="alertId"
                                                value="<?= $alertId ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="resolve"
                                            >

                                            <button type="submit" class="alerts-btn">
                                                Resolve
                                            </button>

                                        </form>

                                        <!-- Dismiss -->

                                        <form method="POST" action="index.php">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= escapeHtml($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="alertId"
                                                value="<?= $alertId ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="dismiss"
                                            >

                                            <button type="submit" class="alerts-btn">
                                                Dismiss
                                            </button>

                                        </form>

                                        <!-- Expire -->

                                        <form method="POST" action="index.php">

                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= escapeHtml($csrfToken) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="alertId"
                                                value="<?= $alertId ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="action"
                                                value="expire"
                                            >

                                            <button type="submit" class="alerts-btn">
                                                Expire
                                            </button>

                                        </form>

                                    </div>

                                <?php else: ?>

                                    <span>—</span>

                                <?php endif; ?>

                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

</main>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Alert statistics chart

    const chartCanvas = document.getElementById('alertStatusChart');

    if (chartCanvas) {

        new Chart(chartCanvas, {

            type: 'bar',

            data: {

                labels: [
                    'Pending',
                    'Dismissed',
                    'Resolved',
                    'Expired'
                ],

                datasets: [{

                    label: 'Number of Alerts',

                    data: [
                        <?= (int) $counts['Pending'] ?>,
                        <?= (int) $counts['Dismissed'] ?>,
                        <?= (int) $counts['Resolved'] ?>,
                        <?= (int) $counts['Expired'] ?>
                    ],

                    backgroundColor: [
                        '#dc3545',
                        '#9e9e9e',
                        '#4caf50',
                        '#f4c542'
                    ],

                    borderRadius: 7,
                    maxBarThickness: 65

                }]

            },

            options: {

                responsive: true,
                maintainAspectRatio: false,

                plugins: {

                    legend: {
                        display: false
                    }

                },

                scales: {

                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }

                }

            }

        });

    }

    // Mobile navigation

    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (menuToggle && navMenu) {

        menuToggle.addEventListener('click', function () {

            const isActive = navMenu.classList.toggle('active');

            menuToggle.setAttribute(
                'aria-expanded',
                String(isActive)
            );

        });

        navMenu.querySelectorAll('a').forEach(function (link) {

            link.addEventListener('click', function () {

                navMenu.classList.remove('active');

                menuToggle.setAttribute('aria-expanded', 'false');

            });

        });

        window.addEventListener('resize', function () {

            if (window.innerWidth > 760) {

                navMenu.classList.remove('active');

                menuToggle.setAttribute('aria-expanded', 'false');

            }

        });

    }

});
</script>
</body>
</html>