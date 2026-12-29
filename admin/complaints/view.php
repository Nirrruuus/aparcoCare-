<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';
require_once __DIR__ . '/../../includes/complaint_photo.php';

/*
|--------------------------------------------------------------------------
| Helper Functions
|--------------------------------------------------------------------------
*/

function escapeHtml($value): string
{
    return htmlspecialchars(
        (string) ($value ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function priorityClass($priority): string
{
    return match ($priority) {
        'High' => 'priority-high',
        'Medium' => 'priority-medium',
        'Low' => 'priority-low',
        default => 'priority-default'
    };
}

function statusClass($status): string
{
    return match ($status) {
        'Submitted' => 'status-submitted',
        'Progressing' => 'status-progressing',
        'Fixed' => 'status-fixed',
        default => 'status-default'
    };
}

function formatDate($value): string
{
    if (empty($value)) {
        return '—';
    }

    try {
        return (new DateTime($value))->format('d M Y, h:i A');
    } catch (Exception $e) {
        return '—';
    }
}

function fetchSingleRow($result): ?array
{
    if (!is_array($result)) {
        return null;
    }

    if (isset($result['data']) && is_array($result['data'])) {
        $result = $result['data'];
    }

    if (array_is_list($result)) {
        return $result[0] ?? null;
    }

    return isset($result['complaintId']) ? $result : null;
}


/*
|--------------------------------------------------------------------------
| Validate Complaint ID
|--------------------------------------------------------------------------
*/

$complaintId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$complaintId || $complaintId < 1) {
    http_response_code(400);
    exit('Invalid complaint ID.');
}


/*
|--------------------------------------------------------------------------
| Fetch Complaint
|--------------------------------------------------------------------------
*/

$result = supabaseRequest(
    'GET',
    'complaint',
    null,
    '?select=*&complaintId=eq.' . $complaintId
);

$complaint = fetchSingleRow($result);

if (!$complaint) {
    http_response_code(404);
    exit('Complaint not found. Please return to Complaint Management.');
}


/*
|--------------------------------------------------------------------------
| Retrieve Complaint Photo from Supabase Storage
|--------------------------------------------------------------------------
*/

if (($_GET['photo'] ?? '') === '1') {

    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');

    $storedPhotoPath = $complaint['photoPath'] ?? '';

    if (
        !is_string($storedPhotoPath) ||
        $storedPhotoPath === '' ||
        !complaintPhotoValidPath($storedPhotoPath)
    ) {
        http_response_code(404);
        exit('No valid photo evidence was found.');
    }

    $photoResult = complaintPhotoStorageRequest(
        'GET',
        'object/authenticated/complaint-photos/'
            . rawurlencode($storedPhotoPath)
    );

    if (empty($photoResult['success'])) {

        error_log(
            'Complaint photo retrieval failed. HTTP status: '
            . ($photoResult['status'] ?? 'Unknown')
        );

        http_response_code(
            (int) ($photoResult['status'] ?? 0) === 404
                ? 404
                : 502
        );

        exit('Unable to load the complaint photo from Supabase Storage.');
    }

    $photoContent = $photoResult['body'] ?? '';

    if (
        !is_string($photoContent) ||
        $photoContent === ''
    ) {
        http_response_code(404);
        exit('The complaint photo is unavailable.');
    }

    // Verify that the retrieved file is a valid image.
    $imageInformation = @getimagesizefromstring($photoContent);

    $mimeType = $imageInformation['mime'] ?? '';

    $allowedMimeTypes = [
        'image/jpeg',
        'image/png',
        'image/webp'
    ];

    if (!in_array($mimeType, $allowedMimeTypes, true)) {
        http_response_code(415);
        exit('Unsupported photo format.');
    }

    // Display the photo directly in the browser.
    header('Content-Type: ' . $mimeType);

    header(
        'Content-Disposition: inline; filename="'
        . $storedPhotoPath
        . '"'
    );

    echo $photoContent;
    exit;
}


/*
|--------------------------------------------------------------------------
| Fetch Resident
|--------------------------------------------------------------------------
*/

$userResult = supabaseRequest(
    'GET',
    'app_user',
    null,
    '?select=userId,username,email,phoneNumber,unitId&userId=eq.'
        . urlencode((string) ($complaint['userId'] ?? ''))
);

$resident = fetchSingleRow($userResult) ?? [];


/*
|--------------------------------------------------------------------------
| Fetch Complaint Category
|--------------------------------------------------------------------------
*/

$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName,priorityDefault,targetResolution&categoryId=eq.'
        . urlencode((string) ($complaint['categoryId'] ?? ''))
);

$category = fetchSingleRow($categoryResult) ?? [];


/*
|--------------------------------------------------------------------------
| Fetch Residential Unit
|--------------------------------------------------------------------------
*/

$unitNumber = '—';

if (!empty($resident['unitId'])) {

    $unitResult = supabaseRequest(
        'GET',
        'unit',
        null,
        '?select=unitId,unitNumber&unitId=eq.'
            . urlencode((string) $resident['unitId'])
    );

    $unit = fetchSingleRow($unitResult);

    if ($unit) {
        $unitNumber = $unit['unitNumber'] ?? '—';
    }
}


/*
|--------------------------------------------------------------------------
| Display Values
|--------------------------------------------------------------------------
*/

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$navUsername = escapeHtml($_SESSION['username'] ?? 'Admin');

$urgency = $complaint['urgencyRequested'] ?? '';
$priority = $complaint['priorityAssigned'] ?? '';
$status = $complaint['complaintStatus'] ?? '';

$categoryName = $category['categoryName'] ?? 'Unknown category';
$residentName = $resident['username'] ?? 'Unknown resident';
$complaintTitle = $complaint['title'] ?? '—';
$complaintDescription = $complaint['description'] ?? '—';
$photoPath = $complaint['photoPath'] ?? '';

$resolutionNotes = $complaint['resolutionNotes'] ?? '';

// Generate the secure photo URL.
$photoUrl = 'view.php?id='
    . urlencode((string) $complaintId)
    . '&photo=1';

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Complaint Details | aparcoCare+</title>

    <link rel="stylesheet" href="/assets/css/style.css?v=6">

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
                Log Out, <?= $navUsername ?>
            </a>

        </nav>

    </div>

</header>


<!-- Complaint Details -->
<main class="profile-page-container">

    <section class="profile-card">

        <!-- Page Heading -->
        <div class="profile-heading">

            <h2>Complaint Details</h2>
            <p>
                Review the resident's complaint information and
                monitor its current handling status.
            </p>

        </div>


        <!-- Complaint Status -->
        <div class="complaint-view-status">

            <div>

                <span class="complaint-view-label">
                    COMPLAINT RECORD
                </span>

                <h3>
                    Unit <?= escapeHtml($unitNumber) ?>
                    - <?= escapeHtml($categoryName) ?>
                </h3>

                <p>
                    Submitted:
                    <?= escapeHtml(
                        formatDate($complaint['createdTime'] ?? null)
                    ) ?>
                </p>

            </div>

            <span class="status-label <?= escapeHtml(statusClass($status)) ?>">
                <?= escapeHtml($status ?: 'Unknown status') ?>
            </span>

        </div>


        <!-- Complaint Information -->
        <div class="complaint-view-section">

            <div class="complaint-view-section-heading">

                <span class="complaint-view-number">01</span>

                <div>

                    <h3>Complaint Information</h3>

                    <p>
                        Details and current handling status.
                    </p>

                </div>

            </div>


            <div class="complaint-view-grid">

                <div class="profile-form-group">

                    <label>Complaint Title</label>

                    <input
                        type="text"
                        value="<?= escapeHtml($complaintTitle) ?>"
                        readonly
                    >

                </div>


                <div class="profile-form-group">

                    <label>Category</label>

                    <input
                        type="text"
                        value="<?= escapeHtml($categoryName) ?>"
                        readonly
                    >

                </div>


                <div class="profile-form-group complaint-view-full">

                    <label>Description</label>

                    <textarea
                        rows="4"
                        readonly
                    ><?= escapeHtml($complaintDescription) ?></textarea>

                </div>


                <div class="profile-form-group">

                    <label>Requested Urgency</label>

                    <div class="complaint-view-value">

                        <span class="priority-label <?= escapeHtml(priorityClass($urgency)) ?>">
                            <?= escapeHtml($urgency ?: '—') ?>
                        </span>

                    </div>

                </div>


                <div class="profile-form-group">

                    <label>Assigned Priority</label>

                    <div class="complaint-view-value">

                        <span class="priority-label <?= escapeHtml(priorityClass($priority)) ?>">
                            <?= escapeHtml($priority ?: '—') ?>
                        </span>

                    </div>

                </div>


                <div class="profile-form-group">

                    <label>Date Last Updated</label>

                    <input
                        type="text"
                        value="<?= escapeHtml(
                            formatDate($complaint['updatedTime'] ?? null)
                        ) ?>"
                        readonly
                    >

                </div>

            </div>

        </div>


        <!-- Resident Information -->
        <div class="complaint-view-section">

            <div class="complaint-view-section-heading">

                <span class="complaint-view-number">02</span>

                <div>

                    <h3>Resident Information</h3>

                    <p>
                        Contact and residential unit details.
                    </p>

                </div>

            </div>


            <div class="complaint-view-grid">

                <div class="profile-form-group">

                    <label>Username</label>

                    <input
                        type="text"
                        value="<?= escapeHtml($residentName) ?>"
                        readonly
                    >

                </div>


                <div class="profile-form-group">

                    <label>Residential Unit</label>

                    <input
                        type="text"
                        value="<?= escapeHtml($unitNumber) ?>"
                        readonly
                    >

                </div>


                <div class="profile-form-group">

                    <label>Email Address</label>

                    <input
                        type="text"
                        value="<?= escapeHtml($resident['email'] ?? '—') ?>"
                        readonly
                    >

                </div>


                <div class="profile-form-group">

                    <label>Phone Number</label>

                    <input
                        type="text"
                        value="<?= escapeHtml($resident['phoneNumber'] ?? '—') ?>"
                        readonly
                    >

                </div>

            </div>

        </div>


        <!-- Photo Evidence -->
        <div class="complaint-view-section">

            <div class="complaint-view-section-heading">

                <span class="complaint-view-number">03</span>

                <div>

                    <h3>Photo Evidence</h3>

                    <p>
                        Photo submitted together with the complaint.
                    </p>

                </div>

            </div>


            <?php if (!empty($photoPath)): ?>

                <div class="complaint-view-photo-container">

                    <a
                        class="complaint-view-photo-link"
                        href="<?= escapeHtml($photoUrl) ?>"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        Open photo in a new tab
                    </a>

                    <img
                        class="complaint-view-photo"
                        src="<?= escapeHtml($photoUrl) ?>"
                        alt="Photo evidence for complaint #<?= escapeHtml($complaintId) ?>"
                        loading="lazy"
                    >

                </div>

            <?php else: ?>

                <div class="profile-message">
                    No photo evidence was attached to this complaint.
                </div>

            <?php endif; ?>

        </div>


        <!-- Resolution Notes -->
        <div class="complaint-view-section">

            <div class="complaint-view-section-heading">

                <span class="complaint-view-number">04</span>

                <div>

                    <h3>Resolution Notes</h3>

                    <p>
                        Updates provided by the management team.
                    </p>

                </div>

            </div>


            <?php if (!empty($resolutionNotes)): ?>

                <div class="complaint-view-notes">
                    <?= nl2br(escapeHtml($resolutionNotes)) ?>
                </div>

            <?php else: ?>

                <div class="profile-message">
                    No resolution notes have been added yet.
                </div>

            <?php endif; ?>

        </div>


        <!-- Action Buttons -->
        <div class="profile-form-actions complaint-view-actions">

            <a href="index.php" class="btn-back">
                Back
            </a>

            <div class="complaint-view-action-right">

                <a
                    href="delete.php?id=<?= urlencode((string) $complaintId) ?>"
                    class="btn-danger"
                >
                    Delete Complaint
                </a>

                <a
                    href="edit.php?id=<?= urlencode((string) $complaintId) ?>"
                    class="profile-update-button"
                >
                    Update Complaint
                </a>

            </div>

        </div>

    </section>

</main>


<!-- Footer -->
<footer class="site-footer">

    &copy; <?= date('Y') ?> aparcoCare+ Residential Management System

</footer>


<!-- Mobile Navigation -->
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