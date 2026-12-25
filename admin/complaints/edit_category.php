<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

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

$navUsername = escapeHtml(
    $_SESSION['username'] ?? 'Admin'
);

$categoryId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$categoryId || $categoryId < 1) {
    $_SESSION['complaint_category_error'] = 'Invalid complaint category.';
    header('Location: categories.php');
    exit;
}

$categoryResult = supabaseRequest(
    'GET',
    'complaint_category',
    null,
    '?select=categoryId,categoryName,priorityDefault,targetResolution&categoryId=eq.'
        . $categoryId
);

if (
    empty($categoryResult['success']) ||
    !is_array($categoryResult['data']) ||
    count($categoryResult['data']) !== 1
) {
    $_SESSION['complaint_category_error'] = 'Complaint category not found.';
    header('Location: categories.php');
    exit;
}

$category = $categoryResult['data'][0];

$categoryName = (string) $category['categoryName'];
$priorityDefault = (string) $category['priorityDefault'];
$targetResolution = (string) $category['targetResolution'];

$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $categoryName = trim($_POST['categoryName'] ?? '');
    $priorityDefault = trim($_POST['priorityDefault'] ?? '');
    $targetResolution = trim($_POST['targetResolution'] ?? '');
    $csrfToken = $_POST['csrf_token'] ?? '';

    if (
        !is_string($csrfToken) ||
        !hash_equals($_SESSION['csrf_token'], $csrfToken)
    ) {
        $errorMessage = 'Invalid form submission. Please refresh and try again.';

    } elseif ($categoryName === '') {
        $errorMessage = 'Please enter a category name.';

    } elseif (mb_strlen($categoryName) > 100) {
        $errorMessage = 'Category name cannot exceed 100 characters.';

    } elseif (!in_array($priorityDefault, ['High', 'Medium', 'Low'], true)) {
        $errorMessage = 'Please select a valid priority.';

    } elseif (
        filter_var($targetResolution, FILTER_VALIDATE_INT) === false ||
        (int) $targetResolution < 1
    ) {
        $errorMessage = 'Target resolution must be a whole number greater than zero.';

    } else {

        $existingResult = supabaseRequest(
            'GET',
            'complaint_category',
            null,
            '?select=categoryId&categoryName=eq.'
                . rawurlencode($categoryName)
                . '&categoryId=neq.' . $categoryId
        );

        if (empty($existingResult['success'])) {
            $errorMessage = 'Unable to check existing categories. Please try again.';

        } elseif (
            is_array($existingResult['data']) &&
            count($existingResult['data']) > 0
        ) {
            $errorMessage = 'Another category already uses this name.';

        } else {

            $updateResult = supabaseRequest(
                'PATCH',
                'complaint_category',
                [
                    'categoryName' => $categoryName,
                    'priorityDefault' => $priorityDefault,
                    'targetResolution' => (int) $targetResolution
                ],
                '?categoryId=eq.' . $categoryId
            );

            if (!empty($updateResult['success'])) {

                $_SESSION['complaint_category_success'] =
                    'Complaint category updated successfully!';

                header('Location: categories.php');
                exit;

            } else {
                $errorMessage =
                    'Unable to update the category. Please try again.';
            }
        }
    }
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Edit Complaint Category | aparcoCare+</title>

    <link
        rel="stylesheet"
        href="/aparcoCare+/assets/css/style.css?v=6"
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
                Log Out, <?= $navUsername ?>
            </a>

        </nav>

    </div>

</header>

<main class="profile-page-container">

    <section class="profile-card">

        <!-- Page Heading -->
        <div class="profile-heading">

            <h1>Edit Complaint Category</h1>

            <p>
                Update the category's default priority and
                target resolution time.
            </p>

        </div>

        <!-- Category Details -->
        <div class="complaint-view-section">

            <h2 class="complaint-view-section-heading">
                Category Details
            </h2>

            <p class="categories-description">
                Changes to these defaults will be used when evaluating
                new complaints. They will not automatically change
                priorities already assigned to existing complaints.
            </p>

            <?php if ($errorMessage !== ''): ?>

                <div
                    class="profile-message profile-error"
                    role="alert"
                >
                    <?= escapeHtml($errorMessage) ?>
                </div>

            <?php endif; ?>

            <form
                method="POST"
                action="edit_category.php?id=<?= urlencode((string) $categoryId) ?>"
            >

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= escapeHtml($_SESSION['csrf_token']) ?>"
                >

                <!-- Category Name -->
                <div class="profile-form-group">

                    <label for="categoryName">
                        Category Name *
                    </label>

                    <input
                        type="text"
                        id="categoryName"
                        name="categoryName"
                        maxlength="100"
                        value="<?= escapeHtml($categoryName) ?>"
                        placeholder="Enter category name"
                        required
                    >

                    <span class="form-hint">
                        Enter a unique name for this complaint category.
                    </span>

                </div>

                <!-- Default Priority -->
                <div class="profile-form-group">

                    <label for="priorityDefault">
                        Default Priority *
                    </label>

                    <select
                        id="priorityDefault"
                        name="priorityDefault"
                        required
                    >

                        <option
                            value="High"
                            <?= $priorityDefault === 'High' ? 'selected' : '' ?>
                        >
                            High
                        </option>

                        <option
                            value="Medium"
                            <?= $priorityDefault === 'Medium' ? 'selected' : '' ?>
                        >
                            Medium
                        </option>

                        <option
                            value="Low"
                            <?= $priorityDefault === 'Low' ? 'selected' : '' ?>
                        >
                            Low
                        </option>

                    </select>

                    <span class="form-hint">
                        Set the default priority for complaints
                        under this category.
                    </span>

                </div>

                <!-- Target Resolution -->
                <div class="profile-form-group">

                    <label for="targetResolution">
                        Target Resolution Time (Hours) *
                    </label>

                    <input
                        type="number"
                        id="targetResolution"
                        name="targetResolution"
                        min="1"
                        step="1"
                        value="<?= escapeHtml($targetResolution) ?>"
                        placeholder="Enter hours"
                        required
                    >

                    <span class="form-hint">
                        Set the target number of hours for resolving
                        complaints under this category.
                    </span>

                </div>

                <!-- Form Actions -->
                <div class="profile-form-actions">

                    <a
                        href="categories.php"
                        class="btn-back"
                    >
                        Cancel
                    </a>

                    <button
                        type="submit"
                        class="profile-update-button"
                    >
                        Save Changes
                    </button>

                </div>

            </form>

        </div>

        <!-- Priority Explanation -->
        <div class="complaint-view-section">

            <h2 class="complaint-view-section-heading">
                Priority Rule
            </h2>

            <p>
                The default priority is a configurable rule.
                The system compares it with the resident's requested
                urgency and flags mismatches for admin review.
                The admin can then review and assign the appropriate priority.
            </p>

        </div>

    </section>

</main>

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

    if (!menuToggle || !navMenu) {
        return;
    }

    function closeMenu() {

        navMenu.classList.remove('is-open');

        menuToggle.setAttribute(
            'aria-expanded',
            'false'
        );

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