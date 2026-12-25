
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

$result = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId,username,email,phoneNumber,role,unitId,accountStatus,createdAt&order=userId.desc'
);

$users = [];

if ($result['success'] && is_array($result['data'])) {
    $users = $result['data'];
}

$unitResult = supabaseRequest(
    'GET',
    'unit',
    null,
    '?select=unitId,unitNumber,occupancyStatus'
);

$unitsById = [];

if ($unitResult['success'] && is_array($unitResult['data'])) {
    foreach ($unitResult['data'] as $unit) {
        $unitsById[(string) $unit['unitId']] = $unit;
    }
}

function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function formatDate($value): string
{
    if (empty($value)) {
        return '—';
    }

    try {
        return (new DateTime($value))->format('d M Y, H:i');
    } catch (Exception $e) {
        return (string) $value;
    }
}

function statusClass($status): string
{
    $status = strtolower(trim((string) $status));

    if (in_array($status, ['active', 'occupied', 'resolved', 'available'], true)) {
        return 'status status-active';
    }

    if (in_array($status, ['pending', 'under maintenance'], true)) {
        return 'status status-pending';
    }

    if (in_array($status, ['inactive', 'vacant', 'unoccupied'], true)) {
        return 'status status-inactive';
    }

    return 'status';
}

$successMessage = $_SESSION['user_management_success'] ?? '';
$errorMessage = $_SESSION['user_management_error'] ?? '';

unset(
    $_SESSION['user_management_success'],
    $_SESSION['user_management_error']
);

$activeCount = 0;
$inactiveCount = 0;
$adminCount = 0;

