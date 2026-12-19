<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();

function mapDocToExpenseCategory(string $docType): string
{
    return match ($docType) {
        'insurance' => 'insurance',
        'pollution' => 'pollution',
        'fc_permit' => 'fc_permit',
        'road_tax'  => 'road_tax',
        'emi'       => 'emi',
        'service'   => 'maintenance',
        default     => 'other',
    };
}

function docTypeLabel(string $docType): string
{
    return match ($docType) {
        'insurance' => 'Insurance',
        'pollution' => 'Pollution (PUC)',
        'fc_permit' => 'FC / Permit',
        'road_tax'  => 'Road Tax',
        'emi'       => 'Lorry EMI',
        'service'   => 'Service / Maintenance',
        default     => 'Other',
    };
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'add') {
        $truckId      = (int)($_POST['truck_id'] ?? 0);
        $docType      = $_POST['doc_type'] ?? 'insurance';
        $title        = trim($_POST['title'] ?? '');
        $dueDate      = $_POST['due_date'] ?? '';
        $remindBefore = max(1, (int)($_POST['remind_days_before'] ?? 15));
        $paidAmount   = (float)($_POST['last_paid_amount'] ?? 0);
        $recordExp    = isset($_POST['record_expense']) && $paidAmount > 0;

        if ($truckId > 0 && $dueDate !== '') {
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO kspv_truck_reminders (truck_id, doc_type, title, due_date, last_paid_amount, remind_days_before)
                VALUES (?, ?, ?, ?, ?, ?)
            ");
            $stmt->execute([$truckId, $docType, $title ?: docTypeLabel($docType), $dueDate, $paidAmount, $remindBefore]);

            if ($recordExp) {
                $cat = mapDocToExpenseCategory($docType);
                $note = ($title ?: docTypeLabel($docType)) . ' (Due: ' . $dueDate . ')';
                $expStmt = $pdo->prepare("
                    INSERT INTO kspv_expenses (truck_id, trip_id, category, amount, notes, expense_date, created_by)
                    VALUES (?, NULL, ?, ?, ?, CURDATE(), ?)
                ");
                $expStmt->execute([$truckId, $cat, $paidAmount, $note, (int)$_SESSION['user_id']]);
            }
            $pdo->commit();
            setFlash('success', 'Lorry reminder added' . ($recordExp ? ' and expense recorded.' : '.'));
        }
    } elseif ($action === 'renew') {
        $remId      = (int)($_POST['reminder_id'] ?? 0);
        $newDueDate = $_POST['new_due_date'] ?? '';
        $paidAmount = (float)($_POST['paid_amount'] ?? 0);
        $paidDate   = $_POST['paid_date'] ?? date('Y-m-d');
        $notes      = trim($_POST['notes'] ?? '');

        $stmt = $pdo->prepare('SELECT * FROM kspv_truck_reminders WHERE id = ?');
        $stmt->execute([$remId]);
        $rem = $stmt->fetch();

        if ($rem && $newDueDate !== '') {
            $pdo->beginTransaction();
            $upd = $pdo->prepare('UPDATE kspv_truck_reminders SET due_date = ?, last_paid_amount = ?, status = "active" WHERE id = ?');
            $upd->execute([$newDueDate, $paidAmount > 0 ? $paidAmount : $rem['last_paid_amount'], $remId]);

            if ($paidAmount > 0) {
                $cat = mapDocToExpenseCategory($rem['doc_type']);
                $expNote = ($rem['title'] ?: docTypeLabel($rem['doc_type'])) . ' Renewal' . ($notes ? " - {$notes}" : '') . " (Next Due: {$newDueDate})";
                $expStmt = $pdo->prepare("
                    INSERT INTO kspv_expenses (truck_id, trip_id, category, amount, notes, expense_date, created_by)
                    VALUES (?, NULL, ?, ?, ?, ?, ?)
                ");
                $expStmt->execute([(int)$rem['truck_id'], $cat, $paidAmount, $expNote, $paidDate, (int)$_SESSION['user_id']]);
            }
            $pdo->commit();
            setFlash('success', 'Reminder renewed' . ($paidAmount > 0 ? ' and expense added to Lorry account.' : '.'));
        }
    } elseif ($action === 'delete') {
        $remId = (int)($_POST['reminder_id'] ?? 0);
        $pdo->prepare('DELETE FROM kspv_truck_reminders WHERE id = ?')->execute([$remId]);
        setFlash('success', 'Reminder deleted.');
    }

    header('Location: reminders.php');
    exit;
}

$trucks = $pdo->query('SELECT id, lorry_number FROM kspv_trucks ORDER BY lorry_number')->fetchAll();
$reminders = $pdo->query("
    SELECT r.*, t.lorry_number, DATEDIFF(r.due_date, CURDATE()) AS days_left
    FROM kspv_truck_reminders r
    JOIN kspv_trucks t ON t.id = r.truck_id
    WHERE r.status = 'active'
    ORDER BY r.due_date ASC
")->fetchAll();

$overdueCount = 0;
$dueSoonCount = 0;
foreach ($reminders as $r) {
    $days = (int)$r['days_left'];
    if ($days < 0) {
        $overdueCount++;
    } elseif ($days <= (int)$r['remind_days_before']) {
        $dueSoonCount++;
    }
}

$docSpend = (float)$pdo->query("
    SELECT COALESCE(SUM(amount), 0)
    FROM kspv_expenses
    WHERE category IN ('insurance', 'pollution', 'fc_permit', 'road_tax', 'maintenance', 'emi')
")->fetchColumn();

$pageTitle = 'Lorry Reminders & Document Costs';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
    <div>
        <h3 class="fw-bold mb-0"><i class="bi bi-bell-fill text-warning me-2"></i>Lorry Reminders & Document Costs</h3>
        <small class="text-muted">Insurance, Pollution (PUC), FC, Permit, Road Tax & Service Due Tracking</small>
    </div>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addReminderModal">
        <i class="bi bi-plus-lg me-1"></i> Add Reminder
    </button>
</div>

<!-- Summary Cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card p-3 kpi-card" style="border-left-color: #ef4444;">
            <div class="text-muted small fw-semibold">Overdue / Expired</div>
            <div class="fs-2 fw-bold text-danger mt-1"><?= $overdueCount ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card p-3 kpi-card" style="border-left-color: #f59e0b;">
            <div class="text-muted small fw-semibold">Due Soon</div>
            <div class="fs-2 fw-bold text-warning mt-1"><?= $dueSoonCount ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card p-3 kpi-card">
            <div class="text-muted small fw-semibold">Active Reminders</div>
            <div class="fs-2 fw-bold mt-1"><?= count($reminders) ?></div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card p-3 kpi-card" style="border-left-color: #6366f1;">
            <div class="text-muted small fw-semibold">Total Doc & Maint. Spend</div>
            <div class="fs-2 fw-bold text-primary mt-1"><?= formatINR($docSpend) ?></div>
        </div>
    </div>
</div>

<!-- Reminders Table -->
<div class="card p-3">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>Lorry</th>
                    <th>Document / Service</th>
                    <th>Due Date</th>
                    <th>Status</th>
                    <th class="text-end">Last Paid</th>
                    <th>Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($reminders)): ?>
                    <tr>
                        <td colspan="6" class="text-center text-muted py-4">
                            No reminders added yet. Click <strong>+ Add Reminder</strong> to track Insurance, Pollution (PUC), FC, or Tax due dates.
                        </td>
                    </tr>
                <?php endif; ?>
                <?php foreach ($reminders as $r): ?>
                    <?php
                    $days = (int)$r['days_left'];
                    if ($days < 0) {
                        $statusBadge = '<span class="badge bg-danger">Overdue by ' . abs($days) . ' days</span>';
                    } elseif ($days === 0) {
                        $statusBadge = '<span class="badge bg-danger">Due Today!</span>';
                    } elseif ($days <= (int)$r['remind_days_before']) {
                        $statusBadge = '<span class="badge bg-warning text-dark">Due in ' . $days . ' days</span>';
                    } else {
                        $statusBadge = '<span class="badge bg-success">Valid (' . $days . ' days left)</span>';
                    }
                    ?>
                    <tr>
                        <td class="fw-bold"><?= e($r['lorry_number']) ?></td>
                        <td>
                            <div class="fw-semibold"><?= e(docTypeLabel($r['doc_type'])) ?></div>
                            <small class="text-muted"><?= e($r['title']) ?></small>
                        </td>
                        <td class="fw-semibold"><?= e($r['due_date']) ?></td>
                        <td><?= $statusBadge ?></td>
                        <td class="text-end fw-semibold"><?= formatINR((float)$r['last_paid_amount']) ?></td>
                        <td>
                            <div class="d-flex gap-1">
                                <button type="button" class="btn btn-sm btn-outline-success"
                                        onclick="openRenewModal(<?= (int)$r['id'] ?>, '<?= e($r['lorry_number']) ?>', '<?= e(docTypeLabel($r['doc_type'])) ?>', '<?= e($r['due_date']) ?>', '<?= e($r['doc_type']) ?>')">
                                    <i class="bi bi-arrow-repeat me-1"></i>Renew & Expense
                                </button>
                                <form method="POST" onsubmit="return confirm('Delete this reminder?');" class="d-inline">
                                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="reminder_id" value="<?= (int)$r['id'] ?>">
                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- Add Reminder Modal -->
<div class="modal fade" id="addReminderModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="add">
            <div class="modal-header">
                <h5 class="modal-title">Add Lorry Document / Service Reminder</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label">Lorry *</label>
                    <select name="truck_id" class="form-select" required>
                        <?php foreach ($trucks as $tr): ?>
                            <option value="<?= (int)$tr['id'] ?>"><?= e($tr['lorry_number']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Document / Type *</label>
                        <select name="doc_type" class="form-select" required>
                            <option value="insurance">Insurance</option>
                            <option value="pollution">Pollution (PUC)</option>
                            <option value="fc_permit">FC / Permit</option>
                            <option value="road_tax">Road Tax</option>
                            <option value="emi">Lorry EMI (Monthly)</option>
                            <option value="service">Service / Maintenance</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Due / Expiry Date *</label>
                        <input type="date" name="due_date" class="form-control" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Description / Policy Info</label>
                    <input type="text" name="title" class="form-control" placeholder="e.g. Comprehensive Insurance / National Permit">
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Remind Before (Days)</label>
                        <select name="remind_days_before" class="form-select">
                            <option value="7">7 Days Before</option>
                            <option value="15" selected>15 Days Before</option>
                            <option value="30">30 Days Before</option>
                        </select>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Amount Paid Now (₹)</label>
                        <input type="number" step="0.01" name="last_paid_amount" class="form-control" value="0.00">
                    </div>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="record_expense" id="recExpCheck" checked>
                    <label class="form-check-label small" for="recExpCheck">
                        Also record "Amount Paid Now" as a Lorry Expense
                    </label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Reminder</button>
            </div>
        </form>
    </div>
</div>

<!-- Renew & Record Expense Modal -->
<div class="modal fade" id="renewModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="renew">
            <input type="hidden" name="reminder_id" id="renewRemId">
            <div class="modal-header">
                <h5 class="modal-title">Renew & Record Expense</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-light border small mb-3">
                    <strong id="renewLorry"></strong> — <span id="renewDoc"></span>
                </div>
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label">New Expiry / Due Date *</label>
                        <input type="date" name="new_due_date" id="renewNewDate" class="form-control" required>
                    </div>
                    <div class="col-md-6 mb-3">
                        <label class="form-label">Payment Date *</label>
                        <input type="date" name="paid_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label">Renewal Cost / Expense (₹) *</label>
                    <input type="number" step="0.01" name="paid_amount" class="form-control fw-bold" placeholder="e.g. 32000" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">Notes (Optional)</label>
                    <input type="text" name="notes" class="form-control" placeholder="e.g. Agent / Policy No">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-success">Update Due Date & Add Expense</button>
            </div>
        </form>
    </div>
</div>

<script>
function openRenewModal(id, lorry, doc, oldDate, docType) {
    document.getElementById('renewRemId').value = id;
    document.getElementById('renewLorry').textContent = lorry;
    document.getElementById('renewDoc').textContent = doc;
    // Suggest +1 month for Lorry EMI, +1 year for annual documents
    const d = new Date(oldDate);
    if (!isNaN(d.getTime())) {
        if (docType === 'emi') {
            d.setMonth(d.getMonth() + 1);
        } else {
            d.setFullYear(d.getFullYear() + 1);
        }
        document.getElementById('renewNewDate').value = d.toISOString().split('T')[0];
    }
    new bootstrap.Modal(document.getElementById('renewModal')).show();
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

