<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

require_role('Librarian');
$error = null;
$openDialog = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $postedAction = post_value('action');
    try {
        switch ($postedAction) {
            case 'create':
                $username = post_value('username');
                $ewuId = post_value('ewu_id');
                $name = post_value('full_name');
                $email = post_value('email');
                $password = (string) ($_POST['password'] ?? '');
                $role = post_value('role');

                if (preg_match('/^[A-Za-z0-9_.-]{3,50}$/', $username) !== 1) {
                    throw new InvalidArgumentException('Username must be 3-50 letters, digits, dot, dash or underscore.');
                }
                if (preg_match('/^[A-Za-z0-9-]{6,20}$/', $ewuId) !== 1) {
                    throw new InvalidArgumentException('EWU ID must be 6-20 letters, digits or dashes.');
                }
                if ($name === '') {
                    throw new InvalidArgumentException('Full name is required.');
                }
                if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    throw new InvalidArgumentException('A valid email is required.');
                }
                if (strlen($password) < 8) {
                    throw new InvalidArgumentException('Password must be at least 8 characters.');
                }
                if (!in_array($role, ['Student', 'Librarian'], true)) {
                    throw new InvalidArgumentException('Role must be Student or Librarian.');
                }

                db_exec(
                    'INSERT INTO Users (username, ewu_id, full_name, email, password_hash, role)
                     VALUES (?, ?, ?, ?, ?, ?)',
                    [$username, $ewuId, $name, $email, password_hash($password, PASSWORD_DEFAULT), $role]
                );
                flash('ok', 'User created. A membership registration row was created automatically for students.');
                break;

            case 'toggle':
                db_exec('UPDATE Users SET is_active = 1 - is_active WHERE user_id = ?',
                        [(int) post_value('user_id')]);
                flash('ok', 'Account status changed.');
                break;

            case 'pay':
                $method = post_value('payment_method');
                if (!in_array($method, ['bKash', 'Nagad', 'Rocket', 'Cash'], true)) {
                    throw new InvalidArgumentException('Choose a payment method.');
                }
                $txn = post_value('transaction_id');
                if ($txn === '') {
                    throw new InvalidArgumentException('Transaction / receipt id is required.');
                }
                db_call('CALL sp_pay_membership(?, ?, ?)',
                        [(int) post_value('user_id'), $method, $txn]);
                flash('ok', 'Membership payment recorded.');
                break;

            case 'reset_password':
                $newPassword = (string) ($_POST['new_password'] ?? '');
                if (strlen($newPassword) < 8) {
                    throw new InvalidArgumentException('Password must be at least 8 characters.');
                }
                db_exec('UPDATE Users SET password_hash = ? WHERE user_id = ?',
                        [password_hash($newPassword, PASSWORD_DEFAULT), (int) post_value('user_id')]);
                flash('ok', 'Password reset for ' . post_value('username') . '.');
                break;
        }
        header('Location: users.php');
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        $openDialog = $postedAction === 'create';
    } catch (mysqli_sql_exception $e) {
        $error = db_error_message($e);
        $openDialog = $postedAction === 'create';
    }
}

$users = db_all(
    'SELECT u.user_id, u.username, u.ewu_id, u.full_name, u.email, u.role, u.is_active, u.created_at,
            r.status AS membership, r.fee_amount, r.payment_method, r.transaction_id, r.paid_at
       FROM Users u
       LEFT JOIN Registrations r ON r.user_id = u.user_id
      ORDER BY u.role, u.full_name'
);

$userForm = [
    'username' => post_value('username'),
    'ewu_id' => post_value('ewu_id'),
    'full_name' => post_value('full_name'),
    'email' => post_value('email'),
    'role' => post_value('role', 'Student'),
];

$actions = '<button type="button" class="btn btn-primary" data-dialog-open="userDialog">' . icon('user-plus') . '<span>Add user</span></button>';
layout_header('Users', 'users.php', '', $actions);
?>
<?php if ($error !== null): ?>
  <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
<?php endif; ?>

