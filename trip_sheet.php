<?php
require_once __DIR__ . '/includes/auth.php';
requireRole(['admin', 'manager']);

$pdo = getDB();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();

    $invoiceNo   = trim($_POST['invoice_number'] ?? '');
    $fromDate    = $_POST['from_date'] ?? date('Y-m-d');
    $toDate      = $_POST['to_date'] ?? date('Y-m-d');
    $truckId     = (int)($_POST['truck_id'] ?? 0);
    $customerId  = (int)($_POST['customer_id'] ?? 0);
    $driverName  = trim($_POST['driver_name'] ?? '');
    $driver2     = trim($_POST['driver2_name'] ?? '');
    $cleaner     = trim($_POST['cleaner_name'] ?? '');
    $startKm     = (float)($_POST['start_km'] ?? 0);
    $endKm       = (float)($_POST['end_km'] ?? 0);
    $totalKm     = $endKm > $startKm ? round($endKm - $startKm, 1) : 0;
    $advance     = (float)($_POST['advance_amount'] ?? 0);
    $gstPct      = (float)($_POST['gst_percent'] ?? 0);
    $tripStatus  = $_POST['trip_status'] ?? 'completed';

    // Load rows
    $loadDates   = $_POST['load_date'] ?? [];
    $fromPlaces  = $_POST['load_from'] ?? [];
    $toPlaces    = $_POST['load_to'] ?? [];
    $materials   = $_POST['load_material'] ?? [];
    $weights     = $_POST['load_weight'] ?? [];
    $freights    = $_POST['load_freight'] ?? [];
    $commissions = $_POST['load_commission'] ?? [];
    $loadings    = $_POST['load_loading'] ?? [];
    $unloadings  = $_POST['load_unloading'] ?? [];

    $totalFreight = 0.0;
    $totalWeight  = 0.0;
    $routeSummary = [];
    $matSummary   = [];
    $validLoads   = [];

    for ($i = 0; $i < count($fromPlaces); $i++) {
        $fp = trim($fromPlaces[$i] ?? '');
        $tp = trim($toPlaces[$i] ?? '');
        $mt = trim($materials[$i] ?? '');
        $wt = (float)($weights[$i] ?? 0);
        $fr = (float)($freights[$i] ?? 0);
        if ($fp === '' && $tp === '' && $fr <= 0) {
            continue;
        }
        $totalFreight += $fr;
        $totalWeight  += $wt;
        $routeSummary[] = "{$fp} → {$tp}";
        if ($mt !== '') {
            $matSummary[] = $mt . ($wt > 0 ? " ({$wt} MT)" : '');
        }
        $validLoads[] = [
            'date'       => !empty($loadDates[$i]) ? $loadDates[$i] : $fromDate,
            'from'       => $fp ?: '-',
            'to'         => $tp ?: '-',
            'material'   => $mt ?: 'Goods',
            'weight'     => $wt,
            'freight'    => $fr,
            'commission' => (float)($commissions[$i] ?? 0),
            'loading'    => (float)($loadings[$i] ?? 0),
            'unloading'  => (float)($unloadings[$i] ?? 0),
        ];
    }

    // Diesel rows
    $dieselDates   = $_POST['diesel_date'] ?? [];
    $dieselLitres  = $_POST['diesel_litres'] ?? [];
    $dieselAmounts = $_POST['diesel_amount'] ?? [];
    $totalLitres   = 0.0;
    $validDiesels  = [];
    for ($i = 0; $i < count($dieselAmounts); $i++) {
        $amt = (float)($dieselAmounts[$i] ?? 0);
        $ltr = (float)($dieselLitres[$i] ?? 0);
        if ($amt <= 0 && $ltr <= 0) {
            continue;
        }
        $totalLitres += $ltr;
        $validDiesels[] = [
            'date'   => !empty($dieselDates[$i]) ? $dieselDates[$i] : $toDate,
            'litres' => $ltr,
            'amount' => $amt,
        ];
    }

    if ($truckId <= 0 || $customerId <= 0 || $driverName === '' || empty($validLoads)) {
        setFlash('danger', 'Please select Lorry, Customer, enter Driver 1 name, and enter at least 1 Load row.');
        header('Location: trip_sheet.php');
        exit;
    }

    // Find existing driver by name or auto-create so temporary drivers work seamlessly
    $drvStmt = $pdo->prepare("SELECT id FROM kspv_users WHERE role = 'driver' AND LOWER(name) = LOWER(?) LIMIT 1");
    $drvStmt->execute([$driverName]);
    $driverId = (int)$drvStmt->fetchColumn();
    if ($driverId <= 0) {
        $tempPhone = 'DRV-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $tempHash  = password_hash('password', PASSWORD_BCRYPT);
        $pdo->prepare("INSERT INTO kspv_users (name, phone, password_hash, role, is_active) VALUES (?, ?, ?, 'driver', 1)")
            ->execute([$driverName, $tempPhone, $tempHash]);
        $driverId = (int)$pdo->lastInsertId();
    }

    $gstAmt    = round($totalFreight * ($gstPct / 100), 2);
    $totalAmt  = round($totalFreight + $gstAmt, 2);
    $balance   = max(0, round($totalAmt - $advance, 2));
    $payStatus = $balance <= 0 ? 'paid' : ($advance > 0 ? 'partial' : 'pending');

    $firstFrom = $validLoads[0]['from'];
    $lastTo    = $validLoads[count($validLoads) - 1]['to'];
    $matText   = implode(' + ', $matSummary) ?: 'Goods';
    $routeNote = implode(' | ', $routeSummary);
    $remarks   = "Sheet: {$fromDate} to {$toDate} | {$routeNote}" . ($driver2 ? " | Driver 2: {$driver2}" : '') . ($cleaner ? " | Cleaner: {$cleaner}" : '');

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            INSERT INTO kspv_trips (
                invoice_number, invoice_date, truck_id, driver_id, driver2_name, cleaner_name, customer_id,
                start_km, end_km, total_km, total_diesel_liters,
                from_place, to_place, material, packages, actual_weight_mt, charged_weight_mt,
                rate_per_mt, freight_amount, additional_charges, gst_percent, gst_amount,
                total_amount, advance_amount, balance_amount, payment_status, trip_status, remarks, started_at, ended_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, 0, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $invoiceNo, $toDate, $truckId, $driverId, $driver2 ?: null, $cleaner ?: null, $customerId,
            $startKm, $endKm, $totalKm, $totalLitres,
            $firstFrom, $lastTo, $matText, count($validLoads), $totalWeight, $totalWeight,
            $totalFreight, $gstPct, $gstAmt,
            $totalAmt, $advance, $balance, $payStatus, $tripStatus, $remarks,
            $fromDate . ' 08:00:00', $tripStatus === 'completed' ? ($toDate . ' 18:00:00') : null
        ]);
        $tripId = (int)$pdo->lastInsertId();

        // Save multi-leg loads
        $loadStmt = $pdo->prepare("
            INSERT INTO kspv_trip_loads (trip_id, load_date, from_place, to_place, material, weight_mt, freight_amount, commission, loading, unloading)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $expStmt = $pdo->prepare("
            INSERT INTO kspv_expenses (truck_id, trip_id, category, amount, notes, expense_date, created_by)
            VALUES (?, ?, ?, ?, ?, ?, ?)
        ");
        $userId = (int)$_SESSION['user_id'];

        foreach ($validLoads as $idx => $ld) {
            $loadStmt->execute([$tripId, $ld['date'], $ld['from'], $ld['to'], $ld['material'], $ld['weight'], $ld['freight'], $ld['commission'], $ld['loading'], $ld['unloading']]);
            $legNum = $idx + 1;
            if ($ld['commission'] > 0) {
                $expStmt->execute([$truckId, $tripId, 'commission', $ld['commission'], "Leg {$legNum} Commission ({$ld['from']}-{$ld['to']})", $ld['date'], $userId]);
            }
            if ($ld['loading'] > 0) {
                $expStmt->execute([$truckId, $tripId, 'loading', $ld['loading'], "Leg {$legNum} Loading (ஏற்றுக்கூலி)", $ld['date'], $userId]);
            }
            if ($ld['unloading'] > 0) {
                $expStmt->execute([$truckId, $tripId, 'unloading', $ld['unloading'], "Leg {$legNum} Unloading (இறக்குக்கூலி)", $ld['date'], $userId]);
            }
        }

        // Save diesel rows
        foreach ($validDiesels as $ds) {
            if ($ds['amount'] > 0) {
                $note = 'Diesel' . ($ds['litres'] > 0 ? " {$ds['litres']} L" : '');
                $expStmt->execute([$truckId, $tripId, 'diesel', $ds['amount'], $note, $ds['date'], $userId]);
            }
        }

        // Save fixed sheet expenses
        $fixedMap = [
            'exp_rto'          => ['rto', 'RTO செலவு'],
            'exp_pc'           => ['other', 'PC செலவு'],
            'exp_toll'         => ['toll', 'பாலம் / Toll செலவு'],
            'exp_naka'         => ['other', 'நாக்கா செலவு'],
            'exp_driver_beta'  => ['driver_beta', 'டிரைவர் படி (Driver Beta)'],
            'exp_cleaner_beta' => ['driver_beta', 'கிளீனர் படி (Cleaner Beta)'],
            'exp_bill_padi'    => ['other', 'பில்படி (Bill Padi)'],
        ];
        foreach ($fixedMap as $field => [$cat, $label]) {
            $val = (float)($_POST[$field] ?? 0);
            if ($val > 0) {
                $expStmt->execute([$truckId, $tripId, $cat, $val, $label, $toDate, $userId]);
            }
        }

        // Save other itemized expenses
        $otherNames   = $_POST['other_desc'] ?? [];
        $otherAmounts = $_POST['other_amount'] ?? [];
        for ($i = 0; $i < count($otherAmounts); $i++) {
            $amt  = (float)($otherAmounts[$i] ?? 0);
            $desc = trim($otherNames[$i] ?? '');
            if ($amt > 0) {
                $expStmt->execute([$truckId, $tripId, 'other', $amt, $desc ?: 'Other Expense', $toDate, $userId]);
            }
        }

        $newTruckStatus = $tripStatus === 'active' ? 'on_trip' : 'available';
        $pdo->prepare('UPDATE kspv_trucks SET status = ? WHERE id = ?')->execute([$newTruckStatus, $truckId]);

        $pdo->commit();
        setFlash('success', "Trip Sheet {$invoiceNo} saved! Invoice & expenses generated.");
        header("Location: bill.php?id={$tripId}");
        exit;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        setFlash('danger', 'Error saving Trip Sheet: ' . $e->getMessage());
        header('Location: trip_sheet.php');
        exit;
    }
}

