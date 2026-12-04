<?php
/*
 * blood_centres.php  -  Public list of blood banks and hospitals that keep blood in stock.
 *
 * Everybody (also visitors) can see:  where the place is, its phone number and which
 * blood groups it has (with the number of bags).
 * Phone numbers of hospitals and blood banks are public information, so they are shown to all.
 * The admin keeps the data up to date (admin/blood_centres.php).
 *
 * A requester can phone the centre directly, or press "Request blood online":
 * the normal request form opens with this blood bank already chosen.
 */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Blood Banks';

$bloodGroups = $pdo->query('SELECT blood_group_id, group_name FROM blood_groups ORDER BY blood_group_id')->fetchAll();
$districts   = $pdo->query('SELECT district_id, district_name FROM districts ORDER BY district_name')->fetchAll();

/* ---------- 1. Read the filters ---------- */
$groupId = (int)($_GET['group'] ?? 0);
if (!in_array($groupId, array_column($bloodGroups, 'blood_group_id'))) { $groupId = 0; }

$districtId = (int)($_GET['district'] ?? 0);
if (!in_array($districtId, array_column($districts, 'district_id'))) { $districtId = 0; }

$q = substr(clean($_GET['q'] ?? ''), 0, 100);
$groupName = '';
foreach ($bloodGroups as $bg) { if ((int)$bg['blood_group_id'] === $groupId) { $groupName = $bg['group_name']; } }

/* ---------- 2. Build the SQL (values always go through "?") ---------- */
$where = ['c.is_active = 1']; $params = [];
if ($groupId > 0) {      // only centres that really have this blood group in stock
    $where[]  = 'EXISTS (SELECT 1 FROM blood_stock x WHERE x.centre_id = c.centre_id AND x.blood_group_id = ? AND x.units_available > 0)';
    $params[] = $groupId;
}
if ($districtId > 0) { $where[] = 'c.district_id = ?'; $params[] = $districtId; }
if ($q !== '') {
    $like     = '%' . addcslashes($q, '%_\\') . '%';
    $where[]  = '(c.centre_name LIKE ? OR c.area LIKE ? OR c.address LIKE ?)';
    array_push($params, $like, $like, $like);
}
$whereSql = implode(' AND ', $where);
$from     = 'FROM blood_centres c JOIN districts di ON di.district_id = c.district_id';

$stmt = $pdo->prepare("SELECT COUNT(*) $from WHERE $whereSql");
$stmt->execute($params);
$total = (int)$stmt->fetchColumn();

$perPage    = 9;
$totalPages = max(1, (int)ceil($total / $perPage));
$page       = min(max(1, (int)($_GET['page'] ?? 1)), $totalPages);
$offset     = ($page - 1) * $perPage;

// When a blood group is chosen, the centre with the MOST bags of it comes first
$order = $groupId > 0
    ? '(SELECT s.units_available FROM blood_stock s WHERE s.centre_id = c.centre_id AND s.blood_group_id = ' . (int)$groupId . ') DESC, c.centre_name'
    : 'c.centre_name';

$stmt = $pdo->prepare(
    "SELECT c.centre_id, c.centre_name, c.centre_type, c.address, c.area, c.phone, di.district_name,
            (SELECT MAX(s.updated_at) FROM blood_stock s WHERE s.centre_id = c.centre_id) AS stock_updated
     $from WHERE $whereSql ORDER BY $order LIMIT $perPage OFFSET $offset"
);
$stmt->execute($params);
$centres = $stmt->fetchAll();

/* The blood groups in stock of the centres on this page (one query for all of them) */
$stock = [];
if ($centres) {
    $ids = array_column($centres, 'centre_id');
    $in  = implode(',', array_fill(0, count($ids), '?'));
    $stmt = $pdo->prepare("SELECT centre_id, blood_group_id, group_name, units_available FROM v_centre_stock WHERE centre_id IN ($in) ORDER BY blood_group_id");
    $stmt->execute($ids);
    foreach ($stmt->fetchAll() as $row) { $stock[(int)$row['centre_id']][] = $row; }
}

$user = current_user();
$isRequester = $user && $user['role'] === 'requester';

