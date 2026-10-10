<?php
require __DIR__ . '/../lib/bootstrap.php';
send_security_headers();
$admin = require_admin();

const OK_MESSAGES = [
    'saved' => 'Akses PRO berhasil disimpan.',
    'deleted' => 'Akses PRO berhasil dicabut.',
    'order_done' => 'Pesanan dikonfirmasi. Akses PRO pengguna sudah aktif.',
    'order_cancel' => 'Pesanan dibatalkan.',
];
const ORDER_DAYS = [30, 90, 180, 365];
const ORDER_LABELS = [
    'pending' => 'Belum pilih metode',
    'waiting_payment' => 'Menunggu pembayaran',
    'done' => 'Selesai',
    'cancelled' => 'Dibatalkan',
];
const ERR_MESSAGES = [
    'invalid_email' => 'Format email tidak valid.',
    'name_long' => 'Nama maksimal 100 karakter.',
    'invalid_date' => 'Tanggal kadaluarsa tidak valid.',
    'invalid_order' => 'Pesanan tidak valid.',
    'order_inactive' => 'Pesanan ini sudah selesai atau dibatalkan.',
    'invalid_days' => 'Durasi akses PRO tidak valid.',
    'action' => 'Aksi tidak dikenal.',
    'db' => 'Terjadi masalah pada database. Coba lagi.',
];

/** Tabel whitelist. Dibaca juga oleh aplikasi Ulanganku untuk mengecek fitur PRO. */
function ensure_schema(): void
{
    db_query('CREATE TABLE IF NOT EXISTS users (
        id TEXT PRIMARY KEY,
        email TEXT NOT NULL,
        name TEXT NOT NULL,
        picture TEXT,
        created_at TIMESTAMPTZ NOT NULL DEFAULT now()
    )');
    db_query('CREATE TABLE IF NOT EXISTS pro_orders (
        id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
        user_id TEXT NOT NULL REFERENCES users(id) ON DELETE CASCADE,
        email TEXT NOT NULL,
        status TEXT NOT NULL DEFAULT \'pending\',
        payment_method TEXT,
        created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
        updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
    )');
    db_query('CREATE TABLE IF NOT EXISTS pro_access (
        email TEXT PRIMARY KEY,
        name TEXT NOT NULL DEFAULT \'\',
        expires_on DATE NOT NULL,
        created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
        updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
    )');
}

function read_email(): string
{
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (!valid_email($email)) {
        throw new InvalidArgumentException('invalid_email');
    }
    return $email;
}

function save_access(): void
{
    $email = read_email();
    $name = trim((string) ($_POST['name'] ?? ''));
    if (mb_strlen($name) > 100) {
        throw new InvalidArgumentException('name_long');
    }
    $expires = (string) ($_POST['expires_on'] ?? '');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expires);
    if ($date === false || $date->format('Y-m-d') !== $expires) {
        throw new InvalidArgumentException('invalid_date');
    }
    db_query(
        'INSERT INTO pro_access (email, name, expires_on) VALUES ($1, $2, $3)
         ON CONFLICT (email) DO UPDATE SET name = EXCLUDED.name, expires_on = EXCLUDED.expires_on, updated_at = now()',
        [$email, $name, $expires]
    );
}

function delete_access(): void
{
    $email = read_email();
    db_query('DELETE FROM pro_access WHERE email = $1', [$email]);
}

function read_order_id(): string
{
    $id = strtolower(trim((string) ($_POST['order_id'] ?? '')));
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
        throw new InvalidArgumentException('invalid_order');
    }
    return $id;
}

/**
 * Tandai pesanan selesai dan aktifkan PRO untuk email pemesan dalam SATU query,
 * jadi tidak mungkin pesanan selesai tetapi aksesnya gagal dibuat.
 */
