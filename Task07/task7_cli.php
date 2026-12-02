<?php
declare(strict_types=1);

require __DIR__ . '/db.php';

$masters = $pdo->query(
    'SELECT master_id, last_name, first_name, middle_name
     FROM masters
     ORDER BY last_name, first_name'
)->fetchAll();

echo "СПИСОК МАСТЕРОВ\n";

foreach ($masters as $master) {
    $fullName = trim(
        $master['last_name'] . ' ' .
        $master['first_name'] . ' ' .
        ($master['middle_name'] ?? '')
    );

    echo $master['master_id'] . ' — ' . $fullName . "\n";
}

echo "\nВведите ID мастера или нажмите Enter для всех: ";
$input = trim((string) fgets(STDIN));

$selectedMasterId = null;

if ($input !== '') {
    if (!ctype_digit($input)) {
        exit("Ошибка: ID должен быть числом.\n");
    }

    $selectedMasterId = (int) $input;
    $validIds = array_map('intval', array_column($masters, 'master_id'));

    if (!in_array($selectedMasterId, $validIds, true)) {
        exit("Ошибка: мастер с таким ID не найден.\n");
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

if ($selectedMasterId !== null) {
    $sql .= ' AND m.master_id = :master_id';
}

$sql .= ' ORDER BY m.last_name, date(wr.performed_at), wr.performed_at';

$stmt = $pdo->prepare($sql);
$stmt->bindValue(':status', 'performed');

if ($selectedMasterId !== null) {
    $stmt->bindValue(':master_id', $selectedMasterId, PDO::PARAM_INT);
}

$stmt->execute();
$records = $stmt->fetchAll();

if (!$records) {
    exit("\nВыполненные работы не найдены.\n");
}

$headers = ['ID', 'ФИО мастера', 'Дата', 'Услуга', 'Цена'];
$widths = [4, 30, 12, 38, 12];

function printRow(array $values, array $widths): void
{
    foreach ($values as $index => $value) {
        $width = $widths[$index];
        $value = (string) $value;
        $length = iconv_strlen($value, 'UTF-8');

        if ($length === false) {
            $length = strlen($value);
        }

        $value = iconv_substr($value, 0, $width, 'UTF-8');
        $length = iconv_strlen($value, 'UTF-8');

        echo '| ' . $value . str_repeat(' ', max(0, $width - $length)) . ' ';
    }

    echo "|\n";
}

$border = '+';
foreach ($widths as $width) {
    $border .= str_repeat('-', $width + 2) . '+';
}

echo "\n" . $border . "\n";
printRow($headers, $widths);
echo $border . "\n";

foreach ($records as $record) {
    $fullName = trim(
        $record['last_name'] . ' ' .
        $record['first_name'] . ' ' .
        ($record['middle_name'] ?? '')
    );

    printRow([
        $record['master_id'],
        $fullName,
        $record['work_date'],
        $record['service_name'],
        number_format((float) $record['actual_price'], 2, '.', '')
    ], $widths);
}

echo $border . "\n";