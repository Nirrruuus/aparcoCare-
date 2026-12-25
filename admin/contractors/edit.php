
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

function escapeHtml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function redirectToIndex(string $message): void
{
    header('Location: index.php?success=' . urlencode($message));
    exit;
}

// CSRF token.
if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION['csrf_token'];

// Get contractor ID.
$contractorId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $contractorId = filter_input(INPUT_POST, 'contractorId', FILTER_VALIDATE_INT);
}

if (!$contractorId || $contractorId < 1) {
    redirectToIndex('invalid_id');
}

// Load contractor.
$contractorResult = supabaseRequest(
    'GET',
    'contractor',
    null,
    '?select=contractorId,contractorName,contactNumber,email,serviceType,address,workHistory,contractorStatus'
        . '&contractorId=eq.' . $contractorId
);

if (
    !$contractorResult['success'] ||
    empty($contractorResult['data'])
) {
    http_response_code(404);
    exit('Contractor not found or unable to load contractor details.');
}

$contractor = $contractorResult['data'][0];

// Load complaint categories.
$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName&order=categoryName.asc'
);

if (!$categoryResult['success']) {
    exit('Unable to load complaint categories. Please try again.');
}

$categories = $categoryResult['data'] ?? [];

// Load currently assigned categories.
$linkResult = supabaseRequest(
    'GET',
    'contractor_category',
    null,
    '?select=categoryId&contractorId=eq.' . $contractorId
);

if (!$linkResult['success']) {
    exit('Unable to load the contractor category assignments.');
}

$selectedCategoryIds = [];

foreach (($linkResult['data'] ?? []) as $link) {
    $selectedCategoryIds[] = (int) $link['categoryId'];
}