$nextInv   = 'INV-' . date('Y') . '-' . str_pad((string)($pdo->query('SELECT COALESCE(MAX(id), 0) + 1 FROM kspv_trips')->fetchColumn()), 3, '0', STR_PAD_LEFT);
$trucks    = $pdo->query('SELECT id, lorry_number FROM kspv_trucks ORDER BY lorry_number')->fetchAll();
$customers = $pdo->query('SELECT id, name FROM kspv_customers ORDER BY name')->fetchAll();
$drivers   = $pdo->query("SELECT id, name FROM kspv_users WHERE role = 'driver' AND is_active = 1 ORDER BY name")->fetchAll();

$pageTitle = 'Trip Sheet Entry';
require_once __DIR__ . '/includes/header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
    <div>
        <h3 class="fw-bold mb-0"><i class="bi bi-journal-text text-primary me-2"></i>Trip Sheet Entry (1 நடை கணக்கு)</h3>
        <small class="text-muted">Enter your paper Trip Sheet in one screen — auto-saves Trip, Expenses & Customer Invoice</small>
    </div>
    <a href="trips.php" class="btn btn-outline-secondary btn-sm">View All Trips</a>
</div>

<form method="POST" id="tripSheetForm">
    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">

    <!-- 1. Header Details -->
    <div class="card p-3 mb-3">
        <div class="row g-2 small">
            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">Invoice # *</label>
                <input type="text" name="invoice_number" class="form-control form-control-sm fw-bold" value="<?= e($nextInv) ?>" required>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">வண்டி நெ (Lorry) *</label>
                <select name="truck_id" class="form-select form-select-sm" required>
                    <option value="">-- Select --</option>
                    <?php foreach ($trucks as $tr): ?>
                        <option value="<?= (int)$tr['id'] ?>"><?= e($tr['lorry_number']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold mb-1">Customer (வாடிக்கையாளர்) *</label>
                <select name="customer_id" class="form-select form-select-sm" required>
                    <option value="">-- Select Customer --</option>
                    <?php foreach ($customers as $c): ?>
                        <option value="<?= (int)$c['id'] ?>"><?= e($c['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">டிரைவர் 1 *</label>
                <input type="text" name="driver_name" list="driverSuggestions" class="form-control form-control-sm" placeholder="Type driver name" required>
                <datalist id="driverSuggestions">
                    <?php foreach ($drivers as $d): ?>
                        <option value="<?= e($d['name']) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div class="col-md-3">
                <label class="form-label fw-semibold mb-1">டிரைவர் 2 / கிளீனர்</label>
                <div class="input-group input-group-sm">
                    <input type="text" name="driver2_name" class="form-control" placeholder="Driver 2">
                    <input type="text" name="cleaner_name" class="form-control" placeholder="Cleaner">
                </div>
            </div>

            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">From Date</label>
                <input type="date" name="from_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">To Date (Bill Date)</label>
                <input type="date" name="to_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">ஆரம்ப கி.மீ (Start KM)</label>
                <input type="number" step="0.1" id="startKm" name="start_km" class="form-control form-control-sm" placeholder="2634" oninput="recalcAll()">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">முடிவு கி.மீ (End KM)</label>
                <input type="number" step="0.1" id="endKm" name="end_km" class="form-control form-control-sm" placeholder="0" oninput="recalcAll()">
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">மொத்த கி.மீ / Mileage</label>
                <div class="form-control form-control-sm bg-light fw-bold" id="kmDisplay">0 km | - km/L</div>
            </div>
            <div class="col-md-2">
                <label class="form-label fw-semibold mb-1">Trip Status</label>
                <select name="trip_status" class="form-select form-select-sm">
                    <option value="completed" selected>Completed</option>
                    <option value="active">Active (On Trip)</option>
                </select>
            </div>
        </div>
    </div>

    <!-- 2. Load / Freight Rows -->
    <div class="card p-3 mb-3">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="fw-bold mb-0">லோடு & வாடகை விவரம் (Loads & Package Freight)</h6>
            <button type="button" class="btn btn-sm btn-outline-primary" onclick="addLoadRow()">
                <i class="bi bi-plus-lg"></i> Add Load Row
            </button>
        </div>
        <div class="table-responsive">
            <table class="table table-bordered table-sm align-middle mb-0 small" id="loadsTable">
                <thead class="table-light">
                    <tr>
                        <th style="width:125px">தேதி</th>
                        <th>புறப்படுமிடம் (From) *</th>
                        <th>சேருமிடம் (To) *</th>
                        <th>லோடு (Material)</th>
                        <th style="width:80px">டன் (MT)</th>
                        <th style="width:120px">வாடகை (₹) *</th>
                        <th style="width:100px">கமிஷன்</th>
                        <th style="width:95px">ஏற்றுக்கூலி</th>
                        <th style="width:95px">இறக்குக்கூலி</th>
                        <th style="width:40px"></th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td><input type="date" name="load_date[]" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></td>
                        <td><input type="text" name="load_from[]" class="form-control form-control-sm" placeholder="e.g. Dharwad" required></td>
                        <td><input type="text" name="load_to[]" class="form-control form-control-sm" placeholder="e.g. Hoshiarpur" required></td>
                        <td><input type="text" name="load_material[]" class="form-control form-control-sm" placeholder="e.g. Bales"></td>
                        <td><input type="number" step="0.01" name="load_weight[]" class="form-control form-control-sm" placeholder="25"></td>
                        <td><input type="number" step="0.01" name="load_freight[]" class="form-control form-control-sm load-freight fw-bold" placeholder="142500" oninput="recalcAll()" required></td>
                        <td><input type="number" step="0.01" name="load_commission[]" class="form-control form-control-sm load-exp" placeholder="0" oninput="recalcAll()"></td>
                        <td><input type="number" step="0.01" name="load_loading[]" class="form-control form-control-sm load-exp" placeholder="0" oninput="recalcAll()"></td>
                        <td><input type="number" step="0.01" name="load_unloading[]" class="form-control form-control-sm load-exp" placeholder="0" oninput="recalcAll()"></td>
                        <td class="text-center"><button type="button" class="btn btn-sm text-danger p-0" onclick="removeRow(this)"><i class="bi bi-x-lg"></i></button></td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- 3. Diesel + Fixed Expenses + Other Expenses -->
    <div class="row g-3 mb-3">
        <!-- Left: Diesel Log -->
        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold mb-0">டீசல் கணக்கு (Diesel)</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addDieselRow()"><i class="bi bi-plus-lg"></i></button>
                </div>
                <table class="table table-bordered table-sm mb-2 small" id="dieselTable">
                    <thead class="table-light">
                        <tr><th>தேதி</th><th style="width:75px">லிட்டர்</th><th style="width:100px">ரூ (₹)</th><th style="width:30px"></th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><input type="date" name="diesel_date[]" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>"></td>
                            <td><input type="number" step="0.1" name="diesel_litres[]" class="form-control form-control-sm d-ltr" placeholder="0" oninput="recalcAll()"></td>
                            <td><input type="number" step="0.01" name="diesel_amount[]" class="form-control form-control-sm d-amt" placeholder="0" oninput="recalcAll()"></td>
                            <td class="text-center"><button type="button" class="btn btn-sm text-danger p-0" onclick="removeRow(this)"><i class="bi bi-x-lg"></i></button></td>
                        </tr>
                    </tbody>
                </table>
                <div class="small fw-bold text-end mt-auto">
                    Total Diesel: <span id="dieselTotalDisplay" class="text-danger">0 L / ₹0.00</span>
                </div>
            </div>
        </div>

        <!-- Middle: Direct Trip Expenses -->
        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <h6 class="fw-bold mb-2">மொத்த செலவுகள் (Fixed Expenses)</h6>
                <div class="row g-2 small">
                    <div class="col-6">
                        <label class="form-label mb-0">RTO செலவு</label>
                        <input type="number" step="0.01" name="exp_rto" class="form-control form-control-sm fixed-exp" value="0" oninput="recalcAll()">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-0">PC செலவு</label>
                        <input type="number" step="0.01" name="exp_pc" class="form-control form-control-sm fixed-exp" value="0" oninput="recalcAll()">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-0">பாலம் / Toll செலவு</label>
                        <input type="number" step="0.01" name="exp_toll" class="form-control form-control-sm fixed-exp" value="0" oninput="recalcAll()">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-0">நாக்கா செலவு</label>
                        <input type="number" step="0.01" name="exp_naka" class="form-control form-control-sm fixed-exp" value="0" oninput="recalcAll()">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-0">டிரைவர் படி (Beta)</label>
                        <input type="number" step="0.01" name="exp_driver_beta" class="form-control form-control-sm fixed-exp" value="0" oninput="recalcAll()">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-0">கிளீனர் படி</label>
                        <input type="number" step="0.01" name="exp_cleaner_beta" class="form-control form-control-sm fixed-exp" value="0" oninput="recalcAll()">
                    </div>
                    <div class="col-6">
                        <label class="form-label mb-0">பில்படி (Bill Padi)</label>
                        <input type="number" step="0.01" name="exp_bill_padi" class="form-control form-control-sm fixed-exp" value="0" oninput="recalcAll()">
                    </div>
                </div>
            </div>
        </div>

        <!-- Right: Other Itemized Expenses -->
        <div class="col-lg-4">
            <div class="card p-3 h-100">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold mb-0">இதர செலவு (Other Expenses)</h6>
                    <button type="button" class="btn btn-sm btn-outline-primary" onclick="addOtherRow()"><i class="bi bi-plus-lg"></i></button>
                </div>
                <table class="table table-bordered table-sm mb-2 small" id="otherTable">
                    <thead class="table-light">
                        <tr><th>விவரம் (Item)</th><th style="width:95px">ரூ (₹)</th><th style="width:30px"></th></tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td><input type="text" name="other_desc[]" class="form-control form-control-sm" placeholder="e.g. AdBlue / Tea"></td>
                            <td><input type="number" step="0.01" name="other_amount[]" class="form-control form-control-sm o-amt" placeholder="0" oninput="recalcAll()"></td>
                            <td class="text-center"><button type="button" class="btn btn-sm text-danger p-0" onclick="removeRow(this)"><i class="bi bi-x-lg"></i></button></td>
                        </tr>
                    </tbody>
                </table>
                <div class="small fw-bold text-end mt-auto">
                    Other Total: <span id="otherTotalDisplay" class="text-danger">₹0.00</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 4. Live Summary & Submit -->
    <div class="card p-3 bg-dark text-white">
        <div class="row align-items-center g-3">
            <div class="col-md-2">
                <div class="small text-secondary">மொத்த வரவு (Freight)</div>
                <div class="fs-5 fw-bold text-success" id="sumFreight">₹0.00</div>
            </div>
            <div class="col-md-2">
                <div class="small text-secondary">மொத்த செலவு (Expenses)</div>
                <div class="fs-5 fw-bold text-danger" id="sumExpenses">₹0.00</div>
            </div>
            <div class="col-md-2">
                <div class="small text-secondary">மீதி லாபம் (Net Profit)</div>
                <div class="fs-5 fw-bold text-info" id="sumProfit">₹0.00</div>
            </div>
            <div class="col-md-2">
                <label class="small text-secondary mb-0">GST (%)</label>
                <input type="number" step="0.01" id="gstPct" name="gst_percent" class="form-control form-control-sm" value="0" oninput="recalcAll()">
            </div>
            <div class="col-md-2">
                <label class="small text-secondary mb-0">Advance / பெற்றது (₹)</label>
                <input type="number" step="0.01" id="advAmt" name="advance_amount" class="form-control form-control-sm" value="0" oninput="recalcAll()">
                <div class="small text-warning mt-1">பாக்கி: <strong id="sumBalance">₹0.00</strong></div>
            </div>
            <div class="col-md-2 text-end">
                <button type="submit" class="btn btn-primary w-100 fw-bold py-2">
                    <i class="bi bi-check2-circle me-1"></i> Save & Invoice
                </button>
            </div>
        </div>
    </div>
</form>

<script>
function addLoadRow() {
    const tbody = document.querySelector('#loadsTable tbody');
    const tr = tbody.rows[0].cloneNode(true);
    tr.querySelectorAll('input').forEach(inp => {
        if (inp.type !== 'date') inp.value = '';
    });
    tbody.appendChild(tr);
}

function addDieselRow() {
    const tbody = document.querySelector('#dieselTable tbody');
    const tr = tbody.rows[0].cloneNode(true);
    tr.querySelectorAll('input').forEach(inp => {
        if (inp.type !== 'date') inp.value = '';
    });
    tbody.appendChild(tr);
}

function addOtherRow() {
    const tbody = document.querySelector('#otherTable tbody');
    const tr = tbody.rows[0].cloneNode(true);
    tr.querySelectorAll('input').forEach(inp => inp.value = '');
    tbody.appendChild(tr);
}

function removeRow(btn) {
    const tbody = btn.closest('tbody');
    if (tbody.rows.length > 1) {
        btn.closest('tr').remove();
        recalcAll();
    }
}

function fmt(n) {
    return '₹' + n.toLocaleString('en-IN', {minimumFractionDigits: 2, maximumFractionDigits: 2});
}

function recalcAll() {
    let freight = 0;
    document.querySelectorAll('.load-freight').forEach(el => freight += parseFloat(el.value) || 0);

    let loadExp = 0;
    document.querySelectorAll('.load-exp').forEach(el => loadExp += parseFloat(el.value) || 0);

    let dieselLtr = 0, dieselAmt = 0;
    document.querySelectorAll('.d-ltr').forEach(el => dieselLtr += parseFloat(el.value) || 0);
    document.querySelectorAll('.d-amt').forEach(el => dieselAmt += parseFloat(el.value) || 0);

    let fixedExp = 0;
    document.querySelectorAll('.fixed-exp').forEach(el => fixedExp += parseFloat(el.value) || 0);

    let otherAmt = 0;
    document.querySelectorAll('.o-amt').forEach(el => otherAmt += parseFloat(el.value) || 0);

    const totalExp = loadExp + dieselAmt + fixedExp + otherAmt;
    const gstPct = parseFloat(document.getElementById('gstPct').value) || 0;
    const totalWithGst = freight + (freight * gstPct / 100);
    const adv = parseFloat(document.getElementById('advAmt').value) || 0;
    const balance = Math.max(0, totalWithGst - adv);
    const profit = totalWithGst - totalExp;

    const sKm = parseFloat(document.getElementById('startKm').value) || 0;
    const eKm = parseFloat(document.getElementById('endKm').value) || 0;
    const tKm = eKm > sKm ? (eKm - sKm) : 0;
    const mileage = (tKm > 0 && dieselLtr > 0) ? (tKm / dieselLtr).toFixed(2) + ' km/L' : '- km/L';

    document.getElementById('kmDisplay').textContent = tKm.toFixed(1) + ' km | ' + mileage;
    document.getElementById('dieselTotalDisplay').textContent = dieselLtr.toFixed(1) + ' L / ' + fmt(dieselAmt);
    document.getElementById('otherTotalDisplay').textContent = fmt(otherAmt);
    document.getElementById('sumFreight').textContent = fmt(totalWithGst);
    document.getElementById('sumExpenses').textContent = fmt(totalExp);
    document.getElementById('sumProfit').textContent = fmt(profit);
    document.getElementById('sumBalance').textContent = fmt(balance);
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

