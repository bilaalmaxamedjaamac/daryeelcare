
<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';

require_role('patient');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/patient/my-appointments.php');
}

check_csrf();

$stmt = $pdo->prepare('SELECT id FROM patients WHERE user_id = ?');
$stmt->execute([$_SESSION['user_id']]);
$patientId = $stmt->fetchColumn();

if (!$patientId) {
    die('Patient account was not found.');
}

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);
$cancelReason = trim($_POST['cancel_reason'] ?? '');

if (!$id) {
    flash('error', 'Invalid appointment.');
    redirect('/pages/patient/my-appointments.php');
}

if ($cancelReason === '' || mb_strlen($cancelReason) > 255) {
    flash('error', 'Enter a cancellation reason (maximum 255 characters).');
    redirect('/pages/patient/my-appointments.php');
}

$stmt = $pdo->prepare("
    UPDATE appointments
    SET status = 'cancelled',
        cancel_reason = ?,
        slot_active = NULL
    WHERE id = ?
      AND patient_id = ?
      AND status = 'booked'
      AND (
          appointment_date > CURDATE()
          OR (
              appointment_date = CURDATE()
              AND appointment_time > CURTIME()
          )
      )
");

$stmt->execute([
    $cancelReason,
    $id,
    $patientId
]);

if ($stmt->rowCount() > 0) {
    flash('success', 'Your appointment was cancelled successfully.');
} else {
    flash('error', 'Appointment cannot be cancelled. It may be past, completed, or not yours.');
}

redirect('/pages/patient/my-appointments.php');

