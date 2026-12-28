<?php
declare(strict_types=1);

// Cegah file library diakses langsung dari browser.
if (basename(__FILE__) === basename($_SERVER['SCRIPT_FILENAME'] ?? '')) {
    http_response_code(404);
    exit;
}

date_default_timezone_set('Asia/Jakarta');
ini_set('display_errors', '0');
ini_set('log_errors', '1');
error_reporting(E_ALL);

const SESSION_TTL = 28800; // 8 jam
const COOKIE_NAME = 'ua_admin';

function env_required(string $key): string
{
    $value = getenv($key);
    if ($value === false || trim($value) === '') {
        throw new RuntimeException("Environment variable {$key} belum diatur.");
    }
    return $value;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_https(): bool
{
    return ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

function send_security_headers(): void
{
    header('X-Frame-Options: DENY');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cache-Control: no-store, max-age=0');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; font-src https://fonts.gstatic.com; img-src 'self' data:; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}

function redirect(string $location): never
{
    header('Location: ' . $location, true, 303);
    exit;
}

/* ---------- Sesi (stateless, ditandatangani HMAC) ---------- */

function b64url_encode(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function b64url_decode(string $data): string|false
{
    return base64_decode(strtr($data, '-_', '+/'), true);
}

/** Kunci turunan dari ADMIN_PASSWORD: mengganti password otomatis mencabut semua sesi. */
function admin_secret(): string
{
    return hash_hmac('sha256', 'ulanganku-admin-v1', env_required('ADMIN_PASSWORD'));
}

function session_cookie_options(int $expires): array
{
    return [
        'expires' => $expires,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ];
}

function issue_session(string $username): void
{
    $payload = b64url_encode(json_encode(['u' => $username, 'exp' => time() + SESSION_TTL], JSON_THROW_ON_ERROR));
    $token = $payload . '.' . hash_hmac('sha256', $payload, admin_secret());
    setcookie(COOKIE_NAME, $token, session_cookie_options(time() + SESSION_TTL));
    $_COOKIE[COOKIE_NAME] = $token;
}

function clear_session(): void
{
    setcookie(COOKIE_NAME, '', session_cookie_options(time() - 3600));
    unset($_COOKIE[COOKIE_NAME]);
}

function current_admin(): ?string
{
    $token = (string) ($_COOKIE[COOKIE_NAME] ?? '');
    $parts = explode('.', $token);
    if (count($parts) !== 2) {
        return null;
    }
    [$payload, $signature] = $parts;
    if (!hash_equals(hash_hmac('sha256', $payload, admin_secret()), $signature)) {
        return null;
    }
    $raw = b64url_decode($payload);
    $data = $raw === false ? null : json_decode($raw, true);
    if (!is_array($data) || ($data['exp'] ?? 0) < time()) {
        return null;
    }
    $expected = env_required('ADMIN_USERNAME');
    if (!hash_equals($expected, (string) ($data['u'] ?? ''))) {
        return null;
    }
    return $expected;
}

function require_admin(): string
{
    $admin = current_admin();
    if ($admin === null) {
        redirect('/login');
    }
    return $admin;
}

function csrf_token(): string
{
    return hash_hmac('sha256', 'csrf|' . (string) ($_COOKIE[COOKIE_NAME] ?? ''), admin_secret());
}

function verify_csrf(): void
{
    $sent = (string) ($_POST['csrf'] ?? '');
    if ($sent === '' || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Permintaan tidak valid. Muat ulang halaman lalu coba lagi.');
    }
}

/* ---------- Database (Neon, lewat HTTP API) ---------- */

/**
 * Jalankan query dengan placeholder $1, $2, ... memakai DATABASE_URL yang sama
 * dengan Ulanganku. Nilai selalu dikirim sebagai parameter, bukan disisipkan ke SQL.
 */
function db_query(string $sql, array $params = [], string $envKey = 'DATABASE_URL'): array
{
    $connection = env_required($envKey);
    $host = parse_url($connection, PHP_URL_HOST);
    if (!is_string($host) || $host === '') {
        throw new RuntimeException('DATABASE_URL tidak valid.');
    }
    $endpoint = 'https://' . str_replace('-pooler', '', $host) . '/sql';

    $ch = curl_init($endpoint);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => json_encode(['query' => $sql, 'params' => array_values($params)], JSON_THROW_ON_ERROR),
        CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Neon-Connection-String: ' . $connection],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $error = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        error_log('DB network error: ' . $error);
        throw new RuntimeException('db_failure:network');
    }
    $data = json_decode((string) $body, true);
    if ($status >= 400 || !is_array($data)) {
        $code = is_array($data) ? ($data['code'] ?? $data['sqlstate'] ?? null) : null;
        if (!is_string($code) || !preg_match('/^[0-9A-Z]{5}$/D', $code)) {
            $code = preg_match('/(?:SQLSTATE\s*[=: ]\s*|"(?:code|sqlstate)"\s*:\s*")([0-9A-Z]{5})/i', (string) $body, $match)
                ? strtoupper($match[1]) : 'HTTP_' . $status;
        }
        error_log('DB query failed (' . $code . '), HTTP ' . $status);
        throw new RuntimeException('db_failure:' . $code);
    }
    return $data['rows'] ?? [];
}

function database_error_help(Throwable $error, string $database, string $migration): string
{
    $code = 'unknown';
    if (preg_match('/^db_failure:([0-9A-Z_]+)$/iD', $error->getMessage(), $match)) $code = strtoupper($match[1]);
    if (in_array($code, ['42P01','42703','42883'], true)) {
        return "Koneksi ke {$database} berhasil, tetapi schema belum lengkap. Jalankan {$migration} pada database tersebut.";
    }
    if ($code === '42501') return "Koneksi ke {$database} berhasil, tetapi role database tidak memiliki izin untuk operasi ini.";
    if (in_array($code, ['28P01','3D000'], true)) return "Koneksi ke {$database} ditolak oleh PostgreSQL. Periksa kredensial, nama database, dan role pada URL tersebut.";
    if ($code === 'network') return "Admin tidak dapat menjangkau {$database}. Periksa status endpoint dan akses jaringan dari deployment.";
    if (str_starts_with($code, 'HTTP_')) return "Endpoint database {$database} menolak query (HTTP " . substr($code, 5) . '). Periksa konfigurasi endpoint Neon dan lihat log fungsi Admin.';
    return "Query ke {$database} gagal. Lihat log fungsi Admin untuk kode error database.";
}

function like_escape(string $value): string
{
    return addcslashes($value, '%_\\');
}

function valid_email(string $email): bool
{
    return strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/* ---------- Format tanggal Indonesia ---------- */

const MONTHS_ID = ['Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
const DAYS_ID = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

function format_date_id(string $ymd): string
{
    [$y, $m, $d] = explode('-', $ymd);
    return (int) $d . ' ' . MONTHS_ID[(int) $m - 1] . ' ' . $y;
}

function format_date_long(DateTimeInterface $date): string
{
    return DAYS_ID[(int) $date->format('w')] . ', ' . $date->format('j') . ' ' . MONTHS_ID[(int) $date->format('n') - 1] . ' ' . $date->format('Y');
}

/* ---------- Ikon & brand (sama dengan Icon.tsx di Ulanganku) ---------- */

function icon(string $name, int $size = 18): string
{
    static $paths = [
        'plus' => '<path d="M12 5v14M5 12h14"/>',
        'home' => '<path d="m3 11 9-8 9 8"/><path d="M5 10v10h14V10M9 20v-6h6v6"/>',
        'file' => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6M8 13h8M8 17h5"/>',
        'chart' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>',
        'trash' => '<path d="M3 6h18M8 6V4h8v2M19 6l-1 15H6L5 6M10 11v5M14 11v5"/>',
        'check' => '<path d="m5 12 4 4L19 6"/>',
        'close' => '<path d="M18 6 6 18M6 6l12 12"/>',
        'menu' => '<path d="M4 6h16M4 12h16M4 18h16"/>',
        'search' => '<circle cx="11" cy="11" r="7"/><path d="m20 20-4-4"/>',
        'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
        'external' => '<path d="M15 3h6v6M10 14 21 3"/><path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6"/>',
        'shield' => '<path d="M12 3 4 6v6c0 5 3.4 8.3 8 9 4.6-.7 8-4 8-9V6Z"/>',
        'alert' => '<path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/><path d="M12 9v4M12 17h.01"/>',
        'edit' => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
        'arrow' => '<path d="M5 12h14m-5-5 5 5-5 5"/>',
        'trend' => '<path d="m3 17 6-6 4 4 8-8M15 7h6v6"/>',
        'lock' => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
    ];
    $body = $paths[$name] ?? '';
    return '<svg aria-hidden="true" fill="none" height="' . $size . '" width="' . $size . '" viewBox="0 0 24 24" stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8">' . $body . '</svg>';
}

function brand(): string
{
    return '<span class="brand-lockup"><span class="brand-mark" aria-hidden="true"><span></span><span></span><span></span></span>'
        . '<span class="brand-name">Ulanganku</span><span class="admin-badge">Admin</span></span>';
}
