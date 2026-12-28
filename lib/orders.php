<?php
declare(strict_types=1);

if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    http_response_code(404);
    exit;
}

function order_alt_env(): ?string
{
    foreach (['ALT_DATABASE_URL', 'ALT_POSTGRES_URL', 'DATABASE_URL_ALT'] as $key) {
        $value = getenv($key);
        if ($value !== false && trim($value) !== '' && trim($value) !== trim((string) getenv('DATABASE_URL'))) return $key;
    }
    return null;
}

function order_pro_query(string $sql, array $params = [], string $source = 'main'): array
{
    if ($source === 'main') return db_query($sql, $params);
    $env = order_alt_env();
    if ($source !== 'alt' || $env === null) throw new InvalidArgumentException('invalid_order');
    return db_query($sql, $params, $env);
}

function order_source(): string
{
    $source = (string) ($_POST['order_source'] ?? 'main');
    if (!in_array($source, ['main','alt'], true) || ($source === 'alt' && order_alt_env() === null)) {
        throw new InvalidArgumentException('invalid_order');
    }
    return $source;
}

function order_list_pro(string $where, string $source): array
{
    return order_pro_query("SELECT o.id,o.email,o.status,o.payment_method,o.plan_code,o.plan_label,o.price_idr,
      o.duration_days,o.created_at,COALESCE(to_jsonb(o)->>'plan_tier','individual') AS plan_tier,
      COALESCE(NULLIF(u.name,''),'') AS name,
      to_char(o.created_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD') AS d,
      to_char(o.created_at AT TIME ZONE 'Asia/Jakarta','HH24:MI') AS t,
      to_char((o.created_at + interval '30 minutes') AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD HH24:MI') AS deadline,
      (o.created_at + interval '30 minutes' <= now() AND o.status IN ('pending','waiting_payment')) AS expired
      FROM pro_orders o LEFT JOIN users u ON u.id=o.user_id
      WHERE {$where} ORDER BY o.created_at DESC LIMIT 50", [], $source);
}

function order_count_pro(string $source): array
{
    return order_pro_query("SELECT
      count(*) FILTER (WHERE status IN ('pending','waiting_payment') AND created_at + interval '30 minutes' > now())::int AS active,
      count(*) FILTER (WHERE status='done')::int AS done,
      count(*) FILTER (WHERE status='cancelled' OR (status IN ('pending','waiting_payment') AND created_at + interval '30 minutes' <= now()))::int AS cancelled
      FROM pro_orders", [], $source)[0] ?? [];
}

function order_ai_query(string $sql, array $params = []): array
{
    return db_query($sql, $params, 'AI_DATABASE_URL');
}

function order_credit_database_help(): string
{
    if (trim((string) getenv('AI_DATABASE_URL')) === '') {
        return 'AI_DATABASE_URL belum diatur pada environment Ulanganku Admin.';
    }
    return 'Pesanan kredit belum dapat dimuat. Jalankan ai-schema.sql dan ai-admin-schema.sql pada AI_DATABASE_URL.';
}

function order_received_at(): string
{
    $raw = trim((string) ($_POST['received_at'] ?? ''));
    $format = strlen($raw) === 16 ? 'Y-m-d\TH:i' : 'Y-m-d\TH:i:s';
    $date = DateTimeImmutable::createFromFormat('!' . $format, $raw, new DateTimeZone('Asia/Jakarta'));
    if (!$date || $date->format($format) !== $raw) {
        throw new InvalidArgumentException('payment_time');
    }
    return $date->format(DateTimeInterface::ATOM);
}

function complete_credit_order(string $id, string $admin): void
{
    $received = order_received_at();
    $rows = order_ai_query("WITH eligible AS (
        SELECT id FROM ai_topup_orders WHERE id=\$1::uuid AND status='pending'
          AND \$3::timestamptz >= created_at AND \$3::timestamptz < created_at + interval '30 minutes'
          AND \$3::timestamptz <= now() FOR UPDATE
      ), confirmed AS (
        SELECT id, ai_confirm_topup(id,\$2) AS ok FROM eligible
      ) INSERT INTO admin_payment_receipts(order_id,kind,received_at,verified_by)
        SELECT id,'credit',\$3::timestamptz,\$2 FROM confirmed WHERE ok
        RETURNING order_id", [$id,$admin,$received]);
    if (!$rows) throw new InvalidArgumentException('payment_time');
}

function cancel_credit_order(string $id): void
{
    $rows = order_ai_query("UPDATE ai_topup_orders SET status='cancelled'
      WHERE id=\$1::uuid AND status='pending' RETURNING id", [$id]);
    if (!$rows) throw new InvalidArgumentException('order_inactive');
}

function order_list_credit(string $tab): array
{
    $where = [
        'active' => "o.status='pending' AND o.created_at + interval '30 minutes' > now()",
        'done' => "o.status='confirmed'",
        'cancelled' => "o.status='cancelled' OR (o.status='pending' AND o.created_at + interval '30 minutes' <= now())",
    ][$tab];
    return order_ai_query("SELECT o.id,o.email,o.status,NULL AS payment_method,o.plan_code,
      p.label AS plan_label,o.price_idr,NULL AS duration_days,'' AS name,
      o.credits,o.school_id,o.created_at,
      to_char(o.created_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD') AS d,
      to_char(o.created_at AT TIME ZONE 'Asia/Jakarta','HH24:MI') AS t,
      to_char((o.created_at + interval '30 minutes') AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD HH24:MI') AS deadline,
      (o.created_at + interval '30 minutes' <= now() AND o.status='pending') AS expired
      FROM ai_topup_orders o LEFT JOIN ai_topup_plans p ON p.code=o.plan_code
      WHERE {$where} ORDER BY o.created_at DESC LIMIT 50");
}

function order_count_credit(): array
{
    return order_ai_query("SELECT count(*) FILTER (WHERE status='pending' AND created_at + interval '30 minutes' > now())::int AS active,
      count(*) FILTER (WHERE status='confirmed')::int AS done,
      count(*) FILTER (WHERE status='cancelled' OR (status='pending' AND created_at + interval '30 minutes' <= now()))::int AS cancelled
      FROM ai_topup_orders")[0] ?? [];
}