// Form values.
$contractorName = $contractor['contractorName'] ?? '';
$contactNumber = $contractor['contactNumber'] ?? '';
$email = $contractor['email'] ?? '';
$serviceType = $contractor['serviceType'] ?? '';
$address = $contractor['address'] ?? '';
$workHistory = $contractor['workHistory'] ?? '';
$contractorStatus = $contractor['contractorStatus'] ?? 'Active';

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Validate CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($csrfToken, $submittedToken)
    ) {
        $error = 'Invalid form submission. Please refresh the page and try again.';
    } else {

        // Collect form values.
        $contractorName = trim($_POST['contractorName'] ?? '');
        $contactNumber = trim($_POST['contactNumber'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $serviceType = trim($_POST['serviceType'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $workHistory = trim($_POST['workHistory'] ?? '');
        $contractorStatus = $_POST['contractorStatus'] ?? '';

        // Validate selected categories.
        $rawCategoryIds = $_POST['categoryIds'] ?? [];

        if (!is_array($rawCategoryIds)) {
            $rawCategoryIds = [];
        }

        $selectedCategoryIds = [];

        foreach ($rawCategoryIds as $rawId) {
            $validatedId = filter_var($rawId, FILTER_VALIDATE_INT);

            if ($validatedId !== false && $validatedId > 0) {
                $selectedCategoryIds[] = (int) $validatedId;
            }
        }

        $selectedCategoryIds = array_values(
            array_unique($selectedCategoryIds)
        );

        $validCategoryIds = [];

        foreach ($categories as $category) {
            $validCategoryIds[] = (int) $category['categoryId'];
        }

        foreach ($selectedCategoryIds as $selectedId) {
            if (!in_array($selectedId, $validCategoryIds, true)) {
                $error = 'One or more selected complaint categories are invalid.';
                break;
            }
        }

        // Validate required fields.
        if ($error === '' && $contractorName === '') {
            $error = 'Please enter the contractor name.';
        } elseif ($error === '' && $contactNumber === '') {
            $error = 'Please enter the contact number.';
        } elseif ($error === '' && $serviceType === '') {
            $error = 'Please enter the contractor speciality.';
        } elseif (
            $error === '' &&
            $email !== '' &&
            !filter_var($email, FILTER_VALIDATE_EMAIL)
        ) {
            $error = 'Please enter a valid email address.';
        } elseif (
            $error === '' &&
            !in_array($contractorStatus, ['Active', 'Inactive'], true)
        ) {
            $error = 'Please select a valid contractor status.';
        }

        if ($error === '') {

            // Update contractor details.
            $updateData = [
                'contractorName' => $contractorName,
                'contactNumber' => $contactNumber,
                'email' => $email !== '' ? $email : null,
                'serviceType' => $serviceType,
                'address' => $address !== '' ? $address : null,
                'workHistory' => $workHistory !== '' ? $workHistory : null,
                'contractorStatus' => $contractorStatus,
                'updatedAt' => gmdate('Y-m-d\TH:i:s\Z')
            ];

            $updateResult = supabaseRequest(
                'PATCH',
                'contractor',
                $updateData,
                '?contractorId=eq.' . $contractorId
            );

            if (!$updateResult['success']) {
                $error = 'Unable to update contractor details. Please try again.';
            } else {

                // Remove old category assignments.
                $deleteLinksResult = supabaseRequest(
                    'DELETE',
                    'contractor_category',
                    null,
                    '?contractorId=eq.' . $contractorId
                );

                if (!$deleteLinksResult['success']) {
                    $error = 'Contractor details were updated, but the old category assignments could not be replaced. Please review the category assignments.';
                } else {

                    // Add the newly selected categories.
                    $categorySaveFailed = false;

                    foreach ($selectedCategoryIds as $categoryId) {

                        $insertResult = supabaseRequest(
                            'POST',
                            'contractor_category',
                            [
                                'contractorId' => (int) $contractorId,
                                'categoryId' => (int) $categoryId
                            ]
                        );

                        if (!$insertResult['success']) {
                            $categorySaveFailed = true;
                            break;
                        }
                    }

                    if ($categorySaveFailed) {
                        $error = 'Contractor details were updated, but some category assignments could not be saved. Please review the assignments before continuing.';
                    } else {
                        redirectToIndex('updated');
                    }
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

    <title>Edit Contractor | aparcoCare+</title>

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
                Update the contractor's information below.
            </p>
        </div>


        <?php if ($error !== ''): ?>

            <div class="profile-error">
                <?= escapeHtml($error) ?>
            </div>

        <?php endif; ?>


        <form
            method="POST"
            action="edit.php?id=<?= (int) $contractorId ?>"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($csrfToken) ?>"
            >

            <input
                type="hidden"
                name="contractorId"
                value="<?= (int) $contractorId ?>"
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
                    value="<?= escapeHtml($contractorName) ?>"
                    required
                >

            </div>


            <!-- Contact Number -->
            <div class="profile-form-group">

                <label for="contactNumber">
                    Contact Number *
                </label>

                <input
                    type="text"
                    id="contactNumber"
                    name="contactNumber"
                    maxlength="30"
                    value="<?= escapeHtml($contactNumber) ?>"
                    required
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


            <!-- Speciality -->
            <div class="profile-form-group">

                <label for="serviceType">
                    Speciality / Service Type *
                </label>

                <input
                    type="text"
                    id="serviceType"
                    name="serviceType"
                    maxlength="150"
                    value="<?= escapeHtml($serviceType) ?>"
                    placeholder="e.g. Plumbing and pipe repairs"
                    required
                >

            </div>


            <!-- Complaint Categories -->
            <div class="profile-form-group">

                <label>
                    Supported Complaint Categories
                </label>

                <p class="form-hint">
                    Select all categories this contractor can handle.
                </p>

                <?php if (empty($categories)): ?>

                    <p>No complaint categories are available.</p>

                <?php else: ?>

                    <div class="contractor-category-grid">

                        <?php foreach ($categories as $category): ?>

                            <?php
                            $categoryId = (int) $category['categoryId'];

                            $isChecked = in_array(
                                $categoryId,
                                $selectedCategoryIds,
                                true
                            );
                            ?>

                            <label class="contractor-category-option">

                                <input
                                    type="checkbox"
                                    name="categoryIds[]"
                                    value="<?= $categoryId ?>"
                                    <?= $isChecked ? 'checked' : '' ?>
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
                    Work History / Notes
                </label>

                <textarea
                    id="workHistory"
                    name="workHistory"
                    rows="4"
                    placeholder="Previous jobs, experience or other notes"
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
                        <?= $contractorStatus === 'Active' ? 'selected' : '' ?>
                    >
                        Active
                    </option>

                    <option
                        value="Inactive"
                        <?= $contractorStatus === 'Inactive' ? 'selected' : '' ?>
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
                >
                    Save Changes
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