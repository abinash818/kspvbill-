<?php
require_once __DIR__ . '/includes/auth.php';

if (isLoggedIn()) {
    $role = $_SESSION['user_role'] ?? 'driver';
    header('Location: ' . ($role === 'driver' ? 'driver_trips.php' : 'index.php'));
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $login = trim($_POST['login'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($login === '' || $password === '') {
        $error = 'Please enter phone/email and password.';
    } else {
        $pdo = getDB();
        $stmt = $pdo->prepare('SELECT id, name, password_hash, role, is_active FROM kspv_users WHERE (phone = ? OR email = ?) LIMIT 1');
        $stmt->execute([$login, $login]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password_hash'])) {
            if ((int)$user['is_active'] !== 1) {
                $error = 'Your account is deactivated. Contact Admin.';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int)$user['id'];
                $_SESSION['user_name'] = $user['name'];
                $_SESSION['user_role'] = $user['role'];

                header('Location: ' . ($user['role'] === 'driver' ? 'driver_trips.php' : 'index.php'));
                exit;
            }
        } else {
            $error = 'Invalid credentials.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login — <?= e(APP_NAME) ?></title>
    <link rel="icon" type="image/jpeg" href="assets/logo.jpg">
    <link rel="apple-touch-icon" href="assets/logo.jpg">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <style>
        body {
            background: #F7F6F2;
            font-family: 'Plus Jakarta Sans', 'Segoe UI', system-ui, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
        }
        @keyframes popIn {
            from { opacity: 0; transform: translateY(16px) scale(0.98); }
            to   { opacity: 1; transform: translateY(0) scale(1); }
        }
        .login-card {
            background: #FFFFFF;
            border: 1px solid #E8E5DC;
            border-radius: 20px;
            box-shadow: 0 20px 50px rgba(24, 24, 27, 0.06);
            animation: popIn 0.4s cubic-bezier(0.22, 1, 0.36, 1);
        }
        .brand-bars { display: inline-flex; gap: 4px; }
        .brand-bars span {
            display: block; width: 8px; height: 28px;
            background: #F97316; border-radius: 3px; transform: skewX(-18deg);
        }
        .btn-orange {
            background: #F97316; border-color: #F97316; color: #fff;
            border-radius: 12px; transition: all 0.2s ease;
            box-shadow: 0 6px 18px rgba(249, 115, 22, 0.28);
        }
        .btn-orange:hover {
            background: #EA580C; border-color: #EA580C; color: #fff;
            transform: translateY(-1px);
        }
        .form-control {
            border-color: #E8E5DC; border-radius: 10px; padding: 10px 14px;
        }
        .form-control:focus {
            border-color: #F97316; box-shadow: 0 0 0 3px rgba(249, 115, 22, 0.15);
        }
    </style>
</head>
<body>
<div class="container">
    <div class="row justify-content-center">
        <div class="col-md-5 col-lg-4">
            <div class="login-card p-4 p-md-5">
                <div class="text-center mb-4">
                    <div class="mb-3">
                        <img src="assets/logo.jpg" alt="<?= e(APP_NAME) ?>" style="height: 72px; width: 72px; object-fit: cover; border-radius: 16px; border: 1px solid #E8E5DC; box-shadow: 0 6px 18px rgba(0,0,0,0.08);">
                    </div>
                    <h4 class="fw-bold mb-1"><?= e(APP_NAME) ?></h4>
                    <p class="text-muted small mb-0">Transport Billing & Fleet Portal</p>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger py-2 small rounded-3"><?= e($error) ?></div>
                <?php endif; ?>

                <form method="POST">
                    <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                    <div class="mb-3">
                        <label class="form-label small fw-semibold">Phone Number or Email</label>
                        <input type="text" name="login" class="form-control" placeholder="e.g. 9999999999" required autofocus>
                    </div>
                    <div class="mb-4">
                        <label class="form-label small fw-semibold">Password</label>
                        <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                    </div>
                    <button type="submit" class="btn btn-orange w-100 fw-bold py-2">
                        <i class="bi bi-box-arrow-in-right me-1"></i> Sign In
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
</body>
</html>
