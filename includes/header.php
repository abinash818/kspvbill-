<?php
$user = currentUser();
$currentPage = basename($_SERVER['PHP_SELF']);
$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle ?? APP_NAME) ?> — <?= e(APP_NAME) ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body { background-color: #f4f6f9; font-family: 'Segoe UI', system-ui, -apple-system, sans-serif; }
        .sidebar { min-height: 100vh; background: #1e293b; color: #fff; }
        .sidebar .nav-link { color: #cbd5e1; border-radius: 8px; margin-bottom: 4px; padding: 10px 14px; font-weight: 500; }
        .sidebar .nav-link:hover, .sidebar .nav-link.active { background: #3b82f6; color: #fff; }
        .sidebar .nav-link i { margin-right: 8px; }
        .card { border: none; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.04); }
        .kpi-card { border-left: 4px solid #3b82f6; }
        @media print {
            @page { size: A4 portrait; margin: 8mm; }
            .no-print { display: none !important; }
            body { background: #fff !important; font-size: 11px !important; }
            .container-fluid, .row { margin: 0 !important; padding: 0 !important; }
            .main-content { width: 100% !important; max-width: 100% !important; flex: 0 0 100% !important; margin: 0 !important; padding: 0 !important; }
            .card { box-shadow: none !important; border: 1px solid #cbd5e1 !important; border-radius: 6px !important; padding: 8px 10px !important; break-inside: avoid; }
            .print-grid-4 { display: grid !important; grid-template-columns: repeat(4, 1fr) !important; gap: 8px !important; margin-bottom: 8px !important; }
            .print-grid-4 > div { width: 100% !important; max-width: 100% !important; padding: 0 !important; }
            .print-grid-2 { display: grid !important; grid-template-columns: 1fr 1fr !important; gap: 8px !important; }
            .print-grid-2 > div { width: 100% !important; max-width: 100% !important; padding: 0 !important; }
            .print-span-2 { grid-column: span 2 !important; }
            .fs-3 { font-size: 15px !important; }
            h3 { font-size: 16px !important; margin-bottom: 6px !important; }
            h6 { font-size: 12px !important; margin-bottom: 4px !important; }
            .table > :not(caption) > * > * { padding: 3px 6px !important; font-size: 10.5px !important; }
            .mb-4 { margin-bottom: 8px !important; }
            .mb-3 { margin-bottom: 4px !important; }
        }
    </style>
</head>
<body>
<div class="container-fluid">
    <div class="row">
        <!-- Sidebar -->
        <nav class="col-md-3 col-lg-2 d-md-block sidebar collapse p-3 no-print" id="sidebarMenu">
            <div class="d-flex align-items-center mb-4 px-2">
                <i class="bi bi-truck fs-3 text-primary me-2"></i>
                <div>
                    <div class="fw-bold fs-6"><?= e(APP_NAME) ?></div>
                    <small class="text-secondary text-uppercase"><?= e($user['role']) ?></small>
                </div>
            </div>
            <ul class="nav flex-column">
                <?php if (in_array($user['role'], ['admin', 'manager'], true)): ?>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php">
                            <i class="bi bi-speedometer2"></i> Dashboard
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'trip_sheet.php' ? 'active' : '' ?>" href="trip_sheet.php">
                            <i class="bi bi-journal-text"></i> Trip Sheet Entry
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'live_gps.php' ? 'active' : '' ?>" href="live_gps.php">
                            <i class="bi bi-geo-alt-fill"></i> Live GPS (Blackbuck)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= in_array($currentPage, ['trips.php', 'bill.php'], true) ? 'active' : '' ?>" href="trips.php">
                            <i class="bi bi-receipt"></i> Trips & Billing
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'trucks.php' ? 'active' : '' ?>" href="trucks.php">
                            <i class="bi bi-truck-front"></i> Lorries (Trucks)
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'reminders.php' ? 'active' : '' ?>" href="reminders.php">
                            <i class="bi bi-bell-fill"></i> Lorry Reminders
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'customers.php' ? 'active' : '' ?>" href="customers.php">
                            <i class="bi bi-building"></i> Customers
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'expenses.php' ? 'active' : '' ?>" href="expenses.php">
                            <i class="bi bi-fuel-pump"></i> Expenses
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>" href="reports.php">
                            <i class="bi bi-bar-chart-line"></i> Company Reports
                        </a>
                    </li>
                    <?php if ($user['role'] === 'admin'): ?>
                        <li class="nav-item">
                            <a class="nav-link <?= $currentPage === 'users.php' ? 'active' : '' ?>" href="users.php">
                                <i class="bi bi-people"></i> Drivers & Staff
                            </a>
                        </li>
                    <?php endif; ?>
                <?php else: ?>
                    <!-- Driver-only menu: Billing & Reports hidden -->
                    <li class="nav-item">
                        <a class="nav-link <?= $currentPage === 'driver_trips.php' ? 'active' : '' ?>" href="driver_trips.php">
                            <i class="bi bi-signpost-split"></i> My Trips
                        </a>
                    </li>
                <?php endif; ?>
                <li class="nav-item mt-4 pt-3 border-top border-secondary">
                    <a class="nav-link text-danger" href="logout.php">
                        <i class="bi bi-box-arrow-right"></i> Logout (<?= e($user['name']) ?>)
                    </a>
                </li>
            </ul>
        </nav>

        <!-- Main Content -->
        <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 py-4 main-content">
            <!-- Mobile Header Toggle -->
            <div class="d-flex justify-content-between align-items-center d-md-none mb-3 no-print">
                <span class="fw-bold fs-5"><i class="bi bi-truck text-primary"></i> <?= e(APP_NAME) ?></span>
                <button class="btn btn-dark btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#sidebarMenu">
                    <i class="bi bi-list fs-4"></i>
                </button>
            </div>

            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show no-print" role="alert">
                    <?= e($flash['message']) ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
            <?php endif; ?>

