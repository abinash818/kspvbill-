<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $lorry  = strtoupper(trim($_POST['lorry_number'] ?? ''));
        $model  = trim($_POST['model'] ?? '');
        $cap    = (float)($_POST['capacity_mt'] ?? 0);
        $bbId   = trim($_POST['blackbuck_device_id'] ?? '');
        $status = $_POST['status'] ?? 'available';

        if ($lorry !== '') {
            try {
                $stmt = $pdo->prepare('INSERT INTO kspv_trucks (lorry_number, model, capacity_mt, blackbuck_device_id, status) VALUES (?, ?, ?, ?, ?)');
                $stmt->execute([$lorry, $model, $cap, $bbId ?: null, $status]);
                setFlash('success', "Lorry {$lorry} added successfully.");
            } catch (PDOException $e) {
                setFlash('danger', 'Lorry number already exists.');
            }
        }
    } elseif ($action === 'edit') {
        // Updates in-place by id so all linked trips, expenses & reminders stay intact with zero mismatch
        $id     = (int)($_POST['id'] ?? 0);
        $lorry  = strtoupper(trim($_POST['lorry_number'] ?? ''));
        $model  = trim($_POST['model'] ?? '');
        $cap    = (float)($_POST['capacity_mt'] ?? 0);
        $bbId   = trim($_POST['blackbuck_device_id'] ?? '');
        $status = $_POST['status'] ?? 'available';

        if ($id > 0 && $lorry !== '') {
            $dup = $pdo->prepare('SELECT id FROM kspv_trucks WHERE lorry_number = ? AND id != ? LIMIT 1');
            $dup->execute([$lorry, $id]);
            if ($dup->fetchColumn()) {
                setFlash('danger', "Another lorry with number {$lorry} already exists.");
            } else {
                $stmt = $pdo->prepare('UPDATE kspv_trucks SET lorry_number = ?, model = ?, capacity_mt = ?, blackbuck_device_id = ?, status = ? WHERE id = ?');
                $stmt->execute([$lorry, $model, $cap, $bbId ?: null, $status, $id]);
                setFlash('success', "Lorry {$lorry} updated safely (all trips & expenses synced).");
            }
        }
    } elseif ($action === 'update_status') {
        $id     = (int)($_POST['id'] ?? 0);
        $status = $_POST['status'] ?? 'available';
        $bbId   = trim($_POST['blackbuck_device_id'] ?? '');
        $stmt   = $pdo->prepare('UPDATE kspv_trucks SET status = ?, blackbuck_device_id = ? WHERE id = ?');
        $stmt->execute([$status, $bbId ?: null, $id]);
        setFlash('success', 'Lorry updated.');
    }

    header('Location: trucks.php');
    exit;
}

$trucks = $pdo->query('SELECT * FROM kspv_trucks ORDER BY id DESC')->fetchAll();
$pageTitle = 'Lorries (Trucks)';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0"><i class="bi bi-truck-front text-primary me-2"></i>Lorries (Trucks)</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addTruckModal">
        <i class="bi bi-plus-lg me-1"></i> Add Lorry
    </button>
</div>

