<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);
require_once __DIR__ . '/../../config/supabase.php';

// Create a CSRF token to protect the form.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$message = '';
$error = '';

// Navigation username.
$navUsername = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

// Preserve entered values if validation fails.
$username = '';
$email = '';
$phoneNumber = '';
$role = '';
$unitInput = '';

// Load residential units from Supabase.
$unitResult = supabaseRequest(
    'GET',
    'unit',
    null,
    '?select=unitId,unitNumber&order=unitNumber.asc'
);

$units = ($unitResult['success'] && is_array($unitResult['data']))
    ? $unitResult['data']
    : [];

// Process the form when submitted.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $error = 'Invalid form submission. Please refresh the page.';
    } else {
        $username = trim($_POST['username'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $phoneNumber = trim($_POST['phoneNumber'] ?? '');
        $password = $_POST['password'] ?? '';
        $role = $_POST['role'] ?? '';
        $unitInput = $_POST['unitId'] ?? '';

        if (
            $username === '' ||
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $error = 'Enter a username and a valid email address.';
        } elseif (strlen($password) < 8) {
            $error = 'Password must contain at least 8 characters.';
        } elseif (!in_array($role, ['admin', 'resident'], true)) {
            $error = 'Please select a valid role.';
        } elseif (!is_string($unitInput)) {
            $error = 'Please select a valid residential unit.';
        } else {
            $unitId = null;
            $validUnit = false;

            if ($role === 'resident' && $unitInput === '') {
                $error = 'Residents must be assigned a residential unit.';
            } elseif ($unitInput === '') {
                $validUnit = true;
            } else {
                foreach ($units as $unit) {
                    if ((string) $unit['unitId'] === $unitInput) {
                        $unitId = (int) $unit['unitId'];
                        $validUnit = true;
                        break;
                    }
                }
            }

            if ($error === '' && !$validUnit) {
                $error = 'Please select a valid residential unit.';
            }

            if ($error === '' && $validUnit) {
                $newUser = [
                    'username' => $username,
                    'email' => $email,
                    'passwordHash' => password_hash(
                        $password,
                        PASSWORD_DEFAULT
                    ),
                    'phoneNumber' => $phoneNumber !== ''
                        ? $phoneNumber
                        : null,
                    'role' => $role,
                    'unitId' => $unitId,
                    'accountStatus' => 'active'
                ];

                $result = supabaseRequest(
                    'POST',
                    'app_user',
                    $newUser
                );

                if ($result['success']) {
                    $message = 'User account created successfully!';

                    $_SESSION['csrf_token'] =
                        bin2hex(random_bytes(32));

                    $username = '';
                    $email = '';
                    $phoneNumber = '';
                    $role = '';
                    $unitInput = '';
                } elseif (($result['status'] ?? 0) === 409) {
                    $error = 'This email address is already registered.';
                } else {
                    $error = 'Could not create the account. HTTP status: '
                        . ($result['status'] ?? 'Unknown');
                }
            }
        }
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

$selectedUnitNumber = $_GET['unitNumber'] ?? '';
$unitCreated = ($_GET['unitCreated'] ?? '') === '1';

if ($selectedUnitNumber !== '') {
    foreach ($units as $unit) {
        if ($unit['unitNumber'] === $selectedUnitNumber) {
            $unitInput = (string) $unit['unitId'];
            break;
        }
    }
}
?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Create User | aparcoCare+</title>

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

        <!-- Page Heading -->
        <div class="profile-heading">
            <h1>Create User Account</h1>
            <p>Add a new admin or resident account to aparcoCare+.</p>
        </div>


        <!-- Unit Created Message -->
        <?php if ($unitCreated): ?>
            <div class="profile-message profile-success" role="status">
                Residential unit created successfully! It has been selected
                if it is available in the unit list.
            </div>
        <?php endif; ?>


        <!-- Success Message -->
        <?php if ($message !== ''): ?>
            <div class="profile-message profile-success" role="status">
                <?= escapeHtml($message) ?>
            </div>
        <?php endif; ?>


        <!-- Error Message -->
        <?php if ($error !== ''): ?>
            <div class="profile-message profile-error" role="alert">
                <?= escapeHtml($error) ?>
            </div>
        <?php endif; ?>

        <!-- Unit Loading Error -->
        <?php if (!$unitResult['success']): ?>
            <div class="profile-message profile-error" role="alert">
                Could not load residential units. Please check your
                Supabase connection.

                HTTP status:
                <?= escapeHtml($unitResult['status'] ?? 'Unknown') ?>
            </div>
        <?php endif; ?>

        <!-- Account Form -->
        <form method="POST" id="createUserForm">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
            >

            <!-- Username -->
            <div class="profile-form-group">
                <label for="username">Username *</label>

                <input
                    type="text"
                    id="username"
                    name="username"
                    maxlength="100"
                    value="<?= escapeHtml($username) ?>"
                    placeholder="Enter username"
                    autocomplete="off"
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
                    value="<?= escapeHtml($email) ?>"
                    placeholder="name@example.com"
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
                    value="<?= escapeHtml($phoneNumber) ?>"
                    placeholder="Enter phone number"
                >
            </div>

            <!-- Temporary Password -->
            <div class="profile-form-group">
                <label for="password">Temporary Password *</label>

                <input
                    type="password"
                    id="password"
                    name="password"
                    minlength="8"
                    placeholder="At least 8 characters"
                    autocomplete="new-password"
                    required
                >

                <span class="form-hint">
                    The password must contain at least 8 characters.
                </span>
            </div>

            <!-- User Role -->
            <div class="profile-form-group">
                <label for="role">User Role *</label>

                <select id="role" name="role" required>
                    <option value="">Select a role</option>

                    <option
                        value="resident"
                        <?= $role === 'resident' ? 'selected' : '' ?>
                    >
                        Resident
                    </option>

                    <option
                        value="admin"
                        <?= $role === 'admin' ? 'selected' : '' ?>
                    >
                        Admin
                    </option>
                </select>
            </div>

            <!-- Residential Unit -->
            <div class="profile-form-group">

                <label for="unitId">
                    Residential Unit
                    <span id="unitRequiredMark" aria-hidden="true">*</span>
                </label>

                <select id="unitId" name="unitId">
                    <option value="">Select a residential unit</option>

                    <?php foreach ($units as $unit): ?>
                        <option
                            value="<?= escapeHtml($unit['unitId']) ?>"
                            <?= (string) $unitInput === (string) $unit['unitId'] ? 'selected' : '' ?>
                        >
                            <?= escapeHtml($unit['unitNumber']) ?>
                        </option>
                    <?php endforeach; ?>

                </select>

                <span class="form-hint" id="unitHint">
                    Every resident account must be assigned a unit.
                </span>

                <a
                    href="../units/create.php?return=user"
                    id="addUnitLink"
                    class="profile-password-button"
                >
                    + Add Residential Unit
                </a>

                <?php if (count($units) === 0 && $unitResult['success']): ?>
                    <span class="form-hint">
                        No residential units exist yet. Create a unit before
                        creating a resident account.
                    </span>
                <?php endif; ?>

            </div>

            <!-- Form Buttons -->
            <div class="profile-form-actions">

                <button
                    type="submit"
                    class="profile-update-button"
                    <?= !$unitResult['success'] ? 'disabled' : '' ?>
                >
                    Create Account
                </button>

                <a href="index.php" class="btn-back">
                    Cancel
                </a>
            </div>
        </form>
    </section>
</main>

<!-- Footer -->
<footer class="site-footer">
    &copy; <?= date('Y') ?> aparcoCare+ Residential Management System
</footer>

<script>
document.addEventListener('DOMContentLoaded', function () {

    // =====================================
    // NAVIGATION MENU
    // =====================================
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

    // =====================================
    // USER FORM
    // =====================================

    const form = document.getElementById('createUserForm');
    const addUnitLink = document.getElementById('addUnitLink');
    const roleSelect = document.getElementById('role');
    const unitSelect = document.getElementById('unitId');
    const unitRequiredMark = document.getElementById('unitRequiredMark');
    const unitHint = document.getElementById('unitHint');

    const storageKey = 'aparcoCareCreateUserForm';

    if (!form || !addUnitLink || !roleSelect || !unitSelect) {
        return;
    }
    const fields = [
        'username',
        'email',
        'phoneNumber',
        'role'
    ];

    // Update unit requirement based on selected role.
    function updateUnitRequirement() {

        const isResident = roleSelect.value === 'resident';

        unitSelect.required = isResident;
        unitRequiredMark.hidden = !isResident;

        unitHint.textContent = isResident
            ? 'Every resident account must be assigned a unit.'
            : 'Unit assignment is optional for admin accounts.';
    }
    roleSelect.addEventListener('change', updateUnitRequirement);
    updateUnitRequirement();

    // Save form details before opening Add Unit.
    addUnitLink.addEventListener('click', function () {

        const savedData = {};

        fields.forEach(function (name) {

            const field = form.elements.namedItem(name);

            if (field) {
                savedData[name] = field.value;
            }
        });

        savedData.unitId = unitSelect.value;

        try {
            sessionStorage.setItem(
                storageKey,
                JSON.stringify(savedData)
            );
        } catch (error) {
            console.error('Could not save user form details.');
        }
    });

    // Restore saved form details.
    let savedData = null;

    try {
        const storedData = sessionStorage.getItem(storageKey);

        if (storedData) {
            savedData = JSON.parse(storedData);
        }

    } catch (error) {
        console.error('Could not restore user form details.');
    }

    if (savedData) {

        fields.forEach(function (name) {

            const field = form.elements.namedItem(name);

            if (field && savedData[name] !== undefined) {
                field.value = savedData[name];
            }
        });
    }

    // Select the newly created unit if provided.
    const params = new URLSearchParams(window.location.search);
    const newUnitNumber = params.get('unitNumber');

    if (newUnitNumber) {
        const matchingOption = Array.from(unitSelect.options).find(
            option => option.textContent.trim() === newUnitNumber
        );

        if (matchingOption) {
            unitSelect.value = matchingOption.value;
        }

    } else if (savedData && savedData.unitId !== undefined) {

        unitSelect.value = savedData.unitId;
    }
    updateUnitRequirement();

    // Clear saved form details after successful account creation.
    <?php if ($message !== ''): ?>

        try {
            sessionStorage.removeItem(storageKey);
        } catch (error) {
            console.error('Could not clear saved user form details.');
        }

    <?php endif; ?>
});
</script>
</body>
</html>