function complete_order(): void
{
    $id = read_order_id();
    $days = (int) ($_POST['days'] ?? 0);
    if (!in_array($days, ORDER_DAYS, true)) {
        throw new InvalidArgumentException('invalid_days');
    }
    $today = "(now() AT TIME ZONE 'Asia/Jakarta')::date";
    $rows = db_query(
        "WITH o AS (
            UPDATE pro_orders SET status = 'done', updated_at = now()
             WHERE id = $1 AND status IN ('pending', 'waiting_payment')
         RETURNING email
         )
         INSERT INTO pro_access (email, name, expires_on)
         SELECT o.email,
                COALESCE((SELECT name FROM users WHERE lower(email) = o.email ORDER BY created_at DESC LIMIT 1), ''),
                {$today} + $2::int
           FROM o
         ON CONFLICT (email) DO UPDATE
            SET expires_on = GREATEST(pro_access.expires_on, {$today}) + $2::int, updated_at = now()
         RETURNING email",
        [$id, $days]
    );
    if (!$rows) {
        throw new InvalidArgumentException('order_inactive');
    }
}

function cancel_order(): void
{
    $id = read_order_id();
    $rows = db_query(
        "UPDATE pro_orders SET status = 'cancelled', updated_at = now()
          WHERE id = $1 AND status IN ('pending', 'waiting_payment') RETURNING id",
        [$id]
    );
    if (!$rows) {
        throw new InvalidArgumentException('order_inactive');
    }
}

// ---------- Aksi POST (Post/Redirect/Get) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    try {
        ensure_schema();
        if ($action === 'save') {
            save_access();
            redirect('/dashboard?ok=saved');
        }
        if ($action === 'delete') {
            delete_access();
            redirect('/dashboard?ok=deleted');
        }
        if ($action === 'order_done') {
            complete_order();
            redirect('/dashboard?ok=order_done#pesanan');
        }
        if ($action === 'order_cancel') {
            cancel_order();
            redirect('/dashboard?ok=order_cancel#pesanan');
        }
        redirect('/dashboard?err=action');
    } catch (InvalidArgumentException $ex) {
        redirect('/dashboard?err=' . $ex->getMessage());
    } catch (RuntimeException $ex) {
        error_log('Admin action failed: ' . $ex->getMessage());
        redirect('/dashboard?err=db');
    }
}

// ---------- Data untuk halaman ----------
$filterRaw = (string) ($_GET['filter'] ?? 'all');
$filter = in_array($filterRaw, ['all', 'active', 'expired'], true) ? $filterRaw : 'all';
$q = mb_substr(trim((string) ($_GET['q'] ?? '')), 0, 80);
$ordersTabRaw = (string) ($_GET['orders'] ?? 'active');
$ordersTab = in_array($ordersTabRaw, ['active', 'done', 'cancelled'], true) ? $ordersTabRaw : 'active';
$orderWhere = [
    'active' => "o.status IN ('pending', 'waiting_payment')",
    'done' => "o.status = 'done'",
    'cancelled' => "o.status = 'cancelled'",
][$ordersTab];
$orders = [];
$orderCounts = ['active' => 0, 'done' => 0, 'cancelled' => 0];
$today = "(now() AT TIME ZONE 'Asia/Jakarta')::date";

