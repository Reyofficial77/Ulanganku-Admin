<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/discounts.php';

function ai_admin_database_help(?Throwable $error = null): string
{
    if (trim((string) getenv('AI_DATABASE_URL')) === '') {
        return 'AI_DATABASE_URL belum diatur. Tambahkan URL database AI yang sama dengan Ulanganku Work.';
    }
    return $error ? database_error_help($error, 'database AI', 'ai-schema.sql')
        : 'Database AI belum dapat diakses. Periksa log fungsi Admin untuk kode error query.';
}

if (!defined('ADMIN_DASHBOARD_SECTION') && $_SERVER['REQUEST_METHOD'] === 'GET') {
    redirect('/dashboard?section=ai');
}
send_security_headers();
$admin = require_admin();
$csrf = csrf_token();
$error = '';
$success = isset($_GET['saved']);

function save_topup_plan(): void
{
    $code = trim((string) ($_POST['code'] ?? ''));
    $price = trim((string) ($_POST['price_idr'] ?? ''));
    $enabled = isset($_POST['enabled']) ? 'true' : 'false';
    if (!preg_match('/^[a-z0-9_]{2,40}$/D', $code) || !preg_match('/^[1-9][0-9]{0,11}$/D', $price)) {
        throw new InvalidArgumentException('Paket dan harga harus valid. Harga memakai angka rupiah bulat.');
    }
    $rows = discount_db('UPDATE ai_topup_plans SET price_idr=$2::bigint,enabled=$3::boolean WHERE code=$1 RETURNING code',
        [$code, $price, $enabled]);
    if (!$rows) throw new InvalidArgumentException('Paket top up tidak ditemukan. Jalankan ai-schema.sql terlebih dahulu.');
}

function confirm_topup(string $admin): void
{
    $id = trim((string) ($_POST['order_id'] ?? ''));
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $id)) {
        throw new InvalidArgumentException('ID pesanan tidak valid.');
    }
    $rows = discount_db('SELECT ai_confirm_topup($1::uuid,$2) AS ok', [$id, $admin]);
    if (!in_array($rows[0]['ok'] ?? false, [true, 't', 'true', '1', 1], true)) {
        throw new InvalidArgumentException('Pesanan tidak ditemukan atau sudah diproses.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'save_plan') save_topup_plan();
        elseif ($action === 'confirm_order') confirm_topup($admin);
        else throw new InvalidArgumentException('Aksi tidak valid.');
        redirect('/dashboard?section=ai&saved=1');
    } catch (InvalidArgumentException $ex) {
        $error = $ex->getMessage();
    } catch (Throwable $ex) {
        error_log('AI admin update failed.');
        $error = ai_admin_database_help($ex);
    }
}

$plans = [];
$orders = [];
try {
    $plans = discount_db('SELECT code,label,credits,price_idr,enabled FROM ai_topup_plans ORDER BY credits');
    $orders = discount_db("SELECT id,email,plan_code,credits,price_idr,status,created_at,
      created_at + interval '30 minutes' AS expires_at FROM ai_topup_orders ORDER BY created_at DESC LIMIT 100");
} catch (Throwable $ex) {
    $error = $error ?: ai_admin_database_help($ex);
}
$orderCounts = ['active' => 0];
$activeSection = 'ai';
$pageTitle = 'AI & Kredit';
$showCreateAccess = false;
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>AI &amp; Kredit - Ulanganku Admin</title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml"><link rel="stylesheet" href="/assets/style.css"><link rel="stylesheet" href="/assets/admin.css"><link rel="stylesheet" href="/assets/discounts.css"></head><body>
<div class="app-shell">
<?php require __DIR__ . '/../lib/dashboard-sidebar.php'; ?>
<?php require __DIR__ . '/../lib/dashboard-topbar.php'; ?>
<div class="page-content discount-page">
<section class="welcome-row"><div><span class="eyebrow">ADMIN</span><h1>AI &amp; Kredit</h1><p>Atur harga paket top up dan verifikasi pesanan setelah pembayaran diterima.</p></div></section>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($success): ?><p class="success" role="status">Pengaturan atau pesanan berhasil diproses.</p><?php endif; ?>
<section class="panel"><h2>Paket top up kredit</h2><p>Isi harga yang sudah disetujui sebelum mengaktifkan paket. Paket nonaktif tidak ditampilkan kepada pengguna.</p>
<?php if (!$plans && !$error): ?><p>Belum ada paket top up. Jalankan <code>ai-schema.sql</code> pada database AI.</p><?php endif; ?>
<?php foreach ($plans as $plan): $enabled = in_array($plan['enabled'], [true,'t','true','1',1], true); ?>
<form method="post" action="/dashboard?section=ai" class="panel" style="margin-block:12px">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save_plan"><input type="hidden" name="code" value="<?= e($plan['code']) ?>">
<h3><?= e($plan['label']) ?> <small>(<?= e($plan['code']) ?>)</small></h3><p><?= e((string) $plan['credits']) ?> kredit</p>
<label class="field">Harga (Rp)<input class="plain-input" name="price_idr" type="number" min="1" step="1" required value="<?= e((string) ($plan['price_idr'] ?? '')) ?>"></label>
<label class="discount-check"><input type="checkbox" name="enabled" <?= $enabled ? 'checked' : '' ?>> Aktifkan paket</label>
<button class="btn btn-primary" type="submit">Simpan paket</button></form>
<?php endforeach; ?></section>
<section class="panel"><h2>Pesanan kredit terbaru</h2>
<?php if (!$orders && !$error): ?><p>Belum ada pesanan.</p><?php endif; ?>
<?php foreach ($orders as $order): $pending = $order['status'] === 'pending'; ?>
<article><strong><?= e($order['email']) ?></strong> · <?= e($order['plan_code']) ?> · <?= e((string) $order['credits']) ?> kredit · Rp<?= e((string) $order['price_idr']) ?> · <?= e($order['status']) ?>
<p>Kode: <code><?= e($order['id']) ?></code> · Dibuat <?= e((string) $order['created_at']) ?></p>
<?php if ($pending): ?><form method="post" action="/dashboard?section=ai"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="confirm_order"><input type="hidden" name="order_id" value="<?= e($order['id']) ?>"><button class="btn btn-primary" type="submit">Konfirmasi pembayaran diterima</button></form><?php endif; ?></article>
<?php endforeach; ?></section>
</div></main></div><script src="/assets/admin.js" defer></script></body></html>
