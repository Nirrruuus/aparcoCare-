
<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../config/supabase.php';

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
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

    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=7">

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
                Log Out, <?= $username ?>
            </a>

             <a
                href="alerts/index.php"
                class="nav-link"
                title="Operational Alerts"
                aria-label="Operational Alerts"
            >
                &#9888;
            </a>

             <a
                href="news/index.php"
                class="nav-link"
                title="News Board"
                aria-label="News Board"
            >
                &#128680;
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

    const chartElement = document.getElementById('systemStatisticsChart');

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
</body>
</html>