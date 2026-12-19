<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();

$fromDate = $_GET['from_date'] ?? date('Y-m-01');
$toDate   = $_GET['to_date'] ?? date('Y-m-t');
$truckId  = (int)($_GET['truck_id'] ?? 0);

$allTrucks = $pdo->query("SELECT id, lorry_number FROM kspv_trucks ORDER BY lorry_number")->fetchAll();
$selectedLorryName = 'All Lorries';
foreach ($allTrucks as $at) {
    if ((int)$at['id'] === $truckId) {
        $selectedLorryName = $at['lorry_number'];
        break;
    }
}

$truckCondTrips = $truckId > 0 ? ' AND truck_id = ?' : '';
$truckCondT     = $truckId > 0 ? ' AND t.truck_id = ?' : '';
$truckCondExp   = $truckId > 0 ? ' AND truck_id = ?' : '';

// 1. Summary KPIs
$sumParams = [$fromDate, $toDate];
if ($truckId > 0) $sumParams[] = $truckId;
$sumStmt = $pdo->prepare("SELECT COUNT(*) AS trips, COALESCE(SUM(total_amount),0) AS revenue FROM kspv_trips WHERE trip_status != 'cancelled' AND invoice_date BETWEEN ? AND ?{$truckCondTrips}");
$sumStmt->execute($sumParams);
$summary = $sumStmt->fetch();

$expParams = [$fromDate, $toDate];
if ($truckId > 0) $expParams[] = $truckId;
$expSumStmt = $pdo->prepare("SELECT COALESCE(SUM(amount),0) FROM kspv_expenses WHERE expense_date BETWEEN ? AND ?{$truckCondExp}");
$expSumStmt->execute($expParams);
$totalExpenses = (float)$expSumStmt->fetchColumn();
$operatingBalance = (float)$summary['revenue'] - $totalExpenses;

