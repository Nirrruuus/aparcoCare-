<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);
require_once __DIR__ . '/../../config/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
// Create CSRF token if it doesn't exist.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

// Logged-in admin username for navigation.
$navUsername = escapeHtml($_SESSION['username'] ?? 'Admin');
$error = '';
$user = null;

// Get user ID from URL.
$userId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

// Keep submitted values if validation fails.
$formValues = [
    'username' => '',
    'email' => '',
    'phoneNumber' => '',
    'role' => 'resident',
    'unitId' => '',
    'accountStatus' => 'active'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = filter_input(INPUT_POST, 'userId', FILTER_VALIDATE_INT);

    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {
        $error = 'Invalid request. Please refresh the page and try again.';
    } elseif (!$userId || $userId < 1) {
        $error = 'Invalid user ID.';
    } else {
        $formValues = [
            'username' => trim($_POST['username'] ?? ''),
            'email' => trim($_POST['email'] ?? ''),
            'phoneNumber' => trim($_POST['phoneNumber'] ?? ''),
            'role' => $_POST['role'] ?? '',
            'unitId' => $_POST['unitId'] ?? '',
            'accountStatus' => $_POST['accountStatus'] ?? ''
        ];

        $username = $formValues['username'];
        $email = $formValues['email'];
        $phoneNumber = $formValues['phoneNumber'];
        $role = $formValues['role'];
        $accountStatus = $formValues['accountStatus'];
        $unitIdInput = $formValues['unitId'];

        if ($username === '' || strlen($username) > 100) {
            $error = 'Username is required and must not exceed 100 characters.';
        } elseif (
            !filter_var($email, FILTER_VALIDATE_EMAIL) ||
            strlen($email) > 255
        ) {
            $error = 'Please enter a valid email address.';
        } elseif (strlen($phoneNumber) > 30) {
            $error = 'Phone number must not exceed 30 characters.';
        } elseif (!in_array($role, ['admin', 'resident'], true)) {
            $error = 'Invalid user role.';
        } elseif (!in_array($accountStatus, ['active', 'inactive'], true)) {
            $error = 'Invalid account status.';
        } elseif (
            $role === 'resident' &&
            (
                !ctype_digit((string) $unitIdInput) ||
                (int) $unitIdInput < 1
            )
        ) {
            $error = 'A residential unit must be assigned to a resident.';
        } elseif (
            $unitIdInput !== '' &&
            (
                !ctype_digit((string) $unitIdInput) ||
                (int) $unitIdInput < 1
            )
        ) {
            $error = 'Invalid residential unit.';
        } else {
            $unitId = $unitIdInput === ''
                ? null
                : (int) $unitIdInput;

            // Check that the selected unit exists.
            if ($unitId !== null) {
                $unitCheck = supabaseRequest(
                    'GET',
                    'unit',
                    null,
                    '?select=unitId&unitId=eq.' . $unitId
                );

                if (
                    !$unitCheck['success'] ||
                    !is_array($unitCheck['data']) ||
                    count($unitCheck['data']) === 0
                ) {
                    $error = 'The selected residential unit does not exist.';
                }
            }

            if ($error === '') {
                $updateData = [
                    'username' => $username,
                    'email' => $email,
                    'phoneNumber' => $phoneNumber === ''
                        ? null
                        : $phoneNumber,
                    'role' => $role,
                    'unitId' => $unitId,
                    'accountStatus' => $accountStatus
                ];

                $updateResult = supabaseRequest(
                    'PATCH',
                    'app_user',
                    $updateData,
                    '?userId=eq.' . $userId
                );

                if ($updateResult['success']) {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header('Location: index.php?updated=1');
                    exit;
                }

                $error = 'Could not update user. HTTP status: '
                    . ($updateResult['status'] ?? 'unknown')
                    . '. Please check whether the email is already in use.';
            }
        }
    }
}

// Load the user's existing details.
if ($userId && $userId > 0) {
    $userResult = supabaseRequest(
        'GET',
        'app_user',
        null,
        '?select=userId,username,email,phoneNumber,role,unitId,accountStatus'
        . '&userId=eq.' . $userId
    );

    if (
        $userResult['success'] &&
        is_array($userResult['data']) &&
        count($userResult['data']) > 0
    ) {
        $user = $userResult['data'][0];

        // Use database values on first load, but preserve submitted values
        // when the form has validation errors.
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            $formValues = [
                'username' => $user['username'] ?? '',
                'email' => $user['email'] ?? '',
                'phoneNumber' => $user['phoneNumber'] ?? '',
                'role' => $user['role'] ?? 'resident',
                'unitId' => (string) ($user['unitId'] ?? ''),
                'accountStatus' => $user['accountStatus'] ?? 'active'
            ];
        }
    }
}

// Load units for the dropdown.
$unitResult = supabaseRequest(
    'GET',
    'unit',
    null,
    '?select=unitId,unitNumber&order=unitNumber.asc'
);

$units = (
    $unitResult['success'] &&
    is_array($unitResult['data'])
) ? $unitResult['data'] : [];

