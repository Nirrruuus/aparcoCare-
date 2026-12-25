<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$errors = [];

$assetName = '';
$assetCategory = '';
$assetLocation = '';
$purchaseDate = '';
$installationDate = '';
$warrantyExpiry = '';
$lastServiceDate = '';
$nextServiceDate = '';
$serviceHistory = '';
$assetStatus = 'Active';

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

function escapeAssetCreate($value)
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function validOptionalDate($date)
{
    if ($date === '') {
        return true;
    }

    $parsedDate = DateTime::createFromFormat('!Y-m-d', $date);

    return $parsedDate !== false
        && $parsedDate->format('Y-m-d') === $date;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedToken = $_POST['csrf_token'] ?? '';
    $sessionToken = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !is_string($sessionToken) ||
        !hash_equals($sessionToken, $submittedToken)
    ) {
        $errors[] = 'Invalid security token. Please refresh the page and try again.';
    }

    $assetName = trim($_POST['assetName'] ?? '');
    $assetCategory = trim($_POST['assetCategory'] ?? '');
    $assetLocation = trim($_POST['assetLocation'] ?? '');
    $purchaseDate = trim($_POST['purchaseDate'] ?? '');
    $installationDate = trim($_POST['installationDate'] ?? '');
    $warrantyExpiry = trim($_POST['warrantyExpiry'] ?? '');
    $lastServiceDate = trim($_POST['lastServiceDate'] ?? '');
    $nextServiceDate = trim($_POST['nextServiceDate'] ?? '');
    $serviceHistory = trim($_POST['serviceHistory'] ?? '');
    $assetStatus = trim($_POST['assetStatus'] ?? 'Active');

    // Required fields.
    if ($assetName === '') {
        $errors[] = 'Asset name is required.';
    } elseif (mb_strlen($assetName) > 200) {
        $errors[] = 'Asset name cannot exceed 200 characters.';
    }

    if ($assetCategory === '') {
        $errors[] = 'Asset category is required.';
    } elseif (mb_strlen($assetCategory) > 100) {
        $errors[] = 'Asset category cannot exceed 100 characters.';
    }

    if ($assetLocation === '') {
        $errors[] = 'Asset location is required.';
    } elseif (mb_strlen($assetLocation) > 200) {
        $errors[] = 'Asset location cannot exceed 200 characters.';
    }

    // Validate dates.
    $dates = [
        'Purchase date' => $purchaseDate,
        'Installation date' => $installationDate,
        'Warranty expiry' => $warrantyExpiry,
        'Last service date' => $lastServiceDate,
        'Next service date' => $nextServiceDate
    ];

    foreach ($dates as $label => $date) {
        if (!validOptionalDate($date)) {
            $errors[] = $label . ' is invalid.';
        }
    }

    if (
        $purchaseDate !== '' &&
        $installationDate !== '' &&
        $installationDate < $purchaseDate
    ) {
        $errors[] = 'Installation date cannot be earlier than the purchase date.';
    }

    if (
        $lastServiceDate !== '' &&
        $nextServiceDate !== '' &&
        $nextServiceDate < $lastServiceDate
    ) {
        $errors[] = 'Next service date cannot be earlier than the last service date.';
    }

    // Validate status.
    $allowedStatuses = [
        'Active',
        'Under Maintenance',
        'Retired'
    ];

    if (!in_array($assetStatus, $allowedStatuses, true)) {
        $errors[] = 'Please select a valid asset status.';
    }

    // Insert asset into Supabase.
    if (empty($errors)) {

        $assetData = [
            'assetName' => $assetName,
            'assetCategory' => $assetCategory,
            'assetLocation' => $assetLocation,
            'purchaseDate' => $purchaseDate !== '' ? $purchaseDate : null,
            'installationDate' => $installationDate !== '' ? $installationDate : null,
            'warrantyExpiry' => $warrantyExpiry !== '' ? $warrantyExpiry : null,
            'lastServiceDate' => $lastServiceDate !== '' ? $lastServiceDate : null,
            'nextServiceDate' => $nextServiceDate !== '' ? $nextServiceDate : null,
            'serviceHistory' => $serviceHistory !== '' ? $serviceHistory : null,
            'assetStatus' => $assetStatus,
            'updatedAt' => gmdate('Y-m-d\TH:i:s\Z')
        ];

        $result = supabaseRequest(
            'POST',
            'asset',
            $assetData
        );

        if (!empty($result['success'])) {

            $_SESSION['asset_message'] = 'Asset added successfully.';

            header('Location: index.php');
            exit;

        } else {
            $errors[] = 'Failed to save the asset. Please check your Supabase configuration and try again.';
        }
    }
}

