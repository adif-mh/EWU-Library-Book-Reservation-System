<?php
declare(strict_types=1);

/**
 * Rule tests. Every case runs inside a transaction and is rolled back, so the
 * demo database is left untouched.
 *
 * Tests create their own users/reservations/loans instead of hard-coding seed
 * ids, so the suite keeps passing as the demo data changes.
 *
 * Usage: php tests/run.php
 */

require __DIR__ . '/../app/database.php';

$passed = 0;
$failed = 0;
$seq = 0;

function check(string $label, bool $ok, string $detail = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "PASS  $label\n";
    } else {
        $failed++;
        echo "FAIL  $label" . ($detail !== '' ? "  [$detail]" : '') . "\n";
    }
}

function expect_error(string $label, callable $action, string $needle = ''): void
{
    try {
        $action();
        check($label, false, 'no error was raised');
    } catch (mysqli_sql_exception $e) {
        $message = $e->getMessage();
        check($label, $needle === '' || stripos($message, $needle) !== false,
              "unexpected message: $message");
    } catch (Throwable $e) {
        check($label, false, get_class($e) . ': ' . $e->getMessage());
    }
}

function in_transaction(callable $test): void
{
    db()->begin_transaction();
    try {
        $test();
    } finally {
        db()->rollback();
    }
}

/** Fresh student with an automatic Unpaid registration row. */
function new_student(): int
{
    global $seq;
    $seq++;
    db_exec(
        'INSERT INTO Users (username, ewu_id, full_name, email, password_hash, role)
         VALUES (?, ?, ?, ?, ?, "Student")',
        ['testcase' . $seq, sprintf('2099-9-60-%03d', $seq), "Test Case $seq",
         "testcase$seq@std.ewubd.edu", password_hash('student123', PASSWORD_DEFAULT)]
    );
    return (int) db()->insert_id;
}

function paid_student(): int
{
    static $n = 0;
    $n++;
    $id = new_student();
    db_call('CALL sp_pay_membership(?, ?, ?)', [$id, 'Cash', 'TXN-TEST-' . $id . '-' . $n]);
    return $id;
}

function librarian_id(): int
{
    return (int) db_one('SELECT user_id FROM Users WHERE role = "Librarian" LIMIT 1')['user_id'];
}

function book_with_stock(int $skip = 0): int
{
    $rows = db_all('SELECT book_id FROM Books WHERE available_copies > 0 ORDER BY book_id');
    return (int) $rows[$skip % count($rows)]['book_id'];
}

function reserve(int $userId, int $bookId): int
{
    db_exec(
        'INSERT INTO Reservations (user_id, book_id, reservation_date) VALUES (?, ?, CURDATE())',
        [$userId, $bookId]
    );
    return (int) db()->insert_id;
}

function issue(int $reservationId): int
{
    db_call('CALL sp_issue_book(?, @bid)', [$reservationId]);
    return (int) db_one('SELECT @bid AS bid')['bid'];
}

/** Issue a loan 10 days ago and return it today: 3 days late = 75 BDT. */
function late_loan(): array
{
    $userId = paid_student();
    $bookId = book_with_stock(2);
    $reservationId = reserve($userId, $bookId);
    db_exec(
        'INSERT INTO Borrow_Records (reservation_id, issue_date)
         VALUES (?, CURDATE() - INTERVAL 10 DAY)',
        [$reservationId]
    );
    $borrowId = (int) db()->insert_id;
    db_call('CALL sp_return_book(?, CURDATE(), @fine)', [$borrowId]);
    return ['user' => $userId, 'book' => $bookId, 'reservation' => $reservationId, 'borrow' => $borrowId];
}

echo "EWU Library - rule tests\n\n";

