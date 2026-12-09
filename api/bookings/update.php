<?php
// api/bookings/update.php

include_once '../../config/cors.php';

include_once '../../config/Database.php';
include_once '../../models/Booking.php';
include_once '../../models/Account.php';
include_once '../../models/Fleet.php';
include_once '../../models/Driver.php';

$database = new Database();
$db       = $database->connect();

$booking = new Booking($db);
$account = new Account($db);
$fleet   = new Fleet($db);
$driver  = new Driver($db);

$data = json_decode(file_get_contents('php://input'));

// Assign booking properties
$booking->id           = $data->booking_id;
$booking->account_id   = $data->account_id;
$booking->c_id         = $data->customer_id;
$booking->vehicle_id   = $data->vehicle_id;
$booking->d_id         = $data->driver_id;
$booking->start_date   = $data->start_date;
$booking->end_date     = $data->end_date;
$booking->start_time   = $data->start_time;
$booking->end_time     = $data->end_time;
$booking->voucher_rate = $data->voucher_rate;

// Fetch old booking for logging history
$oldBooking = $booking->get_booking_data();

if (! $oldBooking) {
    echo json_encode([
        "status"  => "Error",
        "message" => "Booking not found",
    ]);
    exit;
}

// Duration calculation with override
$duration = Booking::calculateDuration(
    $booking->start_date,
    $booking->start_time,
    $booking->end_date,
    $booking->end_time,
    ! empty($data->override) && $data->override === true
);

$booking->duration = $duration;
// Rate calculation
if (! empty($data->custom_rate) && $data->custom_rate > 0) {
    $fleet->id = $booking->vehicle_id;
    $fleet->category();

    $account->id          = $data->account_id;
    $account->category_id = $fleet->category_id;
    $account->fetch_agent_rate();

    if (! $account->fetch_agent_rate()) {
        echo json_encode([
            "status"  => "Error",
            "message" => "No agent rate has been configured for this vehicle category for selected agent. Please contact an administrator or set a rate.",
        ]);
        exit;
    }

    $account->fetch_role_id();
    $commissionable = 1;
    $below_rate     = 0;

    if ($data->custom_rate < $account->agent_rate) {
        // echo json_encode([
        //     "status"  => "Error",
        //     "message" => "Set amount is too low. Min for selected vehicle: {$account->agent_rate}",
        // ]);
        // exit;
        if (empty($data->force_update)) {

            echo json_encode([
                "status"  => "Warning",
                "message" => "This rate is below the approved agent rate of {$account->agent_rate}. No commission will be earned for this booking.",
                "minimum_rate" => $account->agent_rate,
                "entered_rate" => $data->custom_rate,
            ]);

            exit;
        }

        $commissionable = 0;
        $below_rate     = 1;
    }

    $booking->commissionable = $commissionable;
    $booking->below_rate     = $below_rate;
    $booking->custom_rate    = $data->custom_rate;
    $booking->subtotal       = $data->custom_rate * $duration;

} else {
    $fleet->id = $booking->vehicle_id;
    $fleet->get_daily_rate();

    $booking->custom_rate = 0;
    $booking->subtotal    = $fleet->daily_rate * $duration;
}

// VAT calculation
$applyVAT = ! empty($data->vat) && $data->vat === true;
if ($applyVAT) {
    $booking->vat   = round($booking->subtotal * 0.16, 2);
    $booking->total = $booking->subtotal + $booking->vat;
} else {
    $booking->vat   = 0;
    $booking->total = $booking->subtotal;
}

// Driver fee
if ($booking->d_id == 25) {
    $booking->driver_fee = 0;
} else {
    $driver->id = $booking->d_id;
    $driver->get_rate();
    $booking->driver_fee = ($data->in_capital * $driver->rate_in_capital) +
        ($data->out_capital * $driver->rate_out_capital);
}

// Save booking update
if ($booking->update()) {
    // Log vehicle history status
    $fleet->log_vehicle_status(
        $booking->vehicle_id,
        'edit_booking',
        $booking->account_id,
        "Booking {$booking->booking_no} edited"
    );

    // fetch the new details after the update
    $newBooking = $booking->get_booking_data();

    // Compare old vs new values
    $oldData = [];
    $newData = [];

    $fields = [
        'vehicle_id',
        'customer_id',
        'account_id',
        'account_driver_id',
        'start_date',
        'end_date',
        'start_time',
        'end_time',
        'duration',
        'custom_rate',
        'subtotal',
        'vat',
        'total',
        'driver_fee',
    ];

    foreach ($fields as $field) {
        $oldValue = $oldBooking[$field] ?? null;
        $newValue = $newBooking[$field] ?? null;

        if ((string) $oldValue !== (string) $newValue) {
            $oldData[$field] = $oldValue;
            $newData[$field] = $newValue;
        }
    }

    // Log only when something has changed

    if (! empty($oldData)) {
        $booking->log_history(
            $booking->id,         // booking_id
            $booking->account_id, // changed by
            'edit_booking',       // action
            $oldData,
            $newData
        );
    }
    // Response
    echo json_encode([
        "status"  => "Success",
        "message" => "Successfully updated booking",
    ]);
} else {
    echo json_encode([
        "status"  => "Error",
        "message" => "An error occurred. Try again later",
    ]);
}
