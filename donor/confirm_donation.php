<?php
/*
 * donor/confirm_donation.php  -  The donor answers the pop-up on the dashboard:
 * "Please confirm your last donation date."
 *
 * What happens here:
 *   1. the donor's "last donation date" is saved (the donor may fix the date)
 *   2. the donation is marked as confirmed, so the pop-up does not come back
 *   3. the donor rests: shown as Unavailable for 90 days (men) or 120 days (women);
 *      when that time is over BloodBank switches the donor back to Available by itself
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('donor');
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/donor/dashboard.php');
}
if (!verify_csrf($_POST['csrf_token'] ?? '')) {
    set_flash('danger', 'Your session expired. Please try again.');
    redirect('/donor/dashboard.php');
}

$donationId = (int)($_POST['donation_id'] ?? 0);
$date       = clean($_POST['last_donation_date'] ?? '');

// The donation must be MINE and still waiting for confirmation
$stmt = $pdo->prepare('SELECT donation_id, donation_date FROM donations WHERE donation_id = ? AND donor_id = ? AND donor_confirmed = 0');
$stmt->execute([$donationId, $me['id']]);
$donation = $stmt->fetch();

if (!$donation) {
    set_flash('warning', 'There is nothing to confirm.');
    redirect('/donor/dashboard.php');
}

$earliest = date('Y-m-d', strtotime($donation['donation_date'] . ' -30 days'));
if (!is_valid_date($date) || $date > date('Y-m-d') || $date < $earliest) {
    set_flash('danger', 'Choose the real date of your donation (not in the future, and close to the recorded date).');
    redirect('/donor/dashboard.php');
}

try {
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE donors SET last_donation_date = ? WHERE user_id = ?')->execute([$date, $me['id']]);
    $pdo->prepare('UPDATE donations SET donor_confirmed = 1 WHERE donor_id = ? AND donor_confirmed = 0')->execute([$me['id']]);
    $until = donor_sync_rest($pdo, $me['id']);          // Unavailable until the rest time is over
    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) { $pdo->rollBack(); }
    set_flash('danger', 'Something went wrong. Nothing was changed. Please try again.');
    redirect('/donor/dashboard.php');
}

$text = 'Thank you! Your last donation date is ' . date('d M Y', strtotime($date)) . '.';
if ($until !== null) {
    $text .= ' You are now shown as Unavailable so you can rest. BloodBank will switch you back to Available on '
           . date('d M Y', strtotime($until)) . '.';
}
set_flash('success', $text);
redirect('/donor/dashboard.php');
