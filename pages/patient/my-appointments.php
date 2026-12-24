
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
    SELECT a.id, a.appointment_date, a.appointment_time,
           a.reason, a.status, a.cancel_reason,
           u.full_name AS doctor_name,
           dep.name AS department_name
    FROM appointments a
    JOIN doctors d ON d.id = a.doctor_id
    JOIN users u ON u.id = d.user_id
    JOIN departments dep ON dep.id = d.department_id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.appointment_time DESC
");

$stmt->execute([$patientId]);
$appointments = $stmt->fetchAll();

$upcoming = [];
$past = [];

$now = new DateTime();

foreach ($appointments as $appointment) {
    $appointmentDate = new DateTime(
        $appointment['appointment_date'] . ' ' .
        $appointment['appointment_time']
    );

    if ($appointmentDate > $now &&
        $appointment['status'] === 'booked') {
        $upcoming[] = $appointment;
    } else {
        $past[] = $appointment;
    }
}

$pageTitle = 'My appointments';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-head">
    <h1>My appointments</h1>
    <a class="btn btn-primary" href="book.php">+ Book appointment</a>
</div>

<div class="card">
    <h2>Upcoming appointments</h2>

    <?php if (!$upcoming): ?>
        <p class="muted">You have no upcoming appointments.</p>
    <?php else: ?>

        <table class="table">
            <tr>
                <th>Doctor</th>
                <th>Department</th>
                <th>Date</th>
                <th>Time</th>
                <th>Reason</th>
                <th>Status</th>
                <th>Action</th>
            </tr>

            <?php foreach ($upcoming as $a): ?>
                <tr>
                    <td><?= e($a['doctor_name']) ?></td>
                    <td><?= e($a['department_name']) ?></td>
                    <td><?= e($a['appointment_date']) ?></td>
                    <td><?= e(date('h:i A', strtotime($a['appointment_time']))) ?></td>
                    <td><?= e($a['reason'] ?? '') ?></td>
                    <td><?= e(ucfirst($a['status'])) ?></td>
                    <td>
                        <form method="post" action="cancel.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="id"
                                value="<?= (int)$a['id'] ?>">

                            <label>Cancellation reason
                                <input type="text" name="cancel_reason"
                                    maxlength="255" required
                                    placeholder="Why are you cancelling?">
                            </label>

                            <button class="btn btn-light btn-sm">
                                Cancel
                            </button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>

    <?php endif; ?>
</div>

<div class="card">
    <h2>Past appointments</h2>

    <?php if (!$past): ?>
        <p class="muted">No past appointments found.</p>
    <?php else: ?>

        <table class="table">
            <tr>
                <th>Doctor</th>
                <th>Department</th>
                <th>Date</th>
                <th>Time</th>
                <th>Status</th>
            </tr>

            <?php foreach ($past as $a): ?>
                <tr>
                    <td><?= e($a['doctor_name']) ?></td>
                    <td><?= e($a['department_name']) ?></td>
                    <td><?= e($a['appointment_date']) ?></td>
                    <td><?= e(date('h:i A', strtotime($a['appointment_time']))) ?></td>
                    <td><?= e(ucfirst($a['status'])) ?></td>
                </tr>
            <?php endforeach; ?>
        </table>

    <?php endif; ?>
</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

