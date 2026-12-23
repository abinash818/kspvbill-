<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();
$id = (int)($_GET['id'] ?? 0);

$stmt = $pdo->prepare("
    SELECT t.*, tr.lorry_number, tr.model, c.name AS customer_name, c.phone AS customer_phone,
           c.address AS customer_address, c.gst_number AS customer_gst, u.name AS driver_name
    FROM kspv_trips t
    JOIN kspv_trucks tr ON tr.id = t.truck_id
    JOIN kspv_customers c ON c.id = t.customer_id
    JOIN kspv_users u ON u.id = t.driver_id
    WHERE t.id = ?
");
$stmt->execute([$id]);
$trip = $stmt->fetch();

if (!$trip) {
    die('Invoice not found.');
}

$loadStmt = $pdo->prepare('SELECT * FROM kspv_trip_loads WHERE trip_id = ? ORDER BY id ASC');
$loadStmt->execute([$id]);
$tripLoads = $loadStmt->fetchAll();

// Prepare WhatsApp share message
$waPhone = preg_replace('/\D+/', '', $trip['customer_phone']);
if (strlen($waPhone) === 10) {
    $waPhone = '91' . $waPhone;
}
$waText = "*".COMPANY_NAME." - Transport Bill*\n"
    . "Invoice: {$trip['invoice_number']}\n"
    . "Date: {$trip['invoice_date']}\n"
    . "Lorry: {$trip['lorry_number']}\n"
    . "Route: {$trip['from_place']} to {$trip['to_place']}\n"
    . "Material: {$trip['material']} ({$trip['charged_weight_mt']} MT)\n"
    . "Total Amount: Rs. " . number_format((float)$trip['total_amount'], 2) . "\n"
    . "Advance: Rs. " . number_format((float)$trip['advance_amount'], 2) . "\n"
    . "Balance Due: Rs. " . number_format((float)$trip['balance_amount'], 2);
$waUrl = 'https://wa.me/' . $waPhone . '?text=' . rawurlencode($waText);

$pageTitle = 'Bill ' . $trip['invoice_number'];
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3 no-print">
    <a href="trips.php" class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-left"></i> Back to Trips</a>
    <div class="d-flex gap-2">
        <a href="<?= e($waUrl) ?>" target="_blank" class="btn btn-success btn-sm">
            <i class="bi bi-whatsapp me-1"></i> Share on WhatsApp
        </a>
        <button onclick="window.print()" class="btn btn-primary btn-sm">
            <i class="bi bi-printer me-1"></i> Print / Save PDF
        </button>
    </div>
</div>

<div class="card p-4 bg-white" style="max-width: 850px; margin: 0 auto; border: 1px solid #cbd5e1;">
    <!-- Company Header -->
    <div class="row border-bottom pb-3 mb-3 align-items-center">
        <div class="col-8 d-flex align-items-center gap-3">
            <img src="assets/logo.jpg" alt="<?= e(COMPANY_NAME) ?>" style="height: 56px; width: 56px; object-fit: cover; border-radius: 10px; border: 1px solid #cbd5e1;">
            <div>
                <h3 class="fw-bold text-uppercase mb-1"><?= e(COMPANY_NAME) ?></h3>
                <div class="small text-muted"><?= e(COMPANY_ADDRESS) ?></div>
                <div class="small text-muted">Phone: <?= e(COMPANY_PHONE) ?> | GSTIN: <?= e(COMPANY_GST) ?></div>
            </div>
        </div>
        <div class="col-4 text-end">
            <span class="badge bg-dark fs-6 px-3 py-2">TRANSPORT BILL / LR</span>
            <div class="mt-2 small"><strong>Invoice No:</strong> <?= e($trip['invoice_number']) ?></div>
            <div class="small"><strong>Date:</strong> <?= e($trip['invoice_date']) ?></div>
        </div>
    </div>

    <!-- Customer & Lorry Info -->
    <div class="row mb-3 small">
        <div class="col-6">
            <div class="p-2 border rounded bg-light h-100">
                <div class="text-muted fw-bold text-uppercase mb-1">Billed To (Customer)</div>
                <div class="fw-bold fs-6"><?= e($trip['customer_name']) ?></div>
                <div><?= e($trip['customer_address']) ?></div>
                <div>Phone: <?= e($trip['customer_phone']) ?></div>
                <?php if ($trip['customer_gst']): ?>
                    <div>GSTIN: <?= e($trip['customer_gst']) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <div class="col-6">
            <div class="p-2 border rounded bg-light h-100">
                <div class="text-muted fw-bold text-uppercase mb-1">Trip & Vehicle Details</div>
                <div><strong>Lorry Number:</strong> <?= e($trip['lorry_number']) ?></div>
                <div><strong>Driver:</strong> <?= e($trip['driver_name']) ?><?= !empty($trip['driver2_name']) ? ' / ' . e($trip['driver2_name']) : '' ?></div>
                <div><strong>From:</strong> <?= e($trip['from_place']) ?></div>
                <div><strong>To:</strong> <?= e($trip['to_place']) ?></div>
                <?php if ((float)($trip['total_km'] ?? 0) > 0): ?>
                    <div><strong>KM:</strong> <?= number_format((float)$trip['start_km'], 0) ?> → <?= number_format((float)$trip['end_km'], 0) ?> (<?= number_format((float)$trip['total_km'], 0) ?> km)</div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Freight Table -->
    <table class="table table-bordered small mb-3">
        <thead class="table-light">
            <tr>
                <th>Packages</th>
                <th>Description (Material)</th>
                <th class="text-end">Actual Wt (MT)</th>
                <th class="text-end">Charged Wt (MT)</th>
                <th class="text-end">Rate / MT</th>
                <th class="text-end">Amount (₹)</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($tripLoads)): ?>
                <?php foreach ($tripLoads as $ld): ?>
                    <tr>
                        <td><?= e($ld['load_date']) ?></td>
                        <td class="fw-semibold"><?= e($ld['material']) ?> (<?= e($ld['from_place']) ?> → <?= e($ld['to_place']) ?>)</td>
                        <td class="text-end"><?= number_format((float)$ld['weight_mt'], 2) ?></td>
                        <td class="text-end"><?= number_format((float)$ld['weight_mt'], 2) ?></td>
                        <td class="text-end">Package</td>
                        <td class="text-end fw-semibold"><?= number_format((float)$ld['freight_amount'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td><?= (int)$trip['packages'] ?></td>
                    <td class="fw-semibold"><?= e($trip['material']) ?></td>
                    <td class="text-end"><?= number_format((float)$trip['actual_weight_mt'], 2) ?></td>
                    <td class="text-end"><?= number_format((float)$trip['charged_weight_mt'], 2) ?></td>
                    <td class="text-end"><?= (float)$trip['rate_per_mt'] > 0 ? number_format((float)$trip['rate_per_mt'], 2) : 'Package' ?></td>
                    <td class="text-end fw-semibold"><?= number_format((float)$trip['freight_amount'], 2) ?></td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Totals -->
    <div class="row">
        <div class="col-7 small">
            <?php if ($trip['remarks']): ?>
                <div class="mb-2"><strong>Remarks:</strong> <?= e($trip['remarks']) ?></div>
            <?php endif; ?>
            <div class="text-muted mt-4 pt-3">
                <em>Subject to local jurisdiction. E. & O.E.</em>
            </div>
        </div>
        <div class="col-5">
            <table class="table table-sm table-bordered small mb-0">
                <tr>
                    <td>Freight Charges</td>
                    <td class="text-end"><?= formatINR((float)$trip['freight_amount']) ?></td>
                </tr>
                <tr>
                    <td>Additional Charges</td>
                    <td class="text-end"><?= formatINR((float)$trip['additional_charges']) ?></td>
                </tr>
                <tr>
                    <td>GST (<?= number_format((float)$trip['gst_percent'], 2) ?>%)</td>
                    <td class="text-end"><?= formatINR((float)$trip['gst_amount']) ?></td>
                </tr>
                <tr class="table-light fw-bold">
                    <td>Total Amount</td>
                    <td class="text-end"><?= formatINR((float)$trip['total_amount']) ?></td>
                </tr>
                <tr>
                    <td>Advance Paid</td>
                    <td class="text-end text-success">- <?= formatINR((float)$trip['advance_amount']) ?></td>
                </tr>
                <tr class="table-warning fw-bold fs-6">
                    <td>Balance Due</td>
                    <td class="text-end text-danger"><?= formatINR((float)$trip['balance_amount']) ?></td>
                </tr>
            </table>
        </div>
    </div>

    <div class="row mt-5 pt-3 small text-end">
        <div class="col-12">
            <div class="fw-bold">For <?= e(COMPANY_NAME) ?></div>
            <div class="mt-4 text-muted">Authorized Signatory</div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

