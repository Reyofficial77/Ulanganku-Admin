<?php
declare(strict_types=1);
if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(404); exit; }

function notice_query(string $sql, array $params = []): array
{
    foreach (['ALT_DATABASE_URL','ALT_POSTGRES_URL','DATABASE_URL_ALT'] as $key) {
        if (trim((string) getenv($key)) !== '') return db_query($sql, $params, $key);
    }
    throw new RuntimeException('Database ALT belum dikonfigurasi.');
}

function notice_database_help(?Throwable $error = null): string
{
    foreach (['ALT_DATABASE_URL','ALT_POSTGRES_URL','DATABASE_URL_ALT'] as $key) {
        if (trim((string) getenv($key)) !== '') {
            return $error ? database_error_help($error, 'database ALT', 'dashboard-notices-schema.sql')
                : 'Database ALT belum dapat diakses. Periksa log fungsi Admin untuk kode error query.';
        }
    }
    return 'ALT_DATABASE_URL belum diatur. Tambahkan URL database ALT pada environment Ulanganku Admin.';
}

function notice_date(string $value): ?string
{
    if ($value === '') return null;
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new DateTimeZone('Asia/Jakarta'));
    if (!$date || $date->format('Y-m-d\TH:i') !== $value) throw new InvalidArgumentException('Waktu tidak valid.');
    return $date->format(DateTimeInterface::ATOM);
}

function notice_table(string $type): string
{
    return match ($type) {
        'ad' => 'dashboard_ads',
        'announcement' => 'dashboard_announcements',
        default => throw new InvalidArgumentException('Jenis tidak valid.')
    };
}

function notice_id(string $id): string
{
    if (!preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/iD', $id))
        throw new InvalidArgumentException('ID tidak valid.');
    return $id;
}

function save_notice(array $post): void
{
    $type = (string) ($post['type'] ?? '');
    $table = notice_table($type);
    $id = trim((string) ($post['id'] ?? ''));
    $title = trim((string) ($post['title'] ?? ''));
    $body = trim((string) ($post['body'] ?? ''));
    $active = isset($post['active']) ? 'true' : 'false';
    $start = notice_date((string) ($post['starts_at'] ?? ''));
    $end = notice_date((string) ($post['ends_at'] ?? ''));
    if ($title === '' || strlen($title) > 180 || $body === '' || strlen($body) > 12000 || ($start && $end && $end <= $start))
        throw new InvalidArgumentException('Judul, isi, atau jadwal tidak valid.');
    $extra = null;
    if ($type === 'ad') {
        $extra = trim((string) ($post['image_url'] ?? '')) ?: null;
        if ($extra !== null && (strlen($extra) > 2048 || !filter_var($extra, FILTER_VALIDATE_URL) ||
            strtolower((string) parse_url($extra, PHP_URL_SCHEME)) !== 'https'))
            throw new InvalidArgumentException('URL banner harus HTTPS yang valid.');
    } else {
        $extra = (string) ($post['severity'] ?? 'info');
        if (!in_array($extra, ['info','maintenance','warning','update'], true))
            throw new InvalidArgumentException('Kategori pengumuman tidak valid.');
    }
    $column = $type === 'ad' ? 'image_url' : 'severity';
    if ($id === '') {
        notice_query("INSERT INTO {$table}(title,body,active,starts_at,ends_at,{$column})
          VALUES (\$1,\$2,\$3::boolean,\$4::timestamptz,\$5::timestamptz,\$6)", [$title,$body,$active,$start,$end,$extra]);
    } else {
        $rows = notice_query("UPDATE {$table} SET title=\$2,body=\$3,active=\$4::boolean,
          starts_at=\$5::timestamptz,ends_at=\$6::timestamptz,{$column}=\$7,updated_at=now()
          WHERE id=\$1::uuid RETURNING id", [notice_id($id),$title,$body,$active,$start,$end,$extra]);
        if (!$rows) throw new InvalidArgumentException('Konten tidak ditemukan.');
    }
}

function disable_notice(string $type, string $id): void
{
    $table = notice_table($type);
    $rows = notice_query("UPDATE {$table} SET active=false,updated_at=now() WHERE id=\$1::uuid RETURNING id",
      [notice_id($id)]);
    if (!$rows) throw new InvalidArgumentException('Konten tidak ditemukan.');
}

function list_notices(string $type): array
{
    $table = notice_table($type);
    return notice_query("SELECT *, to_char(starts_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD\"T\"HH24:MI') AS start_local,
      to_char(ends_at AT TIME ZONE 'Asia/Jakarta','YYYY-MM-DD\"T\"HH24:MI') AS end_local
      FROM {$table} ORDER BY updated_at DESC", []);
}
