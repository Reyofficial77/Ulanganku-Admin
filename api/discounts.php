<?php
declare(strict_types=1);
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/discounts.php';
require __DIR__ . '/../lib/promo-codes.php';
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
        elseif ($action === 'save_promo') { save_promo_code($admin); redirect('/api/discounts.php?tab=codes&saved=1'); }
        elseif ($action === 'disable_promo') { disable_promo_code($admin); redirect('/api/discounts.php?tab=codes&saved=1'); }
        else throw new InvalidArgumentException('Aksi tidak valid.');
        redirect('/api/discounts.php?saved=1');
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (Throwable $e) {
        error_log('Discount update failed.');
        $error = 'Diskon gagal disimpan. Periksa konfigurasi database dan migrasi.';
    }
}
$tab = (($_GET['tab'] ?? '') === 'codes' || in_array($_POST['action'] ?? '', ['save_promo','disable_promo'], true)) ? 'codes' : 'automatic';
$codes = [];
$rules = [];
$audit = [];
try {
    $rules = discount_db("SELECT plan_code,label,kind,amount,enabled,
      to_char(starts_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD\"T\"HH24:MI') AS starts_at,
      to_char(ends_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD\"T\"HH24:MI') AS ends_at
      FROM pro_discounts ORDER BY plan_code");
    if ($tab === 'codes') {
        $codes = discount_db("SELECT code,plan_code,kind,amount,enabled,
          to_char(starts_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD\"T\"HH24:MI') AS starts_at,
          to_char(ends_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD\"T\"HH24:MI') AS ends_at
          FROM pro_promo_codes ORDER BY updated_at DESC");
    }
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
<nav aria-label="Tab diskon"><a href="/api/discounts.php" <?= $tab === 'automatic' ? 'aria-current="page"' : '' ?>>Diskon otomatis</a> ·
<a href="?tab=codes" <?= $tab === 'codes' ? 'aria-current="page"' : '' ?>>Kode promo</a></nav>
<p>Atur diskon otomatis untuk paket Individual dan School. Diskon paket mengungguli diskon semua paket dan tidak digabungkan.</p>
<?php if ($error): ?><p class="error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($success): ?><p class="success" role="status">Pengaturan diskon disimpan.</p><?php endif; ?>
<?php if ($tab === 'codes'): ?>
<?php
$selectedCode = strtoupper(trim((string) ($_GET['code'] ?? '')));
$promo = [];
foreach ($codes as $item) if ($item['code'] === $selectedCode) $promo = $item;
$promoEnabled = in_array($promo['enabled'] ?? false, [true, 't', 'true', '1', 1], true);
?>
<section><h2>Tambah atau ubah kode promo</h2>
<p>Kode promo menggantikan diskon otomatis untuk paket yang sesuai. Kode berlaku untuk checkout PRO.</p>
<form method="post" action="/api/discounts.php">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save_promo">
<label>Kode promo<input name="code" required maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_-]{2,31}" value="<?= e($promo['code'] ?? '') ?>" placeholder="HEMAT10"></label>
<label>Paket<select name="plan">
<?php foreach (DISCOUNT_PLANS as $key => $name): ?><option value="<?= e($key) ?>" <?= ($promo['plan_code'] ?? 'all') === $key ? 'selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?>
</select></label>
<label>Jenis<select name="kind"><option value="percent" <?= ($promo['kind'] ?? '') !== 'fixed' ? 'selected' : '' ?>>Persentase (%)</option>
<option value="fixed" <?= ($promo['kind'] ?? '') === 'fixed' ? 'selected' : '' ?>>Potongan rupiah</option></select></label>
<label>Besaran<input type="number" name="amount" min="1" max="999999999" required value="<?= e((string) ($promo['amount'] ?? '')) ?>"></label>
<label>Mulai (WIB)<input type="datetime-local" name="starts_at" value="<?= e($promo['starts_at'] ?? '') ?>"></label>
<label>Berakhir (WIB)<input type="datetime-local" name="ends_at" value="<?= e($promo['ends_at'] ?? '') ?>"></label>
<label class="check"><input type="checkbox" name="enabled" <?= $promoEnabled ? 'checked' : '' ?>> Aktifkan kode</label>
<button type="submit">Simpan kode promo</button>
</form></section>
<section><h2>Daftar kode promo</h2>
<?php foreach ($codes as $item): ?>
<article><strong><?= e($item['code']) ?></strong>
<p><?= e(DISCOUNT_PLANS[$item['plan_code']] ?? $item['plan_code']) ?> · <?= e($item['kind'] === 'percent' ? $item['amount'] . '%' : 'Rp ' . number_format((int) $item['amount'], 0, ',', '.')) ?></p>
<p><?= e(($item['starts_at'] ?? 'Tanpa awal') . ' — ' . ($item['ends_at'] ?? 'Tanpa akhir')) ?> WIB</p>
<a href="?tab=codes&amp;code=<?= rawurlencode($item['code']) ?>">Ubah</a>
<form method="post" action="/api/discounts.php"><input type="hidden" name="csrf" value="<?= e($csrf) ?>">
<input type="hidden" name="action" value="disable_promo"><input type="hidden" name="code" value="<?= e($item['code']) ?>">
<button type="submit">Nonaktifkan</button></form></article>
<?php endforeach; ?>
<?php if (!$codes): ?><p>Belum ada kode promo.</p><?php endif; ?>
</section>
<?php else: ?>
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
<?php endif; ?>
<section><h2>Riwayat perubahan</h2>
<?php foreach ($audit as $entry): ?><p><?= e($entry['created_at']) ?> · <?= e($entry['actor']) ?> · <?= e($entry['action']) ?> · <?= e($entry['plan_code']) ?></p><?php endforeach; ?>
<?php if (!$audit): ?><p>Belum ada perubahan.</p><?php endif; ?></section>
</main></body></html>
