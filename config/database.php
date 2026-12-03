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
 * When the rest time is over they become Available again by themselves.
 * This small update runs on every page, so no scheduled job is needed.
 * (A failure here must never stop a page, so the error is ignored.)
 */
function release_rested_donors(PDO $pdo): void
{
    $pdo->exec('UPDATE donors SET is_available = 1, unavailable_until = NULL
                WHERE unavailable_until IS NOT NULL AND unavailable_until <= CURDATE()');
}
try {
    release_rested_donors($pdo);
} catch (Throwable $e) {
    // e.g. the database was not upgraded yet: ignore
}
