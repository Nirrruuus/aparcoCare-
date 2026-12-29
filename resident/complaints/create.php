<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['resident']);

require_once __DIR__ . '/../../config/supabase.php';
require_once __DIR__ . '/../../includes/complaint_photo.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

$username = htmlspecialchars(
    $_SESSION['username'] ?? 'Resident',
    ENT_QUOTES,
    'UTF-8'
);

$message = '';
$messageType = 'error';

$categories = [];

$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName,priorityDefault,targetResolution&order=categoryName.asc'
);

if ($categoryResult['success']) {
    $categories = $categoryResult['data'] ?? [];
} else {
    $message = 'Unable to load complaint categories. Please try again later.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    // Check CSRF token.
    $submittedToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($submittedToken) ||
        !hash_equals($_SESSION['csrf_token'], $submittedToken)
    ) {

        $message = 'Your session has expired. Please refresh the page and try again.';

    } else {

        // Get submitted form values.
        $categoryId = filter_input(
            INPUT_POST,
            'categoryId',
            FILTER_VALIDATE_INT
        );

        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $urgencyRequested = trim($_POST['urgencyRequested'] ?? '');

        // Validate the form.
        if (!$categoryId || $categoryId < 1) {

            $message = 'Please select a valid complaint category.';

        } elseif ($title === '' || mb_strlen($title) > 200) {

            $message = 'Please enter a complaint title of no more than 200 characters.';

        } elseif ($description === '' || mb_strlen($description) > 10000) {

            $message = 'Please enter a complaint description of no more than 10,000 characters.';

        } elseif (!in_array($urgencyRequested, ['Low', 'Medium', 'High'], true)) {

            $message = 'Please select a valid urgency level.';

        } else {

            // Find the selected category.
            $selectedCategory = null;

            foreach ($categories as $category) {

                if ((int) $category['categoryId'] === (int) $categoryId) {

                    $selectedCategory = $category;
                    break;

                }

            }

            if (!$selectedCategory) {

                $message = 'The selected category could not be found. Please refresh the page.';

            } else {

                $defaultPriority = $selectedCategory['priorityDefault'] ?? '';

                $targetResolution = $selectedCategory['targetResolution'] ?? null;

                // Check the category's configured priority.
                if (
                    !in_array(
                        $defaultPriority,
                        ['Low', 'Medium', 'High'],
                        true
                    )
                ) {

                    $message = 'This complaint category does not have a valid default priority. Please contact management.';

                } elseif (
                    !is_numeric($targetResolution) ||
                    (float) $targetResolution <= 0
                ) {

                    $message = 'This complaint category does not have a valid target resolution time. Please contact management.';

                } else {

                    // Calculate the deadline using the category's target resolution hours.
                    $deadline = new DateTimeImmutable(
                        'now',
                        new DateTimeZone('UTC')
                    );

                    $hours = (float) $targetResolution;

                    $secondsToAdd = (int) round($hours * 3600);

                    $deadline = $deadline->modify(
                        '+' . $secondsToAdd . ' seconds'
                    );


                    /*
                    |--------------------------------------------------------------------------
                    | Upload Complaint Photo
                    |--------------------------------------------------------------------------
                    */

                    $photoResult = complaintPhotoUpload(
                        $_FILES['complaintPhoto'] ?? null
                    );

                    if (!$photoResult['success']) {

                        $message = $photoResult['message'];

                    } else {

                        $photoPath = $photoResult['photoPath'];


                        // Step 1: Save the complaint.
                        $complaintPayload = [
                            'userId' => (int) $_SESSION['user_id'],
                            'categoryId' => (int) $categoryId,
                            'title' => $title,
                            'description' => $description,
                            'urgencyRequested' => $urgencyRequested,
                            'priorityAssigned' => $defaultPriority,
                            'complaintStatus' => 'Submitted'
                        ];

                        // Save the uploaded photo path.
                        if ($photoPath !== null) {

                            $complaintPayload['photoPath'] = $photoPath;

                        }

                        $complaintResult = supabaseRequest(
                            'POST',
                            'complaint',
                            $complaintPayload,
                            ''
                        );

                        if (
                            !$complaintResult['success'] ||
                            empty($complaintResult['data'][0]['complaintId'])
                        ) {

                            $message = 'Unable to submit your complaint. Please check your details and try again.';

                            $complaintHttpStatus = (int) (
                                $complaintResult['status'] ?? 0
                            );

                            // Remove the uploaded photo if the
                            // database definitively rejects the complaint.
                            if (
                                !$complaintResult['success'] &&
                                $complaintHttpStatus >= 400 &&
                                $complaintHttpStatus < 500
                            ) {

                                complaintPhotoDelete($photoPath);

                            }

                            error_log(
                                'Complaint creation failed. HTTP status: '
                                . $complaintHttpStatus
                            );

                        } else {

                            $complaintId = (int) $complaintResult['data'][0]['complaintId'];

                            // Step 2: Create the maintenance task linked to the complaint.
                            $taskPayload = [
                                'complaintId' => $complaintId,
                                'taskTitle' => $title,
                                'taskDescription' => $description,
                                'taskPriority' => $defaultPriority,
                                'taskStatus' => 'Scheduled',
                                'deadline' => $deadline->format('Y-m-d\TH:i:s\Z')
                            ];

                            $taskResult = supabaseRequest(
                                'POST',
                                'maintenance_task',
                                $taskPayload,
                                ''
                            );

                            if ($taskResult['success']) {

                                // Rotate the CSRF token after successful submission.
                                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

                                header('Location: create.php?success=1');
                                exit;

                            } else {

                                // The complaint exists, so do not automatically submit it again.
                                error_log(
                                    'Maintenance task creation failed for complaint ID '
                                    . $complaintId
                                    . '. HTTP status: '
                                    . (int) ($taskResult['status'] ?? 0)
                                );

                                $message = 'Your complaint was saved, but its maintenance task could not be created automatically. Please contact management and do not submit the same complaint again.';

                            }

                        }

                    }

                }

            }

        }

    }

}

