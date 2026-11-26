<?php
// this class is a model for vehicle details.
class Fleet
{
    // DB STUFF
    private $con;
    private $table            = "vehicle_basics";
    private $pricing_table    = "vehicle_pricing";
    private $categories_table = "vehicle_categories";

    // User properties
    public $account_id;

    // Vehicle properties
    public $id;
    public $make;
    public $model;
    public $number_plate;
    public $seats;
    public $fuel;
    public $transmission;
    public $category_id;
    public $category_name;
    public $colour;
    public $drive_train;
    public $capacity;
    public $cylinders;
    public $horsepower;
    public $economy_city;
    public $economy_highway;
    public $acceleration;
    public $aspiration;
    public $mileage; // current vehicle mileage (reading on the odometer)
    public $service; //next service mileage

    //pricing properties
    public $pricing_id;
    public $daily_rate;
    public $vehicle_excess;
    public $refundable_security_deposit;
    public $monthly_target;
    public $cdw_rate;
    public $cdw_vehicle_excess;

    // issue properties
    public $issue_id;
    public $issue_title;
    public $issue_description;
    public $resolution_cost;
    public $resolution_date;

    // work order properties
    public $work_order_id;
    public $work_order_title;
    public $work_order_description;
    public $work_order_status;
    public $work_order_mileage;
    public $work_order_service;
    public $work_order_scheduled_date;
    public $work_order_labor_cost;
    public $work_order_parts_cost;
    public $work_order_total_cost;
    public $work_order_assigned_to;
    public $work_order_mpesa_code;

    // extras properties
    public $extras_id;
    public $bluetooth;
    public $keyless_entry;
    public $gps;
    public $reverse_cam;
    public $audio_input;
    public $android_auto;
    public $apple_carplay;
    public $sunroof;

    // requirements properties
    public $req_id;
    public $req_title;
    public $req_description;
    public $req_priority;
    public $req_status;
    public $req_category;
    public $req_cost_estimate;
    public $req_actual_cost;
    public $req_due_date;
    public $req_completed_at;
    public $req_notes;

    public $title; // to be used in getting vehicle make, model, number plate for calendar
    public $url;   // for getting and saving an image url
    public $agent_id;
    public $deleted;
    public $created_at;

    // Constructor with DB
    public function __construct($db)
    {
        // when we instantiate a new post we'll pass in the db as a parameter
        $this->con = $db;
    }
    // ---------------------------------------- STATUS HISTORY FUNCTIONS  ----------------------------------------
    public function log_vehicle_status(
        $vehicle_id,
        $status,
        $changed_by = null,
        $notes = null
    ) {
        $sql = "
        INSERT INTO vehicle_status_history
        (
            vehicle_id,
            status,
            changed_by,
            notes
        )
        VALUES (?, ?, ?, ?)
    ";

        $stmt = $this->con->prepare($sql);

        return $stmt->execute([
            $vehicle_id,
            $status,
            $changed_by,
            $notes,
        ]);
    }

    // get vehicles
    public function read()
    {
        $status = "false";
        //create the query
        $query = "SELECT c.name AS category_name, v.id, v.category_id, v.make, v.model, v.number_plate, v.created_at, vp.daily_rate FROM vehicle_basics v INNER JOIN vehicle_categories c ON v.category_id = c.id INNER JOIN vehicle_pricing vp ON v.id = vp.vehicle_id WHERE v.deleted = ?";

        // prepare statement
        $stmt = $this->con->prepare($query);

        //execuute the query
        $stmt->execute([$status]);

        return $stmt;

    }

    public function read_catalog()
    {
        $status = "false";

        //create the query
        $query = "SELECT
          vb.id,
          vb.make,
          vb.model,
          vb.number_plate,
          cat.name AS category_name,
          cat.id AS category_id,
          vb.drive_train,
          vb.seats,
          vb.fuel,
          vb.transmission,
          vb.image,
          vb.deleted,
          vp.daily_rate,
          vp.vehicle_excess,
          vp.refundable_security_deposit,
          vp.monthly_target,
          vi.url AS earliest_image_url
        FROM vehicle_basics vb
        INNER JOIN vehicle_pricing vp ON vb.id = vp.vehicle_id
        INNER JOIN vehicle_categories cat ON vb.category_id = cat.id
        LEFT JOIN (
          SELECT vehicle_id, url
          FROM vehicle_images
          WHERE (vehicle_id, created_at) IN (
            SELECT vehicle_id, MIN(created_at)
            FROM vehicle_images
            GROUP BY vehicle_id
          )
        ) vi ON vb.id = vi.vehicle_id WHERE vb.deleted = ?";

        $stmt = $this->con->prepare($query);

        //execuute the query
        $stmt->execute([$status]);

        return $stmt;
    }

