<?php
header("Content-Type: application/json");
require_once __DIR__ . '/../../../connection/db_connect.php';

$sql = "SELECT r.room_id, r.room_name, r.floor_number, r.capacity,
               COUNT(v.student_id) AS occupied
        FROM rooms r
        LEFT JOIN validated_dormers v ON v.room_id = r.room_id
        GROUP BY r.room_id, r.room_name, r.floor_number, r.capacity
        ORDER BY r.floor_number, r.room_name";

$result = mysqli_query($conn, $sql);

if (!$result) {
    echo json_encode(["success" => false, "message" => mysqli_error($conn), "rooms" => []]);
    exit;
}

$rooms = [];
while ($row = mysqli_fetch_assoc($result)) {
    $rooms[] = [
        "room_id"      => (int)$row["room_id"],
        "room_name"    => $row["room_name"],
        "floor_number" => (int)$row["floor_number"],
        "capacity"     => (int)$row["capacity"],
        "occupied"     => (int)$row["occupied"]
    ];
}

echo json_encode(["success" => true, "rooms" => $rooms]);