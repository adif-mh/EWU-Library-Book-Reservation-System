<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/layout.php';

$user = authenticated_user();
$error = null;
$username = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'seed') {
    verify_csrf_token();
    db();
    header('Location: index.php');
    exit;
}
$dbEmpty = database_is_empty();

if ($user === null && $_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $username = trim((string) ($_POST['username'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    if ($username === '' || $password === '') {
        $error = 'Username and password are required.';
    } elseif (authenticate_user($username, $password) !== null) {
        header('Location: dashboard.php');
        exit;
    } else {
        $error = 'Invalid username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#33241a">
    <title>Sign in - EWU Library</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="assets/css/app.css">
    <script src="assets/js/app.js" defer></script>
</head>
<body class="login-body">
<div class="login-shell">
  <aside class="login-brand">
    <div class="login-hero">
      <span class="brand-mark"><?= icon('book-open') ?></span>
      <h1>Your library, organized.</h1>
      <p>Catalog, reservations, loans and fines in one place.</p>
      <ul class="login-features">
        <li><?= icon('search') ?><span>Search the full catalog</span></li>
        <li><?= icon('bookmark-check') ?><span>Reserve and track books</span></li>
        <li><?= icon('clock') ?><span>See due dates and fines</span></li>
      </ul>
    </div>
    <div class="login-brand-top">
      <span class="login-brand-name">EWU Library</span>
    </div>
  </aside>

  <main class="login-panel">
    <div class="login-card card">
      <div class="login-heading">
        <h2>Sign in</h2>
        <p>Use your EWU Library account.</p>
      </div>

      <?php if ($user !== null): ?>
        <p>Signed in as <strong><?= escape_html($user['full_name']) ?></strong> (<?= escape_html($user['role']) ?>).</p>
        <a class="btn btn-primary btn-block" href="dashboard.php">Go to dashboard</a>
      <?php else: ?>
        <?php if ($error !== null): ?>
          <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
        <?php endif; ?>

        <?php if ($dbEmpty): ?>
          <div class="alert ok" role="status"><?= icon('check-circle') ?><span>Database is empty. Seed the data to get started.</span></div>
          <form method="POST">
            <?= csrf_hidden_field() ?>
            <input type="hidden" name="action" value="seed">
            <button type="submit" class="btn btn-block">Seed database</button>
          </form>
        <?php endif; ?>

        <form action="index.php" method="POST" class="login-form">
          <?= csrf_hidden_field() ?>
          <label class="field">
            <span>Username</span>
            <input class="input" type="text" name="username" value="<?= escape_html($username) ?>"
                   autocomplete="username" required>
          </label>
          <label class="field">
            <span>Password</span>
            <input class="input" type="password" name="password"
                   autocomplete="current-password" required>
          </label>
          <button type="submit" class="btn btn-primary btn-block">Sign in</button>
        </form>

        <details class="demo">
          <summary>Demo accounts</summary>
          <div class="demo-list">
            <button type="button" class="demo-chip" data-fill-username="librarian" data-fill-password="librarian123">
              <strong>Librarian</strong><span>librarian / librarian123</span>
            </button>
            <button type="button" class="demo-chip" data-fill-username="meheno.adif" data-fill-password="student123">
              <strong>Student</strong><span>meheno.adif / student123</span>
            </button>
            <button type="button" class="demo-chip" data-fill-username="farhana.akter" data-fill-password="student123">
              <strong>Unpaid member</strong><span>farhana.akter / student123</span>
            </button>
          </div>
        </details>
      <?php endif; ?>
    </div>
  </main>
</div>
</body>
</html>
