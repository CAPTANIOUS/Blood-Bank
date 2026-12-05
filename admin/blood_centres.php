<?php
/*
 * admin/blood_centres.php  -  Admin: all blood banks and hospitals with their stock.
 * The admin can open one to change the details or the number of bags,
 * or hide / show it on the public Blood Banks page.
 * Nothing is deleted: the request history keeps pointing to the place.
 */
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

require_role('admin');
$me = current_user();

/* ---------- hide / show ---------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Your session expired. Please try again.');
    } else {
        $cid  = (int)($_POST['id'] ?? 0);
        $make = ($_POST['make'] ?? '') === 'show' ? 1 : 0;
        $stmt = $pdo->prepare('SELECT centre_name, is_active FROM blood_centres WHERE centre_id = ?');
        $stmt->execute([$cid]);
        $c = $stmt->fetch();
        if (!$c) {
            set_flash('danger', 'Blood bank not found.');
        } else {
            $pdo->prepare('UPDATE blood_centres SET is_active = ? WHERE centre_id = ?')->execute([$make, $cid]);
            log_admin_action($pdo, $me['id'], $make ? 'Showed blood bank' : 'Hid blood bank', 'blood_centres', $cid, $c['centre_name']);
            set_flash('success', $c['centre_name'] . ($make ? ' is visible to everyone again.' : ' is now hidden from the public page.'));
        }
    }
    redirect('/admin/blood_centres.php');
}

/* ---------- filters ---------- */
$districts  = $pdo->query('SELECT district_id, district_name FROM districts ORDER BY district_name')->fetchAll();
$q          = substr(clean($_GET['q'] ?? ''), 0, 100);
$districtId = (int)($_GET['district'] ?? 0);
if (!in_array($districtId, array_column($districts, 'district_id'))) { $districtId = 0; }
$show = in_array($_GET['show'] ?? '', ['visible', 'hidden'], true) ? $_GET['show'] : '';

$where = ['1 = 1']; $params = [];
if ($q !== '')          { $like = '%' . addcslashes($q, '%_\\') . '%'; $where[] = '(c.centre_name LIKE ? OR c.area LIKE ?)'; array_push($params, $like, $like); }
if ($districtId > 0)    { $where[] = 'c.district_id = ?'; $params[] = $districtId; }
if ($show === 'visible') { $where[] = 'c.is_active = 1'; }
if ($show === 'hidden')  { $where[] = 'c.is_active = 0'; }
$whereSql = implode(' AND ', $where);

$sum = $pdo->query(
    'SELECT COUNT(*) AS places, COALESCE(SUM(is_active), 0) AS visible,
            (SELECT COALESCE(SUM(s.units_available), 0) FROM blood_stock s JOIN blood_centres x ON x.centre_id = s.centre_id WHERE x.is_active = 1) AS bags
     FROM blood_centres'
)->fetch();

