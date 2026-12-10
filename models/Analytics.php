<?php
class Analytics
{
    // DB STUFF
    private $con;
    // private $table = "posts";

    // Analytics variables and stuff
    public $total;
    public $month;
    public $year;
    public $category;
    public $make;
    public $model;
    public $number_plate;

    // Constructor with DB
    public function __construct($db)
    {
        // when we instantiate a new post we'll pass in the db as a parameter
        $this->con = $db;
    }

    // LANDING PAGE STATS

    public function income_last_three_months()
    {
        $sql  = "SELECT monthname(created_at) AS Month, sum(total) AS Total from bookings WHERE datediff(now(), start_date) <= 90 group by Month";
        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt;
    }

    // earned revenue this month
    public function revenue_this_month()
    {
        $sql = "
        SELECT IFNULL(SUM(total),0) AS total
        FROM bookings
        WHERE status != 'cancelled'
        AND YEAR(start_date) = YEAR(CURDATE())
        AND MONTH(start_date) = MONTH(CURDATE())
    ";

        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // get the number of bookings in the current month
    public function bookings_this_month()
    {
        $sql = "
        SELECT COUNT(*) AS total
        FROM bookings
        WHERE status != 'cancelled'
        AND YEAR(start_date) = YEAR(CURDATE())
        AND MONTH(start_date) = MONTH(CURDATE())
    ";

        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Outstanding invoices
    public function outstanding_invoices()
    {
        $sql = "
            SELECT IFNULL(SUM(balance.balance),0) AS total
            FROM (
                SELECT
                    i.id,
                    (
                        (
                            b.duration *
                            COALESCE(NULLIF(b.custom_rate,0), vp.daily_rate)
                        )
                        -
                        IFNULL(SUM(ip.amount),0)
                    ) AS balance
                FROM invoices i
                JOIN bookings b
                    ON b.id = i.booking_id
                JOIN vehicle_pricing vp
                    ON vp.vehicle_id = b.vehicle_id
                LEFT JOIN invoice_payments ip
                    ON ip.invoice_id = i.id
                WHERE i.status IN ('unpaid','partially_paid')
                GROUP BY
                    i.id,
                    b.duration,
                    b.custom_rate,
                    vp.daily_rate
            ) balance
        ";

        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    // Top Agents
    public function top_agents()
    {
        $sql = "
            SELECT
                a.id,
                a.name,
                COUNT(b.id) AS booking_count,
                SUM(b.total) AS revenue
            FROM bookings b
            JOIN accounts a
                ON a.id = b.account_id
            WHERE b.status IN ('active', 'complete')
            GROUP BY a.id
            ORDER BY revenue DESC
            LIMIT 5
        ";

        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt;
    }

    public function most_popular_categories()
    {
        $status = "cancelled";
        $sql    = "SELECT count(vb.category_id) AS total, cat.name AS category FROM vehicle_basics vb INNER JOIN bookings b ON vb.id = b.vehicle_id INNER JOIN vehicle_categories cat ON vb.category_id = cat.id WHERE b.status != ? GROUP BY vb.category_id ORDER BY count(vb.category_id) DESC";

        $stmt = $this->con->prepare($sql);
        $stmt->execute([$status]);

        return $stmt;
    }

    public function revenue_by_year()
    {
        $sql = "
        SELECT
            MONTH(start_date) AS month_number,
            MONTHNAME(start_date) AS month_name,
            SUM(total) AS total
        FROM bookings
        WHERE status IN ('active', 'complete')
        AND YEAR(start_date) = ?
        GROUP BY
            MONTH(start_date),
            MONTHNAME(start_date)
        ORDER BY month_number
    ";

        $stmt = $this->con->prepare($sql);
        $stmt->execute([$this->year]);

        return $stmt;
    }
    // VEHICLE ALL TIME STATS

    public function active_vehicles_count()
    {
        $sql = "
        SELECT COUNT(*) AS total
        FROM bookings
        WHERE status = 'active'
    ";

        $stmt = $this->con->prepare($sql);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    //most profitable all time vehicle
    public function profitable_vehicle()
    {
        $status = "cancelled";

        $sql  = "SELECT v.model, v.make, v.number_plate, sum(b.total) AS Income FROM vehicle_basics v INNER JOIN bookings b ON v.id = b.vehicle_id WHERE b.status != ? GROUP BY v.id ORDER BY Income DESC LIMIT 1";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$status]);
        $row = $stmt->fetch();

        $this->make         = $row['make'];
        $this->model        = $row['model'];
        $this->number_plate = $row['number_plate'];
        $this->total        = $row['Income'];
    }

    //most popular all time vehicle
    public function popular_vehicle()
    {
        $status = "cancelled";

        $sql  = "SELECT v.model, v.make, v.number_plate, count(v.id) AS total FROM vehicle_basics v INNER JOIN bookings b ON v.id = b.vehicle_id WHERE b.status != ? GROUP BY v.id ORDER BY total DESC LIMIT 1";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$status]);
        $row = $stmt->fetch();

        $this->make         = $row['make'];
        $this->model        = $row['model'];
        $this->number_plate = $row['number_plate'];
        $this->total        = $row['total'];
    }

    public function vehicle_totals()
    {
        $status = "cancelled";
        $sql    = "SELECT v.id, v.make, v.model, v.number_plate, sum(b.total) AS total, (SELECT daily_rate FROM vehicle_pricing vp WHERE vp.vehicle_id = v.id) AS daily_rate, sum(b.total) / 180 AS ADR FROM bookings b INNER JOIN vehicle_basics v ON b.vehicle_id = v.id WHERE b.status != ? group by v.id";
        $stmt   = $this->con->prepare($sql);
        $stmt->execute([$status]);

        return $stmt;
    }

    // VEHICLE MONTH STATS
    public function month_vehicle_totals()
    {
        $date   = $this->year . '-' . $this->month . '-' . '01';
        $status = "cancelled";
        $sql    = "SELECT
                        vb.make,
                        vb.model,
                        vb.number_plate,
                        COALESCE(SUM(b.total), 0) AS aggregated_total
                   FROM
                        vehicle_basics vb
                   LEFT JOIN
                        bookings b ON vb.id = b.vehicle_id
                                   AND b.start_date >= ?
                                   AND b.start_date < ? + INTERVAL 1 MONTH
                                   AND b.status != ?
                   GROUP BY
                        vb.make, vb.model, vb.number_plate;";
        $stmt = $this->con->prepare($sql);
        $stmt->execute([$date, $date, $status]);

        return $stmt;
    }
}
