
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

$message = '';
$error = '';

// Navigation username.
$navUsername = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

// Determine where to return after creating a unit.
$returnTo = $_POST['return'] ?? $_GET['return'] ?? 'units';

if (
    !is_string($returnTo) ||
    !in_array($returnTo, ['user', 'units'], true)
) {
    $returnTo = 'units';
}

// Preserve entered values if validation fails.
$unitNumber = '';
$occupancyStatus = '';

// Create a CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}


// =====================================
// PROCESS FORM SUBMISSION
// =====================================

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {

        $error = 'Invalid form submission. Please refresh the page.';

    } else {

        $unitNumber = strtoupper(trim($_POST['unitNumber'] ?? ''));
        $occupancyStatus = $_POST['occupancyStatus'] ?? '';

        // Validate the unit code.
        if (!preg_match('/^[A-Z][0-9]{2}$/', $unitNumber)) {

            $error = 'Enter a valid unit code, for example A01 or A22.';

        } elseif (
            !is_string($occupancyStatus) ||
            !in_array(
                $occupancyStatus,
                ['Owned', 'Tenant', 'Rented', 'Vacant', 'Empty'],
                true
            )
        ) {

            $error = 'Please select a valid occupancy status.';

        } else {

            // Check whether the unit code already exists.
            $check = supabaseRequest(
                'GET',
                'unit',
                null,
                '?unitNumber=eq.' . rawurlencode($unitNumber)
                . '&select=unitId&limit=1'
            );

            if (!$check['success']) {

                $error = 'Could not check existing units. HTTP status: '
                    . ($check['status'] ?? 'unknown');

            } elseif (!empty($check['data'])) {

                $error = 'This residential unit already exists.';

            } else {

                // Prepare new unit data.
                $newUnit = [
                    'unitNumber' => $unitNumber,
                    'occupancyStatus' => $occupancyStatus
                ];

                $result = supabaseRequest(
                    'POST',
                    'unit',
                    $newUnit
                );

                if ($result['success']) {

                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    // Return to Create User if opened from User Management.
                    if ($returnTo === 'user') {

                        header(
                            'Location: ../users/create.php?unitNumber='
                            . urlencode($unitNumber)
                            . '&unitCreated=1'
                        );

                        exit;
                    }

                    $message = 'Residential unit created successfully!';

                    // Clear the form after successful creation.
                    $unitNumber = '';
                    $occupancyStatus = '';

                } elseif (($result['status'] ?? null) === 409) {

                    $error = 'This unit code already exists.';

                } else {

                    $error = 'Could not create the unit. HTTP status: '
                        . ($result['status'] ?? 'unknown');
                }
            }
        }
    }
}


// =====================================
// HELPER FUNCTION
// =====================================

function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}


// =====================================
// BACK BUTTON DESTINATION
// =====================================

$backUrl = $returnTo === 'user'
    ? '../users/create.php'
    : '../users/index.php';

$backLabel = $returnTo === 'user'
    ? '← Back to Create User'
    : 'Cancel';

?>

<!DOCTYPE html>
<html lang="en">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Residential Unit | aparcoCare+</title>

    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=2">

</head>

<body>


<!-- =====================================
     NAVIGATION
===================================== -->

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
                Log Out, <?= $navUsername ?>
            </a>

        </nav>

    </div>

</header>


<!-- =====================================
     ADD RESIDENTIAL UNIT PAGE
===================================== -->

<main class="profile-page-container">

    <section class="profile-card">


        <!-- Page Heading -->

        <div class="profile-heading">

            <h1>Add Residential Unit</h1>

            <p>
                Create a residential unit record for your community.
            </p>

        </div>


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


        <!-- =====================================
             UNIT INFORMATION FORM
        ====================================== -->

        <form method="POST" action="create.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
            >

            <input
                type="hidden"
                name="return"
                value="<?= escapeHtml($returnTo) ?>"
            >


            <!-- Residential Unit Code -->

            <div class="profile-form-group">

                <label for="unitNumber">
                    Residential Unit Code *
                </label>

                <input
                    type="text"
                    id="unitNumber"
                    name="unitNumber"
                    placeholder="Example: A01"
                    pattern="[A-Za-z][0-9]{2}"
                    maxlength="3"
                    title="Use one block letter followed by two digits, for example A01."
                    value="<?= escapeHtml($unitNumber) ?>"
                    autocomplete="off"
                    required
                >

                <span class="form-hint">
                    Use one block letter followed by two digits,
                    for example A01 or A22.
                </span>

            </div>


            <!-- Occupancy Status -->

            <div class="profile-form-group">

                <label for="occupancyStatus">
                    Occupancy Status *
                </label>

                <select
                    id="occupancyStatus"
                    name="occupancyStatus"
                    required
                >

                    <option value="">
                        Select Occupancy Status
                    </option>

                    <?php foreach (
                        ['Owned', 'Tenant', 'Rented', 'Vacant', 'Empty']
                        as $status): ?>

                        <option
                            value="<?= escapeHtml($status) ?>"
                            <?= $occupancyStatus === $status ? 'selected' : '' ?>
                        >

                            <?= escapeHtml($status) ?>

                        </option>

                    <?php endforeach; ?>
                </select>
                <span class="form-hint">
                    Select the appropriate occupancy status for this unit.
                </span>
            </div>

            <div class="profile-form-actions">

                <button
                    type="submit"
                    class="profile-update-button"
                >
                    Add Unit
                </button>

                <a
                    href="<?= escapeHtml($backUrl) ?>"
                    class="btn-back"
                >
                    <?= escapeHtml($backLabel) ?>
                </a>

            </div>

        </form>

    </section>

</main>


<!-- =====================================
     FOOTER
===================================== -->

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

    if (menuToggle && navMenu) {

        function closeMenu() {

            navMenu.classList.remove('is-open');

            menuToggle.setAttribute(
                'aria-expanded',
                'false'
            );

            menuToggle.setAttribute(
                'aria-label',
                'Open navigation menu'
            );
        }

        menuToggle.addEventListener('click', function () {

            const isOpen = navMenu.classList.toggle('is-open');

            menuToggle.setAttribute(
                'aria-expanded',
                String(isOpen)
            );

            menuToggle.setAttribute(
                'aria-label',
                isOpen
                    ? 'Close navigation menu'
                    : 'Open navigation menu'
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
    const unitNumberInput = document.getElementById('unitNumber');
    if (unitNumberInput) {

        unitNumberInput.addEventListener('input', function () {

            this.value = this.value.toUpperCase();

        });
    }
});
</script>
</body>
</html>