
<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['resident']);

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Resident',
    ENT_QUOTES,
    'UTF-8'
);

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Resident Dashboard | aparcoCare+</title>

    <link rel="stylesheet" href="/assets/css/style.css?v=6">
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

           <!-- News Board Notification -->
            <a
                href="news/index.php"
                class="nav-link news-board-link"
                title="News Board"
                aria-label="News Board"
            >
            &#128680;
            <span
             id="newsNotificationBadge"
             class="news-notification-badge"
             hidden
            >0</span>
            </a>

        </nav>

    </div>

</header>


<!-- Resident Dashboard Hero -->
<section class="dashboard-image-hero">

    <div class="dashboard-image-overlay"></div>

    <div class="dashboard-image-content">

        <h1>Resident Dashboard</h1>

        <p>
            Welcome, <?= $username ?>! Access your account
            and residential community services here.
        </p>

    </div>

</section>


<main class="dashboard-container">

    <!-- Resident Services -->
    <section class="dashboard-section">

        <h2>Resident Services</h2>

        <div class="actions-grid">

            <!-- Complaints and Maintenance -->
            <article class="action-card">

                <div class="action-card-content">

                    <h3>Complaints &amp; Maintenance</h3>

                    <p>
                        Submit a residential issue and track
                        your complaint status.
                    </p>

                </div>

                <a href="complaints/index.php" class="action-button">
                    View and Submit a Complaint
                </a>

            </article>


            <!-- Trusted Contractors -->
            <article class="action-card">

                <div class="action-card-content">

                    <h3>Trusted Contractors</h3>

                    <p>
                        View active contractors, their contact
                        details, and the services they provide.
                    </p>

                </div>

                <a href="contractors/index.php" class="action-button">
                    View Contractors
                </a>

            </article>


            <!-- Equipment and Infrastructure -->
            <article class="action-card">

                <div class="action-card-content">

                    <h3>Equipment &amp; Infrastructure</h3>

                    <p>
                        View residential equipment, warranty information,
                        maintenance schedules, and service history.
                    </p>

                </div>

                <a href="assets/index.php" class="action-button">
                    View Assets
                </a>

            </article>

        </div>

    </section>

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
    // News Board Notifications
const newsNotificationBadge = document.getElementById(
    'newsNotificationBadge'
);

const newsNotificationSince = new Date().toISOString();

const seenNewsIds = new Set();

let newsNotificationCount = 0;

function updateNewsNotificationBadge() {

    if (!newsNotificationBadge) {
        return;
    }

    if (newsNotificationCount > 0) {

        newsNotificationBadge.textContent = newsNotificationCount;
        newsNotificationBadge.hidden = false;

    } else {

        newsNotificationBadge.hidden = true;

    }
}

async function checkNewsNotifications() {

    try {

        const response = await fetch(
            'news_notifications.php?since=' +
            encodeURIComponent(newsNotificationSince),
            {
                method: 'GET',
                cache: 'no-store',
                headers: {
                    'Accept': 'application/json'
                }
            }
        );

        if (!response.ok) {
            return;
        }

        const result = await response.json();

        if (!result.success || !Array.isArray(result.data)) {
            return;
        }

        result.data.forEach(function (news) {

            const newsId = String(news.postId);

            if (!seenNewsIds.has(newsId)) {

                seenNewsIds.add(newsId);

                newsNotificationCount++;

            }

        });

        updateNewsNotificationBadge();

    } catch (error) {

        console.error('Unable to check news notifications:', error);

    }

}

// Check immediately and every 10 seconds.
checkNewsNotifications();

setInterval(checkNewsNotifications, 10000);

});
</script>
</body>
</html>