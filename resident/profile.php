<?php

require_once __DIR__ . '/../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../config/supabase.php';

$userId = (int) ($_SESSION['user_id'] ?? 0);

$error = '';
$success = '';
$warning = '';

if ($userId <= 0) {
    header('Location: ../auth/login.php');
    exit;
}

function profileEscape($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Get the currently logged-in resident's profile.
$result = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId,username,email,phoneNumber,role,unitId,accountStatus'
    . '&userId=eq.' . $userId
    . '&limit=1'
);

if (
    !isset($result['success']) ||
    $result['success'] !== true ||
    empty($result['data'][0])
) {
    http_response_code(500);
    exit('Unable to load your profile. Please try again later.');
}

$profile = $result['data'][0];

// Handle profile update.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['resident_profile_csrf'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        $sessionToken === '' ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $error = 'Your session token is invalid. Please refresh the page.';

    } else {

        $username = trim((string) ($_POST['username'] ?? ''));
        $email = strtolower(trim((string) ($_POST['email'] ?? '')));
        $phoneNumber = trim((string) ($_POST['phoneNumber'] ?? ''));

        if ($username === '') {
            $error = 'Name is required.';

        } elseif (mb_strlen($username) > 100) {
            $error = 'Name cannot exceed 100 characters.';

        } elseif ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Please enter a valid email address.';

        } elseif (strlen($email) > 255) {
            $error = 'Email must not exceed 255 characters.';

        } elseif (
            $phoneNumber !== '' &&
            !preg_match('/^[0-9]{1,12}$/', $phoneNumber)
        ) {
            $error = 'Phone number must contain only digits and cannot exceed 12 digits.';

        } else {

            // Check whether another account already uses this email.
            $emailResult = supabaseRequest(
                'GET',
                'app_user',
                null,
                '?select=userId,email&email=eq.' . rawurlencode($email)
                . '&limit=1'
            );

            if (
                !isset($emailResult['success']) ||
                $emailResult['success'] !== true
            ) {
                $error = 'Unable to verify the email address. Please try again.';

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
                    $error = 'This email address is already used by another account.';

                } else {

                    // Check whether anything has actually changed.
                    $currentUsername = (string) ($profile['username'] ?? '');
                    $currentEmail = (string) ($profile['email'] ?? '');
                    $currentPhoneNumber = (string) ($profile['phoneNumber'] ?? '');

                    $hasChanges = (
                        $username !== $currentUsername ||
                        $email !== $currentEmail ||
                        $phoneNumber !== $currentPhoneNumber
                    );

                    if (!$hasChanges) {

                        $warning = 'Nothing updated.';

                    } else {

                        // Update only permitted resident profile fields.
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
                            . '&role=eq.resident'
                        );

                        if (
                            isset($updateResult['success']) &&
                            $updateResult['success'] === true
                        ) {

                            // Reload the profile after saving.
                            $refreshedResult = supabaseRequest(
                                'GET',
                                'app_user',
                                null,
                                '?select=userId,username,email,phoneNumber,role,unitId,accountStatus'
                                . '&userId=eq.' . $userId
                                . '&limit=1'
                            );

                            if (
                                isset($refreshedResult['success']) &&
                                $refreshedResult['success'] === true &&
                                !empty($refreshedResult['data'][0])
                            ) {

                                $profile = $refreshedResult['data'][0];

                                $_SESSION['username'] = $profile['username'];
                                $_SESSION['email'] = $profile['email'];

                                $success = 'Your profile has been updated successfully.';

                            } else {

                                $error = 'Your changes may have been saved, but the profile could not be reloaded. Please refresh the page.';
                            }

                        } else {

                            $error = 'Unable to update your profile. Please try again.';
                        }
                    }
                }
            }
        }
    }
}

