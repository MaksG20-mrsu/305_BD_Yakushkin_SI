<?php
declare(strict_types=1);
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>СТО — управление</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            max-width: 800px;
            margin: 40px auto;
            padding: 20px;
            background: #f4f6f8;
        }
        h1 { color: #263445; }
        a {
            display: block;
            margin: 15px 0;
            padding: 18px;
            background: white;
            color: #1756a9;
            text-decoration: none;
            border-radius: 8px;
            border: 1px solid #ddd;
        }
        a:hover { background: #e8f1ff; }
    </style>
</head>
<body>
    <h1>Система управления СТО</h1>

    <h2>Выберите действие</h2>

    <a href="masters.php">Добавить мастера и назначить услуги</a>
    <a href="schedule.php">Настроить график работы мастеров</a>
    <a href="appointments.php">Оформить предварительную запись</a>
</body>
</html>