// 2. Lorry-wise Income & Expenses (Split Running vs Document/Maintenance)
$lorryWhere = $truckId > 0 ? 'WHERE tr.id = ?' : '';
$lorryParams = [$fromDate, $toDate, $fromDate, $toDate, $fromDate, $toDate];
if ($truckId > 0) $lorryParams[] = $truckId;
$lorryStmt = $pdo->prepare("
    SELECT tr.lorry_number,
           COALESCE((SELECT SUM(t.total_amount) FROM kspv_trips t WHERE t.truck_id = tr.id AND t.trip_status != 'cancelled' AND t.invoice_date BETWEEN ? AND ?), 0) AS income,
           COALESCE((SELECT SUM(e.amount) FROM kspv_expenses e WHERE e.truck_id = tr.id AND e.category NOT IN ('insurance', 'pollution', 'fc_permit', 'road_tax', 'maintenance', 'emi') AND e.expense_date BETWEEN ? AND ?), 0) AS running_exp,
           COALESCE((SELECT SUM(e.amount) FROM kspv_expenses e WHERE e.truck_id = tr.id AND e.category IN ('insurance', 'pollution', 'fc_permit', 'road_tax', 'maintenance', 'emi') AND e.expense_date BETWEEN ? AND ?), 0) AS doc_exp
    FROM kspv_trucks tr
    {$lorryWhere}
    ORDER BY tr.lorry_number
");
$lorryStmt->execute($lorryParams);
$lorryReport = $lorryStmt->fetchAll();

// 3. Trip-wise Profit
$tpParams = [$fromDate, $toDate];
if ($truckId > 0) $tpParams[] = $truckId;
$tripProfitStmt = $pdo->prepare("
    SELECT t.invoice_number, t.invoice_date, t.from_place, t.to_place, t.total_amount, tr.lorry_number,
           COALESCE((SELECT SUM(e.amount) FROM kspv_expenses e WHERE e.trip_id = t.id), 0) AS trip_expense
    FROM kspv_trips t
    JOIN kspv_trucks tr ON tr.id = t.truck_id
    WHERE t.trip_status != 'cancelled' AND t.invoice_date BETWEEN ? AND ?{$truckCondT}
    ORDER BY t.id DESC
");
$tripProfitStmt->execute($tpParams);
$tripProfits = $tripProfitStmt->fetchAll();

// 4. Customer-wise Pending Amount
$cpStmt = $pdo->prepare("
    SELECT c.name, c.phone, COALESCE(SUM(t.balance_amount), 0) AS pending
    FROM kspv_customers c
    JOIN kspv_trips t ON t.customer_id = c.id
    WHERE t.trip_status != 'cancelled'{$truckCondT}
    GROUP BY c.id
    HAVING pending > 0
    ORDER BY pending DESC
");
$cpStmt->execute($truckId > 0 ? [$truckId] : []);
$custPending = $cpStmt->fetchAll();

// 5. Driver-wise Trips
$drParams = [$fromDate, $toDate];
if ($truckId > 0) $drParams[] = $truckId;
$driverStmt = $pdo->prepare("
    SELECT u.name, COUNT(t.id) AS trip_count
    FROM kspv_users u
    LEFT JOIN kspv_trips t ON t.driver_id = u.id AND t.trip_status != 'cancelled' AND t.invoice_date BETWEEN ? AND ?{$truckCondT}
    WHERE u.role = 'driver'
    GROUP BY u.id
    ORDER BY trip_count DESC
");
$driverStmt->execute($drParams);
$driverTrips = $driverStmt->fetchAll();

// 6. Expense Breakdown (Diesel, Toll, Maintenance)
$catParams = [$fromDate, $toDate];
if ($truckId > 0) $catParams[] = $truckId;
$catStmt = $pdo->prepare("
    SELECT category, COALESCE(SUM(amount), 0) AS total
    FROM kspv_expenses
    WHERE expense_date BETWEEN ? AND ?{$truckCondExp}
    GROUP BY category
");
$catStmt->execute($catParams);
$expenseCats = $catStmt->fetchAll();

$pageTitle = 'Company Reports';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0"><i class="bi bi-bar-chart-line text-primary me-2"></i>Company Reports</h3>
        <small class="text-muted">Lorry: <strong><?= e($selectedLorryName) ?></strong> | <?= e($fromDate) ?> to <?= e($toDate) ?></small>
    </div>
    <form method="GET" class="d-flex flex-wrap gap-2 align-items-center no-print">
        <select name="truck_id" class="form-select form-select-sm" style="width:auto;">
            <option value="0">All Lorries</option>
            <?php foreach ($allTrucks as $at): ?>
                <option value="<?= (int)$at['id'] ?>" <?= (int)$at['id'] === $truckId ? 'selected' : '' ?>><?= e($at['lorry_number']) ?></option>
            <?php endforeach; ?>
        </select>
        <input type="date" name="from_date" class="form-control form-control-sm" style="width:auto;" value="<?= e($fromDate) ?>">
        <span class="small">to</span>
        <input type="date" name="to_date" class="form-control form-control-sm" style="width:auto;" value="<?= e($toDate) ?>">
        <button class="btn btn-primary btn-sm">Filter</button>
        <button type="button" onclick="window.print()" class="btn btn-outline-dark btn-sm"><i class="bi bi-printer"></i> Print / PDF</button>
    </form>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4 print-grid-4">
    <div class="col-md-3">
        <div class="card p-3">
            <small class="text-muted">Total Trips</small>
            <div class="fs-3 fw-bold"><?= (int)$summary['trips'] ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card p-3">
            <small class="text-muted">Total Revenue</small>
            <div class="fs-3 fw-bold text-success"><?= formatINR((float)$summary['revenue']) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card p-3">
            <small class="text-muted">Total Expenses</small>
            <div class="fs-3 fw-bold text-danger"><?= formatINR($totalExpenses) ?></div>
        </div>
    </div>
    <div class="col-md-3">
        <div class="card p-3">
            <small class="text-muted">Operating Balance</small>
            <div class="fs-3 fw-bold text-primary"><?= formatINR($operatingBalance) ?></div>
        </div>
    </div>
</div>

<div class="row g-4 print-grid-2">
    <!-- Lorry-wise Income & Expenses -->
    <div class="col-lg-6">
        <div class="card p-3 h-100">
            <h6 class="fw-bold mb-3">Overall Lorry-wise Revenue & Expenses</h6>
            <table class="table table-sm small mb-0">
                <thead class="table-light">
                    <tr><th>Lorry</th><th class="text-end">Income</th><th class="text-end">Running</th><th class="text-end">Doc/EMI/Maint</th><th class="text-end">Net</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($lorryReport as $lr):
                        $totalLorryExp = (float)$lr['running_exp'] + (float)$lr['doc_exp'];
                        $net = (float)$lr['income'] - $totalLorryExp;
                    ?>
                        <tr>
                            <td class="fw-semibold"><?= e($lr['lorry_number']) ?></td>
                            <td class="text-end text-success"><?= formatINR((float)$lr['income']) ?></td>
                            <td class="text-end text-danger"><?= formatINR((float)$lr['running_exp']) ?></td>
                            <td class="text-end text-warning-emphasis"><?= formatINR((float)$lr['doc_exp']) ?></td>
                            <td class="text-end fw-bold"><?= formatINR($net) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Expense Category Breakdown -->
    <div class="col-lg-6">
        <div class="card p-3 h-100">
            <h6 class="fw-bold mb-3">Expense Breakdown (Diesel / Toll / Maintenance)</h6>
            <table class="table table-sm small mb-0">
                <thead class="table-light">
                    <tr><th>Category</th><th class="text-end">Total Amount</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($expenseCats as $ec): ?>
                        <tr>
                            <td class="text-uppercase fw-semibold"><?= e(str_replace('_', ' ', $ec['category'])) ?></td>
                            <td class="text-end fw-bold text-danger"><?= formatINR((float)$ec['total']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- Trip-wise Profit -->
    <div class="col-lg-8 print-span-2">
        <div class="card p-3 h-100">
            <h6 class="fw-bold mb-3">Trip-wise Profit</h6>
            <div class="table-responsive">
                <table class="table table-sm small mb-0">
                    <thead class="table-light">
                        <tr><th>Invoice</th><th>Lorry</th><th>Route</th><th class="text-end">Revenue</th><th class="text-end">Expenses</th><th class="text-end">Profit</th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tripProfits as $tp): $profit = (float)$tp['total_amount'] - (float)$tp['trip_expense']; ?>
                            <tr>
                                <td class="fw-semibold"><?= e($tp['invoice_number']) ?></td>
                                <td><?= e($tp['lorry_number']) ?></td>
                                <td><?= e($tp['from_place']) ?> → <?= e($tp['to_place']) ?></td>
                                <td class="text-end"><?= formatINR((float)$tp['total_amount']) ?></td>
                                <td class="text-end text-danger"><?= formatINR((float)$tp['trip_expense']) ?></td>
                                <td class="text-end fw-bold <?= $profit >= 0 ? 'text-success' : 'text-danger' ?>"><?= formatINR($profit) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- Customer Pending & Driver Trips -->
    <div class="col-lg-4 print-span-2">
        <div class="row g-3 print-grid-2">
            <div class="col-12">
                <div class="card p-3">
                    <h6 class="fw-bold mb-3">Customer-wise Pending Amount</h6>
                    <table class="table table-sm small mb-0">
                        <tbody>
                            <?php if (empty($custPending)): ?>
                                <tr><td class="text-muted">No pending balances!</td></tr>
                            <?php endif; ?>
                            <?php foreach ($custPending as $cp): ?>
                                <tr>
                                    <td><?= e($cp['name']) ?></td>
                                    <td class="text-end fw-bold text-danger"><?= formatINR((float)$cp['pending']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="col-12">
                <div class="card p-3">
                    <h6 class="fw-bold mb-3">Driver-wise Trips</h6>
                    <table class="table table-sm small mb-0">
                        <tbody>
                            <?php foreach ($driverTrips as $dt): ?>
                                <tr>
                                    <td><?= e($dt['name']) ?></td>
                                    <td class="text-end fw-bold"><?= (int)$dt['trip_count'] ?> trips</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

