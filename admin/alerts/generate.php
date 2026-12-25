<?php

require_once __DIR__ . '/../../includes/auth_check.php';
requireRole(['admin']);

require_once __DIR__ . '/../../config/supabase.php';

date_default_timezone_set('UTC');

// --------------------------------------------------
// GENERATE ONE ALERT
// --------------------------------------------------

function generateAlert(
    string $type,
    string $title,
    string $message,
    ?int $taskId = null,
    ?int $complaintId = null,
    ?string $scheduledFor = null
): array {

    $alertData = [
        'alertType' => $type,
        'alertTitle' => $title,
        'alertMessage' => $message,
        'taskId' => $taskId,
        'complaintId' => $complaintId,
        'alertStatus' => 'Pending',
        'scheduledFor' => $scheduledFor
    ];

    $result = supabaseRequest(
        'POST',
        'operational_alert',
        $alertData
    );

    // Existing alert rejected by the database unique index.
    if (!$result['success'] && $result['status'] === 409) {
        return [
            'created' => false,
            'duplicate' => true
        ];
    }

    if (!$result['success']) {
        return [
            'created' => false,
            'duplicate' => false,
            'error' => $result['data']
        ];
    }

    return [
        'created' => true,
        'duplicate' => false
    ];
}

// --------------------------------------------------
// 1. LOAD ALERT RULES
// --------------------------------------------------

$now = new DateTimeImmutable('now', new DateTimeZone('UTC'));
$nowString = $now->format('Y-m-d\TH:i:s\Z');

$ruleResult = supabaseRequest(
    'GET',
    'operational_alert_rule',
    null,
    '?select=alertType,isEnabled,reminderHoursBefore'
);

if (!$ruleResult['success'] || !is_array($ruleResult['data'])) {
    exit('Could not load alert rules from Supabase.');
}

$alertRules = [];

foreach ($ruleResult['data'] as $rule) {
    $alertRules[$rule['alertType']] = $rule;
}

// Upcoming maintenance reminder window.
$upcomingHours = (int) (
    $alertRules['Upcoming Maintenance']['reminderHoursBefore'] ?? 24
);

$upcomingLimit = $now->modify('+' . $upcomingHours . ' hours');

// Unresolved complaint threshold.
$unresolvedHours = (int) (
    $alertRules['Unresolved Complaint']['reminderHoursBefore'] ?? 24
);

$unresolvedThreshold = $now->modify(
    '-' . $unresolvedHours . ' hours'
);

$createdCount = 0;
$duplicateCount = 0;
$errors = [];

// --------------------------------------------------
// 2. CHECK MAINTENANCE TASKS
// --------------------------------------------------

$taskResult = supabaseRequest(
    'GET',
    'maintenance_task',
    null,
    '?select=taskId,taskTitle,taskDescription,taskPriority,taskStatus,deadline'
);

if (!$taskResult['success'] || !is_array($taskResult['data'])) {

    $errors[] = 'Could not retrieve maintenance tasks.';

} else {

    foreach ($taskResult['data'] as $task) {

        $taskId = (int) $task['taskId'];
        $taskTitle = trim($task['taskTitle'] ?? '');

        if ($taskTitle === '') {
            $taskTitle = 'Maintenance task #' . $taskId;
        }

        $status = $task['taskStatus'] ?? '';
        $deadlineValue = $task['deadline'] ?? null;

        if (!$deadlineValue) {
            continue;
        }

        try {
            $deadline = new DateTimeImmutable(
                $deadlineValue,
                new DateTimeZone('UTC')
            );
        } catch (Exception $e) {
            continue;
        }

        // Ignore completed or invalid tasks.
        if (in_array($status, ['Completed', 'Invalid'], true)) {
            continue;
        }

        // ------------------------------------------
        // 2A. OVERDUE MAINTENANCE
        // ------------------------------------------

        if ($deadline < $now) {

            if (
                !empty(
                    $alertRules['Overdue Maintenance']['isEnabled']
                )
            ) {

                $result = generateAlert(
                    'Overdue Maintenance',
                    'Overdue Maintenance: ' . $taskTitle,
                    'Maintenance task "' . $taskTitle .
                    '" passed its deadline on ' .
                    $deadline->format('d M Y, H:i') . ' UTC.',
                    $taskId
                );

                if ($result['created']) {
                    $createdCount++;
                } elseif (!empty($result['duplicate'])) {
                    $duplicateCount++;
                } else {
                    $errors[] =
                        'Failed to create overdue alert for task #' .
                        $taskId . '.';
                }
            }

        // ------------------------------------------
        // 2B. UPCOMING MAINTENANCE
        // ------------------------------------------

        } elseif (
            $status === 'Scheduled' &&
            $deadline <= $upcomingLimit &&
            !empty(
                $alertRules['Upcoming Maintenance']['isEnabled']
            )
        ) {

            $result = generateAlert(
                'Upcoming Maintenance',
                'Upcoming Maintenance: ' . $taskTitle,
                'Maintenance task "' . $taskTitle .
                '" is scheduled to reach its deadline on ' .
                $deadline->format('d M Y, H:i') . ' UTC.',
                $taskId,
                null,
                $deadline->format('Y-m-d\TH:i:s\Z')
            );

            if ($result['created']) {
                $createdCount++;
            } elseif (!empty($result['duplicate'])) {
                $duplicateCount++;
            } else {
                $errors[] =
                    'Failed to create upcoming alert for task #' .
                    $taskId . '.';
            }
        }
    }
}

