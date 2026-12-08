<?php
declare(strict_types=1);

// Nine validation queries
function report_queries(): array
{
    return [
        [
            'title' => 'Q1 Overdue loans',
            'question' => 'Which books are overdue right now, by how many days, and what fine has accrued?',
            'sql' => 'SELECT u.ewu_id, u.full_name, b.title, br.issue_date, br.due_date,
                             DATEDIFF(CURDATE(), br.due_date) AS days_overdue,
                             DATEDIFF(CURDATE(), br.due_date) * 25 AS accrued_fine
                        FROM Borrow_Records br
                        JOIN Reservations r ON r.reservation_id = br.reservation_id
                        JOIN Users u        ON u.user_id = r.user_id
                        JOIN Books b        ON b.book_id = r.book_id
                       WHERE br.return_date IS NULL AND br.due_date < CURDATE()
                       ORDER BY days_overdue DESC',
        ],
        [
            'title' => 'Q2 Most borrowed books',
            'question' => 'Which titles are borrowed the most, and how many copies are on the shelf?',
            'sql' => 'SELECT b.book_id, b.title, c.category_name,
                             COUNT(br.borrow_id) AS times_borrowed,
                             CONCAT(b.available_copies, "/", b.total_copies) AS copies_available
                        FROM Books b
                        JOIN Categories c           ON c.category_id = b.category_id
                        LEFT JOIN Reservations r    ON r.book_id = b.book_id
                        LEFT JOIN Borrow_Records br ON br.reservation_id = r.reservation_id
                       GROUP BY b.book_id, b.title, c.category_name, b.available_copies, b.total_copies
                       ORDER BY times_borrowed DESC, b.title',
        ],
        [
            'title' => 'Q3 Above-average categories',
            'question' => 'Which categories are borrowed more than the average category?',
            'sql' => 'SELECT c.category_name, COUNT(br.borrow_id) AS loans
                        FROM Categories c
                        JOIN Books b           ON b.category_id = c.category_id
                        JOIN Reservations r    ON r.book_id = b.book_id
                        JOIN Borrow_Records br ON br.reservation_id = r.reservation_id
                       GROUP BY c.category_id, c.category_name
                      HAVING COUNT(br.borrow_id) > (
                          SELECT AVG(t.cnt) FROM (
                              SELECT COUNT(br2.borrow_id) AS cnt
                                FROM Categories c2
                                JOIN Books b2           ON b2.category_id = c2.category_id
                                JOIN Reservations r2    ON r2.book_id = b2.book_id
                                JOIN Borrow_Records br2 ON br2.reservation_id = r2.reservation_id
                               GROUP BY c2.category_id
                          ) t
                      )
                       ORDER BY loans DESC',
        ],
        [
            'title' => 'Q4 Students who never borrowed',
            'question' => 'Which registered students have never borrowed a book?',
            'sql' => 'SELECT u.ewu_id, u.full_name, u.email
                        FROM Users u
                       WHERE u.role = "Student"
                         AND NOT EXISTS (
                             SELECT 1 FROM Reservations r
                               JOIN Borrow_Records br ON br.reservation_id = r.reservation_id
                              WHERE r.user_id = u.user_id
                         )
                       ORDER BY u.full_name',
        ],
        [
            'title' => 'Q5 Category tree',
            'question' => 'What does the category hierarchy look like, with depth and path?',
            'sql' => 'WITH RECURSIVE category_tree AS (
                          SELECT category_id, category_name, department_code, parent_category_id,
                                 1 AS depth, CAST(category_name AS CHAR(200)) AS path
                            FROM Categories WHERE parent_category_id IS NULL
                          UNION ALL
                          SELECT c.category_id, c.category_name, c.department_code, c.parent_category_id,
                                 ct.depth + 1, CONCAT(ct.path, " > ", c.category_name)
                            FROM Categories c
                            JOIN category_tree ct ON ct.category_id = c.parent_category_id
                      )
                      SELECT depth, path, department_code FROM category_tree ORDER BY path',
        ],
        [
            'title' => 'Q6 Ranking inside category',
            'question' => 'Which book is the most borrowed inside each category?',
            'sql' => 'SELECT c.category_name, b.title, COUNT(br.borrow_id) AS loans,
                             RANK() OVER (PARTITION BY c.category_id
                                          ORDER BY COUNT(br.borrow_id) DESC) AS rank_in_category
                        FROM Categories c
                        JOIN Books b                ON b.category_id = c.category_id
                        LEFT JOIN Reservations r    ON r.book_id = b.book_id
                        LEFT JOIN Borrow_Records br ON br.reservation_id = r.reservation_id
                       GROUP BY c.category_id, c.category_name, b.book_id, b.title
                       ORDER BY c.category_name, rank_in_category',
        ],
        [
            'title' => 'Q7 Running fine total',
            'question' => 'What is the running fine total per student, in return-date order?',
            'sql' => 'SELECT u.full_name, br.return_date, br.fine_amount,
                             SUM(br.fine_amount) OVER (
                                 PARTITION BY u.user_id ORDER BY br.return_date
                             ) AS running_fines
                        FROM Borrow_Records br
                        JOIN Reservations r ON r.reservation_id = br.reservation_id
                        JOIN Users u        ON u.user_id = r.user_id
                       WHERE br.fine_amount > 0
                       ORDER BY u.full_name, br.return_date',
        ],
        [
            'title' => 'Q8 Monthly fine collection',
            'question' => 'How much fine money was raised per month, split by payment status?',
            'sql' => 'SELECT DATE_FORMAT(br.return_date, "%Y-%m") AS month, br.fine_status,
                             COUNT(*) AS loans_with_fine, SUM(br.fine_amount) AS total_fine
                        FROM Borrow_Records br
                       WHERE br.fine_amount > 0
                       GROUP BY month, br.fine_status
                       ORDER BY month',
        ],
        [
            'title' => 'Q9 Fine share per student',
            'question' => 'How much of the total fine money does each student owe?',
            'sql' => 'SELECT u.ewu_id, u.full_name, COUNT(*) AS fines_raised,
                             SUM(br.fine_amount) AS total_fine,
                             ROUND(100 * SUM(br.fine_amount) /
                                   (SELECT SUM(fine_amount) FROM Borrow_Records), 1) AS pct_of_all_fines
                        FROM Borrow_Records br
                        JOIN Reservations r ON r.reservation_id = br.reservation_id
                        JOIN Users u        ON u.user_id = r.user_id
                       WHERE br.fine_amount > 0
                       GROUP BY u.user_id, u.ewu_id, u.full_name
                       ORDER BY total_fine DESC',
        ],
    ];
}