$stmt = $pdo->prepare("SELECT COUNT(*) FROM blood_centres c WHERE $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

$perPage    = 15;
$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
$offset     = ($page - 1) * $perPage;

$stmt = $pdo->prepare(
    "SELECT c.centre_id, c.centre_name, c.centre_type, c.area, c.phone, c.is_active, di.district_name,
            COALESCE(SUM(s.units_available), 0) AS bags,
            COALESCE(SUM(s.units_available > 0), 0) AS groups_in_stock,
            MAX(s.updated_at) AS stock_updated
     FROM blood_centres c
     JOIN districts di ON di.district_id = c.district_id
     LEFT JOIN blood_stock s ON s.centre_id = c.centre_id
     WHERE $whereSql
     GROUP BY c.centre_id, c.centre_name, c.centre_type, c.area, c.phone, c.is_active, di.district_name
     ORDER BY c.centre_name LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$filters = array_filter(['q' => $q, 'district' => $districtId ?: '', 'show' => $show], fn($v) => $v !== '');

$dashRole  = 'admin';
$pageTitle = 'Blood banks';
require_once __DIR__ . '/../includes/dash_header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="bl-dash-title mb-1">Blood banks and hospitals</h1>
        <p class="text-secondary mb-0">The places where requesters can look for blood. Keep the number of bags up to date.</p>
    </div>
    <a class="btn btn-primary" href="<?php echo BASE_URL; ?>/admin/centre_edit.php">Add a blood bank</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-6 col-lg-3"><div class="bl-stat bl-stat-red"><div class="num"><?php echo (int)$sum['places']; ?></div><div class="lbl">Places</div></div></div>
    <div class="col-6 col-lg-3"><div class="bl-stat"><div class="num"><?php echo (int)$sum['visible']; ?></div><div class="lbl">Visible to the public</div></div></div>
    <div class="col-6 col-lg-3"><div class="bl-stat"><div class="num"><?php echo (int)$sum['bags']; ?></div><div class="lbl">Bags in stock (visible places)</div></div></div>
</div>

<form method="get" action="" class="bl-filter mb-4">
    <div class="row g-3 align-items-end">
        <div class="col-md-4"><label for="fq" class="form-label">Name or area</label><input type="text" class="form-control" id="fq" name="q" maxlength="100" value="<?php echo e($q); ?>"></div>
        <div class="col-6 col-md-3">
            <label for="fd" class="form-label">District</label>
            <select class="form-select" id="fd" name="district">
                <option value="">Any</option>
                <?php foreach ($districts as $di): ?><option value="<?php echo (int)$di['district_id']; ?>"<?php echo selected($districtId, $di['district_id']); ?>><?php echo e($di['district_name']); ?></option><?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label for="fs" class="form-label">Show</label>
            <select class="form-select" id="fs" name="show">
                <option value="">All</option>
                <option value="visible"<?php echo selected($show, 'visible'); ?>>Visible</option>
                <option value="hidden"<?php echo selected($show, 'hidden'); ?>>Hidden</option>
            </select>
        </div>
        <div class="col-md-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary flex-grow-1">Filter</button>
            <a href="<?php echo BASE_URL; ?>/admin/blood_centres.php" class="btn btn-outline-blood">Clear</a>
        </div>
    </div>
</form>

<div class="bl-panel">
    <?php if (!$rows): ?>
        <p class="mb-0 text-secondary">No blood bank matches these filters.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead><tr><th>Name</th><th>Type</th><th>Place</th><th>Phone</th><th>Bags</th><th>Groups</th><th>Public</th><th></th></tr></thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><a href="<?php echo BASE_URL; ?>/admin/centre_edit.php?id=<?php echo (int)$r['centre_id']; ?>"><strong><?php echo e($r['centre_name']); ?></strong></a>
                            <?php if ($r['stock_updated']): ?><div class="small text-secondary">Stock updated <?php echo e(date('d M Y, h:i A', strtotime($r['stock_updated']))); ?></div><?php endif; ?></td>
                        <td><?php echo e($r['centre_type']); ?></td>
                        <td class="small"><?php echo e($r['area']); ?>, <?php echo e($r['district_name']); ?></td>
                        <td class="small text-nowrap"><?php echo e($r['phone']); ?></td>
                        <td><strong><?php echo (int)$r['bags']; ?></strong></td>
                        <td><?php echo (int)$r['groups_in_stock']; ?> / 8</td>
                        <td><?php echo $r['is_active'] ? '<span class="bl-status bl-status-approved">Visible</span>' : '<span class="bl-status bl-status-cancelled">Hidden</span>'; ?></td>
                        <td class="text-nowrap">
                            <a class="btn btn-outline-blood btn-sm" href="<?php echo BASE_URL; ?>/admin/centre_edit.php?id=<?php echo (int)$r['centre_id']; ?>">Edit stock</a>
                            <form method="post" action="" class="d-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="id" value="<?php echo (int)$r['centre_id']; ?>">
                                <input type="hidden" name="make" value="<?php echo $r['is_active'] ? 'hide' : 'show'; ?>">
                                <button type="submit" class="btn btn-outline-secondary btn-sm"><?php echo $r['is_active'] ? 'Hide' : 'Show'; ?></button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($totalPages > 1): ?>
            <nav class="mt-4" aria-label="Pages">
                <ul class="pagination justify-content-center mb-0 flex-wrap">
                    <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                        <li class="page-item<?php echo $p === $page ? ' active' : ''; ?>"><a class="page-link" href="<?php echo e(BASE_URL . '/admin/blood_centres.php?' . http_build_query($filters + ['page' => $p])); ?>"><?php echo $p; ?></a></li>
                    <?php endfor; ?>
                </ul>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/dash_footer.php'; ?>