<div class="card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Lorry Number</th>
                    <th>Model</th>
                    <th>Capacity (MT)</th>
                    <th>Blackbuck GPS ID</th>
                    <th>Status</th>
                    <th>Quick Update</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($trucks as $t): ?>
                    <?php
                    $badge = match($t['status']) {
                        'available' => 'success',
                        'on_trip' => 'primary',
                        'maintenance' => 'warning',
                        default => 'secondary'
                    };
                    ?>
                    <tr>
                        <td class="fw-bold"><?= e($t['lorry_number']) ?></td>
                        <td><?= e($t['model']) ?></td>
                        <td><?= number_format((float)$t['capacity_mt'], 2) ?> MT</td>
                        <td>
                            <?php if ($t['blackbuck_device_id']): ?>
                                <span class="badge bg-info text-dark"><i class="bi bi-broadcast me-1"></i><?= e($t['blackbuck_device_id']) ?></span>
                            <?php else: ?>
                                <span class="text-muted small">Not linked</span>
                            <?php endif; ?>
                        </td>
                        <td><span class="badge bg-<?= $badge ?> text-uppercase"><?= e(str_replace('_', ' ', $t['status'])) ?></span></td>
                        <td>
                            <form method="POST" class="d-flex gap-2">
                                <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                <input type="hidden" name="action" value="update_status">
                                <input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
                                <input type="text" name="blackbuck_device_id" class="form-control form-control-sm" style="max-width:120px" placeholder="Blackbuck ID" value="<?= e($t['blackbuck_device_id']) ?>">
                                <select name="status" class="form-select form-select-sm" style="max-width:120px">
                                    <option value="available" <?= $t['status'] === 'available' ? 'selected' : '' ?>>Available</option>
                                    <option value="on_trip" <?= $t['status'] === 'on_trip' ? 'selected' : '' ?>>On Trip</option>
                                    <option value="maintenance" <?= $t['status'] === 'maintenance' ? 'selected' : '' ?>>Maintenance</option>
                                </select>
                                <button class="btn btn-sm btn-outline-primary">Save</button>
                            </form>
                        </td>
                        <td>
                            <div class="d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-dark"
                                        onclick='openEditTruckModal(<?= json_encode([
                                            "id" => (int)$t["id"],
                                            "lorry_number" => $t["lorry_number"],
                                            "model" => $t["model"],
                                            "capacity_mt" => $t["capacity_mt"],
                                            "blackbuck_device_id" => $t["blackbuck_device_id"] ?? "",
                                            "status" => $t["status"],
                                        ], JSON_HEX_APOS | JSON_HEX_QUOT) ?>)'>
                                    <i class="bi bi-pencil-square"></i> Edit
                                </button>
                                <a href="reports.php?truck_id=<?= (int)$t['id'] ?>" class="btn btn-sm btn-outline-success" title="Lorry-wise Report">
                                    <i class="bi bi-bar-chart-line"></i> Report
                                </a>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Truck Modal -->
<div class="modal fade" id="addTruckModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h5 class="modal-title">Add New Lorry</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Lorry Number *</label>
                    <input type="text" name="lorry_number" class="form-control text-uppercase" placeholder="e.g. TN-01-AB-1234" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Model</label>
                    <input type="text" name="model" class="form-control" placeholder="e.g. Ashok Leyland 3520">
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Capacity (MT)</label>
                        <input type="number" step="0.01" name="capacity_mt" class="form-control" value="25.00">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" class="form-select">
                            <option value="available">Available</option>
                            <option value="on_trip">On Trip</option>
                            <option value="maintenance">Maintenance</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Blackbuck GPS Device ID (Optional)</label>
                    <input type="text" name="blackbuck_device_id" class="form-control" placeholder="For future Blackbuck API sync">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Lorry</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Truck Modal -->
<div class="modal fade" id="editTruckModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="editTruckId">
            <div class="modal-header">
                <h5 class="modal-title">Edit Lorry Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Lorry Number *</label>
                    <input type="text" name="lorry_number" id="editLorryNo" class="form-control text-uppercase" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Model</label>
                    <input type="text" name="model" id="editModel" class="form-control">
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Capacity (MT)</label>
                        <input type="number" step="0.01" name="capacity_mt" id="editCapacity" class="form-control">
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Status</label>
                        <select name="status" id="editStatus" class="form-select">
                            <option value="available">Available</option>
                            <option value="on_trip">On Trip</option>
                            <option value="maintenance">Maintenance</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Blackbuck GPS Device ID</label>
                    <input type="text" name="blackbuck_device_id" id="editBbId" class="form-control">
                </div>
                <div class="alert alert-light border small mb-0">
                    <i class="bi bi-shield-check text-success me-1"></i>
                    Existing Trips, Expenses & Reminders stay linked by ID — no data mismatch.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Lorry</button>
            </div>
        </form>
    </div>
</div>

<script>
function openEditTruckModal(t) {
    document.getElementById('editTruckId').value = t.id;
    document.getElementById('editLorryNo').value = t.lorry_number;
    document.getElementById('editModel').value = t.model || '';
    document.getElementById('editCapacity').value = t.capacity_mt;
    document.getElementById('editBbId').value = t.blackbuck_device_id || '';
    document.getElementById('editStatus').value = t.status;
    new bootstrap.Modal(document.getElementById('editTruckModal')).show();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
