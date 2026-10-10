<?php
require __DIR__ . '/lib/bootstrap.php';
send_security_headers();

if (current_admin() !== null) {
    redirect('dashboard.php');
}

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $expectedUser = env_required('ADMIN_USERNAME');
    $expectedPass = env_required('ADMIN_PASSWORD');

    // Bandingkan hash agar panjang & waktu pembandingan tidak membocorkan informasi.
    $userOk = hash_equals(hash('sha256', $expectedUser), hash('sha256', $username));
    $passOk = hash_equals(hash('sha256', $expectedPass), hash('sha256', $password));

    if ($userOk && $passOk) {
        issue_session($expectedUser);
        redirect('dashboard.php');
    }

    usleep(800000); // jeda kecil untuk memperlambat percobaan tebak password
    $error = 'Username atau password salah.';
}
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Masuk Admin - Ulanganku</title>
  <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/admin.css">
</head>
<body>
  <div class="auth-page">
    <div class="auth-card">
      <div class="brand-lockup">
        <span class="brand-mark" aria-hidden="true"><span></span><span></span><span></span></span>
        <span class="brand-name">Ulanganku</span><span class="admin-badge">Admin</span>
      </div>
      <h1>Masuk ke panel admin</h1>
      <p>Halaman ini khusus admin. Masukkan username dan password admin.</p>

      <?php if ($error !== null): ?>
        <div class="notice notice-danger" role="alert">
          <?= icon('alert', 16) ?>
          <span><?= e($error) ?></span>
        </div>
      <?php endif; ?>

      <form method="post" action="login.php" class="login-form" autocomplete="off">
        <label class="field">
          <span>Username</span>
          <input class="plain-input" type="text" name="username" required autocomplete="username" maxlength="100">
        </label>
        <label class="field">
          <span>Password</span>
          <input class="plain-input" type="password" name="password" required autocomplete="current-password" maxlength="200">
        </label>
        <button class="btn btn-primary btn-lg btn-block" type="submit">
          <?= icon('lock', 18) ?> Masuk
        </button>
      </form>

      <div class="auth-note">
        <?= icon('shield', 16) ?>
        <span>Sesi berakhir otomatis setelah 8 jam tidak aktif.</span>
      </div>
    </div>
  </div>
</body>
</html>
