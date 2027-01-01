<?php
session_start();
header('Content-Type: application/json');
header('Cache-Control: no-store');
date_default_timezone_set('Asia/Manila');

if (empty($_SESSION['student_id'])) {
    http_response_code(401);
    exit(json_encode(['error' => 'Not logged in']));
}
$id = (string) $_SESSION['student_id'];

require_once '../../connection/db_connect.php';
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

// returns rows, or false if the query failed
function rows($sql, ...$params) {
    global $conn;
    try {
        $st = $conn->prepare($sql);
        if ($params) $st->bind_param(str_repeat('s', count($params)), ...$params);
        $st->execute();
        return $st->get_result()->fetch_all(MYSQLI_ASSOC);
    } catch (Throwable $e) {
        error_log($e->getMessage());
        return false;
    }
}

$found = rows('SELECT * FROM validated_dormers WHERE student_id = ?', $id);
if (!$found) {
    http_response_code(500);
    exit(json_encode(['error' => 'Student record unavailable']));
}
$s = $found[0];
$name = trim(($s['first_name'] ?? '') . ' ' . ($s['last_name'] ?? ''));
$room = $s['room_assignment'] ?? $s['room_number'] ?? '';

$att = rows("SELECT COUNT(DISTINCT DATE(scan_datetime)) attended, DAY(CURDATE()) total
    FROM attendance_logs WHERE student_id = ? AND attendance_type = 'IN'
    AND scan_datetime >= ?", $id, date('Y-m-01'));

$now = rows("SELECT DATE(scan_datetime) date, TIME(scan_datetime) time_in, 'Present' status
    FROM attendance_logs WHERE student_id = ? AND attendance_type = 'IN'
    AND DATE(scan_datetime) = ? ORDER BY scan_datetime LIMIT 1", $id, date('Y-m-d'));

// finds the payment table by its proof_id column
$table = rows("SELECT TABLE_NAME t FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND COLUMN_NAME = 'proof_id' LIMIT 1");
$pay = $table ? rows("SELECT status FROM `{$table[0]['t']}`
    WHERE student_id = ? ORDER BY upload_datetime DESC LIMIT 1", $id) : false;

$vio = rows('SELECT COUNT(*) total FROM violation WHERE student_id = ?', $id);
if ($vio === false) {
    $vio = rows('SELECT COUNT(*) total FROM dormer_violation WHERE student_id = ?', $id);
}

echo json_encode([
    'name'       => $name,
    'room'       => $room === '' ? null : $room,
    'attendance' => $att === false ? false : $att[0],
    'today'      => $now === false ? false : ($now[0] ?? null),
    'payment'    => $pay === false ? false : ($pay[0]['status'] ?? null),
    'violations' => $vio === false ? false : (int) $vio[0]['total'],
]);