<?php

include_once '../../../config/cors.php';
include_once '../../../config/Database.php';
include_once '../../../models/Analytics.php';

$database = new Database();
$db       = $database->connect();

$analytics = new Analytics($db);

$result = $analytics->top_agents();

$response = [];

if ($result->rowCount() > 0) {

    $response['data'] = [];

    while ($row = $result->fetch(PDO::FETCH_ASSOC)) {

        $response['data'][] = [
            "id"            => $row['id'],
            "name"          => $row['name'],
            "booking_count" => $row['booking_count'],
            "revenue"       => $row['revenue'],
        ];
    }

    $response['status'] = 'Success';

} else {

    $response['status']  = 'Error';
    $response['message'] = 'No agents found';
}

echo json_encode($response);
