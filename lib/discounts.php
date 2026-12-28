<?php
declare(strict_types=1);

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    http_response_code(404);
    exit;
}

const DISCOUNT_PLANS = [
    'all' => 'Semua paket',
    '1_month' => 'PRO 1 Bulan',
    '3_months' => 'PRO 3 Bulan',
    'lifetime' => 'PRO Lifetime',
    'school_pro_starter_monthly' => 'School Starter Bulanan',
    'school_pro_starter_yearly' => 'School Starter Tahunan',
    'school_pro_medium_monthly' => 'School Medium Bulanan',
    'school_pro_medium_yearly' => 'School Medium Tahunan',
    'school_pro_max_monthly' => 'School Max Bulanan',
    'school_pro_max_yearly' => 'School Max Tahunan',
];

function discount_db(string $sql, array $params = []): array
{
    $connection = env_required('AI_DATABASE_URL');
    $host = parse_url($connection, PHP_URL_HOST);
    if (!is_string($host) || $host === '') throw new RuntimeException('AI_DATABASE_URL tidak valid.');
    $ch = curl_init('https://' . str_replace('-pooler', '', $host) . '/sql');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['query' => $sql, 'params' => array_values($params)], JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Neon-Connection-String: ' . $connection],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = is_string($body) ? json_decode($body, true) : null;
    if ($status >= 400 || !is_array($data)) throw new RuntimeException('Query diskon gagal.');
    return $data['rows'] ?? [];
}

function discount_database_help(): string
{
    if (trim((string) getenv('AI_DATABASE_URL')) === '') {
        return 'AI_DATABASE_URL belum diatur. Tambahkan URL database AI pada environment Ulanganku Admin.';
    }
    return 'Database diskon belum dapat diakses. Pastikan AI_DATABASE_URL tersedia dan jalankan discount-schema.sql pada database AI.';
}

function discount_date(mixed $value): ?string
{
    $s = trim((string) $value);
    if ($s === '') return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $s, new DateTimeZone('Asia/Jakarta'));
    if (!$date || $date->format('Y-m-d\TH:i') !== $s) throw new InvalidArgumentException('Waktu tidak valid.');
    return $date->format(DateTimeInterface::ATOM);
}

function save_discount(string $admin): void
{
    $plan = (string) ($_POST['plan'] ?? '');
    $kind = (string) ($_POST['kind'] ?? '');
    $amount = (string) ($_POST['amount'] ?? '');
    $label = trim((string) ($_POST['label'] ?? ''));
    $enabled = isset($_POST['enabled']) ? 'true' : 'false';
    $start = discount_date($_POST['starts_at'] ?? '');
    $end = discount_date($_POST['ends_at'] ?? '');
    if (!isset(DISCOUNT_PLANS[$plan]) || !in_array($kind, ['percent','fixed'], true)
        || !preg_match('/^[1-9][0-9]{0,8}$/D', $amount) || ($kind === 'percent' && (int) $amount > 99)
        || preg_match('/^.{0,80}$/usD', $label) !== 1 || ($start && $end && $end <= $start)) {
        throw new InvalidArgumentException('Pengaturan diskon tidak valid.');
    }
    $rows = discount_db("WITH saved AS (
      INSERT INTO pro_discounts(plan_code,label,kind,amount,enabled,starts_at,ends_at)
      VALUES (\$1,\$2,\$3,\$4::int,\$5::boolean,\$6::timestamptz,\$7::timestamptz)
      ON CONFLICT(plan_code) DO UPDATE SET label=EXCLUDED.label,kind=EXCLUDED.kind,amount=EXCLUDED.amount,
        enabled=EXCLUDED.enabled,starts_at=EXCLUDED.starts_at,ends_at=EXCLUDED.ends_at,updated_at=now()
      RETURNING *
    ) INSERT INTO pro_discount_audit(actor,plan_code,action,rule)
      SELECT \$8,plan_code,'save',to_jsonb(saved) FROM saved RETURNING id",
      [$plan,$label,$kind,$amount,$enabled,$start,$end,$admin]);
    if (!$rows) throw new RuntimeException('Diskon gagal disimpan.');
}

function disable_discount(string $admin): void
{
    $plan = (string) ($_POST['plan'] ?? '');
    if (!isset(DISCOUNT_PLANS[$plan])) throw new InvalidArgumentException('Paket tidak valid.');
    $rows = discount_db("WITH saved AS (
      UPDATE pro_discounts SET enabled=false,updated_at=now() WHERE plan_code=\$1 RETURNING *
    ) INSERT INTO pro_discount_audit(actor,plan_code,action,rule)
      SELECT \$2,plan_code,'disable',to_jsonb(saved) FROM saved RETURNING id", [$plan,$admin]);
    if (!$rows) throw new InvalidArgumentException('Diskon tidak ditemukan.');
}
