
<?php
require_once __DIR__ . '/../../../includes/db.php';
require_once __DIR__ . '/../../../includes/auth.php';
require_role('admin');

$errors = [];

$doctor_id = '';
$day_of_week = '';
$start_time = '';
$end_time = '';
$slot_minutes = '30';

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

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $doctor_id = $_POST['doctor_id'] ?? '';
    $day_of_week = $_POST['day_of_week'] ?? '';
    $start_time = $_POST['start_time'] ?? '';
    $end_time = $_POST['end_time'] ?? '';
    $slot_minutes = $_POST['slot_minutes'] ?? '';

    if (!filter_var($doctor_id, FILTER_VALIDATE_INT) ||
        !array_filter($doctors, fn($d) => (int)$d['id'] === (int)$doctor_id)) {
        $errors[] = 'Please select a valid doctor.';
    }

    if (!isset($days[(int)$day_of_week])) {
        $errors[] = 'Please select a valid day.';
    }

    if ($start_time === '' || $end_time === '' || $start_time >= $end_time) {
        $errors[] = 'Start time must be before end time.';
    }

    if (!filter_var($slot_minutes, FILTER_VALIDATE_INT) || (int)$slot_minutes < 1) {
        $errors[] = 'Enter a valid slot duration.';
    }

    if (!$errors) {
        $check = $pdo->prepare("
            SELECT id FROM doctor_schedules
            WHERE doctor_id = ? AND day_of_week = ?
        ");
        $check->execute([$doctor_id, $day_of_week]);

        if ($check->fetch()) {
            $errors[] = 'This doctor already has a schedule on this day.';
        }
    }

    if (!$errors) {
        $stmt = $pdo->prepare("
            INSERT INTO doctor_schedules
            (doctor_id, day_of_week, start_time, end_time, slot_minutes)
            VALUES (?, ?, ?, ?, ?)
        ");

        $stmt->execute([
            $doctor_id,
            $day_of_week,
            $start_time,
            $end_time,
            $slot_minutes
        ]);

        flash('success', 'Doctor schedule was added.');
        redirect('/pages/admin/schedules/index.php');
    }
}

$pageTitle = 'Add schedule';
require __DIR__ . '/../../../includes/header.php';
?>

<div class="card form-card">
    <h1>Add schedule</h1>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endforeach; ?>

    <form method="post">
        <?= csrf_field() ?>

        <label>Doctor
            <select name="doctor_id" required>
                <option value="">Select doctor</option>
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
                <option value="">Select day</option>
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

        <button class="btn btn-primary">Save schedule</button>
        <a class="btn btn-light" href="index.php">Cancel</a>
    </form>
</div>

<?php require __DIR__ . '/../../../includes/footer.php'; ?>

