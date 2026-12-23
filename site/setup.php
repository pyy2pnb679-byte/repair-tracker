<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
start_app_session();

$error = '';
$dbReady = false;
$locked = false;

try {
    $pdo = get_pdo();
    $dbReady = true;
    if (user_count($pdo) > 0) {
        $locked = true;
    }
} catch (Throwable $e) {
    $code = ($e instanceof PDOException && isset($e->errorInfo[1])) ? (string) $e->errorInfo[1] : (string) $e->getCode();
    $error = 'Database connection failed (Code: ' . $code . '). Please check DB_HOST, DB_NAME, DB_USER, and DB_PASS in GitHub Secrets and re-run deploy.';
}

$setupConfigured = defined('SETUP_KEY') && trim((string) SETUP_KEY) !== '';

if (!$locked && $dbReady && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string) ($_POST['csrf_token'] ?? '');
    $setupKey = (string) ($_POST['setup_key'] ?? '');
    $username = trim((string) ($_POST['username'] ?? ''));
    $displayName = trim((string) ($_POST['display_name'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['password_confirm'] ?? '');

    if (!verify_csrf_token($csrf)) {
        $error = 'Session expired. Please refresh and try again.';
    } elseif (!$setupConfigured) {
        $error = 'SETUP_KEY is not configured in GitHub Secrets.';
    } elseif (!hash_equals((string) SETUP_KEY, $setupKey)) {
        $error = 'Incorrect setup key.';
    } elseif (!preg_match('/^[A-Za-z0-9_.-]{3,40}$/', $username)) {
        $error = 'Username must be 3–40 characters (letters, numbers, dot, dash, underscore).';
    } elseif ($displayName === '') {
        $error = 'Display name is required.';
    } elseif (strlen($password) < 8) {
        $error = 'Password must be at least 8 characters.';
    } elseif ($password !== $confirm) {
        $error = 'Passwords do not match.';
    } else {
        $hash = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $pdo->prepare(
            "INSERT INTO users (username, display_name, password_hash, role, created_at) VALUES (?, ?, ?, 'admin', ?)"
        );
        $stmt->execute([$username, $displayName, $hash, now_str()]);
        session_regenerate_id(true);
        $_SESSION['user'] = [
            'id' => (int) $pdo->lastInsertId(),
            'username' => $username,
            'display_name' => $displayName,
            'role' => 'admin',
        ];
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        header('Location: index.php');
        exit;
    }
}

$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>First-Time Setup — MZ Computer Solutions</title>
  <link rel="stylesheet" href="styles.css" />
</head>
<body class="auth-body">
  <div class="auth-card">
    <div class="brand auth-brand">
      <div class="brand-badge">MZ</div>
      <div>
        <h1>MZ Computer Solutions</h1>
        <p>First-Time Admin Account Setup</p>
      </div>
    </div>

    <?php if ($locked): ?>
      <div class="auth-alert info">Setup is already complete and locked. Please sign in with your staff account.</div>
      <a href="login.php" class="btn btn-primary btn-block">Go to Login</a>
    <?php else: ?>
      <?php if ($error !== ''): ?>
        <div class="auth-alert error"><?php echo h($error); ?></div>
      <?php endif; ?>

      <p class="auth-intro">Create the first admin login using the <strong>SETUP_KEY</strong> stored in your GitHub Repository Secrets. This page locks automatically once created.</p>

      <form method="post" autocomplete="off">
        <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>" />
        <label class="auth-field">
          <span>Setup Key</span>
          <input type="password" name="setup_key" required placeholder="From GitHub Secrets (SETUP_KEY)" />
        </label>
        <label class="auth-field">
          <span>Admin Username</span>
          <input type="text" name="username" required placeholder="e.g. admin" />
        </label>
        <label class="auth-field">
          <span>Display Name</span>
          <input type="text" name="display_name" required placeholder="e.g. Shop Admin" />
        </label>
        <label class="auth-field">
          <span>Password (min 8 characters)</span>
          <input type="password" name="password" required minlength="8" />
        </label>
        <label class="auth-field">
          <span>Confirm Password</span>
          <input type="password" name="password_confirm" required minlength="8" />
        </label>
        <button type="submit" class="btn btn-primary btn-block" <?php echo $dbReady ? '' : 'disabled'; ?>>Create Admin Account</button>
      </form>
    <?php endif; ?>
  </div>
</body>
</html>
