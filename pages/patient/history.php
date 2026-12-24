
<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

require_role('patient');

$stmt = $pdo->prepare('SELECT id FROM patients WHERE user_id = ?');
$stmt->execute([$_SESSION['user_id']]);
$patientId = $stmt->fetchColumn();

if (!$patientId) {
    die('Patient account was not found.');
}

$stmt = $pdo->prepare("
    SELECT a.appointment_date,
           a.appointment_time,
           u.full_name AS doctor_name,
           v.diagnosis,
           v.prescription,
           v.notes
    FROM visits v
    JOIN appointments a ON a.id = v.appointment_id
    JOIN doctors d ON d.id = a.doctor_id
    JOIN users u ON u.id = d.user_id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
");

$stmt->execute([$patientId]);
$visits = $stmt->fetchAll();

$pageTitle = 'My visit history';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-head">
    <h1>My visit history</h1>
</div>

<div class="card">
    <h2>Previous visits</h2>

    <?php if (!$visits): ?>
        <p class="muted">You have no previous visits.</p>
    <?php else: ?>

        <table class="table">
            <tr>
                <th>Date</th>
                <th>Doctor</th>
                <th>Diagnosis</th>
                <th>Prescription</th>
                <th>Notes</th>
            </tr>

            <?php foreach ($visits as $visit): ?>
                <tr>
                    <td>
                        <?= e($visit['appointment_date']) ?>
                        <?= e(date('h:i A', strtotime($visit['appointment_time']))) ?>
                    </td>

                    <td><?= e($visit['doctor_name']) ?></td>

                    <td><?= e($visit['diagnosis']) ?></td>

                    <td><?= nl2br(e($visit['prescription'] ?? 'Not provided')) ?></td>

                    <td><?= nl2br(e($visit['notes'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>

    <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

