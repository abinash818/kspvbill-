<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $name = trim($_POST['name'] ?? '');
    $phone = trim($_POST['phone'] ?? '');
    $address = trim($_POST['address'] ?? '');
    $gst = strtoupper(trim($_POST['gst_number'] ?? ''));

    if ($name !== '' && $phone !== '') {
        $stmt = $pdo->prepare('INSERT INTO kspv_customers (name, phone, address, gst_number) VALUES (?, ?, ?, ?)');
        $stmt->execute([$name, $phone, $address, $gst ?: null]);
        setFlash('success', "Customer '{$name}' added.");
    }
    header('Location: customers.php');
    exit;
}

$customers = $pdo->query("
    SELECT c.*,
           COALESCE(SUM(t.balance_amount), 0) AS pending_balance,
           COUNT(t.id) AS total_trips
    FROM kspv_customers c
    LEFT JOIN kspv_trips t ON t.customer_id = c.id AND t.trip_status != 'cancelled'
    GROUP BY c.id
    ORDER BY c.id DESC
")->fetchAll();

$pageTitle = 'Customers';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h3 class="fw-bold mb-0"><i class="bi bi-building text-primary me-2"></i>Customers</h3>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCustomerModal">
        <i class="bi bi-plus-lg me-1"></i> Add Customer
    </button>
</div>

<div class="card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Customer Name</th>
                    <th>Phone / WhatsApp</th>
                    <th>GST Number</th>
                    <th>Address</th>
                    <th class="text-center">Trips</th>
                    <th class="text-end">Pending Balance</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($customers as $c): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($c['name']) ?></td>
                        <td><?= e($c['phone']) ?></td>
                        <td><?= $c['gst_number'] ? e($c['gst_number']) : '<span class="text-muted">-</span>' ?></td>
                        <td class="small text-muted"><?= e($c['address']) ?></td>
                        <td class="text-center"><?= (int)$c['total_trips'] ?></td>
                        <td class="text-end fw-bold <?= (float)$c['pending_balance'] > 0 ? 'text-danger' : 'text-success' ?>">
                            <?= formatINR((float)$c['pending_balance']) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Customer Modal -->
<div class="modal fade" id="addCustomerModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <div class="modal-header">
                <h5 class="modal-title">Add Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Customer / Company Name *</label>
                    <input type="text" name="name" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Phone / WhatsApp Number *</label>
                    <input type="text" name="phone" class="form-control" placeholder="10-digit mobile" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">GST Number</label>
                    <input type="text" name="gst_number" class="form-control text-uppercase">
                </div>
                <div class="mb-3">
                    <label class="form-label">Address</label>
                    <textarea name="address" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Customer</button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

