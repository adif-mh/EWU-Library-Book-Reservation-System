<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

require_role('Librarian');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    try {
        $borrowId = (int) post_value('borrow_id');

        if (post_value('action') === 'return') {
            $returnDate = post_value('return_date') ?: date('Y-m-d');
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $returnDate) !== 1) {
                throw new InvalidArgumentException('Return date must be YYYY-MM-DD.');
            }
            db_call('CALL sp_return_book(?, ?, @fine)', [$borrowId, $returnDate]);
            $row = db_one('SELECT @fine AS fine');
            flash('ok', 'Book returned. Fine: ' . money($row['fine']) . '.');
        } elseif (post_value('action') === 'settle') {
            db_call('CALL sp_settle_fine(?)', [$borrowId]);
            flash('ok', 'Fine marked as paid.');
        }
        header('Location: loans.php');
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
    } catch (mysqli_sql_exception $e) {
        $error = db_error_message($e);
    }
}

$active = db_all(
    'SELECT v.*, b2.available_copies, b2.total_copies
       FROM v_active_loans v
       JOIN Books b2 ON b2.book_id = v.book_id
      ORDER BY v.due_date'
);

$fines = db_all(
    'SELECT br.borrow_id, u.full_name, u.username, b.title, br.return_date, br.due_date,
            br.fine_amount, br.fine_status
       FROM Borrow_Records br
       JOIN Reservations r ON r.reservation_id = br.reservation_id
       JOIN Users u        ON u.user_id = r.user_id
       JOIN Books b        ON b.book_id = r.book_id
      WHERE br.fine_amount > 0
      ORDER BY br.fine_status, br.return_date DESC'
);

layout_header('Returns & fines', 'loans.php');
?>
<?php if ($error !== null): ?>
  <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
<?php endif; ?>

<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">Active loans</h2>
      <span class="count"><?= count($active) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search loans" aria-label="Search active loans">
      </label>
      <select class="select" data-table-filter="overdue" aria-label="Filter by overdue status">
        <option value="">All loans</option>
        <option value="1">Overdue</option>
        <option value="0">On time</option>
      </select>
    </div>
  </div>
  <?php if ($active === []): ?>
    <div class="empty"><?= icon('check-circle') ?><p>No books are out.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table" data-table data-page-size="10">
        <thead>
          <tr>
            <th class="num">#</th>
            <th data-sort="text">Student</th>
            <th data-sort="text">Book</th>
            <th data-sort="text">Issued</th>
            <th data-sort="text">Due</th>
            <th class="num" data-sort="num">Overdue</th>
            <th class="num">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($active as $row): ?>
            <?php $isOverdue = (int) $row['days_overdue'] > 0; ?>
            <tr data-overdue="<?= $isOverdue ? '1' : '0' ?>">
              <td class="num"><?= (int) $row['borrow_id'] ?></td>
              <td><?= escape_html($row['full_name']) ?><span class="cell-sub">@<?= escape_html($row['username']) ?></span></td>
              <td><?= escape_html($row['title']) ?></td>
              <td><?= escape_html($row['issue_date']) ?></td>
              <td><?= escape_html($row['due_date']) ?></td>
              <td class="num">
                <?php if ($isOverdue): ?>
                  <span class="badge bad badge-dot"><?= (int) $row['days_overdue'] ?> d</span>
                <?php else: ?>
                  <span class="badge ok badge-dot">On time</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="row-actions">
                  <button type="button" class="icon-btn"
                          data-dialog-open="returnDialog"
                          data-borrow-id="<?= (int) $row['borrow_id'] ?>"
                          data-title="<?= escape_html($row['title']) ?>"
                          data-student="<?= escape_html($row['full_name']) ?>"
                          aria-label="Return <?= escape_html($row['title']) ?>" title="Return book">
                    <?= icon('arrow-return') ?>
                  </button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <div class="table-footer" data-table-footer></div>
</section>

<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">Fines</h2>
      <span class="count"><?= count($fines) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search fines" aria-label="Search fines">
      </label>
      <select class="select" data-table-filter="fine" aria-label="Filter by fine status">
        <option value="">All fines</option>
        <option value="Unpaid">Unpaid</option>
        <option value="Paid">Paid</option>
      </select>
    </div>
  </div>
  <?php if ($fines === []): ?>
    <div class="empty"><?= icon('check-circle') ?><p>No fines recorded.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table" data-table data-page-size="10">
        <thead>
          <tr>
            <th class="num">#</th>
            <th data-sort="text">Student</th>
            <th data-sort="text">Book</th>
            <th data-sort="text">Due</th>
            <th data-sort="text">Returned</th>
            <th class="num" data-sort="num">Fine</th>
            <th>Status</th>
            <th class="num">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($fines as $row): ?>
            <tr data-fine="<?= escape_html($row['fine_status']) ?>">
              <td class="num"><?= (int) $row['borrow_id'] ?></td>
              <td><?= escape_html($row['full_name']) ?><span class="cell-sub">@<?= escape_html($row['username']) ?></span></td>
              <td><?= escape_html($row['title']) ?></td>
              <td><?= escape_html($row['due_date']) ?></td>
              <td><?= escape_html($row['return_date']) ?></td>
              <td class="num"><?= escape_html(money($row['fine_amount'])) ?></td>
              <td><?= status_badge((string) $row['fine_status']) ?></td>
              <td>
                <div class="row-actions">
                  <?php if ($row['fine_status'] === 'Unpaid'): ?>
                    <form method="post" data-confirm="Mark this fine as paid?">
                      <?= csrf_hidden_field() ?>
                      <input type="hidden" name="action" value="settle">
                      <input type="hidden" name="borrow_id" value="<?= (int) $row['borrow_id'] ?>">
                      <button type="submit" class="icon-btn" aria-label="Mark fine paid" title="Mark fine paid">
                        <?= icon('credit-card') ?>
                      </button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <div class="table-footer" data-table-footer></div>
</section>

<dialog class="dialog" id="returnDialog">
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="return">
    <input type="hidden" name="borrow_id" data-fill="borrowId">
    <div class="dialog-header">
      <div>
        <h2 class="dialog-title">Return book</h2>
        <p class="dialog-subtitle" data-fill="title"></p>
      </div>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <p class="dialog-text">Borrowed by <strong data-fill="student"></strong>.</p>
      <label class="field">
        <span>Return date</span>
        <input type="date" name="return_date" value="<?= escape_html(date('Y-m-d')) ?>" required>
      </label>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary">Return book</button>
    </div>
  </form>
</dialog>
<?php layout_footer(); ?>