// Create a CSRF token.
if (
    !isset($_SESSION['resident_profile_csrf']) ||
    !is_string($_SESSION['resident_profile_csrf'])
) {
    $_SESSION['resident_profile_csrf'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['resident_profile_csrf'];

$usernameForNav = $_SESSION['username'] ?? 'Resident';

// Retrieve residential unit and occupancy information.
$unitNumber = 'Not assigned';
$occupancyStatus = 'Not assigned';

if (!empty($profile['unitId'])) {

    $unitResult = supabaseRequest(
        'GET',
        'unit',
        null,
        '?select=unitNumber,occupancyStatus'
        . '&unitId=eq.' . (int) $profile['unitId']
        . '&limit=1'
    );

    if (
        isset($unitResult['success']) &&
        $unitResult['success'] === true &&
        !empty($unitResult['data'][0])
    ) {
        $unitNumber = $unitResult['data'][0]['unitNumber'] ?? 'Not assigned';
        $occupancyStatus = $unitResult['data'][0]['occupancyStatus'] ?? 'Not available';
    }
}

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

<!-- NAVIGATION -->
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

            <a href="dashboard.php" class="nav-link">
                Home
            </a>

            <a href="profile.php" class="nav-link active">
                Profile
            </a>

            <a href="../chat/index.php" class="nav-link">
                Chat
            </a>

            <a href="../auth/logout.php" class="nav-link">
                Logout, <?= profileEscape($usernameForNav) ?>
            </a>

        </nav>

    </div>

</header>


<!-- PROFILE CONTENT -->
<main class="profile-page-container">

    <section class="profile-card">

        <div class="profile-heading">

            <h1>My Profile</h1>

            <p>Manage your personal information.</p>

        </div>


        <!-- ERROR MESSAGE -->
        <?php if ($error !== ''): ?>

            <div class="profile-message profile-error" role="alert">
                <?= profileEscape($error) ?>
            </div>

        <?php endif; ?>


        <!-- SUCCESS MESSAGE -->
        <?php if ($success !== ''): ?>

            <div class="profile-message profile-success" role="status">
                <?= profileEscape($success) ?>
            </div>

        <?php endif; ?>


        <!-- NOTHING UPDATED MESSAGE -->
        <?php if ($warning !== ''): ?>

            <div class="profile-message profile-warning" role="status">
                <?= profileEscape($warning) ?>
            </div>

        <?php endif; ?>


        <!-- PROFILE FORM -->
        <form method="POST" action="profile.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= profileEscape($csrfToken) ?>"
            >


            <!-- NAME -->
            <div class="profile-form-group">

                <label for="username">
                    Name
                </label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    maxlength="100"
                    value="<?= profileEscape($profile['username'] ?? '') ?>"
                    required
                >

            </div>


            <!-- EMAIL -->
            <div class="profile-form-group">

                <label for="email">
                    Email Address
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="255"
                    value="<?= profileEscape($profile['email'] ?? '') ?>"
                    required
                >

            </div>


            <!-- PHONE NUMBER -->
            <div class="profile-form-group">

                <label for="phoneNumber">
                    Phone Number
                </label>

                <input
                    type="tel"
                    id="phoneNumber"
                    name="phoneNumber"
                    maxlength="12"
                    inputmode="numeric"
                    pattern="[0-9]{0,12}"
                    value="<?= profileEscape($profile['phoneNumber'] ?? '') ?>"
                    placeholder="Enter your phone number"
                >

            </div>

            <!-- RESIDENTIAL UNIT -->
            <div class="profile-form-group">

                <label for="unitNumber">
                    Residential Unit*
                </label>

                <input
                    type="text"
                    id="unitNumber"
                    value="<?= profileEscape($unitNumber) ?>"
                    class="profile-readonly"
                    readonly
                >

            </div>

            <!-- OCCUPANCY STATUS -->
            <div class="profile-form-group">

                <label for="occupancyStatus">
                    Occupancy Status*
                </label>

                <input
                    type="text"
                    id="occupancyStatus"
                    value="<?= profileEscape($occupancyStatus) ?>"
                    class="profile-readonly"
                    readonly
                >

            </div>

            <!-- ACCOUNT STATUS -->
            <div class="profile-form-group">

                <label for="accountStatus">
                    Account Status*
                </label>

                <input
                    type="text"
                    id="accountStatus"
                    value="<?= profileEscape($profile['accountStatus'] ?? '') ?>"
                    class="profile-readonly"
                    readonly
                >

            </div>

            <!-- CHANGE PASSWORD -->
            <div class="profile-password-container">

                <a
                    href="change_password.php"
                    class="profile-password-button"
                >
                    Change Password
                </a>

            </div>


            <!-- UPDATE PROFILE -->
            <div class="profile-submit-container">

                <button
                    type="submit"
                    class="profile-update-button"
                >
                    Update Profile
                </button>

            </div>

        </form>

    </section>

</main>


<!-- FOOTER -->
<footer class="site-footer">

    <p>
        &copy; <?= date('Y') ?> aparcoCare+ Residential Management System
    </p>

</footer>


<!-- NAVIGATION SCRIPT -->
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
            String(isOpen)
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