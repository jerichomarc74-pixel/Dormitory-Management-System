<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (empty($_SESSION['student_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Please log in first.']);
    exit;
}

require_once __DIR__ . '/../../connection/db_connect.php';

try {
    $studentId = (string) $_SESSION['student_id'];

    $stmt = $conn->prepare(
        "SELECT student_id, first_name, last_name
         FROM validated_dormers
         WHERE student_id = ?
         LIMIT 1"
    );
    $stmt->bind_param('s', $studentId);
    $stmt->execute();
    $studentRow = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    $student = null;
    if ($studentRow) {
        $name = trim($studentRow['first_name'] . ' ' . $studentRow['last_name']);
        $student = [
            'student_id' => $studentRow['student_id'],
            'name'       => $name
        ];
    }

    $result = $conn->query(
        "SELECT announcement_id, title, content, created_at, expires_at, posted_by
         FROM announcements
         WHERE expires_at IS NULL OR expires_at > NOW()
         ORDER BY created_at DESC, announcement_id DESC"
    );

    $items = [];
    if ($result) {
        while ($row = $result->fetch_assoc()) {
            $items[] = $row;
        }
    }

    echo json_encode([
        'success'       => true,
        'student'       => $student,
        'announcements' => $items
    ]);
} catch (Throwable $e) {
    error_log('dormer announcements.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unable to load announcements.']);
}