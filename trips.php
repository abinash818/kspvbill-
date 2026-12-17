<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'create') {
        $invoiceNo   = trim($_POST['invoice_number'] ?? '');
        $invoiceDate = $_POST['invoice_date'] ?? date('Y-m-d');
        $truckId     = (int)($_POST['truck_id'] ?? 0);
        $driverId    = (int)($_POST['driver_id'] ?? 0);
        $customerId  = (int)($_POST['customer_id'] ?? 0);
        $fromPlace   = trim($_POST['from_place'] ?? '');
        $toPlace     = trim($_POST['to_place'] ?? '');
        $material    = trim($_POST['material'] ?? '');
        $packages    = (int)($_POST['packages'] ?? 0);
        $actualWt    = (float)($_POST['actual_weight_mt'] ?? 0);
        $chargedWt   = (float)($_POST['charged_weight_mt'] ?? 0);
        $ratePerMt   = (float)($_POST['rate_per_mt'] ?? 0);
        $freightIn   = (float)($_POST['freight_amount'] ?? 0);
        $billingMode = $_POST['billing_mode'] ?? 'package';
        $extra       = (float)($_POST['additional_charges'] ?? 0);
        $gstPct      = (float)($_POST['gst_percent'] ?? 0);
        $advance     = (float)($_POST['advance_amount'] ?? 0);
        $remarks     = trim($_POST['remarks'] ?? '');

        if ($billingMode === 'package') {
            $freight = round($freightIn, 2);
            $ratePerMt = 0.00;
        } else {
            $freight = $freightIn > 0 ? round($freightIn, 2) : round($chargedWt * $ratePerMt, 2);
        }
        $gstAmt  = round(($freight + $extra) * ($gstPct / 100), 2);
        $total   = round($freight + $extra + $gstAmt, 2);
        $balance = max(0, round($total - $advance, 2));
        $payStatus = $balance <= 0 ? 'paid' : ($advance > 0 ? 'partial' : 'pending');

        try {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO kspv_trips (
                    invoice_number, invoice_date, truck_id, driver_id, customer_id,
                    from_place, to_place, material, packages, actual_weight_mt, charged_weight_mt,
                    rate_per_mt, freight_amount, additional_charges, gst_percent, gst_amount,
                    total_amount, advance_amount, balance_amount, payment_status, trip_status, remarks, started_at
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, NOW())
            ");
            $stmt->execute([
                $invoiceNo, $invoiceDate, $truckId, $driverId, $customerId,
                $fromPlace, $toPlace, $material, $packages, $actualWt, $chargedWt,
                $ratePerMt, $freight, $extra, $gstPct, $gstAmt,
                $total, $advance, $balance, $payStatus, $remarks ?: null
            ]);

            $pdo->prepare("UPDATE kspv_trucks SET status = 'on_trip' WHERE id = ?")->execute([$truckId]);
            $pdo->commit();
            setFlash('success', "Trip & Bill {$invoiceNo} created successfully.");
        } catch (PDOException $e) {
            $pdo->rollBack();
            setFlash('danger', 'Error creating trip: Invoice number may already exist.');
        }
    } elseif ($action === 'complete_trip') {
        $tripId = (int)($_POST['trip_id'] ?? 0);
        $truckId = (int)($_POST['truck_id'] ?? 0);
        $pdo->beginTransaction();
        $pdo->prepare("UPDATE kspv_trips SET trip_status = 'completed', ended_at = NOW() WHERE id = ?")->execute([$tripId]);
        $pdo->prepare("UPDATE kspv_trucks SET status = 'available' WHERE id = ?")->execute([$truckId]);
        $pdo->commit();
        setFlash('success', 'Trip marked as completed and lorry is now available.');
    } elseif ($action === 'mark_paid') {
        $tripId = (int)($_POST['trip_id'] ?? 0);
        $pdo->prepare("UPDATE kspv_trips SET advance_amount = total_amount, balance_amount = 0, payment_status = 'paid' WHERE id = ?")->execute([$tripId]);
        setFlash('success', 'Payment marked as fully paid.');
    }

    header('Location: trips.php');
    exit;
}