// Display success message after redirect.
if (isset($_GET['success']) && $_GET['success'] === '1') {

    $message = 'Your complaint has been submitted successfully!';

    $messageType = 'success';

}

function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) $value,
        ENT_QUOTES,
        'UTF-8'
    );
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Submit Complaint | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/assets/css/style.css?v=7"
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
            type="button"
            class="menu-toggle"
            id="menuToggle"
            aria-label="Toggle navigation"
            aria-expanded="false"
        >
            ☰
        </button>

        <nav class="nav-menu" id="navMenu">

            <a href="../dashboard.php" class="nav-link">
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


<!-- Main Content -->
<main class="page-container profile-page-container">

    <!-- Complaint Form Card -->
    <section class="profile-card">

        <div class="profile-heading">

            <h1>Submit a Complaint</h1>

            <p>
                Report a maintenance issue or problem in your residential community.
            </p>

        </div>

        <?php if ($message !== ''): ?>

            <div class="<?= $messageType === 'success' ? 'profile-success' : 'profile-error' ?>">
                <?= escapeHtml($message) ?>
            </div>

        <?php endif; ?>


        <form
            method="POST"
            action="create.php"
            enctype="multipart/form-data"
        >

            <input
                type="hidden"
                name="csrf_token"
                value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
            >


            <!-- Complaint Category -->
            <div class="profile-form-group">

                <label for="categoryId">
                    Complaint Category
                </label>

                <select
                    id="categoryId"
                    name="categoryId"
                    required
                >

                    <option value="">
                        -- Select a category --
                    </option>

                    <?php foreach ($categories as $category): ?>

                        <option
                            value="<?= (int) $category['categoryId'] ?>"
                            <?= isset($_POST['categoryId']) &&
                                (string) $_POST['categoryId'] ===
                                (string) $category['categoryId']
                                ? 'selected'
                                : '' ?>
                        >
                            <?= escapeHtml($category['categoryName']) ?>
                        </option>

                    <?php endforeach; ?>

                </select>

            </div>


            <!-- Complaint Title -->
            <div class="profile-form-group">

                <label for="title">
                    Complaint Title
                </label>

                <input
                    type="text"
                    id="title"
                    name="title"
                    maxlength="200"
                    value="<?= escapeHtml($_POST['title'] ?? '') ?>"
                    placeholder="Example: Water leakage near my unit"
                    required
                >

            </div>


            <!-- Complaint Description -->
            <div class="profile-form-group">

                <label for="description">
                    Complaint Description
                </label>

                <textarea
                    id="description"
                    name="description"
                    rows="5"
                    maxlength="10000"
                    placeholder="Describe the problem and where it happened..."
                    required
                ><?= escapeHtml($_POST['description'] ?? '') ?></textarea>

            </div>


            <!-- Photo Attachment -->
            <div class="profile-form-group">

                <label for="complaintPhoto">
                    Photo Attachment (Optional)
                </label>

                <input
                    type="file"
                    id="complaintPhoto"
                    name="complaintPhoto"
                    accept="image/jpeg,image/png,image/webp"
                >

                <p class="form-hint">
                    Attach a photo as evidence of the reported issue.
                    Accepted formats are JPG, PNG and WEBP.
                    Maximum file size is 2 MB.
                </p>

            </div>


            <!-- Requested Urgency -->
            <div class="profile-form-group">

                <label for="urgencyRequested">
                    Requested Urgency
                </label>

                <select
                    id="urgencyRequested"
                    name="urgencyRequested"
                    required
                >

                    <option value="">
                        -- Select urgency --
                    </option>

                    <option
                        value="Low"
                        <?= ($_POST['urgencyRequested'] ?? '') === 'Low' ? 'selected' : '' ?>
                    >
                        Low
                    </option>

                    <option
                        value="Medium"
                        <?= ($_POST['urgencyRequested'] ?? '') === 'Medium' ? 'selected' : '' ?>
                    >
                        Medium
                    </option>

                    <option
                        value="High"
                        <?= ($_POST['urgencyRequested'] ?? '') === 'High' ? 'selected' : '' ?>
                    >
                        High
                    </option>

                </select>

                <p class="form-hint">
                    Management will review the requested urgency against the category's default priority.
                </p>

            </div>


            <!-- Form Buttons -->
            <div class="profile-form-actions">

                <button
                    type="submit"
                    class="profile-update-button"
                >
                    Submit Complaint
                </button>

                <a
                    href="index.php"
                    class="btn-back"
                >
                    Cancel
                </a>

            </div>

        </form>

    </section>

</main>


<!-- Footer -->
<footer class="site-footer">

    <p>
        &copy; <?= date('Y') ?> aparcoCare+. All rights reserved.
    </p>

</footer>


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

    navMenu.querySelectorAll('a').forEach(function (link) {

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


/*
|--------------------------------------------------------------------------
| Validate Photo Attachment Size
|--------------------------------------------------------------------------
*/

const complaintPhoto = document.getElementById('complaintPhoto');

if (complaintPhoto) {

    complaintPhoto.addEventListener('change', function () {

        complaintPhoto.setCustomValidity('');

        const file = complaintPhoto.files[0];

        if (!file) {
            return;
        }

        const maximumSize = 2 * 1024 * 1024;

        if (file.size > maximumSize) {

            complaintPhoto.setCustomValidity(
                'The photo must not exceed 2 MB.'
            );

            complaintPhoto.reportValidity();

        }

    });

}
</script>
</body>
</html>