    // get single vehicle
    public function read_single()
    {
        try {
            $query = "SELECT
            vb.id,
            vb.make,
            vb.model,
            vb.number_plate,
            cat.name AS category_name,
            cat.id AS category_id,
            vb.drive_train,
            vb.seats,
            vb.fuel,
            vb.transmission,
            vb.image,
            vb.maintenance,
            vb.mileage,
            vb.service,
            vb.deleted,
            vp.daily_rate,
            vp.vehicle_excess,
            vp.refundable_security_deposit,
            vp.monthly_target,
            vi.url AS earliest_image_url
        FROM vehicle_basics vb
        INNER JOIN vehicle_pricing vp ON vb.id = vp.vehicle_id
        INNER JOIN vehicle_categories cat ON vb.category_id = cat.id
        LEFT JOIN (
            SELECT vehicle_id, url
            FROM vehicle_images
            WHERE (vehicle_id, created_at) IN (
                SELECT vehicle_id, MIN(created_at)
                FROM vehicle_images
                GROUP BY vehicle_id
            )
        ) vi ON vb.id = vi.vehicle_id
        WHERE vb.id = ?
        LIMIT 1";

            $stmt = $this->con->prepare($query);
            $stmt->execute([$this->id]);
            return $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

    // models/Booking.php

    public function get_vehicle_history()
    {
        try {
            $sql = "SELECT vsh.id, vsh.vehicle_id, vsh.status, vsh.notes, vsh.changed_by, vsh.created_at,
                       acc.name AS account_name
                FROM vehicle_status_history vsh
                LEFT JOIN accounts acc ON vsh.changed_by = acc.id
                WHERE vsh.vehicle_id = :vehicle_id
                ORDER BY vsh.created_at DESC";

            $stmt = $this->con->prepare($sql);
            $stmt->bindParam(':vehicle_id', $this->id, PDO::PARAM_INT);
            $stmt->execute();

            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (PDOException $e) {
            error_log("Error fetching vehicle history: " . $e->getMessage());
            return [];
        }
    }

    // create vehicle
    public function create()
    {
        // Create the query
        $sql = "INSERT INTO vehicle_basics (make, model, number_plate, category_id, fuel, seats, transmission, drive_train) VALUES (?,?,?,?,?,?,?,?)";

        // prepare the statement
        $stmt = $this->con->prepare($sql);

        //clean the data
        // $this->title       = htmlspecialchars(strip_tags($this->title));
        // $this->body        = htmlspecialchars(strip_tags($this->body));
        // $this->author      = htmlspecialchars(strip_tags($this->author));
        // $this->category_id = htmlspecialchars(strip_tags($this->category_id));

        if ($stmt->execute([$this->make, $this->model, $this->number_plate, $this->category_id, $this->fuel, $this->seats, $this->transmission, $this->drive_train])) {
            $this->id = $this->con->lastInsertId();
            return true;
        } else {

            // print error if something goes wrong
            printf("Error: %s.\n", $stmt->error);
            return false;
        }

    }

    // function to save the pricing details of a vehicle
    public function create_pricing()
    {
        try {
            $sql = "INSERT INTO vehicle_pricing (vehicle_id, daily_rate, vehicle_excess, refundable_security_deposit, cdw_rate, monthly_target) VALUES (?,?,?,?,?,?)";
            // prepare the statement
            $stmt = $this->con->prepare($sql);

            $success = $stmt->execute([
                $this->id,
                $this->daily_rate,
                $this->vehicle_excess,
                $this->refundable_security_deposit,
                $this->cdw_rate,
                $this->monthly_target,
            ]);

            return $success;
        } catch (PDOException $e) {
            // Log or bubble up the SQL error
            throw new Exception("SQL Error in update_pricing: " . $e->getMessage());
        }
    }

    // function to update pricing details of a vehicle
    public function update_pricing()
    {
        try {
            $sql = "UPDATE vehicle_pricing
                   SET daily_rate = ?,
                       vehicle_excess = ?,
                       refundable_security_deposit = ?,
                       cdw_rate = ?,
                       monthly_target = ?,
                       cdw_vehicle_excess = ?
                 WHERE vehicle_id = ?";

            $stmt = $this->con->prepare($sql);

            $success = $stmt->execute([
                $this->daily_rate,
                $this->vehicle_excess,
                $this->refundable_security_deposit,
                $this->cdw_rate,
                $this->monthly_target,
                $this->cdw_vehicle_excess,
                $this->id,
            ]);

            return $success;

        } catch (PDOException $e) {
            // Log or bubble up the SQL error
            throw new Exception("SQL Error in update_pricing: " . $e->getMessage());
        }
    }
    // function to get save the details of a vehicle
    public function create_extras()
    {
        $sql = "INSERT INTO vehicle_extras (vehicle_id) VALUES (?)";

        // prepare the statement
        $stmt = $this->con->prepare($sql);

        if ($stmt->execute([$this->id])) {
            return true;
        } else {
            // print error if something goes wrong
            printf("Error: %s.\n", $stmt->error);
            return false;
        }
    }

    // function to get save extras of a vehicle
    public function save_extras()
    {
        $sql = "UPDATE vehicle_extras SET bluetooth = ?, keyless_entry = ?, reverse_cam = ?, audio_input = ?, gps = ?, android_auto = ?, apple_carplay = ?, sunroof = ? WHERE vehicle_id = ?";

        // prepare the statement
        $stmt = $this->con->prepare($sql);

        if ($stmt->execute([$this->bluetooth, $this->keyless_entry, $this->reverse_cam, $this->audio_input, $this->gps, $this->android_auto, $this->apple_carplay, $this->sunroof, $this->id])) {
            return true;
        } else {
            // print error if something goes wrong
            printf("Error: %s.\n", $stmt->error);
            return false;
        }

    }

    // function to save requirements of a vehicle
    public function save_requirements()
    {
        $sql  = "INSERT INTO vehicle_requirements (vehicle_id, title, description, priority, status, category, assigned_to, cost_estimate, actual_cost, due_date, completed_at, notes) VALUES (?,?,?,?,?,?,?,?,?,?,?,?)";
        $stmt = $this->con->prepare($sql);

        // Bind values, using null for optional fields if not set
        $assigned_to   = isset($this->req_assigned_to) ? $this->req_assigned_to : null;
        $cost_estimate = isset($this->req_cost_estimate) ? $this->req_cost_estimate : null;
        $actual_cost   = isset($this->req_actual_cost) ? $this->req_actual_cost : null;
        $due_date      = isset($this->req_due_date) ? $this->req_due_date : null;
        $completed_at  = isset($this->req_completed_at) ? $this->req_completed_at : null;
        $notes         = isset($this->req_notes) ? $this->req_notes : null;

        if ($stmt->execute([
            $this->id,
            $this->req_title,
            $this->req_description,
            $this->req_priority,
            $this->req_status,
            $this->req_category,
            $this->agent_id,
            $this->req_cost_estimate,
            $this->req_actual_cost,
            $this->req_due_date,
            $this->req_completed_at,
            $this->req_notes,
        ])) {
            return ["status" => "Success", "message" => "Requirement saved"];
        } else {
            return ["status" => "Error", "message" => $stmt->errorInfo()];
        }
    }

    // function to update requirement
    public function update_requirement()
    {
        $sql = "UPDATE vehicle_requirements
            SET title = ?,
                description = ?,
                priority = ?,
                status = ?,
                category = ?,
                assigned_to = ?,
                cost_estimate = ?,
                actual_cost = ?,
                due_date = ?,
                completed_at = ?,
                notes = ?
            WHERE id = ?";

        $stmt = $this->con->prepare($sql);

        $assigned_to   = isset($this->req_assigned_to) ? $this->req_assigned_to : null;
        $cost_estimate = isset($this->req_cost_estimate) ? $this->req_cost_estimate : null;
        $actual_cost   = isset($this->req_actual_cost) ? $this->req_actual_cost : null;
        $due_date      = isset($this->req_due_date) ? $this->req_due_date : null;
        $completed_at  = isset($this->req_completed_at) ? $this->req_completed_at : null;
        $notes         = isset($this->req_notes) ? $this->req_notes : null;

        if ($stmt->execute([
            $this->req_title,
            $this->req_description,
            $this->req_priority,
            $this->req_status,
            $this->req_category,
            $assigned_to,
            $cost_estimate,
            $actual_cost,
            $due_date,
            $completed_at,
            $notes,
            $this->req_id,
        ])) {
            return ["status" => "success", "message" => "Requirement updated"];
        } else {
            return ["status" => "error", "message" => $stmt->errorInfo()];
        }
    }

    // function to get save an image of a vehicle
    public function save_image()
    {
        $sql = "INSERT INTO vehicle_images (url, vehicle_id) VALUES (?,?)";

        // prepare the statement
        $stmt = $this->con->prepare($sql);

        if ($stmt->execute([$this->url, $this->id])) {
            return true;
        } else {
            // print error if something goes wrong
            printf("Error: %s.\n", $stmt->error);
            return false;
        }

    }

    // function to update the basic details of vehicle
    public function update_base()
    {
        try {
            // 1. Fetch current vehicle mileage + service
            $stmtCurrent = $this->con->prepare("SELECT mileage, service FROM vehicle_basics WHERE id = ?");
            $stmtCurrent->execute([$this->id]);
            $row = $stmtCurrent->fetch(PDO::FETCH_ASSOC);

            if (! $row) {
                throw new Exception("Vehicle not found with id {$this->id}");
            }

            $currentMileage = intval($row['mileage']);
            $currentService = intval($row['service']);

            // 2. Validation: new mileage must be >= current mileage
            if ($this->mileage < $currentMileage) {
                throw new Exception("Mileage entered ({$this->mileage}) is less than current vehicle mileage ({$currentMileage})");
            }

            // 3. Validation: new service mileage must be >= current service mileage
            if ($this->service < $currentService) {
                throw new Exception("Service mileage entered ({$this->service}) is less than current service mileage ({$currentService})");
            }

            // 4. Proceed with update
            $query = "UPDATE vehicle_basics
                  SET make = ?, model = ?, number_plate = ?, seats = ?, fuel = ?, transmission = ?, category_id = ?, colour = ?, drive_train = ?, capacity = ?, cylinders = ?, economy_city = ?, economy_highway = ?, acceleration = ?, aspiration = ?, horsepower = ?, mileage = ?, service = ?
                  WHERE id = ?";

            $stmt = $this->con->prepare($query);

            $stmt->execute([
                $this->make,
                $this->model,
                $this->number_plate,
                $this->seats,
                $this->fuel,
                $this->transmission,
                $this->category_id,
                $this->colour,
                $this->drive_train,
                $this->capacity,
                $this->cylinders,
                $this->economy_city,
                $this->economy_highway,
                $this->acceleration,
                $this->aspiration,
                $this->horsepower,
                $this->mileage,
                $this->service,
                $this->id,
            ]);

            return true;
        } catch (Exception $e) {
            error_log("Error updating vehicle basics: " . $e->getMessage());
            return [
                "status"  => "Error",
                "message" => $e->getMessage(),
            ];
        }
    }

    public function update_rate()
    {
        $sql  = "UPDATE vehicle_pricing SET daily_rate = ? WHERE vehicle_id = ?";
        $stmt = $this->con->prepare($sql);
        if ($stmt->execute([$this->daily_rate, $this->id])) {
            return true;
        } else {
            // print error if something goes wrong
            printf("Error: %s.\n", $stmt->error);
            return false;
        }

    }

    // update availability and maintenance status
    public function update_status($status, $user_id)
    {
        try {
            // Default values
            $availability = 'unavailable';
            $maintenance  = 'no';
            $notes        = '';

            // Map status to availability/maintenance + descriptive notes
            if ($status === 'available') {
                $availability = 'available';
                $notes        = "Vehicle marked available";
            } elseif ($status === 'maintenance') {
                $maintenance = 'yes';
                $notes       = "Vehicle put under maintenance";
            } elseif ($status === 'booked') {
                $availability = 'unavailable';
                $notes        = "Vehicle marked as booked";
            } elseif ($status === 'clear_maintenance') {
                $availability = 'available';
                $maintenance  = 'no';
                $notes        = "Vehicle removed from maintenance";
            }

            $query = "UPDATE vehicle_basics
                  SET availability = :availability, maintenance = :maintenance
                  WHERE id = :id";

            $stmt = $this->con->prepare($query);
            $stmt->bindParam(':availability', $availability);
            $stmt->bindParam(':maintenance', $maintenance);
            $stmt->bindParam(':id', $this->id);

            if ($stmt->execute()) {
                // Log the status change with descriptive notes
                $this->log_status_change($status, $user_id, $notes);

                return ["status" => "Success", "message" => $notes];
            } else {
                return ["status" => "Error", "message" => "Failed to update vehicle status"];
            }
        } catch (PDOException $e) {
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

    // clear maintenance
    public function clear_maintenance($user_id)
    {
        try {
            $sql = "UPDATE vehicle_basics
                SET maintenance = 'no', availability = 'available'
                WHERE id = :id";

            $stmt = $this->con->prepare($sql);
            $stmt->bindParam(':id', $this->id);

            if ($stmt->execute()) {

                return ["status" => "Success", "message" => "Vehicle maintenance cleared, now available"];
            } else {
                return ["status" => "Error", "message" => "Failed to clear maintenance"];
            }
        } catch (PDOException $e) {
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

    // function to delete a vehicle
    public function delete_vehicle()
    {
        $deleted = "true";
        $sql     = "UPDATE vehicle_basics SET deleted = ? WHERE id = ?";
        $stmt    = $this->con->prepare($sql);
        if ($stmt->execute([$deleted, $this->id])) {
            return true;
        } else {
            // print error if something goes wrong
            printf("Error: %s.\n", $stmt->error);
            return false;
        }
    }

    // function to restore a vehicle
    public function restore_vehicle()
    {
        $deleted = "false";
        $sql     = "UPDATE vehicle_basics SET deleted = ? WHERE id = ?";
        $stmt    = $this->con->prepare($sql);
        if ($stmt->execute([$deleted, $this->id])) {
            return true;
        } else {
            // print error if something goes wrong
            printf("Error: %s.\n", $stmt->error);
            return false;
        }
    }

    // function to delete multiple vehicles
    public function delete_multiple($ids)
    {
        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $query = "
        UPDATE vehicle_basics
        SET deleted = 'true'
        WHERE id IN ($placeholders)
    ";

        $stmt = $this->con->prepare($query);

        return $stmt->execute($ids);
    }

    //  ---------------------------------------- GENERAL VEHICLE READ FUNCTIONS ----------------------------------------

    // function to get the ids of a vehicle with a numbler plate like the onw given.
    public function check_unique_number_plate()
    {
        $sql = "SELECT id FROM vehicle_basics WHERE number_plate LIKE ?";
        // prepare the statement
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->number_plate]);
        return $stmt;

    }

    // function to get the images of a vehicle
    public function get_vehicle_images()
    {
        $query = "SELECT id, url FROM vehicle_images WHERE vehicle_id = ? ORDER BY created_at DESC";
        $stmt  = $this->con->prepare($query);
        $stmt->execute([$this->id]);
        return $stmt;
    }

    // function to get the basics of a vehicle based on its id
    public function get_vehicle_base()
    {
        try {
            $query = "SELECT * FROM vehicle_basics WHERE id = ?";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$this->id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (! $row) {
                throw new Exception("Vehicle not found with id {$this->id}");
            }

            // Assign fields dynamically
            foreach ($row as $field => $value) {
                $this->$field = $value;
            }

            return $row;
        } catch (PDOException $e) {
            error_log("SQL Error in get_vehicle_base: " . $e->getMessage());
            return null;
        } catch (Exception $e) {
            error_log("Error in get_vehicle_base: " . $e->getMessage());
            return null;
        }
    }

    // function to get pricing details of a vehicle
    public function get_vehicle_pricing()
    {
        try {
            $query = "SELECT id, daily_rate, vehicle_excess, refundable_security_deposit, cdw_rate, monthly_target, cdw_vehicle_excess FROM vehicle_pricing WHERE vehicle_id = ?";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$this->id]);

            //fetch the array
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (! $row) {
                // No extras found for this vehicle
                return null;
            }

            // Keep vehicle id intact, store extras id separately
            $this->pricing_id = $row['id'];

            // Dynamically assign extras
            $fields = [
                'daily_rate',
                'vehicle_excess',
                'refundable_security_deposit',
                'cdw_rate',
                'monthly_target',
                'cdw_vehicle_excess',
            ];

            foreach ($fields as $field) {
                $this->$field = $row[$field];
            }

            return $row;

        } catch (PDOException $e) {
            // Bubble up SQL error so the endpoint can handle it
            throw new Exception("SQL Error in get_vehicle_extras: " . $e->getMessage());
        }
    }

    // function to get the extra details of a vehicle
    public function get_vehicle_extras()
    {
        try {
            $query = "SELECT id, bluetooth, keyless_entry, reverse_cam, audio_input, gps, apple_carplay, android_auto, sunroof FROM vehicle_extras WHERE vehicle_id = ?";
            $stmt  = $this->con->prepare($query);
            $stmt->execute([$this->id]);

            //fetch the array
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (! $row) {
                // No extras found for this vehicle
                return null;
            }

            // Keep vehicle id intact, store extras id separately
            $this->extras_id = $row['id'];

            // Dynamically assign extras
            $fields = [
                'bluetooth',
                'keyless_entry',
                'reverse_cam',
                'audio_input',
                'gps',
                'apple_carplay',
                'android_auto',
                'sunroof',
            ];

            foreach ($fields as $field) {
                $this->$field = $row[$field];
            }

            return $row;

        } catch (PDOException $e) {
            // Bubble up SQL error so the endpoint can handle it
            throw new Exception("SQL Error in get_vehicle_extras: " . $e->getMessage());

        }

    }

    // Get the requirements of a certain vehicle
    public function read_requirements()
    {
        try {
            $sql  = "SELECT * FROM vehicle_requirements WHERE vehicle_id = ?";
            $stmt = $this->con->prepare($sql);
            $stmt->execute([$this->id]);
            return $stmt->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

    // Get single requirement
    public function read_requirement()
    {
        try {
            $sql  = "SELECT * FROM vehicle_requirements WHERE id = ?";
            $stmt = $this->con->prepare($sql);
            $stmt->execute([$this->req_id]);
            return $stmt->fetch();
        } catch (Exception $e) {
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

    // function to retrieve all categories for saving a vehicle
    public function categories()
    {
        $sql  = "SELECT id, name FROM " . $this->categories_table . " ORDER BY id ASC";
        $stmt = $this->con->prepare($sql);
        $stmt->execute();
        return $stmt;
    }

    // function to get a vehicle's category id based on the vehicle's id
    public function category()
    {

        $sql  = "SELECT category_id FROM vehicle_basics WHERE id = ?";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->id]);
        $res = $stmt->fetch();

        // set category_id property of the class
        $this->category_id = $res['category_id'];

        // return $stmt;
    }

    // function to get the daily rate of a vehicle based on its id.
    public function get_daily_rate()
    {
        $sql  = "SELECT daily_rate FROM vehicle_pricing WHERE vehicle_id = ? LIMIT 0,1";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->id]);
        $res = $stmt->fetch();

        // set vehicle pricing property of the class
        $this->daily_rate = $res['daily_rate'];
    }

    public function get_cdw_rate()
    {
        try {
            $sql = "SELECT cdw_rate
                 FROM vehicle_pricing
                 WHERE vehicle_id = ?
                 LIMIT 1";

            $stmt = $this->con->prepare($sql);
            $stmt->execute([$this->id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                $this->cdw_rate = (float) $row['cdw_rate'];
                return $this->cdw_rate; // return value for external use
            }

            // No pricing found
            return null;

        } catch (PDOException $e) {
            throw new Exception("SQL Error in get_cdw_rate: " . $e->getMessage());
        }

    }

    // get vehicles for new booking
// models/Fleet.php

// get vehicles for new booking with pricing
    public function booking_vehicles_with_pricing()
    {
        $status = "false";

        try {
            $this->con->beginTransaction();
            $query = "SELECT vb.id, vb.make, vb.model, vb.number_plate, vp.daily_rate, vb.category_id
                  FROM vehicle_basics vb
                  LEFT JOIN vehicle_pricing vp ON vb.id = vp.vehicle_id
                  WHERE vb.deleted = ? AND vb.partner_id IS NULL
                  ORDER BY vb.id DESC";
            $stmt = $this->con->prepare($query);
            $stmt->execute([$status]);
            $this->con->commit();
        } catch (Exception $e) {
            $this->con->rollback();
        }

        return $stmt;
    }

    public function workplan_vehicles()
    {
        $status = 'false';
        $query  = "SELECT v.id, CONCAT(make, ' ', model, ' ', number_plate) AS title, cat.name AS category FROM vehicle_basics v INNER JOIN vehicle_categories cat ON v.category_id = cat.id WHERE v.deleted = ? ORDER BY title DESC";
        $stmt   = $this->con->prepare($query);
        $stmt->execute([$status]);

        //fetch the array
        // $row = $stmt->fetch(PDO::FETCH_ASSOC);

        // $this->category_id = row['category_id'];

        return $stmt;
    }

    // count the total number of vehicles
    public function vehicle_count()
    {
        $sql  = "SELECT id FROM vehicle_basics";
        $stmt = $this->con->prepare($sql);
        $stmt->execute();
        return $stmt;
    }

    //count the total number of vehicles actively out there (active booking)
    public function active_vehicles()
    {
        $status  = "active";
        $deleted = "false";
        $sql     = "SELECT b.vehicle_id, b.id AS booking_id, v.make, v.model, v.number_plate, b.end_date, b.booking_no FROM vehicle_basics v JOIN bookings b ON b.vehicle_id = v.id WHERE b.status = ? AND v.deleted = ?";
        $stmt    = $this->con->prepare($sql);
        $stmt->execute([$status, $deleted]);
        return $stmt;

    }
    //count the total number of vehicles reserved  (upcoming booking)
    public function reserved_vehicles()
    {
        $status = "upcoming";
        $sql    = "SELECT vehicle_id FROM bookings WHERE status = ?";
        $stmt   = $this->con->prepare($sql);
        $stmt->execute([$status]);
        return $stmt;

    }

    public function deleted_vehicles()
    {
        $deleted = "true";
        $sql     = "SELECT c.name AS category_name, v.id, v.category_id, v.make, v.model, v.number_plate, v.created_at, vp.daily_rate FROM vehicle_basics v INNER JOIN vehicle_categories c ON v.category_id = c.id INNER JOIN vehicle_pricing vp ON v.id = vp.vehicle_id WHERE v.deleted = ?";
        $stmt    = $this->con->prepare($sql);
        $stmt->execute([$deleted]);
        return $stmt;
    }

    //get bookings ending today
    public function due_out_count()
    {
        $sql  = "SELECT id FROM bookings WHERE DATE(end_date) = CURRENT_DATE";
        $stmt = $this->con->prepare($sql);
        $stmt->execute();
        return $stmt;
    }

    // get all vehicle ids in a given category
    public function vehicles_in_category()
    {
        $sql  = "SELECT id FROM vehicle_basics WHERE category_id = ?";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->category_id]);
        return $stmt;
    }

    //  ---------------------------------------- VEHICLE ISSUES FUNCTIONS ----------------------------------------
    public function read_issues()
    {
        $sql  = "SELECT vb.make, vb.model, vb.number_plate, vi.id, vi.title, vi.resolution_cost, vi.status, vi.created_at FROM vehicle_issues vi INNER JOIN vehicle_basics vb ON vi.vehicle_id = vb.id ORDER BY created_at DESC";
        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt;
    }

    public function read_issue()
    {
        $sql  = "SELECT vb.make, vb.model, vb.number_plate, vi.id, vi.title, vi.description, vi.resolution_cost, vi.status, vi.created_at FROM vehicle_issues vi INNER JOIN vehicle_basics vb ON vi.vehicle_id = vb.id WHERE vi.id = ? ORDER BY created_at DESC";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->issue_id]);

        //fetch the array
        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        //set the properties
        $this->make              = $row['make'];
        $this->model             = $row['model'];
        $this->number_plate      = $row['number_plate'];
        $this->issue_title       = $row['title'];
        $this->issue_description = $row['description'];
        $this->resolution_cost   = $row['resolution_cost'];
        $this->resolution_date   = $row['created_at'];
    }

