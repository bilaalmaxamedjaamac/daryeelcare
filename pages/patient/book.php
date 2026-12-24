
<?php
require_once __DIR__ . '/../../includes/db.php';
require_once __DIR__ . '/../../includes/auth.php';
require_role('patient');

$errors = [];
$freeTimes = [];

$departments = $pdo->query("
    SELECT id, name FROM departments ORDER BY name
")->fetchAll();

$department_id = $_GET['department_id'] ?? '';
$doctor_id = $_GET['doctor_id'] ?? '';
$date = $_GET['date'] ?? '';

$reason = '';

$doctors = [];

if ($department_id && filter_var($department_id, FILTER_VALIDATE_INT)) {
    $stmt = $pdo->prepare("
        SELECT d.id, u.full_name
        FROM doctors d
        JOIN users u ON u.id = d.user_id
        WHERE d.department_id = ?
        ORDER BY u.full_name
    ");
    $stmt->execute([$department_id]);
    $doctors = $stmt->fetchAll();
}

// Find the patient belonging to the logged-in user
$stmt = $pdo->prepare('SELECT id FROM patients WHERE user_id = ?');
$stmt->execute([$_SESSION['user_id']]);
$patientId = $stmt->fetchColumn();

if (!$patientId) {
    die('Patient account was not found.');
}

// Validate appointment date
function validBookingDate($date) {
    $selected = DateTime::createFromFormat('!Y-m-d', $date);

    if (!$selected || $selected->format('Y-m-d') !== $date) {
        return false;
    }

    $today = new DateTime('today');
    $lastDay = (clone $today)->modify('+30 days');

    return $selected > $today && $selected <= $lastDay;
}

// Get available times for a doctor and date
function getFreeTimes($pdo, $doctorId, $date) {
    $day = (int) date('N', strtotime($date));

    $stmt = $pdo->prepare("
        SELECT start_time, end_time, slot_minutes
        FROM doctor_schedules
        WHERE doctor_id = ? AND day_of_week = ?
    ");
    $stmt->execute([$doctorId, $day]);
    $schedule = $stmt->fetch();

    if (!$schedule) {
        return [];
    }

    $stmt = $pdo->prepare("
        SELECT appointment_time
        FROM appointments
        WHERE doctor_id = ?
        AND appointment_date = ?
        AND slot_active = 1
    ");
    $stmt->execute([$doctorId, $date]);

    $taken = array_map(
        fn($t) => substr($t, 0, 5),
        $stmt->fetchAll(PDO::FETCH_COLUMN)
    );

    $free = [];

    $time = strtotime($schedule['start_time']);
    $end = strtotime($schedule['end_time']);

    while ($time < $end) {
        $current = date('H:i', $time);

        // Do not show past times on today's date
        if (
            !in_array($current, $taken, true) &&
            ($date !== date('Y-m-d') || $current > date('H:i'))
        ) {
            $free[] = $current;
        }

        $time += (int)$schedule['slot_minutes'] * 60;
    }

    return $free;
}

// Part 1: Show free times
if ($_SERVER['REQUEST_METHOD'] === 'GET' &&
    isset($_GET['show_times'])) {

    if (!validBookingDate($date)) {
        $errors[] = 'Choose a date within the next 30 days.';
    }

    if (!$doctor_id || !filter_var($doctor_id, FILTER_VALIDATE_INT)) {
        $errors[] = 'Please select a doctor.';
    }

    if (!$errors) {
        $check = $pdo->prepare("
            SELECT id FROM doctors
            WHERE id = ? AND department_id = ?
        ");
        $check->execute([$doctor_id, $department_id]);

        if (!$check->fetch()) {
            $errors[] = 'Invalid doctor selection.';
        } else {
            $freeTimes = getFreeTimes($pdo, $doctor_id, $date);

            if (!$freeTimes) {
                $errors[] = 'No free times are available for this doctor on this date.';
            }
        }
    }
}

// Part 2: Save appointment
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    check_csrf();

    $department_id = $_POST['department_id'] ?? '';
    $doctor_id = $_POST['doctor_id'] ?? '';
    $date = $_POST['date'] ?? '';
    $selectedTime = $_POST['appointment_time'] ?? '';
    $reason = trim($_POST['reason'] ?? '');

    if (!validBookingDate($date)) {
        $errors[] = 'Choose a future date within 30 days.';
    }

    if (!$doctor_id || !filter_var($doctor_id, FILTER_VALIDATE_INT)) {
        $errors[] = 'Please select a valid doctor.';
    }

    if (strlen($reason) > 255) {
        $errors[] = 'Reason must not exceed 255 characters.';
    }

    if (!$errors) {
        $check = $pdo->prepare("
            SELECT id FROM doctors
            WHERE id = ? AND department_id = ?
        ");
        $check->execute([$doctor_id, $department_id]);

        if (!$check->fetch()) {
            $errors[] = 'Invalid doctor selection.';
        }
    }

    if (!$errors) {
        // Recheck schedule and availability on the server
        $freeTimes = getFreeTimes($pdo, $doctor_id, $date);

        if (!in_array($selectedTime, $freeTimes, true)) {
            $errors[] = 'This time is no longer available. Please choose another time.';
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare("
                INSERT INTO appointments
                (patient_id, doctor_id, appointment_date,
                 appointment_time, reason, status, slot_active)
                VALUES (?, ?, ?, ?, ?, 'booked', 1)
            ");

            $stmt->execute([
                $patientId,
                $doctor_id,
                $date,
                $selectedTime,
                $reason ?: null
            ]);

            flash('success', 'Your appointment was booked successfully.');
            redirect('/pages/patient/my-appointments.php');

        } catch (PDOException $e) {
            $errors[] = 'This time has already been booked. Please choose another time.';
        }
    }

    // Refresh free times after an unsuccessful booking
    if (!$errors || $errors) {
        if (validBookingDate($date) &&
            $doctor_id &&
            filter_var($doctor_id, FILTER_VALIDATE_INT)) {
            $freeTimes = getFreeTimes($pdo, $doctor_id, $date);
        }
    }
}

$pageTitle = 'Book an appointment';
require __DIR__ . '/../../includes/header.php';
?>

<div class="page-head">
    <h1>Book an appointment</h1>
</div>

<div class="card form-card">

    <h2>Find available times</h2>

    <?php foreach ($errors as $error): ?>
        <div class="alert alert-error"><?= e($error) ?></div>
    <?php endforeach; ?>

    <!-- Part 1: Search -->
    <form method="get">

        <label>Department
            <select name="department_id" required>
                <option value="">Select department</option>

                <?php foreach ($departments as $department): ?>
                    <option value="<?= (int)$department['id'] ?>"
                        <?= (string)$department_id === (string)$department['id'] ? 'selected' : '' ?>>
                        <?= e($department['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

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

        <label>Appointment date
            <input type="date" name="date"
                min="<?= date('Y-m-d', strtotime('+1 day')) ?>"
                max="<?= date('Y-m-d', strtotime('+30 days')) ?>"
                value="<?= e($date) ?>" required>
        </label>

        <button class="btn btn-primary" name="show_times" value="1">
            Show free times
        </button>

    </form>

    <?php if ($freeTimes): ?>

        <hr>

        <h2>Available times</h2>

        <!-- Part 2: Book -->
        <form method="post">

            <?= csrf_field() ?>

            <input type="hidden" name="department_id"
                value="<?= e($department_id) ?>">

            <input type="hidden" name="doctor_id"
                value="<?= e($doctor_id) ?>">

            <input type="hidden" name="date"
                value="<?= e($date) ?>">

            <?php foreach ($freeTimes as $time): ?>
                <label>
                    <input type="radio"
                        name="appointment_time"
                        value="<?= e($time) ?>" required>
                    <?= e(date('h:i A', strtotime($time))) ?>
                </label>
            <?php endforeach; ?>

            <label>Reason for appointment
                <textarea name="reason" rows="3"
                    maxlength="255"
                    placeholder="Write your reason..."
                    required><?= e($reason) ?></textarea>
            </label>

            <button class="btn btn-primary">
                Book appointment
            </button>

        </form>

    <?php endif; ?>

</div>

<?php require __DIR__ . '/../../includes/footer.php'; ?>

