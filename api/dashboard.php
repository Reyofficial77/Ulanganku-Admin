<?php
require __DIR__ . '/../lib/bootstrap.php';
send_security_headers();
$admin = require_admin();

const OK_MESSAGES = [
    'saved' => 'Akses PRO berhasil disimpan.',
    'deleted' => 'Akses PRO berhasil dicabut.',
    'order_done' => 'Pesanan dikonfirmasi. Akses PRO pengguna sudah aktif.',
    'order_cancel' => 'Pesanan dibatalkan.',
    'school_saved' => 'Paket Sekolah berhasil diperbarui.',
    'school_deleted' => 'Paket Sekolah dan akses anggotanya berhasil dicabut.',
    'member_added' => 'Anggota sekolah berhasil ditambahkan.',
    'member_removed' => 'Anggota sekolah berhasil dihapus.',
];
const LIFETIME_DATE = '9999-12-31';
const ORDER_DAYS = [30, 90, 180, 365];
const ORDER_LABELS = [
    'pending' => 'Belum pilih metode',
    'waiting_payment' => 'Menunggu pembayaran',
    'done' => 'Selesai',
    'cancelled' => 'Dibatalkan',
];
const SCHOOL_PLANS = [
    'school_pro_starter_monthly' => ['label' => 'School Pro Starter (Bulanan)', 'seats' => 15, 'days' => 30, 'price' => 130000],
    'school_pro_starter_yearly' => ['label' => 'School Pro Starter (Tahunan)', 'seats' => 15, 'days' => 365, 'price' => 1250000],
    'school_pro_medium_monthly' => ['label' => 'School Pro Medium (Bulanan)', 'seats' => 35, 'days' => 30, 'price' => 275000],
    'school_pro_medium_yearly' => ['label' => 'School Pro Medium (Tahunan)', 'seats' => 35, 'days' => 365, 'price' => 2575000],
    'school_pro_max_monthly' => ['label' => 'School Pro Max (Bulanan)', 'seats' => 70, 'days' => 30, 'price' => 450000],
    'school_pro_max_yearly' => ['label' => 'School Pro Max (Tahunan)', 'seats' => 70, 'days' => 365, 'price' => 4250000],
];
const ERR_MESSAGES = [
    'invalid_email' => 'Format email tidak valid.',
    'name_long' => 'Nama maksimal 100 karakter.',
    'school_name_long' => 'Nama sekolah maksimal 60 karakter.',
    'invalid_date' => 'Tanggal kadaluarsa tidak valid.',
    'invalid_order' => 'Pesanan tidak valid.',
    'order_inactive' => 'Pesanan ini sudah selesai atau dibatalkan.',
    'invalid_days' => 'Durasi akses PRO tidak valid.',
    'invalid_tier' => 'Tipe paket PRO tidak valid.',
    'invalid_seats' => 'Kuota email sekolah harus antara 1 sampai 500.',
    'invalid_school_plan' => 'Paket Sekolah tidak ditemukan.',
    'invalid_member' => 'Anggota sekolah tidak valid.',
    'empty_members' => 'Masukkan minimal satu alamat email anggota.',
    'too_many_members' => 'Maksimal menambahkan 70 email sekaligus.',
    'member_owner' => 'Email pemilik paket tidak perlu ditambahkan sebagai anggota.',
    'member_exists' => 'Semua email yang dimasukkan sudah terdaftar di paket sekolah ini.',
    'school_quota_full' => 'Kuota email sekolah tidak mencukupi. Tambah kuota atau hapus anggota lama.',
    'action' => 'Aksi tidak dikenal.',
    'db' => 'Terjadi masalah pada database. Coba lagi.',
];

function is_lifetime_date(string $ymd): bool
{
    return $ymd >= '2099-01-01';
}

function format_idr(int $amount): string
{
    return 'Rp ' . number_format($amount, 0, ',', '.');
}

function school_plan_label(string $code): string
{
    if (isset(SCHOOL_PLANS[$code])) {
        return SCHOOL_PLANS[$code]['label'];
    }
    return $code !== '' ? $code : 'Paket Sekolah';
}

function default_school_plan_code(int $seats, string $days): string
{
    $cycle = $days === '365' ? 'yearly' : 'monthly';
    if ($seats >= 70) {
        return 'school_pro_max_' . $cycle;
    }
    if ($seats >= 35) {
        return 'school_pro_medium_' . $cycle;
    }
    return 'school_pro_starter_' . $cycle;
}

function format_wa_url(string $phone): string
{
    $trimmed = trim($phone);
    if ($trimmed === '') {
        return '';
    }
    $hasPlus = str_starts_with($trimmed, '+');
    $digits = preg_replace('/\D+/', '', $trimmed) ?? '';
    if ($digits === '') {
        return '';
    }
    if (!$hasPlus && str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    }
    $len = strlen($digits);
    if ($len < 8 || $len > 16) {
        return '';
    }
    return 'https://wa.me/' . $digits;
}

/** Tabel whitelist, pesanan, & Paket Sekolah. Dibaca juga oleh aplikasi Ulanganku. */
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
        plan_tier TEXT NOT NULL DEFAULT \'individual\',
        max_seats INT NOT NULL DEFAULT 1,
        school_name TEXT NOT NULL DEFAULT \'\',
        customer_name TEXT NOT NULL DEFAULT \'\',
        customer_phone TEXT NOT NULL DEFAULT \'\',
        created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
        updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
    )');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS plan_code TEXT');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS plan_label TEXT');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS price_idr INT');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS duration_days INT');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS plan_tier TEXT NOT NULL DEFAULT \'individual\'');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS max_seats INT NOT NULL DEFAULT 1');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS school_name TEXT NOT NULL DEFAULT \'\'');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS customer_name TEXT NOT NULL DEFAULT \'\'');
    db_query('ALTER TABLE pro_orders ADD COLUMN IF NOT EXISTS customer_phone TEXT NOT NULL DEFAULT \'\'');

    db_query('CREATE TABLE IF NOT EXISTS pro_access (
        email TEXT PRIMARY KEY,
        name TEXT NOT NULL DEFAULT \'\',
        expires_on DATE NOT NULL,
        plan_tier TEXT NOT NULL DEFAULT \'individual\',
        max_seats INT NOT NULL DEFAULT 1,
        school_name TEXT NOT NULL DEFAULT \'\',
        created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
        updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
    )');
    db_query('ALTER TABLE pro_access ADD COLUMN IF NOT EXISTS plan_tier TEXT NOT NULL DEFAULT \'individual\'');
    db_query('ALTER TABLE pro_access ADD COLUMN IF NOT EXISTS max_seats INT NOT NULL DEFAULT 1');
    db_query('ALTER TABLE pro_access ADD COLUMN IF NOT EXISTS school_name TEXT NOT NULL DEFAULT \'\'');

    db_query('CREATE TABLE IF NOT EXISTS school_plans (
        id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
        owner_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
        owner_email TEXT NOT NULL UNIQUE,
        school_name TEXT NOT NULL DEFAULT \'\',
        plan_code TEXT NOT NULL DEFAULT \'school_pro_starter_monthly\',
        max_seats INT NOT NULL DEFAULT 15,
        inherit_branding BOOLEAN NOT NULL DEFAULT true,
        expires_on DATE NOT NULL,
        created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
        updated_at TIMESTAMPTZ NOT NULL DEFAULT now()
    )');
    db_query('CREATE TABLE IF NOT EXISTS school_plan_members (
        id UUID PRIMARY KEY DEFAULT gen_random_uuid(),
        plan_id UUID NOT NULL REFERENCES school_plans(id) ON DELETE CASCADE,
        member_email TEXT NOT NULL,
        role TEXT NOT NULL DEFAULT \'member\' CHECK (role IN (\'admin\', \'member\')),
        added_by_user_id TEXT REFERENCES users(id) ON DELETE SET NULL,
        created_at TIMESTAMPTZ NOT NULL DEFAULT now(),
        UNIQUE (plan_id, member_email)
    )');
    db_query('CREATE INDEX IF NOT EXISTS school_plan_members_email_idx ON school_plan_members (member_email)');
    db_query('CREATE INDEX IF NOT EXISTS school_plan_members_plan_idx ON school_plan_members (plan_id, created_at DESC)');
}

