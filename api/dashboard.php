<?php
require __DIR__ . '/../lib/bootstrap.php';
require __DIR__ . '/../lib/orders.php';
send_security_headers();
$admin = require_admin();

const OK_MESSAGES = [
    'saved' => 'Akses PRO berhasil disimpan.',
    'deleted' => 'Akses PRO berhasil dicabut.',
    'order_done' => 'Pesanan dikonfirmasi. Akses PRO pengguna sudah aktif.',
    'order_cancel' => 'Pesanan dibatalkan.',
];
const LIFETIME_DATE = '9999-12-31';
const ORDER_DAYS = [30, 90, 180, 365];

function is_lifetime_date(string $ymd): bool
{
    return $ymd >= '2099-01-01';
}

function format_idr(int $amount): string
{
    return 'Rp ' . number_format($amount, 0, ',', '.');
}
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
    'payment_time' => 'Waktu pembayaran harus terverifikasi dalam 30 menit sejak pesanan dibuat dan tidak boleh di masa depan.',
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
        plan_code TEXT,
        plan_label TEXT,
        price_idr INT,
        duration_days INT,
        created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
        updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
    )');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS plan_code TEXT');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS plan_label TEXT');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS price_idr INT');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS duration_days INT');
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
function complete_school_order(string $id, string $admin, string $received): void
{
    $today = "(now() AT TIME ZONE 'Asia/Jakarta')::date";
    $rows = db_query(
      "WITH eligible AS (
         SELECT id FROM pro_orders p WHERE id=\$1::uuid AND status IN ('pending','waiting_payment')
           AND plan_tier='school' AND duration_days > 0 AND max_seats > 0
           AND \$2::timestamptz >= created_at AND \$2::timestamptz < created_at + interval '30 minutes'
           AND \$2::timestamptz <= now() FOR UPDATE
       ), receipt AS (
         INSERT INTO admin_payment_receipts(order_id,kind,received_at,verified_by)
         SELECT id,'pro',\$2::timestamptz,\$3 FROM eligible RETURNING order_id
       ), o AS (
         UPDATE pro_orders SET status='done',updated_at=now() FROM receipt
         WHERE pro_orders.id=receipt.order_id
         RETURNING pro_orders.user_id,lower(pro_orders.email) AS email,pro_orders.plan_code,
           pro_orders.school_name,pro_orders.max_seats,pro_orders.duration_days
       ), pa AS (
         INSERT INTO pro_access(email,name,expires_on,plan_tier,max_seats,school_name)
         SELECT email,COALESCE((SELECT name FROM users WHERE lower(users.email)=o.email ORDER BY created_at DESC LIMIT 1),''),
           {$today}+duration_days,'school',max_seats,COALESCE(school_name,'') FROM o
         ON CONFLICT(email) DO UPDATE SET
           expires_on=CASE WHEN pro_access.expires_on >= DATE '2099-01-01' THEN pro_access.expires_on
             ELSE GREATEST(pro_access.expires_on,{$today})+(SELECT duration_days FROM o) END,
           plan_tier='school',max_seats=EXCLUDED.max_seats,
           school_name=COALESCE(NULLIF(EXCLUDED.school_name,''),pro_access.school_name),updated_at=now()
         RETURNING email,expires_on
       ) INSERT INTO school_plans(owner_user_id,owner_email,school_name,plan_code,max_seats,expires_on)
         SELECT o.user_id,pa.email,COALESCE(o.school_name,''),COALESCE(o.plan_code,'school_pro_starter_monthly'),o.max_seats,pa.expires_on
           FROM o JOIN pa ON pa.email=o.email
         ON CONFLICT(owner_email) DO UPDATE SET
           owner_user_id=COALESCE(school_plans.owner_user_id,EXCLUDED.owner_user_id),
           school_name=COALESCE(NULLIF(EXCLUDED.school_name,''),school_plans.school_name),
           plan_code=EXCLUDED.plan_code,max_seats=EXCLUDED.max_seats,
           expires_on=GREATEST(school_plans.expires_on,EXCLUDED.expires_on),updated_at=now()
         RETURNING owner_email", [$id,$received,$admin]);
    if (!$rows) throw new InvalidArgumentException('payment_time');
}

