<?php
declare(strict_types=1);
require_once __DIR__ . '/../lib/bootstrap.php';
require_once __DIR__ . '/../lib/notices.php';
send_security_headers();
$admin = require_admin();
if (!defined('ADMIN_DASHBOARD_SECTION') && $_SERVER['REQUEST_METHOD'] === 'GET') redirect('/dashboard?section=notices');
$csrf = csrf_token();
$type = ($_GET['tab'] ?? '') === 'announcement' ? 'announcement' : 'ad';
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $type = ($_POST['type'] ?? '') === 'announcement' ? 'announcement' : 'ad';
    try {
        if (($_POST['action'] ?? '') === 'save') save_notice($_POST);
        elseif (($_POST['action'] ?? '') === 'disable') disable_notice((string) ($_POST['type'] ?? ''), (string) ($_POST['id'] ?? ''));
        else throw new InvalidArgumentException('Aksi tidak valid.');
        redirect('/dashboard?section=notices&tab=' . $type . '&saved=1');
    } catch (InvalidArgumentException $ex) { $error = $ex->getMessage(); }
    catch (Throwable $ex) { $error = 'Penyimpanan gagal. Periksa database AI dan skema.'; error_log('Notice save failed.'); }
}
$items = [];
try { $items = list_notices($type); }
catch (Throwable $ex) { $error = $error ?: 'Data belum tersedia. Periksa ALT_DATABASE_URL dan dashboard-notices-schema.sql.'; }
$edit = [];
foreach ($items as $item) if ($item['id'] === ($_GET['edit'] ?? '')) $edit = $item;
$active = in_array($edit['active'] ?? false, [true,'t','true','1',1], true);
?>
<!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Iklan &amp; Announcement - Ulanganku Admin</title>
<link rel="icon" href="/assets/favicon.svg" type="image/svg+xml">
<link rel="stylesheet" href="/assets/style.css"><link rel="stylesheet" href="/assets/admin.css"><link rel="stylesheet" href="/assets/discounts.css"></head><body>
<?php $activeSection = 'notices'; $pageTitle = 'Iklan & Announcement'; $showCreateAccess = false; $orderCounts = ['active'=>0]; ?>
<div class="app-shell">
<?php require __DIR__ . '/../lib/dashboard-sidebar.php'; ?>
<?php require __DIR__ . '/../lib/dashboard-topbar.php'; ?>
<div class="page-content discount-page">
<section class="welcome-row"><div><span class="eyebrow">ADMIN</span><h1>Iklan &amp; Announcement</h1>
<p>Kelola konten yang muncul pada dashboard pengguna.</p></div></section>
<nav class="tabs discount-tabs" aria-label="Jenis konten">
<a class="tab <?= $type === 'ad' ? 'tab-on' : '' ?>" href="/dashboard?section=notices&amp;tab=ad">Iklan</a>
<a class="tab <?= $type === 'announcement' ? 'tab-on' : '' ?>" href="/dashboard?section=notices&amp;tab=announcement">Announcement</a></nav>
<?php if ($error): ?><p class="notice notice-danger" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if (isset($_GET['saved'])): ?><p class="notice" role="status">Konten berhasil disimpan.</p><?php endif; ?>
<section class="panel"><h2><?= $edit ? 'Ubah' : 'Tambah' ?> <?= $type === 'ad' ? 'iklan' : 'announcement' ?></h2>
<form method="post" action="/dashboard?section=notices&amp;tab=<?= e($type) ?>">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="save">
<input type="hidden" name="type" value="<?= e($type) ?>"><input type="hidden" name="id" value="<?= e($edit['id'] ?? '') ?>">
<label class="field">Judul<input class="plain-input" name="title" maxlength="180" required value="<?= e($edit['title'] ?? '') ?>"></label>
<label class="field">Isi Markdown<textarea class="plain-input" name="body" maxlength="12000" required rows="5"><?= e($edit['body'] ?? '') ?></textarea></label>
<?php if ($type === 'ad'): ?>
<label class="field">URL gambar banner HTTPS (opsional)<input class="plain-input" type="url" name="image_url" value="<?= e($edit['image_url'] ?? '') ?>"></label>
<?php else: ?>
<label class="field">Kategori<select class="select" name="severity">
<?php foreach (['info'=>'Informasi','maintenance'=>'Maintenance','warning'=>'Peringatan','update'=>'Pembaruan'] as $key=>$label): ?>
<option value="<?= e($key) ?>" <?= ($edit['severity'] ?? 'info') === $key ? 'selected' : '' ?>><?= e($label) ?></option>
<?php endforeach; ?></select></label>
<?php endif; ?>
<label class="field">Mulai (WIB)<input class="plain-input" type="datetime-local" name="starts_at" value="<?= e($edit['start_local'] ?? '') ?>"></label>
<label class="field">Berakhir (WIB)<input class="plain-input" type="datetime-local" name="ends_at" value="<?= e($edit['end_local'] ?? '') ?>"></label>
<label class="discount-check"><input type="checkbox" name="active" <?= $active ? 'checked' : '' ?>> Aktifkan</label>
<button class="btn btn-primary" type="submit">Simpan</button>
<?php if ($edit): ?><a href="/dashboard?section=notices&amp;tab=<?= e($type) ?>">Batal mengubah</a><?php endif; ?>
</form></section>
<section class="panel"><h2>Daftar konten</h2>
<?php foreach ($items as $item): $on = in_array($item['active'], [true,'t','true','1',1], true); ?>
<article><strong><?= e($item['title']) ?></strong> · <?= $on ? 'Aktif' : 'Nonaktif' ?>
<p><?= e(($item['start_local'] ?? 'Tanpa awal') . ' — ' . ($item['end_local'] ?? 'Tanpa akhir')) ?> WIB</p>
<a href="/dashboard?section=notices&amp;tab=<?= e($type) ?>&amp;edit=<?= e($item['id']) ?>">Ubah</a>
<form method="post" action="/dashboard?section=notices&amp;tab=<?= e($type) ?>">
<input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="type" value="<?= e($type) ?>">
<input type="hidden" name="id" value="<?= e($item['id']) ?>"><input type="hidden" name="action" value="disable">
<button class="btn btn-outline" type="submit">Nonaktifkan</button></form></article>
<?php endforeach; ?>
<?php if (!$items): ?><p>Belum ada konten.</p><?php endif; ?></section>
</div></main></div><script src="/assets/admin.js" defer></script></body></html>
