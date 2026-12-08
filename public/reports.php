<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/reports.php';

require_role('Librarian');

layout_header('Reports', 'reports.php', 'Assignment validation queries');
?>
<?php $first = true; ?>
<?php foreach (report_queries() as $query): ?>
  <?php
  $rows = [];
  $queryError = null;
  try {
      $rows = db_all($query['sql']);
  } catch (mysqli_sql_exception $e) {
      $queryError = $e->getMessage();
  }
  ?>
  <details class="card report-card" <?= $first ? 'open' : '' ?>>
    <summary>
      <span><?= escape_html($query['title']) ?></span>
      <span class="count"><?= count($rows) ?></span>
    </summary>
    <?php $first = false; ?>
    <?php if ($queryError !== null): ?>
      <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($queryError) ?></span></div>
    <?php elseif ($rows === []): ?>
      <div class="empty"><?= icon('empty') ?><p>No rows.</p></div>
    <?php else: ?>
      <div data-table-card>
        <div class="table-wrap">
          <table class="data-table" data-table data-page-size="10">
            <thead>
              <tr>
                <?php foreach (array_keys($rows[0]) as $column): ?>
                  <th data-sort="text"><?= escape_html($column) ?></th>
                <?php endforeach; ?>
              </tr>
            </thead>
            <tbody>
              <?php foreach ($rows as $row): ?>
                <tr>
                  <?php foreach ($row as $value): ?>
                    <td><?= escape_html($value ?? '') ?></td>
                  <?php endforeach; ?>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
        <div class="table-footer" data-table-footer></div>
      </div>
    <?php endif; ?>
  </details>
<?php endforeach; ?>
<?php layout_footer(); ?>
