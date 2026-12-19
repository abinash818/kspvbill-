<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $truckId  = (int)($_POST['truck_id'] ?? 0);
    $tripId   = !empty($_POST['trip_id']) ? (int)$_POST['trip_id'] : null;
    $category = $_POST['category'] ?? 'diesel';
    $amount   = (float)($_POST['amount'] ?? 0);
    $date     = $_POST['expense_date'] ?? date('Y-m-d');
    $notes    = trim($_POST['notes'] ?? '');

    if ($truckId > 0 && $amount > 0) {
        $stmt = $pdo->prepare("INSERT INTO kspv_expenses (truck_id, trip_id, category, amount, notes, expense_date, created_by) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$truckId, $tripId, $category, $amount, $notes, $date, (int)$_SESSION['user_id']]);
        setFlash('success', 'Expense recorded successfully.');
    }
    header('Location: expenses.php');
    exit;
}

$trucks = $pdo->query("SELECT id, lorry_number FROM kspv_trucks ORDER BY lorry_number")->fetchAll();
$activeTrips = $pdo->query("SELECT id, truck_id, invoice_number, from_place, to_place FROM kspv_trips ORDER BY id DESC LIMIT 30")->fetchAll();
$preselectedTripId = (int)($_GET['trip_id'] ?? 0);
$preselectedTruckId = 0;
foreach ($activeTrips as $at) {
    if ((int)$at['id'] === $preselectedTripId) {
        $preselectedTruckId = (int)$at['truck_id'];
        break;
    }
}

$expenses = $pdo->query("
    SELECT e.*, tr.lorry_number, t.invoice_number
    FROM kspv_expenses e
    JOIN kspv_trucks tr ON tr.id = e.truck_id
    LEFT JOIN kspv_trips t ON t.id = e.trip_id
    ORDER BY e.expense_date DESC, e.id DESC
")->fetchAll();

$pageTitle = 'Expenses';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0"><i class="bi bi-fuel-pump text-primary me-2"></i>Expenses</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addExpenseModal">
        <i class="bi bi-plus-lg me-1"></i> Add Expense
    </button>
</div>

<div class="card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th>Lorry</th>
                    <th>Category</th>
                    <th>Trip #</th>
                    <th>Notes</th>
                    <th class="text-end">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($expenses as $ex): ?>
                    <tr>
                        <td><?= e($ex['expense_date']) ?></td>
                        <td class="fw-semibold"><?= e($ex['lorry_number']) ?></td>
                        <td><span class="badge bg-secondary text-uppercase"><?= e(str_replace('_', ' ', $ex['category'])) ?></span></td>
                        <td><?= $ex['invoice_number'] ? e($ex['invoice_number']) : '<span class="text-muted">General</span>' ?></td>
                        <td><?= e($ex['notes']) ?></td>
                        <td class="text-end fw-bold text-danger"><?= formatINR((float)$ex['amount']) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Expense Modal -->
<div class="modal fade" id="addExpenseModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <div class="modal-header">
                <h5 class="modal-title">Record Expense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Lorry *</label>
                    <select name="truck_id" class="form-select" required>
                        <?php foreach ($trucks as $tr): ?>
                            <option value="<?= (int)$tr['id'] ?>" <?= (int)$tr['id'] === $preselectedTruckId ? 'selected' : '' ?>><?= e($tr['lorry_number']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label">Link to Trip (Optional)</label>
                    <select name="trip_id" class="form-select">
                        <option value="">-- General Lorry Expense --</option>
                        <?php foreach ($activeTrips as $at): ?>
                            <option value="<?= (int)$at['id'] ?>" <?= (int)$at['id'] === $preselectedTripId ? 'selected' : '' ?>><?= e($at['invoice_number']) ?> (<?= e($at['from_place']) ?> → <?= e($at['to_place']) ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Category *</label>
                        <select name="category" class="form-select" required>
                            <option value="diesel">Diesel</option>
                            <option value="toll">Toll</option>
                            <option value="driver_beta">Driver Beta</option>
                            <option value="commission">Commission</option>
                            <option value="loading">Loading (ஏற்றுக்கூலி)</option>
                            <option value="unloading">Unloading (இறக்குக்கூலி)</option>
                            <option value="rto">RTO</option>
                            <option value="insurance">Insurance</option>
                            <option value="pollution">Pollution (PUC)</option>
                            <option value="fc_permit">FC / Permit</option>
                            <option value="road_tax">Road Tax</option>
                            <option value="emi">Lorry EMI</option>
                            <option value="maintenance">Maintenance</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Date *</label>
                        <input type="date" name="expense_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Amount (₹) *</label>
                    <input type="number" step="0.01" name="amount" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes</label>
                    <input type="text" name="notes" class="form-control" placeholder="e.g. HPCL Pump / Workshop">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Expense</button>
            </div>
        </form>
    </div>
</div>

<?php if ($preselectedTripId > 0): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    new bootstrap.Modal(document.getElementById('addExpenseModal')).show();
});
</script>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

