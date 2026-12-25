
<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['admin']);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$navUsername = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Complaints and Maintenance | aparcoCare+</title>

    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=2">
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
            <a href="dashboard.php" class="nav-link active">Home</a>
            <a href="profile.php" class="nav-link">Profile</a>
            <a href="../chat/index.php" class="nav-link">Chat</a>
            <a href="../auth/logout.php" class="nav-link">
                Log Out, <?= $navUsername ?>
            </a>
        </nav>

    </div>
</header>

<!-- Hero Section -->
<section class="complaint-dashboard-hero">

    <div class="complaint-hero-overlay"></div>

    <div class="complaint-hero-content">

        <span class="complaint-hero-label">
            ADMINISTRATION
        </span>

        <h1>Complaints & Maintenance</h1>

        <p>
            Keep track of resident complaints and maintenance activities
            in one place.
        </p>
    </div>
</section>

<!-- Main Content -->
<main class="complaint-management-container">

    <section class="complaint-management-section">
        <div class="complaint-management-grid">

            <!-- Complaints Card -->
            <article class="complaint-management-card">
                <div class="complaint-card-content">

                    <h3>Manage Complaints</h3>

                    <p>
                        Review resident complaints, check requested urgency,
                        manage priorities, and update complaint status.
                    </p>

                </div>

                <div class="complaint-card-footer">

                    <a
                        href="complaints/index.php"
                        class="complaint-management-button"
                    >
                        View Complaints
                        <span aria-hidden="true"></span>
                    </a>

                </div>

            </article>

            <!-- Maintenance Card -->
            <article class="complaint-management-card">
                <div class="complaint-card-content">

                    <h3>Manage Maintenance</h3>

                    <p>
                        View and manage maintenance tasks, deadlines,
                        task priorities, assignments, and progress.
                    </p>

                </div>

                <div class="complaint-card-footer">

                    <a
                        href="maintenance/index.php"
                        class="complaint-management-button"
                    >
                        View Maintenance
                        <span aria-hidden="true"></span>
                    </a>

                </div>

            </article>

        </div>
    </section>

</main>

<footer class="site-footer">
    <p>
        &copy; <?= date('Y') ?> aparcoCare+ |
        Residential Community Management
    </p>
</footer>

<script>
document.addEventListener('DOMContentLoaded', function () {

    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (!menuToggle || !navMenu) {
        return;
    }

    function closeMenu() {
        navMenu.classList.remove('is-open');
        menuToggle.setAttribute('aria-expanded', 'false');
        menuToggle.setAttribute('aria-label', 'Open navigation menu');
    }

    menuToggle.addEventListener('click', function () {

        const isOpen = navMenu.classList.toggle('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            String(isOpen)
        );

        menuToggle.setAttribute(
            'aria-label',
            isOpen ? 'Close navigation menu' : 'Open navigation menu'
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