<?php
session_start();
header("Content-Type: application/json");

require_once "../../connection/db_connect.php";

date_default_timezone_set("Asia/Manila");
$conn->query("SET time_zone = '+08:00'");

if (!isset($_SESSION['admin_id'])) {
    http_response_code(401);
    echo json_encode(["success" => false, "message" => "Please log in first."]);
    exit;
}

try {
    // accept JSON or normal form posts
    $input = json_decode(file_get_contents("php://input"), true);
    if (!is_array($input)) $input = $_POST;

    $action = $_GET['action'] ?? ($input['action'] ?? '');

    // ---------------------------------------------
    // LIST (also removes expired posts)
    // ---------------------------------------------
    if ($action === "list") {

        $conn->query("
            DELETE FROM announcements
            WHERE expires_at IS NOT NULL AND expires_at <= NOW()
        ");

        $result = $conn->query("
            SELECT announcement_id, title, content, created_at, expires_at
            FROM announcements
            ORDER BY created_at DESC, announcement_id DESC
        ");

        $items = [];
        while ($r = $result->fetch_assoc()) {
            $items[] = $r;
        }

        echo json_encode(["success" => true, "announcements" => $items]);
        exit;
    }

    // ---------------------------------------------
    // CREATE
    // ---------------------------------------------
    if ($action === "create") {

        $title   = trim($input['title'] ?? '');
        $content = trim($input['content'] ?? ($input['body'] ?? ''));
        $expires = trim($input['expires_at'] ?? ($input['expires'] ?? ''));

        if ($content === '') {
            throw new Exception("Please enter the announcement.");
        }
        if (mb_strlen($content) > 2000) {
            throw new Exception("The announcement is too long (2000 characters max).");
        }
        if (mb_strlen($title) > 120) {
            throw new Exception("The title is too long (120 characters max).");
        }

        $expiresAt = null;
        if ($expires !== '') {
            $time = strtotime($expires);
            if ($time === false) {
                throw new Exception("Invalid expiry date.");
            }
            if ($time <= time()) {
                throw new Exception("The expiry date must be in the future.");
            }
            $expiresAt = date("Y-m-d H:i:s", $time);
        }

        $stmt = $conn->prepare("
            INSERT INTO announcements (title, content, created_at, expires_at)
            VALUES (?, ?, NOW(), ?)
        ");
        $stmt->bind_param("sss", $title, $content, $expiresAt);
        $stmt->execute();

        echo json_encode([
            "success" => true,
            "message" => "Announcement posted.",
            "announcement_id" => $conn->insert_id
        ]);
        exit;
    }

    // ---------------------------------------------
    // DELETE
    // ---------------------------------------------
    if ($action === "delete") {

        $id = filter_var($input['announcement_id'] ?? ($input['id'] ?? null), FILTER_VALIDATE_INT);

        if ($id === false || $id < 1) {
            throw new Exception("Invalid announcement.");
        }

        $stmt = $conn->prepare("DELETE FROM announcements WHERE announcement_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();

        echo json_encode(["success" => true, "message" => "Announcement deleted."]);
        exit;
    }

    throw new Exception("Invalid action.");

} catch (Throwable $e) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
}