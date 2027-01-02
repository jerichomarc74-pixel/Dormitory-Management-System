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

$sql = "SELECT
            v.student_id,
            v.first_name,
            v.middle_name,
            v.last_name,
            v.year_level,
            v.email,
            v.address,
            v.age,
            v.gender,
            v.qr_token,
            v.room_id,
            v.room_assignment,
            v.created_at,
            r.room_name,
            r.floor_number
        FROM validated_dormers v
        LEFT JOIN rooms r ON r.room_id = v.room_id
        WHERE v.student_id = ?
        LIMIT 1";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'code' => 'query_error', 'message' => 'Failed to load profile.']);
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

$roomName = trim((string) ($row['room_name'] ?? ''));
$floor = $row['floor_number'] !== null ? (int) $row['floor_number'] : null;

// Fall back to parsing the canonical assignment text for legacy rows.
if ($roomName === '' && !empty($row['room_assignment'])) {
    if (preg_match('/^Floor\s+(\d+)\s*-\s*(.+)$/i', (string) $row['room_assignment'], $m)) {
        if ($floor === null) {
            $floor = (int) $m[1];
        }
        $roomName = trim($m[2]);
    }
}

// The page already prefixes the room label with "Room".
$roomLabel = preg_replace('/^room\s+/i', '', $roomName);
if ($roomLabel === null || $roomLabel === '') {
    $roomLabel = $roomName !== '' ? $roomName : null;
}

$row['name'] = $fullName;
$row['year_level'] = (string) ($row['year_level'] ?? '');
$row['room_label'] = $roomLabel;
$row['floor'] = $floor;
$row['member_since'] = $row['created_at'] ?? null;
$row['status'] = 'Validated';
$row['enrolled'] = true;

unset($row['room_name'], $row['floor_number']);

echo json_encode([
    'ok' => true,
    'profile' => $row,
]);