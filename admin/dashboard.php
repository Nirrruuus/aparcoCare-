<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../config/supabase.php';

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

// Identify the current admin for notification storage.
$notificationAdminId = (string) (
    $_SESSION['user_id'] ??
    $_SESSION['username'] ??
    'admin'
);

// Get total user accounts
$usersResult = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId'
);

$totalUsers = (
    isset($usersResult['success'], $usersResult['data']) &&
    $usersResult['success'] &&
    is_array($usersResult['data'])
)
    ? count($usersResult['data'])
    : '—';

// Get total residential units
$unitsResult = supabaseRequest(
    'GET',
    'unit',
    null,
    '?select=unitId'
);

$totalUnits = (
    isset($unitsResult['success'], $unitsResult['data']) &&
    $unitsResult['success'] &&
    is_array($unitsResult['data'])
)
    ? count($unitsResult['data'])
    : '—';

// Get open complaints: Submitted or Progressing
$complaintsResult = supabaseRequest(
    'GET',
    'complaint',
    null,
    '?select=complaintId&complaintStatus=in.(Submitted,Progressing)'
);

$openComplaints = (
    isset($complaintsResult['success'], $complaintsResult['data']) &&
    $complaintsResult['success'] &&
    is_array($complaintsResult['data'])
)
    ? count($complaintsResult['data'])
    : '—';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Admin Dashboard | aparcoCare+</title>

    <link rel="stylesheet" href="/assets/css/style.css?v=9">

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
</head>

<body>

<!-- Navigation -->
<header class="topbar">

    <div class="nav-container">

        <a href="dashboard.php" class="brand">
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

            <a href="dashboard.php" class="nav-link active">
                Home
            </a>

            <a href="profile.php" class="nav-link">
                Profile
            </a>

            <a href="../chat/index.php" class="nav-link">
                Chat
            </a>

            <a href="../auth/logout.php" class="nav-link">
                Logout, <?= $username ?>
            </a>


            <!-- Operational Alert Notifications -->
            <a
                href="alerts/index.php"
                class="nav-link complaint-notification-link"
                id="operationalAlertLink"
                title="Operational Alerts"
                aria-label="Operational Alerts"
            >

                <span class="notification-bell">
                    &#9888;
                </span>

                <span
                    class="notification-badge"
                    id="operationalAlertBadge"
                    hidden
                >0</span>

            </a>


            <a
                href="news/index.php"
                class="nav-link"
                title="News Board"
                aria-label="News Board"
            >
                &#128680;
            </a>


            <!-- New Complaint Notifications -->
            <a
                href="complaints/index.php"
                class="nav-link complaint-notification-link"
                id="complaintNotificationLink"
                title="New Complaint Notifications"
                aria-label="New Complaint Notifications"
            >

                <span class="notification-bell">&#128276;</span>

                <span
                    class="notification-badge"
                    id="complaintNotificationBadge"
                    hidden
                >0</span>

            </a>

        </nav>

    </div>

</header>


<!-- Dashboard Hero -->
<section class="dashboard-image-hero">

    <div class="dashboard-image-overlay"></div>

    <div class="dashboard-image-content">

        <h1>Admin Dashboard</h1>

        <p>
            Organize, manage, and care with aparcoCare+
        </p>

    </div>

</section>


<!-- Dashboard Notification Stack -->
<div class="dashboard-notification-stack">


    <!-- Operational Alert Notification -->
    <div
        class="complaint-notification-toast operational-alert-toast"
        id="operationalAlertToast"
        role="status"
        aria-live="polite"
        hidden
    >

        <div class="complaint-notification-icon operational-alert-icon">

            &#9888;

        </div>

        <div class="complaint-notification-message">

            <strong id="operationalAlertTitle">
                Pending operational alerts
            </strong>

            <p id="operationalAlertDescription">
                Action is required from management.
            </p>

            <ul
                class="operational-alert-summary"
                id="operationalAlertSummary"
            ></ul>

            <a href="alerts/index.php?status=Pending">

                View Operational Alerts

            </a>

        </div>

    </div>


    <!-- Live Complaint Notification -->
    <div
        class="complaint-notification-toast"
        id="complaintNotificationToast"
        role="status"
        aria-live="polite"
        hidden
    >

        <div class="complaint-notification-icon">
            &#128276;
        </div>

        <div class="complaint-notification-message">

            <strong id="complaintNotificationTitle">
                New complaint received
            </strong>

            <p id="complaintNotificationTime"></p>

            <a
                href="complaints/index.php"
                id="viewComplaintNotification"
            >
                View Complaints
            </a>

        </div>

        <button
            type="button"
            class="complaint-notification-close"
            id="closeComplaintNotification"
            aria-label="Close notification"
        >
            &times;
        </button>

    </div>

