<?php
header('Content-Type: application/json');

function reply($ok, $message, $code = 200) {
    http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') reply(false, 'Invalid request.', 405);

$floor = filter_input(INPUT_POST, 'floor', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$room  = filter_input(INPUT_POST, 'room', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$when  = DateTime::createFromFormat('Y-m-d\TH:i', $_POST['scheduled_at'] ?? '');

if (!$floor || !$room || !$when) reply(false, 'Enter a floor, room, and date and time.', 422);

$roomNumber  = "Floor $floor - room $room";   // same format as your existing row
$scheduledAt = $when->format('Y-m-d H:i:s');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // Default XAMPP login. Change it if yours is different.
    $db = new mysqli('localhost', 'root', '', 'lnudormatorysystem');
    $stmt = $db->prepare('INSERT INTO cleaning_schedules (room_number, scheduled_at) VALUES (?, ?)');
    $stmt->bind_param('ss', $roomNumber, $scheduledAt);
    $stmt->execute();
    reply(true, "Schedule saved for $roomNumber.");
} catch (mysqli_sql_exception $e) {
    error_log($e->getMessage());
    reply(false, 'Could not save the schedule. Check the database connection and table.', 500);
}
