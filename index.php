<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();

// Current month KPIs (Matching Company Report Summary)
$monthStart = date('Y-m-01');
$monthEnd   = date('Y-m-t');

$tripStatsStmt = $pdo->prepare("
    SELECT COUNT(*) AS total_trips,
           COALESCE(SUM(total_amount), 0) AS total_revenue,
           COALESCE(SUM(balance_amount), 0) AS total_pending
    FROM kspv_trips
    WHERE trip_status != 'cancelled' AND invoice_date BETWEEN ? AND ?
");
$tripStatsStmt->execute([$monthStart, $monthEnd]);
$tripStats = $tripStatsStmt->fetch();

$expStmt = $pdo->prepare("SELECT COALESCE(SUM(amount), 0) AS total_expenses FROM kspv_expenses WHERE expense_date BETWEEN ? AND ?");
$expStmt->execute([$monthStart, $monthEnd]);
$totalExpenses = (float)$expStmt->fetchColumn();

$totalRevenue = (float)$tripStats['total_revenue'];
$operatingBalance = $totalRevenue - $totalExpenses;

$recentTrips = $pdo->query("
    SELECT t.*, tr.lorry_number, c.name AS customer_name, u.name AS driver_name
    FROM kspv_trips t
    JOIN kspv_trucks tr ON tr.id = t.truck_id
    JOIN kspv_customers c ON c.id = t.customer_id
    JOIN kspv_users u ON u.id = t.driver_id
    ORDER BY t.id DESC LIMIT 8
")->fetchAll();

$trucks = $pdo->query("SELECT lorry_number, status, blackbuck_device_id FROM kspv_trucks ORDER BY status, lorry_number")->fetchAll();

$dueReminders = $pdo->query("
    SELECT r.*, tr.lorry_number, DATEDIFF(r.due_date, CURDATE()) AS days_left
    FROM kspv_truck_reminders r
    JOIN kspv_trucks tr ON tr.id = r.truck_id
    WHERE r.status = 'active' AND DATEDIFF(r.due_date, CURDATE()) <= r.remind_days_before
    ORDER BY r.due_date ASC
")->fetchAll();

$pageTitle = 'Dashboard';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h3 class="fw-bold mb-0">Dashboard</h3>
        <small class="text-muted">Monthly Overview (<?= date('F Y') ?>)</small>
    </div>
    <div class="d-flex gap-2">
        <a href="live_gps.php" class="btn btn-outline-danger"><i class="bi bi-geo-alt-fill me-1"></i> Live GPS (Blackbuck)</a>
        <a href="trip_sheet.php" class="btn btn-primary"><i class="bi bi-journal-plus me-1"></i> New Trip Sheet</a>
    </div>
</div>

<!-- KPI Cards -->
<?php if (!empty($dueReminders)): ?>
<div class="alert alert-warning border-warning d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <div class="fw-bold mb-1"><i class="bi bi-exclamation-triangle-fill text-danger me-1"></i> Lorry Document / Service Reminders (<?= count($dueReminders) ?> Due)</div>
        <div class="small">
            <?php foreach ($dueReminders as $dr): $days = (int)$dr['days_left']; ?>
                <span class="badge bg-<?= $days < 0 ? 'danger' : 'dark' ?> me-1 mb-1">
                    <?= e($dr['lorry_number']) ?> — <?= e(strtoupper(str_replace('_', ' ', $dr['doc_type']))) ?>
                    (<?= $days < 0 ? 'Overdue ' . abs($days) . 'd' : ($days === 0 ? 'Due Today' : 'Due in ' . $days . 'd') ?>)
                </span>
            <?php endforeach; ?>
        </div>
    </div>
    <a href="reminders.php" class="btn btn-sm btn-dark">Manage / Renew</a>
</div>
<?php endif; ?>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card p-3 kpi-card">
            <div class="text-muted small fw-semibold">Total Trips (This Month)</div>
            <div class="fs-2 fw-bold mt-1"><?= (int)$tripStats['total_trips'] ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card p-3 kpi-card" style="border-left-color: #10b981;">
            <div class="text-muted small fw-semibold">Total Revenue</div>
            <div class="fs-2 fw-bold mt-1 text-success"><?= formatINR($totalRevenue) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card p-3 kpi-card" style="border-left-color: #ef4444;">
            <div class="text-muted small fw-semibold">Total Expenses</div>
            <div class="fs-2 fw-bold mt-1 text-danger"><?= formatINR($totalExpenses) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card p-3 kpi-card" style="border-left-color: #6366f1;">
            <div class="text-muted small fw-semibold">Operating Balance</div>
            <div class="fs-2 fw-bold mt-1 <?= $operatingBalance >= 0 ? 'text-primary' : 'text-danger' ?>">
                <?= formatINR($operatingBalance) ?>
            </div>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Recent Trips -->
    <div class="col-lg-8">
        <div class="card p-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Recent Trips</h5>
                <a href="trips.php" class="btn btn-sm btn-outline-primary">View All</a>
            </div>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Invoice #</th>
                            <th>Lorry</th>
                            <th>Route</th>
                            <th>Customer</th>
                            <th class="text-end">Total</th>
                            <th>Status</th>
                            <th>Bill</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentTrips as $rt): ?>
                            <tr>
                                <td class="fw-semibold"><?= e($rt['invoice_number']) ?></td>
                                <td><?= e($rt['lorry_number']) ?></td>
                                <td><?= e($rt['from_place']) ?> → <?= e($rt['to_place']) ?></td>
                                <td><?= e($rt['customer_name']) ?></td>
                                <td class="text-end fw-semibold"><?= formatINR((float)$rt['total_amount']) ?></td>
                                <td>
                                    <span class="badge bg-<?= $rt['trip_status'] === 'completed' ? 'success' : ($rt['trip_status'] === 'active' ? 'primary' : 'secondary') ?>">
                                        <?= e(ucfirst($rt['trip_status'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="bill.php?id=<?= (int)$rt['id'] ?>" class="btn btn-sm btn-outline-dark">
                                        <i class="bi bi-printer"></i>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Fleet Status -->
    <div class="col-lg-4">
        <div class="card p-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h5 class="fw-bold mb-0">Fleet Status</h5>
                <a href="trucks.php" class="btn btn-sm btn-outline-secondary">Manage</a>
            </div>
            <ul class="list-group list-group-flush">
                <?php foreach ($trucks as $tr): ?>
                    <?php
                    $badge = match($tr['status']) {
                        'available' => 'success',
                        'on_trip' => 'primary',
                        'maintenance' => 'warning',
                        default => 'secondary'
                    };
                    ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                        <div>
                            <div class="fw-semibold"><?= e($tr['lorry_number']) ?></div>
                            <small class="text-muted">Blackbuck: <?= $tr['blackbuck_device_id'] ? e($tr['blackbuck_device_id']) : 'N/A' ?></small>
                        </div>
                        <span class="badge bg-<?= $badge ?> text-uppercase"><?= e(str_replace('_', ' ', $tr['status'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
            <div class="alert alert-light border mt-3 mb-0 small d-flex justify-content-between align-items-center">
                <span><i class="bi bi-geo-alt-fill text-danger me-1"></i> Track live via <strong>Blackbuck</strong></span>
                <a href="live_gps.php" class="btn btn-sm btn-outline-danger">Open GPS</a>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

