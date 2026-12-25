
<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Admin',
    ENT_QUOTES,
    'UTF-8'
);

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

function escapeHtml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$message = '';
$messageType = 'error';

$name = '';
$contact = '';
$email = '';
$serviceType = '';
$address = '';
$workHistory = '';
$status = 'Active';
$selectedCategories = [];

$categories = [];

$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName&order=categoryName.asc'
);

if ($categoryResult['success']) {
    $categories = $categoryResult['data'] ?? [];
} else {
    $message = 'Unable to load complaint categories. Please try again.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $name = trim($_POST['contractorName'] ?? '');
    $contact = trim($_POST['contactNumber'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $serviceType = trim($_POST['serviceType'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $workHistory = trim($_POST['workHistory'] ?? '');
    $status = trim($_POST['contractorStatus'] ?? 'Active');

    $rawCategories = $_POST['categoryIds'] ?? [];

    if (is_array($rawCategories)) {
        foreach ($rawCategories as $rawId) {
            if (
                is_scalar($rawId) &&
                filter_var($rawId, FILTER_VALIDATE_INT) !== false &&
                (int) $rawId > 0
            ) {
                $selectedCategories[] = (int) $rawId;
            }
        }
    }

    $selectedCategories = array_values(array_unique($selectedCategories));

    $token = $_POST['csrf_token'] ?? '';

    if (
        !is_string($token) ||
        !hash_equals($_SESSION['csrf_token'], $token)
    ) {
        $message = 'Invalid session token. Please refresh the page and try again.';

    } elseif (!$categoryResult['success']) {
        $message = 'Categories could not be loaded. Please refresh the page and try again.';

    } elseif ($name === '' || mb_strlen($name) > 150) {
        $message = 'Enter a contractor name of no more than 150 characters.';

    } elseif ($contact === '' || mb_strlen($contact) > 30) {
        $message = 'Enter a contact number of no more than 30 characters.';

    } elseif (
        $email !== '' &&
        (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255)
    ) {
        $message = 'Enter a valid email address.';

    } elseif ($serviceType === '' || mb_strlen($serviceType) > 150) {
        $message = 'Enter a service type of no more than 150 characters.';

    } elseif (!in_array($status, ['Active', 'Inactive'], true)) {
        $message = 'Select a valid contractor status.';

    } elseif (empty($selectedCategories)) {
        $message = 'Please select at least one complaint category.';

    } else {

        // Validate the selected categories against the database results.
        $validCategoryIds = [];

        foreach ($categories as $category) {
            $validCategoryIds[] = (int) $category['categoryId'];
        }

        $invalidCategories = array_diff(
            $selectedCategories,
            $validCategoryIds
        );

        if (!empty($invalidCategories)) {
            $message = 'One or more selected categories are invalid. Please refresh the page.';

        } else {

            // Step 1: Create the contractor.
            $payload = [
                'contractorName' => $name,
                'contactNumber' => $contact,
                'email' => $email !== '' ? $email : null,
                'serviceType' => $serviceType,
                'address' => $address !== '' ? $address : null,
                'workHistory' => $workHistory !== '' ? $workHistory : null,
                'contractorStatus' => $status
            ];

            $result = supabaseRequest(
                'POST',
                'contractor',
                $payload,
                '?select=contractorId'
            );

            if (
                !$result['success'] ||
                empty($result['data'][0]['contractorId'])
            ) {
                error_log(
                    'Contractor creation failed or returned no contractor ID. HTTP status: '
                    . (int) ($result['status'] ?? 0)
                );

                $message = 'Unable to create the contractor. Please try again.';

            } else {

                $contractorId = (int) $result['data'][0]['contractorId'];

                // Step 2: Link the contractor to each selected category.
                $linkFailed = false;

                foreach ($selectedCategories as $categoryId) {

                    $linkPayload = [
                        'contractorId' => $contractorId,
                        'categoryId' => $categoryId
                    ];

                    $linkResult = supabaseRequest(
                        'POST',
                        'contractor_category',
                        $linkPayload,
                        ''
                    );

                    if (!$linkResult['success']) {
                        $linkFailed = true;

                        error_log(
                            'Failed to link contractor ID '
                            . $contractorId
                            . ' to category ID '
                            . $categoryId
                            . '. HTTP status: '
                            . (int) ($linkResult['status'] ?? 0)
                        );
                    }
                }

                if ($linkFailed) {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    $message = 'The contractor was created, but some category links failed. Please do not create the contractor again. Check the category assignments before continuing.';

                } else {
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                    header('Location: index.php?success=created');
                    exit;
                }
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Add Contractor | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=8"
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
                Log Out, <?= $username ?>
            </a>

        </nav>

    </div>
</header>


<main class="page-container profile-page-container">
    <!-- Contractor Form -->
    <section class="profile-card">

        <div class="profile-heading">

            <h2>Contractor Details</h2>

            <p>
                Complete the information below to register a new contractor.
            </p>

        </div>


        <?php if ($message !== ''): ?>

            <div class="profile-error">
                <?= escapeHtml($message) ?>
            </div>

        <?php endif; ?>


        <form method="POST" action="create.php">

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
            >


            <!-- Contractor Name -->
            <div class="profile-form-group">

                <label for="contractorName">
                    Contractor Name *
                </label>

                <input
                    type="text"
                    id="contractorName"
                    name="contractorName"
                    maxlength="150"
                    required
                    value="<?= escapeHtml($name) ?>"
                >

            </div>


            <!-- Contact Number -->
            <div class="profile-form-group">

                <label for="contactNumber">
                    Contact Number *
                </label>

                <input
                    type="tel"
                    id="contactNumber"
                    name="contactNumber"
                    maxlength="30"
                    required
                    value="<?= escapeHtml($contact) ?>"
                >

            </div>


            <!-- Email -->
            <div class="profile-form-group">

                <label for="email">
                    Email Address
                </label>

                <input
                    type="email"
                    id="email"
                    name="email"
                    maxlength="255"
                    value="<?= escapeHtml($email) ?>"
                >

            </div>


            <!-- Service Type -->
            <div class="profile-form-group">

                <label for="serviceType">
                    Service Type / Speciality *
                </label>

                <input
                    type="text"
                    id="serviceType"
                    name="serviceType"
                    maxlength="150"
                    required
                    placeholder="Example: General Maintenance and Repairs"
                    value="<?= escapeHtml($serviceType) ?>"
                >

                <p class="form-hint">
                    Enter a short description of the contractor's speciality.
                    Select the matching complaint categories below.
                </p>

            </div>


            <!-- Supported Complaint Categories -->
            <div class="profile-form-group">

                <label>
                    Supported Complaint Categories *
                </label>

                <p class="form-hint">
                    Select all categories this contractor can handle.
                </p>

                <?php if (empty($categories)): ?>

                    <p>No complaint categories are available. Create categories first.</p>

                <?php else: ?>

                    <div class="contractor-category-grid">

                        <?php foreach ($categories as $category): ?>

                            <label class="contractor-category-option">

                                <input
                                    type="checkbox"
                                    name="categoryIds[]"
                                    value="<?= (int) $category['categoryId'] ?>"
                                    <?= in_array(
                                        (int) $category['categoryId'],
                                        $selectedCategories,
                                        true
                                    ) ? 'checked' : '' ?>
                                >

                                <span>
                                    <?= escapeHtml($category['categoryName']) ?>
                                </span>

                            </label>

                        <?php endforeach; ?>

                    </div>

                <?php endif; ?>

            </div>


            <!-- Address -->
            <div class="profile-form-group">

                <label for="address">
                    Address
                </label>

                <textarea
                    id="address"
                    name="address"
                    rows="3"
                ><?= escapeHtml($address) ?></textarea>

            </div>


            <!-- Work History -->
            <div class="profile-form-group">

                <label for="workHistory">
                    Work History
                </label>

                <textarea
                    id="workHistory"
                    name="workHistory"
                    rows="5"
                    placeholder="Previous maintenance work or experience"
                ><?= escapeHtml($workHistory) ?></textarea>

            </div>


            <!-- Contractor Status -->
            <div class="profile-form-group">

                <label for="contractorStatus">
                    Contractor Status *
                </label>

                <select
                    id="contractorStatus"
                    name="contractorStatus"
                    required
                >

                    <option
                        value="Active"
                        <?= $status === 'Active' ? 'selected' : '' ?>
                    >
                        Active
                    </option>

                    <option
                        value="Inactive"
                        <?= $status === 'Inactive' ? 'selected' : '' ?>
                    >
                        Inactive
                    </option>

                </select>

            </div>


            <!-- Form Buttons -->
            <div class="profile-form-actions">

                <button
                    type="submit"
                    class="profile-update-button"
                    <?= empty($categories) ? 'disabled' : '' ?>
                >
                    Save Contractor
                </button>

                <a href="index.php" class="btn-back">
                    Cancel
                </a>

            </div>

        </form>

    </section>

</main>


<!-- Navigation Script -->
<script>
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {

    menuToggle.addEventListener('click', function () {

        const isOpen = navMenu.classList.toggle('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            isOpen ? 'true' : 'false'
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
</script>
</body>
</html>