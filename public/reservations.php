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
        $reservationId = (int) post_value('reservation_id');
        if (post_value('action') === 'issue') {
            db_call('CALL sp_issue_book(?, @borrow_id)', [$reservationId]);
            $new = db_one('SELECT @borrow_id AS borrow_id');
            $loan = db_one(
                'SELECT br.borrow_id, br.due_date, b.title
                   FROM Borrow_Records br
                   JOIN Reservations r ON r.reservation_id = br.reservation_id
                   JOIN Books b        ON b.book_id = r.book_id
                  WHERE br.borrow_id = ?',
                [(int) $new['borrow_id']]
            );
            flash('ok', sprintf('Issued "%s". Due %s (borrow #%d).',
                $loan['title'], $loan['due_date'], $loan['borrow_id']));
        } elseif (post_value('action') === 'cancel') {
            db_exec('UPDATE Reservations SET status = "Cancelled"
                      WHERE reservation_id = ? AND status = "Pending"', [$reservationId]);
            flash('ok', 'Reservation cancelled.');
        }
        header('Location: reservations.php');
        exit;
    } catch (mysqli_sql_exception $e) {
        $error = db_error_message($e);
    }
}

$pending = db_all(
    'SELECT r.reservation_id, r.reservation_date, u.full_name, u.username, u.is_active,
            b.title, b.available_copies, b.total_copies
       FROM Reservations r
       JOIN Users u ON u.user_id = r.user_id
       JOIN Books b ON b.book_id = r.book_id
      WHERE r.status = "Pending"
      ORDER BY r.reservation_date, r.reservation_id'
);

$recent = db_all(
    'SELECT r.reservation_id, r.reservation_date, r.status, u.full_name, u.username, b.title,
            br.borrow_id, br.due_date, br.return_date
       FROM Reservations r
       JOIN Users u ON u.user_id = r.user_id
       JOIN Books b ON b.book_id = r.book_id
       LEFT JOIN Borrow_Records br ON br.reservation_id = r.reservation_id
      ORDER BY r.reservation_id DESC
      LIMIT 100'
);

layout_header('Reservations', 'reservations.php');
?>
<?php if ($error !== null): ?>
  <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
<?php endif; ?>

<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">Pending</h2>
      <span class="count"><?= count($pending) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search reservations" aria-label="Search pending reservations">
      </label>
    </div>
  </div>
  <?php if ($pending === []): ?>
    <div class="empty"><?= icon('check-circle') ?><p>No pending reservations.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table" data-table data-page-size="10">
        <thead>
          <tr>
            <th class="num">#</th>
            <th data-sort="text">Student</th>
            <th data-sort="text">Book</th>
            <th class="num" data-sort="num">Available</th>
            <th data-sort="text">Requested</th>
            <th class="num">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($pending as $row): ?>
            <?php $available = (int) $row['available_copies']; ?>
            <tr>
              <td class="num"><?= (int) $row['reservation_id'] ?></td>
              <td><?= escape_html($row['full_name']) ?><span class="cell-sub">@<?= escape_html($row['username']) ?></span></td>
              <td><?= escape_html($row['title']) ?></td>
              <td class="num">
                <span class="badge <?= $available > 0 ? 'ok' : 'bad' ?> badge-dot">
                  <?= $available ?> / <?= (int) $row['total_copies'] ?>
                </span>
              </td>
              <td><?= escape_html($row['reservation_date']) ?></td>
              <td>
                <div class="row-actions">
                  <button type="button" class="icon-btn"
                          data-dialog-open="issueDialog"
                          data-reservation-id="<?= (int) $row['reservation_id'] ?>"
                          data-title="<?= escape_html($row['title']) ?>"
                          data-student="<?= escape_html($row['full_name']) ?>"
                          data-available="<?= $available ?> of <?= (int) $row['total_copies'] ?>"
                          aria-label="Issue <?= escape_html($row['title']) ?>" title="Issue book">
                    <?= icon('bookmark-check') ?>
                  </button>
                  <form method="post" data-confirm="Cancel this reservation?">
                    <?= csrf_hidden_field() ?>
                    <input type="hidden" name="action" value="cancel">
                    <input type="hidden" name="reservation_id" value="<?= (int) $row['reservation_id'] ?>">
                    <button type="submit" class="icon-btn danger" aria-label="Cancel reservation" title="Cancel reservation">
                      <?= icon('x') ?>
                    </button>
                  </form>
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
      <h2 class="table-title">Recent reservations</h2>
      <span class="count"><?= count($recent) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search recent" aria-label="Search recent reservations">
      </label>
      <select class="select" data-table-filter="status" aria-label="Filter by status">
        <option value="">All statuses</option>
        <option value="Pending">Pending</option>
        <option value="Approved">Approved</option>
        <option value="Completed">Completed</option>
        <option value="Cancelled">Cancelled</option>
      </select>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table" data-table data-page-size="10">
      <thead>
        <tr>
          <th class="num">#</th>
          <th data-sort="text">Student</th>
          <th data-sort="text">Book</th>
          <th data-sort="text">Requested</th>
          <th>Status</th>
          <th>Loan</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($recent as $row): ?>
          <tr data-status="<?= escape_html($row['status']) ?>">
            <td class="num"><?= (int) $row['reservation_id'] ?></td>
            <td><?= escape_html($row['full_name']) ?><span class="cell-sub">@<?= escape_html($row['username']) ?></span></td>
            <td><?= escape_html($row['title']) ?></td>
            <td><?= escape_html($row['reservation_date']) ?></td>
            <td><?= status_badge((string) $row['status']) ?></td>
            <td>
              <?php if ($row['borrow_id'] !== null): ?>
                #<?= (int) $row['borrow_id'] ?>,
                <?= $row['return_date'] !== null ? 'returned ' . escape_html($row['return_date']) : 'due ' . escape_html($row['due_date']) ?>
              <?php else: ?>—<?php endif; ?>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="table-footer" data-table-footer></div>
</section>

<dialog class="dialog" id="issueDialog">
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="issue">
    <input type="hidden" name="reservation_id" data-fill="reservationId">
    <div class="dialog-header">
      <div>
        <h2 class="dialog-title">Issue book</h2>
        <p class="dialog-subtitle" data-fill="title"></p>
      </div>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <dl class="detail-list">
        <div><dt>Student</dt><dd data-fill="student"></dd></div>
        <div><dt>Available</dt><dd data-fill="available"></dd></div>
        <div><dt>Loan period</dt><dd>7 days</dd></div>
      </dl>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary">Issue book</button>
    </div>
  </form>
</dialog>
<?php layout_footer(); ?>
