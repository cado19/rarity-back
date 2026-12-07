<?php
// api/analytics/landing/revenue_by_year.php

include_once '../../../config/cors.php';
include_once '../../../config/Database.php';
include_once '../../../models/Analytics.php';

$db = (new Database())->connect();

$analytics = new Analytics($db);

$analytics->year =
$_GET['year'] ?? date('Y');

$result =
$analytics->revenue_by_year();

$data = [];

while ($row = $result->fetch(PDO::FETCH_ASSOC)) {

    $data[] = [
        "month"        => $row['month_name'],
        "month_number" => $row['month_number'],
        "total"        => $row['total'],
    ];
}

echo json_encode([
    "status" => "Success",
    "data"   => $data,
]);
