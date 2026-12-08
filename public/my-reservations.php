<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

$user = require_role('Student');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_value('action') === 'cancel') {
    verify_csrf_token();
    try {
        // own pending reservations only
        $affected = db_exec(
            'UPDATE Reservations SET status = "Cancelled"
              WHERE reservation_id = ? AND user_id = ? AND status = "Pending"',
            [(int) post_value('reservation_id'), $user['user_id']]
        );
        flash($affected === 1 ? 'ok' : 'error',
              $affected === 1 ? 'Reservation cancelled.' : 'Reservation not found or no longer pending.');
    } catch (mysqli_sql_exception $e) {
        flash('error', db_error_message($e));
    }
    header('Location: my-reservations.php');
    exit;
}

$rows = db_all(
    'SELECT r.reservation_id, r.reservation_date, r.status,
            b.title, b.isbn,
            br.borrow_id, br.due_date, br.return_date, br.fine_amount, br.fine_status
       FROM Reservations r
       JOIN Books b ON b.book_id = r.book_id
       LEFT JOIN Borrow_Records br ON br.reservation_id = r.reservation_id
      WHERE r.user_id = ?
      ORDER BY r.reservation_id DESC',
    [$user['user_id']]
);

layout_header('My reservations', 'my-reservations.php');
?>
<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">Reservations</h2>
      <span class="count"><?= count($rows) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search reservations" aria-label="Search reservations">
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
  <?php if ($rows === []): ?>
    <div class="empty">
      <?= icon('bookmark') ?>
      <p>No reservations yet.</p>
      <a class="btn btn-sm" href="catalog.php">Browse catalog</a>
    </div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table" data-table data-page-size="10">
        <thead>
          <tr>
            <th class="num">#</th>
            <th data-sort="text">Book</th>
            <th data-sort="text">Requested</th>
            <th>Status</th>
            <th>Loan</th>
            <th class="num">Actions</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr data-status="<?= escape_html($row['status']) ?>">
              <td class="num"><?= (int) $row['reservation_id'] ?></td>
              <td>
                <span class="cell-title"><?= escape_html($row['title']) ?></span>
                <span class="cell-sub"><?= escape_html($row['isbn']) ?></span>
              </td>
              <td><?= escape_html($row['reservation_date']) ?></td>
              <td><?= status_badge((string) $row['status']) ?></td>
              <td>
                <?php if ($row['borrow_id'] !== null): ?>
                  <span class="badge neutral"><?= $row['return_date'] !== null ? 'Returned ' . escape_html($row['return_date']) : 'Due ' . escape_html($row['due_date']) ?></span>
                  <?php if ((float) $row['fine_amount'] > 0): ?>
                    <span class="badge <?= $row['fine_status'] === 'Paid' ? 'ok' : 'bad' ?> badge-dot"><?= escape_html(money($row['fine_amount'])) ?></span>
                  <?php endif; ?>
                <?php else: ?>-<?php endif; ?>
              </td>
              <td>
                <div class="row-actions">
                  <?php if ($row['status'] === 'Pending'): ?>
                    <form method="post" data-confirm="Cancel this reservation?">
                      <?= csrf_hidden_field() ?>
                      <input type="hidden" name="action" value="cancel">
                      <input type="hidden" name="reservation_id" value="<?= (int) $row['reservation_id'] ?>">
                      <button type="submit" class="icon-btn danger" aria-label="Cancel reservation" title="Cancel reservation">
                        <?= icon('x') ?>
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
<?php layout_footer(); ?>