function read_email(string $field = 'email'): string
{
    $email = strtolower(trim((string) ($_POST[$field] ?? '')));
    if (!valid_email($email)) {
        throw new InvalidArgumentException('invalid_email');
    }
    return $email;
}

function read_uuid(string $field, string $errKey): string
{
    $id = strtolower(trim((string) ($_POST[$field] ?? '')));
    if (preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $id) !== 1) {
        throw new InvalidArgumentException($errKey);
    }
    return $id;
}

function read_date_ymd(string $field = 'expires_on'): string
{
    $expires = trim((string) ($_POST[$field] ?? ''));
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $expires);
    if ($date === false || $date->format('Y-m-d') !== $expires) {
        throw new InvalidArgumentException('invalid_date');
    }
    return $expires;
}

function read_plan_tier(string $field = 'plan_tier'): string
{
    $tier = trim((string) ($_POST[$field] ?? 'individual'));
    if (!in_array($tier, ['individual', 'school'], true)) {
        throw new InvalidArgumentException('invalid_tier');
    }
    return $tier;
}

function read_seats(string $field = 'max_seats', int $default = 15): int
{
    $raw = trim((string) ($_POST[$field] ?? ''));
    if ($raw === '') {
        return $default;
    }
    if (preg_match('/^\d+$/', $raw) !== 1) {
        throw new InvalidArgumentException('invalid_seats');
    }
    $seats = (int) $raw;
    if ($seats < 1 || $seats > 500) {
        throw new InvalidArgumentException('invalid_seats');
    }
    return $seats;
}

function read_school_name(string $field = 'school_name'): string
{
    $raw = preg_replace('/\s+/u', ' ', trim((string) ($_POST[$field] ?? ''))) ?? '';
    if (mb_strlen($raw) > 60) {
        throw new InvalidArgumentException('school_name_long');
    }
    return $raw;
}

function read_school_plan_code(string $field = 'plan_code', int $seats = 15, string $days = '30'): string
{
    $code = trim((string) ($_POST[$field] ?? ''));
    if (isset(SCHOOL_PLANS[$code])) {
        return $code;
    }
    return default_school_plan_code($seats, $days);
}

function save_access(): void
{
    $email = read_email();
    $name = trim((string) ($_POST['name'] ?? ''));
    if (mb_strlen($name) > 100) {
        throw new InvalidArgumentException('name_long');
    }
    $expires = read_date_ymd('expires_on');
    $tier = read_plan_tier();
    $today = "(now() AT TIME ZONE 'Asia/Jakarta')::date";

    if ($tier === 'school') {
        $maxSeats = read_seats('max_seats', 15);
        $schoolName = read_school_name('school_name');
        $planCode = read_school_plan_code('plan_code', $maxSeats, '30');

        db_query(
            "WITH pa AS (
                INSERT INTO pro_access (email, name, expires_on, plan_tier, max_seats, school_name)
                VALUES ($1, $2, $3::date, 'school', $4::int, $5)
                ON CONFLICT (email) DO UPDATE
                   SET name = EXCLUDED.name,
                       expires_on = EXCLUDED.expires_on,
                       plan_tier = 'school',
                       max_seats = EXCLUDED.max_seats,
                       school_name = EXCLUDED.school_name,
                       updated_at = now()
                RETURNING email, expires_on
            )
            INSERT INTO school_plans (owner_user_id, owner_email, school_name, plan_code, max_seats, expires_on)
            SELECT (SELECT id FROM users WHERE lower(email) = pa.email ORDER BY created_at DESC LIMIT 1),
                   pa.email, $5, $6, $4::int, pa.expires_on
              FROM pa
            ON CONFLICT (owner_email) DO UPDATE
               SET owner_user_id = COALESCE(school_plans.owner_user_id, EXCLUDED.owner_user_id),
                   school_name = EXCLUDED.school_name,
                   plan_code = EXCLUDED.plan_code,
                   max_seats = EXCLUDED.max_seats,
                   expires_on = EXCLUDED.expires_on,
                   updated_at = now()",
            [$email, $name, $expires, $maxSeats, $schoolName, $planCode]
        );
        return;
    }

    db_query(
        "WITH pa AS (
            INSERT INTO pro_access (email, name, expires_on, plan_tier, max_seats, school_name)
            VALUES ($1, $2, $3::date, 'individual', 1, '')
            ON CONFLICT (email) DO UPDATE
               SET name = EXCLUDED.name,
                   expires_on = EXCLUDED.expires_on,
                   plan_tier = 'individual',
                   max_seats = 1,
                   school_name = '',
                   updated_at = now()
            RETURNING email
        )
        UPDATE school_plans
           SET expires_on = {$today} - 1,
               updated_at = now()
          FROM pa
         WHERE school_plans.owner_email = pa.email
           AND school_plans.expires_on >= {$today}",
        [$email, $name, $expires]
    );
}

function delete_access(): void
{
    $email = read_email();
    db_query(
        'WITH pa AS (
            DELETE FROM pro_access WHERE email = $1
         )
         DELETE FROM school_plans WHERE owner_email = $1',
        [$email]
    );
}

/**
 * Tandai pesanan selesai dan aktifkan PRO (Individu atau Paket Sekolah) dalam SATU query atomik,
 * jadi tidak mungkin pesanan selesai tetapi akses atau school_plans gagal dibuat.
 */