foreach ($users as $user) {
    if (strtolower((string) ($user['accountStatus'] ?? '')) === 'active') {
        $activeCount++;
    } else {
        $inactiveCount++;
    }

    if (strtolower((string) ($user['role'] ?? '')) === 'admin') {
        $adminCount++;
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>User Management | aparcoCare+</title>

    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=3">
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
            aria-controls="navMenu"
        >
            ☰
        </button>

        <nav class="nav-menu" id="navMenu">
            <a href="../dashboard.php" class="nav-link">Home</a>

            <a href="../profile.php" class="nav-link">Profile</a>

            <a href="../../chat/index.php" class="nav-link">Chat</a>

            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>
        </nav>

    </div>
</header>

<main class="users-page">

    <!-- Page heading and actions -->
    <section class="users-heading">

        <div class="users-heading-title">
            <h1>User Management</h1>

            <p>
                Manage registered aparcoCare+ accounts, resident details,
                account status, and residential unit assignments.
            </p>
        </div>

        <div class="users-heading-actions">
            <a href="../units/create.php" class="btn btn-secondary">
                + Create Unit
            </a>

            <a href="create.php" class="btn btn-primary">
                + Create User
            </a>
        </div>

    </section>

    <!-- Success message -->
    <?php if ($successMessage !== ''): ?>
        <div class="users-alert users-alert-success" role="status">
            <?= escapeHtml($successMessage) ?>
        </div>
    <?php endif; ?>

    <!-- Error message -->
    <?php if ($errorMessage !== ''): ?>
        <div class="users-alert users-alert-error" role="alert">
            <?= escapeHtml($errorMessage) ?>
        </div>
    <?php endif; ?>

    <?php if (!$result['success']): ?>

        <section class="users-panel">
            <div class="users-empty">
                <strong>Unable to load user accounts</strong>

                Please try refreshing the page.

                <p class="users-error-detail">
                    HTTP status:
                    <?= escapeHtml($result['status'] ?? 'Unknown') ?>
                </p>
            </div>
        </section>

    <?php else: ?>

        <!-- Account statistics graph -->
        <?php
            $totalCount = count($users);

            $activeBarWidth = $totalCount > 0
                ? ($activeCount / $totalCount) * 100
                : 0;

            $adminBarWidth = $totalCount > 0
                ? ($adminCount / $totalCount) * 100
                : 0;
        ?>

       
    <!-- Account Statistics Graph -->
        <section class="statistics-chart-card">

        <div class="statistics-chart-heading">
            <h2>Account Statistics</h2>
            <p>Overview of registered user accounts</p>
        </div>

         <div class="statistics-chart-container">
             <canvas id="accountStatisticsChart"></canvas>
         </div>

        </section>
        

            <?php if (count($users) > 0): ?>

                <!-- Search and filters -->
                <div class="users-filters">

                    <input
                        type="search"
                        id="userSearch"
                        placeholder="Search username, email, phone or unit..."
                        aria-label="Search user accounts"
                    >

                    <select id="roleFilter" aria-label="Filter by role">
                        <option value="">All roles</option>
                        <option value="admin">Admin</option>
                        <option value="resident">Resident</option>
                    </select>

                    <select
                        id="statusFilter"
                        aria-label="Filter by account status"
                    >
                        <option value="">All account statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>

                </div>

                <!-- User table -->
                <div class="users-table-wrap">

                    <table class="users-table">

                        <thead>
                            <tr>
                                <th>ID</th>
                                <th>User</th>
                                <th>Contact</th>
                                <th>Role</th>
                                <th>Unit</th>
                                <th>Occupancy</th>
                                <th>Account Status</th>
                                <th>Created</th>
                                <th>Actions</th>
                            </tr>
                        </thead>

                        <tbody id="usersTableBody">

                            <?php foreach ($users as $user): ?>

                                <?php
                                $unitId = $user['unitId'] ?? null;

                                $unit = ($unitId !== null)
                                    ? ($unitsById[(string) $unitId] ?? null)
                                    : null;

                                $unitNumber = $unit !== null
                                    ? $unit['unitNumber']
                                    : (
                                        $unitId === null
                                            ? 'Not assigned'
                                            : 'Unit not found'
                                    );

                                $accountStatus = (string) (
                                    $user['accountStatus'] ?? ''
                                );

                                $confirmationMessage =
                                    "Are you sure you want to permanently delete this account?\n\n"
                                    . "Username: " . ($user['username'] ?? '') . "\n"
                                    . "Role: " . ($user['role'] ?? '') . "\n"
                                    . "Unit: " . $unitNumber . "\n\n"
                                    . "This action cannot be undone.";
                                ?>

                                <tr
                                    data-search="<?= escapeHtml(
                                        implode(' ', [
                                            $user['userId'] ?? '',
                                            $user['username'] ?? '',
                                            $user['email'] ?? '',
                                            $user['phoneNumber'] ?? '',
                                            $user['role'] ?? '',
                                            $unitNumber,
                                            $accountStatus,
                                            $unit['occupancyStatus'] ?? ''
                                        ])
                                    ) ?>"
                                    data-role="<?= escapeHtml(
                                        strtolower($user['role'] ?? '')
                                    ) ?>"
                                    data-status="<?= escapeHtml(
                                        strtolower($accountStatus)
                                    ) ?>"
                                >

                                    <td>
                                        <?= escapeHtml($user['userId']) ?>
                                    </td>

                                    <td>
                                        <span class="user-name">
                                            <?= escapeHtml($user['username']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <div>
                                            <?= escapeHtml($user['email']) ?>
                                        </div>

                                        <div class="user-id">
                                            <?= escapeHtml(
                                                $user['phoneNumber'] ?? '—'
                                            ) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="role-label">
                                            <?= escapeHtml($user['role']) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= escapeHtml($unitNumber) ?>
                                    </td>

                                    <td>
                                        <?php if ($unit !== null): ?>
                                            <span class="<?= statusClass(
                                                $unit['occupancyStatus'] ?? ''
                                            ) ?>">
                                                <?= escapeHtml(
                                                    $unit['occupancyStatus'] ?? '—'
                                                ) ?>
                                            </span>
                                        <?php else: ?>
                                            —
                                        <?php endif; ?>
                                    </td>

                                    <td>
                                        <span class="<?= statusClass($accountStatus) ?>">
                                            <?= escapeHtml(
                                                $accountStatus ?: 'Unknown'
                                            ) ?>
                                        </span>
                                    </td>

                                    <td>
                                        <?= escapeHtml(
                                            formatDate($user['createdAt'] ?? '')
                                        ) ?>
                                    </td>

                                    <td>
                                        <div class="users-actions">

                                            <a href="edit.php?id=<?= urlencode(
                                                (string) $user['userId']
                                            ) ?>">
                                                Edit
                                            </a>

                                            <form
                                                method="POST"
                                                action="delete.php"
                                                class="delete-form"
                                                onsubmit="return confirmDeleteUser(this);"
                                            >   
                                                <input
                                                    type="hidden"
                                                    name="csrf_token"
                                                    value="<?= htmlspecialchars($_SESSION['csrf_token'], ENT_QUOTES, 'UTF-8') ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="userId"
                                                    value="<?= htmlspecialchars($user['userId'], ENT_QUOTES, 'UTF-8') ?>"
                                                >
                                                <button type="submit" class="btn-delete">
                                                    Delete
                                                </button>
                                            </form>

                                        </div>
                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>
                    </table>

                </div>

                <div class="users-empty" id="noFilteredUsers" hidden>
                    <strong>No matching accounts</strong>
                    Try changing your search or filter.
                </div>

            <?php else: ?>

                <div class="users-empty">
                    <strong>No user accounts yet</strong>

                    Create a new user account to get started.

                    <p>
                        <a href="create.php" class="btn btn-primary">
                            + Create New User
                        </a>
                    </p>
                </div>

            <?php endif; ?>

        </section>

    <?php endif; ?>