<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">All users</h2>
      <span class="count"><?= count($users) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search users" aria-label="Search users">
      </label>
      <select class="select" data-table-filter="role" aria-label="Filter by role">
        <option value="">All roles</option>
        <option value="Student">Student</option>
        <option value="Librarian">Librarian</option>
      </select>
      <select class="select" data-table-filter="membership" aria-label="Filter by membership">
        <option value="">All memberships</option>
        <option value="Paid">Paid</option>
        <option value="Unpaid">Unpaid</option>
      </select>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table" data-table data-page-size="10">
      <thead>
        <tr>
          <th data-sort="text">User</th>
          <th data-sort="text">EWU ID</th>
          <th data-sort="text">Role</th>
          <th>Membership</th>
          <th>Status</th>
          <th class="num">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($users as $row): ?>
          <?php
          $membership = $row['role'] === 'Librarian' ? 'N/A' : ($row['membership'] ?? 'Unpaid');
          $isActive = (int) $row['is_active'] === 1;
          ?>
          <tr data-role="<?= escape_html($row['role']) ?>" data-membership="<?= escape_html($membership) ?>">
            <td>
              <div class="cell-user">
                <span class="avatar avatar-sm" aria-hidden="true"><?= escape_html(initials($row['full_name'])) ?></span>
                <span class="user-meta">
                  <span class="user-name"><?= escape_html($row['full_name']) ?></span>
                  <span class="user-role"><?= escape_html($row['email']) ?></span>
                </span>
              </div>
            </td>
            <td><?= escape_html($row['ewu_id']) ?><span class="cell-sub">@<?= escape_html($row['username']) ?></span></td>
            <td><span class="badge neutral"><?= escape_html($row['role']) ?></span></td>
            <td>
              <?php if ($row['role'] === 'Librarian'): ?>
                <span class="badge neutral">—</span>
              <?php elseif ($membership === 'Paid'): ?>
                <button type="button" class="badge ok badge-dot"
                        data-dialog-open="membershipViewDialog"
                        data-name="<?= escape_html($row['full_name']) ?>"
                        data-amount="<?= escape_html(money($row['fee_amount'])) ?>"
                        data-method="<?= escape_html($row['payment_method'] ?? '—') ?>"
                        data-txn="<?= escape_html($row['transaction_id'] ?? '—') ?>"
                        data-paid="<?= escape_html($row['paid_at'] ?? '—') ?>">
                  Paid
                </button>
              <?php else: ?>
                <button type="button" class="badge warn badge-dot"
                        data-dialog-open="membershipPayDialog"
                        data-user-id="<?= (int) $row['user_id'] ?>"
                        data-name="<?= escape_html($row['full_name']) ?>">
                  Unpaid
                </button>
              <?php endif; ?>
            </td>
            <td>
              <span class="badge <?= $isActive ? 'ok' : 'bad' ?> badge-dot"><?= $isActive ? 'Active' : 'Inactive' ?></span>
            </td>
            <td>
              <div class="row-actions">
                <button type="button" class="icon-btn"
                        data-dialog-open="resetPasswordDialog"
                        data-user-id="<?= (int) $row['user_id'] ?>"
                        data-username="<?= escape_html($row['username']) ?>"
                        data-name="<?= escape_html($row['full_name']) ?>"
                        aria-label="Reset password for <?= escape_html($row['full_name']) ?>" title="Reset password">
                  <?= icon('key') ?>
                </button>
                <div class="menu">
                  <button type="button" class="icon-btn" data-menu-toggle aria-expanded="false"
                          aria-label="More actions for <?= escape_html($row['full_name']) ?>" title="More actions">
                    <?= icon('more') ?>
                  </button>
                  <div class="menu-panel" hidden>
                    <form method="post" data-confirm="<?= $isActive ? 'Deactivate this account?' : 'Activate this account?' ?>">
                      <?= csrf_hidden_field() ?>
                      <input type="hidden" name="action" value="toggle">
                      <input type="hidden" name="user_id" value="<?= (int) $row['user_id'] ?>">
                      <button type="submit">
                        <?= icon('power') ?><span><?= $isActive ? 'Deactivate' : 'Activate' ?></span>
                      </button>
                    </form>
                  </div>
                </div>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="table-footer" data-table-footer></div>
