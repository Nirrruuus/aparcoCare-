<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$username = $_SESSION['username'] ?? 'Admin';

function escapeHtml($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$allowedTypes = [
    'Overdue Maintenance',
    'Unresolved Complaint',
    'Upcoming Maintenance'
];

$message = '';
$error = '';

// Update all alert rules together
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $submittedRules = $_POST['rules'] ?? [];
    $hasError = false;

    foreach ($allowedTypes as $type) {

        $ruleId = filter_var(
            $submittedRules[$type]['ruleId'] ?? null,
            FILTER_VALIDATE_INT
        );

        $isEnabled = ($submittedRules[$type]['isEnabled'] ?? '0') === '1';

        $hours = filter_var(
            $submittedRules[$type]['reminderHoursBefore'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            !$ruleId ||
            $hours === false ||
            $hours === null ||
            $hours < 1 ||
            $hours > 720
        ) {
            $error = 'Please check your settings. Reminder hours must be between 1 and 720.';
            $hasError = true;
            break;
        }

        $updateResult = supabaseRequest(
            'PATCH',
            'operational_alert_rule',
            [
                'isEnabled' => $isEnabled,
                'reminderHoursBefore' => $hours,
                'updatedAt' => gmdate('Y-m-d\TH:i:s\Z')
            ],
            '?ruleId=eq.' . $ruleId .
            '&alertType=eq.' . rawurlencode($type)
        );

        if (!$updateResult['success']) {

            $error = 'Could not save all alert settings. Please try again.';

            if (is_string($updateResult['data'])) {
                $error .= ' ' . $updateResult['data'];
            } elseif (is_array($updateResult['data'])) {
                $error .= ' ' . ($updateResult['data']['message'] ?? '');
            }

            $hasError = true;
            break;
        }
    }

    if (!$hasError) {
        header('Location: settings.php?message=saved');
        exit;
    }
}

if (($_GET['message'] ?? '') === 'saved') {
    $message = 'All alert settings saved successfully!';
}

// Retrieve alert rules
$result = supabaseRequest(
    'GET',
    'operational_alert_rule',
    null,
    '?select=ruleId,alertType,isEnabled,reminderHoursBefore,updatedAt&order=ruleId.asc'
);

$rules = [];

if ($result['success'] && is_array($result['data'])) {

    foreach ($result['data'] as $rule) {
        $rules[$rule['alertType']] = $rule;
    }

} else {
    $error = $error !== ''
        ? $error
        : 'Could not load alert rules. Please check your Supabase connection.';
}

$allRulesFound = true;

foreach ($allowedTypes as $type) {
    if (!isset($rules[$type])) {
        $allRulesFound = false;
        break;
    }
}

if (!$allRulesFound && $error === '') {
    $error = 'One or more alert rules could not be found. Please check the operational_alert_rule table in Supabase.';
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Alert Settings | aparcoCare+</title>
    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=7">
</head>

<body>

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
        >☰</button>

        <nav class="nav-menu" id="navMenu">
            <a href="../dashboard.php" class="nav-link">Home</a>
            <a href="../profile.php" class="nav-link">Profile</a>
            <a href="../../chat/index.php" class="nav-link">Chat</a>
            <a href="../../auth/logout.php" class="nav-link">
                Log Out, <?= escapeHtml($username) ?>
            </a>
        </nav>

    </div>
</header>

<main class="page-container profile-page-container">

    <?php if ($message !== ''): ?>
        <div class="profile-message profile-success">
            <?= escapeHtml($message) ?>
        </div>
    <?php endif; ?>

    <?php if ($error !== ''): ?>
        <div class="profile-message profile-error">
            <?= escapeHtml($error) ?>
        </div>
    <?php endif; ?>
    <?php if ($allRulesFound): ?>

        <section class="profile-card">
                <div class="profile-heading">
                    <h2>Alert Settings</h2>
        </div>


            <form method="POST" action="settings.php">

                <?php foreach ($allowedTypes as $index => $type): ?>

                    <?php $rule = $rules[$type]; ?>

                    <div class="profile-form-group">

                        <h2><?= escapeHtml($type) ?></h2>

                        <input
                            type="hidden"
                            name="rules[<?= escapeHtml($type) ?>][ruleId]"
                            value="<?= (int) $rule['ruleId'] ?>"
                        >

                        <label>
                            <input
                                type="hidden"
                                name="rules[<?= escapeHtml($type) ?>][isEnabled]"
                                value="0"
                            >

                            <input
                                type="checkbox"
                                name="rules[<?= escapeHtml($type) ?>][isEnabled]"
                                value="1"
                                <?= !empty($rule['isEnabled']) ? 'checked' : '' ?>
                            >

                            Enable this alert type
                        </label>

                        <label for="hours-<?= (int) $rule['ruleId'] ?>">
                            Reminder hours before deadline
                        </label>

                        <input
                            type="number"
                            id="hours-<?= (int) $rule['ruleId'] ?>"
                            name="rules[<?= escapeHtml($type) ?>][reminderHoursBefore]"
                            min="1"
                            max="720"
                            required
                            value="<?= (int) $rule['reminderHoursBefore'] ?>"
                        >

                        <small class="form-hint">
                            Allowed range: 1–720 hours.
                        </small>

                    </div>

                    <?php if ($index < count($allowedTypes) - 1): ?>
                        <hr>
                    <?php endif; ?>

                <?php endforeach; ?>

                <div class="profile-form-actions">
                    <button type="submit" class="profile-update-button">
                        Save Settings
                    </button>
                </div>
                 <div class="profile-form-actions">
                    <a href="index.php" class="btn-back">
                         Back
                 </a>
                </div>
            </form>
        </section>
    <?php endif; ?>
</main>

<script>
const menuToggle = document.getElementById('menuToggle');
const navMenu = document.getElementById('navMenu');

if (menuToggle && navMenu) {

    menuToggle.addEventListener('click', function () {
        const isOpen = navMenu.classList.toggle('is-open');
        menuToggle.setAttribute('aria-expanded', String(isOpen));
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
</script>
</body>
</html>