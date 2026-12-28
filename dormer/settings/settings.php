<?php
session_start();
header('Content-Type: application/json');

function reply($status, $success, $message, $code = null) {
    http_response_code($status);
    echo json_encode(['success' => $success, 'message' => $message, 'code' => $code]);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    reply(405, false, 'Method not allowed.');
}
if (!isset($_SESSION['student_id'])) {
    reply(401, false, 'Your session has ended. Please log in again.');
}
// only accept the JSON request sent by settings.js
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    reply(415, false, 'Invalid request.');
}

// settings.js sends JSON, so $_POST would be empty
$data    = json_decode(file_get_contents('php://input'), true);
$current = $data['current_password'] ?? '';
$new     = $data['new_password'] ?? '';
$confirm = $data['confirm_password'] ?? '';

if (!is_string($current) || !is_string($new) || !is_string($confirm)
    || $current === '' || $new === '' || $confirm === '') {
    reply(422, false, 'Please fill in all the fields.');
}
if (strlen($new) < 8 || strlen($new) > 72) {
    reply(422, false, 'The new password must be 8 to 72 characters.');
}
if ($new !== $confirm) {
    reply(422, false, 'The two new passwords do not match.');
}
if ($new === $current) {
    reply(422, false, 'Choose a password you are not already using.');
}

// Works with hashed passwords and the old plain-text ones (same as login.php)
function passwordMatches($input, $stored) {
    $stored = (string) $stored;
    if (password_get_info($stored)['algoName'] !== 'unknown') {
        return password_verify($input, $stored);
    }
    return hash_equals($stored, $input);
}

try {
    require_once '../../connection/db_connect.php';
    // make every database problem throw, so a failed update is never reported as success
    mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
    // kept as text: (int) would turn an ID like 2021-00123 into 2021
    $studentId = (string) $_SESSION['student_id'];

    $stmt = $conn->prepare('SELECT password FROM validated_dormers WHERE student_id = ?');
    $stmt->bind_param('s', $studentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$row || !passwordMatches($current, $row['password'])) {
        reply(400, false, 'Your current password is incorrect.', 'bad_password');
    }

    $hash = password_hash($new, PASSWORD_DEFAULT);
    $stmt = $conn->prepare('UPDATE validated_dormers SET password = ? WHERE student_id = ?');
    $stmt->bind_param('ss', $hash, $studentId);
    $stmt->execute();
    $stmt->close();

    session_regenerate_id(true);
    reply(200, true, 'Password updated. You are still signed in.');
} catch (Throwable $e) {
    error_log($e->getMessage());
    reply(500, false, 'Something went wrong. Please try again.');
}