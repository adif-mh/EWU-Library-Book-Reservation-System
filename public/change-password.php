<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

$user = require_authenticated_user();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    try {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        if (strlen($new) < 8) {
            throw new InvalidArgumentException('New password must be at least 8 characters.');
        }
        if ($new !== $confirm) {
            throw new InvalidArgumentException('New passwords do not match.');
        }

        $row = db_one('SELECT password_hash FROM Users WHERE user_id = ?', [(int) $user['user_id']]);
        if ($row === null || !password_verify($current, (string) $row['password_hash'])) {
            throw new InvalidArgumentException('Current password is incorrect.');
        }

        db_exec('UPDATE Users SET password_hash = ? WHERE user_id = ?',
                [password_hash($new, PASSWORD_DEFAULT), (int) $user['user_id']]);
        session_regenerate_id(true);
        flash('ok', 'Password changed.');
        header('Location: change-password.php');
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (mysqli_sql_exception $e) {
        $error = db_error_message($e);
    }
}

layout_header('Change password', 'change-password.php');
?>
<?php if ($error !== null): ?>
  <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
<?php endif; ?>

<form method="post" class="card form-card">
  <?= csrf_hidden_field() ?>
  <label class="field">
    <span>Current password</span>
    <input type="password" name="current_password" required autocomplete="current-password">
  </label>
  <label class="field">
    <span>New password</span>
    <input type="password" name="new_password" minlength="8" required autocomplete="new-password">
  </label>
  <label class="field">
    <span>Confirm new password</span>
    <input type="password" name="confirm_password" minlength="8" required autocomplete="new-password">
  </label>
  <div class="form-actions">
    <button type="submit" class="btn btn-primary">Change password</button>
  </div>
</form>
<?php layout_footer(); ?>
