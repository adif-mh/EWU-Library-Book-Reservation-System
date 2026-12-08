<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

$user = require_authenticated_user();

if ($user['role'] === 'Librarian') {
    $stats = db_one(
        'SELECT
            (SELECT COUNT(*) FROM Books)                                    AS books,
            (SELECT COUNT(*) FROM Users WHERE role = "Student")              AS students,
            (SELECT COUNT(*) FROM Borrow_Records WHERE return_date IS NULL)  AS active_loans,
            (SELECT COUNT(*) FROM Reservations WHERE status = "Pending")     AS pending,
            (SELECT COUNT(*) FROM v_active_loans WHERE days_overdue > 0)     AS overdue,
            (SELECT COALESCE(SUM(fine_amount), 0) FROM Borrow_Records
              WHERE fine_status = "Unpaid")                                  AS unpaid_fines'
    );

    $overdue = db_all('SELECT * FROM v_active_loans WHERE days_overdue > 0 ORDER BY days_overdue DESC');
    $pending = db_all(
        'SELECT r.reservation_id, u.full_name, u.username, b.title, r.reservation_date
           FROM Reservations r
           JOIN Users u ON u.user_id = r.user_id
           JOIN Books b ON b.book_id = r.book_id
          WHERE r.status = "Pending"
          ORDER BY r.reservation_date'
    );

    $actions = '<a class="btn btn-primary" href="reservations.php">' . icon('bookmark-check') . '<span>Issue book</span></a>'
             . '<a class="btn" href="loans.php">' . icon('arrow-return') . '<span>Returns</span></a>';

    layout_header('Dashboard', 'dashboard.php', 'Library overview', $actions);
    ?>
    <div class="stats">
      <a class="stat-card" href="books.php">
        <span class="stat-icon"><?= icon('book') ?></span>
        <span class="stat-body"><span class="stat-value"><?= (int) $stats['books'] ?></span><span class="stat-label">Book titles</span></span>
      </a>
      <a class="stat-card" href="users.php">
        <span class="stat-icon"><?= icon('users') ?></span>
        <span class="stat-body"><span class="stat-value"><?= (int) $stats['students'] ?></span><span class="stat-label">Students</span></span>
      </a>
      <a class="stat-card" href="loans.php">
        <span class="stat-icon"><?= icon('clock') ?></span>
        <span class="stat-body"><span class="stat-value"><?= (int) $stats['active_loans'] ?></span><span class="stat-label">Active loans</span></span>
      </a>
      <a class="stat-card" href="reservations.php">
        <span class="stat-icon"><?= icon('bookmark-check') ?></span>
        <span class="stat-body"><span class="stat-value"><?= (int) $stats['pending'] ?></span><span class="stat-label">Pending reservations</span></span>
      </a>
      <a class="stat-card" href="loans.php">
        <span class="stat-icon danger"><?= icon('alert') ?></span>
        <span class="stat-body"><span class="stat-value"><?= (int) $stats['overdue'] ?></span><span class="stat-label">Overdue</span></span>
      </a>
      <a class="stat-card" href="loans.php">
        <span class="stat-icon warn"><?= icon('wallet') ?></span>
        <span class="stat-body"><span class="stat-value"><?= escape_html(money($stats['unpaid_fines'])) ?></span><span class="stat-label">Unpaid fines</span></span>
      </a>
    </div>

    <section class="card table-card" data-table-card>
      <div class="table-toolbar">
        <div class="table-toolbar-info">
          <h2 class="table-title">Overdue loans</h2>
          <span class="count"><?= count($overdue) ?></span>
        </div>
        <div class="table-toolbar-actions">
          <a class="btn btn-sm" href="loans.php"><?= icon('arrow-return') ?><span>View all</span></a>
        </div>
      </div>
      <?php if ($overdue === []): ?>
        <div class="empty"><?= icon('check-circle') ?><p>Nothing overdue.</p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table" data-table data-page-size="8">
            <thead>
              <tr><th>Student</th><th>Book</th><th data-sort="text">Due</th><th class="num" data-sort="num">Days overdue</th><th class="num" data-sort="num">Fine</th></tr>
            </thead>
            <tbody>
              <?php foreach ($overdue as $row): ?>
                <tr>
                  <td><?= escape_html($row['full_name']) ?><span class="cell-sub"><?= escape_html($row['username']) ?></span></td>
                  <td><?= escape_html($row['title']) ?></td>
                  <td><?= escape_html($row['due_date']) ?></td>
                  <td class="num"><span class="badge bad badge-dot"><?= (int) $row['days_overdue'] ?></span></td>
                  <td class="num"><?= escape_html(money((int) $row['days_overdue'] * 25)) ?></td>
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
          <h2 class="table-title">Pending reservations</h2>
          <span class="count"><?= count($pending) ?></span>
        </div>
        <div class="table-toolbar-actions">
          <a class="btn btn-sm" href="reservations.php"><?= icon('bookmark-check') ?><span>Manage</span></a>
        </div>
      </div>
      <?php if ($pending === []): ?>
        <div class="empty"><?= icon('check-circle') ?><p>No pending reservations.</p></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table" data-table data-page-size="8">
            <thead>
              <tr><th>#</th><th>Student</th><th>Book</th><th data-sort="text">Requested</th></tr>
            </thead>
            <tbody>
              <?php foreach ($pending as $row): ?>
                <tr>
                  <td class="num"><?= (int) $row['reservation_id'] ?></td>
                  <td><?= escape_html($row['full_name']) ?><span class="cell-sub"><?= escape_html($row['username']) ?></span></td>
                  <td><?= escape_html($row['title']) ?></td>
                  <td><?= escape_html($row['reservation_date']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
      <div class="table-footer" data-table-footer></div>
    </section>
    <?php
} else {
    $loans = db_all(
        'SELECT * FROM v_active_loans WHERE user_id = ? ORDER BY due_date',
        [$user['user_id']]
    );
    $stats = db_one(
        'SELECT
            (SELECT COUNT(*) FROM Reservations WHERE user_id = ? AND status = "Pending") AS pending,
            (SELECT COALESCE(SUM(br.fine_amount), 0)
               FROM Borrow_Records br
               JOIN Reservations r ON r.reservation_id = br.reservation_id
              WHERE r.user_id = ? AND br.fine_status = "Unpaid") AS unpaid_fine',
        [$user['user_id'], $user['user_id']]
    );
    $registration = db_one('SELECT status, fee_amount FROM Registrations WHERE user_id = ?', [$user['user_id']]);
    $paid = ($registration['status'] ?? '') === 'Paid';

    $actions = '<a class="btn btn-primary" href="catalog.php">' . icon('search') . '<span>Browse catalog</span></a>'
             . '<a class="btn" href="my-reservations.php">' . icon('bookmark') . '<span>Reservations</span></a>';

    layout_header('Dashboard', 'dashboard.php', 'Your library account', $actions);
    ?>
    <div class="alert <?= $paid ? 'ok' : 'error' ?>">
      <?= icon($paid ? 'check-circle' : 'alert') ?>
      <span>
        <strong>Membership:</strong>
        <?php if ($paid): ?>
          Paid (<?= escape_html(money($registration['fee_amount'])) ?>)
        <?php else: ?>
          Unpaid (<?= escape_html(money($registration['fee_amount'])) ?>) — visit the library desk.
        <?php endif; ?>
      </span>
    </div>

    <div class="stats">
      <a class="stat-card" href="my-loans.php">
        <span class="stat-icon"><?= icon('clock') ?></span>
        <span class="stat-body"><span class="stat-value"><?= count($loans) ?></span><span class="stat-label">Books on loan</span></span>
      </a>
      <a class="stat-card" href="my-reservations.php">
        <span class="stat-icon"><?= icon('bookmark-check') ?></span>
        <span class="stat-body"><span class="stat-value"><?= (int) $stats['pending'] ?></span><span class="stat-label">Pending reservations</span></span>
      </a>
      <a class="stat-card" href="my-loans.php">
        <span class="stat-icon warn"><?= icon('wallet') ?></span>
        <span class="stat-body"><span class="stat-value"><?= escape_html(money($stats['unpaid_fine'])) ?></span><span class="stat-label">Unpaid fine</span></span>
      </a>
    </div>

    <section class="card table-card" data-table-card>
      <div class="table-toolbar">
        <div class="table-toolbar-info">
          <h2 class="table-title">Current loans</h2>
          <span class="count"><?= count($loans) ?></span>
        </div>
      </div>
      <?php if ($loans === []): ?>
        <div class="empty"><?= icon('book-open') ?><p>No active loans.</p><a class="btn btn-sm" href="catalog.php">Browse catalog</a></div>
      <?php else: ?>
        <div class="table-wrap">
          <table class="data-table" data-table data-page-size="8">
            <thead>
              <tr><th>Book</th><th data-sort="text">Issued</th><th data-sort="text">Due</th><th>Status</th></tr>
            </thead>
            <tbody>
              <?php foreach ($loans as $loan): ?>
                <tr>
                  <td><?= escape_html($loan['title']) ?></td>
                  <td><?= escape_html($loan['issue_date']) ?></td>
                  <td><?= escape_html($loan['due_date']) ?></td>
                  <td>
                    <?php if ((int) $loan['days_overdue'] > 0): ?>
                      <span class="badge bad badge-dot"><?= (int) $loan['days_overdue'] ?> days overdue</span>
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
    <?php
}
layout_footer();
