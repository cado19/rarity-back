<?php
// this class is a model for bookings.
class Booking
{
    // DB STUFF
    private $con;
    private $table = "bookings";

    // Booking properties
    public $id;
    public $booking_no;
    public $c_id;     //customer_id
    public $c_fname;  //customer_first_name
    public $c_lname;  //customer_last_name
    public $phone_no; //customer_last_name
    public $d_id;
    public $d_fname; //driver_first_name
    public $d_lname; //driver_last_name
    public $start_date;
    public $end_date;
    public $start_time;
    public $end_time;
    public $status;
    public $ct_status; // contract signature status
    public $daily_rate;
    public $custom_rate;
    public $voucher_rate;
    public $mileage; // mileage value either from booking table or from form in complete booking process
    public $total;
    public $subtotal;
    public $cdw_total;
    public $vat;
    public $courtesy;             // courtesy car
    public $claim_no;             // claim no
    public $accident_vehicle_reg; // registration of the vehicle that got an accident for courtesy booking
    public $make;
    public $model;
    public $vehicle_id;
    public $number_plate;
    public $account_id; // user id of the person who created the booking
    public $group;      // this text is used for the gantt chart in the front end
    public $title;
    public $agent;
    public $in_capital;
    public $out_capital;
    public $driver_fee;
    public $fuel;
    public $url; // name of the bookings video
    public $payment_id;
    public $payment_amount; // amount of a booking_payment
    public $payment_ref;    // reference number of a booking_payment
    public $override;
    public $duration;
    public $commissionable;
    public $below_rate;
    public $created_at;

    // Constructor with DB
    public function __construct($db)
    {
        // when we instantiate a new booking object we'll pass in the db as a parameter
        $this->con = $db;
    }

    // ---------------------------------------- BOOKING HISTORY FUNCTIONS ---------------------------------------- //

    // log booking activities
    public function log_history(
        $booking_id,
        $changed_by,
        $action,
        $old_data,
        $new_data
    ) {
        $sql = "
        INSERT INTO booking_history (
            booking_id,
            changed_by,
            action,
            old_data,
            new_data
        )
        VALUES (?, ?, ?, ?, ?)
    ";

        $stmt = $this->con->prepare($sql);

        return $stmt->execute([
            $booking_id,
            $changed_by,
            $action,
            $old_data !== null ? json_encode($old_data) : null,
            $new_data !== null ? json_encode($new_data) : null,
        ]);
    }