// T1 unique ISBN
in_transaction(function (): void {
    $isbn = db_one('SELECT isbn FROM Books LIMIT 1')['isbn'];
    expect_error('T1  duplicate ISBN rejected', function () use ($isbn): void {
        db_exec('INSERT INTO Books (isbn, title, category_id, total_copies, available_copies)
                 VALUES (?, "Copy of an existing title", 1, 1, 1)', [$isbn]);
    }, 'Duplicate');
});

// T2 stock CHECK
in_transaction(function (): void {
    expect_error('T2  available > total rejected', function (): void {
        db_exec('UPDATE Books SET available_copies = total_copies + 1 WHERE book_id = ?',
                [book_with_stock()]);
    }, 'CONSTRAINT');
});

// T3 negative fee CHECK
in_transaction(function (): void {
    $user = new_student();
    expect_error('T3  negative membership fee rejected', function () use ($user): void {
        db_exec('UPDATE Registrations SET fee_amount = -1 WHERE user_id = ?', [$user]);
    }, 'CONSTRAINT');
});

// T4 paid without payment details
in_transaction(function (): void {
    $user = new_student();
    expect_error('T4  Paid registration without method/date rejected', function () use ($user): void {
        db_exec('UPDATE Registrations SET status = "Paid" WHERE user_id = ?', [$user]);
    }, 'CONSTRAINT');
});

// T5 max 2 active reservations
in_transaction(function (): void {
    $user = paid_student();
    reserve($user, book_with_stock(0));
    reserve($user, book_with_stock(1));
    expect_error('T5  third active reservation rejected', function () use ($user): void {
        reserve($user, book_with_stock(2));
    }, 'at most 2 active reservations');
});

// T6 unpaid membership blocks reservation
in_transaction(function (): void {
    $user = new_student();
    expect_error('T6  unpaid membership blocks reservation', function () use ($user): void {
        reserve($user, book_with_stock());
    }, 'membership fee is unpaid');
});

// T7 librarian cannot reserve
in_transaction(function (): void {
    expect_error('T7  librarian cannot reserve', function (): void {
        reserve(librarian_id(), book_with_stock());
    }, 'active student account');
});

// T8 unpaid fine blocks reservation
in_transaction(function (): void {
    $loan = late_loan();
    expect_error('T8  unpaid fine blocks reservation', function () use ($loan): void {
        reserve($loan['user'], book_with_stock(1));
    }, 'Settle unpaid fines');
});

// T9 no copies on shelf
in_transaction(function (): void {
    $user = paid_student();
    $book = book_with_stock();
    db_exec('UPDATE Books SET available_copies = 0 WHERE book_id = ?', [$book]);
    expect_error('T9  reservation with zero copies rejected', function () use ($user, $book): void {
        reserve($user, $book);
    }, 'No copies available');
});

// T10 double issue of one reservation
in_transaction(function (): void {
    $user = paid_student();
    $res = reserve($user, book_with_stock());
    issue($res);
    expect_error('T10 second issue of the same reservation rejected', function () use ($res): void {
        issue($res);
    }, 'pending reservation');
});

// T11-T14 fine math, double return, illegal transition, immutable returned loan
in_transaction(function (): void {
    $loan = late_loan();
    $row = db_one('SELECT due_date, fine_amount, fine_status FROM Borrow_Records WHERE borrow_id = ?',
                  [$loan['borrow']]);
    check('T11 fine is 25 BDT per late day (3 days = 75.00)',
          (float) $row['fine_amount'] === 75.0 && $row['fine_status'] === 'Unpaid',
          'got ' . $row['fine_amount'] . ' / ' . $row['fine_status']);

    expect_error('T12 returning the same loan twice rejected', function () use ($loan): void {
        db_call('CALL sp_return_book(?, CURDATE(), @fine)', [$loan['borrow']]);
    }, 'Active loan not found');

    expect_error('T13 illegal reservation transition rejected', function () use ($loan): void {
        db_exec('UPDATE Reservations SET status = "Pending" WHERE reservation_id = ?',
                [$loan['reservation']]);
    }, 'Illegal reservation status transition');

    expect_error('T14 editing a returned loan rejected', function () use ($loan): void {
        db_exec('UPDATE Borrow_Records SET due_date = due_date + INTERVAL 1 DAY WHERE borrow_id = ?',
                [$loan['borrow']]);
    }, 'immutable');
});

// T15 SQL injection cannot authenticate
in_transaction(function (): void {
    $attack = "' OR 1=1-- ";
    $row = db_one('SELECT user_id FROM Users WHERE username = ? AND password_hash = ?',
                  [$attack, $attack]);
    check('T15 injection payload "' . $attack . '" matches no user', $row === null);
});

// T16 stored passwords are hashed
in_transaction(function (): void {
    $user = db_one('SELECT password_hash FROM Users WHERE username = ?', ['meheno.adif']);
    check('T16 passwords are hashed, not plaintext',
          $user !== null && $user['password_hash'] !== 'student123'
          && password_verify('student123', $user['password_hash']) === true);
});

// T17-T18 fine settlement is one-way
in_transaction(function (): void {
    $loan = late_loan();
    db_call('CALL sp_settle_fine(?)', [$loan['borrow']]);
    $state = db_one('SELECT fine_status FROM Borrow_Records WHERE borrow_id = ?', [$loan['borrow']]);
    check('T17 unpaid -> Paid works', $state['fine_status'] === 'Paid');
    expect_error('T18 settling an already paid fine rejected', function () use ($loan): void {
        db_call('CALL sp_settle_fine(?)', [$loan['borrow']]);
    }, 'No unpaid fine');
});

// T19 stock restored on return
in_transaction(function (): void {
    $book = book_with_stock(1);
    $before = (int) db_one('SELECT available_copies FROM Books WHERE book_id = ?', [$book])['available_copies'];
    $user = paid_student();
    $res = reserve($user, $book);
    $borrow = issue($res);
    $during = (int) db_one('SELECT available_copies FROM Books WHERE book_id = ?', [$book])['available_copies'];
    db_call('CALL sp_return_book(?, CURDATE(), @fine)', [$borrow]);
    $after = (int) db_one('SELECT available_copies FROM Books WHERE book_id = ?', [$book])['available_copies'];
    check('T19 stock decrements on issue and restored on return',
          $during === $before - 1 && $after === $before,
          "$before -> $during -> $after");
});

// T20 deleting a book with history is rejected
in_transaction(function (): void {
    $book = (int) db_one('SELECT book_id FROM Reservations LIMIT 1')['book_id'];
    expect_error('T20 deleting a book with loan history rejected', function () use ($book): void {
        db_exec('DELETE FROM Books WHERE book_id = ?', [$book]);
    }, 'reservation history');
});

// T21 reservation identity is immutable
in_transaction(function (): void {
    $user = paid_student();
    $res = reserve($user, book_with_stock());
    $other = book_with_stock(1);
    expect_error('T21 changing a reservation book rejected', function () use ($res, $other): void {
        db_exec('UPDATE Reservations SET book_id = ? WHERE reservation_id = ?', [$other, $res]);
    }, 'cannot be changed');
});

// T22 active loan cannot be reassigned
in_transaction(function (): void {
    $user = paid_student();
    $res = reserve($user, book_with_stock());
    $borrow = issue($res);
    $otherRes = reserve($user, book_with_stock(1));
    expect_error('T22 reassigning an active loan rejected', function () use ($borrow, $otherRes): void {
        db_exec('UPDATE Borrow_Records SET reservation_id = ? WHERE borrow_id = ?', [$otherRes, $borrow]);
    }, 'active loan cannot be edited');
});

// T23 a return date in the future is rejected
in_transaction(function (): void {
    $borrow = issue(reserve(paid_student(), book_with_stock()));
    expect_error('T23 future return date rejected', function () use ($borrow): void {
        db_call('CALL sp_return_book(?, CURDATE() + INTERVAL 1 DAY, @fine)', [$borrow]);
    }, 'cannot be in the future');
});

echo "\n$passed passed, $failed failed\n";
exit($failed === 0 ? 0 : 1);
