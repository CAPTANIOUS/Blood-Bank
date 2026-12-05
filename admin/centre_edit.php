<?php
/*
 * admin/centre_edit.php  -  Admin: add a blood bank / hospital, or change one.
 * The same page also updates the blood in stock (how many bags of each group).
 * Nothing is ever deleted: a place can only be hidden from the public.
 *   /admin/centre_edit.php         = add a new place
 *   /admin/centre_edit.php?id=3    = change place number 3
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('admin');
$me = current_user();
$id = (int)($_GET['id'] ?? 0);

$bloodGroups = $pdo->query('SELECT blood_group_id, group_name FROM blood_groups ORDER BY blood_group_id')->fetchAll();
$districts   = $pdo->query('SELECT district_id, district_name FROM districts ORDER BY district_name')->fetchAll();

/* ---------- the place we edit (or an empty form) ---------- */
$current = null;
$units   = array_fill_keys(array_column($bloodGroups, 'blood_group_id'), 0);
if ($id > 0) {
    $stmt = $pdo->prepare('SELECT * FROM blood_centres WHERE centre_id = ?');
    $stmt->execute([$id]);
    $current = $stmt->fetch();
    if (!$current) {
        set_flash('danger', 'Blood bank not found.');
        redirect('/admin/blood_centres.php');
    }
    $stmt = $pdo->prepare('SELECT blood_group_id, units_available FROM blood_stock WHERE centre_id = ?');
    $stmt->execute([$id]);
    foreach ($stmt->fetchAll() as $row) { $units[(int)$row['blood_group_id']] = (int)$row['units_available']; }
}

$errors = [];
$f = $current ?? ['centre_name' => '', 'centre_type' => 'Blood Bank', 'address' => '', 'district_id' => '', 'area' => '', 'phone' => '', 'is_active' => 1];

