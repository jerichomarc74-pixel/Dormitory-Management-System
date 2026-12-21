<?php
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Manila');

// Only the logged-in student's ID is used (set by login.php), never one from the URL
if (empty($_SESSION['student_id'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'Not logged in']));
}
$id = (int) $_SESSION['student_id'];

// Returns the rows, or false if the query failed (wrong table/column name)
function rows($conn, $sql, $types, ...$params) {
    try {
        $st = $conn->prepare($sql);
        $st->bind_param($types, ...$params);
        $st->execute();
        return $st->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        return false;
    }
}

try {
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    require_once '../../connection/db_connect.php'; // same connection as login.php ($conn)
} catch (Throwable $e) {
    error_log($e->getMessage());
}

$found = isset($conn) ? rows($conn, 'SELECT * FROM validated_dormers WHERE student_id = ?', 'i', $id) : false;
if (!$found) {
    http_response_code(500);
    exit(json_encode(['error' => 'Student record unavailable']));
}
$s = $found[0]; // never send this whole row: it contains the password

$name = trim($s['full_name'] ?? (($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? '')));
$room = (string) ($s['room_number'] ?? $s['room_no'] ?? '');
$floor = $s['floor'] ?? null;

$today = date('Y-m-d');
$start = date('Y-m-01');
$end   = date('Y-m-01', strtotime('first day of next month'));

// CHANGE the table/column names below if yours are different
$att = rows($conn, "SELECT COUNT(*) total, COALESCE(SUM(status IN ('Present','Late')), 0) attended
    FROM attendance WHERE student_id = ? AND date >= ? AND date < ?", 'iss', $id, $start, $end);
$now = rows($conn, 'SELECT date, time_in, status FROM attendance
    WHERE student_id = ? AND date = ? LIMIT 1', 'is', $id, $today);
$pay = rows($conn, 'SELECT status FROM payments
    WHERE student_id = ? ORDER BY due_date DESC LIMIT 1', 'i', $id);
$vio = rows($conn, 'SELECT COUNT(*) total FROM violations WHERE student_id = ?', 'i', $id);
$cln = $room === '' ? [] : rows($conn, 'SELECT scheduled_at FROM cleaning_schedules
    WHERE room_number = ? AND scheduled_at >= ? AND scheduled_at < ? ORDER BY scheduled_at',
    'sss', $room, $start, $end);

// For each value: false = unavailable, null = no record yet
echo json_encode([
    'name'       => $name,
    'room'       => $room === '' ? null : ($floor ? $floor . 'F - ' : '') . $room,
    'room_number'=> $room,
    'attendance' => $att === false ? false : $att[0],
    'today'      => $now === false ? false : ($now[0] ?? null),
    'payment'    => $pay === false ? false : ($pay[0]['status'] ?? null),
    'violations' => $vio === false ? false : (int) $vio[0]['total'],
    'cleanings'  => $cln === false ? false : array_column($cln, 'scheduled_at'),
]);