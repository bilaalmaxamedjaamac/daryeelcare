
<?php
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/auth.php';
require_role('admin');

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id) {
    redirect('/pages/admin/schedules/index.php');
}

$stmt = $pdo->prepare('SELECT * FROM doctor_schedules WHERE id = ?');
$stmt->execute([$id]);
$schedule = $stmt->fetch();

if (!$schedule) {
    redirect('/pages/admin/schedules/index.php');
}

$doctors = $pdo->query("
    SELECT d.id, u.full_name
    FROM doctors d
    JOIN users u ON u.id = d.user_id
    ORDER BY u.full_name
")->fetchAll();

$days = [
    1 => 'Monday',
    2 => 'Tuesday',
    3 => 'Wednesday',
    4 => 'Thursday',
    5 => 'Friday',
    6 => 'Saturday',
    7 => 'Sunday'
];

$errors = [];

$doctor_id = $schedule['doctor_id'];
$day_of_week = $schedule['day_of_week'];
$start_time = substr($schedule['start_time'], 0, 5);
$end_time = substr($schedule['end_time'], 0, 5);
$slot_minutes = $schedule['slot_minutes'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $doctor_id = $_POST['doctor_id'] ?? '';
    $day_of_week = $_POST['day_of_week'] ?? '';
    $start_time = $_POST['start_time'] ?? '';
    $end_time = $_POST['end_time'] ?? '';
    $slot_minutes = $_POST['slot_minutes'] ?? '';

    $validDoctor = false;

    foreach ($doctors as $doctor) {
        if ((string)$doctor['id'] === (string)$doctor_id) {
            $validDoctor = true;
            break;
        }
    }

    if (!$validDoctor) {
        $errors[] = 'Please select a valid doctor.';
    }

    if (!isset($days[(int)$day_of_week])) {
        $errors[] = 'Please select a valid day.';
    }

    if (
        !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $start_time) ||
        !preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $end_time) ||
        $start_time >= $end_time
    ) {
        $errors[] = 'Start time must be before end time.';
    }

    if (!filter_var($slot_minutes, FILTER_VALIDATE_INT) ||
        (int)$slot_minutes < 1) {
        $errors[] = 'Enter a valid slot duration.';
    }

    if (!$errors) {
        $check = $pdo->prepare("
            SELECT id FROM doctor_schedules
            WHERE doctor_id = ?
            AND day_of_week = ?
            AND id != ?
        ");
        $check->execute([$doctor_id, $day_of_week, $id]);

        if ($check->fetch()) {
            $errors[] = 'This doctor already has a schedule on this day.';
        }
    }

    if (!$errors) {
        $update = $pdo->prepare("
            UPDATE doctor_schedules
            SET doctor_id = ?,
                day_of_week = ?,
                start_time = ?,
                end_time = ?,
                slot_minutes = ?
            WHERE id = ?
        ");

        $update->execute([
            $doctor_id,
            $day_of_week,
            $start_time,
            $end_time,
            $slot_minutes,
            $id
        ]);

        flash('success', 'Doctor schedule was updated.');
        redirect('/pages/admin/schedules/index.php');
    }
}

$pageTitle = 'Edit schedule';
require __DIR__ . '/../../../includes/header.php';
?>

<div class="card form-card">
    <h1>Edit schedule</h1>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endforeach; ?>

    <form method="post">
        <?= csrf_field() ?>

        <label>Doctor
            <select name="doctor_id" required>
                <?php foreach ($doctors as $doctor): ?>
                    <option value="<?= (int)$doctor['id'] ?>"
                        <?= (string)$doctor_id === (string)$doctor['id'] ? 'selected' : '' ?>>
                        <?= e($doctor['full_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Day
            <select name="day_of_week" required>
                <?php foreach ($days as $number => $day): ?>
                    <option value="<?= $number ?>"
                        <?= (string)$day_of_week === (string)$number ? 'selected' : '' ?>>
                        <?= e($day) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Start time
            <input type="time" name="start_time"
                value="<?= e($start_time) ?>" required>
        </label>

        <label>End time
            <input type="time" name="end_time"
                value="<?= e($end_time) ?>" required>
        </label>

        <label>Slot minutes
            <input type="number" name="slot_minutes"
                value="<?= e($slot_minutes) ?>" min="1" required>
        </label>

        <button class="btn btn-primary">Update Schedule</button>
        <a class="btn btn-light" href="index.php">Cancel</a>
    </form>
</div>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>


