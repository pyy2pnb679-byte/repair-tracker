<?php
declare(strict_types=1);

$configPath = __DIR__ . '/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Configuration file (config.php) is missing. Please deploy via GitHub Actions with your DB secrets or copy config.example.php to config.php.";
    exit;
}

require_once $configPath;

if (defined('APP_TIMEZONE') && APP_TIMEZONE !== '') {
    date_default_timezone_set(APP_TIMEZONE);
} else {
    date_default_timezone_set('Asia/Kuala_Lumpur');
}

const VALID_STATUSES = [
    'Registered',
    'Working',
    'Waiting for Approval',
    'Ready',
    'Done',
    'Cancelled',
    'Disposal',
];

const DEFAULT_SETTINGS = [
    'shop_name' => 'MZ Computer Solutions',
    'shop_tagline' => 'Sales and Services Retail Store',
    'shop_phone' => '',
    'shop_address' => '',
    'whatsapp_country_code' => '+60',
    'default_paper_size' => 'A5',
    'remark_no_refund' => 'No refund after payment is completed.',
    'remark_storage' => 'Completed devices are kept in the shop for up to 3 months only.',
    'remark_extra' => '',
    'shop_signature_file' => '',
    'shop_stamp_file' => '',
];

function start_app_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? '') === '443')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_name('MZREPAIRSESSID');
    session_start();
}

function get_csrf_token(): string
{
    start_app_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string) $_SESSION['csrf_token'];
}

function verify_csrf_token(string $token): bool
{
    start_app_session();
    $expected = (string) ($_SESSION['csrf_token'] ?? '');
    return $expected !== '' && $token !== '' && hash_equals($expected, $token);
}

function get_pdo(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4';
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
    ensure_schema($pdo);
    return $pdo;
}

function ensure_schema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS users (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          username VARCHAR(60) NOT NULL UNIQUE,
          display_name VARCHAR(120) NOT NULL,
          password_hash VARCHAR(255) NOT NULL,
          role ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
          created_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS settings (
          `key` VARCHAR(80) NOT NULL PRIMARY KEY,
          `value` TEXT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS jobs (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          job_code VARCHAR(32) NOT NULL UNIQUE,
          client_name VARCHAR(160) NOT NULL,
          phone VARCHAR(40) NOT NULL,
          phone_norm VARCHAR(32) NOT NULL,
          device_model VARCHAR(180) NOT NULL,
          serial_number VARCHAR(120) NOT NULL DEFAULT '',
          serial_norm VARCHAR(120) NOT NULL DEFAULT '',
          accessories_json TEXT NOT NULL,
          accessories_other VARCHAR(255) NOT NULL DEFAULT '',
          problem TEXT NOT NULL,
          device_password VARCHAR(255) NOT NULL DEFAULT '',
          received_by VARCHAR(120) NOT NULL DEFAULT '',
          status VARCHAR(40) NOT NULL DEFAULT 'Registered',
          notes TEXT NOT NULL,
          registered_at DATETIME NOT NULL,
          working_at DATETIME NULL,
          waiting_approval_at DATETIME NULL,
          ready_at DATETIME NULL,
          done_at DATETIME NULL,
          cancelled_at DATETIME NULL,
          disposal_at DATETIME NULL,
          customer_updated_at DATETIME NULL,
          reminder_due_at DATETIME NULL,
          reminded_at DATETIME NULL,
          updated_at DATETIME NOT NULL,
          INDEX idx_jobs_phone_norm (phone_norm),
          INDEX idx_jobs_serial_norm (serial_norm),
          INDEX idx_jobs_status (status)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS status_logs (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          job_id INT UNSIGNED NOT NULL,
          status VARCHAR(40) NOT NULL,
          note VARCHAR(255) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL,
          INDEX idx_status_logs_job (job_id),
          CONSTRAINT fk_status_logs_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS update_logs (
          id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
          job_id INT UNSIGNED NOT NULL,
          kind VARCHAR(40) NOT NULL,
          channel VARCHAR(60) NOT NULL DEFAULT '',
          note VARCHAR(255) NOT NULL DEFAULT '',
          created_at DATETIME NOT NULL,
          INDEX idx_update_logs_job (job_id),
          CONSTRAINT fk_update_logs_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ");

    $stmt = $pdo->prepare('INSERT IGNORE INTO settings (`key`, `value`) VALUES (?, ?)');
    foreach (DEFAULT_SETTINGS as $k => $v) {
        $stmt->execute([$k, $v]);
    }
    $done = true;
}

function now_str(): string
{
    return date('Y-m-d H:i:s');
}

function add_days_str(string $ts, int $days): string
{
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $ts);
    if (!$dt) {
        $dt = new DateTime($ts);
    }
    $dt->modify(($days >= 0 ? '+' : '') . $days . ' days');
    return $dt->format('Y-m-d H:i:s');
}

function digits_only(string $value): string
{
    return preg_replace('/\D+/', '', $value) ?? '';
}

function normalize_country_code(string $code): string
{
    $d = digits_only($code);
    return $d !== '' ? $d : '60';
}

function normalize_phone_for_match(string $phone, string $countryCode = '+60'): string
{
    $d = digits_only($phone);
    $cc = normalize_country_code($countryCode);
    if ($d === '') {
        return '';
    }
    if (str_starts_with($d, $cc) && strlen($d) > strlen($cc) + 5) {
        $d = substr($d, strlen($cc));
    }
    if (str_starts_with($d, '0') && strlen($d) > 6) {
        $d = substr($d, 1);
    }
    return $d;
}

function format_whatsapp_phone(string $phone, string $countryCode = '+60'): string
{
    $d = digits_only($phone);
    $cc = normalize_country_code($countryCode);
    if ($d === '') {
        return '';
    }
    if (str_starts_with($d, '00')) {
        return substr($d, 2);
    }
    if (str_starts_with($d, $cc) && strlen($d) >= strlen($cc) + 7) {
        return $d;
    }
    if (str_starts_with($d, '0')) {
        return $cc . substr($d, 1);
    }
    return $cc . $d;
}

function normalize_serial(string $serial): string
{
    $clean = preg_replace('/\s+/', '', $serial) ?? '';
    return strtoupper($clean);
}

function read_settings(PDO $pdo): array
{
    $result = DEFAULT_SETTINGS;
    $rows = $pdo->query('SELECT `key`, `value` FROM settings')->fetchAll();
    foreach ($rows as $row) {
        $result[$row['key']] = (string) $row['value'];
    }
    return $result;
}

function user_count(PDO $pdo): int
{
    return (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn();
}

function current_user(): ?array
{
    start_app_session();
    if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
        return null;
    }
    return $_SESSION['user'];
}

function require_page_login(): array
{
    start_app_session();
    $user = current_user();
    if ($user !== null) {
        return $user;
    }
    try {
        $pdo = get_pdo();
        if (user_count($pdo) === 0) {
            header('Location: setup.php');
            exit;
        }
    } catch (Throwable $e) {
        // Fall through to login page so user sees a clean error
    }
    header('Location: login.php');
    exit;
}

function h(string $str): string
{
    return htmlspecialchars($str, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