    // Fetch human-readable booking history (all or by booking_id)
    public function get_history($booking_id = null)
    {
        $sql = "
        SELECT
            bh.id,
            bh.booking_id,
            b.booking_no,
            bh.changed_by,
            COALESCE(a.name, 'Unknown User') AS performed_by,
            bh.action,
            bh.old_data,
            bh.new_data,
            bh.created_at
        FROM booking_history bh
        LEFT JOIN accounts a ON bh.changed_by = a.id
        LEFT JOIN bookings b ON bh.booking_id = b.id
    ";

        $params = [];
        if ($booking_id !== null) {
            $sql      .= " WHERE bh.booking_id = ?";
            $params[]  = $booking_id;
        }

        $sql .= " ORDER BY bh.id DESC";

        $stmt = $this->con->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $formatted = [];

        foreach ($rows as $row) {
            $old = $row['old_data'] ? json_decode($row['old_data'], true) : [];
            $new = $row['new_data'] ? json_decode($row['new_data'], true) : [];

            foreach (['old_data', 'new_data'] as $dataset) {
                if (! empty($row[$dataset]['vehicle_id'])) {
                    $row[$dataset]['vehicle'] = $this->getVehicleLabel($row[$dataset]['vehicle_id']);
                    unset($row[$dataset]['vehicle_id']);
                }
                if (! empty($row[$dataset]['account_id'])) {

                    $row[$dataset]['account'] =
                    $this->getAccountLabel(
                        $row[$dataset]['account_id']
                    );

                    unset($row[$dataset]['account_id']);
                }

                if (! empty($row[$dataset]['account_driver_id'])) {

                    $row[$dataset]['driver'] =
                    $this->getAccountLabel(
                        $row[$dataset]['account_driver_id']
                    );

                    unset($row[$dataset]['account_driver_id']);
                }
            }

            $bookingLabel = $row['booking_no'] ? "Booking #{$row['booking_no']}" : "Booking ID {$row['booking_id']}";
            $user         = $row['performed_by'];

            // Build human-readable description based on action
            switch ($row['action']) {
                case 'created':
                    $description = "{$user} created {$bookingLabel}";
                    break;

                case 'activate':
                    $description = "{$user} activated {$bookingLabel}";
                    break;

                case 'complete':
                    $description = "{$user} marked {$bookingLabel} as complete";
                    break;

                case 'cancel':
                    $description = "{$user} cancelled {$bookingLabel}";
                    break;

                case 'extend':
                    $oldDate     = $old['end_date'] ?? 'N/A';
                    $newDate     = $new['end_date'] ?? 'N/A';
                    $description = "{$user} extended {$bookingLabel} end date from {$oldDate} to {$newDate}";
                    break;

                case 'revert_status':
                case 'revert':
                    $oldStatus   = $old['status'] ?? 'N/A';
                    $newStatus   = $new['status'] ?? 'N/A';
                    $description = "{$user} reverted {$bookingLabel} status from {$oldStatus} to {$newStatus}";
                    break;

                default:
                    $description = "{$user} performed '{$row['action']}' on {$bookingLabel}";
                    break;
            }

            $formatted[] = [
                'id'           => (int) $row['id'],
                'booking_id'   => (int) $row['booking_id'],
                'booking_no'   => $row['booking_no'],
                'performed_by' => $user,
                'action'       => $row['action'],
                'description'  => $description,
                'old_data'     => $old,
                'new_data'     => $new,
                'created_at'   => $row['created_at'],
            ];
        }

        return $formatted;
    }

// Get all booking history with pagination
    public function get_history_paginated(
        $page = 1,
        $limit = 25,
        $action = null,
        $date = null
    ) {

        $offset = ($page - 1) * $limit;

        $sql = "
        SELECT
            bh.id,
            bh.booking_id,
            b.booking_no,
            bh.changed_by,
            COALESCE(a.name, 'Unknown User') AS performed_by,
            bh.action,
            bh.created_at
        FROM booking_history bh
        LEFT JOIN accounts a
            ON bh.changed_by = a.id
        LEFT JOIN bookings b
            ON bh.booking_id = b.id
        WHERE 1 = 1
    ";

        $params = [];

        if (! empty($action)) {
            $sql      .= " AND bh.action = ?";
            $params[]  = $action;
        }

        if (! empty($date)) {
            $sql      .= " AND DATE(bh.created_at) = ?";
            $params[]  = $date;
        }

        $sql .= "
        ORDER BY bh.id DESC
        LIMIT ? OFFSET ?
    ";

        $params[] = (int) $limit;
        $params[] = (int) $offset;

        $stmt = $this->con->prepare($sql);

        foreach ($params as $index => $value) {

            if (is_int($value)) {
                $stmt->bindValue($index + 1, $value, PDO::PARAM_INT);
            } else {
                $stmt->bindValue($index + 1, $value);
            }
        }

        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

// get the total number of history records
    public function get_history_count(
        $action = null,
        $date = null
    ) {

        $sql = "
        SELECT COUNT(*) AS total
        FROM booking_history bh
        WHERE 1 = 1
    ";

        $params = [];

        if (! empty($action)) {
            $sql      .= " AND bh.action = ?";
            $params[]  = $action;
        }

        if (! empty($date)) {
            $sql      .= " AND DATE(bh.created_at) = ?";
            $params[]  = $date;
        }

        $stmt = $this->con->prepare($sql);
        $stmt->execute($params);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return (int) $row['total'];
    }

// get single history
    public function get_history_single($id)
    {
        $sql = "
        SELECT
            bh.*,
            b.booking_no,
            COALESCE(a.name,'Unknown User') AS performed_by
        FROM booking_history bh
        LEFT JOIN bookings b
            ON bh.booking_id = b.id
        LEFT JOIN accounts a
            ON bh.changed_by = a.id
        WHERE bh.id = ?
        LIMIT 1
    ";

        $stmt = $this->con->prepare($sql);
        $stmt->execute([$id]);

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        if (! $row) {
            return null;
        }

        $row['old_data'] = $row['old_data']
            ? json_decode($row['old_data'], true)
            : [];

        $row['new_data'] = $row['new_data']
            ? json_decode($row['new_data'], true)
            : [];

        $row['old_data'] = $this->transformHistoryData($row['old_data']);
        $row['new_data'] = $this->transformHistoryData($row['new_data']);

        return $row;
    }

// Vehicle helper method to get human readable vehicle label
    private function getVehicleLabel($vehicleId)
    {
        $stmt = $this->con->prepare("
        SELECT
            make,
            model,
            number_plate
        FROM vehicle_basics
        WHERE id = ?
    ");

        $stmt->execute([$vehicleId]);

        $vehicle = $stmt->fetch(PDO::FETCH_ASSOC);

        if (! $vehicle) {
            return $vehicleId;
        }

        return "{$vehicle['make']} {$vehicle['model']} ({$vehicle['number_plate']})";
    }

// Driver helper method to get human readable driver label
    private function getDriverLabel($driverId)
    {
        $stmt = $this->con->prepare("
        SELECT CONCAT(first_name,' ',last_name)
        FROM drivers
        WHERE id = ?
    ");

        $stmt->execute([$driverId]);

        return $stmt->fetchColumn() ?: $driverId;
    }

// Account helper method to get human readable account label
    private function getAccountLabel($accountId)
    {
        $stmt = $this->con->prepare("
        SELECT name
        FROM accounts
        WHERE id = ?
    ");

        $stmt->execute([$accountId]);

        return $stmt->fetchColumn() ?: $accountId;
    }

// Transform all the history data to human readable form
    private function transformHistoryData(array $data)
    {
        if (! empty($data['vehicle_id'])) {

            $data['vehicle'] =
            $this->getVehicleLabel($data['vehicle_id']);

            unset($data['vehicle_id']);
        }

        if (! empty($data['account_id'])) {

            $data['account'] =
            $this->getAccountLabel($data['account_id']);

            unset($data['account_id']);
        }

        if (! empty($data['account_driver_id'])) {

            $data['driver'] =
            $this->getAccountLabel(
                $data['account_driver_id']
            );

            unset($data['account_driver_id']);
        }

        return $data;
    }

// ---------------------------------------- BOOKING READ FUNCTIONS ---------------------------------------- //
    // get single booking for API functions
    public function get_booking_data()
    {
        $sql = "
        SELECT *
        FROM bookings
        WHERE id = ?
        LIMIT 1
    ";

        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->id]);

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // get single booking
    public function read_single()
    {
        try {
            $sql = "
                SELECT
                    a.name AS agent,
                    c.id AS customer_id,
                    c.first_name AS customer_first_name,
                    c.last_name AS customer_last_name,
                    c.phone_no AS phone_no,
                    v.id AS vehicle_id,
                    v.model,
                    v.make,
                    v.number_plate,
                    v.drive_train,
                    cat.name AS category,
                    v.seats,
                    vp.daily_rate,
                    COALESCE(ad.id, d.id) AS d_id,
                    COALESCE(ad.name, CONCAT(d.first_name, ' ', d.last_name)) AS driver_name,
                    b.account_id AS account_id,
                    b.start_date,
                    b.end_date,
                    b.start_time,
                    b.end_time,
                    b.courtesy,
                    b.claim_no,
                    b.accident_vehicle_reg,
                    b.total,
                    b.vat,
                    b.subtotal,
                    b.cdw_total,
                    b.driver_fee,
                    b.in_capital,
                    b.out_capital,
                    b.status,
                    b.fuel,
                    b.booking_no,
                    b.custom_rate,
                    b.media_url,
                    b.override,
                    b.duration,
                    b.mileage,
                    ct.status AS signature_status
                FROM bookings b
                INNER JOIN customer_details c ON c.id = b.customer_id
                INNER JOIN accounts a ON b.account_id = a.id
                INNER JOIN vehicle_basics v ON b.vehicle_id = v.id
                INNER JOIN vehicle_pricing vp ON b.vehicle_id = vp.vehicle_id
                INNER JOIN contracts ct ON b.id = ct.booking_id
                INNER JOIN vehicle_categories cat ON v.category_id = cat.id
                LEFT JOIN drivers d ON b.driver_id = d.id
                LEFT JOIN accounts ad ON b.account_driver_id = ad.id
                WHERE b.id = ?
                ";

            $stmt = $this->con->prepare($sql);
            $stmt->execute([$this->id]);

            //fetch the array
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (! $row) {
                // Booking not found
                return null;
            }
            foreach ($row as $key => $value) {
                $this->{$key} = $value;
            }

            return $row ?: null;
        } catch (PDOException $e) {
            // Bubble up SQL error so the endpoint can handle it
            throw new Exception("SQL Error in get_booking: " . $e->getMessage());
        }

    }

    // get all bookings
    public function read()
    {
        $status = "false";

        try {
            $this->con->beginTransaction();

            //create the query
            $query = "SELECT b.id, b.booking_no, c.first_name AS c_fname, c.last_name AS c_lname, v.model, v.make, v.number_plate, b.start_date, b.end_date, b.status, a.id AS agent_id FROM customer_details c INNER JOIN bookings b ON c.id = b.customer_id INNER JOIN vehicle_basics v ON b.vehicle_id = v.id INNER JOIN accounts a ON b.account_id = a.id WHERE b.deleted = ? ORDER BY b.created_at DESC";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$status]);
            $this->con->commit();
        } catch (Exception $e) {
            $this->con->rollback();
        }

        return $stmt;
    }

    // get upcoming bookings
    public function read_upcoming()
    {
        $status = "upcoming";

        try {
            $this->con->beginTransaction();

            //create the query
            $query = "SELECT b.id, b.booking_no, c.id AS customer_id, c.first_name AS c_fname, c.last_name AS c_lname, b.driver_id, v.model, v.make, v.number_plate, b.start_date, b.end_date, b.status, a.id AS agent_id FROM customer_details c INNER JOIN bookings b ON c.id = b.customer_id INNER JOIN vehicle_basics v ON b.vehicle_id = v.id INNER JOIN accounts a ON b.account_id = a.id WHERE b.status = ? ORDER BY b.created_at DESC";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$status]);
            $this->con->commit();
        } catch (Exception $e) {
            $this->con->rollback();
        }

