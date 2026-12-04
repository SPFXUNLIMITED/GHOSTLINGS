<?php
/**
 * quote-login.php — GhostQuote customer login page.
 *
 * Authenticates customers (customers table, email + password_hash) and sets
 * quote_customer_id / quote_customer_email in the session, then redirects to /quote/.
 *
 * Belongs to the GhostQuote repo (SPFXUNLIMITED/Ghost-Quote). It is staged in
 * GHOSTLINGS temporarily and will be moved to /quote/
 * (web root: /var/www/spfx_ghostlaser/quote/public/).
 *
 * AFTER THE MOVE: update the SHARED_AUTH path below — it is the only line that
 * needs to change. The shared DB connection (db.php) is resolved from the same
 * directory as SHARED_AUTH.
 *
 * Intentionally unstyled: no CSS, images, or layout includes. GhostQuote themes it.
 */

// UPDATE AFTER MOVING TO THE GHOSTQUOTE REPO: point this at /var/www/spfx_ghostlaser/project/auth.php.
define('SHARED_AUTH', __DIR__ . '/../project/auth.php');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

if (!empty($_SESSION['quote_customer_id'])) {
    header('Location: /quote/');
    exit;
}

if (empty($_SESSION['quote_login_csrf'])) {
    $_SESSION['quote_login_csrf'] = bin2hex(random_bytes(32));
}

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_once SHARED_AUTH;
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        require_once dirname(SHARED_AUTH) . '/db.php';
    }

    $email = trim((string) ($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    $token = (string) ($_POST['csrf_token'] ?? '');
    $genericError = 'Invalid email or password.';

    if (!hash_equals($_SESSION['quote_login_csrf'], $token) || $email === '' || $password === '') {
        $error = $genericError;
    } else {
        try {
            $stmt = $pdo->prepare('SELECT id, email, password_hash FROM customers WHERE email = ? LIMIT 1');
            $stmt->execute([$email]);
            $customer = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Throwable $e) {
            error_log('quote-login: ' . $e->getMessage());
            $customer = false;
        }

        if ($customer && !empty($customer['password_hash']) && password_verify($password, $customer['password_hash'])) {
            session_regenerate_id(true);
            unset($_SESSION['quote_login_csrf']);
            $_SESSION['quote_customer_id'] = (int) $customer['id'];
            $_SESSION['quote_customer_email'] = (string) $customer['email'];
            header('Location: /quote/');
            exit;
        }

        $error = $genericError;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Customer Login</title>
</head>
<body>
<h1>Customer Login</h1>
<?php if ($error !== ''): ?>
<p role="alert"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
<?php endif; ?>
<form method="post" action="">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['quote_login_csrf'], ENT_QUOTES, 'UTF-8') ?>">
    <p>
        <label for="email">Email</label><br>
        <input type="email" id="email" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>" autocomplete="email" required>
    </p>
    <p>
        <label for="password">Password</label><br>
        <input type="password" id="password" name="password" autocomplete="current-password" required>
    </p>
    <p><button type="submit">Log in</button></p>
</form>
</body>
</html>
