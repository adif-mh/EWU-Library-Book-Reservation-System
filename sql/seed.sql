USE library_db;

-- Users
INSERT INTO Users (username, ewu_id, full_name, email, password_hash, role, is_active) VALUES
('librarian', 'LIB-0001', 'Natrium', 'librarian@ewubd.edu', '$2y$12$b.1cUFPaqh1O6v4F9CybcukA7bnNnpKjKbDn3AaLm3NLO8xaSGYnq', 'Librarian', 1),
('shahnaz.karim', 'LIB-0002', 'Shahnaz Karim', 'shahnaz.karim@ewubd.edu', '$2y$12$b.1cUFPaqh1O6v4F9CybcukA7bnNnpKjKbDn3AaLm3NLO8xaSGYnq', 'Librarian', 1),
('meheno.adif', '2023-1-60-101', 'Meheno Adif', 'meheno.adif@std.ewubd.edu', '$2y$12$QsjkYEwpfZ5TXXFOyt7poeEzvlD1712VrZrBaVQW1LX3TnzfY95v6', 'Student', 1),
('nabila.haque', '2023-1-60-102', 'Nabila Haque', 'nabila.haque@std.ewubd.edu', '$2y$12$QsjkYEwpfZ5TXXFOyt7poeEzvlD1712VrZrBaVQW1LX3TnzfY95v6', 'Student', 1),
('legend.ishra', '2023-1-60-103', 'Ishrat Jahan', 'legend.ishra@std.ewubd.edu', '$2y$12$QsjkYEwpfZ5TXXFOyt7poeEzvlD1712VrZrBaVQW1LX3TnzfY95v6', 'Student', 1),
('mehedi.hasan', '2023-1-60-104', 'Mehedi Hasan', 'mehedi.hasan@std.ewubd.edu', '$2y$12$QsjkYEwpfZ5TXXFOyt7poeEzvlD1712VrZrBaVQW1LX3TnzfY95v6', 'Student', 1),
('tasnim.chowdhury', '2022-2-60-105', 'Tasnim Chowdhury', 'tasnim.chowdhury@std.ewubd.edu', '$2y$12$QsjkYEwpfZ5TXXFOyt7poeEzvlD1712VrZrBaVQW1LX3TnzfY95v6', 'Student', 1),
('arif.mahmud', '2021-3-60-106', 'Arif Mahmud', 'arif.mahmud@std.ewubd.edu', '$2y$12$QsjkYEwpfZ5TXXFOyt7poeEzvlD1712VrZrBaVQW1LX3TnzfY95v6', 'Student', 1),
('farhana.akter', '2024-1-60-107', 'Farhana Akter', 'farhana.akter@std.ewubd.edu', '$2y$12$QsjkYEwpfZ5TXXFOyt7poeEzvlD1712VrZrBaVQW1LX3TnzfY95v6', 'Student', 1);

-- Registrations
UPDATE Registrations SET status='Paid', payment_method='bKash', transaction_id='TXN901245A', paid_at = NOW() - INTERVAL 40 DAY WHERE user_id = 3;
UPDATE Registrations SET status='Paid', payment_method='Nagad', transaction_id='TXN901246B', paid_at = NOW() - INTERVAL 38 DAY WHERE user_id = 4;
UPDATE Registrations SET status='Paid', payment_method='Rocket', transaction_id='TXN901247C', paid_at = NOW() - INTERVAL 30 DAY WHERE user_id = 5;
UPDATE Registrations SET status='Paid', payment_method='Cash', transaction_id='RCPT-2026-014', paid_at = NOW() - INTERVAL 25 DAY WHERE user_id = 6;
UPDATE Registrations SET status='Paid', payment_method='bKash', transaction_id='TXN901248D', paid_at = NOW() - INTERVAL 20 DAY WHERE user_id = 7;
UPDATE Registrations SET status='Paid', payment_method='Nagad', transaction_id='TXN901249E', paid_at = NOW() - INTERVAL 15 DAY WHERE user_id = 8;

-- Categories
INSERT INTO Categories (category_name, department_code, parent_category_id) VALUES
('Computer Science', 'CSE', NULL),
('Mathematics', 'MAT', NULL),
('Modern Physics', 'PHY', NULL),
('Microeconomics', 'ECO', NULL),
('Database Systems', 'CSE', 1),
('Algorithms & Data Structures', 'CSE', 1),
('Software Engineering', 'CSE', 1),
('Operating Systems', 'CSE', 1);

-- Authors
INSERT INTO Authors (full_name) VALUES
('Abraham Silberschatz'),
('Henry F. Korth'),
('S. Sudarshan'),
('Ramez Elmasri'),
('Shamkant B. Navathe'),
('Thomas H. Cormen'),
('Charles E. Leiserson'),
('Ronald L. Rivest'),
('Clifford Stein'),
('Robert Sedgewick'),
('Kevin Wayne'),
('Arthur Beiser'),
('Robert S. Pindyck'),
('Daniel L. Rubinfeld'),
('Roger S. Pressman'),
('Peter B. Galvin'),
('Greg Gagne'),
('Kenneth H. Rosen'),
('Robert C. Martin');

