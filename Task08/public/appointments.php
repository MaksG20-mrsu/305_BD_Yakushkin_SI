
<?php
require_once __DIR__ . '/../db.php';

$errors = [];
$success = '';

$serviceId = (int)($_POST['service_id'] ?? $_GET['service_id'] ?? 0);
$masterId = (int)($_POST['master_id'] ?? $_GET['master_id'] ?? 0);
$visitDate = $_POST['visit_date'] ?? $_GET['visit_date'] ?? '';

$services = $pdo->query(
    'SELECT service_id, service_name, duration_minutes, price
     FROM services WHERE is_active = 1 ORDER BY service_name'
)->fetchAll();

$masters = [];
$slots = [];
$selectedService = null;

if ($serviceId > 0) {
    $stmt = $pdo->prepare(
        'SELECT * FROM services
         WHERE service_id = :id AND is_active = 1'
    );
    $stmt->execute(['id' => $serviceId]);
    $selectedService = $stmt->fetch();

    if ($selectedService) {
        $stmt = $pdo->prepare(
            'SELECT m.master_id, m.last_name, m.first_name
             FROM masters m
             JOIN master_services ms ON ms.master_id = m.master_id
             WHERE ms.service_id = :service_id
               AND m.is_active = 1
             ORDER BY m.last_name, m.first_name'
        );
        $stmt->execute(['service_id' => $serviceId]);
        $masters = $stmt->fetchAll();
    }
}

$dateObject = DateTime::createFromFormat('!Y-m-d', $visitDate);
$dateValid = $dateObject && $dateObject->format('Y-m-d') === $visitDate;

