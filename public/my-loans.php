<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

$user = require_role('Student');

$active = db_all(
    'SELECT * FROM v_active_loans WHERE user_id = ? ORDER BY due_date',
    [$user['user_id']]
);

$history = db_all(
    'SELECT br.borrow_id, b.title, br.issue_date, br.due_date, br.return_date,
            br.fine_amount, br.fine_status
       FROM Borrow_Records br
       JOIN Reservations r ON r.reservation_id = br.reservation_id
       JOIN Books b        ON b.book_id = r.book_id
      WHERE r.user_id = ? AND br.return_date IS NOT NULL
      ORDER BY br.return_date DESC',
    [$user['user_id']]
);

$totals = db_one(
    'SELECT COALESCE(SUM(CASE WHEN br.fine_status = "Unpaid" THEN br.fine_amount END), 0) AS unpaid,
            COALESCE(SUM(br.fine_amount), 0)                                          AS total_fines
       FROM Borrow_Records br
       JOIN Reservations r ON r.reservation_id = br.reservation_id
      WHERE r.user_id = ?',
    [$user['user_id']]
);

layout_header('My loans', 'my-loans.php');
?>
<div class="stats">
  <a class="stat-card" href="my-loans.php">
    <span class="stat-icon"><?= icon('clock') ?></span>
    <span class="stat-body"><span class="stat-value"><?= count($active) ?></span><span class="stat-label">On loan</span></span>
  </a>
  <a class="stat-card" href="my-loans.php">
    <span class="stat-icon warn"><?= icon('wallet') ?></span>
    <span class="stat-body"><span class="stat-value"><?= escape_html(money($totals['unpaid'])) ?></span><span class="stat-label">Unpaid fine</span></span>
  </a>
  <a class="stat-card" href="my-loans.php">
    <span class="stat-icon"><?= icon('scroll') ?></span>
    <span class="stat-body"><span class="stat-value"><?= escape_html(money($totals['total_fines'])) ?></span><span class="stat-label">Total fines</span></span>
  </a>
</div>

<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">Currently borrowed</h2>
      <span class="count"><?= count($active) ?></span>
    </div>
  </div>
  <?php if ($active === []): ?>
    <div class="empty"><?= icon('book-open') ?><p>No books on loan.</p><a class="btn btn-sm" href="catalog.php">Browse catalog</a></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table" data-table data-page-size="10">
        <thead>
          <tr><th data-sort="text">Book</th><th data-sort="text">Issued</th><th data-sort="text">Due</th><th>Status</th></tr>
        </thead>
        <tbody>
          <?php foreach ($active as $row): ?>
            <tr>
              <td class="cell-title"><?= escape_html($row['title']) ?></td>
              <td><?= escape_html($row['issue_date']) ?></td>
              <td><?= escape_html($row['due_date']) ?></td>
              <td>
                <?php if ((int) $row['days_overdue'] > 0): ?>
                  <span class="badge bad badge-dot"><?= (int) $row['days_overdue'] ?> days overdue · <?= escape_html(money((int) $row['days_overdue'] * 25)) ?></span>
                <?php else: ?>
                  <span class="badge ok badge-dot">On time</span>
                <?php endif; ?>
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
      <h2 class="table-title">History</h2>
      <span class="count"><?= count($history) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search history" aria-label="Search loan history">
      </label>
      <select class="select" data-table-filter="fine" aria-label="Filter by fine status">
        <option value="">All returns</option>
        <option value="Unpaid">Unpaid fine</option>
        <option value="Paid">Paid fine</option>
        <option value="None">No fine</option>
      </select>
    </div>
  </div>
  <?php if ($history === []): ?>
    <div class="empty"><?= icon('clock') ?><p>Nothing returned yet.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table" data-table data-page-size="10">
        <thead>
          <tr><th data-sort="text">Book</th><th data-sort="text">Issued</th><th data-sort="text">Due</th><th data-sort="text">Returned</th><th>Fine</th></tr>
        </thead>
        <tbody>
          <?php foreach ($history as $row): ?>
            <tr data-fine="<?= escape_html($row['fine_status']) ?>">
              <td class="cell-title"><?= escape_html($row['title']) ?></td>
              <td><?= escape_html($row['issue_date']) ?></td>
              <td><?= escape_html($row['due_date']) ?></td>
              <td><?= escape_html($row['return_date']) ?></td>
              <td>
                <?php if ((float) $row['fine_amount'] > 0): ?>
                  <span class="badge <?= $row['fine_status'] === 'Paid' ? 'ok' : 'bad' ?> badge-dot">
                    <?= escape_html(money($row['fine_amount'])) ?> · <?= escape_html($row['fine_status']) ?>
                  </span>
                <?php else: ?>—<?php endif; ?>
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
