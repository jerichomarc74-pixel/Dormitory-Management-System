<?php
require_once __DIR__ . '/../../../connection/admin_auth.php';
require_once __DIR__ . '/../../../connection/db_connect.php';
header("Content-Type: application/json");

requireAdminJson();

$sql = "SELECT registration_id, last_name, first_name, middle_initial, age, gender,
               personnel_type, email, registration_date
        FROM unvalidated_personnel
        ORDER BY registration_date ASC";

$result = mysqli_query($conn, $sql);

if (!$result) {
    error_log('get_unvalidated_personnel.php: ' . mysqli_error($conn));
    echo json_encode(["success" => false, "message" => "Unable to load pending personnel.", "personnel" => []]);
    exit;
}

$list = [];
while ($row = mysqli_fetch_assoc($result)) {
    $list[] = $row;
}

echo json_encode(["success" => true, "personnel" => $list]);