<?php
session_start();

header("Content-Type: application/json; charset=UTF-8");

require_once __DIR__ . '/../../connection/db_connect.php';

function sendViolationJson(int $statusCode, array $payload): void
{
    http_response_code($statusCode);
    echo json_encode($payload);
    exit();
}

if (!isset($_SESSION['student_id']) || !is_numeric($_SESSION['student_id'])) {
    sendViolationJson(401, [
        "success" => false,
        "message" => "Please log in first."
    ]);
}

$student_id = (int) $_SESSION['student_id'];

try {
    $sql = "SELECT violation_id, offenses, absent, curfew
            FROM dormer_violation
            WHERE student_id = ?
            ORDER BY violation_id DESC";

    $stmt = $conn->prepare($sql);

    if (!$stmt) {
        sendViolationJson(500, [
            "success" => false,
            "message" => "Unable to load violations."
        ]);
    }

    $stmt->bind_param("i", $student_id);

    if (!$stmt->execute()) {
        $stmt->close();
        sendViolationJson(500, [
            "success" => false,
            "message" => "Unable to load violations."
        ]);
    }

    $result = $stmt->get_result();

    if (!$result) {
        $stmt->close();
        sendViolationJson(500, [
            "success" => false,
            "message" => "Unable to load violations."
        ]);
    }

    $records = [];
    $latestOffense = "No offenses";
    $foundOffense = false;
    $totalAbsent = 0;
    $curfewCount = 0;

    while ($row = $result->fetch_assoc()) {
        $offenses = trim((string) ($row['offenses'] ?? ''));
        $absent = max(0, (int) ($row['absent'] ?? 0));
        $curfew = ($row['curfew'] !== null && $row['curfew'] !== '')
            ? (string) $row['curfew']
            : null;

        if (!$foundOffense && $offenses !== '') {
            $latestOffense = $offenses;
            $foundOffense = true;
        }

        $totalAbsent += $absent;

        if ($curfew !== null) {
            $curfewCount++;
        }

        $records[] = [
            "violation_id" => (int) $row['violation_id'],
            "offenses" => $offenses,
            "absent" => $absent,
            "curfew" => $curfew
        ];
    }

    $stmt->close();
    $conn->close();

    sendViolationJson(200, [
        "success" => true,
        "offenses" => $latestOffense,
        "absent" => $totalAbsent,
        "total_absent" => $totalAbsent,
        "curfew_count" => $curfewCount,
        "records" => $records
    ]);

} catch (Throwable $e) {
    error_log("Unable to load violations: " . $e->getMessage());

    sendViolationJson(500, [
        "success" => false,
        "message" => "Unable to load violations."
    ]);
}