function complete_order(): void
{
    $id = read_uuid('order_id', 'invalid_order');
    $rawDays = trim((string) ($_POST['days'] ?? ''));
    $tier = read_plan_tier();
    $today = "(now() AT TIME ZONE 'Asia/Jakarta')::date";
    $isLifetime = $rawDays === 'lifetime';

    if (!$isLifetime) {
        $days = (int) $rawDays;
        if (!in_array($days, ORDER_DAYS, true)) {
            throw new InvalidArgumentException('invalid_days');
        }
    }

    if ($tier === 'school') {
        $maxSeats = read_seats('max_seats', 15);
        $schoolName = read_school_name('school_name');
        $planCode = read_school_plan_code('plan_code', $maxSeats, $isLifetime ? '365' : $rawDays);

        if ($isLifetime) {
            $rows = db_query(
                "WITH o AS (
                    UPDATE pro_orders
                       SET status = 'done',
                           plan_tier = 'school',
                           max_seats = $2::int,
                           school_name = CASE WHEN $3 <> '' THEN $3 ELSE school_name END,
                           plan_code = COALESCE(NULLIF($4, ''), plan_code),
                           updated_at = now()
                     WHERE id = $1::uuid AND status IN ('pending', 'waiting_payment')
                    RETURNING user_id, lower(email) AS email, customer_name, plan_code, school_name
                ),
                pa AS (
                    INSERT INTO pro_access (email, name, expires_on, plan_tier, max_seats, school_name)
                    SELECT o.email,
                           COALESCE(NULLIF(o.customer_name, ''), (SELECT name FROM users WHERE lower(email) = o.email ORDER BY created_at DESC LIMIT 1), ''),
                           DATE '" . LIFETIME_DATE . "',
                           'school',
                           $2::int,
                           COALESCE(NULLIF($3, ''), NULLIF(o.school_name, ''), '')
                      FROM o
                    ON CONFLICT (email) DO UPDATE
                       SET name = CASE WHEN pro_access.name <> '' THEN pro_access.name ELSE EXCLUDED.name END,
                           expires_on = DATE '" . LIFETIME_DATE . "',
                           plan_tier = 'school',
                           max_seats = EXCLUDED.max_seats,
                           school_name = CASE WHEN EXCLUDED.school_name <> '' THEN EXCLUDED.school_name ELSE pro_access.school_name END,
                           updated_at = now()
                    RETURNING email, expires_on
                ),
                sp AS (
                    INSERT INTO school_plans (owner_user_id, owner_email, school_name, plan_code, max_seats, expires_on)
                    SELECT o.user_id,
                           pa.email,
                           COALESCE(NULLIF($3, ''), NULLIF(o.school_name, ''), ''),
                           COALESCE(NULLIF($4, ''), NULLIF(o.plan_code, ''), 'school_pro_starter_monthly'),
                           $2::int,
                           pa.expires_on
                      FROM o
                      JOIN pa ON pa.email = o.email
                    ON CONFLICT (owner_email) DO UPDATE
                       SET owner_user_id = COALESCE(school_plans.owner_user_id, EXCLUDED.owner_user_id),
                           school_name = CASE WHEN EXCLUDED.school_name <> '' THEN EXCLUDED.school_name ELSE school_plans.school_name END,
                           plan_code = EXCLUDED.plan_code,
                           max_seats = GREATEST(1, EXCLUDED.max_seats),
                           expires_on = DATE '" . LIFETIME_DATE . "',
                           updated_at = now()
                    RETURNING owner_email
                )
                SELECT pa.email FROM pa JOIN sp ON sp.owner_email = pa.email",
                [$id, $maxSeats, $schoolName, $planCode]
            );
        } else {
            $rows = db_query(
                "WITH o AS (
                    UPDATE pro_orders
                       SET status = 'done',
                           plan_tier = 'school',
                           max_seats = $3::int,
                           school_name = CASE WHEN $4 <> '' THEN $4 ELSE school_name END,
                           plan_code = COALESCE(NULLIF($5, ''), plan_code),
                           updated_at = now()
                     WHERE id = $1::uuid AND status IN ('pending', 'waiting_payment')
                    RETURNING user_id, lower(email) AS email, customer_name, plan_code, school_name
                ),
                pa AS (
                    INSERT INTO pro_access (email, name, expires_on, plan_tier, max_seats, school_name)
                    SELECT o.email,
                           COALESCE(NULLIF(o.customer_name, ''), (SELECT name FROM users WHERE lower(email) = o.email ORDER BY created_at DESC LIMIT 1), ''),
                           {$today} + $2::int,
                           'school',
                           $3::int,
                           COALESCE(NULLIF($4, ''), NULLIF(o.school_name, ''), '')
                      FROM o
                    ON CONFLICT (email) DO UPDATE
                       SET name = CASE WHEN pro_access.name <> '' THEN pro_access.name ELSE EXCLUDED.name END,
                           expires_on = CASE
                               WHEN pro_access.expires_on >= DATE '2099-01-01' THEN pro_access.expires_on
                               ELSE GREATEST(pro_access.expires_on, {$today}) + $2::int
                           END,
                           plan_tier = 'school',
                           max_seats = EXCLUDED.max_seats,
                           school_name = CASE WHEN EXCLUDED.school_name <> '' THEN EXCLUDED.school_name ELSE pro_access.school_name END,
                           updated_at = now()
                    RETURNING email, expires_on
                ),
                sp AS (
                    INSERT INTO school_plans (owner_user_id, owner_email, school_name, plan_code, max_seats, expires_on)
                    SELECT o.user_id,
                           pa.email,
                           COALESCE(NULLIF($4, ''), NULLIF(o.school_name, ''), ''),
                           COALESCE(NULLIF($5, ''), NULLIF(o.plan_code, ''), 'school_pro_starter_monthly'),
                           $3::int,
                           pa.expires_on
                      FROM o
                      JOIN pa ON pa.email = o.email
                    ON CONFLICT (owner_email) DO UPDATE
                       SET owner_user_id = COALESCE(school_plans.owner_user_id, EXCLUDED.owner_user_id),
                           school_name = CASE WHEN EXCLUDED.school_name <> '' THEN EXCLUDED.school_name ELSE school_plans.school_name END,
                           plan_code = EXCLUDED.plan_code,
                           max_seats = GREATEST(1, EXCLUDED.max_seats),
                           expires_on = CASE
                               WHEN school_plans.expires_on >= DATE '2099-01-01' THEN school_plans.expires_on
                               ELSE GREATEST(GREATEST(school_plans.expires_on, {$today}) + $2::int, EXCLUDED.expires_on)
                           END,
                           updated_at = now()
                    RETURNING owner_email
                )
                SELECT pa.email FROM pa JOIN sp ON sp.owner_email = pa.email",
                [$id, $days, $maxSeats, $schoolName, $planCode]
            );
        }
        if (!$rows) {
            throw new InvalidArgumentException('order_inactive');
        }
        return;
    }

    if ($isLifetime) {
        $rows = db_query(
            "WITH o AS (
                UPDATE pro_orders
                   SET status = 'done',
                       plan_tier = 'individual',
                       max_seats = 1,
                       updated_at = now()
                 WHERE id = $1::uuid AND status IN ('pending', 'waiting_payment')
                RETURNING lower(email) AS email, customer_name
            )
            INSERT INTO pro_access (email, name, expires_on, plan_tier, max_seats, school_name)
            SELECT o.email,
                   COALESCE(NULLIF(o.customer_name, ''), (SELECT name FROM users WHERE lower(email) = o.email ORDER BY created_at DESC LIMIT 1), ''),
                   DATE '" . LIFETIME_DATE . "',
                   'individual',
                   1,
                   ''
              FROM o
            ON CONFLICT (email) DO UPDATE
               SET name = CASE WHEN pro_access.name <> '' THEN pro_access.name ELSE EXCLUDED.name END,
                   expires_on = DATE '" . LIFETIME_DATE . "',
                   updated_at = now()
            RETURNING email",
            [$id]
        );
    } else {
        $rows = db_query(
            "WITH o AS (
                UPDATE pro_orders
                   SET status = 'done',
                       plan_tier = 'individual',
                       max_seats = 1,
                       updated_at = now()
                 WHERE id = $1::uuid AND status IN ('pending', 'waiting_payment')
                RETURNING lower(email) AS email, customer_name
            )
            INSERT INTO pro_access (email, name, expires_on, plan_tier, max_seats, school_name)
            SELECT o.email,
                   COALESCE(NULLIF(o.customer_name, ''), (SELECT name FROM users WHERE lower(email) = o.email ORDER BY created_at DESC LIMIT 1), ''),
                   {$today} + $2::int,
                   'individual',
                   1,
                   ''
              FROM o
            ON CONFLICT (email) DO UPDATE
               SET name = CASE WHEN pro_access.name <> '' THEN pro_access.name ELSE EXCLUDED.name END,
                   expires_on = CASE
                       WHEN pro_access.expires_on >= DATE '2099-01-01' THEN pro_access.expires_on
                       ELSE GREATEST(pro_access.expires_on, {$today}) + $2::int
                   END,
                   updated_at = now()
            RETURNING email",
            [$id, $days]
        );
    }
    if (!$rows) {
        throw new InvalidArgumentException('order_inactive');
    }
}