</section>

<dialog class="dialog dialog-lg" id="userDialog" <?= $openDialog ? 'data-auto-open' : '' ?>>
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="create">
    <div class="dialog-header">
      <h2 class="dialog-title">Add user</h2>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <div class="form-grid">
        <label class="field">
          <span>Username</span>
          <input name="username" value="<?= escape_html($userForm['username']) ?>" required>
        </label>
        <label class="field">
          <span>EWU ID</span>
          <input name="ewu_id" value="<?= escape_html($userForm['ewu_id']) ?>" placeholder="2023-1-60-108" required>
        </label>
        <label class="field full">
          <span>Full name</span>
          <input name="full_name" value="<?= escape_html($userForm['full_name']) ?>" required>
        </label>
        <label class="field full">
          <span>Email</span>
          <input type="email" name="email" value="<?= escape_html($userForm['email']) ?>" required>
        </label>
        <label class="field">
          <span>Password</span>
          <input type="password" name="password" minlength="8" required autocomplete="new-password">
        </label>
        <label class="field">
          <span>Role</span>
          <select name="role">
            <option value="Student" <?= $userForm['role'] === 'Student' ? 'selected' : '' ?>>Student</option>
            <option value="Librarian" <?= $userForm['role'] === 'Librarian' ? 'selected' : '' ?>>Librarian</option>
          </select>
        </label>
      </div>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary">Create user</button>
    </div>
  </form>
</dialog>

<dialog class="dialog" id="membershipPayDialog">
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="pay">
    <input type="hidden" name="user_id" data-fill="userId">
    <div class="dialog-header">
      <div>
        <h2 class="dialog-title">Record payment</h2>
        <p class="dialog-subtitle" data-fill="name"></p>
      </div>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <div class="form-grid">
        <label class="field">
          <span>Amount</span>
          <input value="500 BDT" disabled>
        </label>
        <label class="field">
          <span>Method</span>
          <select name="payment_method">
            <option>bKash</option>
            <option>Nagad</option>
            <option>Rocket</option>
            <option>Cash</option>
          </select>
        </label>
        <label class="field full">
          <span>Transaction / receipt ID</span>
          <input name="transaction_id" required>
        </label>
      </div>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary">Record payment</button>
    </div>
  </form>
</dialog>

<dialog class="dialog" id="membershipViewDialog">
  <div class="dialog-header">
    <div>
      <h2 class="dialog-title">Membership</h2>
      <p class="dialog-subtitle" data-fill="name"></p>
    </div>
    <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
  </div>
  <div class="dialog-body">
    <dl class="detail-list">
      <div><dt>Status</dt><dd><span class="badge ok badge-dot">Paid</span></dd></div>
      <div><dt>Amount</dt><dd data-fill="amount"></dd></div>
      <div><dt>Method</dt><dd data-fill="method"></dd></div>
      <div><dt>Transaction</dt><dd data-fill="txn"></dd></div>
      <div><dt>Paid at</dt><dd data-fill="paid"></dd></div>
    </dl>
  </div>
  <div class="dialog-footer">
    <button type="button" class="btn" data-dialog-close>Close</button>
  </div>
</dialog>

<dialog class="dialog" id="resetPasswordDialog">
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="reset_password">
    <input type="hidden" name="user_id" data-fill="userId">
    <input type="hidden" name="username" data-fill="username">
    <div class="dialog-header">
      <div>
        <h2 class="dialog-title">Reset password</h2>
        <p class="dialog-subtitle" data-fill="name"></p>
      </div>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <label class="field">
        <span>New password</span>
        <input type="password" name="new_password" minlength="8" required autocomplete="new-password">
      </label>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary">Reset password</button>
    </div>
  </form>
</dialog>
<?php layout_footer(); ?>
