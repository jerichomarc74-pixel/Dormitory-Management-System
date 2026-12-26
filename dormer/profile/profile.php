<?php
declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'code' => 'method_not_allowed', 'message' => 'Method not allowed.']);
    exit;
}

if (empty($_SESSION['student_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'code' => 'unauthorized', 'message' => 'Please sign in first.']);
    exit;
}

require_once __DIR__ . '/../../connection/db_connect.php';

if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_error) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'code' => 'db_error', 'message' => 'Database connection failed.']);
    exit;
}

$studentId = (string) $_SESSION['student_id'];

// Adjust column names below to match your exact validated_dormers schema if needed.
$sql = "SELECT
            student_id,
            first_name,
            middle_name,
            last_name,
            email,
            address,
            age,
            gender,
            qr_token
        FROM validated_dormers
        WHERE student_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'code' => 'query_error', 'message' => 'Failed to prepare profile query.']);
    exit;
}

$stmt->bind_param('s', $studentId);
$stmt->execute();
$result = $stmt->get_result();
$row = $result ? $result->fetch_assoc() : null;
$stmt->close();

if (!$row) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'code' => 'not_found', 'message' => 'Student profile not found.']);
    exit;
}

$fullName = trim(implode(' ', array_filter([
    $row['first_name'] ?? '',
    $row['middle_name'] ?? '',
    $row['last_name'] ?? '',
])));

$row['name'] = $fullName;
$row['enrolled'] = true;

echo json_encode([
    'ok' => true,
    'profile' => $row,
]);