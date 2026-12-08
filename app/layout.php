<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';

function icon(string $name): string
{
    return '<svg class="icon" aria-hidden="true"><use href="assets/icons.svg#i-' . $name . '"></use></svg>';
}

function layout_header(string $title, string $active = '', string $subtitle = '', string $actions = ''): void
{
    $user = authenticated_user();
    if ($active === '') {
        $active = basename((string) ($_SERVER['PHP_SELF'] ?? ''));
    }

    $groups = [];
    $add = static function (string $group, string $file, string $label, string $iconName) use (&$groups, $active): void {
        $groups[$group][] = [
            'href' => $file,
            'label' => $label,
            'icon' => $iconName,
            'active' => $active === $file,
        ];
    };

    $add('Overview', 'dashboard.php', 'Dashboard', 'grid');
    if ($user !== null && $user['role'] === 'Student') {
        $add('Library', 'catalog.php', 'Catalog', 'book-open');
        $add('Library', 'my-reservations.php', 'My reservations', 'bookmark');
        $add('Library', 'my-loans.php', 'My loans', 'clock');
    } else {
        $add('Circulation', 'reservations.php', 'Issue books', 'bookmark-check');
        $add('Circulation', 'loans.php', 'Returns & fines', 'arrow-return');
        $add('Catalog', 'catalog.php', 'Catalog', 'book-open');
        $add('Catalog', 'books.php', 'Books', 'book');
        $add('Catalog', 'authors.php', 'Authors', 'pen');
        $add('Catalog', 'categories.php', 'Categories', 'tag');
        $add('Administration', 'users.php', 'Users', 'users');
        $add('Administration', 'reports.php', 'Reports', 'chart');
        $add('Administration', 'audit.php', 'Audit log', 'scroll');
    }
    $add('Account', 'change-password.php', 'Change password', 'key');

    $userInitials = $user !== null ? initials($user['full_name']) : '';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#33241a">
<title><?= escape_html($title) ?> - EWU Library</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:opsz,wght@9..40,400;9..40,500;9..40,600;9..40,700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css">
<script src="assets/js/app.js" defer></script>
<noscript><style>
  dialog.dialog { display: block; position: static; width: auto; max-width: none; margin: 1rem 0; }
  [data-dialog-open], [data-menu-toggle], .toast-close { display: none !important; }
  .menu-panel[hidden] { display: block !important; }
  .sidebar-close { display: none !important; }
  #confirmDialog { display: none !important; }
</style></noscript>
</head>
<body>
<a class="skip" href="#main">Skip to content</a>
<div class="app-shell">
  <div class="sidebar-overlay" id="sidebarOverlay" aria-hidden="true"></div>
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-head">
      <a class="brand" href="dashboard.php">
        <span class="brand-mark"><?= icon('book') ?></span>
        <span class="brand-text">EWU Library<span class="brand-sub">Management System</span></span>
      </a>
      <button type="button" class="icon-btn sidebar-close" id="navClose" aria-label="Close navigation">
        <?= icon('x') ?>
      </button>
    </div>
    <nav class="nav" aria-label="Main">
      <?php foreach ($groups as $group => $items): ?>
        <div class="nav-group">
          <p class="nav-label"><?= escape_html($group) ?></p>
          <?php foreach ($items as $item): ?>
            <a class="nav-link" href="<?= escape_html($item['href']) ?>"
               <?= $item['active'] ? 'aria-current="page"' : '' ?>>
              <?= icon($item['icon']) ?><span><?= escape_html($item['label']) ?></span>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endforeach; ?>
    </nav>
    <?php if ($user !== null): ?>
      <div class="sidebar-foot">
        <div class="user-card">
          <span class="avatar" aria-hidden="true"><?= escape_html($userInitials) ?></span>
          <span class="user-meta">
            <span class="user-name"><?= escape_html($user['full_name']) ?></span>
            <span class="user-role"><?= escape_html($user['role']) ?></span>
          </span>
          <a class="icon-btn" href="logout.php" aria-label="Logout" title="Logout"><?= icon('logout') ?></a>
        </div>
      </div>
    <?php endif; ?>
  </aside>
  <div class="content">
    <header class="topbar">
      <button type="button" class="icon-btn" id="navToggle" aria-label="Open navigation" aria-expanded="false" aria-controls="sidebar">
        <?= icon('menu') ?>
      </button>
      <span class="topbar-title"><?= escape_html($title) ?></span>
      <span class="topbar-spacer"></span>
      <?php if ($user !== null): ?>
        <span class="avatar avatar-sm" aria-hidden="true"><?= escape_html($userInitials) ?></span>
      <?php endif; ?>
    </header>
    <main class="main" id="main">
      <div class="page-header">
        <div class="page-heading">
          <h1><?= escape_html($title) ?></h1>
          <?php if ($subtitle !== ''): ?><p class="page-subtitle"><?= escape_html($subtitle) ?></p><?php endif; ?>
        </div>
        <?php if ($actions !== ''): ?><div class="page-actions"><?= $actions ?></div><?php endif; ?>
      </div>
      <?php $flashes = take_flashes(); ?>
      <?php if ($flashes !== []): ?>
        <div class="toast-stack" aria-live="polite">
          <?php foreach ($flashes as $flash): ?>
            <div class="toast <?= escape_html($flash['type']) ?>" role="status">
              <?= icon($flash['type'] === 'ok' ? 'check-circle' : 'alert') ?>
              <span><?= escape_html($flash['message']) ?></span>
              <button type="button" class="toast-close" data-toast-close aria-label="Dismiss"><?= icon('x') ?></button>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
<?php
}

function layout_footer(): void
{
    ?>
    </main>
  </div>
</div>

<dialog class="dialog" id="confirmDialog">
  <div class="dialog-header">
    <h2 class="dialog-title">Please confirm</h2>
    <button type="button" class="icon-btn dialog-close" data-dialog-close aria-label="Close"><?= icon('x') ?></button>
  </div>
  <div class="dialog-body"><p class="dialog-text" data-confirm-message></p></div>
  <div class="dialog-footer">
    <button type="button" class="btn" data-dialog-close>Cancel</button>
    <button type="button" class="btn btn-danger" data-confirm-accept>Confirm</button>
  </div>
</dialog>
</body>
</html>
<?php
}