if (!$userId || $userId < 1) {
    $error = 'Invalid user ID. Please return to User Management.';
} elseif ($user === null && $error === '') {
    $error = 'User not found. Please return to User Management.';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit User | aparcoCare+</title>

    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=2">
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
            <a href="../dashboard.php" class="nav-link active">Home</a>
            <a href="../profile.php" class="nav-link">Profile</a>
            <a href="../../chat/index.php" class="nav-link">Chat</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $navUsername ?>
            </a>
        </nav>

    </div>
</header>

<main class="profile-page-container">

    <section class="profile-card">

        <div class="profile-heading">
            <h1>Edit User</h1>
            <p>Update the user's account information and settings.</p>
        </div>

        <?php if ($error !== ''): ?>
            <div class="profile-message profile-error" role="alert">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <?php if ($user !== null): ?>

            <div class="record-label">
                User ID: <?= escapeHtml($user['userId']) ?>
            </div>

            <form
                method="POST"
                action="edit.php?id=<?= escapeHtml($user['userId']) ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                >

                <input
                    type="hidden"
                    name="userId"
                    value="<?= escapeHtml($user['userId']) ?>"
                >

                <!-- Username -->
                <div class="profile-form-group">
                    <label for="username">Username *</label>

                    <input
                        type="text"
                        id="username"
                        name="username"
                        maxlength="100"
                        value="<?= escapeHtml($formValues['username']) ?>"
                        autocomplete="username"
                        required
                    >
                </div>

                <!-- Email -->
                <div class="profile-form-group">
                    <label for="email">Email Address *</label>

                    <input
                        type="email"
                        id="email"
                        name="email"
                        maxlength="255"
                        value="<?= escapeHtml($formValues['email']) ?>"
                        autocomplete="email"
                        required
                    >
                </div>

                <!-- Phone Number -->
                <div class="profile-form-group">
                    <label for="phoneNumber">Phone Number</label>

                    <input
                        type="tel"
                        id="phoneNumber"
                        name="phoneNumber"
                        maxlength="30"
                        value="<?= escapeHtml($formValues['phoneNumber']) ?>"
                        autocomplete="tel"
                        placeholder="Enter phone number"
                    >
                </div>

                <!-- User Role -->
                <div class="profile-form-group">
                    <label for="role">User Role *</label>

                    <select id="role" name="role" required>
                        <option
                            value="resident"
                            <?= $formValues['role'] === 'resident' ? 'selected' : '' ?>
                        >
                            Resident
                        </option>

                        <option
                            value="admin"
                            <?= $formValues['role'] === 'admin' ? 'selected' : '' ?>
                        >
                            Admin
                        </option>
                    </select>
                </div>

                <!-- Account Status -->
                <div class="profile-form-group">
                    <label for="accountStatus">Account Status *</label>

                    <select
                        id="accountStatus"
                        name="accountStatus"
                        required
                    >
                        <option
                            value="active"
                            <?= $formValues['accountStatus'] === 'active' ? 'selected' : '' ?>
                        >
                            Active
                        </option>

                        <option
                            value="inactive"
                            <?= $formValues['accountStatus'] === 'inactive' ? 'selected' : '' ?>
                        >
                            Inactive
                        </option>
                    </select>
                </div>

                <!-- Residential Unit -->
                <div class="profile-form-group">
                    <label for="unitId">
                        Residential Unit
                        <span id="unitRequiredMark" hidden>*</span>
                    </label>

                    <select id="unitId" name="unitId">
                        <option value="">Not assigned</option>

                        <?php foreach ($units as $unit): ?>
                            <option
                                value="<?= escapeHtml($unit['unitId']) ?>"
                                <?= (string) $formValues['unitId'] ===
                                    (string) $unit['unitId'] ? 'selected' : '' ?>
                            >
                                <?= escapeHtml($unit['unitNumber']) ?>
                            </option>
                        <?php endforeach; ?>

                    </select>

                    <span class="form-hint" id="unitHint">
                        Residents must have a residential unit assigned.
                    </span>
                </div>

                <!-- Form Buttons -->
                <div class="profile-form-actions">

                    <button
                        type="submit"
                        class="profile-update-button"
                    >
                        Save Changes
                    </button>

                    <a href="index.php" class="btn-back">
                        Cancel
                    </a>

                </div>

            </form>

        <?php else: ?>

            <div class="profile-form-actions">
                <a href="index.php" class="btn-back">
                    ← Back to User Management
                </a>
            </div>

        <?php endif; ?>
    </section>
</main>

<footer class="site-footer">
    <p>
        &copy; <?= date('Y') ?> aparcoCare+ |
        Residential Community Management
    </p>
</footer>

<script>
    // Mobile navigation toggle.
    const menuToggle = document.getElementById('menuToggle');
    const navMenu = document.getElementById('navMenu');

    if (menuToggle && navMenu) {
        menuToggle.addEventListener('click', function () {
            const isOpen = navMenu.classList.toggle('is-open');

            menuToggle.setAttribute('aria-expanded', String(isOpen));
            menuToggle.setAttribute(
                'aria-label',
                isOpen ? 'Close navigation menu' : 'Open navigation menu'
            );
        });

        navMenu.querySelectorAll('.nav-link').forEach(function (link) {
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

    // A resident must have a unit; an admin may leave it unassigned.
    const roleSelect = document.getElementById('role');
    const unitSelect = document.getElementById('unitId');
    const unitHint = document.getElementById('unitHint');
    const unitRequiredMark = document.getElementById('unitRequiredMark');

    function updateUnitRequirement() {
        if (!roleSelect || !unitSelect) {
            return;
        }

        const isResident = roleSelect.value === 'resident';

        unitSelect.required = isResident;

        if (unitRequiredMark) {
            unitRequiredMark.hidden = !isResident;
        }

        if (unitHint) {
            unitHint.textContent = isResident
                ? 'Required: residents must have a residential unit assigned.'
                : 'Optional for administrators. You may leave this unassigned.';
        }
    }

    if (roleSelect && unitSelect) {
        roleSelect.addEventListener('change', updateUnitRequirement);
        updateUnitRequirement();
    }
</script>
</body>
</html>