/* ---------- the form was sent ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $errors[] = 'Your session expired. Please try again.';
    } else {
        $f = [
            'centre_name' => clean($_POST['centre_name'] ?? ''),
            'centre_type' => clean($_POST['centre_type'] ?? ''),
            'address'     => clean($_POST['address'] ?? ''),
            'district_id' => (int)($_POST['district_id'] ?? 0),
            'area'        => clean($_POST['area'] ?? ''),
            'phone'       => normalize_phone(clean($_POST['phone'] ?? '')),
            'is_active'   => isset($_POST['is_active']) ? 1 : 0,
        ];
        $newUnits = [];
        foreach ($bloodGroups as $bg) {
            $raw = trim((string)($_POST['units'][$bg['blood_group_id']] ?? '0'));
            if ($raw === '') { $raw = '0'; }
            if (!ctype_digit($raw) || (int)$raw > 999) {
                $errors[] = 'Bags of ' . $bg['group_name'] . ' must be a whole number from 0 to 999.';
                $newUnits[(int)$bg['blood_group_id']] = 0;
            } else {
                $newUnits[(int)$bg['blood_group_id']] = (int)$raw;
            }
        }

        if (mb_strlen($f['centre_name']) < 2 || mb_strlen($f['centre_name']) > 150) { $errors[] = 'Enter the name (2 to 150 characters).'; }
        if (!in_array($f['centre_type'], ['Blood Bank', 'Hospital'], true))         { $errors[] = 'Choose Blood Bank or Hospital.'; }
        if (mb_strlen($f['address']) < 5 || mb_strlen($f['address']) > 255)         { $errors[] = 'Enter the address (5 to 255 characters).'; }
        if (!in_array($f['district_id'], array_column($districts, 'district_id')))  { $errors[] = 'Choose the district.'; }
        if (mb_strlen($f['area']) < 2 || mb_strlen($f['area']) > 100)               { $errors[] = 'Enter the area (2 to 100 characters).'; }
        if (!preg_match('/^\+?[0-9]{7,15}$/', $f['phone']))                         { $errors[] = 'Enter a valid phone number (digits only, 7 to 15 numbers).'; }

        $units = $newUnits;      // show what the admin typed again if something is wrong

        if (!$errors) {
            try {
                $pdo->beginTransaction();
                if ($current) {
                    $pdo->prepare(
                        'UPDATE blood_centres SET centre_name = ?, centre_type = ?, address = ?, district_id = ?, area = ?, phone = ?, is_active = ?
                         WHERE centre_id = ?'
                    )->execute([$f['centre_name'], $f['centre_type'], $f['address'], $f['district_id'], $f['area'], $f['phone'], $f['is_active'], $id]);
                } else {
                    $pdo->prepare(
                        'INSERT INTO blood_centres (centre_name, centre_type, address, district_id, area, phone, is_active, created_by)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                    )->execute([$f['centre_name'], $f['centre_type'], $f['address'], $f['district_id'], $f['area'], $f['phone'], $f['is_active'], $me['id']]);
                    $id = (int)$pdo->lastInsertId();
                }
                $up = $pdo->prepare(
                    'INSERT INTO blood_stock (centre_id, blood_group_id, units_available) VALUES (?, ?, ?)
                     ON DUPLICATE KEY UPDATE units_available = VALUES(units_available)'
                );
                foreach ($newUnits as $groupId => $count) { $up->execute([$id, $groupId, $count]); }

                log_admin_action($pdo, $me['id'], $current ? 'Updated blood bank' : 'Added blood bank', 'blood_centres', $id,
                                 $f['centre_name'] . ', total ' . array_sum($newUnits) . ' bag(s)');
                $pdo->commit();
                set_flash('success', $current ? 'Saved. The public Blood Banks page shows the new numbers now.' : 'The blood bank was added.');
                redirect('/admin/blood_centres.php');

            } catch (PDOException $ex) {
                if ($pdo->inTransaction()) { $pdo->rollBack(); }
                $errors[] = (($ex->errorInfo[1] ?? 0) === 1062)
                    ? 'A place with this name already exists in this district.'
                    : 'Something went wrong while saving. Please try again.';
            }
        }
    }
}

$dashRole   = 'admin';
$activeFile = 'blood_centres.php';
$pageTitle  = $current ? 'Edit blood bank' : 'Add a blood bank';
require_once __DIR__ . '/../includes/dash_header.php';
?>

<p class="mb-2"><a href="<?php echo BASE_URL; ?>/admin/blood_centres.php">&larr; All blood banks</a></p>
<h1 class="bl-dash-title"><?php echo $current ? 'Edit blood bank' : 'Add a blood bank'; ?></h1>
<p class="text-secondary mb-4">Everyone can see the place, the phone number and the blood in stock on the public Blood Banks page.</p>

<?php if ($errors): ?>
    <div class="alert alert-danger" role="alert">
        <strong>Please fix this:</strong>
        <ul class="mb-0 mt-1"><?php foreach ($errors as $er): ?><li><?php echo e($er); ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="post" action="" class="needs-validation" novalidate>
    <?php echo csrf_field(); ?>

    <div class="bl-panel mb-4">
        <h2 class="bl-panel-title">Details</h2>
        <div class="row g-3">
            <div class="col-md-8">
                <label for="centre_name" class="form-label">Name</label>
                <input type="text" class="form-control" id="centre_name" name="centre_name" maxlength="150" value="<?php echo e($f['centre_name']); ?>" required>
                <div class="invalid-feedback">Enter the name.</div>
            </div>
            <div class="col-md-4">
                <label for="centre_type" class="form-label">Type</label>
                <select class="form-select" id="centre_type" name="centre_type" required>
                    <?php foreach (['Blood Bank', 'Hospital'] as $t): ?><option<?php echo selected($f['centre_type'], $t); ?>><?php echo $t; ?></option><?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-6">
                <label for="address" class="form-label">Address</label>
                <input type="text" class="form-control" id="address" name="address" maxlength="255" value="<?php echo e($f['address']); ?>" required>
                <div class="invalid-feedback">Enter the address.</div>
            </div>
            <div class="col-md-3">
                <label for="district_id" class="form-label">District</label>
                <select class="form-select" id="district_id" name="district_id" required>
                    <option value="">Choose...</option>
                    <?php foreach ($districts as $di): ?><option value="<?php echo (int)$di['district_id']; ?>"<?php echo selected($f['district_id'], $di['district_id']); ?>><?php echo e($di['district_name']); ?></option><?php endforeach; ?>
                </select>
                <div class="invalid-feedback">Choose the district.</div>
            </div>
            <div class="col-md-3">
                <label for="area" class="form-label">Area</label>
                <input type="text" class="form-control" id="area" name="area" maxlength="100" value="<?php echo e($f['area']); ?>" required>
                <div class="invalid-feedback">Enter the area.</div>
            </div>
            <div class="col-md-6">
                <label for="phone" class="form-label">Phone number</label>
                <input type="tel" class="form-control" id="phone" name="phone" maxlength="20" pattern="[0-9+\- ]{7,20}" value="<?php echo e($f['phone']); ?>" required>
                <div class="invalid-feedback">Enter a valid phone number.</div>
            </div>
            <div class="col-md-6 d-flex align-items-end">
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" role="switch" id="is_active" name="is_active" value="1"<?php echo !empty($f['is_active']) ? ' checked' : ''; ?>>
                    <label class="form-check-label" for="is_active">Show on the public Blood Banks page</label>
                </div>
            </div>
        </div>
    </div>

    <div class="bl-panel mb-4">
        <h2 class="bl-panel-title">Blood in stock (bags)</h2>
        <p class="small text-secondary">Type how many bags the place has right now. Use 0 when a blood group is finished. Visitors see only the groups with 1 bag or more.</p>
        <div class="row g-3 bl-stock-grid">
            <?php foreach ($bloodGroups as $bg): ?>
                <div class="col-6 col-md-3">
                    <label for="u<?php echo (int)$bg['blood_group_id']; ?>" class="form-label fw-bold"><?php echo e($bg['group_name']); ?></label>
                    <input type="number" class="form-control" id="u<?php echo (int)$bg['blood_group_id']; ?>"
                           name="units[<?php echo (int)$bg['blood_group_id']; ?>]" min="0" max="999" step="1"
                           value="<?php echo (int)($units[(int)$bg['blood_group_id']] ?? 0); ?>">
                </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-lg"><?php echo $current ? 'Save changes' : 'Add blood bank'; ?></button>
        <a class="btn btn-outline-blood btn-lg" href="<?php echo BASE_URL; ?>/admin/blood_centres.php">Cancel</a>
    </div>
</form>

<?php require_once __DIR__ . '/../includes/dash_footer.php'; ?>