if ($dateValid && $selectedService && $masterId > 0) {
    $masterExists = false;

    foreach ($masters as $master) {
        if ((int)$master['master_id'] === $masterId) {
            $masterExists = true;
            break;
        }
    }

    if ($masterExists) {
        $weekday = (int)$dateObject->format('w');

        $stmt = $pdo->prepare(
            'SELECT start_time, end_time
             FROM master_schedule
             WHERE master_id = :master_id AND weekday = :weekday'
        );
        $stmt->execute([
            'master_id' => $masterId,
            'weekday' => $weekday
        ]);
        $workPeriods = $stmt->fetchAll();

        $duration = (int)$selectedService['duration_minutes'];

        $busyStmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM appointments
             WHERE master_id = :master_id
               AND status IN ('planned', 'confirmed')
               AND datetime(start_at) < datetime(:end_at)
               AND datetime(end_at) > datetime(:start_at)"
        );

        foreach ($workPeriods as $period) {
            $periodStart = strtotime($visitDate . ' ' . $period['start_time']);
            $periodEnd = strtotime($visitDate . ' ' . $period['end_time']);

            for ($time = $periodStart; $time + $duration * 60 <= $periodEnd; $time += 1800) {
                $startAt = date('Y-m-d H:i:s', $time);
                $endAt = date('Y-m-d H:i:s', $time + $duration * 60);

                if ($time < time()) {
                    continue;
                }

                $busyStmt->execute([
                    'master_id' => $masterId,
                    'start_at' => $startAt,
                    'end_at' => $endAt
                ]);

                if ((int)$busyStmt->fetchColumn() === 0) {
                    $slots[] = date('H:i', $time);
                }
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['book'])) {
    $lastName = trim($_POST['last_name'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $chosenTime = $_POST['chosen_time'] ?? '';

    if ($lastName === '' || $firstName === '' || $phone === '') {
        $errors[] = 'Заполните фамилию, имя и телефон клиента.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Укажите корректный email.';
    }

    if (!$dateValid || !$selectedService || $masterId <= 0) {
        $errors[] = 'Выберите услугу, мастера и корректную дату.';
    }

    if (!in_array($chosenTime, $slots, true)) {
        $errors[] = 'Выбранное время недоступно. Обновите страницу и выберите другое.';
    }

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'SELECT client_id FROM clients WHERE phone = :phone'
            );
            $stmt->execute(['phone' => $phone]);
            $clientId = $stmt->fetchColumn();

            if (!$clientId) {
                $stmt = $pdo->prepare(
                    'INSERT INTO clients (last_name, first_name, phone, email)
                     VALUES (:last_name, :first_name, :phone, :email)'
                );
                $stmt->execute([
                    'last_name' => $lastName,
                    'first_name' => $firstName,
                    'phone' => $phone,
                    'email' => $email !== '' ? $email : null
                ]);
                $clientId = (int)$pdo->lastInsertId();
            }

            $startAt = $visitDate . ' ' . $chosenTime . ':00';
            $endAt = date(
                'Y-m-d H:i:s',
                strtotime($startAt) + (int)$selectedService['duration_minutes'] * 60
            );

            $stmt = $pdo->prepare(
                "INSERT INTO appointments
                 (client_id, master_id, start_at, end_at, status)
                 VALUES (:client_id, :master_id, :start_at, :end_at, 'planned')"
            );
            $stmt->execute([
                'client_id' => $clientId,
                'master_id' => $masterId,
                'start_at' => $startAt,
                'end_at' => $endAt
            ]);

            $appointmentId = (int)$pdo->lastInsertId();

            $stmt = $pdo->prepare(
                'INSERT INTO appointment_services
                 (appointment_id, service_id, service_name_snapshot,
                  duration_snapshot, price_snapshot)
                 VALUES (:appointment_id, :service_id, :service_name,
                         :duration, :price)'
            );
            $stmt->execute([
                'appointment_id' => $appointmentId,
                'service_id' => $serviceId,
                'service_name' => $selectedService['service_name'],
                'duration' => $selectedService['duration_minutes'],
                'price' => $selectedService['price']
            ]);

            $pdo->commit();
            $success = 'Предварительная запись успешно создана!';
            $slots = [];
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Не удалось создать запись. Возможно, время уже занято.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Предварительная запись</title>
    <style>
        body { font-family: Arial; max-width: 800px; margin: 30px auto; padding: 20px; }
        label { display: block; margin: 15px 0; }
        input, select { padding: 9px; width: 100%; max-width: 400px; box-sizing: border-box; }
        button { padding: 10px 20px; margin-top: 15px; }
        .success { color: green; }
        .error { color: darkred; }
        .hint { color: #555; }
    </style>
</head>
<body>
    <h1>Предварительная запись на СТО</h1>
    <a href="index.php">На главную</a>

    <?php if ($success): ?>
        <p class="success"><?= htmlspecialchars($success) ?></p>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    <?php endforeach; ?>

    <form method="get">
        <h2>1. Выберите услугу</h2>
        <label>Услуга:
            <select name="service_id" required onchange="this.form.submit()">
                <option value="">Выберите услугу</option>
                <?php foreach ($services as $service): ?>
                    <option value="<?= (int)$service['service_id'] ?>"
                        <?= $serviceId === (int)$service['service_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($service['service_name']) ?>
                        (<?= (int)$service['duration_minutes'] ?> мин.)
                    </option>
                <?php endforeach; ?>
            </select>
        </label>
    </form>

    <?php if ($selectedService): ?>
        <form method="get">
            <input type="hidden" name="service_id" value="<?= $serviceId ?>">

            <h2>2. Выберите мастера</h2>
            <label>Мастер:
                <select name="master_id" required onchange="this.form.submit()">
                    <option value="">Выберите мастера</option>
                    <?php foreach ($masters as $master): ?>
                        <option value="<?= (int)$master['master_id'] ?>"
                            <?= $masterId === (int)$master['master_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($master['last_name'] . ' ' . $master['first_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </label>

            <?php if (!$masters): ?>
                <p class="hint">Пока нет мастеров, назначенных на эту услугу.</p>
            <?php endif; ?>
        </form>
    <?php endif; ?>

    <?php if ($selectedService && $masterId > 0 && $masters): ?>
        <form method="get">
            <input type="hidden" name="service_id" value="<?= $serviceId ?>">
            <input type="hidden" name="master_id" value="<?= $masterId ?>">

            <h2>3. Выберите дату</h2>
            <label>Дата посещения:
                <input type="date" name="visit_date"
                       min="<?= date('Y-m-d') ?>"
                       value="<?= htmlspecialchars($visitDate) ?>"
                       required onchange="this.form.submit()">
            </label>
        </form>
    <?php endif; ?>

    <?php if ($dateValid && $selectedService && $masterId > 0): ?>
        <h2>4. Данные клиента и свободное время</h2>

        <?php if (!$slots): ?>
            <p class="hint">На выбранную дату свободного времени нет.</p>
        <?php else: ?>
            <form method="post">
                <input type="hidden" name="service_id" value="<?= $serviceId ?>">
                <input type="hidden" name="master_id" value="<?= $masterId ?>">
                <input type="hidden" name="visit_date" value="<?= htmlspecialchars($visitDate) ?>">

                <label>Свободное время:
                    <select name="chosen_time" required>
                        <option value="">Выберите время</option>
                        <?php foreach ($slots as $slot): ?>
                            <option value="<?= htmlspecialchars($slot) ?>">
                                <?= htmlspecialchars($slot) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>

                <label>Фамилия клиента:
                    <input type="text" name="last_name" required>
                </label>

                <label>Имя клиента:
                    <input type="text" name="first_name" required>
                </label>

                <label>Телефон:
                    <input type="tel" name="phone" required>
                </label>

                <label>Email:
                    <input type="email" name="email">
                </label>

                <button type="submit" name="book" value="1">
                    Создать запись
                </button>
            </form>
        <?php endif; ?>
    <?php endif; ?>
</body>
</html>
