<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['driver']);

$pdo = getDB();
$driverId = (int)$_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'complete_trip') {
        $tripId = (int)($_POST['trip_id'] ?? 0);
        $truckId = (int)($_POST['truck_id'] ?? 0);
        $pdo->beginTransaction();
        $stmt = $pdo->prepare("UPDATE kspv_trips SET trip_status = 'completed', ended_at = NOW() WHERE id = ? AND driver_id = ?");
        $stmt->execute([$tripId, $driverId]);
        if ($stmt->rowCount() > 0) {
            $pdo->prepare("UPDATE kspv_trucks SET status = 'available' WHERE id = ?")->execute([$truckId]);
            setFlash('success', 'Trip marked as completed!');
        }
        $pdo->commit();
    } elseif ($action === 'add_expense') {
        $tripId = (int)($_POST['trip_id'] ?? 0);
        $truckId = (int)($_POST['truck_id'] ?? 0);
        $category = $_POST['category'] ?? 'diesel';
        $amount = (float)($_POST['amount'] ?? 0);
        $notes = trim($_POST['notes'] ?? '');

        if ($amount > 0) {
            $stmt = $pdo->prepare("INSERT INTO kspv_expenses (truck_id, trip_id, category, amount, notes, expense_date, created_by) VALUES (?, ?, ?, ?, ?, CURDATE(), ?)");
            $stmt->execute([$truckId, $tripId, $category, $amount, $notes, $driverId]);
            setFlash('success', 'Expense submitted.');
        }
    }

    header('Location: driver_trips.php');
    exit;
}

// Note: Intentionally excludes all billing/freight/profit columns for driver privacy
$stmt = $pdo->prepare("
    SELECT t.id, t.truck_id, t.from_place, t.to_place, t.material, t.packages, t.actual_weight_mt,
           t.trip_status, t.started_at, tr.lorry_number, c.name AS customer_name
    FROM kspv_trips t
    JOIN kspv_trucks tr ON tr.id = t.truck_id
    JOIN kspv_customers c ON c.id = t.customer_id
    WHERE t.driver_id = ?
    ORDER BY t.trip_status = 'active' DESC, t.id DESC
");
$stmt->execute([$driverId]);
$trips = $stmt->fetchAll();

$pageTitle = 'My Trips';
require_once __DIR__ . '/includes/header.php';
?>

<h3 class="fw-bold mb-3"><i class="bi bi-signpost-split text-primary me-2"></i>My Assigned Trips</h3>

<div class="row g-3">
    <?php if (empty($trips)): ?>
        <div class="col-12">
            <div class="card p-4 text-center text-muted">No trips assigned to you yet.</div>
        </div>
    <?php endif; ?>

    <?php foreach ($trips as $t): ?>
        <div class="col-md-6">
            <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-bold fs-5"><?= e($t['lorry_number']) ?></span>
                    <span class="badge bg-<?= $t['trip_status'] === 'active' ? 'primary' : 'success' ?> text-uppercase">
                        <?= e($t['trip_status']) ?>
                    </span>
                </div>
                <div class="mb-2">
                    <div class="fw-semibold text-dark"><?= e($t['from_place']) ?> <i class="bi bi-arrow-right mx-1"></i> <?= e($t['to_place']) ?></div>
                    <small class="text-muted">Customer: <?= e($t['customer_name']) ?></small>
                </div>
                <div class="small text-muted mb-3">
                    Material: <strong><?= e($t['material']) ?></strong> | Weight: <strong><?= number_format((float)$t['actual_weight_mt'], 2) ?> MT</strong>
                </div>

                <?php if ($t['trip_status'] === 'active'): ?>
                    <form method="POST" class="mb-3">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="complete_trip">
                        <input type="hidden" name="trip_id" value="<?= (int)$t['id'] ?>">
                        <input type="hidden" name="truck_id" value="<?= (int)$t['truck_id'] ?>">
                        <button class="btn btn-success btn-sm w-100 fw-semibold">
                            <i class="bi bi-check-circle me-1"></i> Mark Trip Completed
                        </button>
                    </form>

                    <!-- Quick Driver Expense Form -->
                    <form method="POST" class="border-top pt-2">
                        <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                        <input type="hidden" name="action" value="add_expense">
                        <input type="hidden" name="trip_id" value="<?= (int)$t['id'] ?>">
                        <input type="hidden" name="truck_id" value="<?= (int)$t['truck_id'] ?>">
                        <div class="small fw-semibold mb-1">Add Trip Expense (Diesel / Toll)</div>
                        <div class="row g-2">
                            <div class="col-5">
                                <select name="category" class="form-select form-select-sm">
                                    <option value="diesel">Diesel</option>
                                    <option value="toll">Toll</option>
                                    <option value="loading">Loading</option>
                                    <option value="unloading">Unloading</option>
                                    <option value="rto">RTO</option>
                                    <option value="driver_beta">Beta</option>
                                    <option value="other">Other</option>
                                </select>
                            </div>
                            <div class="col-4">
                                <input type="number" step="0.01" name="amount" class="form-control form-control-sm" placeholder="₹ Amount" required>
                            </div>
                            <div class="col-3">
                                <button class="btn btn-outline-primary btn-sm w-100">Add</button>
                            </div>
                            <div class="col-12">
                                <input type="text" name="notes" class="form-control form-control-sm" placeholder="Pump / Toll name">
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

