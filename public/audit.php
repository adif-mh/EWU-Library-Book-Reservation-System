<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

require_role('Librarian');

$rows = db_all('SELECT * FROM Audit_Log ORDER BY audit_id DESC LIMIT 100');

layout_header('Audit log', 'audit.php', 'Delete trail');
?>
<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">Entries</h2>
      <span class="count"><?= count($rows) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search audit log" aria-label="Search audit log">
      </label>
      <select class="select" data-table-filter="tableName" aria-label="Filter by table">
        <option value="">All tables</option>
        <option value="Books">Books</option>
        <option value="Users">Users</option>
      </select>
    </div>
  </div>
  <?php if ($rows === []): ?>
    <div class="empty"><?= icon('scroll') ?><p>No audit entries yet.</p></div>
  <?php else: ?>
    <div class="table-wrap">
      <table class="data-table" data-table data-page-size="10">
        <thead>
          <tr>
            <th class="num">#</th>
            <th data-sort="text">Table</th>
            <th data-sort="text">Action</th>
            <th class="num" data-sort="num">Row</th>
            <th data-sort="text">Details</th>
            <th data-sort="text">When</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($rows as $row): ?>
            <tr data-table-name="<?= escape_html($row['table_name']) ?>">
              <td class="num"><?= (int) $row['audit_id'] ?></td>
              <td><span class="badge neutral"><?= escape_html($row['table_name']) ?></span></td>
              <td><?= status_badge((string) $row['action_type']) ?></td>
              <td class="num"><?= (int) $row['row_pk'] ?></td>
              <td><?= escape_html($row['details']) ?></td>
              <td><?= escape_html($row['changed_at']) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
  <div class="table-footer" data-table-footer></div>
</section>
<?php layout_footer(); ?>
