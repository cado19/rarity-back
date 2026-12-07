<?php
// this file will deliver number of bookings this month to external requests

include_once '../../../config/cors.php';
include_once '../../../config/Database.php';
include_once '../../../models/Analytics.php';

$db = (new Database())->connect();

$analytics = new Analytics($db);

echo json_encode([
    "status" => "Success",
    "data"   => $analytics->bookings_this_month(),
]);
