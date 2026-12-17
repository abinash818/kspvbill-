<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();
$trucks = $pdo->query("SELECT lorry_number, model, blackbuck_device_id, status FROM kspv_trucks ORDER BY status, lorry_number")->fetchAll();

$pageTitle = 'Live GPS (Blackbuck)';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0"><i class="bi bi-geo-alt-fill text-danger me-2"></i>Live GPS (Blackbuck)</h3>
        <small class="text-muted">Track all lorries via Blackbuck Share GPS Dashboard</small>
    </div>
    <a href="<?= e(BLACKBUCK_SHARE_URL) ?>" target="_blank" rel="noopener" class="btn btn-danger">
        <i class="bi bi-box-arrow-up-right me-1"></i> Open Blackbuck GPS Dashboard
    </a>
</div>

<!-- Share GPS Login Info Card -->
<div class="card p-3 mb-4">
    <div class="row align-items-center g-3">
        <div class="col-md-5">
            <div class="small text-muted fw-semibold">Blackbuck Portal URL</div>
            <a href="<?= e(BLACKBUCK_SHARE_URL) ?>" target="_blank" rel="noopener" class="fw-bold text-decoration-none">
                <?= e(BLACKBUCK_SHARE_URL) ?>
            </a>
        </div>
        <div class="col-md-4">
            <div class="small text-muted fw-semibold">Share Username</div>
            <div class="input-group input-group-sm mt-1">
                <input type="text" id="bbUser" class="form-control fw-semibold" value="<?= e(BLACKBUCK_SHARE_USER) ?>" readonly>
                <button class="btn btn-outline-secondary" type="button" onclick="copyText('bbUser', this)">
                    <i class="bi bi-clipboard"></i> Copy
                </button>
            </div>
        </div>
        <div class="col-md-3 text-md-end">
            <small class="text-muted d-block">Use your Blackbuck Share password to sign in.</small>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Embedded Blackbuck Dashboard (if allowed by browser/headers) -->
    <div class="col-lg-8">
        <div class="card p-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h6 class="fw-bold mb-0">Blackbuck GPS View</h6>
                <a href="<?= e(BLACKBUCK_SHARE_URL) ?>" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary">
                    Open Full Screen
                </a>
            </div>
            <div class="ratio ratio-16x9 border rounded overflow-hidden bg-light">
                <iframe src="<?= e(BLACKBUCK_SHARE_URL) ?>" title="Blackbuck GPS Dashboard" loading="lazy"></iframe>
            </div>
            <small class="text-muted mt-2">
                <i class="bi bi-info-circle me-1"></i>
                If the preview above appears blank (blocked by Blackbuck security headers), click <strong>Open Blackbuck GPS Dashboard</strong> above to view it in a new tab.
            </small>
        </div>
    </div>

    <!-- Linked Lorries -->
    <div class="col-lg-4">
        <div class="card p-3 h-100">
            <h6 class="fw-bold mb-3">Fleet GPS Status</h6>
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
                            <small class="text-muted"><?= e($tr['model']) ?> | ID: <?= $tr['blackbuck_device_id'] ? e($tr['blackbuck_device_id']) : 'N/A' ?></small>
                        </div>
                        <span class="badge bg-<?= $badge ?> text-uppercase"><?= e(str_replace('_', ' ', $tr['status'])) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<script>
function copyText(inputId, btn) {
    const el = document.getElementById(inputId);
    el.select();
    navigator.clipboard.writeText(el.value);
    const orig = btn.innerHTML;
    btn.innerHTML = '<i class="bi bi-check"></i> Copied';
    setTimeout(() => { btn.innerHTML = orig; }, 1500);
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

