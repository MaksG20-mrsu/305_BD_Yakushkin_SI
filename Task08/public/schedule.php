
<?php
require_once __DIR__ . '/../db.php';

$errors = [];
$success = '';

$masters = $pdo->query(
    "SELECT master_id, last_name, first_name
     FROM masters WHERE is_active = 1
     ORDER BY last_name, first_name"
)->fetchAll();

$weekdays = [
    0 => 'Воскресенье',
    1 => 'Понедельник',
    2 => 'Вторник',
    3 => 'Среда',
    4 => 'Четверг',
    5 => 'Пятница',
    6 => 'Суббота'
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $masterId = filter_input(INPUT_POST, 'master_id', FILTER_VALIDATE_INT);
    $weekday = filter_input(INPUT_POST, 'weekday', FILTER_VALIDATE_INT);
    $startTime = $_POST['start_time'] ?? '';
    $endTime = $_POST['end_time'] ?? '';

    if (!$masterId || !array_key_exists($weekday, $weekdays)) {
        $errors[] = 'Выберите корректного мастера и день недели.';
    }

    if (!preg_match('/^\d{2}:\d{2}$/', $startTime) ||
        !preg_match('/^\d{2}:\d{2}$/', $endTime) ||
        $startTime >= $endTime) {
        $errors[] = 'Укажите корректный интервал времени.';
    }

    if (!$errors) {
        $check = $pdo->prepare(
            'SELECT COUNT(*) FROM masters
             WHERE master_id = :id AND is_active = 1'
        );
        $check->execute(['id' => $masterId]);

        if (!$check->fetchColumn()) {
            $errors[] = 'Выбранный мастер не найден или неактивен.';
        }
    }

    if (!$errors) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO master_schedule
                 (master_id, weekday, start_time, end_time)
                 VALUES (:master_id, :weekday, :start_time, :end_time)'
            );

            $stmt->execute([
                'master_id' => $masterId,
                'weekday' => $weekday,
                'start_time' => $startTime,
                'end_time' => $endTime
            ]);

            $success = 'График успешно добавлен.';
        } catch (PDOException $exception) {
            $errors[] = 'Не удалось добавить график. Возможно, такая запись уже существует.';
        }
    }
}

$schedule = $pdo->query(
    'SELECT ms.*, m.last_name, m.first_name
     FROM master_schedule ms
     JOIN masters m ON m.master_id = ms.master_id
     ORDER BY m.last_name, ms.weekday, ms.start_time'
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <title>График работы мастеров</title>
    <style>
        body { font-family: Arial; max-width: 850px; margin: 30px auto; padding: 20px; }
        label { display: block; margin: 12px 0; }
        select, input, button { padding: 8px; }
        table { border-collapse: collapse; width: 100%; margin-top: 20px; }
        th, td { border: 1px solid #ccc; padding: 9px; text-align: left; }
        th { background: #eee; }
        .success { color: green; }
        .error { color: darkred; }
    </style>
</head>
<body>
    <h1>График работы мастеров</h1>
    <a href="index.php">На главную</a>

    <?php if ($success): ?>
        <p class="success"><?= htmlspecialchars($success) ?></p>
    <?php endif; ?>

    <?php foreach ($errors as $error): ?>
        <p class="error"><?= htmlspecialchars($error) ?></p>
    <?php endforeach; ?>

    <form method="post">
        <label>Мастер:
            <select name="master_id" required>
                <option value="">Выберите мастера</option>
                <?php foreach ($masters as $master): ?>
                    <option value="<?= (int)$master['master_id'] ?>">
                        <?= htmlspecialchars($master['last_name'] . ' ' . $master['first_name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>День недели:
            <select name="weekday" required>
                <?php foreach ($weekdays as $number => $day): ?>
                    <option value="<?= $number ?>">
                        <?= htmlspecialchars($day) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </label>

        <label>Начало работы:
            <input type="time" name="start_time" required>
        </label>

        <label>Окончание работы:
            <input type="time" name="end_time" required>
        </label>

        <button type="submit">Сохранить график</button>
    </form>

    <h2>Текущий график</h2>
    <table>
        <tr>
            <th>Мастер</th>
            <th>День недели</th>
            <th>Начало</th>
            <th>Окончание</th>
        </tr>
        <?php foreach ($schedule as $item): ?>
            <tr>
                <td><?= htmlspecialchars($item['last_name'] . ' ' . $item['first_name']) ?></td>
                <td><?= htmlspecialchars($weekdays[(int)$item['weekday']]) ?></td>
                <td><?= htmlspecialchars($item['start_time']) ?></td>
                <td><?= htmlspecialchars($item['end_time']) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>
