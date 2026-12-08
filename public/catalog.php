<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';
require __DIR__ . '/../app/helpers.php';
require __DIR__ . '/../app/layout.php';

$user = require_authenticated_user();
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && post_value('action') === 'reserve') {
    verify_csrf_token();
    if ($user['role'] !== 'Student') {
        http_response_code(403);
        exit('Only students can reserve books.');
    }
    try {
        db_exec(
            'INSERT INTO Reservations (user_id, book_id, reservation_date, status)
             VALUES (?, ?, CURDATE(), "Pending")',
            [$user['user_id'], (int) post_value('book_id')]
        );
        flash('ok', 'Reservation placed. Pick the book up at the library desk.');
        header('Location: catalog.php');
        exit;
    } catch (mysqli_sql_exception $e) {
        $error = db_error_message($e);
    }
}

$q = get_value('q');
$books = db_all(
    "SELECT b.book_id, b.isbn, b.title, b.published_year, b.total_copies, b.available_copies,
            c.category_name,
            GROUP_CONCAT(CONCAT(a.full_name, ' (', ba.role, ')')
                         ORDER BY ba.author_order SEPARATOR ', ') AS authors
       FROM Books b
       JOIN Categories c   ON c.category_id = b.category_id
       LEFT JOIN Book_Authors ba ON ba.book_id = b.book_id
       LEFT JOIN Authors a       ON a.author_id = ba.author_id
      WHERE ? = ''
         OR b.title LIKE CONCAT('%', ?, '%')
         OR b.isbn  LIKE CONCAT('%', ?, '%')
         OR a.full_name LIKE CONCAT('%', ?, '%')
         OR c.category_name LIKE CONCAT('%', ?, '%')
      GROUP BY b.book_id, b.isbn, b.title, b.published_year, b.total_copies,
               b.available_copies, c.category_name
      ORDER BY b.title",
    [$q, $q, $q, $q, $q]
);
$categories = db_all('SELECT category_id, category_name FROM Categories ORDER BY category_name');

$actions = $user['role'] === 'Librarian'
    ? '<a class="btn" href="books.php">' . icon('book') . '<span>Manage books</span></a>'
    : '<a class="btn" href="my-reservations.php">' . icon('bookmark') . '<span>My reservations</span></a>';

layout_header('Catalog', 'catalog.php', '', $actions);
?>
<?php if ($error !== null): ?>
  <div class="alert error" role="alert"><?= icon('alert') ?><span><?= escape_html($error) ?></span></div>
<?php endif; ?>

