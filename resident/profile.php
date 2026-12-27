<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../config/supabase.php';

// Create a CSRF token if one does not exist.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$userId = (int) $_SESSION['user_id'];

$message = '';
$messageType = '';

function getResidentProfile(int $userId): ?array
{
    $result = supabaseRequest(
        'GET',
        'app_user',
        null,
        '?select=userId,username,email,phoneNumber,role,unitId,accountStatus'
        . '&userId=eq.' . $userId
        . '&limit=1'
    );

    if (
        !$result['success'] ||
        !is_array($result['data']) ||
        count($result['data']) !== 1
    ) {
        return null;
    }

    return $result['data'][0];
}

$profile = getResidentProfile($userId);

if ($profile === null) {
    http_response_code(500);
    exit('Unable to load your profile. Please try again later.');
}

// Handle profile updates.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $message = 'Invalid request. Please refresh the page and try again.';
        $messageType = 'error';
    } else {
        $username = trim($_POST['username'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phoneNumber = trim($_POST['phoneNumber'] ?? '');

        if ($username === '' || strlen($username) > 100) {
            $message = 'Username is required and must not exceed 100 characters.';
            $messageType = 'error';
        } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $message = 'Please enter a valid email address.';
            $messageType = 'error';
        } elseif (strlen($email) > 255) {
            $message = 'Email must not exceed 255 characters.';
            $messageType = 'error';
        } elseif (strlen($phoneNumber) > 30) {
            $message = 'Phone number must not exceed 30 characters.';
            $messageType = 'error';
        } else {
            // Check whether another account already uses this email.
            $emailResult = supabaseRequest(
                'GET',
                'app_user',
                null,
                '?select=userId,email&email=eq.' . rawurlencode($email)
                . '&limit=1'
            );

            if (!$emailResult['success']) {
                $message = 'Unable to verify the email address. Please try again.';
                $messageType = 'error';
            } else {
                $emailTaken = false;

                if (is_array($emailResult['data'])) {
                    foreach ($emailResult['data'] as $emailUser) {
                        if ((int) $emailUser['userId'] !== $userId) {
                            $emailTaken = true;
                            break;
                        }
                    }
                }

                if ($emailTaken) {
                    $message = 'This email address is already used by another account.';
                    $messageType = 'error';
                } else {
                    // Update only permitted profile fields.
                    $updateResult = supabaseRequest(
                        'PATCH',
                        'app_user',
                        [
                            'username' => $username,
                            'email' => $email,
                            'phoneNumber' => $phoneNumber === ''
                                ? null
                                : $phoneNumber
                        ],
                        '?userId=eq.' . $userId
                    );

                    if ($updateResult['success']) {
                        $updatedProfile = getResidentProfile($userId);

                        if ($updatedProfile !== null) {
                            $profile = $updatedProfile;

                            $_SESSION['username'] = $profile['username'];
                            $_SESSION['email'] = $profile['email'];

                            $message = 'Your profile has been updated successfully.';
                            $messageType = 'success';
                        } else {
                            $message = 'Your update was submitted, but the profile could not be reloaded. Please refresh the page.';
                            $messageType = 'error';
                        }
                    } else {
                        $message = 'Unable to update your profile. Please try again.';
                        $messageType = 'error';
                    }
                }
            }
        }
    }
}

function escapeProfileHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Retrieve the assigned unit number and occupancy status.
$unitNumber = 'Not assigned';
$occupancyStatus = 'Not assigned';

if (!empty($profile['unitId'])) {
    $unitResult = supabaseRequest(
        'GET',
        'unit',
        null,
        '?select=unitNumber,occupancyStatus&unitId=eq.'
        . (int) $profile['unitId']
        . '&limit=1'
    );

    if (
        $unitResult['success'] &&
        is_array($unitResult['data']) &&
        count($unitResult['data']) === 1
    ) {
        $unitNumber = $unitResult['data'][0]['unitNumber'] ?? 'Not assigned';
        $occupancyStatus = $unitResult['data'][0]['occupancyStatus'] ?? 'Not available';
    }
}

$username = escapeProfileHtml($_SESSION['username'] ?? 'Resident');

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile | aparcoCare+</title>
    <link rel="stylesheet" href="/assets/css/style.css?v=2">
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
            <a href="dashboard.php" class="nav-link">Home</a>

            <a href="profile.php" class="nav-link active">
                Profile
            </a>

            <a href="../chat/index.php" class="nav-link">
                Chat
            </a>

            <a href="../auth/logout.php" class="nav-link">
                Logout, <?= $username ?>
            </a>
        </nav>

    </div>
</header>

<!-- Profile Hero -->
<section class="dashboard-hero">
    <div class="hero-content">
        <div class="hero-symbol" aria-hidden="true">♙</div>
        <h1>My Profile</h1>
        <p>Manage your personal information and view your residential details.</p>
    </div>
</section>

<main class="page-container profile-page-container">

    <div class="profile-heading">
        <h2>Personal Information</h2>
        <p>View and update your account information.</p>
    </div>

    <?php if ($message !== ''): ?>
        <div class="profile-message <?= $messageType === 'success' ? 'profile-success' : 'profile-error' ?>">
            <?= escapeProfileHtml($message) ?>
        </div>
    <?php endif; ?>

    <section class="profile-card">

        <form method="POST" action="profile.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeProfileHtml($_SESSION['csrf_token']) ?>"
            >

            <h3>Account Details</h3>
            <p class="form-hint">
                Update your username, email address and phone number below.
            </p>

            <div class="profile-form-grid">

                <div class="profile-form-group">
                    <label for="username">Username</label>
                    <input
                        type="text"
                        id="username"
                        name="username"
                        maxlength="100"
                        value="<?= escapeProfileHtml($profile['username']) ?>"
                        required
                    >
                </div>

                <div class="profile-form-group">
                    <label for="email">Email Address</label>
                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="255"
                        value="<?= escapeProfileHtml($profile['email']) ?>"
                        required
                    >
                </div>

                <div class="profile-form-group">
                    <label for="phoneNumber">Phone Number</label>
                    <input
                        type="tel"
                        id="phoneNumber"
                        name="phoneNumber"
                        maxlength="30"
                        value="<?= escapeProfileHtml($profile['phoneNumber'] ?? '') ?>"
                    >
                </div>

            </div>

            <div class="profile-section-divider"></div>

            <h3>Residential Details</h3>
            <p class="form-hint">
                Your residential information is managed by the administrator.
            </p>

            <div class="profile-form-grid">

                <div class="profile-form-group">
                    <label for="unitNumber">Residential Unit</label>
                    <input
                        type="text"
                        id="unitNumber"
                        value="<?= escapeProfileHtml($unitNumber) ?>"
                        readonly
                    >
                </div>

                <div class="profile-form-group">
                    <label for="occupancyStatus">Occupancy Status</label>
                    <input
                        type="text"
                        id="occupancyStatus"
                        value="<?= escapeProfileHtml($occupancyStatus) ?>"
                        readonly
                    >
                </div>

            </div>

            <div class="profile-form-actions">

                <button type="submit" class="profile-update-button">
                    Update Profile
                </button>

                <a href="dashboard.php" class="btn-back">
                    Back to Dashboard
                </a>

            </div>

        </form>

    </section>

</main>

<footer class="site-footer">
    &copy; <?= date('Y') ?> aparcoCare+ Residential Management System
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