<?php
declare(strict_types=1);

require __DIR__ . '/db.php';

$masters = $pdo->query(
    'SELECT master_id, last_name, first_name, middle_name
     FROM masters
     ORDER BY last_name, first_name'
)->fetchAll();

$selectedMasterId = $_GET['master_id'] ?? '';
$error = null;

if ($selectedMasterId !== '') {
    if (
        !ctype_digit((string) $selectedMasterId) ||
        !in_array(
            (int) $selectedMasterId,
            array_map('intval', array_column($masters, 'master_id')),
            true
        )
    ) {
        $error = 'Выбранный мастер не найден.';
    } else {
        $selectedMasterId = (int) $selectedMasterId;
    }
}

$sql = '
    SELECT
        m.master_id,
        m.last_name,
        m.first_name,
        m.middle_name,
        date(wr.performed_at) AS work_date,
        aps.service_name_snapshot AS service_name,
        wr.actual_price
    FROM work_records wr
    JOIN masters m ON m.master_id = wr.master_id
    JOIN appointment_services aps
        ON aps.appointment_service_id = wr.appointment_service_id
    WHERE wr.work_status = :status
';

if ($selectedMasterId !== '') {
    $sql .= ' AND m.master_id = :master_id';
}

$sql .= ' ORDER BY m.last_name, date(wr.performed_at), wr.performed_at';

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':status', 'performed');

if ($selectedMasterId !== '' && $error === null) {
    $stmt->bindValue(':master_id', $selectedMasterId, PDO::PARAM_INT);
}

if ($error === null) {
    $stmt->execute();
    $records = $stmt->fetchAll();
} else {
    $records = [];
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Отчёт о выполненных работах</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 40px;
            background: #f4f4f4;
        }

        h1 {
            color: #333;
        }

        form {
            margin-bottom: 20px;
        }

        select, button {
            padding: 8px;
            font-size: 15px;
        }

        table {
            border-collapse: collapse;
            width: 100%;
            background: white;
        }

        th, td {
            border: 1px solid #ccc;
            padding: 10px;
            text-align: left;
        }

        th {
            background: #ddd;
        }

        .error {
            color: red;
        }
    </style>
</head>
<body>

<h1>Отчёт о выполненных работах</h1>

<form method="get">
    <label for="master_id">Выберите мастера:</label>

    <select name="master_id" id="master_id">
        <option value="">Все мастера</option>

        <?php foreach ($masters as $master): ?>
            <?php
            $fullName = trim(
                $master['last_name'] . ' ' .
                $master['first_name'] . ' ' .
                ($master['middle_name'] ?? '')
            );
            ?>

            <option
                value="<?= htmlspecialchars((string) $master['master_id'], ENT_QUOTES, 'UTF-8') ?>"
                <?= (string) $selectedMasterId === (string) $master['master_id'] ? 'selected' : '' ?>
            >
                <?= htmlspecialchars($fullName, ENT_QUOTES, 'UTF-8') ?>
            </option>
        <?php endforeach; ?>
    </select>

    <button type="submit">Показать</button>
</form>

<?php if ($error !== null): ?>
    <p class="error">
        <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
    </p>
<?php else: ?>

    <table>
        <thead>
            <tr>
                <th>ID мастера</th>
                <th>ФИО мастера</th>
                <th>Дата работы</th>
                <th>Услуга</th>
                <th>Цена</th>
            </tr>
        </thead>

        <tbody>
            <?php foreach ($records as $record): ?>
                <tr>
                    <td><?= htmlspecialchars((string) $record['master_id'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td>
                        <?= htmlspecialchars(
                            trim(
                                $record['last_name'] . ' ' .
                                $record['first_name'] . ' ' .
                                ($record['middle_name'] ?? '')
                            ),
                            ENT_QUOTES,
                            'UTF-8'
                        ) ?>
                    </td>
                    <td><?= htmlspecialchars($record['work_date'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= htmlspecialchars($record['service_name'], ENT_QUOTES, 'UTF-8') ?></td>
                    <td><?= number_format((float) $record['actual_price'], 2, '.', ' ') ?></td>
                </tr>
            <?php endforeach; ?>

            <?php if (count($records) === 0): ?>
                <tr>
                    <td colspan="5">Записи не найдены.</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

<?php endif; ?>

</body>
</html>