<section class="card table-card" data-catalog-card>
  <div class="table-toolbar">
    <form method="get" role="search" class="search-box">
      <?= icon('search') ?>
      <input type="search" id="catalogSearch" name="q" value="<?= escape_html($q) ?>"
             placeholder="Search title, author or ISBN" aria-label="Search the catalog"
             data-card-search>
    </form>
    <div class="chips" role="group" aria-label="Filter by category" data-chips>
      <button type="button" class="chip" data-card-filter="" aria-pressed="true">All</button>
      <?php foreach ($categories as $i => $category): ?>
        <button type="button" class="chip" data-card-filter="<?= escape_html($category['category_name']) ?>"
                <?= $i >= 5 ? 'hidden data-chip-extra' : '' ?> aria-pressed="false">
          <?= escape_html($category['category_name']) ?>
        </button>
      <?php endforeach; ?>
      <button type="button" class="chip chip-more" data-chips-toggle hidden
              aria-expanded="false">+<?= max(0, count($categories) - 5) ?> more</button>
    </div>
  </div>

  <?php if ($books === []): ?>
    <div class="empty">
      <?= icon('empty') ?>
      <p>No books match your search.</p>
      <a class="btn btn-sm" href="catalog.php">Clear search</a>
    </div>
  <?php else: ?>
    <div class="book-grid" data-card-list data-page-size="12">
      <?php foreach ($books as $book): ?>
        <?php
        $available = (int) $book['available_copies'];
        $total = (int) $book['total_copies'];
        $authors = $book['authors'] ?? 'No author linked';
        $availability = $available . ' of ' . $total . ' available';
        ?>
        <article class="book-card" data-card-item data-category="<?= escape_html($book['category_name']) ?>">
          <div class="book-cover"><?= icon('book-open') ?></div>
          <div>
            <h3 class="book-title"><?= escape_html($book['title']) ?></h3>
            <p class="book-meta"><?= escape_html($authors) ?></p>
          </div>
          <div class="book-tags">
            <span class="badge"><?= escape_html($book['category_name']) ?></span>
            <?php if ($book['published_year'] !== null): ?>
              <span class="badge neutral"><?= (int) $book['published_year'] ?></span>
            <?php endif; ?>
          </div>
          <div class="book-foot">
            <span class="badge <?= $available > 0 ? 'ok' : 'bad' ?> badge-dot"><?= $available ?> / <?= $total ?></span>
            <div class="row-actions">
              <button type="button" class="icon-btn"
                      data-dialog-open="bookDetailDialog"
                      data-title="<?= escape_html($book['title']) ?>"
                      data-authors="<?= escape_html($authors) ?>"
                      data-isbn="<?= escape_html($book['isbn']) ?>"
                      data-category="<?= escape_html($book['category_name']) ?>"
                      data-year="<?= escape_html($book['published_year'] ?? '—') ?>"
                      data-availability="<?= escape_html($availability) ?>"
                      aria-label="Details for <?= escape_html($book['title']) ?>" title="Details">
                <?= icon('eye') ?>
              </button>
              <?php if ($user['role'] === 'Librarian'): ?>
                <a class="icon-btn" href="books.php?edit=<?= (int) $book['book_id'] ?>" aria-label="Edit <?= escape_html($book['title']) ?>" title="Edit">
                  <?= icon('pen') ?>
                </a>
              <?php elseif ($available > 0): ?>
                <button type="button" class="btn btn-primary btn-sm"
                        data-dialog-open="reserveDialog"
                        data-book-id="<?= (int) $book['book_id'] ?>"
                        data-title="<?= escape_html($book['title']) ?>"
                        data-authors="<?= escape_html($authors) ?>"
                        data-isbn="<?= escape_html($book['isbn']) ?>"
                        data-category="<?= escape_html($book['category_name']) ?>"
                        data-year="<?= escape_html($book['published_year'] ?? '—') ?>"
                        data-availability="<?= escape_html($availability) ?>">
                  <?= icon('bookmark') ?><span>Reserve</span>
                </button>
              <?php else: ?>
                <span class="badge warn">All copies out</span>
              <?php endif; ?>
            </div>
          </div>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div class="table-footer" data-card-footer></div>
</section>

<dialog class="dialog" id="bookDetailDialog">
  <div class="dialog-header">
    <div>
      <h2 class="dialog-title" data-fill="title"></h2>
      <p class="dialog-subtitle" data-fill="authors"></p>
    </div>
    <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
  </div>
  <div class="dialog-body">
    <dl class="detail-list">
      <div><dt>ISBN</dt><dd data-fill="isbn"></dd></div>
      <div><dt>Category</dt><dd data-fill="category"></dd></div>
      <div><dt>Year</dt><dd data-fill="year"></dd></div>
      <div><dt>Availability</dt><dd data-fill="availability"></dd></div>
    </dl>
  </div>
  <div class="dialog-footer">
    <button type="button" class="btn" data-dialog-close>Close</button>
  </div>
</dialog>

<dialog class="dialog" id="reserveDialog">
  <form method="post">
    <?= csrf_hidden_field() ?>
    <input type="hidden" name="action" value="reserve">
    <input type="hidden" name="book_id" data-fill="bookId">
    <div class="dialog-header">
      <div>
        <h2 class="dialog-title">Reserve book</h2>
      </div>
      <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
    </div>
    <div class="dialog-body">
      <dl class="detail-list">
        <div><dt>Name</dt><dd class="dd-strong" data-fill="title"></dd></div>
        <div><dt>Authors</dt><dd data-fill="authors"></dd></div>
        <div><dt>ISBN</dt><dd data-fill="isbn"></dd></div>
        <div><dt>Category</dt><dd data-fill="category"></dd></div>
        <div><dt>Year</dt><dd data-fill="year"></dd></div>
        <div><dt>Availability</dt><dd data-fill="availability"></dd></div>
      </dl>
      <p class="dialog-text">Pick this up at the library desk after approval.</p>
    </div>
    <div class="dialog-footer">
      <button type="button" class="btn" data-dialog-close>Cancel</button>
      <button type="submit" class="btn btn-primary">Reserve</button>
    </div>
  </form>
</dialog>
<?php layout_footer(); ?>