        return $stmt;
    }

    // get active bookings
    public function read_active()
    {
        $status = "active";

        try {
            $this->con->beginTransaction();

            //create the query
            $query = "SELECT b.id, b.booking_no, c.id AS customer_id, c.first_name AS c_fname, c.last_name AS c_lname, b.driver_id, v.model, v.make, v.number_plate, b.start_date, b.end_date, b.status, a.id AS agent_id FROM customer_details c INNER JOIN bookings b ON c.id = b.customer_id INNER JOIN vehicle_basics v ON b.vehicle_id = v.id INNER JOIN accounts a ON b.account_id = a.id WHERE b.status = ? ORDER BY b.created_at DESC";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$status]);
            $this->con->commit();
        } catch (Exception $e) {
            $this->con->rollback();
        }

        return $stmt;
    }

    // get completed bookings
    public function read_completed()
    {
        $status = "complete";

        try {
            $this->con->beginTransaction();

            //create the query
            $query = "SELECT b.id, b.booking_no, c.id AS customer_id, c.first_name AS c_fname, c.last_name AS c_lname, v.model, v.make, v.number_plate, b.start_date, b.end_date, b.status, a.id AS agent_id FROM customer_details c INNER JOIN bookings b ON c.id = b.customer_id INNER JOIN vehicle_basics v ON b.vehicle_id = v.id INNER JOIN accounts a ON b.account_id = a.id WHERE b.status = ? ORDER BY b.created_at DESC";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$status]);
            $this->con->commit();
        } catch (Exception $e) {
            $this->con->rollback();
        }

        return $stmt;
    }

    // get cancelled bookings
    public function read_cancelled()
    {
        $status = "cancelled";

        try {
            $this->con->beginTransaction();

            //create the query
            $query = "SELECT b.id, b.booking_no, c.first_name AS c_fname, c.last_name AS c_lname, v.model, v.make, v.number_plate, b.start_date, b.end_date, b.status, a.id AS agent_id FROM customer_details c INNER JOIN bookings b ON c.id = b.customer_id INNER JOIN vehicle_basics v ON b.vehicle_id = v.id INNER JOIN accounts a ON b.account_id = a.id WHERE b.status = ? ORDER BY b.created_at DESC";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$status]);
            $this->con->commit();
        } catch (Exception $e) {
            $this->con->rollback();
        }

        return $stmt;
    }

    // get agent bookings for the current month
    public function read_agent()
    {
        $status = "cancelled";

        try {
            $this->con->beginTransaction();

            //create the query
            $query = "SELECT b.id, b.booking_no, c.first_name AS c_fname, c.last_name AS c_lname, v.model, v.make, v.number_plate, v.category_id, b.start_date, b.end_date, b.status FROM customer_details c INNER JOIN bookings b ON c.id = b.customer_id INNER JOIN vehicle_basics v ON b.vehicle_id = v.id WHERE b.account_id = ? AND MONTH(b.start_date) = MONTH(CURDATE()) AND YEAR(b.start_date) = YEAR(CURDATE()) ORDER BY b.created_at DESC";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$this->account_id]);
            $this->con->commit();
        } catch (Exception $e) {
            $this->con->rollback();
        }

        return $stmt;
    }

    // ---------------------------------------- BOOKING PAYMENTS FUNCTIONS ---------------------------------------- //

    public function createBookingPayment()
    {
        // Step 1: Insert payment record without payment_no
        $query = "INSERT INTO booking_payments (booking_id, amount, ref) VALUES (?, ?, ?)";
        $stmt  = $this->con->prepare($query);
        $stmt->execute([$this->id, $this->payment_amount, $this->payment_ref]);

        // Step 2: Get last inserted ID
        $id = $this->con->lastInsertId();

        // Step 3: Generate payment_no like BP-007
        $payment_no = sprintf("BP-%03d", $id);

        // Step 4: Update record with payment_no
        $updateQuery = "UPDATE booking_payments SET payment_no = ? WHERE id = ?";
        $updateStmt  = $this->con->prepare($updateQuery);
        $updateStmt->execute([$payment_no, $id]);

        // Step 5: Return the created record
        return [
            "id"         => $id,
            "booking_id" => $this->id,
            "payment_no" => $this->payment_no,
            "amount"     => $this->payment_amount,
            "ref"        => $this->payment_ref,
            "created_at" => date("Y-m-d H:i:s"),
        ];
    }

    public function updateBookingPayment()
    {
        $query = "
        UPDATE booking_payments
        SET
            amount = ?,
            ref = ?
        WHERE id = ?
    ";

        $stmt = $this->con->prepare($query);

        return $stmt->execute([
            $this->payment_amount,
            $this->payment_ref,
            $this->payment_id,
        ]);
    }

    // Get all booking payments for a booking
    public function getBookingPayments()
    {
        $query = "SELECT * FROM booking_payments WHERE booking_id = ? ORDER BY created_at DESC";
        $stmt  = $this->con->prepare($query);
        $stmt->execute([$this->id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get all booking payments
    public function getAllBookingPayments()
    {
        $query = "SELECT * FROM booking_payments ORDER BY created_at DESC";
        $stmt  = $this->con->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // Get an agent's completed bookings
    public function read_agent_complete()
    {
        $status = "complete";

        try {
            $query = "SELECT b.id, b.booking_no, b.duration AS duration, c.first_name AS c_fname, c.last_name AS c_lname,
                         v.model, v.make, v.number_plate, v.category_id,
                         b.start_date, b.end_date, b.status, b.total
                  FROM customer_details c
                  INNER JOIN bookings b ON c.id = b.customer_id
                  INNER JOIN vehicle_basics v ON b.vehicle_id = v.id
                  WHERE b.account_id = ?
                    AND b.status = ?
                    AND b.commissionable = 1
                    AND b.start_date BETWEEN ? AND ?
                  ORDER BY b.created_at DESC";

            $stmt = $this->con->prepare($query);
            $stmt->execute([$this->account_id, $status, $this->start_date, $this->end_date]);
            return $stmt;
        } catch (PDOException $e) {
            return $e;
        }
    }

    // get upcoming driver bookings
    public function upcoming_driver_bookings()
    {
        $status = "upcoming";

        $sql  = "SELECT b.booking_no, b.start_date, b.end_date, v.make, v.model, v.number_plate FROM bookings b INNER JOIN vehicle_basics v ON b.vehicle_id = v.id WHERE b.driver_id = ? AND b.status = ?";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->d_id, $status]);
        return $stmt;
    }

    // save booking
    public function create()
    {
        $status = "upcoming";
        $sql    = "INSERT INTO bookings
                    (customer_id, vehicle_id, account_driver_id, start_date, end_date, start_time, end_time,
                     custom_rate, voucher_rate, total, account_id, status, in_capital, out_capital, driver_fee, vat, subtotal, duration,
                     courtesy, claim_no, accident_vehicle_reg, commissionable, below_rate)
                    VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)";

        $stmt = $this->con->prepare($sql);

        if ($stmt->execute([
            $this->c_id,
            $this->vehicle_id,
            $this->d_id,
            $this->start_date,
            $this->end_date,
            $this->start_time,
            $this->end_time,
            $this->custom_rate,
            $this->voucher_rate,
            $this->total,
            $this->account_id,
            $status,
            $this->in_capital,
            $this->out_capital,
            $this->driver_fee,
            $this->vat,
            $this->subtotal,
            $this->duration,
            $this->courtesy,
            $this->claim_no,
            $this->accident_vehicle_reg,
            $this->commissionable,
            $this->below_rate,
        ])) {
            $this->id = $this->con->lastInsertId();

            // Log booking creation
            $this->log_history(
                $this->id,
                $this->account_id,
                'created',
                null, // No previous state existed
                [
                    'status'      => $status,
                    'customer_id' => $this->c_id,
                    'vehicle_id'  => $this->vehicle_id,
                    'start_date'  => $this->start_date,
                    'end_date'    => $this->end_date,
                    'total'       => $this->total,
                ]
            );

            return true;
        }
        return false;
    }

    // save booking number of a booking
    public function save_booking_number()
    {
        $sql  = "UPDATE bookings SET booking_no = ? WHERE id = ?";
        $stmt = $this->con->prepare($sql);
        if ($stmt->execute([$this->booking_no, $this->id])) {
            // $this->id = $this->con->lastInsertId();
            return true;
        } else {
            // print error if something goes wrong
            printf("Error :  % s . \n ", $stmt->error);
            return false;
        }
    }

    // calculate and save cdw_total for this booking
    public function calculate_and_save_cdw($cdw_rate)
    {
        try {
            // Ensure we have start_date and end_date loaded
            if (empty($this->start_date) || empty($this->end_date)) {
                throw new Exception("Booking dates not set. Call get_cdw_calc_resources() first.");
            }

            // Calculate number of days (inclusive)
            $start = new DateTime($this->start_date);
            $end   = new DateTime($this->end_date);
            $days  = $start->diff($end)->days + 1;

            // Calculate cdw_total
            $this->cdw_total = $days * (float) $cdw_rate;

            // Save cdw_total back to bookings table
            $sql = "UPDATE {$this->table}
                   SET cdw_total = ?
                 WHERE id = ?";

            $stmt    = $this->con->prepare($sql);
            $success = $stmt->execute([$this->cdw_total, $this->id]);

            return $success;

        } catch (PDOException $e) {
            throw new Exception("SQL Error in calculate_and_save_cdw: " . $e->getMessage());
        }
    }
    // save booking number of a booking
    public function save_booking_video()
    {
        $sql  = "UPDATE bookings SET media_url = ? WHERE id = ?";
        $stmt = $this->con->prepare($sql);
        if ($stmt->execute([$this->url, $this->id])) {
            // $this->id = $this->con->lastInsertId();
            return true;
        } else {
            // print error if something goes wrong
            printf("Error :  % s . \n ", $stmt->error);
            return false;
        }
    }

    public function booking_workplan()
    {
        $sql = "SELECT b.id, CONCAT(b.booking_no, ' ', c.first_name, ' ', c.last_name) AS title, b.start_date AS start_time, b.end_date AS end_time, b.vehicle_id AS 'group', b.status FROM bookings b INNER JOIN customer_details c ON b.customer_id = c.id";

        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt;
    }

    // get the booking details of a driver's bookings
    public function driver_booking_workplan()
    {
        $sql = "SELECT b.id, CONCAT(b.booking_no, ' ', c.first_name, ' ', c.last_name) AS title, b.start_date AS start_time, b.end_date AS end_time, b.driver_id AS 'group', b.status FROM bookings b INNER JOIN customer_details c ON b.customer_id = c.id";

        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt;
    }

    // activate a booking
    public function activate_booking()
    {
        try {
            $this->con->beginTransaction();

            // 1. Fetch current booking status
            $currentStmt = $this->con->prepare("
                SELECT status
                FROM bookings
                WHERE id = ?
            ");

            $currentStmt->execute([$this->id]);

            $currentBooking = $currentStmt->fetch(PDO::FETCH_ASSOC);

            // 2. Update booking status
            $status      = "active";
            $sqlBooking  = "UPDATE bookings SET status = ? WHERE id = ?";
            $stmtBooking = $this->con->prepare($sqlBooking);
            $stmtBooking->execute([$status, $this->id]);

            // 3. Get vehicle_id for this booking
            $sqlVehicle  = "SELECT vehicle_id FROM bookings WHERE id = ?";
            $stmtVehicle = $this->con->prepare($sqlVehicle);
            $stmtVehicle->execute([$this->id]);
            $vehicle_id = $stmtVehicle->fetchColumn();

            if (! $vehicle_id) {
                throw new Exception("Vehicle not found for booking {$this->id}");
            }

            // 4. Update vehicle availability
            $sqlUpdateVehicle  = "UPDATE vehicle_basics SET availability = 'unavailable' WHERE id = ?";
            $stmtUpdateVehicle = $this->con->prepare($sqlUpdateVehicle);
            $stmtUpdateVehicle->execute([$vehicle_id]);

            // 5. Log status change with user_id
            $sqlLog = "INSERT INTO vehicle_status_history (vehicle_id, status, changed_by, notes)
                   VALUES (?, ?, ?, ?)";
            $stmtLog = $this->con->prepare($sqlLog);
            $stmtLog->execute([$vehicle_id, "booked", $this->account_id, "Booking {$this->id} activated"]);

            // 6. Log booking status history
            $this->log_history(
                $this->id,
                $this->account_id,
                'activate',
                [
                    'status' => $currentBooking['status'],
                ],
                [
                    'status' => 'active',
                ]
            );

            $this->con->commit();
            return true;

        } catch (Exception $e) {
            $this->con->rollBack();
            error_log("Activation error: " . $e->getMessage());
            return false;
        }
    }

    // activate multiple bookings
    public function activate_multiple($ids)
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $query = "
        UPDATE bookings
        SET status = 'active'
        WHERE id IN ($placeholders)
          AND status = 'upcoming'
    ";

        $stmt = $this->con->prepare($query);

        return $stmt->execute($ids);
    }

    // cancel a booking
    public function cancel_booking()
    {
        $currentStmt = $this->con->prepare("
            SELECT status
            FROM bookings
            WHERE id = ?
        ");

        $currentStmt->execute([$this->id]);

        $currentBooking = $currentStmt->fetch(PDO::FETCH_ASSOC);
        $status         = "cancelled";
        $sql            = "UPDATE bookings SET status = ? WHERE id = ?";
        $stmt           = $this->con->prepare($sql);

        // 3. Get vehicle_id for this booking
        $sqlVehicle  = "SELECT vehicle_id FROM bookings WHERE id = ?";
        $stmtVehicle = $this->con->prepare($sqlVehicle);
        $stmtVehicle->execute([$this->id]);
        $vehicle_id = $stmtVehicle->fetchColumn();

        if (! $vehicle_id) {
            throw new Exception("Vehicle not found for booking {$this->id}");
        }

        // 4. Update vehicle availability
        $sqlUpdateVehicle  = "UPDATE vehicle_basics SET availability = 'available' WHERE id = ?";
        $stmtUpdateVehicle = $this->con->prepare($sqlUpdateVehicle);
        $stmtUpdateVehicle->execute([$vehicle_id]);

        if ($stmt->execute([$status, $this->id])) {
            // $this->id = $this->con->lastInsertId();
            // Log into booking history
            $this->log_history(
                $this->id,
                $this->account_id,
                'cancel',
                [
                    'status' => $currentBooking['status'],
                ],
                [
                    'status' => 'cancelled',
                ]
            );
            // Log into vehicle history
            $fleet = new Fleet($this->con);

            $fleet->log_vehicle_status(
                $vehicle_id,
                'cancelled',
                $this->account_id,
                "Booking {$this->id} cancelled"
            );
            return true;
        } else {
            // print error if something goes wrong
            printf("Error :  % s . \n ", $stmt->error);
            return false;
        }
    }

    // complete a booking
    public function complete_booking_with_mileage()
    {
        try {
            $this->con->beginTransaction();

            $currentStmt = $this->con->prepare("
                SELECT status
                FROM bookings
                WHERE id = ?
            ");

            $currentStmt->execute([$this->id]);

            $currentBooking =
            $currentStmt->fetch(PDO::FETCH_ASSOC);

            // 1. Fetch vehicle basics (including current mileage + maintenance flag)
            $fleet     = new Fleet($this->con);
            $fleet->id = $this->vehicle_id;
            $vehicle   = $fleet->get_vehicle_base();

            if (! $vehicle) {
                throw new Exception("Vehicle not found for booking {$this->id}");
            }

            $vehicleMileage = intval($vehicle['mileage']);
            $maintenance    = $vehicle['maintenance'] ?? 'no';

            // 2. Validation: new mileage must be >= current mileage
            // if ($this->mileage < $vehicleMileage) {
            //     throw new Exception("Mileage entered ({$this->mileage}) is less than current vehicle mileage ({$vehicleMileage})");
            // }

            // 3. Calculate booking mileage (distance driven)
            // $bookingMileage = 0;
            // if ($vehicleMileage > 0) {
            //     $bookingMileage = $this->mileage - $vehicleMileage;
            // }

            // 4. Update booking status + mileage
            $sqlBooking  = "UPDATE bookings SET status = ? WHERE id = ?";
            $stmtBooking = $this->con->prepare($sqlBooking);
            $stmtBooking->execute(["complete", $this->id]);

            // 5. Update vehicle mileage + availability
            $availability = ($maintenance === 'yes') ? 'unavailable' : 'available';

            $sqlVehicle = "UPDATE vehicle_basics
                        SET availability = ?
                        WHERE id = ?";
            $stmtVehicle = $this->con->prepare($sqlVehicle);
            $stmtVehicle->execute([$availability, $this->vehicle_id]);

            $this->con->commit();

            // 6. Log vehicle status change with user_id
            //  $statusLabel = ($maintenance === 'yes') ? "maintenance" : "available";
            //  $sqlLog      = "INSERT INTO vehicle_status_history (vehicle_id, status, changed_by, notes)
            // VALUES (?, ?, ?, ?)";
            //  $stmtLog = $this->con->prepare($sqlLog);
            //  $stmtLog->execute([$this->vehicle_id, $statusLabel, $this->account_id, "Booking {$this->id} completed"]);

            // 8. Log booking status change with user_id
            $this->log_history(
                $this->id,
                $this->account_id,
                'complete',
                [
                    'status' => $currentBooking['status'],
                ],
                [
                    'status' => 'complete',
                ]
            );
            return true;

        } catch (Exception $e) {
            $this->con->rollBack();
            error_log("Error completing booking with mileage: " . $e->getMessage());
            return false;
        }
    }

    // complete multiple bookings
    public function complete_multiple($ids)
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $query = "
        UPDATE bookings
        SET status = 'complete'
        WHERE id IN ($placeholders)
          AND status = 'active'
    ";

        $stmt = $this->con->prepare($query);

        return $stmt->execute($ids);
    }

    // revert the status of a booking
    public function revert_status()
    {
        try {
            $this->con->beginTransaction();
            // 1. Get the booking's current status before reverting
            $currentStmt = $this->con->prepare("SELECT status FROM bookings WHERE id = ?");
            $currentStmt->execute([$this->id]);
            $currentBooking = $currentStmt->fetch(PDO::FETCH_ASSOC);

            if (! $currentBooking) {
                throw new Exception("Booking not found");
            }

            // 2. Get the latest status change
            $statusChangeSql  = "SELECT * FROM booking_history WHERE booking_id = ? AND action IN ('activate','complete','cancel') ORDER BY id DESC LIMIT 1";
            $statusChangeStmt = $this->con->prepare($statusChangeSql);
            $statusChangeStmt->execute([$this->id]);

            $statusChange = $statusChangeStmt->fetch(PDO::FETCH_ASSOC);

            if (! $statusChange || empty($statusChange['old_data'])) {
                return false;
            }

            // Decode JSON column to get the previous status
            $oldData        = json_decode($statusChange['old_data'], true);
            $previousStatus = $oldData['status'] ?? null;

            if (! $previousStatus) {
                return false;
            }

            // Fetch vehicle to log vehicle_history
            $vehicleStmt = $this->con->prepare("
                SELECT vehicle_id
                FROM bookings
                WHERE id = ?
            ");

            $vehicleStmt->execute([$this->id]);

            $vehicleId = $vehicleStmt->fetchColumn();

            $vehicleStatus = null;

            switch ($previousStatus) {

                case 'upcoming':
                    $vehicleStatus = 'reserved';
                    break;

                case 'active':
                    $vehicleStatus = 'booked';
                    break;

                case 'complete':
                    $vehicleStatus = 'completed';
                    break;

                case 'cancelled':
                    $vehicleStatus = 'cancelled';
                    break;
            }

            $fleet = new Fleet($this->con);

            $fleet->log_vehicle_status(
                $vehicleId,
                $vehicleStatus,
                $this->account_id,
                "Booking {$this->id} reverted from {$currentBooking['status']} to {$previousStatus}"
            );

            // 3. Update the status of the booking
            $query = "
                UPDATE bookings
                SET
                    status = ?
                WHERE id = ?
            ";

            $stmt = $this->con->prepare($query);

            $stmt->execute([$previousStatus, $this->id]);

            // Update vehicle availability based on previous status value

            // 4. Log revert action in booking history
            $this->log_history($this->id, $this->account_id, 'revert', ['status' => $currentBooking['status']], ['status' => $previousStatus]);

            $this->con->commit();

            return [
                'old_status' => $currentBooking['status'],
                'new_status' => $previousStatus,
            ];
        } catch (Exception $e) {
            $this->con->rollBack();
            error_log("Error reverting booking status: " . $e->getMessage());
            return false;
        }

    }

    // extend a booking
    public function extend_booking()
    {
        try {
            $this->con->beginTransaction();
            // 1. Fetch existing values before updating
            $currentStmt = $this->con->prepare("
            SELECT end_date, duration, total, status
            FROM bookings
            WHERE id = ?
        ");
            $currentStmt->execute([$this->id]);
            $currentBooking = $currentStmt->fetch(PDO::FETCH_ASSOC);

            // 2. Update the booking
            $sql  = "UPDATE bookings SET end_date = ?, total = ?, duration = ? WHERE id = ?";
            $stmt = $this->con->prepare($sql);
            $stmt->execute([
                $this->end_date,
                $this->total,
                $this->duration,
                $this->id,
            ]);

            // 3. Log the extension in booking_history
            $this->log_history(
                $this->id,
                $this->account_id,
                'extend',
                [
                    'end_date' => $currentBooking['end_date'],
                    'duration' => (int) $currentBooking['duration'],
                    'total'    => (float) $currentBooking['total'],
                ],
                [
                    'end_date' => $this->end_date,
                    'duration' => (int) $this->duration,
                    'total'    => (float) $this->total,
                ]
            );

            $this->con->commit();
            return true;
        } catch (Exception $e) {
            $this->con->rollBack();
            error_log("Error extending booking: " . $e->getMessage());
            return false;
        }
        // $sql  = "UPDATE bookings SET end_date = ?, total = ?, duration = ? WHERE id = ?";
        // $stmt = $this->con->prepare($sql);

        // if ($stmt->execute([$this->end_date, $this->total, $this->duration, $this->id])) {
        //     // $this->id = $this->con->lastInsertId();
        //     $this->log_history($this->id, $this->account_id, 'extend', ['status' => $currentBooking['status']], ['status' => $previousStatus])
        //     return true;
        // } else {
        //     // print error if something goes wrong
        //     printf("Error :  % s . \n ", $stmt->error);
        //     return false;
        // }
    }

    // update vehicle fuel details a booking
    public function update_fuel()
    {
        $sql  = "UPDATE bookings SET fuel = ? WHERE id = ?";
        $stmt = $this->con->prepare($sql);

        if ($stmt->execute([$this->fuel, $this->id])) {
            // $this->id = $this->con->lastInsertId();
            return true;
        } else {
            // print error if something goes wrong
            printf("Error :  % s . \n ", $stmt->error);
            return false;
        }
    }

    // get start date from db to be used in calculating total when extending a booking
    public function get_start_date()
    {
        $sql  = "SELECT start_date FROM bookings WHERE id = ? LIMIT 0,1";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->id]);

        $row              = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->start_date = $row['start_date'];
    }

    // get custom_rate from db to be used in calculating total when extending a booking
    public function get_custom_rate()
    {
        $sql  = "SELECT custom_rate FROM bookings WHERE id = ? LIMIT 0,1";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->id]);

        $row               = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->custom_rate = $row['custom_rate'];
    }

    // get vehicle_id from db to be used in getting daily rate and calculating total when extending a booking
    public function get_vehicle_id()
    {
        $sql  = "SELECT vehicle_id FROM bookings WHERE id = ? LIMIT 0,1";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->id]);

        $row              = $stmt->fetch(PDO::FETCH_ASSOC);
        $this->vehicle_id = $row['vehicle_id'];
    }

    // get a voucher details
    public function voucher_details($id)
    {
        try {
            $sql = "SELECT
                b.id, b.booking_no, b.custom_rate, b.driver_fee, b.fuel, b.vat, b.total,
                b.cdw_total, b.subtotal, b.start_date, b.start_time, b.end_date, b.end_time,
                b.created_at,
                vb.make, vb.model, vb.number_plate, vp.daily_rate,
                c.first_name AS customer_first_name, c.last_name AS customer_last_name,
                COALESCE(a.name, CONCAT(d.first_name, ' ', d.last_name)) AS driver_name
            FROM bookings b
            INNER JOIN vehicle_basics vb ON b.vehicle_id = vb.id
            INNER JOIN customer_details c ON b.customer_id = c.id
            INNER JOIN vehicle_pricing vp ON b.vehicle_id = vp.vehicle_id
            LEFT JOIN drivers d ON b.driver_id = d.id
            LEFT JOIN accounts a ON b.account_driver_id = a.id
            WHERE b.id = ?";

            $stmt = $this->con->prepare($sql);
            $stmt->execute([$id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (\Throwable $th) {
            return null;
        }
    }

    // get a invoice details
    public function invoice_details()
    {
        $query = "SELECT b.id, b.booking_no, b.start_date, b.end_date,
                     b.duration AS duration_days,
                     b.daily_rate, c.first_name AS customer_first_name,
                     c.last_name AS customer_last_name, c.email AS customer_email,
                     v.make, v.model, v.number_plate
              FROM bookings b
              JOIN customers c ON b.customer_id = c.id
              JOIN vehicles v ON b.vehicle_id = v.id
              WHERE b.id = ?";
        $stmt = $this->con->prepare($query);
        $stmt->execute([$this->id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // get cdw calculation resources: vehicle_id, start_date, end_date
    public function get_cdw_calc_resources()
    {
        try {
            $query = "SELECT vehicle_id, start_date, end_date
                  FROM {$this->table}
                  WHERE id = ?";

            $stmt = $this->con->prepare($query);
            $stmt->execute([$this->id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                // Assign directly to Booking object
                $this->vehicle_id = $row['vehicle_id'];
                $this->start_date = $row['start_date'];
                $this->end_date   = $row['end_date'];

                return $row; // return array for external use if needed
            }

            return false; // no booking found

        } catch (PDOException $e) {
            // Bubble up error so caller can handle it
            throw new Exception("SQL Error in get_cdw_calc_resources: " . $e->getMessage());
        }

    }
    // ------------------------------------ BOOKING UPDATE ------------------------------------

    // update a booking

    public function update()
    {
        $sql = "UPDATE bookings
            SET vehicle_id = ?,
                customer_id = ?,
                account_id = ?,
                account_driver_id = ?,
                start_date = ?,
                end_date = ?,
                start_time = ?,
                end_time = ?,
                duration = ?,
                custom_rate = ?,
                voucher_rate = ?,
                subtotal = ?,
                vat = ?,
                total = ?,
                driver_fee = ?,
                commissionable = ?,
                below_rate = ?
            WHERE id = ?";

        $stmt = $this->con->prepare($sql);

        return $stmt->execute([
            $this->vehicle_id,
            $this->c_id,
            $this->account_id,
            $this->d_id,
            $this->start_date,
            $this->end_date,
            $this->start_time,
            $this->end_time,
            $this->duration,
            $this->custom_rate,
            $this->voucher_rate,
            $this->subtotal,
            $this->vat,
            $this->total,
            $this->driver_fee,
            $this->commissionable,
            $this->below_rate,
            $this->id,
        ]);
    }

    // when an event in the dashboard has been dragged
    public function update_dash_dates()
    {
        $sql  = "UPDATE bookings SET start_date = ?, end_date = ? WHERE id = ?";
        $stmt = $this->con->prepare($sql);
        if ($stmt->execute([$this->start_date, $this->end_date, $this->id])) {
            return true;
        } else {
            return false;
        }

    }

    // when a vehicle has been changed in the calendar dashboard
    public function update_dash_vehicle()
    {
        $sql  = "UPDATE bookings SET vehicle_id = ?, start_date = ?, end_date = ?, total = ? WHERE id = ?";
        $stmt = $this->con->prepare($sql);
        if ($stmt->execute([$this->vehicle_id, $this->start_date, $this->end_date, $this->total, $this->id])) {
            return true;
        } else {
            return false;
        }
    }

    // function to calculate the duration of a booking
    public static function calculateDuration($start_date, $start_time, $end_date, $end_time, $override = false)
    {
        $startDateTime = strtotime("$start_date $start_time");
        $endDateTime   = strtotime("$end_date $end_time");

        // Base day difference
        $days = floor(($endDateTime - $startDateTime) / 86400);

        // Expected end datetime if exactly $days later at same start time
        $expectedEnd = strtotime("+{$days} days", $startDateTime);

        // Allowance window (+2 hours)
        $allowanceEnd = $expectedEnd + (2 * 3600);

        $extraDay = 0;
        if ($endDateTime > $allowanceEnd) {
            $extraDay = 1;
        }

        if ($override) {
            $extraDay = 0;
        }

        return $days + $extraDay;
    }

}
