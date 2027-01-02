<?php
require_once __DIR__ . '/../../connection/admin_auth.php';
require_once __DIR__ . '/../../connection/db_connect.php';
header("Content-Type: application/json");

requireAdminJson();

$adminId = (int) $_SESSION['admin_id'];

class RoomManagementException extends Exception {}

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {

    $action = $_GET['action'] ?? $_POST['action'] ?? '';

    // --------------------------------
    // 1. GET ALL FLOORS
    // --------------------------------

    if ($action === "get_floors") {

        $sql = "
            SELECT floor_id, floor_number
            FROM floors
            ORDER BY floor_number ASC
        ";

        $result = $conn->query($sql);

        $floors = [];

        while ($row = $result->fetch_assoc()) {
            $floors[] = $row;
        }

        echo json_encode([
            "success" => true,
            "floors" => $floors
        ]);

        exit;
    }

    // --------------------------------
    // 2. ADD A FLOOR
    // --------------------------------

    if ($action === "add_floor") {

        $floorNumber = filter_var(
            $_POST['floor_number'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($floorNumber === false || $floorNumber < 1) {
            throw new RoomManagementException("Please enter a valid floor number.");
        }

        $stmt = $conn->prepare("
            SELECT floor_id
            FROM floors
            WHERE floor_number = ?
        ");

        $stmt->bind_param("i", $floorNumber);
        $stmt->execute();

        if ($stmt->get_result()->num_rows > 0) {
            throw new RoomManagementException("This floor already exists.");
        }

        $stmt = $conn->prepare("
            INSERT INTO floors (floor_number)
            VALUES (?)
        ");

        $stmt->bind_param("i", $floorNumber);
        $stmt->execute();

        echo json_encode([
            "success" => true,
            "message" => "Floor added successfully.",
            "floor_id" => $conn->insert_id
        ]);

        exit;
    }

    // --------------------------------
    // 3. GET ROOMS AND VALIDATED DORMERS
    // --------------------------------

    if ($action === "list") {

        // Get all rooms and today's inspection status
        $sql = "
            SELECT
                r.room_id,
                r.room_name,
                r.floor_id,
                f.floor_number,
                r.capacity,

                CASE
                    WHEN c.check_id IS NOT NULL THEN 1
                    ELSE 0
                END AS is_checked,

                c.checked_at

            FROM rooms r

            INNER JOIN floors f
                ON r.floor_id = f.floor_id

            LEFT JOIN room_cleaning_checks c
                ON r.room_id = c.room_id
                AND c.check_date = CURDATE()

            ORDER BY
                f.floor_number ASC,
                r.room_name ASC
        ";

        $result = $conn->query($sql);

        $rooms = [];

        while ($row = $result->fetch_assoc()) {

            $row['occupants'] = [];
            $row['occupants_count'] = 0;

            $rooms[] = $row;
        }

        // Get students from validated_dormers
        $sql = "
            SELECT
                student_id,
                first_name,
                last_name,
                room_assignment,
                room_id

            FROM validated_dormers

            WHERE room_id IS NOT NULL OR TRIM(COALESCE(room_assignment, '')) != ''
        ";

        $studentResult = $conn->query($sql);

        $students = [];

        while ($student = $studentResult->fetch_assoc()) {
            $students[] = $student;
        }

        // Match students to rooms by room_id first, with a legacy text fallback
        foreach ($rooms as &$room) {

            $expectedAssignment =
                "Floor " . $room['floor_number'] .
                " - " . $room['room_name'];

            foreach ($students as $student) {

                $studentRoomId = (int) ($student['room_id'] ?? 0);
                $studentAssignment = trim((string) ($student['room_assignment'] ?? ''));

                $matchesRoomId = $studentRoomId > 0 && $studentRoomId === (int) $room['room_id'];
                $matchesLegacyText = $studentRoomId === 0
                    && $studentAssignment !== ''
                    && strcasecmp($studentAssignment, $expectedAssignment) === 0;

                if ($matchesRoomId || $matchesLegacyText) {

                    $room['occupants'][] = [
                        "student_id" => $student['student_id'],
                        "first_name" => $student['first_name'],
                        "last_name" => $student['last_name'],

                        "full_name" =>
                            $student['first_name'] . " " .
                            $student['last_name']
                    ];
                }
            }

            $room['occupants_count'] =
                count($room['occupants']);
        }

        unset($room);

        echo json_encode([
            "success" => true,
            "rooms" => $rooms
        ]);

        exit;
    }

    // --------------------------------
    // 4. ADD A ROOM
    // --------------------------------

    if ($action === "add_room") {

        $roomName = trim($_POST['room_name'] ?? '');

        $floorId = filter_var(
            $_POST['floor_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        $capacity = filter_var(
            $_POST['capacity'] ?? null,
            FILTER_VALIDATE_INT
        );

        if (
            $roomName === '' ||
            $floorId === false || $floorId < 1 ||
            $capacity === false || $capacity < 1
        ) {
            throw new RoomManagementException("Please enter valid room information.");
        }

        // Verify floor
        $stmt = $conn->prepare("
            SELECT floor_number
            FROM floors
            WHERE floor_id = ?
        ");

        $stmt->bind_param("i", $floorId);
        $stmt->execute();

        $floorResult = $stmt->get_result();

        if ($floorResult->num_rows === 0) {
            throw new RoomManagementException("The selected floor does not exist.");
        }

        $floor = $floorResult->fetch_assoc();

        $floorNumber = (int) $floor['floor_number'];

        // Prevent duplicate room names (rooms.room_name is unique)
        $stmt = $conn->prepare("
            SELECT room_id
            FROM rooms
            WHERE room_name = ?
            LIMIT 1
        ");

        $stmt->bind_param("s", $roomName);
        $stmt->execute();

        if ($stmt->get_result()->num_rows > 0) {
            throw new RoomManagementException("A room with this name already exists.");
        }

        // Insert room
        $stmt = $conn->prepare("
            INSERT INTO rooms
                (room_name, floor_id, floor_number, capacity)
            VALUES (?, ?, ?, ?)
        ");

        $stmt->bind_param(
            "siii",
            $roomName,
            $floorId,
            $floorNumber,
            $capacity
        );

        $stmt->execute();

        echo json_encode([
            "success" => true,
            "message" => "Room added successfully.",
            "room_id" => $conn->insert_id
        ]);

        exit;
    }

    // --------------------------------
    // 5. CHECK ROOM
    // --------------------------------

    if ($action === "check_room") {

        $roomId = filter_var(
            $_POST['room_id'] ?? null,
            FILTER_VALIDATE_INT
        );

        if ($roomId === false || $roomId < 1) {
            throw new RoomManagementException("Invalid room ID.");
        }

        $stmt = $conn->prepare("
            SELECT room_id
            FROM rooms
            WHERE room_id = ?
        ");

        $stmt->bind_param("i", $roomId);
        $stmt->execute();

        if ($stmt->get_result()->num_rows === 0) {
            throw new RoomManagementException("Room not found.");
        }

        $stmt = $conn->prepare("
            INSERT INTO room_cleaning_checks
                (room_id, admin_id, check_date)

            VALUES (?, ?, CURDATE())

            ON DUPLICATE KEY UPDATE
                admin_id = VALUES(admin_id),
                checked_at = CURRENT_TIMESTAMP
        ");

        $stmt->bind_param("ii", $roomId, $adminId);
        $stmt->execute();

        echo json_encode([
            "success" => true,
            "message" => "Room successfully marked as checked."
        ]);

        exit;
    }

    // --------------------------------
    // INVALID ACTION
    // --------------------------------

    throw new RoomManagementException("Invalid action.");

} catch (RoomManagementException $e) {

    http_response_code(400);

    echo json_encode([
        "success" => false,
        "message" => $e->getMessage()
    ]);

} catch (Throwable $e) {

    error_log('room_management.php: ' . $e->getMessage());
    http_response_code(500);

    echo json_encode([
        "success" => false,
        "message" => "Unable to complete the request."
    ]);
}