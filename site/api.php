<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
start_app_session();

const UPLOAD_DIR = __DIR__ . '/uploads';
const MAX_UPLOAD_BYTES = 5 * 1024 * 1024;
const ALLOWED_IMAGE_MIMES = [
    'image/png' => '.png',
    'image/jpeg' => '.jpg',
    'image/jpg' => '.jpg',
    'image/webp' => '.webp',
    'image/gif' => '.gif',
];

function send_json(int $status, array $payload): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function send_error(int $status, string $message): void
{
    send_json($status, ['error' => $message]);
}

function read_json_body(): array
{
    $raw = file_get_contents('php://input');
    if ($raw === false || trim($raw) === '') {
        return [];
    }
    $data = json_decode($raw, true);
    if (!is_array($data)) {
        send_error(400, 'Invalid JSON body.');
    }
    return $data;
}

function require_api_user(): array
{
    $user = current_user();
    if ($user === null) {
        send_error(401, 'Please sign in first.');
    }
    return $user;
}

function require_admin(array $user): void
{
    if (($user['role'] ?? '') !== 'admin') {
        send_error(403, 'Admin permission required.');
    }
}

function require_csrf(): void
{
    $token = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!verify_csrf_token($token)) {
        send_error(403, 'Session token expired. Please refresh the page.');
    }
}

function serialize_job(array $row, array $settings): array
{
    $acc = json_decode((string) ($row['accessories_json'] ?? '[]'), true);
    if (!is_array($acc)) {
        $acc = [];
    }
    $row['id'] = (int) $row['id'];
    $row['accessories'] = array_values($acc);
    $row['whatsapp_phone'] = format_whatsapp_phone(
        (string) ($row['phone'] ?? ''),
        (string) ($settings['whatsapp_country_code'] ?? '+60')
    );

    $reminderDue = $row['reminder_due_at'] ?? null;
    $remindedAt = $row['reminded_at'] ?? null;
    $isDone = ($row['status'] ?? '') === 'Done';
    $now = now_str();
    $row['reminder_status'] = 'none';
    if ($isDone && !empty($reminderDue)) {
        if (!empty($remindedAt)) {
            $row['reminder_status'] = 'reminded';
        } elseif ($now >= (string) $reminderDue) {
            $row['reminder_status'] = 'due';
        } else {
            $row['reminder_status'] = 'scheduled';
        }
    }
    return $row;
}

function fetch_past_jobs(
    PDO $pdo,
    array $settings,
    string $phoneNorm = '',
    string $serialNorm = '',
    ?int $excludeId = null
): array {
    $clauses = [];
    $params = [];
    if ($phoneNorm !== '') {
        $clauses[] = 'phone_norm = ?';
        $params[] = $phoneNorm;
    }
    if ($serialNorm !== '') {
        $clauses[] = 'serial_norm = ?';
        $params[] = $serialNorm;
    }
    if (!$clauses) {
        return [];
    }
    $where = '(' . implode(' OR ', $clauses) . ')';
    if ($excludeId !== null) {
        $where .= ' AND id != ?';
        $params[] = $excludeId;
    }
    $stmt = $pdo->prepare("SELECT * FROM jobs WHERE {$where} ORDER BY id DESC LIMIT 20");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();
    return array_map(static fn($r) => serialize_job($r, $settings), $rows);
}

function generate_job_code(PDO $pdo): string
{
    $year = date('Y');
    $prefix = 'MZ-' . $year . '-';
    $stmt = $pdo->prepare('SELECT job_code FROM jobs WHERE job_code LIKE ? ORDER BY id DESC LIMIT 1');
    $stmt->execute([$prefix . '%']);
    $lastCode = $stmt->fetchColumn();
    if (!$lastCode) {
        $seq = 1;
    } else {
        $parts = explode('-', (string) $lastCode);
        $tail = end($parts);
        $seq = ctype_digit((string) $tail) ? ((int) $tail + 1) : ((int) $pdo->query('SELECT COUNT(*) FROM jobs')->fetchColumn() + 1);
    }
    $chk = $pdo->prepare('SELECT 1 FROM jobs WHERE job_code = ? LIMIT 1');
    while (true) {
        $code = sprintf('%s%04d', $prefix, $seq);
        $chk->execute([$code]);
        if (!$chk->fetchColumn()) {
            return $code;
        }
        $seq++;
    }
}