</div>


<main class="dashboard-container admin-dashboard-container">

    <div class="admin-dashboard-layout">

        <!-- LEFT SIDE: System Statistics Chart -->
        <section class="dashboard-section admin-statistics-section">

            <h2>System Statistics</h2>

            <div class="statistics-chart-container">

                <canvas id="systemStatisticsChart"></canvas>

            </div>

        </section>


        <!-- RIGHT SIDE: Admin Actions -->
        <div class="actions-grid">

            <!-- Manage Users and Units -->
            <article class="action-card">

                <div class="action-card-content">

                    <h3>Manage Users and Units</h3>

                    <p>
                        Manage user accounts and residential units.
                    </p>

                </div>

                <a href="users/index.php" class="action-button">

                    Manage Users and Units

                </a>

            </article>


            <!-- Complaints and Maintenance -->
            <article class="action-card">

                <div class="action-card-content">

                    <h3>Complaints and Maintenance</h3>

                    <p>
                        Manage complaints, maintenance requests,
                        and tasks.
                    </p>

                </div>

                <a href="complaints_maintenance.php" class="action-button">

                    View Complaints and Maintenance

                </a>

            </article>


            <!-- Contractor Management -->
            <article class="action-card">

                <div class="action-card-content">

                    <h3>Contractor Management</h3>

                    <p>
                        Manage contractor details and service categories.
                    </p>

                </div>

                <a href="contractors/index.php" class="action-button">

                    Manage Contractors

                </a>

            </article>


            <!-- Equipment and Infrastructure Inventory -->
            <article class="action-card">

                <div class="action-card-content">

                    <h3>Equipment &amp; Infrastructure Inventory</h3>

                    <p>
                        Manage residential assets, equipment details,
                        service history, and upcoming maintenance dates.
                    </p>

                </div>

                <a href="assets/index.php" class="action-button">

                    Manage Asset Inventory

                </a>

            </article>

        </div>

    </div>

</main>


<!-- Footer -->
<footer class="site-footer">

    &copy; <?= date('Y') ?> aparcoCare+ Residential Management System

</footer>


