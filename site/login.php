<?php
declare(strict_types=1);

require_once __DIR__ . '/db.php';
start_app_session();

$error = '';
$username = '';

try {
    $pdo = get_pdo();
    if (user_count($pdo) === 0) {
        header('Location: setup.php');
        exit;
    }
} catch (Throwable $e) {
    $code = ($e instanceof PDOException && isset($e->errorInfo[1])) ? (string) $e->errorInfo[1] : (string) $e->getCode();
    $error = 'Database connection failed (Code: ' . $code . '). Please check your InfinityFree database secrets in GitHub.';
    $pdo = null;
}

if (current_user() !== null) {
    header('Location: index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo instanceof PDO) {
    $csrf = (string) ($_POST['csrf_token'] ?? '');
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if (!verify_csrf_token($csrf)) {
        $error = 'Session expired. Please refresh and try again.';
    } elseif ($username === '' || $password === '') {
        $error = 'Please enter both username and password.';
    } else {
        $stmt = $pdo->prepare('SELECT id, username, display_name, password_hash, role FROM users WHERE username = ? LIMIT 1');
        $stmt->execute([$username]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, (string) $user['password_hash'])) {
            $error = 'Invalid username or password.';
        } else {
            session_regenerate_id(true);
            $_SESSION['user'] = [
                'id' => (int) $user['id'],
                'username' => (string) $user['username'],
                'display_name' => (string) $user['display_name'],
                'role' => (string) $user['role'],
            ];
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            header('Location: index.php');
            exit;
        }
    }
}

$csrfToken = get_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Staff Login — MZ Computer Solutions</title>
  <link rel="stylesheet" href="styles.css" />
</head>
<body class="auth-body">
  <div class="auth-card">
    <div class="brand auth-brand">
      <div class="brand-badge">MZ</div>
      <div>
        <h1>MZ Computer Solutions</h1>
        <p>Repair Job Tracker — Staff Login</p>
      </div>
    </div>

    <?php if ($error !== ''): ?>
      <div class="auth-alert error"><?php echo h($error); ?></div>
    <?php endif; ?>

    <form method="post" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?php echo h($csrfToken); ?>" />
      <label class="auth-field">
        <span>Username</span>
        <input type="text" name="username" required autofocus value="<?php echo h($username); ?>" placeholder="Enter staff username" />
      </label>
      <label class="auth-field">
        <span>Password</span>
        <input type="password" name="password" required placeholder="Enter password" />
      </label>
      <button type="submit" class="btn btn-primary btn-block">Sign In</button>
    </form>

    <p class="auth-note">Authorized shop staff only. Do not store real customer passwords during training.</p>
  </div>
</body>
</html>
