<?php
require_once __DIR__ . '/../../connection/admin_auth.php';
header("Content-Type: application/json");

require_once __DIR__ . '/../../connection/db_connect.php';

requireAdminJson();

class AnnouncementException extends Exception {}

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
            SELECT announcement_id, title, content, created_at, expires_at, posted_by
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
            throw new AnnouncementException("Please enter the announcement.");
        }
        if (mb_strlen($content) > 2000) {
            throw new AnnouncementException("The announcement is too long (2000 characters max).");
        }
        if (mb_strlen($title) > 120) {
            throw new AnnouncementException("The title is too long (120 characters max).");
        }

        $expiresAt = null;
        if ($expires !== '') {
            $time = strtotime($expires);
            if ($time === false) {
                throw new AnnouncementException("Invalid expiry date.");
            }
            if ($time <= time()) {
                throw new AnnouncementException("The expiry date must be in the future.");
            }
            $expiresAt = date("Y-m-d H:i:s", $time);
        }

        $postedBy = trim(
            ($_SESSION['admin_name'] ?? '') . ' ' . ($_SESSION['admin_lastname'] ?? '')
        );
        if ($postedBy === '') {
            $postedBy = 'Dorm Administrator';
        }

        $stmt = $conn->prepare("
            INSERT INTO announcements (title, content, created_at, expires_at, posted_by)
            VALUES (?, ?, NOW(), ?, ?)
        ");
        $stmt->bind_param("ssss", $title, $content, $expiresAt, $postedBy);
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
            throw new AnnouncementException("Invalid announcement.");
        }

        $stmt = $conn->prepare("DELETE FROM announcements WHERE announcement_id = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();

        echo json_encode(["success" => true, "message" => "Announcement deleted."]);
        exit;
    }

    throw new AnnouncementException("Invalid action.");

} catch (AnnouncementException $e) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => $e->getMessage()]);
} catch (Throwable $e) {
    error_log('announcement.php: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Unable to process the announcement request."]);
}