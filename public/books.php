<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

require_role('Librarian');
$error = null;
$openDialog = false;

function valid_book_input(): array
{
    $isbn = post_value('isbn');
    $title = post_value('title');
    $category = (int) post_value('category_id');
    $total = (int) post_value('total_copies');
    $year = post_value('published_year');

    if (preg_match('/^[0-9-]{10,20}$/', $isbn) !== 1) {
        throw new InvalidArgumentException('ISBN must be 10-20 digits or dashes.');
    }
    if ($title === '' || mb_strlen($title) > 200) {
        throw new InvalidArgumentException('Title is required (max 200 characters).');
    }
    if ($category <= 0) {
        throw new InvalidArgumentException('Choose a category.');
    }
    if ($total < 0 || $total > 999) {
        throw new InvalidArgumentException('Total copies must be between 0 and 999.');
    }
    if ($year !== '' && (!ctype_digit($year) || (int) $year < 1900 || (int) $year > 2100)) {
        throw new InvalidArgumentException('Published year must be 1900-2100.');
    }
    return [$isbn, $title, $category, $total, $year === '' ? null : (int) $year];
}

function selected_author_ids(): array
{
    return post_int_array('author_ids');
}

// keeps the order and role of authors already linked; new ones go to the end
function sync_book_authors(int $bookId, array $authorIds): void
{
    $roles = [];
    foreach (db_all('SELECT author_id, role FROM Book_Authors WHERE book_id = ? ORDER BY author_order', [$bookId]) as $row) {
        $roles[(int) $row['author_id']] = $row['role'];
    }
    $kept = array_values(array_intersect(array_keys($roles), $authorIds));
    $ordered = array_merge($kept, array_values(array_diff($authorIds, $kept)));

    db_exec('DELETE FROM Book_Authors WHERE book_id = ?', [$bookId]);
    foreach ($ordered as $index => $authorId) {
        db_exec(
            'INSERT INTO Book_Authors (book_id, author_id, author_order, role)
             VALUES (?, ?, ?, ?)',
            [$bookId, $authorId, $index + 1, $roles[$authorId] ?? ($index === 0 ? 'Author' : 'Co-author')]
        );
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf_token();
    $postedAction = post_value('action');
    try {
        switch ($postedAction) {
            case 'create':
                [$isbn, $title, $category, $total, $year] = valid_book_input();
                $authorIds = selected_author_ids();
                db_transaction(function () use ($isbn, $title, $category, $year, $total, $authorIds): void {
                    db_exec(
                        'INSERT INTO Books (isbn, title, category_id, published_year, total_copies, available_copies)
                         VALUES (?, ?, ?, ?, ?, ?)',
                        [$isbn, $title, $category, $year, $total, $total]
                    );
                    sync_book_authors((int) db()->insert_id, $authorIds);
                });
                flash('ok', 'Book added.');
                break;

            case 'update':
                [$isbn, $title, $category, $total, $year] = valid_book_input();
                $bookId = (int) post_value('book_id');
                $current = db_one('SELECT total_copies, available_copies FROM Books WHERE book_id = ?', [$bookId]);
                if ($current === null) {
                    throw new InvalidArgumentException('Book not found.');
                }
                $onLoan = (int) $current['total_copies'] - (int) $current['available_copies'];
                if ($total < $onLoan) {
                    throw new InvalidArgumentException("$onLoan copies are on loan; total cannot be lower.");
                }
                $authorIds = selected_author_ids();
                db_transaction(function () use ($isbn, $title, $category, $year, $total, $onLoan, $bookId, $authorIds): void {
                    db_exec(
                        'UPDATE Books SET isbn = ?, title = ?, category_id = ?, published_year = ?,
                                total_copies = ?, available_copies = ?
                          WHERE book_id = ?',
                        [$isbn, $title, $category, $year, $total, $total - $onLoan, $bookId]
                    );
                    sync_book_authors($bookId, $authorIds);
                });
                flash('ok', 'Book updated.');
                break;

            case 'delete':
                db_exec('DELETE FROM Books WHERE book_id = ?', [(int) post_value('book_id')]);
                flash('ok', 'Book deleted (audit log updated).');
                break;
        }
        header('Location: books.php');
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
    $editing = db_one('SELECT * FROM Books WHERE book_id = ?', [$editId]);
}
$openDialog = $openDialog || $editing !== null;

$linkedAuthorIds = [];
if ($editing !== null) {
    $linkedAuthorIds = array_map(
        'intval',
        array_column(
            db_all('SELECT author_id FROM Book_Authors WHERE book_id = ? ORDER BY author_order', [$editing['book_id']]),
            'author_id'
        )
    );
}

$isUpdate = $editing !== null || ($_SERVER['REQUEST_METHOD'] === 'POST' && post_value('action') === 'update');
$bookId = (int) ($editing['book_id'] ?? post_value('book_id'));
$selectedAuthorIds = $_SERVER['REQUEST_METHOD'] === 'POST' ? selected_author_ids() : $linkedAuthorIds;

$form = [
    'isbn' => $editing['isbn'] ?? post_value('isbn'),
    'title' => $editing['title'] ?? post_value('title'),
    'category_id' => (int) ($editing['category_id'] ?? post_value('category_id')),
    'published_year' => $editing['published_year'] ?? post_value('published_year'),
    'total_copies' => $editing['total_copies'] ?? post_value('total_copies', '1'),
];

$allAuthors = db_all('SELECT author_id, full_name FROM Authors ORDER BY full_name');
$categories = db_all('SELECT category_id, category_name FROM Categories ORDER BY department_code, category_name');
$books = db_all(
    'SELECT b.*, c.category_name,
            (SELECT GROUP_CONCAT(a.full_name ORDER BY ba.author_order SEPARATOR ", ")
               FROM Book_Authors ba JOIN Authors a ON a.author_id = ba.author_id
              WHERE ba.book_id = b.book_id) AS authors,
            (SELECT COUNT(*) FROM Reservations r WHERE r.book_id = b.book_id) AS reservations
       FROM Books b JOIN Categories c ON c.category_id = b.category_id
      ORDER BY b.book_id'
);

$actions = '<button type="button" class="btn btn-primary" data-dialog-open="bookDialog">' . icon('plus') . '<span>Add book</span></button>';
layout_header('Books', 'books.php', '', $actions);
?>
<?php if ($error !== null): ?>
  <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
<?php endif; ?>

<section class="card table-card" data-table-card>
  <div class="table-toolbar">
    <div class="table-toolbar-info">
      <h2 class="table-title">All books</h2>
      <span class="count"><?= count($books) ?></span>
    </div>
    <div class="table-toolbar-actions">
      <label class="search-box">
        <?= icon('search') ?>
        <input type="search" data-table-search placeholder="Search books" aria-label="Search books">
      </label>
      <select class="select" data-table-filter="category" aria-label="Filter by category">
        <option value="">All categories</option>
        <?php foreach ($categories as $category): ?>
          <option value="<?= escape_html($category['category_name']) ?>"><?= escape_html($category['category_name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
  </div>
  <div class="table-wrap">
    <table class="data-table" data-table data-page-size="10">
      <thead>
        <tr>
          <th class="num">#</th>
          <th data-sort="text">Title</th>
          <th data-sort="text">ISBN</th>
          <th data-sort="text">Category</th>
          <th class="num" data-sort="num">Copies</th>
          <th class="num" data-sort="num">Reservations</th>
          <th class="num">Actions</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($books as $book): ?>
          <tr data-category="<?= escape_html($book['category_name']) ?>">
            <td class="num"><?= (int) $book['book_id'] ?></td>
            <td>
              <span class="cell-title"><?= escape_html($book['title']) ?></span>
              <span class="cell-sub"><?= escape_html($book['authors'] ?? 'No author linked') ?></span>
            </td>
            <td><?= escape_html($book['isbn']) ?></td>
            <td><span class="badge neutral"><?= escape_html($book['category_name']) ?></span></td>
            <td class="num">
              <span class="badge <?= (int) $book['available_copies'] > 0 ? 'ok' : 'bad' ?> badge-dot">
                <?= (int) $book['available_copies'] ?> / <?= (int) $book['total_copies'] ?>
              </span>
            </td>
            <td class="num"><?= (int) $book['reservations'] ?></td>
            <td>
              <div class="row-actions">
                <a class="icon-btn" href="books.php?edit=<?= (int) $book['book_id'] ?>"
                   aria-label="Edit <?= escape_html($book['title']) ?>" title="Edit"><?= icon('pen') ?></a>
                <form method="post" class="inline" data-confirm="Delete this book? This also removes its author links.">
                  <?= csrf_hidden_field() ?>
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="book_id" value="<?= (int) $book['book_id'] ?>">
                  <button type="submit" class="icon-btn danger" aria-label="Delete <?= escape_html($book['title']) ?>" title="Delete">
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

<dialog class="dialog dialog-lg" id="bookDialog" <?= $openDialog ? 'data-auto-open' : '' ?>>
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="<?= $isUpdate ? 'update' : 'create' ?>">
    <?php if ($isUpdate && $bookId > 0): ?>
      <input type="hidden" name="book_id" value="<?= $bookId ?>">
    <?php endif; ?>
    <div class="dialog-header">
      <h2 class="dialog-title"><?= $isUpdate ? 'Edit book' : 'Add book' ?></h2>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <div class="form-grid">
        <label class="field">
          <span>ISBN</span>
          <input name="isbn" value="<?= escape_html($form['isbn']) ?>" required>
        </label>
        <label class="field">
          <span>Published year</span>
          <input name="published_year" value="<?= escape_html($form['published_year']) ?>">
        </label>
        <label class="field full">
          <span>Title</span>
          <input name="title" value="<?= escape_html($form['title']) ?>" required>
        </label>
        <label class="field">
          <span>Category</span>
          <select name="category_id" required>
            <option value="">Select category</option>
            <?php foreach ($categories as $category): ?>
              <option value="<?= (int) $category['category_id'] ?>"
                <?= $form['category_id'] === (int) $category['category_id'] ? 'selected' : '' ?>>
                <?= escape_html($category['category_name']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </label>
        <label class="field">
          <span>Total copies</span>
          <input type="number" name="total_copies" min="0" value="<?= escape_html($form['total_copies']) ?>" required>
        </label>
        <fieldset class="field full">
          <legend>Authors</legend>
          <?php if ($allAuthors === []): ?>
            <p class="hint">No authors yet. Add them on the <a href="authors.php">Authors</a> page.</p>
          <?php else: ?>
            <div class="check-list">
              <?php foreach ($allAuthors as $author): ?>
                <label class="check-item">
                  <input type="checkbox" name="author_ids[]" value="<?= (int) $author['author_id'] ?>"
                    <?= in_array((int) $author['author_id'], $selectedAuthorIds, true) ? 'checked' : '' ?>>
                  <span><?= escape_html($author['full_name']) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </fieldset>
      </div>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary"><?= $isUpdate ? 'Save changes' : 'Add book' ?></button>
    </div>
  </form>
</dialog>
<?php layout_footer(); ?>