$action = (string) ($_GET['action'] ?? '');
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    $user = require_api_user();
    $pdo = get_pdo();

    // Serve protected shop images (signature/stamp)
    if ($action === 'media' && $method === 'GET') {
        $filename = basename((string) ($_GET['file'] ?? ''));
        if ($filename === '' || strpos($filename, '..') !== false) {
            send_error(400, 'Invalid filename.');
        }
        $target = realpath(UPLOAD_DIR . '/' . $filename);
        $baseDir = realpath(UPLOAD_DIR);
        if ($target === false || $baseDir === false || strpos($target, $baseDir) !== 0 || !is_file($target)) {
            send_error(404, 'Image not found.');
        }
        $ext = strtolower(pathinfo($target, PATHINFO_EXTENSION));
        $mimeMap = [
            'png' => 'image/png',
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
        ];
        $mime = $mimeMap[$ext] ?? 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Content-Length: ' . (string) filesize($target));
        header('Cache-Control: no-store');
        readfile($target);
        exit;
    }

    if ($action === 'me' && $method === 'GET') {
        send_json(200, ['user' => $user, 'csrf_token' => get_csrf_token()]);
    }

    if ($action === 'meta' && $method === 'GET') {
        send_json(200, [
            'statuses' => VALID_STATUSES,
            'user' => $user,
            'csrf_token' => get_csrf_token(),
        ]);
    }

    if ($action === 'settings' && $method === 'GET') {
        send_json(200, read_settings($pdo));
    }

    if ($action === 'settings_save' && $method === 'POST') {
        require_csrf();
        $body = read_json_body();
        $allowed = [
            'shop_name',
            'shop_tagline',
            'shop_phone',
            'shop_address',
            'whatsapp_country_code',
            'default_paper_size',
            'remark_no_refund',
            'remark_storage',
            'remark_extra',
        ];
        $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        foreach ($allowed as $key) {
            if (!array_key_exists($key, $body)) {
                continue;
            }
            $val = trim((string) $body[$key]);
            if ($key === 'whatsapp_country_code') {
                $d = digits_only($val);
                $val = $d !== '' ? '+' . $d : '+60';
            }
            if ($key === 'default_paper_size' && !in_array($val, ['A5', 'A4', 'Letter', 'Statement'], true)) {
                $val = 'A5';
            }
            $stmt->execute([$key, $val]);
        }
        send_json(200, read_settings($pdo));
    }

    if ($action === 'settings_upload' && $method === 'POST') {
        require_csrf();
        $body = read_json_body();
        $kind = trim((string) ($body['kind'] ?? ''));
        $dataUrl = trim((string) ($body['data_url'] ?? ''));
        if (!in_array($kind, ['signature', 'stamp'], true)) {
            send_error(400, 'Invalid image kind.');
        }
        if (!preg_match('/^data:([^;]+);base64,(.+)$/s', $dataUrl, $m)) {
            send_error(400, 'Invalid image data.');
        }
        $mime = strtolower(trim($m[1]));
        if (!isset(ALLOWED_IMAGE_MIMES[$mime])) {
            send_error(400, 'Supported formats: PNG, JPG, WebP, GIF.');
        }
        $bytes = base64_decode($m[2], true);
        if ($bytes === false || strlen($bytes) === 0 || strlen($bytes) > MAX_UPLOAD_BYTES) {
            send_error(400, 'Image must be smaller than 5 MB.');
        }
        if (!is_dir(UPLOAD_DIR)) {
            mkdir(UPLOAD_DIR, 0755, true);
        }
        $ext = ALLOWED_IMAGE_MIMES[$mime];
        $filename = 'shop_' . $kind . '_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . $ext;
        if (file_put_contents(UPLOAD_DIR . '/' . $filename, $bytes) === false) {
            send_error(500, 'Could not save uploaded image.');
        }
        $settingKey = 'shop_' . $kind . '_file';
        $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        $stmt->execute([$settingKey, $filename]);
        send_json(200, ['filename' => $filename, 'settings' => read_settings($pdo)]);
    }

    if ($action === 'settings_clear_image' && $method === 'POST') {
        require_csrf();
        $body = read_json_body();
        $kind = trim((string) ($body['kind'] ?? ''));
        if (!in_array($kind, ['signature', 'stamp'], true)) {
            send_error(400, 'Invalid image kind.');
        }
        $settingKey = 'shop_' . $kind . '_file';
        $stmt = $pdo->prepare('INSERT INTO settings (`key`, `value`) VALUES (?, ?) ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)');
        $stmt->execute([$settingKey, '']);
        send_json(200, ['settings' => read_settings($pdo)]);
    }

    // Staff account management (Admin only)
    if ($action === 'users' && $method === 'GET') {
        require_admin($user);
        $rows = $pdo->query('SELECT id, username, display_name, role, created_at FROM users ORDER BY id ASC')->fetchAll();
        send_json(200, ['users' => $rows]);
    }

    if ($action === 'users_create' && $method === 'POST') {
        require_csrf();
        require_admin($user);
        $body = read_json_body();
        $username = trim((string) ($body['username'] ?? ''));
        $displayName = trim((string) ($body['display_name'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $role = (($body['role'] ?? 'staff') === 'admin') ? 'admin' : 'staff';

        if (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username)) {
            send_error(400, 'Username must be 3–40 characters (letters, numbers, dot, dash, underscore).');
        }
        if ($displayName === '') {
            send_error(400, 'Display name is required.');
        }
        if (strlen($password) < 8) {
            send_error(400, 'Password must be at least 8 characters.');
        }
        $chk = $pdo->prepare('SELECT 1 FROM users WHERE username = ? LIMIT 1');
        $chk->execute([$username]);
        if ($chk->fetchColumn()) {
            send_error(400, 'Username already exists.');
        }
        $stmt = $pdo->prepare('INSERT INTO users (username, display_name, password_hash, role, created_at) VALUES (?, ?, ?, ?, ?)');
        $stmt->execute([$username, $displayName, password_hash($password, PASSWORD_DEFAULT), $role, now_str()]);
        $rows = $pdo->query('SELECT id, username, display_name, role, created_at FROM users ORDER BY id ASC')->fetchAll();
        send_json(201, ['users' => $rows]);
    }

    if ($action === 'users_reset_password' && $method === 'POST') {
        require_csrf();
        require_admin($user);
        $body = read_json_body();
        $targetId = (int) ($body['user_id'] ?? 0);
        $password = (string) ($body['password'] ?? '');
        if ($targetId <= 0 || strlen($password) < 8) {
            send_error(400, 'Valid user and password (min 8 characters) required.');
        }
        $stmt = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
        $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $targetId]);
        send_json(200, ['ok' => true]);
    }

    if ($action === 'technicians' && $method === 'GET') {
        $names = [];
        $r1 = $pdo->query("SELECT DISTINCT received_by FROM jobs WHERE TRIM(received_by) != '' ORDER BY received_by")->fetchAll();
        foreach ($r1 as $row) {
            $names[(string) $row['received_by']] = true;
        }
        $r2 = $pdo->query("SELECT DISTINCT display_name FROM users WHERE TRIM(display_name) != '' ORDER BY display_name")->fetchAll();
        foreach ($r2 as $row) {
            $names[(string) $row['display_name']] = true;
        }
        $list = array_keys($names);
        sort($list);
        send_json(200, ['technicians' => $list]);
    }

    if ($action === 'lookup' && $method === 'GET') {
        $settings = read_settings($pdo);
        $cc = (string) ($settings['whatsapp_country_code'] ?? '+60');
        $phone = trim((string) ($_GET['phone'] ?? ''));
        $serial = trim((string) ($_GET['serial'] ?? ''));
        $pNorm = normalize_phone_for_match($phone, $cc);
        $sNorm = normalize_serial($serial);

        $customerMatch = null;
        $deviceMatch = null;
        $pastJobs = [];

        if (strlen($pNorm) >= 6) {
            $st = $pdo->prepare('SELECT * FROM jobs WHERE phone_norm = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$pNorm]);
            $row = $st->fetch();
            if ($row) {
                $cnt = $pdo->prepare('SELECT COUNT(*) FROM jobs WHERE phone_norm = ?');
                $cnt->execute([$pNorm]);
                $customerMatch = [
                    'client_name' => (string) $row['client_name'],
                    'phone' => (string) $row['phone'],
                    'job_count' => (int) $cnt->fetchColumn(),
                ];
            }
        }

        if (strlen($sNorm) >= 3) {
            $st = $pdo->prepare('SELECT * FROM jobs WHERE serial_norm = ? ORDER BY id DESC LIMIT 1');
            $st->execute([$sNorm]);
            $row = $st->fetch();
            if ($row) {
                $cnt = $pdo->prepare('SELECT COUNT(*) FROM jobs WHERE serial_norm = ?');
                $cnt->execute([$sNorm]);
                $deviceMatch = [
                    'device_model' => (string) $row['device_model'],
                    'serial_number' => (string) $row['serial_number'],
                    'client_name' => (string) $row['client_name'],
                    'phone' => (string) $row['phone'],
                    'job_count' => (int) $cnt->fetchColumn(),
                ];
            }
        }

        if (($customerMatch && strlen($pNorm) >= 6) || ($deviceMatch && strlen($sNorm) >= 3)) {
            $pastJobs = fetch_past_jobs(
                $pdo,
                $settings,
                strlen($pNorm) >= 6 ? $pNorm : '',
                strlen($sNorm) >= 3 ? $sNorm : ''
            );
        }

        send_json(200, [
            'customer_match' => $customerMatch,
            'device_match' => $deviceMatch,
            'past_jobs' => $pastJobs,
        ]);
    }

    if ($action === 'jobs' && $method === 'GET') {
        $settings = read_settings($pdo);
        $cc = (string) ($settings['whatsapp_country_code'] ?? '+60');
        $q = trim((string) ($_GET['q'] ?? ''));
        $statusFilter = trim((string) ($_GET['status'] ?? ''));
        $remindersOnly = trim((string) ($_GET['reminders'] ?? '')) === '1';

        $rows = $pdo->query('SELECT * FROM jobs ORDER BY id DESC')->fetchAll();
        $allJobs = array_map(static fn($r) => serialize_job($r, $settings), $rows);

        $counts = array_fill_keys(VALID_STATUSES, 0);
        $reminderDueCount = 0;
        $reminderScheduledCount = 0;
        foreach ($allJobs as $j) {
            if (isset($counts[$j['status']])) {
                $counts[$j['status']]++;
            }
            if ($j['reminder_status'] === 'due') {
                $reminderDueCount++;
            } elseif ($j['reminder_status'] === 'scheduled') {
                $reminderScheduledCount++;
            }
        }

        $filtered = $allJobs;
        if ($statusFilter !== '' && $statusFilter !== 'All') {
            $filtered = array_values(array_filter($filtered, static fn($j) => $j['status'] === $statusFilter));
        }
        if ($remindersOnly) {
            $filtered = array_values(array_filter($filtered, static fn($j) => in_array($j['reminder_status'], ['due', 'scheduled'], true)));
        }
        if ($q !== '') {
            $ql = strtolower($q);
            $qp = normalize_phone_for_match($q, $cc);
            $qsNorm = normalize_serial($q);
            $filtered = array_values(array_filter($filtered, static function ($j) use ($ql, $qp, $qsNorm) {
                return str_contains(strtolower((string) $j['job_code']), $ql)
                    || str_contains(strtolower((string) $j['client_name']), $ql)
                    || str_contains(strtolower((string) $j['phone']), $ql)
                    || str_contains(strtolower((string) $j['device_model']), $ql)
                    || str_contains(strtolower((string) $j['serial_number']), $ql)
                    || str_contains(strtolower((string) $j['received_by']), $ql)
                    || ($qp !== '' && strlen($qp) >= 4 && str_contains((string) $j['phone_norm'], $qp))
                    || ($qsNorm !== '' && strlen($qsNorm) >= 3 && str_contains((string) $j['serial_norm'], $qsNorm));
            }));
        }

        send_json(200, [
            'jobs' => $filtered,
            'total_count' => count($allJobs),
            'status_counts' => $counts,
            'reminder_due_count' => $reminderDueCount,
            'reminder_scheduled_count' => $reminderScheduledCount,
        ]);
    }

    if ($action === 'job_get' && $method === 'GET') {
        $jobId = (int) ($_GET['id'] ?? 0);
        if ($jobId <= 0) {
            send_error(400, 'Invalid job ID.');
        }
        $settings = read_settings($pdo);
        $st = $pdo->prepare('SELECT * FROM jobs WHERE id = ? LIMIT 1');
        $st->execute([$jobId]);
        $row = $st->fetch();
        if (!$row) {
            send_error(404, 'Job not found.');
        }
        $job = serialize_job($row, $settings);

        $sl = $pdo->prepare('SELECT * FROM status_logs WHERE job_id = ? ORDER BY id DESC');
        $sl->execute([$jobId]);
        $ul = $pdo->prepare('SELECT * FROM update_logs WHERE job_id = ? ORDER BY id DESC');
        $ul->execute([$jobId]);
        $past = fetch_past_jobs($pdo, $settings, (string) $job['phone_norm'], (string) $job['serial_norm'], $jobId);

        send_json(200, [
            'job' => $job,
            'status_logs' => $sl->fetchAll(),
            'update_logs' => $ul->fetchAll(),
            'past_jobs' => $past,
        ]);
    }

    if ($action === 'job_create' && $method === 'POST') {
        require_csrf();
        $body = read_json_body();
        $clientName = trim((string) ($body['client_name'] ?? ''));
        $phone = trim((string) ($body['phone'] ?? ''));
        $deviceModel = trim((string) ($body['device_model'] ?? ''));
        $serialNumber = trim((string) ($body['serial_number'] ?? ''));
        $accessories = is_array($body['accessories'] ?? null)
            ? array_values(array_filter(array_map(static fn($a) => trim((string) $a), $body['accessories']), static fn($a) => $a !== ''))
            : [];
        $accessoriesOther = trim((string) ($body['accessories_other'] ?? ''));
        $problem = trim((string) ($body['problem'] ?? ''));
        $devicePassword = (string) ($body['device_password'] ?? '');
        $receivedBy = trim((string) ($body['received_by'] ?? ''));
        if ($receivedBy === '') {
            $receivedBy = (string) ($user['display_name'] ?? '');
        }
        $notes = trim((string) ($body['notes'] ?? ''));

        if ($clientName === '') {
            send_error(400, 'Client name is required.');
        }
        if ($phone === '' || strlen(digits_only($phone)) < 6) {
            send_error(400, 'Please enter a valid phone number.');
        }
        if ($deviceModel === '') {
            send_error(400, 'Device model is required.');
        }
        if ($problem === '') {
            send_error(400, 'Problem description is required.');
        }

        $settings = read_settings($pdo);
        $cc = (string) ($settings['whatsapp_country_code'] ?? '+60');
        $jobCode = generate_job_code($pdo);
        $ts = now_str();

        $st = $pdo->prepare("
            INSERT INTO jobs (
                job_code, client_name, phone, phone_norm,
                device_model, serial_number, serial_norm,
                accessories_json, accessories_other,
                problem, device_password, received_by,
                status, notes, registered_at, updated_at
            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Registered', ?, ?, ?)
        ");
        $st->execute([
            $jobCode,
            $clientName,
            $phone,
            normalize_phone_for_match($phone, $cc),
            $deviceModel,
            $serialNumber,
            normalize_serial($serialNumber),
            json_encode($accessories, JSON_UNESCAPED_UNICODE),
            $accessoriesOther,
            $problem,
            $devicePassword,
            $receivedBy,
            $notes,
            $ts,
            $ts,
        ]);
        $jobId = (int) $pdo->lastInsertId();
        $logSt = $pdo->prepare("INSERT INTO status_logs (job_id, status, note, created_at) VALUES (?, 'Registered', 'Job registered', ?)");
        $logSt->execute([$jobId, $ts]);

        $getSt = $pdo->prepare('SELECT * FROM jobs WHERE id = ? LIMIT 1');
        $getSt->execute([$jobId]);
        send_json(201, ['job' => serialize_job($getSt->fetch(), $settings)]);
    }

    if ($action === 'job_update' && $method === 'POST') {
        require_csrf();
        $jobId = (int) ($_GET['id'] ?? 0);
        if ($jobId <= 0) {
            send_error(400, 'Invalid job ID.');
        }
        $body = read_json_body();
        $settings = read_settings($pdo);
        $cc = (string) ($settings['whatsapp_country_code'] ?? '+60');

        $getSt = $pdo->prepare('SELECT * FROM jobs WHERE id = ? LIMIT 1');
        $getSt->execute([$jobId]);
        $current = $getSt->fetch();
        if (!$current) {
            send_error(404, 'Job not found.');
        }

        $clientName = trim((string) ($body['client_name'] ?? $current['client_name']));
        $phone = trim((string) ($body['phone'] ?? $current['phone']));
        $deviceModel = trim((string) ($body['device_model'] ?? $current['device_model']));
        $serialNumber = trim((string) ($body['serial_number'] ?? $current['serial_number']));
        if (isset($body['accessories']) && is_array($body['accessories'])) {
            $accessories = array_values(array_filter(array_map(static fn($a) => trim((string) $a), $body['accessories']), static fn($a) => $a !== ''));
        } else {
            $accessories = json_decode((string) ($current['accessories_json'] ?? '[]'), true);
            if (!is_array($accessories)) {
                $accessories = [];
            }
        }
        $accessoriesOther = trim((string) ($body['accessories_other'] ?? $current['accessories_other']));
        $problem = trim((string) ($body['problem'] ?? $current['problem']));
        $devicePassword = (string) ($body['device_password'] ?? $current['device_password']);
        $receivedBy = trim((string) ($body['received_by'] ?? $current['received_by']));
        $notes = trim((string) ($body['notes'] ?? $current['notes']));
        $newStatus = trim((string) ($body['status'] ?? $current['status']));
        $statusNote = trim((string) ($body['status_note'] ?? ''));

        if ($clientName === '' || $phone === '' || strlen(digits_only($phone)) < 6 || $deviceModel === '' || $problem === '') {
            send_error(400, 'Please fill in all required client, device, and problem fields.');
        }
        if (!in_array($newStatus, VALID_STATUSES, true)) {
            send_error(400, 'Invalid status.');
        }

        $ts = now_str();
        $statusChanged = ($newStatus !== (string) $current['status']);

        $workingAt = $current['working_at'];
        $waitingApprovalAt = $current['waiting_approval_at'];
        $readyAt = $current['ready_at'];
        $doneAt = $current['done_at'];
        $cancelledAt = $current['cancelled_at'];
        $disposalAt = $current['disposal_at'];
        $reminderDueAt = $current['reminder_due_at'];
        $remindedAt = $current['reminded_at'];

        if ($statusChanged) {
            if ($newStatus === 'Working') {
                $workingAt = $ts;
            } elseif ($newStatus === 'Waiting for Approval') {
                $waitingApprovalAt = $ts;
            } elseif ($newStatus === 'Ready') {
                $readyAt = $ts;
            } elseif ($newStatus === 'Done') {
                $doneAt = $ts;
                $reminderDueAt = add_days_str($ts, 7);
                $remindedAt = null;
            } elseif ($newStatus === 'Cancelled') {
                $cancelledAt = $ts;
            } elseif ($newStatus === 'Disposal') {
                $disposalAt = $ts;
            }
        }

        $upd = $pdo->prepare('
            UPDATE jobs SET
                client_name = ?, phone = ?, phone_norm = ?,
                device_model = ?, serial_number = ?, serial_norm = ?,
                accessories_json = ?, accessories_other = ?,
                problem = ?, device_password = ?, received_by = ?, notes = ?,
                status = ?, working_at = ?, waiting_approval_at = ?,
                ready_at = ?, done_at = ?, cancelled_at = ?, disposal_at = ?,
                reminder_due_at = ?, reminded_at = ?, updated_at = ?
            WHERE id = ?
        ');
        $upd->execute([
            $clientName,
            $phone,
            normalize_phone_for_match($phone, $cc),
            $deviceModel,
            $serialNumber,
            normalize_serial($serialNumber),
            json_encode($accessories, JSON_UNESCAPED_UNICODE),
            $accessoriesOther,
            $problem,
            $devicePassword,
            $receivedBy,
            $notes,
            $newStatus,
            $workingAt,
            $waitingApprovalAt,
            $readyAt,
            $doneAt,
            $cancelledAt,
            $disposalAt,
            $reminderDueAt,
            $remindedAt,
            $ts,
            $jobId,
        ]);

        if ($statusChanged) {
            $logSt = $pdo->prepare('INSERT INTO status_logs (job_id, status, note, created_at) VALUES (?, ?, ?, ?)');
            $logSt->execute([$jobId, $newStatus, $statusNote !== '' ? $statusNote : ('Status changed to ' . $newStatus), $ts]);
        }

        $getSt->execute([$jobId]);
        send_json(200, ['job' => serialize_job($getSt->fetch(), $settings)]);
    }

    if ($action === 'job_customer_update' && $method === 'POST') {
        require_csrf();
        $jobId = (int) ($_GET['id'] ?? 0);
        $body = read_json_body();
        $channel = trim((string) ($body['channel'] ?? 'WhatsApp / Call'));
        $note = trim((string) ($body['note'] ?? ''));

        $settings = read_settings($pdo);
        $ts = now_str();
        $chk = $pdo->prepare('SELECT id FROM jobs WHERE id = ? LIMIT 1');
        $chk->execute([$jobId]);
        if (!$chk->fetchColumn()) {
            send_error(404, 'Job not found.');
        }
        $pdo->prepare('UPDATE jobs SET customer_updated_at = ?, updated_at = ? WHERE id = ?')->execute([$ts, $ts, $jobId]);
        $pdo->prepare("INSERT INTO update_logs (job_id, kind, channel, note, created_at) VALUES (?, 'customer_update', ?, ?, ?)")
            ->execute([$jobId, $channel, $note !== '' ? $note : 'Customer updated on job status', $ts]);

        $getSt = $pdo->prepare('SELECT * FROM jobs WHERE id = ? LIMIT 1');
        $getSt->execute([$jobId]);
        send_json(200, ['job' => serialize_job($getSt->fetch(), $settings)]);
    }

    if ($action === 'job_mark_reminded' && $method === 'POST') {
        require_csrf();
        $jobId = (int) ($_GET['id'] ?? 0);
        $body = read_json_body();
        $channel = trim((string) ($body['channel'] ?? 'WhatsApp'));
        $note = trim((string) ($body['note'] ?? ''));

        $settings = read_settings($pdo);
        $ts = now_str();
        $chk = $pdo->prepare('SELECT id FROM jobs WHERE id = ? LIMIT 1');
        $chk->execute([$jobId]);
        if (!$chk->fetchColumn()) {
            send_error(404, 'Job not found.');
        }
        $pdo->prepare('UPDATE jobs SET reminded_at = ?, customer_updated_at = ?, updated_at = ? WHERE id = ?')->execute([$ts, $ts, $ts, $jobId]);
        $pdo->prepare("INSERT INTO update_logs (job_id, kind, channel, note, created_at) VALUES (?, 'reminder', ?, ?, ?)")
            ->execute([$jobId, $channel, $note !== '' ? $note : '1-week follow-up reminder sent to customer', $ts]);

        $getSt = $pdo->prepare('SELECT * FROM jobs WHERE id = ? LIMIT 1');
        $getSt->execute([$jobId]);
        send_json(200, ['job' => serialize_job($getSt->fetch(), $settings)]);
    }

    send_error(404, 'Unknown API action.');
} catch (Throwable $e) {
    send_error(500, 'Server error: ' . $e->getMessage());
}
