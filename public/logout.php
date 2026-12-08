<?php
declare(strict_types=1);

require __DIR__ . '/../app/auth.php';

log_out();
header('Location: index.php');
exit;