function complete_order(string $admin): void
{
    $id = read_order_id();
    $received = order_received_at();
    $tier = db_query("SELECT COALESCE(to_jsonb(o)->>'plan_tier','individual') AS tier FROM pro_orders o WHERE id=\$1::uuid", [$id]);
    if (($tier[0]['tier'] ?? '') === 'school') {
        complete_school_order($id, $admin, $received);
        return;
    }
    $rawDays = trim((string) ($_POST['days'] ?? ''));
    if ($rawDays !== 'lifetime' && !in_array((int) $rawDays, ORDER_DAYS, true)) {
        throw new InvalidArgumentException('invalid_days');
    }
    $days = $rawDays === 'lifetime' ? null : (int) $rawDays;
    $today = "(now() AT TIME ZONE 'Asia/Jakarta')::date";
    $rows = db_query(
        "WITH eligible AS (
           SELECT id FROM pro_orders p WHERE id=\$1::uuid AND status IN ('pending','waiting_payment')
             AND COALESCE(to_jsonb(p)->>'plan_tier','individual') <> 'school'
             AND \$3::timestamptz >= created_at AND \$3::timestamptz < created_at + interval '30 minutes'
             AND \$3::timestamptz <= now() FOR UPDATE
         ), receipt AS (
           INSERT INTO admin_payment_receipts(order_id,kind,received_at,verified_by)
             SELECT id,'pro',\$3::timestamptz,\$4 FROM eligible RETURNING order_id
         ), o AS (
           UPDATE pro_orders SET status='done',updated_at=now()
             FROM receipt WHERE pro_orders.id=receipt.order_id RETURNING pro_orders.email
         )
         INSERT INTO pro_access(email,name,expires_on)
         SELECT o.email,COALESCE((SELECT name FROM users WHERE lower(email)=o.email ORDER BY created_at DESC LIMIT 1),''),
           CASE WHEN \$2::int IS NULL THEN DATE '" . LIFETIME_DATE . "' ELSE {$today} + \$2::int END FROM o
         ON CONFLICT(email) DO UPDATE SET expires_on=CASE
           WHEN \$2::int IS NULL OR pro_access.expires_on >= DATE '2099-01-01' THEN DATE '" . LIFETIME_DATE . "'
           ELSE GREATEST(pro_access.expires_on,{$today}) + \$2::int END, updated_at=now()
         RETURNING email",
        [$id,$days,$received,$admin]
    );
    if (!$rows) throw new InvalidArgumentException('payment_time');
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
            if (($_POST['order_kind'] ?? 'pro') === 'credit') complete_credit_order(read_order_id(), $admin);
            elseif (($_POST['order_kind'] ?? 'pro') === 'pro') complete_order($admin);
            else throw new InvalidArgumentException('invalid_order');
            redirect('/dashboard?ok=order_done#pesanan');
        }
        if ($action === 'order_cancel') {
            if (($_POST['order_kind'] ?? 'pro') === 'credit') cancel_credit_order(read_order_id());
            elseif (($_POST['order_kind'] ?? 'pro') === 'pro') cancel_order();
            else throw new InvalidArgumentException('invalid_order');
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
    'active' => "o.status IN ('pending', 'waiting_payment') AND o.created_at + interval '30 minutes' > now()",
    'done' => "o.status = 'done'",
    'cancelled' => "o.status = 'cancelled' OR (o.status IN ('pending','waiting_payment') AND o.created_at + interval '30 minutes' <= now())",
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
                o.plan_code, o.plan_label, o.price_idr, o.duration_days, o.created_at,
                COALESCE(to_jsonb(o)->>'plan_tier','individual') AS plan_tier,
                to_char((o.created_at + interval '30 minutes') AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD HH24:MI') AS deadline,
                (o.created_at + interval '30 minutes' <= now() AND o.status IN ('pending','waiting_payment')) AS expired,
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
        "SELECT count(*) FILTER (WHERE status IN ('pending', 'waiting_payment') AND created_at + interval '30 minutes' > now())::int AS active,
                count(*) FILTER (WHERE status = 'done')::int AS done,
                count(*) FILTER (WHERE status = 'cancelled' OR (status IN ('pending','waiting_payment') AND created_at + interval '30 minutes' <= now()))::int AS cancelled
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

// Credit orders live in the separate AI database. Keep PRO visible if AI is unavailable.
foreach ($orders as &$order) $order['kind'] = 'pro';
unset($order);
$creditError = null;
try {
    $creditOrders = order_list_credit($ordersTab);
    foreach ($creditOrders as &$order) $order['kind'] = 'credit';
    unset($order);
    $orders = array_merge($orders, $creditOrders);
    usort($orders, static fn($a, $b) => strtotime((string) $b['created_at']) <=> strtotime((string) $a['created_at']));
    $orders = array_slice($orders, 0, 50);
    $creditCounts = order_count_credit();
    foreach ($orderCounts as $key => $_) $orderCounts[$key] += (int) ($creditCounts[$key] ?? 0);
} catch (RuntimeException $ex) {
    $creditError = 'Pesanan kredit belum dapat dimuat. Periksa AI_DATABASE_URL dan skema AI.';
    error_log('Credit order list unavailable.');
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
      <a href="/api/discounts.php"><?= icon('shield') ?> Diskon PRO</a>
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
            <p>Konfirmasi setelah memeriksa pembayaran PRO atau kredit. Batas pembayaran 30 menit sejak pesanan dibuat.</p>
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

        <?php if ($creditError): ?><p class="notice notice-warn"><?= e($creditError) ?></p><?php endif; ?>
        <?php if (!$orders): ?>
          <div class="empty-state">
            <div class="empty-icon"><?= icon('file', 22) ?></div>
            <h3>Belum ada pesanan</h3>
            <p>Pesanan PRO dan kredit AI akan muncul di sini.</p>
          </div>
        <?php else: ?>
          <div class="table">
            <div class="table-row table-head order-cols">
              <span>Pemesan</span><span>Paket</span><span>Metode</span><span>Status</span><span>Waktu</span><span></span>
            </div>
            <?php foreach ($orders as $order):
                $oid = (string) $order['id'];
                $ost = (string) $order['status'];
                $oEmail = (string) $order['email'];
                $oName = (string) ($order['name'] ?? '');
                $oMethod = (string) ($order['payment_method'] ?? '');
                $oPlanCode = (string) ($order['plan_code'] ?? '');
                $oPlanLabel = (string) ($order['plan_label'] ?? '');
                $oPrice = isset($order['price_idr']) && $order['price_idr'] !== null ? (int) $order['price_idr'] : null;
                $oDurationDays = isset($order['duration_days']) && $order['duration_days'] !== null ? (int) $order['duration_days'] : null;
                $oPlanSummary = $oPlanLabel !== ''
                    ? ($oPrice !== null ? $oPlanLabel . ' (' . format_idr($oPrice) . ')' : $oPlanLabel)
                    : '–';
                $oDefaultDays = $oPlanCode === 'lifetime'
                    ? 'lifetime'
                    : ($oDurationDays !== null && in_array($oDurationDays, ORDER_DAYS, true) ? (string) $oDurationDays : '30');
                $kind = (string) $order['kind'];
                $schoolOrder = $kind === 'pro' && ($order['plan_tier'] ?? '') === 'school';
                $expired = in_array($order['expired'] ?? false, [true, 't', 'true', '1', 1], true);
                $oActive = in_array($ost, ['pending', 'waiting_payment'], true);
                if ($kind === 'credit') $oPlanLabel = 'Kredit AI · ' . $oPlanLabel . ' (' . $order['credits'] . ' kredit)';
                $oBadge = $ost === 'done' ? 'badge-published' : ($ost === 'cancelled' ? 'badge-closed' : 'badge-working');
                $oLabel = $expired ? 'Waktu pembayaran habis' : ($ost === 'confirmed' ? 'Selesai' : (ORDER_LABELS[$ost] ?? $ost));
                if ($kind === 'credit' && !$expired && $ost === 'pending') $oLabel = 'Menunggu pembayaran';
            ?>
              <div class="table-row order-cols row-with-actions">
                <span class="cell-main">
                  <b><?= e($oName !== '' ? $oName : $oEmail) ?></b>
                  <small class="truncate"><?= $kind === 'credit' ? 'Kredit AI · ' : 'PRO · ' ?><?= e($oName !== '' ? $oEmail . ' · ' : '') ?>Kode <?= e(strtoupper(substr($oid, 0, 8))) ?></small>
                  <small class="show-sm"><?= e(($oPlanLabel !== '' ? $oPlanSummary . ' · ' : '') . ($oMethod !== '' ? $oMethod : 'Metode belum dipilih') . ' · ' . $oLabel) ?></small>
                </span>
                <span class="hide-sm cell-main">
                  <b><?= e($oPlanLabel !== '' ? $oPlanLabel : '–') ?></b>
                  <?php if ($oPrice !== null): ?><small><?= e(format_idr($oPrice)) ?></small><?php endif; ?>
                </span>
                <span class="hide-sm"><?= e($oMethod !== '' ? $oMethod : '–') ?></span>
                <span class="hide-sm"><em class="badge <?= e($oBadge) ?>"><?= e($oLabel) ?></em></span>
                <span class="hide-sm cell-main"><?= e(format_date_id((string) $order['d']) . ', ' . (string) $order['t']) ?>
                  <?php if ($oActive): ?><small>Batas <?= e($order['deadline']) ?> WIB</small><?php endif; ?></span>
                <span class="row-actions">
                  <?php if ($oActive): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-open="done-modal"
                            data-order-id="<?= e($oid) ?>" data-kind="<?= e($kind) ?>" data-school="<?= $schoolOrder ? '1' : '0' ?>"
                            data-email="<?= e($oEmail) ?>"
                            data-plan="<?= e($oPlanSummary) ?>"
                            data-days="<?= e($oDefaultDays) ?>">Selesai</button>
                    <button type="button" class="btn btn-outline btn-sm" data-open="cancel-modal"
                            data-order-id="<?= e($oid) ?>" data-kind="<?= e($kind) ?>" data-email="<?= e($oEmail) ?>">Batal</button>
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
                $lifetime = is_lifetime_date($expires);
                $active = $lifetime || $days >= 0;
            ?>
              <div class="table-row student-cols row-with-actions">
                <span class="cell-main">
                  <b><?= e($name !== '' ? $name : 'Belum login') ?></b>
                  <small class="show-sm"><?= e($email) ?></small>
                </span>
                <span class="hide-sm truncate" title="<?= e($email) ?>"><?= e($email) ?></span>
                <span>
                  <?php if ($lifetime): ?>
                    <em class="badge badge-published">Selamanya</em>
                  <?php elseif ($active && $days <= 7): ?>
                    <em class="badge badge-working">Aktif</em>
                  <?php elseif ($active): ?>
                    <em class="badge badge-published">Aktif</em>
                  <?php else: ?>
                    <em class="badge badge-closed">Kadaluarsa</em>
                  <?php endif; ?>
                </span>
                <span class="hide-sm"><?= $lifetime ? 'Selamanya' : e(format_date_id($expires)) ?></span>
                <span class="hide-sm <?= $active ? '' : 'text-bad' ?>">
                  <?= $lifetime ? 'Selamanya' : ($active ? e($days . ' hari') : e('Lewat ' . abs($days) . ' hari')) ?>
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
          <button type="button" class="chip" data-add-days="30">+1 bulan</button>
          <button type="button" class="chip" data-add-days="90">+3 bulan</button>
          <button type="button" class="chip" data-add-days="365">+1 tahun</button>
          <button type="button" class="chip" data-set-date="<?= e(LIFETIME_DATE) ?>">Selamanya</button>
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
      <input type="hidden" name="order_kind" id="done-order-kind" value="pro">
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
        <p class="modal-text"><span id="done-description">Akses PRO akan diaktifkan untuk</span> <b id="done-email"></b>.</p>
        <p class="modal-text" id="done-plan-row" hidden style="margin-top:6px">Paket dipilih: <b id="done-plan"></b></p>
        <label class="field" id="done-days-field" style="margin-top:14px">
          <span>Durasi akses PRO</span>
          <select class="select" name="days" id="done-days">
            <option value="30" selected>Pro 1 Bulan (30 hari)</option>
            <option value="90">Pro 3 Bulan (90 hari)</option>
            <option value="180">6 bulan (180 hari)</option>
            <option value="365">1 tahun (365 hari)</option>
            <option value="lifetime">Pro Selamanya (Lifetime)</option>
          </select>
          <small>Durasi otomatis menyesuaikan paket pesanan. Jika email sudah punya PRO aktif, durasi ditambahkan dari tanggal kadaluarsa saat ini.</small>
        </label>
        <label class="field" style="margin-top:14px"><span>Waktu pembayaran diterima (WIB)</span>
          <input class="plain-input" type="datetime-local" name="received_at" step="1" required>
          <small>Masukkan waktu penerimaan yang sudah diperiksa. Pembayaran harus diterima dalam 30 menit sejak pesanan dibuat.</small>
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
      <input type="hidden" name="order_kind" id="cancel-order-kind" value="pro">
      <input type="hidden" name="order_id" id="cancel-order-id" value="">
      <div class="modal-header">
        <div class="modal-title">
          <div class="modal-icon"><?= icon('close', 18) ?></div>
          <div>
            <h2 id="cancel-title">Batalkan pesanan?</h2>
            <p>Pesanan ini tidak akan diaktifkan.</p>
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
