<?php
declare(strict_types=1);
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    http_response_code(404);
    exit;
}

function promo_code_value(mixed $raw): string
{
    $code = strtoupper(trim((string) $raw));
    if (!preg_match('/^[A-Z0-9][A-Z0-9_-]{2,31}$/D', $code)) {
        throw new InvalidArgumentException('Kode harus 3–32 karakter A–Z, angka, _ atau -.');
    }
    return $code;
}

function save_promo_code(string $admin): void
{
    $code = promo_code_value($_POST['code'] ?? '');
    $plan = (string) ($_POST['plan'] ?? '');
    $kind = (string) ($_POST['kind'] ?? '');
    $amount = (string) ($_POST['amount'] ?? '');
    $enabled = isset($_POST['enabled']) ? 'true' : 'false';
    $start = discount_date($_POST['starts_at'] ?? '');
    $end = discount_date($_POST['ends_at'] ?? '');
    if (!isset(DISCOUNT_PLANS[$plan]) || !in_array($kind, ['percent','fixed'], true)
        || !preg_match('/^[1-9][0-9]{0,8}$/D', $amount) || ($kind === 'percent' && (int) $amount > 99)
        || ($start && $end && $end <= $start)) {
        throw new InvalidArgumentException('Pengaturan kode promo tidak valid.');
    }
    $rows = discount_db("WITH saved AS (
      INSERT INTO pro_promo_codes(code,plan_code,kind,amount,enabled,starts_at,ends_at)
      VALUES (\$1,\$2,\$3,\$4::int,\$5::boolean,\$6::timestamptz,\$7::timestamptz)
      ON CONFLICT(code) DO UPDATE SET plan_code=EXCLUDED.plan_code,kind=EXCLUDED.kind,
        amount=EXCLUDED.amount,enabled=EXCLUDED.enabled,starts_at=EXCLUDED.starts_at,
        ends_at=EXCLUDED.ends_at,updated_at=now() RETURNING *
    ) INSERT INTO pro_discount_audit(actor,plan_code,action,rule)
      SELECT \$8,'promo:'||code,'save_promo',to_jsonb(saved) FROM saved RETURNING id",
      [$code,$plan,$kind,$amount,$enabled,$start,$end,$admin]);
    if (!$rows) throw new RuntimeException('Kode promo gagal disimpan.');
}

function disable_promo_code(string $admin): void
{
    $code = promo_code_value($_POST['code'] ?? '');
    $rows = discount_db("WITH saved AS (
      UPDATE pro_promo_codes SET enabled=false,updated_at=now() WHERE code=\$1 RETURNING *
    ) INSERT INTO pro_discount_audit(actor,plan_code,action,rule)
      SELECT \$2,'promo:'||code,'disable_promo',to_jsonb(saved) FROM saved RETURNING id", [$code,$admin]);
    if (!$rows) throw new InvalidArgumentException('Kode promo tidak ditemukan.');
}
