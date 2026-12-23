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
    <link rel="icon" type="image/jpeg" href="assets/logo.jpg">
    <link rel="apple-touch-icon" href="assets/logo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        :root {
            --bg-cream: #F7F6F2;
            --surface: #FFFFFF;
            --border-warm: #E8E5DC;
            --text-dark: #18181B;
            --text-muted: #71717A;
            --accent: #F97316;
            --accent-hover: #EA580C;
            --accent-soft: #FFF1E6;
        }

        body {
            background-color: var(--bg-cream);
            color: var(--text-dark);
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
            -webkit-font-smoothing: antialiased;
        }

        /* Top Navigation Bar (Ref Image Style) */
        .top-navbar {
            background: rgba(255, 255, 255, 0.92);
            backdrop-filter: blur(10px);
            border-bottom: 1px solid var(--border-warm);
            padding: 10px 0;
            position: sticky;
            top: 0;
            z-index: 1030;
        }

        .brand-logo {
            display: inline-flex;
            align-items: center;
            gap: 10px;
            text-decoration: none;
            color: var(--text-dark);
            font-weight: 800;
            font-size: 1.05rem;
            letter-spacing: -0.02em;
        }

        .brand-bars {
            display: inline-flex;
            gap: 3px;
        }
        .brand-bars span {
            display: block;
            width: 6px;
            height: 20px;
            background: var(--accent);
            border-radius: 2px;
            transform: skewX(-18deg);
            transition: transform 0.25s ease;
        }
        .brand-logo:hover .brand-bars span {
            transform: skewX(-18deg) scaleY(1.1);
        }

        .nav-pill-link {
            color: var(--text-muted);
            font-weight: 600;
            font-size: 0.875rem;
            padding: 8px 14px;
            border-radius: 999px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.22s cubic-bezier(0.4, 0, 0.2, 1);
            white-space: nowrap;
        }
        .nav-pill-link:hover {
            color: var(--text-dark);
            background: #F1EFE9;
        }
        .nav-pill-link.active {
            background: var(--accent-soft);
            color: var(--accent-hover);
            font-weight: 700;
        }

        /* Page Entrance Animation */
        @keyframes fadeSlideUp {
            from { opacity: 0; transform: translateY(10px); }
            to   { opacity: 1; transform: translateY(0); }
        }
        .main-content {
            animation: fadeSlideUp 0.35s cubic-bezier(0.22, 1, 0.36, 1);
        }

        /* Premium Cards & Hover Transitions */
        .card {
            background: var(--surface);
            border: 1px solid var(--border-warm);
            border-radius: 16px;
            box-shadow: 0 4px 20px rgba(24, 24, 27, 0.035);
            transition: transform 0.22s cubic-bezier(0.4, 0, 0.2, 1), box-shadow 0.22s ease, border-color 0.22s ease;
        }
        .card:hover {
            box-shadow: 0 10px 28px rgba(24, 24, 27, 0.06);
        }
        .kpi-card {
            border-left: 4px solid var(--accent) !important;
        }
        .kpi-card:hover {
            transform: translateY(-3px);
            border-color: var(--accent);
        }

        /* Primary Logistics Orange Buttons */
        .btn {
            border-radius: 10px;
            font-weight: 600;
            transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1);
        }
        .btn:active {
            transform: scale(0.97);
        }
        .btn-primary {
            background-color: var(--accent);
            border-color: var(--accent);
            color: #fff;
            box-shadow: 0 4px 12px rgba(249, 115, 22, 0.25);
        }
        .btn-primary:hover, .btn-primary:focus {
            background-color: var(--accent-hover);
            border-color: var(--accent-hover);
            box-shadow: 0 6px 16px rgba(234, 88, 12, 0.32);
            transform: translateY(-1px);
        }
        .btn-outline-primary {
            color: var(--accent-hover);
            border-color: #FED7AA;
            background: var(--accent-soft);
        }
        .btn-outline-primary:hover {
            background: var(--accent);
            border-color: var(--accent);
            color: #fff;
        }
        .text-primary { color: var(--accent-hover) !important; }

        /* Clean Tables */
        .table { --bs-table-hover-bg: #FAF9F6; }
        .table thead th {
            font-size: 0.78rem;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: var(--text-muted);
            font-weight: 700;
            border-bottom: 1px solid var(--border-warm);
            background-color: #FAF9F5 !important;
        }
        .table tbody tr {
            transition: background-color 0.18s ease;
        }

        /* Form Inputs */
        .form-control, .form-select {
            border-color: var(--border-warm);
            border-radius: 10px;
            transition: border-color 0.2s ease, box-shadow 0.2s ease;
        }
        .form-control:focus, .form-select:focus {
            border-color: var(--accent);
            box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.15);
        }

        /* Soft Pill Badges */
        .badge {
            border-radius: 999px;
            padding: 5px 10px;
            font-weight: 600;
            letter-spacing: 0.01em;
        }

        /* Modal Smoothness */
        .modal-content {
            border: 1px solid var(--border-warm);
            border-radius: 18px;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.12);
        }

        @media print {
            @page { size: A4 portrait; margin: 8mm; }
            .no-print { display: none !important; }
            body { background: #fff !important; font-size: 11px !important; }
            .container-fluid, .container-xxl, .row { margin: 0 !important; padding: 0 !important; max-width: 100% !important; }
            .main-content { width: 100% !important; max-width: 100% !important; margin: 0 !important; padding: 0 !important; animation: none !important; }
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

<!-- Top Navigation Bar -->
<header class="top-navbar no-print">
    <div class="container-xxl d-flex flex-wrap align-items-center justify-content-between gap-2 px-3 px-lg-4">
        <a href="<?= in_array($user['role'], ['admin', 'manager'], true) ? 'index.php' : 'driver_trips.php' ?>" class="brand-logo">
            <img src="assets/logo.jpg" alt="<?= e(APP_NAME) ?>" style="height: 36px; width: 36px; object-fit: cover; border-radius: 10px; border: 1px solid var(--border-warm);">
            <span><?= e(APP_NAME) ?></span>
        </a>

        <button class="btn btn-light btn-sm d-lg-none border" type="button" data-bs-toggle="collapse" data-bs-target="#topNavLinks">
            <i class="bi bi-list fs-5"></i>
        </button>

        <nav class="collapse d-lg-flex align-items-center gap-1 flex-wrap" id="topNavLinks">
            <?php if (in_array($user['role'], ['admin', 'manager'], true)): ?>
                <a class="nav-pill-link <?= $currentPage === 'index.php' ? 'active' : '' ?>" href="index.php">
                    <i class="bi bi-grid"></i> Dashboard
                </a>
                <a class="nav-pill-link <?= $currentPage === 'trip_sheet.php' ? 'active' : '' ?>" href="trip_sheet.php">
                    <i class="bi bi-journal-text"></i> Trip Sheet
                </a>
                <a class="nav-pill-link <?= $currentPage === 'live_gps.php' ? 'active' : '' ?>" href="live_gps.php">
                    <i class="bi bi-geo-alt"></i> Tracking
                </a>
                <a class="nav-pill-link <?= in_array($currentPage, ['trips.php', 'bill.php'], true) ? 'active' : '' ?>" href="trips.php">
                    <i class="bi bi-receipt"></i> Trips & Bills
                </a>
                <a class="nav-pill-link <?= $currentPage === 'trucks.php' ? 'active' : '' ?>" href="trucks.php">
                    <i class="bi bi-truck"></i> Lorries
                </a>
                <a class="nav-pill-link <?= $currentPage === 'reminders.php' ? 'active' : '' ?>" href="reminders.php">
                    <i class="bi bi-bell"></i> Reminders
                </a>
                <a class="nav-pill-link <?= $currentPage === 'customers.php' ? 'active' : '' ?>" href="customers.php">
                    <i class="bi bi-building"></i> Customers
                </a>
                <a class="nav-pill-link <?= $currentPage === 'expenses.php' ? 'active' : '' ?>" href="expenses.php">
                    <i class="bi bi-fuel-pump"></i> Expenses
                </a>
                <a class="nav-pill-link <?= $currentPage === 'reports.php' ? 'active' : '' ?>" href="reports.php">
                    <i class="bi bi-bar-chart"></i> Analytics
                </a>
                <?php if ($user['role'] === 'admin'): ?>
                    <a class="nav-pill-link <?= $currentPage === 'users.php' ? 'active' : '' ?>" href="users.php">
                        <i class="bi bi-people"></i> Staff
                    </a>
                <?php endif; ?>
            <?php else: ?>
                <a class="nav-pill-link <?= $currentPage === 'driver_trips.php' ? 'active' : '' ?>" href="driver_trips.php">
                    <i class="bi bi-signpost-split"></i> My Trips
                </a>
            <?php endif; ?>
            <a class="nav-pill-link text-danger d-lg-none" href="logout.php">
                <i class="bi bi-box-arrow-right"></i> Logout (<?= e($user['name']) ?>)
            </a>
        </nav>

        <div class="d-none d-lg-flex align-items-center gap-2">
            <span class="badge bg-light text-dark border px-3 py-2">
                <i class="bi bi-person-circle text-primary me-1"></i><?= e($user['name']) ?>
            </span>
            <a href="logout.php" class="btn btn-sm btn-outline-danger rounded-pill px-3" title="Logout">
                <i class="bi bi-box-arrow-right"></i>
            </a>
        </div>
    </div>
</header>

<main class="container-xxl px-3 px-lg-4 py-4 main-content">
    <?php if ($flash): ?>
        <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show border-0 shadow-sm no-print" role="alert" style="border-radius: 12px;">
            <?= e($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>