function centre_page_link(int $p, int $groupId, int $districtId, string $q): string
{
    return BASE_URL . '/blood_centres.php?' . http_build_query(['group' => $groupId ?: '', 'district' => $districtId ?: '', 'q' => $q, 'page' => $p]);
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="bl-page-head">
    <div class="container">
        <h1>Blood banks and hospitals</h1>
        <p>See which blood groups are in stock near you. Call the place, or send a request online.</p>
    </div>
</section>

<section class="bl-section pt-4">
    <div class="container">

        <form method="get" action="" class="bl-filter mb-4">
            <div class="row g-3 align-items-end">
                <div class="col-sm-6 col-lg-3">
                    <label for="group" class="form-label">Blood group needed</label>
                    <select class="form-select" id="group" name="group">
                        <option value="">Any</option>
                        <?php foreach ($bloodGroups as $bg): ?>
                            <option value="<?php echo (int)$bg['blood_group_id']; ?>"<?php echo selected($groupId, $bg['blood_group_id']); ?>><?php echo e($bg['group_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label for="district" class="form-label">District</label>
                    <select class="form-select" id="district" name="district">
                        <option value="">Any</option>
                        <?php foreach ($districts as $di): ?>
                            <option value="<?php echo (int)$di['district_id']; ?>"<?php echo selected($districtId, $di['district_id']); ?>><?php echo e($di['district_name']); ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-sm-6 col-lg-3">
                    <label for="q" class="form-label">Name or area</label>
                    <input type="text" class="form-control" id="q" name="q" maxlength="100" value="<?php echo e($q); ?>" placeholder="e.g. Mirpur">
                </div>
                <div class="col-sm-6 col-lg-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
                    <a href="<?php echo BASE_URL; ?>/blood_centres.php" class="btn btn-outline-blood">Clear</a>
                </div>
            </div>
        </form>

        <p class="text-secondary mb-3" aria-live="polite">
            <?php echo $total; ?> <?php echo $total === 1 ? 'place' : 'places'; ?> found<?php echo $groupName !== '' ? ' with ' . e($groupName) . ' in stock' : ''; ?>
        </p>

        <?php if (!$centres): ?>
            <div class="bl-panel text-center py-5">
                <h2 class="h5">No blood bank found</h2>
                <p class="text-secondary mb-3">Try another district or blood group. You can also look for a
                    <a href="<?php echo BASE_URL; ?>/find_donors.php<?php echo $groupName !== '' ? '?group=' . urlencode($groupName) : ''; ?>">donor</a>.</p>
                <a href="<?php echo BASE_URL; ?>/blood_centres.php" class="btn btn-outline-blood">Clear the search</a>
            </div>
        <?php else: ?>
            <div class="row g-3">
                <?php foreach ($centres as $c): $rows = $stock[(int)$c['centre_id']] ?? []; ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="bl-centre-card">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div class="bl-centre-name"><?php echo e($c['centre_name']); ?></div>
                                <span class="bl-centre-type<?php echo $c['centre_type'] === 'Hospital' ? ' is-hospital' : ''; ?>"><?php echo e($c['centre_type']); ?></span>
                            </div>
                            <div class="bl-donor-meta mt-1">
                                <?php echo e($c['address']); ?>, <?php echo e($c['area']); ?>, <?php echo e($c['district_name']); ?>
                            </div>
                            <div class="mt-1"><a href="tel:<?php echo e($c['phone']); ?>"><?php echo e($c['phone']); ?></a></div>

                            <div class="bl-stock" aria-label="Blood in stock">
                                <?php if (!$rows): ?>
                                    <span class="text-secondary small">No blood in stock right now.</span>
                                <?php endif; ?>
                                <?php foreach ($rows as $r): ?>
                                    <span class="bl-chip<?php echo (int)$r['blood_group_id'] === $groupId ? ' is-match' : ((int)$r['units_available'] <= 2 ? ' is-low' : ''); ?>"
                                          title="<?php echo (int)$r['units_available']; ?> bag(s) of <?php echo e($r['group_name']); ?>">
                                        <?php echo e($r['group_name']); ?> <small>&times;<?php echo (int)$r['units_available']; ?></small>
                                    </span>
                                <?php endforeach; ?>
                            </div>

                            <div class="mt-auto">
                                <?php if ($c['stock_updated']): ?>
                                    <div class="small text-secondary mb-2">Stock updated <?php echo e(date('d M Y, h:i A', strtotime($c['stock_updated']))); ?></div>
                                <?php endif; ?>
                                <div class="d-flex flex-wrap gap-2">
                                    <a class="btn btn-outline-blood btn-sm" href="tel:<?php echo e($c['phone']); ?>">Call</a>
                                    <?php if ($isRequester): ?>
                                        <a class="btn btn-primary btn-sm" href="<?php echo BASE_URL; ?>/requester/create_request.php?centre=<?php echo (int)$c['centre_id']; ?><?php echo $groupId ? '&amp;group=' . (int)$groupId : ''; ?>">Request blood online</a>
                                    <?php elseif (!$user): ?>
                                        <a class="btn btn-primary btn-sm" href="<?php echo BASE_URL; ?>/login.php">Login to request online</a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if ($totalPages > 1): ?>
                <nav class="mt-4" aria-label="Pages">
                    <ul class="pagination justify-content-center mb-0 flex-wrap">
                        <li class="page-item<?php echo $page <= 1 ? ' disabled' : ''; ?>"><a class="page-link" href="<?php echo e(centre_page_link($page - 1, $groupId, $districtId, $q)); ?>">Previous</a></li>
                        <?php for ($p = 1; $p <= $totalPages; $p++): ?>
                            <li class="page-item<?php echo $p === $page ? ' active' : ''; ?>"><a class="page-link" href="<?php echo e(centre_page_link($p, $groupId, $districtId, $q)); ?>"><?php echo $p; ?></a></li>
                        <?php endfor; ?>
                        <li class="page-item<?php echo $page >= $totalPages ? ' disabled' : ''; ?>"><a class="page-link" href="<?php echo e(centre_page_link($page + 1, $groupId, $districtId, $q)); ?>">Next</a></li>
                    </ul>
                </nav>
            <?php endif; ?>
        <?php endif; ?>

        <p class="text-secondary small mt-4 mb-0">
            The numbers are bags of blood. They are updated by the BloodBank admin and can change quickly, so please
            <strong>phone the place first</strong> to be sure. A doctor or the blood bank decides who can receive blood.
            The sample places in this project are made up.
        </p>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
