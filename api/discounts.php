<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/discounts.php';
send_security_headers();
$admin = require_admin();
$csrf = csrf_token();
$error = '';
$success = isset($_GET['saved']);
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    try {
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'save') save_discount($admin);
        elseif ($action === 'disable') disable_discount($admin);
        else throw new InvalidArgumentException('Aksi tidak valid.');
        redirect('/api/discounts.php?saved=1');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Discount update failed.');
        $error = 'Diskon gagal disimpan. Periksa konfigurasi database dan migrasi.';
    }
}
$rules = [];
$audit = [];
try {
    $rules = discount_db("SELECT plan_code,label,kind,amount,enabled,
      to_char(starts_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD\"T\"HH24:MI') AS starts_at,
      to_char(ends_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD\"T\"HH24:MI') AS ends_at
      FROM pro_discounts ORDER BY plan_code");
    $audit = discount_db("SELECT actor,plan_code,action,created_at FROM pro_discount_audit ORDER BY created_at DESC LIMIT 30");
} catch (Throwable $e) {
    $error = $error ?: 'Database diskon belum tersedia. Jalankan discount-schema.sql pada AI_DATABASE_URL.';
}
$byPlan = [];
foreach ($rules as $rule) $byPlan[$rule['plan_code']] = $rule;
$selected = (string) ($_GET['plan'] ?? 'all');
if (!isset(DISCOUNT_PLANS[$selected])) $selected = 'all';
$r = $byPlan[$selected] ?? [];
$enabled = in_array($r['enabled'] ?? false, [true, 't', 'true', '1', 1], true);
?>
<!doctype html>
<html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Diskon PRO - Ulanganku Admin</title>
<link rel="stylesheet" href="/assets/discounts.css"></head>
<body><main class="discount-shell">
<nav><a href="/dashboard">← Dashboard admin</a></nav>
<h1>Diskon PRO</h1>
<p>Atur diskon otomatis untuk paket Individual dan School. Diskon paket mengungguli diskon semua paket dan tidak digabungkan.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($success): ?><p class="success" role="status">Pengaturan diskon disimpan.</p><?php endif; ?>
<section><h2>Atur diskon</h2>
<form method="get"><label>Paket<select name="plan">
<?php foreach (DISCOUNT_PLANS as $code => $name): ?>
<option value="<?= e($code) ?>" <?= $selected === $code ? 'selected' : '' ?>><?= e($name) ?></option>
<?php endforeach; ?></select></label><button type="submit">Muat paket</button></form>
<form method="post">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save">
<input type="hidden" name="plan" value="<?= e($selected) ?>">
<h3><?= e(DISCOUNT_PLANS[$selected]) ?></h3>
<label>Nama promo<input name="label" maxlength="80" value="<?= e($r['label'] ?? '') ?>" placeholder="Promo akhir tahun"></label>
<label>Jenis<select name="kind"><option value="percent" <?= ($r['kind'] ?? '') !== 'fixed' ? 'selected' : '' ?>>Persentase (%)</option>
<option value="fixed" <?= ($r['kind'] ?? '') === 'fixed' ? 'selected' : '' ?>>Potongan rupiah</option></select></label>
<label>Besaran<input type="number" name="amount" min="1" max="999999999" required value="<?= e((string) ($r['amount'] ?? '')) ?>"></label>
<label>Mulai (WIB)<input type="datetime-local" name="starts_at" value="<?= e($r['starts_at'] ?? '') ?>"></label>
<label>Berakhir (WIB)<input type="datetime-local" name="ends_at" value="<?= e($r['ends_at'] ?? '') ?>"></label>
<label class="check"><input type="checkbox" name="enabled" <?= $enabled ? 'checked' : '' ?>> Aktifkan diskon</label>
<button type="submit">Simpan diskon</button></form>
</section>
<section><h2>Daftar diskon</h2>
<?php foreach ($rules as $rule): ?>
<article><strong><?= e(DISCOUNT_PLANS[$rule['plan_code']] ?? $rule['plan_code']) ?></strong>
<p><?= e($rule['label']) ?> · <?= e($rule['kind'] === 'percent' ? $rule['amount'] . '%' : 'Rp ' . number_format((int) $rule['amount'], 0, ',', '.')) ?></p>
<p><?= e(($rule['starts_at'] ?? 'Tanpa awal') . ' — ' . ($rule['ends_at'] ?? 'Tanpa akhir')) ?> WIB</p>
<a href="?plan=<?= rawurlencode($rule['plan_code']) ?>">Ubah</a>
<form method="post"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="disable">
<input type="hidden" name="plan" value="<?= e($rule['plan_code']) ?>"><button type="submit">Nonaktifkan</button></form></article>
<?php endforeach; ?>
<?php if (!$rules): ?><p>Belum ada diskon.</p><?php endif; ?></section>
<section><h2>Riwayat perubahan</h2>
<?php foreach ($audit as $entry): ?><p><?= e($entry['created_at']) ?> · <?= e($entry['actor']) ?> · <?= e($entry['action']) ?> · <?= e($entry['plan_code']) ?></p><?php endforeach; ?>
<?php if (!$audit): ?><p>Belum ada perubahan.</p><?php endif; ?></section>
</main></body></html>
