<?php
// api/dashboard/active_vehicles.php
// THIS FILE WILL DELIVER ACTIVE VEHICLES AND THEIR BOOKINGS TO EXTERNAL REQUESTS

// Headers
header('Access-Control-Allow-Origin: *');
header('Content-Type: application/json');

// include necessary files
include_once '../../config/Database.php';
include_once '../../models/Fleet.php';

// Instantiate The DB and connect to it
$database = new Database();
$db       = $database->connect();

// print_r($db);

// instantiate fleet post object
$fleet = new Fleet($db);

// vehicles query as a function
$result = $fleet->active_vehicles();

// get row count
$num = $result->rowCount();

$vehicles = [];
while ($row = $result->fetch(PDO::FETCH_ASSOC)) {
    $vehicles[] = $row;
}

echo json_encode([
    "status"       => "Success",
    "message"      => "Active vehicles received",
    "active_count" => $num,
    "data"         => $vehicles,
]);