function cancel_order(): void
{
    $id = read_uuid('order_id', 'invalid_order');
    $rows = db_query(
        "UPDATE pro_orders SET status = 'cancelled', updated_at = now()
          WHERE id = $1::uuid AND status IN ('pending', 'waiting_payment') RETURNING id",
        [$id]
    );
    if (!$rows) {
        throw new InvalidArgumentException('order_inactive');
    }
}

function save_school_plan(): void
{
    $planId = read_uuid('plan_id', 'invalid_school_plan');
    $schoolName = read_school_name('school_name');
    $maxSeats = read_seats('max_seats', 15);
    $expires = read_date_ymd('expires_on');
    $inheritBranding = isset($_POST['inherit_branding']) && $_POST['inherit_branding'] === '1';
    $planCode = read_school_plan_code('plan_code', $maxSeats, '30');

    $rows = db_query(
        "WITH sp AS (
            UPDATE school_plans
               SET school_name = $2,
                   plan_code = $3,
                   max_seats = $4::int,
                   expires_on = $5::date,
                   inherit_branding = $6::boolean,
                   updated_at = now()
             WHERE id = $1::uuid
            RETURNING owner_email, school_name, max_seats, expires_on
        )
        INSERT INTO pro_access (email, name, expires_on, plan_tier, max_seats, school_name)
        SELECT sp.owner_email,
               COALESCE((SELECT name FROM users WHERE lower(email) = sp.owner_email ORDER BY created_at DESC LIMIT 1), ''),
               sp.expires_on,
               'school',
               sp.max_seats,
               sp.school_name
          FROM sp
        ON CONFLICT (email) DO UPDATE
           SET expires_on = EXCLUDED.expires_on,
               plan_tier = 'school',
               max_seats = EXCLUDED.max_seats,
               school_name = EXCLUDED.school_name,
               updated_at = now()
        RETURNING email",
        [$planId, $schoolName, $planCode, $maxSeats, $expires, $inheritBranding ? 'true' : 'false']
    );
    if (!$rows) {
        throw new InvalidArgumentException('invalid_school_plan');
    }
}

function delete_school_plan(): void
{
    $planId = read_uuid('plan_id', 'invalid_school_plan');
    $rows = db_query(
        'WITH d AS (
            DELETE FROM school_plans
             WHERE id = $1::uuid
            RETURNING owner_email
        ),
        pa AS (
            DELETE FROM pro_access
             WHERE email IN (SELECT owner_email FROM d)
        )
        SELECT owner_email FROM d',
        [$planId]
    );
    if (!$rows) {
        throw new InvalidArgumentException('invalid_school_plan');
    }
}

function add_school_members(): void
{
    $planId = read_uuid('plan_id', 'invalid_school_plan');
    $raw = (string) ($_POST['emails'] ?? '');
    $parts = preg_split('/[\s,;]+/', $raw, -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $emails = array_values(array_unique(array_filter(array_map(
        static fn (string $v): string => strtolower(trim($v)),
        $parts
    ), static fn (string $v): bool => $v !== '')));

    if (!$emails) {
        throw new InvalidArgumentException('empty_members');
    }
    if (count($emails) > 70) {
        throw new InvalidArgumentException('too_many_members');
    }
    foreach ($emails as $candidate) {
        if (!valid_email($candidate)) {
            throw new InvalidArgumentException('invalid_email');
        }
    }

    $planRows = db_query(
        'SELECT id, owner_email, max_seats FROM school_plans WHERE id = $1::uuid',
        [$planId]
    );
    if (!$planRows) {
        throw new InvalidArgumentException('invalid_school_plan');
    }
    $ownerEmail = strtolower(trim((string) ($planRows[0]['owner_email'] ?? '')));
    if (in_array($ownerEmail, $emails, true)) {
        throw new InvalidArgumentException('member_owner');
    }

    $existingRows = db_query(
        'SELECT member_email FROM school_plan_members WHERE plan_id = $1::uuid',
        [$planId]
    );
    $existingMap = [];
    foreach ($existingRows as $er) {
        $existingMap[strtolower((string) $er['member_email'])] = true;
    }
    $toInsert = array_values(array_filter($emails, static fn (string $m): bool => !isset($existingMap[$m])));
    if (!$toInsert) {
        throw new InvalidArgumentException('member_exists');
    }

    $inserted = db_query(
        "WITH plan_lock AS (
            SELECT id, max_seats
              FROM school_plans
             WHERE id = $1::uuid
             FOR UPDATE
        ),
        existing AS (
            SELECT count(*)::int AS cnt
              FROM school_plan_members
             WHERE plan_id = $1::uuid
        ),
        incoming AS (
            SELECT DISTINCT lower(trim(m)) AS member_email
              FROM jsonb_array_elements_text($2::jsonb) AS m
             WHERE NOT EXISTS (
                 SELECT 1 FROM school_plan_members cur
                  WHERE cur.plan_id = $1::uuid AND cur.member_email = lower(trim(m))
             )
        )
        INSERT INTO school_plan_members (plan_id, member_email, role)
        SELECT $1::uuid, i.member_email, 'member'
          FROM incoming i, plan_lock p, existing e
         WHERE (SELECT count(*) FROM incoming) > 0
           AND e.cnt + (SELECT count(*) FROM incoming) <= p.max_seats
        ON CONFLICT (plan_id, member_email) DO NOTHING
        RETURNING id",
        [$planId, json_encode($toInsert, JSON_THROW_ON_ERROR)]
    );
    if (!$inserted) {
        throw new InvalidArgumentException('school_quota_full');
    }
}

function remove_school_member(): void
{
    $planId = read_uuid('plan_id', 'invalid_school_plan');
    $memberId = read_uuid('member_id', 'invalid_member');
    $rows = db_query(
        'DELETE FROM school_plan_members WHERE id = $1::uuid AND plan_id = $2::uuid RETURNING id',
        [$memberId, $planId]
    );
    if (!$rows) {
        throw new InvalidArgumentException('invalid_member');
    }
}

// ---------- Aksi POST (Post/Redirect/Get) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $errAnchor = in_array($action, ['order_done', 'order_cancel'], true)
        ? '#pesanan'
        : (str_starts_with($action, 'school_') ? '#sekolah' : '');

    try {
        ensure_schema();
        if ($action === 'save') {
            save_access();
            redirect('/dashboard?ok=saved#akses');
        }
        if ($action === 'delete') {
            delete_access();
            redirect('/dashboard?ok=deleted#akses');
        }
        if ($action === 'order_done') {
            complete_order();
            redirect('/dashboard?ok=order_done#pesanan');
        }
        if ($action === 'order_cancel') {
            cancel_order();
            redirect('/dashboard?ok=order_cancel#pesanan');
        }
        if ($action === 'school_save') {
            save_school_plan();
            redirect('/dashboard?ok=school_saved#sekolah');
        }
        if ($action === 'school_delete') {
            delete_school_plan();
            redirect('/dashboard?ok=school_deleted#sekolah');
        }
        if ($action === 'school_member_add') {
            add_school_members();
            redirect('/dashboard?ok=member_added#sekolah');
        }
        if ($action === 'school_member_remove') {
            remove_school_member();
            redirect('/dashboard?ok=member_removed#sekolah');
        }
        redirect('/dashboard?err=action');
    } catch (InvalidArgumentException $ex) {
        redirect('/dashboard?err=' . $ex->getMessage() . $errAnchor);
    } catch (RuntimeException $ex) {
        error_log('Admin action failed: ' . $ex->getMessage());
        redirect('/dashboard?err=db' . $errAnchor);
    }
}

