<?php
// FILE FOR CREATING A CUSTOMER
// api/customers/create.php
include_once '../../config/cors.php';
include_once '../../config/Database.php';
include_once '../../models/Customer.php';

$database = new Database();
$db       = $database->connect();
$customer = new Customer($db);

/*
|--------------------------------------------------------------------------
| Customer Fields
|--------------------------------------------------------------------------
*/

// $data = json_decode(file_get_contents("php://input"), true);

// if (! $data) {
//     echo json_encode([
//         "status"  => "Error",
//         "message" => "Invalid request payload",
//     ]);
//     exit;
// }

// Map input to model
$customer->first_name          = $_POST['f_name'] ?? null;
$customer->last_name           = $_POST['l_name'] ?? null;
$customer->email               = $_POST['email'] ?? null;
$customer->id_type             = $_POST['id_type'] ?? null;
$customer->id_no               = $_POST['id_number'] ?? null;
$customer->phone_no            = $_POST['phone_number'] ?? null;
$customer->dl_no               = $_POST['dl_number'] ?? null;
$customer->dl_expiry           = $_POST['dl_expiry'] ?? null;
$customer->residential_address = $_POST['residential_address'] ?? null;
$customer->work_address        = $_POST['work_address'] ?? null;
$customer->date_of_birth       = $_POST['date_of_birth'] ?? null;
$customer->account_id          = $_POST['account_id'] ?? null;

/*
|--------------------------------------------------------------------------
| Uploads
|--------------------------------------------------------------------------
*/
$basePath = $_SERVER['DOCUMENT_ROOT'] . '/files/customers';

// Create folder if it doesn't exist
if (! file_exists($basePath)) {
    mkdir(
        $basePath,
        0775,
        true
    );
}

// Save profile image
if (! empty($_FILES['profile_image']['tmp_name'])) {
    $customer->profile_image = $customer->saveImage($_FILES['profile_image'], 'profile');
}

// Save id front image
if (! empty($_FILES['id_image']['tmp_name'])) {
    $customer->id_image = $customer->saveImage($_FILES['id_image'], 'id');
}

// Save id back image
if (! empty($_FILES['id_back_image']['tmp_name'])) {
    $customer->id_back_image = $customer->saveImage($_FILES['id_back_image'], 'id');
}

// Save id back image
if (! empty($_FILES['license_image']['tmp_name'])) {

    $customer->license_image = $customer->saveImage($_FILES['license_image'], 'license');
}

/*
|--------------------------------------------------------------------------
| Check Email
|--------------------------------------------------------------------------
*/
// Check unique email
$result = $customer->check_unique_email();
if ($result->rowCount() > 0) {
    echo json_encode([
        "status"  => "Error",
        "message" => "An account exists with this email.",
    ]);
    exit;
}

/*
|--------------------------------------------------------------------------
| Create
|--------------------------------------------------------------------------
*/
// Create customer
$response = $customer->create();
echo json_encode($response);