$nextInv = 'INV-' . date('Y') . '-' . str_pad((string)($pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM kspv_trips')->fetchColumn()), 3, '0', STR_PAD_LEFT);
$trucks = $pdo->query("SELECT id, lorry_number, status FROM kspv_trucks ORDER BY lorry_number")->fetchAll();
$drivers = $pdo->query("SELECT id, name FROM kspv_users WHERE role = 'driver' AND is_active = 1 ORDER BY name")->fetchAll();
$customers = $pdo->query("SELECT id, name FROM kspv_customers ORDER BY name")->fetchAll();

$trips = $pdo->query("
    SELECT t.*, tr.lorry_number, c.name AS customer_name, u.name AS driver_name,
           COALESCE((SELECT SUM(e.amount) FROM kspv_expenses e WHERE e.trip_id = t.id), 0) AS trip_expenses
    FROM kspv_trips t
    JOIN kspv_trucks tr ON tr.id = t.truck_id
    JOIN kspv_customers c ON c.id = t.customer_id
    JOIN kspv_users u ON u.id = t.driver_id
    ORDER BY t.id DESC
")->fetchAll();

$pageTitle = 'Trips & Billing';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0"><i class="bi bi-receipt text-primary me-2"></i>Trips & Billing</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#newTripModal">
        <i class="bi bi-plus-lg me-1"></i> Create Trip & Bill
    </button>
</div>

<div class="card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Invoice # / Date</th>
                    <th>Lorry & Driver</th>
                    <th>Customer</th>
                    <th>Route & Material</th>
                    <th class="text-end">Package / Total</th>
                    <th class="text-end">Expenses</th>
                    <th class="text-end">Net Profit</th>
                    <th class="text-end">Balance Due</th>
                    <th>Status</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($trips as $t): ?>
                    <tr>
                        <td>
                            <div class="fw-bold"><?= e($t['invoice_number']) ?></div>
                            <small class="text-muted"><?= e($t['invoice_date']) ?></small>
                        </td>
                        <td>
                            <div class="fw-semibold"><?= e($t['lorry_number']) ?></div>
                            <small class="text-muted"><?= e($t['driver_name']) ?></small>
                        </td>
                        <td><?= e($t['customer_name']) ?></td>
                        <td>
                            <div><?= e($t['from_place']) ?> → <?= e($t['to_place']) ?></div>
                            <small class="text-muted"><?= e($t['material']) ?> (<?= number_format((float)$t['charged_weight_mt'], 2) ?> MT)</small>
                        </td>
                        <td class="text-end fw-semibold"><?= formatINR((float)$t['total_amount']) ?></td>
                        <td class="text-end text-danger"><?= formatINR((float)$t['trip_expenses']) ?></td>
                        <?php $netProfit = (float)$t['total_amount'] - (float)$t['trip_expenses']; ?>
                        <td class="text-end fw-bold <?= $netProfit >= 0 ? 'text-success' : 'text-danger' ?>">
                            <?= formatINR($netProfit) ?>
                        </td>
                        <td class="text-end fw-bold <?= (float)$t['balance_amount'] > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= formatINR((float)$t['balance_amount']) ?>
                        </td>
                        <td>
                            <span class="badge bg-<?= $t['trip_status'] === 'completed' ? 'success' : 'primary' ?> d-block mb-1">
                                <?= e(ucfirst($t['trip_status'])) ?>
                            </span>
                            <span class="badge bg-<?= $t['payment_status'] === 'paid' ? 'success' : ($t['payment_status'] === 'partial' ? 'warning text-dark' : 'danger') ?>">
                                <?= e(ucfirst($t['payment_status'])) ?>
                            </span>
                        </td>
                        <td>
                            <div class="d-flex gap-1 flex-wrap">
                                <a href="expenses.php?trip_id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-danger" title="Split / Add Expenses">
                                    <i class="bi bi-fuel-pump"></i> +Exp
                                </a>
                                <a href="bill.php?id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-dark" title="View / Print Bill">
                                    <i class="bi bi-file-earmark-pdf"></i> Bill
                                </a>
                                <?php if ($t['trip_status'] === 'active'): ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="complete_trip">
                                        <input type="hidden" name="trip_id" value="<?= (int)$t['id'] ?>">
                                        <input type="hidden" name="truck_id" value="<?= (int)$t['truck_id'] ?>">
                                        <button class="btn btn-sm btn-outline-success" title="Complete Trip">
                                            <i class="bi bi-check-lg"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <?php if ($t['payment_status'] !== 'paid'): ?>
                                    <form method="POST" class="d-inline">
                                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                        <input type="hidden" name="action" value="mark_paid">
                                        <input type="hidden" name="trip_id" value="<?= (int)$t['id'] ?>">
                                        <button class="btn btn-sm btn-outline-primary" title="Mark Paid">
                                            <i class="bi bi-currency-rupee"></i>
                                        </button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Create Trip Modal -->
<div class="modal fade" id="newTripModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="create">
            <div class="modal-header">
                <h5 class="modal-title">Create New Trip & Transport Bill</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Invoice Number *</label>
                        <input type="text" name="invoice_number" class="form-control" value="<?= e($nextInv) ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Invoice Date *</label>
                        <input type="date" name="invoice_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Lorry *</label>
                        <select name="truck_id" class="form-select" required>
                            <?php foreach ($trucks as $tr): ?>
                                <option value="<?= (int)$tr['id'] ?>"><?= e($tr['lorry_number']) ?> (<?= e($tr['status']) ?>)</option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Customer *</label>
                        <select name="customer_id" class="form-select" required>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Driver *</label>
                        <select name="driver_id" class="form-select" required>
                            <?php foreach ($drivers as $d): ?>
                                <option value="<?= (int)$d['id'] ?>"><?= e($d['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">From Place *</label>
                        <input type="text" name="from_place" class="form-control" placeholder="e.g. Chennai" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">To Place *</label>
                        <input type="text" name="to_place" class="form-control" placeholder="e.g. Ahmedabad" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label small fw-semibold">Material *</label>
                        <input type="text" name="material" class="form-control" placeholder="e.g. Steel Coils" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Packages</label>
                        <input type="number" name="packages" class="form-control" value="0">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Actual (MT)</label>
                        <input type="number" step="0.01" name="actual_weight_mt" class="form-control" value="20.00">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Charged (MT)</label>
                        <input type="number" step="0.01" id="chargedWt" name="charged_weight_mt" class="form-control" value="25.00" oninput="calcFromRate()">
                    </div>
                    <div class="col-md-12">
                        <div class="btn-group btn-group-sm" role="group">
                            <input type="radio" class="btn-check" name="billing_mode" id="modePackage" value="package" checked onchange="toggleBillingMode()">
                            <label class="btn btn-outline-primary" for="modePackage">Package Amount (Fixed)</label>
                            <input type="radio" class="btn-check" name="billing_mode" id="modePerMt" value="per_mt" onchange="toggleBillingMode()">
                            <label class="btn btn-outline-primary" for="modePerMt">Per MT (Weight × Rate)</label>
                        </div>
                    </div>
                    <div class="col-md-3" id="ratePerMtBox" style="display:none;">
                        <label class="form-label small fw-semibold">Rate / MT (₹)</label>
                        <input type="number" step="0.01" id="ratePerMt" name="rate_per_mt" class="form-control" value="0.00" oninput="calcFromRate()">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold" id="freightLabel">Package Amount (₹) *</label>
                        <input type="number" step="0.01" id="freightAmt" name="freight_amount" class="form-control fw-bold" placeholder="e.g. 142500" oninput="calcBill()" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Extra Charges</label>
                        <input type="number" step="0.01" id="extraCharges" name="additional_charges" class="form-control" value="0.00" oninput="calcBill()">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">GST (%)</label>
                        <input type="number" step="0.01" id="gstPct" name="gst_percent" class="form-control" value="0.00" oninput="calcBill()">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold">Advance (₹)</label>
                        <input type="number" step="0.01" id="advanceAmt" name="advance_amount" class="form-control" value="0.00" oninput="calcBill()">
                    </div>
                    <div class="col-12">
                        <div class="alert alert-light border d-flex justify-content-between align-items-center mb-0">
                            <span>Estimated Total: <strong id="estTotal">₹30,000.00</strong></span>
                            <span>Balance Due: <strong class="text-danger" id="estBalance">₹30,000.00</strong></span>
                        </div>
                    </div>
                    <div class="col-12">
                        <label class="form-label small fw-semibold">Remarks</label>
                        <input type="text" name="remarks" class="form-control" placeholder="Optional notes">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Trip & Generate Bill</button>
            </div>
        </form>
    </div>
</div>

<script>
function toggleBillingMode() {
    const isPerMt = document.getElementById('modePerMt').checked;
    document.getElementById('ratePerMtBox').style.display = isPerMt ? 'block' : 'none';
    document.getElementById('freightLabel').textContent = isPerMt ? 'Freight Amount (₹) *' : 'Package Amount (₹) *';
    if (isPerMt) calcFromRate();
}

function calcFromRate() {
    if (!document.getElementById('modePerMt').checked) return;
    const wt = parseFloat(document.getElementById('chargedWt').value) || 0;
    const rate = parseFloat(document.getElementById('ratePerMt').value) || 0;
    if (rate > 0) {
        document.getElementById('freightAmt').value = (wt * rate).toFixed(2);
    }
    calcBill();
}

function calcBill() {
    const freight = parseFloat(document.getElementById('freightAmt').value) || 0;
    const extra = parseFloat(document.getElementById('extraCharges').value) || 0;
    const gst = parseFloat(document.getElementById('gstPct').value) || 0;
    const adv = parseFloat(document.getElementById('advanceAmt').value) || 0;

    const gstAmt = (freight + extra) * (gst / 100);
    const total = freight + extra + gstAmt;
    const balance = Math.max(0, total - adv);

    document.getElementById('estTotal').textContent = '₹' + total.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    document.getElementById('estBalance').textContent = '₹' + balance.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}
calcBill();
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

