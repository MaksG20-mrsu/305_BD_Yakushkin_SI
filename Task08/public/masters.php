
<?php

require_once __DIR__ . '/../db.php';

$errors = [];
$success = '';

$services = $pdo->query(
    'SELECT service_id, service_name FROM services
     WHERE is_active = 1 ORDER BY service_name'
)->fetchAll();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $lastName = trim($_POST['last_name'] ?? '');
    $firstName = trim($_POST['first_name'] ?? '');
    $middleName = trim($_POST['middle_name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $selectedServices = $_POST['services'] ?? [];

    if ($lastName === '' || $firstName === '' || $phone === '') {
        $errors[] = 'Заполните фамилию, имя и телефон.';
    }

    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = 'Укажите корректный email.';
    }

    if (!is_array($selectedServices)) {
        $selectedServices = [];
    }

    $selectedServices = array_unique(
        array_filter($selectedServices, 'ctype_digit')
    );

    if (!$errors) {
        try {
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                'INSERT INTO masters
                 (last_name, first_name, middle_name, phone, email)
                 VALUES (:last_name, :first_name, :middle_name, :phone, :email)'
            );

            $stmt->execute([
                'last_name' => $lastName,
                'first_name' => $firstName,
                'middle_name' => $middleName !== '' ? $middleName : null,
                'phone' => $phone,
                'email' => $email !== '' ? $email : null
            ]);

            $masterId = (int)$pdo->lastInsertId();

            $link = $pdo->prepare(
                'INSERT INTO master_services (master_id, service_id)
                 VALUES (:master_id, :service_id)'
            );

            foreach ($selectedServices as $serviceId) {
                $link->execute([
                    'master_id' => $masterId,
                    'service_id' => (int)$serviceId
                ]);
            }

            $pdo->commit();
            $success = 'Мастер успешно добавлен.';
        } catch (PDOException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $errors[] = 'Не удалось добавить мастера. Проверьте уникальность телефона и email.';
        }
    }
}

$masters = $pdo->query(
    'SELECT master_id, last_name, first_name
     FROM masters ORDER BY last_name, first_name'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>Добавление мастера</title>
    <style>
        body { font-family: Arial; max-width: 800px; margin: 30px auto; padding: 20px; }
        label { display: block; margin-top: 12px; }
        input { padding: 8px; width: 100%; max-width: 400px; box-sizing: border-box; }
        .service { margin: 8px 0; }
        .service input { width: auto; }
        button { margin-top: 20px; padding: 10px 20px; }
        .success { color: green; }
        .error { color: darkred; }
    </style>
</head>
<body>
    <h1>Добавление мастера</h1>
    <a href="index.php">На главную</a>

    <?php if ($success): ?>
        <p class="success"><?= htmlspecialchars($success) ?></p>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    <?php endforeach; ?>

    <form method="post">
        <label>Фамилия *
            <input type="text" name="last_name" required>
        </label>

        <label>Имя *
            <input type="text" name="first_name" required>
        </label>

        <label>Отчество
            <input type="text" name="middle_name">
        </label>

        <label>Телефон *
            <input type="tel" name="phone" required>
        </label>

        <label>Email
            <input type="email" name="email">
        </label>

        <h3>Услуги, которые выполняет мастер</h3>

        <?php foreach ($services as $service): ?>
            <label class="service">
                <input type="checkbox" name="services[]"
                       value="<?= (int)$service['service_id'] ?>">
                <?= htmlspecialchars($service['service_name']) ?>
            </label>
        <?php endforeach; ?>

        <button type="submit">Сохранить мастера</button>
    </form>

    <h2>Список мастеров</h2>
    <ul>
        <?php foreach ($masters as $master): ?>
            <li>
                <?= htmlspecialchars($master['last_name'] . ' ' . $master['first_name']) ?>
            </li>
        <?php endforeach; ?>
    </ul>
</body>
</html>