    public function create_issue()
    {
        $query = "INSERT INTO vehicle_issues (vehicle_id, title, description, resolution_cost) VALUES (?,?,?,?)";
        $stmt  = $this->con->prepare($query);
        if ($stmt->execute([$this->id, $this->title, $this->description, $this->resolution_cost])) {
            $this->issue_id = $this->con->lastInsertId();
            return true;
        } else {
            // print error if something goes wrong
            printf("Error: %s.\n", $stmt->error);
            return false;
        }
    }

    // ---------------------------------------- WORK ORDER FUNCTIONS  ----------------------------------------

    public function create_work_order($items)
    {
        try {
            $this->con->beginTransaction();

            // $partsCostInput = is_numeric($this->work_order_parts_cost) ? $this->work_order_parts_cost : 0;
            // $laborCostInput = is_numeric($this->work_order_labor_cost) ? $this->work_order_labor_cost : 0;

            // Normalize inputs to numeric
            $partsCostInput = is_numeric($this->work_order_parts_cost) ? (float) $this->work_order_parts_cost : 0;
            $laborCostInput = is_numeric($this->work_order_labor_cost) ? (float) $this->work_order_labor_cost : 0;

            // Insert base work order
            $sql = "INSERT INTO work_orders
            (vehicle_id, title, description, status, mileage, scheduled_date, labor_cost, parts_cost, total_cost, service)
            VALUES (?, ?, ?, 'open', ?, ?, ?, ?, 0, 0)";
            $stmt = $this->con->prepare($sql);
            $stmt->execute([$this->id, $this->work_order_title, $this->work_order_description, $this->work_order_mileage, $this->work_order_scheduled_date, $laborCostInput, $partsCostInput]);

            $workOrderId = $this->con->lastInsertId();

            // Generate work_order_number based on ID
            $workOrderNumber = "WO-" . str_pad($workOrderId, 3, "0", STR_PAD_LEFT);
            $updateNumber    = $this->con->prepare("UPDATE work_orders SET work_order_number = ? WHERE id = ?");
            $updateNumber->execute([$workOrderNumber, $workOrderId]);

            // Handle items (can be empty)
            $subtotal = 0;
            if (! empty($items)) {
                $itemStmt = $this->con->prepare("INSERT INTO work_order_items (work_order_id, item, cost, quantity) VALUES (?, ?, ?, ?)");
                foreach ($items as $item) {
                    $itemStmt->execute([$workOrderId, $item['item'], $item['cost'], $item['quantity']]);
                    $subtotal += $item['cost'] * $item['quantity'];
                }
            }

            // Decide parts_cost
            // If items exist, use subtotal. Otherwise, use manual input.
            $partsCost  = ! empty($items) ? $subtotal : $partsCostInput;

            // Grand total = labor + parts
            $grandTotal = $laborCostInput + $partsCost;

            // Update totals
            $updateTotals = $this->con->prepare("UPDATE work_orders SET parts_cost = ?, total_cost = ? WHERE id = ?");
            $updateTotals->execute([$partsCost, $grandTotal, $workOrderId]);

            // 🔧 Update vehicle_basics service mileage if provided
            if (! empty($this->work_order_service)) {
                $updateVehicleService = $this->con->prepare("UPDATE vehicle_basics SET service = ? WHERE id = ?");
                $updateVehicleService->execute([$this->work_order_service, $this->id]);
            }

            $this->con->commit();

            return [
                "status"            => "Success",
                "message"           => "Work order created successfully",
                "work_order_id"     => $workOrderId,
                "work_order_number" => $workOrderNumber,
                "subtotal"          => $subtotal,
                "grand_total"       => $grandTotal,
            ];
        } catch (Exception $e) {
            $this->con->rollBack();
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

    public function list_work_orders($status = null, $vehicleId = null)
    {
        try {
            // Base query
            $sql = "SELECT
                    wo.id,
                    wo.work_order_number,
                    wo.vehicle_id,
                    vb.make,
                    vb.model,
                    vb.number_plate,
                    wo.title,
                    wo.description,
                    wo.status,
                    wo.scheduled_date,
                    wo.completion_date,
                    wo.labor_cost,
                    wo.parts_cost,
                    wo.total_cost,
                    wo.assigned_to,
                    wo.approved_by,
                    wo.created_at,
                    wo.service AS work_order_service,
                    vb.service AS vehicle_next_service,
                    CASE
                        WHEN wo.service IS NOT NULL
                             AND wo.status IN ('completed','closed')
                             AND vb.service = wo.service
                        THEN 1 ELSE 0
                    END AS service_updated
                FROM work_orders wo
                INNER JOIN vehicle_basics vb ON wo.vehicle_id = vb.id
                WHERE wo.deleted = 'false'";

            $params = [];

            // Optional filters
            if (! empty($status)) {
                $sql      .= " AND wo.status = ?";
                $params[]  = $status;
            }

            if (! empty($vehicleId)) {
                $sql      .= " AND wo.vehicle_id = ?";
                $params[]  = $vehicleId;
            }

            $sql .= " ORDER BY wo.created_at DESC";

            $stmt = $this->con->prepare($sql);
            $stmt->execute($params);

            $workOrders = $stmt->fetchAll(PDO::FETCH_ASSOC);

            return [
                "status"      => "Success",
                "count"       => count($workOrders),
                "work_orders" => $workOrders,
            ];
        } catch (Exception $e) {
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

    // Get work orders of a certain vehicle
    public function getByVehicle($limit = null)
    {
        $sql = "SELECT id, work_order_number, title, status, scheduled_date, completion_date, total_cost
            FROM work_orders
            WHERE vehicle_id = ? AND deleted = 'false'
            ORDER BY created_at DESC
        ";

        if ($limit) {
            $sql .= " LIMIT " . intval($limit);
        }
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // get aggregate of total of work orders for all vehicles
    public function getVehicleWorkOrderStats($limit = 10, $offset = 0)
    {
        $query = "
        SELECT
            v.id AS vehicle_id,
            v.make,
            v.model,
            v.number_plate,
            COALESCE(SUM(wo.total_cost), 0) AS total_cost
        FROM vehicle_basics v
        LEFT JOIN work_orders wo ON v.id = wo.vehicle_id AND wo.deleted = 'false'
        GROUP BY v.id, v.make, v.model, v.number_plate
        ORDER BY total_cost DESC
        LIMIT :limit OFFSET :offset
    ";

        $stmt = $this->con->prepare($query);
        $stmt->bindParam(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getVehicleWorkOrderCount()
    {
        $query = "SELECT COUNT(DISTINCT v.id) AS total FROM vehicle_basics v";
        $stmt  = $this->con->prepare($query);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    }

    public function read_work_order_with_items()
    {
        // Fetch the work order itself
        $sql = "SELECT
                wo.id,
                wo.work_order_number,
                wo.vehicle_id,
                vb.make,
                vb.model,
                vb.number_plate,
                wo.title,
                wo.description,
                wo.status,
                wo.mileage,
                wo.service,
                wo.scheduled_date,
                wo.completion_date,
                wo.labor_cost,
                wo.parts_cost,
                wo.total_cost,
                wo.assigned_to,
                wo.approved_by,
                wo.mpesa_code,
                wo.created_at
            FROM work_orders wo
            INNER JOIN vehicle_basics vb ON wo.vehicle_id = vb.id
            WHERE wo.id = ? AND wo.deleted = 'false'
            LIMIT 1";

        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->work_order_id]);
        $workOrder = $stmt->fetch(PDO::FETCH_ASSOC);

        if (! $workOrder) {
            return ["status" => "Error", "message" => "Work order not found"];
        }

        // Fetch items linked to this work order
        $itemSql = "SELECT id, item, cost, quantity
                FROM work_order_items
                WHERE work_order_id = ?";
        $itemStmt = $this->con->prepare($itemSql);
        $itemStmt->execute([$this->work_order_id]);
        $items = $itemStmt->fetchAll(PDO::FETCH_ASSOC);

        // Return combined result
        return [
            "status"     => "Success",
            "work_order" => $workOrder,
            "items"      => $items,
        ];
    }

    public function update_work_order($items)
    {
        try {
            $this->con->beginTransaction();

            $serviceInput = is_numeric($this->work_order_service) ? $this->work_order_service : 0;

            // Fetch current vehicle service mileage
            $stmtCurrent = $this->con->prepare("SELECT service FROM vehicle_basics WHERE id = ?");
            $stmtCurrent->execute([$this->id]);
            $row = $stmtCurrent->fetch(PDO::FETCH_ASSOC);

            if ($row) {
                $currentServiceMileage = intval($row['service']);

                // Validation: new service mileage must be >= current
                if ($this->work_order_service !== null && $this->work_order_service !== '') {
                    $newServiceMileage = intval($this->work_order_service);

                    if ($newServiceMileage < $currentServiceMileage) {
                        throw new Exception("Service mileage entered ({$newServiceMileage}) is less than current vehicle service mileage ({$currentServiceMileage})");
                    }
                }
            }

            // Update base work order fields
            $sql = "UPDATE work_orders
                SET title = ?,
                    description = ?,
                    status = ?,
                    scheduled_date = ?,
                    completion_date = ?,
                    labor_cost = ?,
                    parts_cost = ?,
                    service = ?,
                    mpesa_code = ?
                WHERE id = ?";
            $stmt = $this->con->prepare($sql);
            $stmt->execute([
                $this->work_order_title,
                $this->work_order_description,
                $this->work_order_status, // new property you’ll set before calling
                $this->work_order_scheduled_date,
                $this->work_order_completion_date, // optional, can be null
                $this->work_order_labor_cost,
                $this->work_order_parts_cost,
                $serviceInput,
                $this->work_order_mpesa_code,
                $this->work_order_id,
            ]);

            // Reset items (optional: you could also patch instead of replace)
            $deleteItems = $this->con->prepare("DELETE FROM work_order_items WHERE work_order_id = ?");
            $deleteItems->execute([$this->work_order_id]);

            // Re‑insert items if provided
            $subtotal = 0;
            if (! empty($items)) {
                $itemStmt = $this->con->prepare("INSERT INTO work_order_items (work_order_id, item, cost, quantity) VALUES (?, ?, ?, ?)");
                foreach ($items as $item) {
                    $itemStmt->execute([$this->work_order_id, $item['item'], $item['cost'], $item['quantity']]);
                    $subtotal += $item['cost'] * $item['quantity'];
                }
            }

            // Grand total = subtotal + labor + parts
            $grandTotal = $subtotal + $this->work_order_labor_cost + $this->work_order_parts_cost;

            // Update totals
            $updateTotals = $this->con->prepare("UPDATE work_orders SET total_cost = ? WHERE id = ?");
            $updateTotals->execute([$grandTotal, $this->work_order_id]);

            // 🔧 Flag for service update
            $serviceUpdated = false;

            // If status is resolved/closed and service mileage is set, update vehicle_basics
            if (in_array($this->work_order_status, ['resolved', 'closed']) && ! empty($this->work_order_service)) {
                $updateVehicleService = $this->con->prepare("UPDATE vehicle_basics SET service = ? WHERE id = ?");
                $updateVehicleService->execute([$this->work_order_service, $this->id]);
                $serviceUpdated = true;
            }

            $this->con->commit();

            return [
                "status"               => "Success",
                "message"              => "Work order updated successfully",
                "work_order_id"        => $this->work_order_id,
                "subtotal"             => $subtotal,
                "grand_total"          => $grandTotal,
                "service_updated"      => $serviceUpdated,           // ✅ new flag
                "next_service_mileage" => $this->work_order_service, // optional: echo back mileage
            ];
        } catch (Exception $e) {
            $this->con->rollBack();
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

    public function delete_work_order()
    {
        try {
            $sql  = "UPDATE work_orders SET deleted = 'true' WHERE id = ?";
            $stmt = $this->con->prepare($sql);
            $stmt->execute([$this->work_order_id]);

            if ($stmt->rowCount() > 0) {
                return [
                    "status"        => "Success",
                    "message"       => "Work order deleted successfully",
                    "work_order_id" => $this->work_order_id,
                ];
            } else {
                return [
                    "status"  => "Error",
                    "message" => "Work order not found or already deleted",
                ];
            }
        } catch (Exception $e) {
            return ["status" => "Error", "message" => $e->getMessage()];
        }
    }

}