// --------------------------------------------------
// 3. CHECK UNRESOLVED COMPLAINTS
// --------------------------------------------------

$complaintResult = supabaseRequest(
    'GET',
    'complaint',
    null,
    '?select=complaintId,title,complaintStatus,createdTime'
);

if (
    !$complaintResult['success'] ||
    !is_array($complaintResult['data'])
) {

    $errors[] = 'Could not retrieve complaints.';

} elseif (
    !empty($alertRules['Unresolved Complaint']['isEnabled'])
) {

    foreach ($complaintResult['data'] as $complaint) {

        $complaintId = (int) $complaint['complaintId'];

        $status = strtolower(trim(
            $complaint['complaintStatus'] ?? ''
        ));

        // Ignore complaints that are no longer unresolved.
        if (in_array(
            $status,
            ['fixed', 'resolved', 'closed', 'invalid', 'rejected'],
            true
        )) {
            continue;
        }

        if (empty($complaint['createdTime'])) {
            continue;
        }

        try {
            $createdTime = new DateTimeImmutable(
                $complaint['createdTime'],
                new DateTimeZone('UTC')
            );
        } catch (Exception $e) {
            continue;
        }

        // Only alert when the complaint has been unresolved
        // for at least the configured number of hours.
        if ($createdTime > $unresolvedThreshold) {
            continue;
        }

        $title = trim($complaint['title'] ?? '');

        if ($title === '') {
            $title = 'Complaint #' . $complaintId;
        }

        $thresholdTime = $createdTime->modify(
            '+' . $unresolvedHours . ' hours'
        );

        $result = generateAlert(
            'Unresolved Complaint',
            'Unresolved Complaint: ' . $title,
            'Complaint "' . $title .
            '" has remained unresolved for at least ' .
            $unresolvedHours . ' hours. The alert threshold was reached on ' .
            $thresholdTime->format('d M Y, H:i') . ' UTC.',
            null,
            $complaintId
        );

        if ($result['created']) {
            $createdCount++;
        } elseif (!empty($result['duplicate'])) {
            $duplicateCount++;
        } else {
            $errors[] =
                'Failed to create alert for complaint #' .
                $complaintId . '.';
        }
    }
}

// --------------------------------------------------
// 4. DISPLAY GENERATION RESULTS
// --------------------------------------------------

header('Content-Type: text/html; charset=UTF-8');

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Generate Operational Alerts</title>
    <link rel="stylesheet" href="/aparcoCare+/assets/css/style.css?v=6">
</head>
<body>

<main class="page-container">

    <div class="page-header">
        <div>
            <h1>Alert Generation Results</h1>
            <p>Automatic maintenance and complaint alert check.</p>
        </div>
    </div>

    <section class="content-panel">

        <h2>Generation Summary</h2>

        <p>
            <strong>New alerts created:</strong>
            <?= $createdCount ?>
        </p>

        <p>
            <strong>Duplicate alerts skipped:</strong>
            <?= $duplicateCount ?>
        </p>

        <p>
            <strong>Checked at (UTC):</strong>
            <?= htmlspecialchars(
                $nowString,
                ENT_QUOTES,
                'UTF-8'
            ) ?>
        </p>

        <?php if (!empty($errors)): ?>

            <h3>Issues encountered</h3>

            <ul>
                <?php foreach ($errors as $error): ?>
                    <li>
                        <?= htmlspecialchars(
                            $error,
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </li>
                <?php endforeach; ?>
            </ul>

        <?php else: ?>

            <p>Alert generation completed without reported errors.</p>

        <?php endif; ?>

        <p>
            <a class="btn-primary" href="index.php">
                View Alerts
            </a>

            <a class="btn-secondary" href="../dashboard.php">
                Back to Dashboard
            </a>
        </p>

    </section>

</main>
</body>
</html>