// ---------- Data untuk halaman ----------
$filterRaw = (string) ($_GET['filter'] ?? 'all');
$filter = in_array($filterRaw, ['all', 'active', 'expired'], true) ? $filterRaw : 'all';
$schoolFilterRaw = (string) ($_GET['school_filter'] ?? 'all');
$schoolFilter = in_array($schoolFilterRaw, ['all', 'active', 'expired'], true) ? $schoolFilterRaw : 'all';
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
$schoolPlans = [];
$schoolCounts = ['total' => 0, 'active' => 0, 'expired' => 0, 'used_seats' => 0, 'total_seats' => 0];
$membersByPlan = [];
$today = "(now() AT TIME ZONE 'Asia/Jakarta')::date";

$where = [];
$params = [];
if ($q !== '') {
    $params[] = '%' . like_escape($q) . '%';
    $n = count($params);
    $where[] = '(p.email ILIKE $' . $n . ' OR p.name ILIKE $' . $n . ' OR p.school_name ILIKE $' . $n . ')';
}
if ($filter === 'active') {
    $where[] = "p.expires_on >= {$today}";
}
if ($filter === 'expired') {
    $where[] = "p.expires_on < {$today}";
}
$whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$schoolWhere = [];
if ($schoolFilter === 'active') {
    $schoolWhere[] = "sp.expires_on >= {$today}";
}
if ($schoolFilter === 'expired') {
    $schoolWhere[] = "sp.expires_on < {$today}";
}
$schoolWhereSql = $schoolWhere ? 'WHERE ' . implode(' AND ', $schoolWhere) : '';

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
                (p.expires_on - {$today})::int AS days_left,
                p.plan_tier,
                p.max_seats,
                p.school_name,
                EXISTS(SELECT 1 FROM school_plans sp WHERE sp.owner_email = p.email) AS has_school_plan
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
                o.plan_code, o.plan_label, o.price_idr, o.duration_days,
                o.plan_tier, o.max_seats, o.school_name, o.customer_name, o.customer_phone,
                COALESCE(NULLIF(o.customer_name, ''), NULLIF(u.name, ''), '') AS name,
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

    $schoolPlans = db_query(
        "SELECT sp.id, sp.owner_email, sp.school_name, sp.plan_code, sp.max_seats, sp.inherit_branding,
                to_char(sp.expires_on, 'YYYY-MM-DD') AS expires_on,
                (sp.expires_on - {$today})::int AS days_left,
                COALESCE(NULLIF(pa.name, ''), u.name, '') AS owner_name,
                (SELECT count(*)::int FROM school_plan_members m WHERE m.plan_id = sp.id) AS used_seats
           FROM school_plans sp
           LEFT JOIN pro_access pa ON pa.email = sp.owner_email
           LEFT JOIN LATERAL (
                SELECT name FROM users WHERE lower(email) = sp.owner_email ORDER BY created_at DESC LIMIT 1
           ) u ON true
           {$schoolWhereSql}
          ORDER BY sp.expires_on DESC, sp.created_at DESC"
    );
    $sc = db_query(
        "SELECT count(*)::int AS total,
                count(*) FILTER (WHERE expires_on >= {$today})::int AS active,
                count(*) FILTER (WHERE expires_on < {$today})::int AS expired,
                COALESCE(sum(max_seats) FILTER (WHERE expires_on >= {$today}), 0)::int AS total_seats,
                (
                    SELECT count(*)::int
                      FROM school_plan_members m
                      JOIN school_plans sp2 ON sp2.id = m.plan_id
                     WHERE sp2.expires_on >= {$today}
                ) AS used_seats
           FROM school_plans"
    )[0] ?? [];
    foreach ($schoolCounts as $key => $_) {
        $schoolCounts[$key] = (int) ($sc[$key] ?? 0);
    }

    $memberRows = db_query(
        "SELECT m.id, m.plan_id, m.member_email, m.role,
                COALESCE(NULLIF(u.name, ''), '') AS user_name,
                (u.id IS NOT NULL) AS registered,
                to_char(m.created_at AT TIME ZONE 'Asia/Jakarta', 'YYYY-MM-DD') AS added_date
           FROM school_plan_members m
           LEFT JOIN LATERAL (
                SELECT id, name FROM users WHERE lower(email) = m.member_email ORDER BY created_at DESC LIMIT 1
           ) u ON true
          ORDER BY m.created_at DESC"
    );
    foreach ($memberRows as $mr) {
        $pid = (string) $mr['plan_id'];
        $membersByPlan[$pid][] = [
            'id' => (string) $mr['id'],
            'email' => (string) $mr['member_email'],
            'name' => (string) ($mr['user_name'] ?? ''),
            'registered' => $mr['registered'] === true || $mr['registered'] === 't' || $mr['registered'] === 1 || $mr['registered'] === '1',
            'addedDate' => format_date_id((string) $mr['added_date']),
        ];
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
$tabBase = ['q' => $q, 'orders' => $ordersTab, 'school_filter' => $schoolFilter];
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
      <a href="/dashboard#sekolah"><?= icon('building') ?> Paket Sekolah<?php if ($schoolCounts['active'] > 0): ?> <span class="nav-count nav-count-muted"><?= $schoolCounts['active'] ?></span><?php endif; ?></a>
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
          <h1>Akses PRO &amp; Paket Sekolah</h1>
          <p>Kelola pesanan PRO Individu, Paket Sekolah, kuota email anggota, dan whitelist PRO di Ulanganku.</p>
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
          <div class="metric-icon"><?= icon('trend') ?></div>
          <div>
            <span>PRO aktif</span>
            <strong><?= number_format($counts['active'], 0, ',', '.') ?></strong>
            <small><i class="live-dot"></i> <?= number_format($counts['total'], 0, ',', '.') ?> total whitelist</small>
          </div>
        </article>
        <article class="metric">
          <div class="metric-icon"><?= icon('building') ?></div>
          <div>
            <span>Paket Sekolah</span>
            <strong><?= number_format($schoolCounts['active'], 0, ',', '.') ?></strong>
            <small><?= number_format($schoolCounts['used_seats'], 0, ',', '.') ?> / <?= number_format($schoolCounts['total_seats'], 0, ',', '.') ?> kursi email terisi</small>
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
            <p>Tekan Selesai setelah DANA atau GoPay diterima, maka PRO Individu atau Paket Sekolah langsung aktif untuk pemesan.</p>
          </div>
        </div>
        <div class="list-toolbar">
          <nav class="tabs" aria-label="Filter pesanan">
            <?php
            $orderTabs = ['active' => 'Perlu diproses', 'done' => 'Selesai', 'cancelled' => 'Dibatalkan'];
            foreach ($orderTabs as $key => $label):
                $href = '/dashboard?' . http_build_query(['orders' => $key, 'filter' => $filter, 'school_filter' => $schoolFilter, 'q' => $q]) . '#pesanan';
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
            <p>Pesanan muncul di sini setelah pengguna mengirim checkout PRO di Ulanganku.</p>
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
                $oTier = (($order['plan_tier'] ?? '') === 'school' || str_starts_with($oPlanCode, 'school_pro_')) ? 'school' : 'individual';
                $oSeats = isset($order['max_seats']) && $order['max_seats'] !== null && (int) $order['max_seats'] > 0
                    ? (int) $order['max_seats']
                    : (SCHOOL_PLANS[$oPlanCode]['seats'] ?? ($oTier === 'school' ? 15 : 1));
                $oSchoolName = trim((string) ($order['school_name'] ?? ''));
                $oPhone = trim((string) ($order['customer_phone'] ?? ''));
                $oWaUrl = format_wa_url($oPhone);
                $oPlanSummary = $oPlanLabel !== ''
                    ? ($oPrice !== null ? $oPlanLabel . ' (' . format_idr($oPrice) . ')' : $oPlanLabel)
                    : '–';
                $oDefaultDays = $oPlanCode === 'lifetime'
                    ? 'lifetime'
                    : ($oDurationDays !== null && in_array($oDurationDays, ORDER_DAYS, true) ? (string) $oDurationDays : '30');
                $oActive = in_array($ost, ['pending', 'waiting_payment'], true);
                $oBadge = $ost === 'done' ? 'badge-published' : ($ost === 'cancelled' ? 'badge-closed' : 'badge-working');
                $oLabel = ORDER_LABELS[$ost] ?? $ost;
            ?>
              <div class="table-row order-cols row-with-actions">
                <span class="cell-main">
                  <b><?= e($oName !== '' ? $oName : $oEmail) ?></b>
                  <small class="truncate">
                    <?= e($oName !== '' ? $oEmail . ' · ' : '') ?>Kode <?= e(strtoupper(substr($oid, 0, 8))) ?>
                  </small>
                  <?php if ($oPhone !== '' || $oSchoolName !== ''): ?>
                    <small class="meta-line">
                      <?php if ($oPhone !== ''): ?>
                        <?php if ($oWaUrl !== ''): ?>
                          <a href="<?= e($oWaUrl) ?>" class="phone-link" target="_blank" rel="noopener noreferrer"><?= icon('phone', 12) ?> <?= e($oPhone) ?></a>
                        <?php else: ?>
                          <span><?= icon('phone', 12) ?> <?= e($oPhone) ?></span>
                        <?php endif; ?>
                      <?php endif; ?>
                      <?php if ($oSchoolName !== ''): ?>
                        <span><?= icon('building', 12) ?> <?= e($oSchoolName) ?></span>
                      <?php endif; ?>
                    </small>
                  <?php endif; ?>
                  <small class="show-sm"><?= e(($oPlanLabel !== '' ? $oPlanSummary . ' · ' : '') . ($oMethod !== '' ? $oMethod : 'Metode belum dipilih') . ' · ' . $oLabel) ?></small>
                </span>
                <span class="hide-sm cell-main">
                  <b><?= e($oPlanLabel !== '' ? $oPlanLabel : '–') ?></b>
                  <small class="meta-line">
                    <?php if ($oTier === 'school'): ?>
                      <em class="tier-pill tier-pill-school">Sekolah · <?= $oSeats ?> email</em>
                    <?php elseif ($oPlanLabel !== ''): ?>
                      <em class="tier-pill">Individu</em>
                    <?php endif; ?>
                    <?php if ($oPrice !== null): ?><span><?= e(format_idr($oPrice)) ?></span><?php endif; ?>
                  </small>
                </span>
                <span class="hide-sm"><?= e($oMethod !== '' ? $oMethod : '–') ?></span>
                <span class="hide-sm"><em class="badge <?= e($oBadge) ?>"><?= e($oLabel) ?></em></span>
                <span class="hide-sm"><?= e(format_date_id((string) $order['d']) . ', ' . (string) $order['t']) ?></span>
                <span class="row-actions">
                  <?php if ($oActive): ?>
                    <button type="button" class="btn btn-primary btn-sm" data-open="done-modal"
                            data-order-id="<?= e($oid) ?>"
                            data-email="<?= e($oEmail) ?>"
                            data-buyer="<?= e($oName !== '' ? $oName : $oEmail) ?>"
                            data-phone="<?= e($oPhone) ?>"
                            data-plan="<?= e($oPlanSummary) ?>"
                            data-plan-code="<?= e($oPlanCode) ?>"
                            data-plan-tier="<?= e($oTier) ?>"
                            data-max-seats="<?= e((string) $oSeats) ?>"
                            data-school-name="<?= e($oSchoolName) ?>"
                            data-days="<?= e($oDefaultDays) ?>">Selesai</button>
                    <button type="button" class="btn btn-outline btn-sm" data-open="cancel-modal"
                            data-order-id="<?= e($oid) ?>" data-email="<?= e($oEmail) ?>">Batal</button>
                  <?php endif; ?>
                </span>
              </div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>

      <section class="panel" id="sekolah">
        <div class="panel-heading">
          <div>
            <h2>Paket Sekolah</h2>
            <p>Kelola paket Pro Plan Sekolah, kuota kursi email, dan daftar guru anggota yang mewarisi akses PRO serta branding sekolah.</p>
          </div>
        </div>
        <div class="list-toolbar">
          <nav class="tabs" aria-label="Filter Paket Sekolah">
            <?php
            $schoolTabs = ['all' => 'Semua', 'active' => 'Aktif', 'expired' => 'Kadaluarsa'];
            foreach ($schoolTabs as $key => $label):
                $href = '/dashboard?' . http_build_query(['school_filter' => $key, 'orders' => $ordersTab, 'filter' => $filter, 'q' => $q]) . '#sekolah';
            ?>
              <a href="<?= e($href) ?>" class="tab<?= $schoolFilter === $key ? ' tab-on' : '' ?>" <?= $schoolFilter === $key ? 'aria-current="page"' : '' ?>>
                <?= e($label) ?> <span><?= $schoolCounts[$key] ?></span>
              </a>
            <?php endforeach; ?>
          </nav>
        </div>

        <?php if (!$schoolPlans): ?>
          <div class="empty-state">
            <div class="empty-icon"><?= icon('building', 22) ?></div>
            <h3><?= $schoolFilter !== 'all' ? 'Tidak ada Paket Sekolah' : 'Belum ada Paket Sekolah' ?></h3>
            <p><?= $schoolFilter !== 'all' ? 'Coba ubah tab filter Paket Sekolah.' : 'Aktifkan pesanan Pro Plan Sekolah atau tambah akses dengan tipe Paket Sekolah.' ?></p>
          </div>
        <?php else: ?>
          <div class="table">
            <div class="table-row table-head school-cols">
              <span>Sekolah &amp; Pemilik</span><span>Paket</span><span>Kuota email</span><span>Status</span><span>Kadaluarsa</span><span></span>
            </div>
            <?php foreach ($schoolPlans as $sp):
                $spId = (string) $sp['id'];
                $spOwnerEmail = (string) $sp['owner_email'];
                $spOwnerName = trim((string) ($sp['owner_name'] ?? ''));
                $spSchoolName = trim((string) ($sp['school_name'] ?? ''));
                $spPlanCode = (string) ($sp['plan_code'] ?? 'school_pro_starter_monthly');
                $spMaxSeats = max(1, (int) $sp['max_seats']);
                $spUsedSeats = (int) $sp['used_seats'];
                $spInherit = $sp['inherit_branding'] === true || $sp['inherit_branding'] === 't' || $sp['inherit_branding'] === 1 || $sp['inherit_branding'] === '1';
                $spExpires = (string) $sp['expires_on'];
                $spDays = (int) $sp['days_left'];
                $spLifetime = is_lifetime_date($spExpires);
                $spActive = $spLifetime || $spDays >= 0;
                $spMembers = $membersByPlan[$spId] ?? [];
                $spTitle = $spSchoolName !== '' ? $spSchoolName : ($spOwnerName !== '' ? $spOwnerName : $spOwnerEmail);
            ?>
              <div class="table-row school-cols row-with-actions">
                <span class="cell-main">
                  <b><?= e($spTitle) ?></b>
                  <small class="truncate"><?= e($spOwnerName !== '' ? $spOwnerName . ' · ' : '') ?><?= e($spOwnerEmail) ?></small>
                  <small class="show-sm"><?= e(school_plan_label($spPlanCode) . ' · ' . $spUsedSeats . '/' . $spMaxSeats . ' email') ?></small>
                </span>
                <span class="hide-sm cell-main">
                  <b><?= e(school_plan_label($spPlanCode)) ?></b>
                  <small><?= $spInherit ? 'Warisi branding aktif' : 'Branding pribadi anggota' ?></small>
                </span>
                <span class="hide-sm">
                  <span class="seat-meter"><?= $spUsedSeats ?> / <?= $spMaxSeats ?> email</span>
                </span>
                <span>
                  <?php if ($spLifetime): ?>
                    <em class="badge badge-published">Selamanya</em>
                  <?php elseif ($spActive && $spDays <= 7): ?>
                    <em class="badge badge-working">Aktif</em>
                  <?php elseif ($spActive): ?>
                    <em class="badge badge-published">Aktif</em>
                  <?php else: ?>
                    <em class="badge badge-closed">Kadaluarsa</em>
                  <?php endif; ?>
                </span>
                <span class="hide-sm">
                  <?= $spLifetime ? 'Selamanya' : e(format_date_id($spExpires)) ?>
                </span>
                <span class="row-actions">
                  <button type="button" class="btn btn-outline btn-sm"
                          data-open="school-members-modal"
                          data-plan-id="<?= e($spId) ?>"
                          data-school-title="<?= e($spTitle) ?>"
                          data-owner-email="<?= e($spOwnerEmail) ?>"
                          data-used-seats="<?= e((string) $spUsedSeats) ?>"
                          data-max-seats="<?= e((string) $spMaxSeats) ?>"
                          data-members="<?= e(json_encode($spMembers, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)) ?>">
                    Anggota (<?= $spUsedSeats ?>)
                  </button>
                  <button type="button" class="icon-button" title="Ubah Paket Sekolah" aria-label="Ubah Paket Sekolah <?= e($spOwnerEmail) ?>"
                          data-open="school-edit-modal"
                          data-plan-id="<?= e($spId) ?>"
                          data-owner-email="<?= e($spOwnerEmail) ?>"
                          data-school-name="<?= e($spSchoolName) ?>"
                          data-plan-code="<?= e($spPlanCode) ?>"
                          data-max-seats="<?= e((string) $spMaxSeats) ?>"
                          data-expires="<?= e($spExpires) ?>"
                          data-inherit-branding="<?= $spInherit ? '1' : '0' ?>"><?= icon('edit', 16) ?></button>
                  <button type="button" class="icon-button icon-danger" title="Cabut Paket Sekolah" aria-label="Cabut Paket Sekolah <?= e($spOwnerEmail) ?>"
                          data-open="school-delete-modal"
                          data-plan-id="<?= e($spId) ?>"
                          data-school-title="<?= e($spTitle) ?>"
                          data-owner-email="<?= e($spOwnerEmail) ?>"
                          data-used-seats="<?= e((string) $spUsedSeats) ?>"><?= icon('trash', 16) ?></button>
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
                $href = '/dashboard?' . http_build_query(['filter' => $key] + $tabBase) . '#akses';
                $countKey = $key === 'all' ? 'total' : $key;
            ?>
              <a href="<?= e($href) ?>" class="tab<?= $filter === $key ? ' tab-on' : '' ?>" <?= $filter === $key ? 'aria-current="page"' : '' ?>>
                <?= e($label) ?> <span><?= $counts[$countKey] ?></span>
              </a>
            <?php endforeach; ?>
          </nav>

          <form class="search-field" method="get" action="/dashboard" role="search">
            <input type="hidden" name="filter" value="<?= e($filter) ?>">
            <input type="hidden" name="orders" value="<?= e($ordersTab) ?>">
            <input type="hidden" name="school_filter" value="<?= e($schoolFilter) ?>">
            <?= icon('search', 16) ?>
            <input type="search" name="q" value="<?= e($q) ?>" placeholder="Cari nama, email, atau sekolah..." aria-label="Cari nama, email, atau sekolah" maxlength="80">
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
                $tier = (($row['plan_tier'] ?? 'individual') === 'school') ? 'school' : 'individual';
                $seats = max(1, (int) ($row['max_seats'] ?? 1));
                $schoolName = trim((string) ($row['school_name'] ?? ''));
                $hasSchoolPlan = $row['has_school_plan'] === true || $row['has_school_plan'] === 't' || $row['has_school_plan'] === 1 || $row['has_school_plan'] === '1';
                $lifetime = is_lifetime_date($expires);
                $active = $lifetime || $days >= 0;
            ?>
              <div class="table-row student-cols row-with-actions">
                <span class="cell-main">
                  <b><?= e($name !== '' ? $name : 'Belum login') ?></b>
                  <?php if ($tier === 'school' || $hasSchoolPlan): ?>
                    <small class="meta-line">
                      <em class="tier-pill tier-pill-school">Sekolah · <?= $seats ?> email</em>
                      <?php if ($schoolName !== ''): ?><span><?= e($schoolName) ?></span><?php endif; ?>
                    </small>
                  <?php endif; ?>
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
                          data-expires="<?= e($expires) ?>"
                          data-plan-tier="<?= e($tier) ?>"
                          data-max-seats="<?= e((string) $seats) ?>"
                          data-school-name="<?= e($schoolName) ?>"><?= icon('edit', 16) ?></button>
                  <button type="button" class="icon-button icon-danger" title="Cabut akses" aria-label="Cabut <?= e($email) ?>"
                          data-open="delete-modal"
                          data-email="<?= e($email) ?>"
                          data-has-school="<?= $hasSchoolPlan ? '1' : '0' ?>"><?= icon('trash', 16) ?></button>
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
          <span>Tipe akses</span>
          <select class="select" name="plan_tier" id="field-tier">
            <option value="individual">PRO Individu (1 email)</option>
            <option value="school">Pro Plan Sekolah (berbagi kuota email)</option>
          </select>
        </label>
        <div class="school-fields" id="form-school-fields" hidden>
          <label class="field">
            <span>Paket Sekolah</span>
            <select class="select" name="plan_code" id="field-school-plan">
              <?php foreach (SCHOOL_PLANS as $code => $meta): ?>
                <option value="<?= e($code) ?>" data-seats="<?= e((string) $meta['seats']) ?>" data-days="<?= e((string) $meta['days']) ?>">
                  <?= e($meta['label']) ?> · <?= $meta['seats'] ?> email
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <div class="field-row">
            <label class="field">
              <span>Kuota email</span>
              <input class="plain-input" type="number" name="max_seats" id="field-seats" min="1" max="500" value="15">
            </label>
            <label class="field">
              <span>Nama sekolah <small>(opsional)</small></span>
              <input class="plain-input" type="text" name="school_name" id="field-school-name" maxlength="60" autocomplete="off">
            </label>
          </div>
        </div>
        <label class="field">
          <span>Tanggal kadaluarsa</span>
          <input class="plain-input" type="date" name="expires_on" id="field-expires" required value="<?= e($defaultExpiry) ?>">
        </label>
        <div class="chip-row">
          <button type="button" class="chip" data-add-days="30" data-target="field-expires">+1 bulan</button>
          <button type="button" class="chip" data-add-days="90" data-target="field-expires">+3 bulan</button>
          <button type="button" class="chip" data-add-days="365" data-target="field-expires">+1 tahun</button>
          <button type="button" class="chip" data-set-date="<?= e(LIFETIME_DATE) ?>" data-target="field-expires">Selamanya</button>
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
        <p class="modal-text mt-xs" id="done-buyer-row" hidden>Pemesan: <b id="done-buyer"></b></p>
        <p class="modal-text mt-xs" id="done-plan-row" hidden>Paket dipilih: <b id="done-plan"></b></p>
        <label class="field mt-md">
          <span>Durasi akses PRO</span>
          <select class="select" name="days" id="done-days">
            <option value="30" selected>Bulanan / 1 Bulan (30 hari)</option>
            <option value="90">3 Bulan (90 hari)</option>
            <option value="180">6 Bulan (180 hari)</option>
            <option value="365">Tahunan / 1 Tahun (365 hari)</option>
            <option value="lifetime">Pro Selamanya (Lifetime)</option>
          </select>
          <small>Durasi otomatis menyesuaikan paket pesanan. Jika email sudah punya PRO aktif, durasi ditambahkan dari tanggal kadaluarsa saat ini.</small>
        </label>
        <label class="field">
          <span>Tipe paket</span>
          <select class="select" name="plan_tier" id="done-tier">
            <option value="individual">PRO Individu (1 email)</option>
            <option value="school">Pro Plan Sekolah (kuota email + anggota)</option>
          </select>
        </label>
        <div class="school-fields" id="done-school-fields" hidden>
          <label class="field">
            <span>Paket Sekolah</span>
            <select class="select" name="plan_code" id="done-school-plan">
              <?php foreach (SCHOOL_PLANS as $code => $meta): ?>
                <option value="<?= e($code) ?>" data-seats="<?= e((string) $meta['seats']) ?>" data-days="<?= e((string) $meta['days']) ?>">
                  <?= e($meta['label']) ?> · <?= $meta['seats'] ?> email
                </option>
              <?php endforeach; ?>
            </select>
          </label>
          <div class="field-row">
            <label class="field">
              <span>Kuota email</span>
              <input class="plain-input" type="number" name="max_seats" id="done-seats" min="1" max="500" value="15">
            </label>
            <label class="field">
              <span>Nama sekolah <small>(opsional)</small></span>
              <input class="plain-input" type="text" name="school_name" id="done-school-name" maxlength="60" autocomplete="off">
            </label>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close>Batal</button>
        <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Ya, selesai</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal ubah Paket Sekolah -->
<div class="modal-backdrop" id="school-edit-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="school-edit-title">
    <form method="post" action="/dashboard" class="modal-form">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="school_save">
      <input type="hidden" name="plan_id" id="school-edit-id" value="">
      <div class="modal-header">
        <div class="modal-title">
          <div class="modal-icon"><?= icon('building', 18) ?></div>
          <div>
            <h2 id="school-edit-title">Ubah Paket Sekolah</h2>
            <p>Pemilik: <b id="school-edit-owner"></b></p>
          </div>
        </div>
        <button type="button" class="icon-button" aria-label="Tutup" data-close><?= icon('close', 18) ?></button>
      </div>
      <div class="modal-body">
        <label class="field">
          <span>Nama sekolah</span>
          <input class="plain-input" type="text" name="school_name" id="school-edit-name" maxlength="60" autocomplete="off" placeholder="Contoh: SMAN 1 Nusantara">
        </label>
        <label class="field">
          <span>Paket Sekolah</span>
          <select class="select" name="plan_code" id="school-edit-plan">
            <?php foreach (SCHOOL_PLANS as $code => $meta): ?>
              <option value="<?= e($code) ?>" data-seats="<?= e((string) $meta['seats']) ?>" data-days="<?= e((string) $meta['days']) ?>">
                <?= e($meta['label']) ?> · <?= $meta['seats'] ?> email
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Kuota email maksimal</span>
          <input class="plain-input" type="number" name="max_seats" id="school-edit-seats" min="1" max="500" required value="15">
        </label>
        <label class="field">
          <span>Tanggal kadaluarsa</span>
          <input class="plain-input" type="date" name="expires_on" id="school-edit-expires" required value="<?= e($defaultExpiry) ?>">
        </label>
        <div class="chip-row">
          <button type="button" class="chip" data-add-days="30" data-target="school-edit-expires">+1 bulan</button>
          <button type="button" class="chip" data-add-days="365" data-target="school-edit-expires">+1 tahun</button>
        </div>
        <label class="checkbox-field mt-md">
          <input type="checkbox" name="inherit_branding" id="school-edit-inherit" value="1">
          <span>Wariskan branding sekolah (logo, nama sekolah, warna aksen) ke anggota</span>
        </label>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close>Batal</button>
        <button type="submit" class="btn btn-primary"><?= icon('check', 16) ?> Simpan</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal kelola anggota Paket Sekolah -->
<div class="modal-backdrop" id="school-members-modal" hidden>
  <div class="modal modal-wide" role="dialog" aria-modal="true" aria-labelledby="school-members-title">
    <div class="modal-header">
      <div class="modal-title">
        <div class="modal-icon"><?= icon('user-plus', 18) ?></div>
        <div>
          <h2 id="school-members-title">Anggota Paket Sekolah</h2>
          <p><span id="school-members-school"></span> · Pemilik: <b id="school-members-owner"></b> · Kuota <b id="school-members-quota"></b></p>
        </div>
      </div>
      <button type="button" class="icon-button" aria-label="Tutup" data-close><?= icon('close', 18) ?></button>
    </div>
    <div class="modal-body">
      <form method="post" action="/dashboard" class="modal-form" id="school-member-add-form">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <input type="hidden" name="action" value="school_member_add">
        <input type="hidden" name="plan_id" id="school-members-plan-id" value="">
        <label class="field">
          <span>Tambah email anggota</span>
          <textarea class="plain-input textarea" name="emails" id="school-members-input" rows="3" placeholder="guru1@sekolah.sch.id, guru2@sekolah.sch.id"></textarea>
          <small>Pisahkan beberapa email dengan koma, spasi, atau baris baru (maksimal 70 email per kirim).</small>
        </label>
        <div class="inline-submit">
          <button type="submit" class="btn btn-primary btn-sm"><?= icon('plus', 15) ?> Tambah anggota</button>
        </div>
      </form>

      <div class="member-section mt-md">
        <h3 class="member-heading">Daftar anggota terdaftar</h3>
        <div id="school-members-list" class="member-list"></div>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn btn-outline" data-close>Tutup</button>
    </div>
  </div>
</div>

<!-- Modal cabut Paket Sekolah -->
<div class="modal-backdrop" id="school-delete-modal" hidden>
  <div class="modal" role="dialog" aria-modal="true" aria-labelledby="school-delete-title">
    <form method="post" action="/dashboard" class="modal-form">
      <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
      <input type="hidden" name="action" value="school_delete">
      <input type="hidden" name="plan_id" id="school-delete-id" value="">
      <div class="modal-header">
        <div class="modal-title">
          <div class="modal-icon"><?= icon('trash', 18) ?></div>
          <div>
            <h2 id="school-delete-title">Cabut Paket Sekolah?</h2>
            <p>Tindakan ini tidak bisa dibatalkan.</p>
          </div>
        </div>
        <button type="button" class="icon-button" aria-label="Tutup" data-close><?= icon('close', 18) ?></button>
      </div>
      <div class="modal-body">
        <p class="modal-text">Paket sekolah <b id="school-delete-name"></b> (<span id="school-delete-owner"></span>) beserta <b id="school-delete-count"></b> anggota akan kehilangan akses PRO.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline" data-close>Batal</button>
        <button type="submit" class="btn btn-danger">Ya, cabut</button>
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
        <p class="modal-text mt-sm text-bad" id="delete-school-warn" hidden>Perhatian: email ini adalah pemilik Paket Sekolah. Mencabut aksesnya juga menghapus Paket Sekolah dan seluruh anggotanya.</p>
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