$categories = [
    'Lift',
    'Water Pump',
    'Generator',
    'Lighting System',
    'Gym Equipment',
    'Swimming Pool Equipment',
    'Fire Safety Equipment',
    'Other'
];

$statuses = [
    'Active',
    'Under Maintenance',
    'Retired'
];

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Add Asset | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=3"
    >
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
            <a href="../dashboard.php" class="nav-link">Home</a>
            <a href="../profile.php" class="nav-link">Profile</a>
            <a href="../../chat/index.php" class="nav-link">Chat</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= $username ?>
            </a>
        </nav>

    </div>
</header>

<main class="page-container profile-page-container">

    <!-- Profile-Style Form Card -->
    <section class="profile-card">
        <div class="profile-heading">
         <h1>Add New Asset</h1>
        </div>
        <?php if (!empty($errors)): ?>
            <div class="profile-error">
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?= escapeAssetCreate($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="POST" action="create.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeAssetCreate($_SESSION['csrf_token']) ?>"
            >

            <div class="profile-form-group">
                <label for="assetName">Asset Name *</label>
                <input
                    type="text"
                    id="assetName"
                    name="assetName"
                    maxlength="200"
                    value="<?= escapeAssetCreate($assetName) ?>"
                    placeholder="e.g. Passenger Lift 1"
                    required
                >
            </div>

            <div class="profile-form-group">
                <label for="assetCategory">Asset Category *</label>
                <select id="assetCategory" name="assetCategory" required>
                    <option value="">Select a category</option>

                    <?php foreach ($categories as $category): ?>
                        <option
                            value="<?= escapeAssetCreate($category) ?>"
                            <?= $assetCategory === $category ? 'selected' : '' ?>
                        >
                            <?= escapeAssetCreate($category) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="profile-form-group">
                <label for="assetLocation">Asset Location *</label>
                <input
                    type="text"
                    id="assetLocation"
                    name="assetLocation"
                    maxlength="200"
                    value="<?= escapeAssetCreate($assetLocation) ?>"
                    placeholder="e.g. Block A, Level 3"
                    required
                >
            </div>

            <div class="profile-form-group">
                <label for="purchaseDate">Purchase Date</label>
                <input
                    type="date"
                    id="purchaseDate"
                    name="purchaseDate"
                    value="<?= escapeAssetCreate($purchaseDate) ?>"
                >
            </div>

            <div class="profile-form-group">
                <label for="installationDate">Installation Date</label>
                <input
                    type="date"
                    id="installationDate"
                    name="installationDate"
                    value="<?= escapeAssetCreate($installationDate) ?>"
                >
            </div>

            <div class="profile-form-group">
                <label for="warrantyExpiry">Warranty Expiry Date</label>
                <input
                    type="date"
                    id="warrantyExpiry"
                    name="warrantyExpiry"
                    value="<?= escapeAssetCreate($warrantyExpiry) ?>"
                >
            </div>

            <div class="profile-form-group">
                <label for="lastServiceDate">Last Service Date</label>
                <input
                    type="date"
                    id="lastServiceDate"
                    name="lastServiceDate"
                    value="<?= escapeAssetCreate($lastServiceDate) ?>"
                >
            </div>

            <div class="profile-form-group">
                <label for="nextServiceDate">Next Service Date</label>
                <input
                    type="date"
                    id="nextServiceDate"
                    name="nextServiceDate"
                    value="<?= escapeAssetCreate($nextServiceDate) ?>"
                >
            </div>

            <div class="profile-form-group">
                <label for="serviceHistory">Service History / Notes</label>
                <textarea
                    id="serviceHistory"
                    name="serviceHistory"
                    rows="5"
                    placeholder="Record previous maintenance or service notes..."
                ><?= escapeAssetCreate($serviceHistory) ?></textarea>
            </div>

            <div class="profile-form-group">
                <label for="assetStatus">Asset Status *</label>
                <select id="assetStatus" name="assetStatus" required>

                    <?php foreach ($statuses as $status): ?>
                        <option
                            value="<?= escapeAssetCreate($status) ?>"
                            <?= $assetStatus === $status ? 'selected' : '' ?>
                        >
                            <?= escapeAssetCreate($status) ?>
                        </option>
                    <?php endforeach; ?>

                </select>
            </div>

            <div class="profile-form-actions">

                <button type="submit" class="profile-update-button">
                    Save Asset
                </button>

                <a href="index.php" class="btn-back">
                    Cancel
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