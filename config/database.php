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

try {
    $pdo = new PDO(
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