</main>

<footer class="site-footer">
    &copy; <?= date('Y') ?> aparcoCare+ Residential Management System
</footer>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // Navigation menu
    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (menuToggle && navMenu) {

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

    }

    // User search and filters
    const searchInput = document.getElementById('userSearch');
    const roleFilter = document.getElementById('roleFilter');
    const statusFilter = document.getElementById('statusFilter');
    const tableBody = document.getElementById('usersTableBody');
    const usersCount = document.getElementById('usersCount');
    const noFilteredUsers = document.getElementById('noFilteredUsers');

    if (!searchInput || !roleFilter || !statusFilter || !tableBody) {
        return;
    }

    function filterUsers() {

        const search = searchInput.value.trim().toLowerCase();
        const role = roleFilter.value.toLowerCase();
        const status = statusFilter.value.toLowerCase();

        const rows = tableBody.querySelectorAll('tr');

        let visibleCount = 0;

        rows.forEach(function (row) {

            const matchesSearch =
                (row.dataset.search || '').toLowerCase().includes(search);

            const matchesRole =
                !role || row.dataset.role === role;

            const matchesStatus =
                !status || row.dataset.status === status;

            const visible =
                matchesSearch && matchesRole && matchesStatus;

            row.hidden = !visible;

            if (visible) {
                visibleCount++;
            }

        });

        if (usersCount) {
            usersCount.textContent =
                visibleCount +
                (visibleCount === 1 ? ' account' : ' accounts');
        }

        if (noFilteredUsers) {
            noFilteredUsers.hidden = visibleCount !== 0;
        }

    }

    searchInput.addEventListener('input', filterUsers);
    roleFilter.addEventListener('change', filterUsers);
    statusFilter.addEventListener('change', filterUsers);

});
</script>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const chartElement = document.getElementById('accountStatisticsChart');

    if (chartElement) {

        new Chart(chartElement, {
            type: 'bar',

            data: {
                labels: [
                    'Total Accounts',
                    'Active Accounts',
                    'Admin Accounts'
                ],

                datasets: [{
                    data: [
                        <?= count($users) ?>,
                        <?= $activeCount ?>,
                        <?= $adminCount ?>
                    ],

                    backgroundColor: [
                        '#4B8FE8',
                        '#55A878',
                        '#E9B949'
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
                            precision: 0,
                            stepSize: 1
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
    }
});
</script>
<script>
function confirmDeleteUser(form) {
    const userId = form.querySelector('[name="userId"]').value;

    return confirm(
        'Are you sure you want to delete this user?\n\n' +
        'This action cannot be undone.'
    );
}
</script>
</body>
</html>