
<?php
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/auth.php';

require_role('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/pages/admin/schedules/index.php');
}

check_csrf();

$id = filter_input(INPUT_POST, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    flash('error', 'Invalid schedule ID.');
    redirect('/pages/admin/schedules/index.php');
}

$stmt = $pdo->prepare('DELETE FROM doctor_schedules WHERE id = ?');
$stmt->execute([$id]);

if ($stmt->rowCount() > 0) {
    flash('success', 'Doctor schedule was deleted.');
} else {
    flash('error', 'Schedule was not found.');
}

redirect('/pages/admin/schedules/index.php');


