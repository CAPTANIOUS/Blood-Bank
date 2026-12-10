<?php
/*
 * config/database.php
 * Connects PHP to the MySQL database using PDO.
 * Any page that needs the database does:  require_once '.../config/database.php';
 * After that, the variable $pdo is ready to use.
 */
require_once __DIR__ . '/config.php';

// XAMPP's default MySQL login: user "root" with an EMPTY password.
$dbHost = 'localhost';
$dbName = 'bloodbank';
$dbUser = 'root';
$dbPass = '';

/*
 * A web host often refuses CREATE VIEW. This small class makes the views optional:
 * when the database has the view, nothing changes; when it has not, the name of the view
 * in a query is replaced by the view's own SELECT. So the same PHP pages run on XAMPP
 * (with the views, as in the viva) and on a free host (without them).
 */
class BloodBankPDO extends PDO
{
    private const VIEWS = [
        'v_request_overview' => <<<'SQL'
SELECT  r.request_id, r.patient_name, bg.group_name AS blood_group,
        r.bags_required, r.urgency, r.status, r.required_date,
        r.hospital_name, d.district_name, r.area,
        u.full_name AS requester_account, r.created_at
FROM    blood_requests r
JOIN    blood_groups   bg ON bg.blood_group_id = r.blood_group_id
JOIN    districts      d  ON d.district_id     = r.district_id
JOIN    users          u  ON u.user_id         = r.requester_id
SQL,
        'v_donor_directory' => <<<'SQL'
SELECT  u.user_id, u.full_name, bg.group_name AS blood_group,
        di.district_name, d.area, d.is_available, d.last_donation_date
FROM    donors d
JOIN    users         u  ON u.user_id         = d.user_id
JOIN    blood_groups  bg ON bg.blood_group_id = d.blood_group_id
JOIN    districts     di ON di.district_id    = d.district_id
WHERE   u.is_active = 1
SQL,
        'v_blood_group_summary' => <<<'SQL'
SELECT  bg.group_name,
        (SELECT COUNT(*) FROM donors d JOIN users u ON u.user_id = d.user_id
          WHERE d.blood_group_id = bg.blood_group_id
            AND d.is_available = 1 AND u.is_active = 1)            AS donors_available,
        (SELECT COALESCE(SUM(r.bags_required), 0) FROM blood_requests r
          WHERE r.blood_group_id = bg.blood_group_id
            AND r.status IN ('Pending','Under Review','Approved','Donor Matched')) AS bags_needed
FROM    blood_groups bg
SQL,
        'v_centre_stock' => <<<'SQL'
SELECT  c.centre_id, c.centre_name, c.centre_type, c.address, c.area, c.phone,
        di.district_id, di.district_name,
        bg.blood_group_id, bg.group_name,
        s.units_available, s.updated_at
FROM    blood_centres c
JOIN    districts di    ON di.district_id    = c.district_id
JOIN    blood_stock s   ON s.centre_id       = c.centre_id
JOIN    blood_groups bg ON bg.blood_group_id = s.blood_group_id
WHERE   c.is_active = 1 AND s.units_available > 0
SQL,
    ];
    private ?bool $viewsExist = null;

    private function useViewQueries(string $sql): string
    {
        foreach (self::VIEWS as $name => $select) {
            if (strpos($sql, $name) === false) {
                continue;
            }
            if ($this->viewsExist === null) {
                $this->viewsExist = (bool)parent::query(
                    "SELECT 1 FROM information_schema.views WHERE table_schema = DATABASE() AND table_name = 'v_centre_stock'"
                )->fetchColumn();
            }
            if ($this->viewsExist) {
                return $sql;
            }
            $sql = preg_replace('/\b' . $name . '\b/', '(' . $select . ') AS ' . $name, $sql);
        }
        return $sql;
    }

    public function prepare(string $query, array $options = []): PDOStatement|false
    {
        return parent::prepare($this->useViewQueries($query), $options);
    }

    public function query(string $query, ?int $fetchMode = null, mixed ...$fetchModeArgs): PDOStatement|false
    {
        $query = $this->useViewQueries($query);
        return $fetchMode === null ? parent::query($query) : parent::query($query, $fetchMode, ...$fetchModeArgs);
    }
}

try {
    $pdo = new BloodBankPDO(
        "mysql:host=$dbHost;dbname=$dbName;charset=utf8mb4",
        $dbUser,
        $dbPass,
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION, // show real errors
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,       // rows come back as arrays
            PDO::ATTR_EMULATE_PREPARES   => false,                  // real prepared statements
        ]
    );
} catch (PDOException $e) {
    http_response_code(500);
    echo '<h1>Cannot connect to the database</h1>';
    echo '<p>Check that <strong>MySQL</strong> is started in XAMPP and that the database '
       . '<strong>bloodbank</strong> exists in phpMyAdmin.</p>';
    if (APP_DEBUG) {                       // the technical reason is shown only while testing
        echo '<pre>' . htmlspecialchars($e->getMessage()) . '</pre>';
    }
    exit;
}

/*
 * Donors who gave blood must rest (90 days for men, 120 days for women).
 *   1. apply_new_donations(): a donation that was just recorded sets the donor's last donation date and
 *      switches the donor to Unavailable. (On XAMPP the database trigger does this at once; free web hosts
 *      do not allow triggers, so this small query does the same job and does nothing if the trigger was first.)
 *   2. release_rested_donors(): when the rest time is over the donor becomes Available again by itself.
 * Both run on every page, so no scheduled job is needed.
 * (A failure here must never stop a page, so the error is ignored.)
 */
function apply_new_donations(PDO $pdo): void
{
    $pdo->exec(
        "UPDATE donors d
         JOIN (SELECT donor_id, MAX(donation_date) AS last_date FROM donations
               WHERE donor_confirmed = 0 GROUP BY donor_id) x ON x.donor_id = d.user_id
         SET d.unavailable_until = IF(DATE_ADD(x.last_date, INTERVAL IF(d.gender = 'Female', 120, 90) DAY) > CURDATE(),
                                      DATE_ADD(x.last_date, INTERVAL IF(d.gender = 'Female', 120, 90) DAY), NULL),
             d.is_available      = IF(DATE_ADD(x.last_date, INTERVAL IF(d.gender = 'Female', 120, 90) DAY) > CURDATE(),
                                      0, d.is_available),
             d.last_donation_date = x.last_date
         WHERE d.last_donation_date IS NULL OR d.last_donation_date < x.last_date"
    );
}

function release_rested_donors(PDO $pdo): void
{
    $pdo->exec('UPDATE donors SET is_available = 1, unavailable_until = NULL
                WHERE unavailable_until IS NOT NULL AND unavailable_until <= CURDATE()');
}
try {
    apply_new_donations($pdo);
    release_rested_donors($pdo);
} catch (Throwable $e) {
    // e.g. the database was not upgraded yet: ignore
}