-- Books
INSERT INTO Books (isbn, title, category_id, published_year, total_copies, available_copies) VALUES
('978-0078022159', 'Database System Concepts', 5, 2019, 5, 5),
('978-0133970777', 'Fundamentals of Database Systems', 5, 2015, 4, 4),
('978-0262046305', 'Introduction to Algorithms', 6, 2022, 6, 6),
('978-0321573513', 'Algorithms', 6, 2011, 3, 3),
('978-0072448481', 'Concepts of Modern Physics', 3, 2003, 4, 4),
('978-0134184241', 'Microeconomics', 4, 2017, 3, 3),
('978-1259642392', 'Software Engineering: A Practitioner''s Approach', 7, 2014, 4, 4),
('978-1118063330', 'Operating System Concepts', 8, 2018, 5, 5),
('978-0073383095', 'Discrete Mathematics and Its Applications', 2, 2018, 4, 4),
('978-0132350884', 'Clean Code', 7, 2008, 3, 3);

-- Book_Authors Link
INSERT INTO Book_Authors (book_id, author_id, author_order, role) VALUES
(1, 1, 1, 'Author'),
(1, 2, 2, 'Co-author'),
(1, 3, 3, 'Co-author'),
(2, 4, 1, 'Author'),
(2, 5, 2, 'Co-author'),
(3, 6, 1, 'Author'),
(3, 7, 2, 'Co-author'),
(3, 8, 3, 'Co-author'),
(3, 9, 4, 'Co-author'),
(4, 10, 1, 'Author'),
(4, 11, 2, 'Co-author'),
(5, 12, 1, 'Author'),
(6, 13, 1, 'Author'),
(6, 14, 2, 'Co-author'),
(7, 15, 1, 'Author'),
(8, 1, 1, 'Author'),
(8, 16, 2, 'Co-author'),
(8, 17, 3, 'Co-author'),
(9, 18, 1, 'Author'),
(10, 19, 1, 'Author');

-- Reservations
INSERT INTO Reservations (user_id, book_id, reservation_date, status) VALUES
(3, 1, CURDATE() - INTERVAL 31 DAY, 'Pending'),
(3, 3, CURDATE() - INTERVAL 29 DAY, 'Pending'),
(4, 2, CURDATE() - INTERVAL 28 DAY, 'Pending'),
(4, 4, CURDATE() - INTERVAL 3 DAY, 'Pending'),
(5, 5, CURDATE() - INTERVAL 21 DAY, 'Pending'),
(5, 6, CURDATE() - INTERVAL 20 DAY, 'Pending'),
(6, 7, CURDATE() - INTERVAL 16 DAY, 'Pending'),
(6, 1, CURDATE() - INTERVAL 7 DAY, 'Pending'),
(7, 3, CURDATE() - INTERVAL 4 DAY, 'Pending'),
(7, 8, CURDATE() - INTERVAL 6 DAY, 'Pending'),
(8, 9, CURDATE() - INTERVAL 11 DAY, 'Pending'),
(8, 2, CURDATE() - INTERVAL 5 DAY, 'Pending');

-- Issue books
INSERT INTO Borrow_Records (reservation_id, issue_date) VALUES
(1, CURDATE() - INTERVAL 30 DAY),
(2, CURDATE() - INTERVAL 28 DAY),
(3, CURDATE() - INTERVAL 27 DAY),
(4, CURDATE() - INTERVAL 2 DAY),
(5, CURDATE() - INTERVAL 20 DAY),
(6, CURDATE() - INTERVAL 19 DAY),
(7, CURDATE() - INTERVAL 15 DAY),
(8, CURDATE() - INTERVAL 6 DAY),
(9, CURDATE() - INTERVAL 3 DAY),
(10, CURDATE() - INTERVAL 5 DAY),
(11, CURDATE() - INTERVAL 10 DAY),
(12, CURDATE() - INTERVAL 4 DAY);


-- Due
UPDATE Borrow_Records SET return_date = CURDATE() - INTERVAL 20 DAY WHERE borrow_id = 1;
UPDATE Borrow_Records SET return_date = CURDATE() - INTERVAL 26 DAY WHERE borrow_id = 2;
UPDATE Borrow_Records SET return_date = CURDATE() - INTERVAL 25 DAY WHERE borrow_id = 3;
UPDATE Borrow_Records SET return_date = CURDATE() - INTERVAL 18 DAY WHERE borrow_id = 5;
UPDATE Borrow_Records SET return_date = CURDATE() - INTERVAL 9 DAY WHERE borrow_id = 6;
UPDATE Borrow_Records SET return_date = CURDATE() - INTERVAL 10 DAY WHERE borrow_id = 7;
UPDATE Borrow_Records SET return_date = CURDATE() - INTERVAL 3 DAY WHERE borrow_id = 10;

CALL sp_settle_fine(1);

-- Pending Reservations
INSERT INTO Reservations (user_id, book_id, reservation_date, status) VALUES
(3, 4, CURDATE() - INTERVAL 0 DAY, 'Pending'),
(6, 6, CURDATE() - INTERVAL 0 DAY, 'Pending'),
(3, 9, CURDATE() - INTERVAL 1 DAY, 'Pending'),
(7, 10, CURDATE() - INTERVAL 2 DAY, 'Pending');

-- Cancelled reservations
UPDATE Reservations SET status = 'Cancelled' WHERE reservation_id IN (15, 16);