$where = [];
$params = [];
if ($q !== '') {
    $params[] = '%' . like_escape($q) . '%';
    $n = count($params);
    $where[] = '(p.email ILIKE $' . $n . ' OR p.name ILIKE $' . $n . ')';
}
if ($filter === 'active') {
    $where[] = "p.expires_on >= {$today}";
}
if ($filter === 'expired') {
    $where[] = "p.expires_on < {$today}";
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$dbError = null;
$rows = [];
$counts = ['total' => 0, 'active' => 0, 'expired' => 0, 'expiring' => 0];
$users = null;
$flashOk = OK_MESSAGES[(string) ($_GET['ok'] ?? '')] ?? null;
$flashErr = ERR_MESSAGES[(string) ($_GET['err'] ?? '')] ?? null;

try {
    ensure_schema();
    $rows = db_query(
        "SELECT p.email,
                COALESCE(NULLIF(p.name, ''), u.name, '') AS name,
                to_char(p.expires_on, 'YYYY-MM-DD') AS expires_on,
                (p.expires_on - {$today})::int AS days_left
           FROM pro_access p
           LEFT JOIN LATERAL (
                SELECT name FROM users WHERE lower(email) = p.email ORDER BY created_at DESC LIMIT 1
           ) u ON true
           {$whereSql}
          ORDER BY p.expires_on DESC, p.email ASC",
        $params
    );
    $countRow = db_query(
        "SELECT count(*)::int AS total,
                count(*) FILTER (WHERE p.expires_on >= {$today})::int AS active,
                count(*) FILTER (WHERE p.expires_on < {$today})::int AS expired,
                count(*) FILTER (WHERE p.expires_on >= {$today} AND p.expires_on <= {$today} + 7)::int AS expiring
           FROM pro_access p"
    )[0] ?? [];
    foreach ($counts as $key => $_) {
        $counts[$key] = (int) ($countRow[$key] ?? 0);
    }
    $orders = db_query(
        "SELECT o.id, o.email, o.status, o.payment_method,
                COALESCE(NULLIF(u.name, ''), '') AS name,
                to_char(o.created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS d,
                to_char(o.created_at AT TIME ZONE 'Asia/Jakarta', 'HH24:MI') AS t
           FROM pro_orders o
           LEFT JOIN users u ON u.id = o.user_id
          WHERE {$orderWhere}
          ORDER BY o.created_at DESC
          LIMIT 50"
    );
    $oc = db_query(
        "SELECT count(*) FILTER (WHERE status IN ('pending', 'waiting_payment'))::int AS active,
                count(*) FILTER (WHERE status = 'done')::int AS done,
                count(*) FILTER (WHERE status = 'cancelled')::int AS cancelled
           FROM pro_orders"
    )[0] ?? [];
    foreach ($orderCounts as $key => $_) {
        $orderCounts[$key] = (int) ($oc[$key] ?? 0);
    }
    $userRow = db_query('SELECT count(*)::int AS n FROM users')[0] ?? [];
    $users = (int) ($userRow['n'] ?? 0);
} catch (RuntimeException $ex) {
    error_log('Dashboard query failed: ' . $ex->getMessage());
    $dbError = 'Data belum dapat dimuat dari database. Periksa DATABASE_URL lalu muat ulang halaman.';
}

$csrf = csrf_token();
$todayLong = format_date_long(new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')));
$defaultExpiry = (new DateTimeImmutable('now', new DateTimeZone('Asia/Jakarta')))->modify('+30 days')->format('Y-m-d');
$tabBase = ['q' => $q, 'orders' => $ordersTab];
?>
<!doctype html>
<html lang="id">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex, nofollow">
  <title>Akses PRO - Ulanganku Admin</title>
  <link rel="icon" href="assets/favicon.svg" type="image/svg+xml">
  <link rel="stylesheet" href="assets/style.css">
  <link rel="stylesheet" href="assets/admin.css">
</head>
<body>
<div class="app-shell">

  <aside class="sidebar" id="sidebar">
    <a href="/dashboard" class="sidebar-brand" aria-label="Beranda admin"><?= brand() ?></a>

    <button type="button" class="btn btn-primary btn-block create-button" data-open="form-modal">
      <?= icon('plus', 18) ?> Tambah akses
    </button>

    <nav class="main-nav" aria-label="Navigasi admin">
      <a href="/dashboard#pesanan"><?= icon('file') ?> Pesanan masuk<?php if ($orderCounts['active'] > 0): ?> <span class="nav-count"><?= $orderCounts['active'] ?></span><?php endif; ?></a>
      <a href="/dashboard#akses" class="active" aria-current="page"><?= icon('shield') ?> Akses PRO</a>
    </nav>

    <div class="sidebar-spacer"></div>

    <a href="https://ulanganku.vercel.app" class="sidebar-link" target="_blank" rel="noopener noreferrer">
      <?= icon('external', 17) ?> Halaman utama
    </a>

    <div class="account-card">
      <span class="avatar-fallback"><?= e(strtoupper(substr($admin, 0, 1))) ?></span>
      <div class="account-text">
        <strong title="<?= e($admin) ?>"><?= e($admin) ?></strong>
        <span>Administrator</span>
      </div>
      <form method="post" action="/logout">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <button class="icon-button" type="submit" aria-label="Keluar" title="Keluar"><?= icon('logout', 17) ?></button>
      </form>
    </div>
  </aside>

  <button type="button" class="sidebar-backdrop" id="sidebar-backdrop" aria-label="Tutup menu" hidden data-toggle-sidebar></button>

  <main class="workspace">
    <header class="topbar">
      <button type="button" class="icon-button mobile-menu" aria-label="Buka menu" data-toggle-sidebar><?= icon('menu') ?></button>
      <div class="topbar-title">Akses PRO</div>
      <div class="topbar-actions">
        <button type="button" class="btn btn-primary" data-open="form-modal"><?= icon('plus', 16) ?> Tambah akses</button>
      </div>
    </header>

    <div class="page-content">
      <section class="welcome-row">
        <div>
          <span class="eyebrow">ADMIN</span>
          <h1>Akses PRO</h1>
          <p>Kelola email yang mendapat fitur PRO di Ulanganku.</p>
        </div>
        <div class="chip"><?= icon('clock', 15) ?> <?= e($todayLong) ?></div>
      </section>

      <?php if ($flashOk): ?>
        <div class="notice" role="status"><?= icon('check', 16) ?><span><?= e($flashOk) ?></span></div>
      <?php endif; ?>
      <?php if ($flashErr): ?>
        <div class="notice notice-danger" role="alert"><?= icon('alert', 16) ?><span><?= e($flashErr) ?></span></div>
      <?php endif; ?>
      <?php if ($dbError): ?>
        <div class="notice notice-danger" role="alert"><?= icon('alert', 16) ?><span><?= e($dbError) ?></span></div>
      <?php endif; ?>

      <section class="metric-grid">
        <article class="metric">
          <div class="metric-icon"><?= icon('users') ?></div>
          <div>
            <span>Akun Ulanganku</span>
            <strong><?= $users === null ? '–' : number_format($users, 0, ',', '.') ?></strong>
            <small>Pengguna yang sudah login</small>
          </div>
        </article>
        <article class="metric">
          <div class="metric-icon"><?= icon('file') ?></div>
          <div>
            <span>Total whitelist</span>
            <strong><?= number_format($counts['total'], 0, ',', '.') ?></strong>
            <small>Email terdaftar akses PRO</small>
          </div>
        </article>
        <article class="metric">
          <div class="metric-icon"><?= icon('trend') ?></div>
          <div>
            <span>PRO aktif</span>
            <strong><?= number_format($counts['active'], 0, ',', '.') ?></strong>
            <small><i class="live-dot"></i> Bisa memakai fitur PRO</small>
          </div>
        </article>
        <article class="metric">
          <div class="metric-icon"><?= icon('clock') ?></div>
          <div>
            <span>Segera berakhir</span>
            <strong><?= number_format($counts['expiring'], 0, ',', '.') ?></strong>
            <small>Berakhir dalam 7 hari</small>
          </div>
        </article>
      </section>

      <?php if ($orderCounts['active'] > 0): ?>
        <div class="notice notice-warn" role="status"><?= icon('alert', 16) ?><span><?= $orderCounts['active'] ?> pesanan menunggu konfirmasi. Konfirmasi setelah pembayaran diterima.</span></div>
      <?php endif; ?>

      <section class="panel" id="pesanan">
        <div class="panel-heading">
          <div>
            <h2>Pesanan masuk</h2>
            <p>Tekan Selesai setelah DANA atau GoPay diterima, maka PRO langsung aktif untuk email pemesan.</p>
          </div>
        </div>
        <div class="list-toolbar">
          <nav class="tabs" aria-label="Filter pesanan">
            <?php
            $orderTabs = ['active' => 'Perlu diproses', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'];
            foreach ($orderTabs as $key => $label):
                $href = '/dashboard?' . http_build_query(['orders' => $key, 'filter' => $filter, 'q' => $q]) . '#pesanan';
            ?>
              <a href="<?= e($href) ?>" class="tab<?= $ordersTab === $key ? ' tab-on' : '' ?>" <?= $ordersTab === $key ? 'aria-current="page"' : '' ?>>
                <?= e($label) ?> <span><?= $orderCounts[$key] ?></span>
              </a>
            <?php endforeach; ?>
          </nav>
        </div>

        <?php if (!$orders): ?>
          <div class="empty-state">
            <div class="empty-icon"><?= icon('file', 22) ?></div>
            <h3>Belum ada pesanan</h3>
            <p>Pesanan muncul di sini setelah pengguna menekan Upgrade ke PRO di Ulanganku.</p>
          </div>
        <?php else: ?>
          <div class="table">
            <div class="table-row table-head order-cols">
              <span>Pemesan</span><span>Metode</span><span>Status</span><span>Waktu</span><span></span>
            </div>
            <?php foreach ($orders as $order):
                $oid = (string) $order['id'];
                $ost = (string) $order['status'];
                $oEmail = (string) $order['email'];
                $oName = (string) ($order['name'] ?? '');
                $oMethod = (string) ($order['payment_method'] ?? '');
                $oActive = in_array($ost, ['pending', 'waiting_payment'], true);
                $oBadge = $ost === 'done' ? 'badge-published' : ($ost === 'cancelled' ? 'badge-closed' : 'badge-working');
                $oLabel = ORDER_LABELS[$ost] ?? $ost;
            ?>
              <div class="table-row order-cols row-with-actions">
                <span class="cell-main">
                  <b><?= e($oName !== '' ? $oName : $oEmail) ?></b>
                  <small class="truncate"><?= e($oName !== '' ? $oEmail . ' · ' : '') ?>Kode <?= e(strtoupper(substr($oid, 0, 8))) ?></small>
                  <small class="show-sm"><?= e(($oMethod !== '' ? $oMethod : 'Metode belum dipilih') . ' · ' . $oLabel) ?></small>
                </span>
                <span class="hide-sm"><?= e($oMethod !== '' ? $oMethod : '–') ?></span>
                <span class="hide-sm"><em class="badge <?= e($oBadge) ?>"><?= e($oLabel) ?></em></span>
                <span class="hide-sm"><?= e(format_date_id((string) $order['d']) . ', ' . (string) $order['t']) ?></span>
                <span class="row-actions">
                  <?php if ($oActive): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-open="done-modal"
                            data-order-id="<?= e($oid) ?>" data-email="<?= e($oEmail) ?>">Selesai</button>
                    <button type="button" class="btn btn-outline btn-sm" data-open="cancel-modal"
                            data-order-id="<?= e($oid) ?>" data-email="<?= e($oEmail) ?>">Batal</button>
                  <?php endif; ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <section class="panel" id="akses">
        <div class="list-toolbar">
          <nav class="tabs" aria-label="Filter status">
            <?php
            $tabs = ['all' => 'Semua', 'active' => 'Aktif', 'expired' => 'Kadaluarsa'];
            foreach ($tabs as $key => $label):
                $href = '/dashboard?' . http_build_query(['filter' => $key] + $tabBase);
                $countKey = $key === 'all' ? 'total' : $key;
            ?>
              <a href="<?= e($href) ?>" class="tab<?= $filter === $key ? ' tab-on' : '' ?>" <?= $filter === $key ? 'aria-current="page"' : '' ?>>
                <?= e($label) ?> <span><?= $counts[$countKey] ?></span>
              </a>
            <?php endforeach; ?>
          </nav>

          <form class="search-field" method="get" action="/dashboard" role="search">
            <input type="hidden" name="filter" value="<?= e($filter) ?>">
            <?= icon('search', 16) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama atau email..." aria-label="Cari nama atau email" maxlength="80">
          </form>
        </div>

        <?php if (!$rows): ?>
          <div class="empty-state">
            <div class="empty-icon"><?= icon($q !== '' || $filter !== 'all' ? 'search' : 'shield', 22) ?></div>
            <h3><?= $q !== '' || $filter !== 'all' ? 'Tidak ada hasil' : 'Belum ada whitelist' ?></h3>
            <p><?= $q !== '' || $filter !== 'all' ? 'Coba ubah kata kunci atau filter.' : 'Tambahkan email pengguna agar mereka bisa memakai fitur PRO.' ?></p>
          </div>
        <?php else: ?>
          <div class="table">
            <div class="table-row table-head student-cols">
              <span>Nama pengguna</span><span>Email</span><span>Status PRO</span><span>Kadaluarsa</span><span>Sisa</span><span></span>
            </div>
            <?php foreach ($rows as $row):
                $email = (string) $row['email'];
                $name = (string) ($row['name'] ?? '');
                $expires = (string) $row['expires_on'];
                $days = (int) $row['days_left'];
                $active = $days >= 0;
            ?>
              <div class="table-row student-cols row-with-actions">
                <span class="cell-main">
                  <b><?= e($name !== '' ? $name : 'Belum login') ?></b>
                  <small class="show-sm"><?= e($email) ?></small>
                </span>
                <span class="hide-sm truncate" title="<?= e($email) ?>"><?= e($email) ?></span>
                <span>
                  <?php if ($active && $days <= 7): ?>
                    <em class="badge badge-working">Aktif</em>
                  <?php elseif ($active): ?>
                    <em class="badge badge-published">Aktif</em>
                  <?php else: ?>
                    <em class="badge badge-closed">Kadaluarsa</em>
                  <?php endif; ?>
                </span>
                <span class="hide-sm"><?= e(format_date_id($expires)) ?></span>
                <span class="hide-sm <?= $active ? '' : 'text-bad' ?>">
                  <?= $active ? e($days . ' hari') : e('Lewat ' . abs($days) . ' hari') ?>
                </span>
                <span class="row-actions">
                  <button type="button" class="icon-button" title="Ubah masa berlaku" aria-label="Ubah <?= e($email) ?>"
                          data-open="form-modal"
                          data-email="<?= e($email) ?>"
                          data-name="<?= e($name) ?>"
                          data-expires="<?= e($expires) ?>"><?= icon('edit', 16) ?></button>
                  <button type="button" class="icon-button icon-danger" title="Cabut akses" aria-label="Cabut <?= e($email) ?>"
                          data-open="delete-modal"
                          data-email="<?= e($email) ?>"><?= icon('trash', 16) ?></button>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    </div>
  </main>
</div>

<!-- Modal tambah / ubah akses -->
<div class="modal-backdrop" id="form-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="form-title">
    <form method="post" action="/dashboard" class="modal-form">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="save">
      <div class="modal-header">
        <div class="modal-title">
          <div class="modal-icon"><?= icon('shield', 18) ?></div>
          <div>
            <h2 id="form-title">Tambah akses PRO</h2>
            <p>Email ini bisa memakai fitur PRO sampai tanggal kadaluarsa.</p>
          </div>
        </div>
        <button type="button" class="icon-button" aria-label="Tutup" data-close><?= icon('close', 18) ?></button>
      </div>
      <div class="modal-body">
        <label class="field">
          <span>Email</span>
          <input class="plain-input" type="email" name="email" id="field-email" required maxlength="254" autocomplete="off">
          <small>Gunakan email akun Google pengguna Ulanganku.</small>
        </label>
        <label class="field">
          <span>Nama <small>(opsional)</small></span>
          <input class="plain-input" type="text" name="name" id="field-name" maxlength="100" autocomplete="off">
        </label>
        <label class="field">
          <span>Tanggal kadaluarsa</span>
          <input class="plain-input" type="date" name="expires_on" id="field-expires" required value="<?= e($defaultExpiry) ?>">
        </label>
        <div class="chip-row">
          <button type="button" class="chip" data-add-days="30">+30 hari</button>
          <button type="button" class="chip" data-add-days="180">+6 bulan</button>
          <button type="button" class="chip" data-add-days="365">+1 tahun</button>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close>Batal</button>
        <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal selesaikan pesanan -->
<div class="modal-backdrop" id="done-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="done-title">
    <form method="post" action="/dashboard" class="modal-form">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="order_done">
      <input type="hidden" name="order_id" id="done-order-id" value="">
      <div class="modal-header">
        <div class="modal-title">
          <div class="modal-icon"><?= icon('check', 18) ?></div>
          <div>
            <h2 id="done-title">Selesaikan pesanan?</h2>
            <p>Pastikan pembayaran sudah masuk ke e-wallet admin.</p>
          </div>
        </div>
        <button type="button" class="icon-button" aria-label="Tutup" data-close><?= icon('close', 18) ?></button>
      </div>
      <div class="modal-body">
        <p class="modal-text">Akses PRO akan diaktifkan untuk <b id="done-email"></b>.</p>
        <label class="field" style="margin-top:14px">
          <span>Durasi akses PRO</span>
          <select class="select" name="days">
            <option value="30" selected>30 hari</option>
            <option value="90">3 bulan (90 hari)</option>
            <option value="180">6 bulan (180 hari)</option>
            <option value="365">1 tahun (365 hari)</option>
          </select>
          <small>Jika email sudah punya PRO aktif, durasi ditambahkan dari tanggal kadaluarsa saat ini.</small>
        </label>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close>Batal</button>
        <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Ya, selesai</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal batalkan pesanan -->
<div class="modal-backdrop" id="cancel-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="cancel-title">
    <form method="post" action="/dashboard" class="modal-form">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="order_cancel">
      <input type="hidden" name="order_id" id="cancel-order-id" value="">
      <div class="modal-header">
        <div class="modal-title">
          <div class="modal-icon"><?= icon('close', 18) ?></div>
          <div>
            <h2 id="cancel-title">Batalkan pesanan?</h2>
            <p>Pengguna tidak mendapat akses PRO dari pesanan ini.</p>
          </div>
        </div>
        <button type="button" class="icon-button" aria-label="Tutup" data-close><?= icon('close', 18) ?></button>
      </div>
      <div class="modal-body">
        <p class="modal-text">Pesanan dari <b id="cancel-email"></b> akan ditandai dibatalkan.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close>Kembali</button>
        <button type="submit" class="btn btn-danger">Ya, batalkan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal cabut akses -->
<div class="modal-backdrop" id="delete-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="delete-title">
    <form method="post" action="/dashboard" class="modal-form">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="email" id="delete-email-input" value="">
      <div class="modal-header">
        <div class="modal-title">
          <div class="modal-icon"><?= icon('trash', 18) ?></div>
          <div>
            <h2 id="delete-title">Cabut akses PRO?</h2>
            <p>Tindakan ini tidak bisa dibatalkan.</p>
          </div>
        </div>
        <button type="button" class="icon-button" aria-label="Tutup" data-close><?= icon('close', 18) ?></button>
      </div>
      <div class="modal-body">
        <p class="modal-text"><b id="delete-email"></b> tidak akan bisa lagi memakai fitur PRO.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close>Batal</button>
        <button type="submit" class="btn btn-danger">Ya, cabut</button>
      </div>
    </form>
  </div>
</div>

<?php if ($flashOk || $flashErr): ?>
  <div class="toast" role="status"><?= e($flashOk ?? $flashErr) ?></div>
<?php endif; ?>

<script src="assets/admin.js" defer></script>
</body>
</html>
