<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

require_role('Librarian');
$error = null;
$openDialog = false;

// would setting this parent create a cycle?
function category_would_cycle(int $categoryId, int $parentId): bool
{
    $current = $parentId;
    $seen = [];
    while ($current > 0 && !isset($seen[$current])) {
        if ($current === $categoryId) {
            return true;
        }
        $seen[$current] = true;
        $row = db_one('SELECT parent_category_id FROM Categories WHERE category_id = ?', [$current]);
        if ($row === null) {
            return false;
        }
        $current = (int) ($row['parent_category_id'] ?? 0);
    }
    return false;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $postedAction = post_value('action');
    try {
        $name = post_value('category_name');
        $dept = strtoupper(post_value('department_code'));
        $parent = (int) post_value('parent_category_id');

        if ($postedAction !== 'delete' && ($name === '' || mb_strlen($name) > 100)) {
            throw new InvalidArgumentException('Category name is required (max 100 characters).');
        }
        if ($postedAction !== 'delete' && preg_match('/^[A-Z]{2,15}$/', $dept) !== 1) {
            throw new InvalidArgumentException('Department code must be 2-15 letters, e.g. CSE.');
        }

        switch ($postedAction) {
            case 'create':
                db_exec(
                    'INSERT INTO Categories (category_name, department_code, parent_category_id)
                     VALUES (?, ?, ?)',
                    [$name, $dept, $parent > 0 ? $parent : null]
                );
                flash('ok', 'Category added.');
                break;
            case 'update':
                $id = (int) post_value('category_id');
                if ($parent === $id || category_would_cycle($id, $parent)) {
                    throw new InvalidArgumentException('That parent would create a category cycle.');
                }
                db_exec(
                    'UPDATE Categories SET category_name = ?, department_code = ?, parent_category_id = ?
                      WHERE category_id = ?',
                    [$name, $dept, $parent > 0 ? $parent : null, $id]
                );
                flash('ok', 'Category updated.');
                break;
            case 'delete':
                db_exec('DELETE FROM Categories WHERE category_id = ?', [(int) post_value('category_id')]);
                flash('ok', 'Category deleted.');
                break;
        }
        header('Location: categories.php');
        exit;
    } catch (InvalidArgumentException $e) {
        $error = $e->getMessage();
        $openDialog = in_array($postedAction, ['create', 'update'], true);
    } catch (mysqli_sql_exception $e) {
        $error = db_error_message($e);
        $openDialog = in_array($postedAction, ['create', 'update'], true);
    }
}

$editing = null;
if (($editId = int_or_null('edit')) !== null) {
    $editing = db_one('SELECT * FROM Categories WHERE category_id = ?', [$editId]);
}
$openDialog = $openDialog || $editing !== null;

$isUpdate = $editing !== null || ($_SERVER['REQUEST_METHOD'] === 'POST' && post_value('action') === 'update');
$categoryId = (int) ($editing['category_id'] ?? post_value('category_id'));
$form = [
    'category_name' => $editing['category_name'] ?? post_value('category_name'),
    'department_code' => $editing['department_code'] ?? post_value('department_code'),
    'parent_category_id' => (int) ($editing['parent_category_id'] ?? post_value('parent_category_id')),
];

$categories = db_all(
    'SELECT c.category_id, c.category_name, c.department_code, c.parent_category_id,
            p.category_name AS parent_name,
            (SELECT COUNT(*) FROM Books b WHERE b.category_id = c.category_id) AS books
       FROM Categories c
       LEFT JOIN Categories p ON p.category_id = c.parent_category_id
      ORDER BY c.department_code, c.category_name'
);

$actions = '<button type="button" class="btn btn-primary" data-dialog-open="categoryDialog">' . icon('plus') . '<span>Add category</span></button>';
layout_header('Categories', 'categories.php', '', $actions);
?>
<?php if ($error !== null): ?>
  <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
<?php endif; ?>

<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">All categories</h2>
      <span class="count"><?= count($categories) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search categories" aria-label="Search categories">
      </label>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table" data-table data-page-size="10">
      <thead>
        <tr>
          <th class="num">#</th>
          <th data-sort="text">Name</th>
          <th data-sort="text">Department</th>
          <th data-sort="text">Parent</th>
          <th class="num" data-sort="num">Books</th>
          <th class="num">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($categories as $category): ?>
          <tr>
            <td class="num"><?= (int) $category['category_id'] ?></td>
            <td class="cell-title"><?= escape_html($category['category_name']) ?></td>
            <td><span class="badge neutral"><?= escape_html($category['department_code']) ?></span></td>
            <td><?= escape_html($category['parent_name'] ?? '-') ?></td>
            <td class="num"><?= (int) $category['books'] ?></td>
            <td>
              <div class="row-actions">
                <a class="icon-btn" href="categories.php?edit=<?= (int) $category['category_id'] ?>"
                   aria-label="Edit <?= escape_html($category['category_name']) ?>" title="Edit"><?= icon('pen') ?></a>
                <form method="post" data-confirm="Delete this category?">
                  <?= csrf_hidden_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="category_id" value="<?= (int) $category['category_id'] ?>">
                  <button type="submit" class="icon-btn danger" aria-label="Delete <?= escape_html($category['category_name']) ?>" title="Delete">
                    <?= icon('trash') ?>
                  </button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="table-footer" data-table-footer></div>
</section>

<dialog class="dialog" id="categoryDialog" <?= $openDialog ? 'data-auto-open' : '' ?>>
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="<?= $isUpdate ? 'update' : 'create' ?>">
    <?php if ($isUpdate && $categoryId > 0): ?>
      <input type="hidden" name="category_id" value="<?= $categoryId ?>">
    <?php endif; ?>
    <div class="dialog-header">
      <h2 class="dialog-title"><?= $isUpdate ? 'Edit category' : 'Add category' ?></h2>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <div class="form-grid">
        <label class="field full">
          <span>Name</span>
          <input name="category_name" value="<?= escape_html($form['category_name']) ?>" required>
        </label>
        <label class="field">
          <span>Department code</span>
          <input name="department_code" value="<?= escape_html($form['department_code']) ?>" required>
        </label>
        <label class="field">
          <span>Parent category</span>
          <select name="parent_category_id">
            <option value="0">None (top level)</option>
            <?php foreach ($categories as $category): ?>
              <?php if ($isUpdate && (int) $category['category_id'] === $categoryId) continue; ?>
              <option value="<?= (int) $category['category_id'] ?>"
                <?= $form['parent_category_id'] === (int) $category['category_id'] ? 'selected' : '' ?>>
                <?= escape_html($category['category_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
      </div>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary"><?= $isUpdate ? 'Save changes' : 'Add category' ?></button>
    </div>
  </form>
</dialog>
<?php layout_footer(); ?>
