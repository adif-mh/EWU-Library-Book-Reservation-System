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
        $name = post_value('full_name');
        if ($postedAction !== 'delete' && ($name === '' || mb_strlen($name) > 120)) {
            throw new InvalidArgumentException('Author name is required (max 120 characters).');
        }

        switch ($postedAction) {
            case 'create':
                db_exec('INSERT INTO Authors (full_name) VALUES (?)', [$name]);
                flash('ok', 'Author added.');
                break;
            case 'update':
                db_exec('UPDATE Authors SET full_name = ? WHERE author_id = ?',
                        [$name, (int) post_value('author_id')]);
                flash('ok', 'Author updated.');
                break;
            case 'delete':
                db_exec('DELETE FROM Authors WHERE author_id = ?', [(int) post_value('author_id')]);
                flash('ok', 'Author deleted.');
                break;
        }
        header('Location: authors.php');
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
    $editing = db_one('SELECT * FROM Authors WHERE author_id = ?', [$editId]);
}
$openDialog = $openDialog || $editing !== null;

$isUpdate = $editing !== null || ($_SERVER['REQUEST_METHOD'] === 'POST' && post_value('action') === 'update');
$authorId = (int) ($editing['author_id'] ?? post_value('author_id'));
$nameValue = $editing['full_name'] ?? post_value('full_name');

$authors = db_all(
    'SELECT a.author_id, a.full_name, COUNT(ba.book_id) AS books
       FROM Authors a LEFT JOIN Book_Authors ba ON ba.author_id = a.author_id
      GROUP BY a.author_id, a.full_name
      ORDER BY a.full_name'
);

$actions = '<button type="button" class="btn btn-primary" data-dialog-open="authorDialog">' . icon('plus') . '<span>Add author</span></button>';
layout_header('Authors', 'authors.php', '', $actions);
?>
<?php if ($error !== null): ?>
  <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
<?php endif; ?>

<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">All authors</h2>
      <span class="count"><?= count($authors) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search authors" aria-label="Search authors">
      </label>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table" data-table data-page-size="10">
      <thead>
        <tr><th class="num">#</th><th data-sort="text">Name</th><th class="num" data-sort="num">Books</th><th class="num">Actions</th></tr>
      </thead>
      <tbody>
        <?php foreach ($authors as $author): ?>
          <tr>
            <td class="num"><?= (int) $author['author_id'] ?></td>
            <td class="cell-title"><?= escape_html($author['full_name']) ?></td>
            <td class="num"><?= (int) $author['books'] ?></td>
            <td>
              <div class="row-actions">
                <a class="icon-btn" href="authors.php?edit=<?= (int) $author['author_id'] ?>"
                   aria-label="Edit <?= escape_html($author['full_name']) ?>" title="Edit"><?= icon('pen') ?></a>
                <form method="post" data-confirm="Delete this author?">
                  <?= csrf_hidden_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="author_id" value="<?= (int) $author['author_id'] ?>">
                  <button type="submit" class="icon-btn danger" aria-label="Delete <?= escape_html($author['full_name']) ?>" title="Delete">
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

<dialog class="dialog" id="authorDialog" <?= $openDialog ? 'data-auto-open' : '' ?>>
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="<?= $isUpdate ? 'update' : 'create' ?>">
    <?php if ($isUpdate && $authorId > 0): ?>
      <input type="hidden" name="author_id" value="<?= $authorId ?>">
    <?php endif; ?>
    <div class="dialog-header">
      <h2 class="dialog-title"><?= $isUpdate ? 'Edit author' : 'Add author' ?></h2>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <label class="field">
        <span>Full name</span>
        <input name="full_name" value="<?= escape_html($nameValue) ?>" required>
      </label>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary"><?= $isUpdate ? 'Save changes' : 'Add author' ?></button>
    </div>
  </form>
</dialog>
<?php layout_footer(); ?>
