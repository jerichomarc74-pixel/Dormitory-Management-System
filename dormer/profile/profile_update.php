<?php
declare(strict_types=1);

session_start();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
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

$raw = file_get_contents('php://input');
$input = json_decode($raw ?: '', true);
if (!is_array($input)) {
    $input = $_POST;
}

$studentId = (string) $_SESSION['student_id'];

$stmt = $conn->prepare(
    "SELECT student_id, email, address, password
     FROM validated_dormers
     WHERE student_id = ?
     LIMIT 1"
);
if (!$stmt) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'code' => 'query_error', 'message' => 'Failed to load account.']);
    exit;
}

$stmt->bind_param('s', $studentId);
$stmt->execute();
$current = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$current) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'code' => 'not_found', 'message' => 'Student account not found.']);
    exit;
}

$hasEmail = array_key_exists('email', $input);
$hasAddress = array_key_exists('address', $input);

$newEmail = $hasEmail ? trim((string) $input['email']) : (string) $current['email'];
$newAddress = $hasAddress ? trim((string) $input['address']) : (string) $current['address'];

if ($newEmail === '' || !filter_var($newEmail, FILTER_VALIDATE_EMAIL) || mb_strlen($newEmail) > 100) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'code' => 'invalid_email', 'message' => 'Enter a valid email address (up to 100 characters).']);
    exit;
}

if ($newAddress === '' || mb_strlen($newAddress) > 100) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'code' => 'invalid_address', 'message' => 'Address must be between 1 and 100 characters.']);
    exit;
}

$emailChanged = strcasecmp($newEmail, (string) $current['email']) !== 0;
$addressChanged = $newAddress !== (string) $current['address'];

if (!$emailChanged && !$addressChanged) {
    echo json_encode([
        'ok' => true,
        'message' => 'Nothing to change.',
        'profile' => ['email' => $current['email'], 'address' => $current['address']],
    ]);
    exit;
}

if ($emailChanged) {
    $currentPassword = (string) ($input['current_password'] ?? '');
    $storedHash = (string) ($current['password'] ?? '');

    if ($currentPassword === '' || $storedHash === '' || !password_verify($currentPassword, $storedHash)) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'code' => 'bad_password', 'message' => 'Current password is incorrect.']);
        exit;
    }

    $dup = $conn->prepare("SELECT student_id FROM validated_dormers WHERE email = ? AND student_id <> ? LIMIT 1");
    $dup->bind_param('ss', $newEmail, $studentId);
    $dup->execute();
    if ($dup->get_result()->fetch_assoc()) {
        $dup->close();
        http_response_code(409);
        echo json_encode(['ok' => false, 'code' => 'email_taken', 'message' => 'That email is already in use.']);
        exit;
    }
    $dup->close();
}

// Strictly allow ONLY email and address updates; admin fields are never touched.
$upd = $conn->prepare(
    "UPDATE validated_dormers
     SET email = ?, address = ?
     WHERE student_id = ?
     LIMIT 1"
);
if (!$upd) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'code' => 'query_error', 'message' => 'Failed to prepare update.']);
    exit;
}

$upd->bind_param('sss', $newEmail, $newAddress, $studentId);
$ok = $upd->execute();
$upd->close();

if (!$ok) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'code' => 'update_failed', 'message' => 'Your profile could not be updated.']);
    exit;
}

echo json_encode([
    'ok' => true,
    'message' => 'Profile updated.',
    'profile' => [
        'email' => $newEmail,
        'address' => $newAddress,
    ],
]);