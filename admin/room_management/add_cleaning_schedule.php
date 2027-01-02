<?php
require_once __DIR__ . '/../../connection/admin_auth.php';
require_once __DIR__ . '/../../connection/db_connect.php';

header('Content-Type: application/json');

requireAdminJson();

function reply($ok, $message, $code = 200) {
    http_response_code($code);
    echo json_encode(['success' => $ok, 'message' => $message]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(false, 'Invalid request.', 405);
}

$roomId = filter_input(INPUT_POST, 'room_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$floor  = filter_input(INPUT_POST, 'floor', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$roomNo = filter_input(INPUT_POST, 'room', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

$scheduledRaw = trim((string) ($_POST['scheduled_at'] ?? ''));
$when = false;
if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $scheduledRaw)) {
    $when = DateTime::createFromFormat('Y-m-d\TH:i', $scheduledRaw);
}

if (!$when) {
    reply(false, 'Enter a room and a valid date and time.', 422);
}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    // Resolve the room by room_id, or fall back to the legacy floor + room number pair.
    if ($roomId) {
        $stmt = $conn->prepare('SELECT room_id, room_name, floor_number FROM rooms WHERE room_id = ? LIMIT 1');
        $stmt->bind_param('i', $roomId);
    } elseif ($floor && $roomNo) {
        $lookupA = 'room ' . $roomNo;
        $lookupB = (string) $roomNo;
        $stmt = $conn->prepare('SELECT room_id, room_name, floor_number FROM rooms
                                WHERE floor_number = ? AND (LOWER(room_name) = LOWER(?) OR LOWER(room_name) = LOWER(?))
                                LIMIT 1');
        $stmt->bind_param('iss', $floor, $lookupA, $lookupB);
    } else {
        reply(false, 'Please select a room.', 422);
    }

    $stmt->execute();
    $room = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$room) {
        reply(false, 'The selected room was not found.', 422);
    }

    $roomId = (int) $room['room_id'];
    $roomNumber = 'Floor ' . $room['floor_number'] . ' - ' . $room['room_name'];
    $scheduledAt = $when->format('Y-m-d H:i:s');

    $stmt = $conn->prepare('INSERT INTO cleaning_schedules (room_id, room_number, scheduled_at) VALUES (?, ?, ?)');
    $stmt->bind_param('iss', $roomId, $roomNumber, $scheduledAt);
    $stmt->execute();
    $stmt->close();

    reply(true, "Schedule saved for $roomNumber.");
} catch (mysqli_sql_exception $e) {
    error_log('add_cleaning_schedule.php: ' . $e->getMessage());
    reply(false, 'Could not save the schedule.', 500);
}