<!-- Responsive Navigation -->
<script>
document.addEventListener('DOMContentLoaded', function () {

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


<!-- System Statistics Chart -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    const chartElement = document.getElementById(
        'systemStatisticsChart'
    );

    if (!chartElement || typeof Chart === 'undefined') {
        return;
    }

    new Chart(chartElement, {

        type: 'bar',

        data: {

            labels: [
                'Total Users',
                'Total Units',
                'Open Complaints'
            ],

            datasets: [{

                label: 'System Statistics',

                data: [
                    <?= is_numeric($totalUsers) ? (int)$totalUsers : 0 ?>,
                    <?= is_numeric($totalUnits) ? (int)$totalUnits : 0 ?>,
                    <?= is_numeric($openComplaints) ? (int)$openComplaints : 0 ?>
                ],

                backgroundColor: [
                    '#829681',
                    '#A8B9A3',
                    '#536B57'
                ],

                borderRadius: 8,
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
                }

            },

            scales: {

                y: {

                    beginAtZero: true,

                    ticks: {
                        precision: 0
                    },

                    grid: {
                        color: '#E8EDE7'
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

});
</script>


<!-- Live Complaint Notification -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    const notificationUrl = 'complaint_notifications.php';

    const adminId = <?= json_encode(
        $notificationAdminId,
        JSON_HEX_TAG |
        JSON_HEX_AMP |
        JSON_HEX_APOS |
        JSON_HEX_QUOT
    ) ?>;


    /*
    |--------------------------------------------------------------------------
    | Persistent notification storage
    |--------------------------------------------------------------------------
    */

    const storageKey =
        'aparcoCare.complaintNotifications.v2.' + adminId;

    const badge = document.getElementById(
        'complaintNotificationBadge'
    );

    const toast = document.getElementById(
        'complaintNotificationToast'
    );

    const notificationTitle = document.getElementById(
        'complaintNotificationTitle'
    );

    const notificationTime = document.getElementById(
        'complaintNotificationTime'
    );

    const closeButton = document.getElementById(
        'closeComplaintNotification'
    );

    const notificationLink = document.getElementById(
        'complaintNotificationLink'
    );

    const viewNotificationLink = document.getElementById(
        'viewComplaintNotification'
    );

    if (
        !badge ||
        !toast ||
        !notificationTitle ||
        !notificationTime ||
        !closeButton ||
        !notificationLink ||
        !viewNotificationLink
    ) {
        return;
    }

    let lastAcknowledgedTime = null;
    let lastCheckedTime = null;

    let notificationCount = 0;
    let toastTimeout = null;
    let hideTimeout = null;
    let requestInProgress = false;

    // Prevent repeated popups for the same complaint.
    const seenComplaintIds = new Set();


    /*
    |--------------------------------------------------------------------------
    | Validate notification timestamp
    |--------------------------------------------------------------------------
    */

    function isValidTimestamp(value) {

        return (
            typeof value === 'string' &&
            /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\.\d{6}Z$/.test(value) &&
            !Number.isNaN(Date.parse(value))
        );

    }


    /*
    |--------------------------------------------------------------------------
    | Retrieve saved notification timestamp
    |--------------------------------------------------------------------------
    */

    function getLastAcknowledgedTime() {

        try {

            const savedTime = localStorage.getItem(storageKey);

            if (
                isValidTimestamp(savedTime) &&
                (
                    lastAcknowledgedTime === null ||
                    savedTime > lastAcknowledgedTime
                )
            ) {

                lastAcknowledgedTime = savedTime;

            }

        } catch (error) {

            console.warn(
                'Unable to access notification storage.',
                error
            );

        }

        return lastAcknowledgedTime;

    }


    /*
    |--------------------------------------------------------------------------
    | Save notification timestamp
    |--------------------------------------------------------------------------
    */

    function saveLastAcknowledgedTime(timestamp) {

        if (!isValidTimestamp(timestamp)) {
            return;
        }

        const existingTime = getLastAcknowledgedTime();

        if (
            existingTime !== null &&
            existingTime >= timestamp
        ) {
            return;
        }

        lastAcknowledgedTime = timestamp;

        try {

            localStorage.setItem(
                storageKey,
                timestamp
            );

        } catch (error) {

            console.warn(
                'Unable to save notification timestamp.',
                error
            );

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Format notification time
    |--------------------------------------------------------------------------
    */

    function formatMalaysiaTime(dateValue) {

        const date = new Date(dateValue);

        if (Number.isNaN(date.getTime())) {
            return 'Time unavailable';
        }

        return date.toLocaleString('en-MY', {

            day: 'numeric',
            month: 'short',
            year: 'numeric',

            hour: 'numeric',
            minute: '2-digit',
            hour12: true,

            timeZone: 'Asia/Kuala_Lumpur'

        });

    }


    /*
    |--------------------------------------------------------------------------
    | Update notification badge
    |--------------------------------------------------------------------------
    */

    function updateNotificationBadge(count) {

        notificationCount = count;

        badge.textContent = notificationCount > 99
            ? '99+'
            : String(notificationCount);

        badge.hidden = notificationCount === 0;

    }


    /*
    |--------------------------------------------------------------------------
    | Hide notification popup
    |--------------------------------------------------------------------------
    */

    function hideNotification() {

        if (toastTimeout !== null) {

            clearTimeout(toastTimeout);
            toastTimeout = null;

        }

        if (hideTimeout !== null) {

            clearTimeout(hideTimeout);

        }

        toast.classList.remove('notification-show');

        hideTimeout = setTimeout(function () {

            toast.hidden = true;

            hideTimeout = null;

        }, 300);

    }


    /*
    |--------------------------------------------------------------------------
    | Show notification popup
    |--------------------------------------------------------------------------
    */

    function showNotification(newComplaints) {

        const count = newComplaints.length;

        if (count === 0) {
            return;
        }

        const latestComplaint = newComplaints[
            newComplaints.length - 1
        ];

        const time = formatMalaysiaTime(
            latestComplaint.createdTime
        );

        notificationTitle.textContent =
            'New (' + count + ') complaint' +
            (count === 1 ? '' : 's') +
            ' received';

        notificationTime.textContent =
            (count === 1 ? 'Received: ' : 'Latest received: ') +
            time;

        if (hideTimeout !== null) {

            clearTimeout(hideTimeout);
            hideTimeout = null;

        }

        if (toastTimeout !== null) {

            clearTimeout(toastTimeout);

        }

        toast.hidden = false;

        toast.classList.remove('notification-show');

        requestAnimationFrame(function () {

            toast.classList.add('notification-show');

        });

        toastTimeout = setTimeout(function () {

            hideNotification();

        }, 12000);

    }


    /*
    |--------------------------------------------------------------------------
    | Mark notifications as read
    |--------------------------------------------------------------------------
    */

    function markNotificationsAsRead() {

        if (lastCheckedTime !== null) {

            saveLastAcknowledgedTime(lastCheckedTime);

        }

        updateNotificationBadge(0);

        seenComplaintIds.clear();

        hideNotification();

    }


    /*
    |--------------------------------------------------------------------------
    | Retrieve new complaints
    |--------------------------------------------------------------------------
    */

    async function checkNewComplaints() {

        if (requestInProgress) {
            return;
        }

        requestInProgress = true;

        const since = getLastAcknowledgedTime();

        try {

            let requestUrl = notificationUrl;

            if (since !== null) {

                requestUrl +=
                    '?since=' + encodeURIComponent(since);

            }

            const response = await fetch(

                requestUrl,

                {

                    method: 'GET',

                    cache: 'no-store',

                    credentials: 'same-origin',

                    headers: {

                        'Accept': 'application/json'

                    }

                }

            );

            if (!response.ok) {

                throw new Error(
                    'Notification request failed.'
                );

            }

            const result = await response.json();

            if (
                !result.success ||
                !Array.isArray(result.notifications) ||
                !isValidTimestamp(result.checkedAt)
            ) {

                throw new Error(
                    'Invalid notification response.'
                );

            }

            // Ignore outdated responses from another tab.
            if (getLastAcknowledgedTime() !== since) {

                return;

            }

            lastCheckedTime = result.checkedAt;

            const unreadComplaints = new Map();
            const newComplaints = [];

            result.notifications.forEach(function (complaint) {

                const complaintId = String(
                    complaint.complaintId ?? ''
                );

                if (complaintId === '') {
                    return;
                }

                unreadComplaints.set(
                    complaintId,
                    complaint
                );

                if (!seenComplaintIds.has(complaintId)) {

                    seenComplaintIds.add(complaintId);

                    newComplaints.push(complaint);

                }

            });

            updateNotificationBadge(
                unreadComplaints.size
            );

            if (newComplaints.length > 0) {

                showNotification(newComplaints);

            }

            if (unreadComplaints.size === 0) {

                saveLastAcknowledgedTime(
                    lastCheckedTime
                );

                seenComplaintIds.clear();

                hideNotification();

            }

        } catch (error) {

            console.error(

                'Complaint notification error:',

                error

            );

        } finally {

            requestInProgress = false;

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Notification actions
    |--------------------------------------------------------------------------
    */

    closeButton.addEventListener('click', function () {

        hideNotification();

    });


    notificationLink.addEventListener('click', function () {

        markNotificationsAsRead();

    });


    viewNotificationLink.addEventListener('click', function () {

        markNotificationsAsRead();

    });


    /*
    |--------------------------------------------------------------------------
    | Check notifications when returning to the dashboard
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'visibilitychange',
        function () {

            if (!document.hidden) {

                checkNewComplaints();

            }

        }
    );


    window.addEventListener('storage', function (event) {

        if (event.key === storageKey) {

            checkNewComplaints();

        }

    });


    // First check and then repeat every 10 seconds.
    checkNewComplaints();

    setInterval(checkNewComplaints, 10000);

});
</script>


<!-- Operational Alert Notification -->
<script>
document.addEventListener('DOMContentLoaded', function () {

    const alertNotificationUrl =
        'operational_alert_notifications.php';

    const alertBadge = document.getElementById(
        'operationalAlertBadge'
    );

    const alertToast = document.getElementById(
        'operationalAlertToast'
    );

    const alertTitle = document.getElementById(
        'operationalAlertTitle'
    );

    const alertSummary = document.getElementById(
        'operationalAlertSummary'
    );

    const alertLink = document.getElementById(
        'operationalAlertLink'
    );

    if (
        !alertBadge ||
        !alertToast ||
        !alertTitle ||
        !alertSummary ||
        !alertLink
    ) {
        return;
    }

    let requestInProgress = false;

    let previousResult = null;


    /*
    |--------------------------------------------------------------------------
    | Update operational alert notification
    |--------------------------------------------------------------------------
    */

    function updateOperationalAlerts(result) {

        const totalPending = result.totalPending;

        const counts = result.counts;

        // Avoid updating the popup when nothing has changed.
        const currentResult = JSON.stringify({

            totalPending: totalPending,
            counts: counts

        });

        if (previousResult === currentResult) {
            return;
        }

        previousResult = currentResult;


        /*
        |--------------------------------------------------------------------------
        | Update notification badge
        |--------------------------------------------------------------------------
        */

        alertBadge.textContent = totalPending > 99
            ? '99+'
            : String(totalPending);

        alertBadge.hidden = totalPending === 0;

        alertLink.setAttribute(

            'aria-label',

            'Operational Alerts: ' +
            totalPending +
            ' pending'

        );


        /*
        |--------------------------------------------------------------------------
        | Hide notification when no pending alerts remain
        |--------------------------------------------------------------------------
        */

        if (totalPending === 0) {

            alertToast.classList.remove(
                'notification-show'
            );

            alertToast.hidden = true;

            alertSummary.replaceChildren();

            return;

        }


        /*
        |--------------------------------------------------------------------------
        | Display pending alerts
        |--------------------------------------------------------------------------
        */

        alertTitle.textContent =

            totalPending +
            ' pending operational alert' +
            (totalPending === 1 ? '' : 's');

        alertSummary.replaceChildren();

        const alertTypes = [

            'Overdue Maintenance',
            'Unresolved Complaint',
            'Upcoming Maintenance'

        ];

        alertTypes.forEach(function (alertType) {

            const count = Number(
                counts[alertType] ?? 0
            );

            if (count > 0) {

                const listItem = document.createElement(
                    'li'
                );

                listItem.textContent =

                    alertType +
                    ' (' + count + ')';

                alertSummary.appendChild(listItem);

            }

        });

        alertToast.hidden = false;

        requestAnimationFrame(function () {

            if (!alertToast.hidden) {

                alertToast.classList.add(
                    'notification-show'
                );

            }

        });

        // No automatic timeout or close button.
        // The notification remains until alerts are handled.

    }


    /*
    |--------------------------------------------------------------------------
    | Check pending operational alerts
    |--------------------------------------------------------------------------
    */

    async function checkOperationalAlerts() {

        if (requestInProgress) {
            return;
        }

        requestInProgress = true;

        try {

            const response = await fetch(

                alertNotificationUrl,

                {

                    method: 'GET',

                    cache: 'no-store',

                    credentials: 'same-origin',

                    headers: {

                        'Accept': 'application/json'

                    }

                }

            );

            if (!response.ok) {

                throw new Error(
                    'Unable to check operational alerts.'
                );

            }

            const result = await response.json();

            if (
                !result.success ||
                !Number.isInteger(result.totalPending) ||
                result.totalPending < 0 ||
                !result.counts ||
                typeof result.counts !== 'object'
            ) {

                throw new Error(
                    'Invalid operational alert response.'
                );

            }

            updateOperationalAlerts(result);

        } catch (error) {

            // Preserve existing warnings if the connection
            // fails instead of hiding unresolved alerts.
            console.error(

                'Operational alert notification error:',

                error

            );

        } finally {

            requestInProgress = false;

        }

    }


    /*
    |--------------------------------------------------------------------------
    | Refresh alerts when returning to the dashboard
    |--------------------------------------------------------------------------
    */

    document.addEventListener(
        'visibilitychange',
        function () {

            if (!document.hidden) {

                checkOperationalAlerts();

            }

        }
    );


    // Check immediately when the dashboard loads.
    checkOperationalAlerts();


    // Refresh operational alerts every 10 seconds.
    setInterval(checkOperationalAlerts, 10000);

});
</script>
</body>
</html>