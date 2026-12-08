CREATE DATABASE IF NOT EXISTS library_db
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;
USE library_db;

SET FOREIGN_KEY_CHECKS = 0;
DROP VIEW IF EXISTS v_active_loans;
DROP PROCEDURE IF EXISTS sp_issue_book;
DROP PROCEDURE IF EXISTS sp_return_book;
DROP PROCEDURE IF EXISTS sp_settle_fine;
DROP PROCEDURE IF EXISTS sp_pay_membership;
DROP TRIGGER IF EXISTS trg_users_ai;
DROP TRIGGER IF EXISTS trg_reservations_bi;
DROP TRIGGER IF EXISTS trg_reservations_bu;
DROP TRIGGER IF EXISTS trg_borrow_bi;
DROP TRIGGER IF EXISTS trg_borrow_bu;
DROP TRIGGER IF EXISTS trg_books_bd;
DROP TRIGGER IF EXISTS trg_users_bd;
DROP TABLE IF EXISTS Audit_Log;
DROP TABLE IF EXISTS Borrow_Records;
DROP TABLE IF EXISTS Reservations;
DROP TABLE IF EXISTS Book_Authors;
DROP TABLE IF EXISTS Books;
DROP TABLE IF EXISTS Authors;
DROP TABLE IF EXISTS Categories;
DROP TABLE IF EXISTS Registrations;
DROP TABLE IF EXISTS Users;
SET FOREIGN_KEY_CHECKS = 1;

-- Users
CREATE TABLE Users (
    user_id       INT AUTO_INCREMENT PRIMARY KEY,
    username      VARCHAR(50)  NOT NULL UNIQUE,
    ewu_id        VARCHAR(20)  NOT NULL UNIQUE,
    full_name     VARCHAR(100) NOT NULL,
    email         VARCHAR(100) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role          ENUM('Student','Librarian') NOT NULL DEFAULT 'Student',
    is_active     TINYINT(1)   NOT NULL DEFAULT 1,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT chk_users_username CHECK (username REGEXP '^[A-Za-z0-9_.-]{3,50}$'),
    CONSTRAINT chk_users_ewu_id CHECK (ewu_id REGEXP '^[A-Za-z0-9-]{6,20}$'),
    CONSTRAINT chk_users_email  CHECK (email LIKE '%_@_%._%')
);

-- Registrations
CREATE TABLE Registrations (
    user_id        INT PRIMARY KEY,
    fee_amount     DECIMAL(8,2) NOT NULL DEFAULT 500.00,
    payment_method ENUM('bKash','Nagad','Rocket','Cash') NULL,
    transaction_id VARCHAR(100) NULL UNIQUE,
    paid_at        DATETIME NULL,
    status         ENUM('Unpaid','Paid') NOT NULL DEFAULT 'Unpaid',
    CONSTRAINT chk_reg_fee CHECK (fee_amount >= 0),
    CONSTRAINT chk_reg_paid CHECK (
        status = 'Unpaid'
        OR (payment_method IS NOT NULL AND transaction_id IS NOT NULL AND paid_at IS NOT NULL)
    ),
    CONSTRAINT fk_reg_user FOREIGN KEY (user_id) REFERENCES Users(user_id) ON DELETE CASCADE
);

-- Categories
CREATE TABLE Categories (
    category_id        INT AUTO_INCREMENT PRIMARY KEY,
    category_name      VARCHAR(100) NOT NULL UNIQUE,
    department_code    VARCHAR(15)  NOT NULL,
    parent_category_id INT NULL,
    CONSTRAINT fk_cat_parent FOREIGN KEY (parent_category_id)
        REFERENCES Categories(category_id) ON DELETE SET NULL
);

-- Authors
CREATE TABLE Authors (
    author_id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL UNIQUE
);

-- Books
CREATE TABLE Books (
    book_id          INT AUTO_INCREMENT PRIMARY KEY,
    isbn             VARCHAR(20)  NOT NULL UNIQUE,
    title            VARCHAR(200) NOT NULL,
    category_id      INT          NOT NULL,
    published_year   SMALLINT     NULL,
    total_copies     INT          NOT NULL DEFAULT 1,
    available_copies INT          NOT NULL DEFAULT 1,
    CONSTRAINT chk_books_total     CHECK (total_copies >= 0),
    CONSTRAINT chk_books_available CHECK (available_copies >= 0),
    CONSTRAINT chk_books_stock     CHECK (available_copies <= total_copies),
    CONSTRAINT chk_books_year      CHECK (published_year IS NULL OR published_year BETWEEN 1900 AND 2100),
    CONSTRAINT fk_books_category FOREIGN KEY (category_id)
        REFERENCES Categories(category_id) ON DELETE RESTRICT,
    INDEX idx_books_title (title)
);

-- Book_Authors
CREATE TABLE Book_Authors (
    book_id      INT NOT NULL,
    author_id    INT NOT NULL,
    author_order TINYINT NOT NULL DEFAULT 1,
    role         VARCHAR(30) NOT NULL DEFAULT 'Author',
    PRIMARY KEY (book_id, author_id),
    UNIQUE KEY uq_book_author_order (book_id, author_order),
    CONSTRAINT fk_ba_book   FOREIGN KEY (book_id)   REFERENCES Books(book_id)   ON DELETE CASCADE,
    CONSTRAINT fk_ba_author FOREIGN KEY (author_id) REFERENCES Authors(author_id) ON DELETE RESTRICT
);

-- Reservations
CREATE TABLE Reservations (
    reservation_id   INT AUTO_INCREMENT PRIMARY KEY,
    user_id          INT  NOT NULL,
    book_id          INT  NOT NULL,
    reservation_date DATE NOT NULL,
    status           ENUM('Pending','Approved','Completed','Cancelled') NOT NULL DEFAULT 'Pending',
    CONSTRAINT fk_res_user FOREIGN KEY (user_id) REFERENCES Users(user_id) ON DELETE RESTRICT,
    CONSTRAINT fk_res_book FOREIGN KEY (book_id) REFERENCES Books(book_id) ON DELETE RESTRICT,
    INDEX idx_res_user_status (user_id, status)
);

-- Borrow_Records
CREATE TABLE Borrow_Records (
    borrow_id      INT AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT NOT NULL UNIQUE,
    issue_date     DATE NOT NULL,
    due_date       DATE NOT NULL,
    return_date    DATE NULL,
    fine_amount    DECIMAL(8,2) NOT NULL DEFAULT 0.00,
    fine_status    ENUM('None','Unpaid','Paid') NOT NULL DEFAULT 'None',
    CONSTRAINT chk_borrow_dates CHECK (due_date >= issue_date),
    CONSTRAINT chk_borrow_fine  CHECK (fine_amount >= 0),
    CONSTRAINT fk_borrow_reservation FOREIGN KEY (reservation_id)
        REFERENCES Reservations(reservation_id) ON DELETE RESTRICT,
    INDEX idx_borrow_return (return_date)
);

-- Audit_Log
CREATE TABLE Audit_Log (
    audit_id    INT AUTO_INCREMENT PRIMARY KEY,
    table_name  VARCHAR(40) NOT NULL,
    action_type ENUM('INSERT','UPDATE','DELETE') NOT NULL,
    row_pk      INT NOT NULL,
    details     VARCHAR(255) NULL,
    changed_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE VIEW v_active_loans AS
SELECT br.borrow_id, br.reservation_id, br.issue_date, br.due_date,
       u.user_id, u.username, u.ewu_id, u.full_name, b.book_id, b.title, b.isbn,
       DATEDIFF(CURDATE(), br.due_date) AS days_overdue
FROM Borrow_Records br
JOIN Reservations r ON r.reservation_id = br.reservation_id
JOIN Users u        ON u.user_id = r.user_id
JOIN Books b        ON b.book_id = r.book_id
WHERE br.return_date IS NULL;

-- =====================================================================
-- Triggers
-- =====================================================================
DELIMITER $$

-- Every student gets exactly one registration record
CREATE TRIGGER trg_users_ai
AFTER INSERT ON Users
FOR EACH ROW
BEGIN
    IF NEW.role = 'Student' THEN
        INSERT INTO Registrations (user_id, fee_amount, status)
        VALUES (NEW.user_id, 500.00, 'Unpaid');
    END IF;
END$$

-- Reservation preconditions
CREATE TRIGGER trg_reservations_bi
BEFORE INSERT ON Reservations
FOR EACH ROW
BEGIN
    DECLARE v_cnt INT DEFAULT 0;
    DECLARE v_active INT DEFAULT 0;
    DECLARE v_copies INT DEFAULT NULL;

    SELECT COUNT(*) INTO v_cnt
    FROM Users
    WHERE user_id = NEW.user_id AND role = 'Student' AND is_active = 1;
    IF v_cnt = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Only an active student account can reserve books';
    END IF;

    SELECT COUNT(*) INTO v_cnt
    FROM Registrations
    WHERE user_id = NEW.user_id AND status = 'Paid';
    IF v_cnt = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Library membership fee is unpaid';
    END IF;

    SELECT COUNT(*) INTO v_cnt
    FROM Borrow_Records br
    JOIN Reservations r ON r.reservation_id = br.reservation_id
    WHERE r.user_id = NEW.user_id AND br.fine_status = 'Unpaid';
    IF v_cnt > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Settle unpaid fines before reserving again';
    END IF;

    SELECT COUNT(*) INTO v_active
    FROM Reservations
    WHERE user_id = NEW.user_id AND status IN ('Pending','Approved');
    IF v_active >= 2 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A student may hold at most 2 active reservations';
    END IF;

    SELECT COUNT(*) INTO v_cnt
    FROM Reservations
    WHERE user_id = NEW.user_id AND book_id = NEW.book_id
      AND status IN ('Pending','Approved');
    IF v_cnt > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'This book is already reserved by the student';
    END IF;

    SELECT available_copies INTO v_copies FROM Books WHERE book_id = NEW.book_id;
    IF v_copies IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown book';
    END IF;
    IF v_copies <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No copies available for this book';
    END IF;

    IF NEW.reservation_date > CURDATE() THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Reservation date cannot be in the future';
    END IF;
    IF NEW.status <> 'Pending' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'New reservations must start as Pending';
    END IF;
END$$

-- Reservation lifecycle
CREATE TRIGGER trg_reservations_bu
BEFORE UPDATE ON Reservations
FOR EACH ROW
BEGIN
    IF NOT (NEW.user_id <=> OLD.user_id)
       OR NOT (NEW.book_id <=> OLD.book_id)
       OR NOT (NEW.reservation_date <=> OLD.reservation_date) THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'A reservation''s student, book and date cannot be changed';
    END IF;
    IF NEW.status <> OLD.status THEN
        IF NOT (
            (OLD.status = 'Pending'  AND NEW.status IN ('Approved','Cancelled'))
            OR (OLD.status = 'Approved' AND NEW.status = 'Completed')
        ) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Illegal reservation status transition';
        END IF;
    END IF;
END$$ 

-- Issuing a book
CREATE TRIGGER trg_borrow_bi
BEFORE INSERT ON Borrow_Records
FOR EACH ROW
BEGIN
    DECLARE v_status VARCHAR(12);
    DECLARE v_copies INT DEFAULT 0;
    DECLARE v_book INT;

    SELECT status, book_id INTO v_status, v_book
    FROM Reservations WHERE reservation_id = NEW.reservation_id;

    IF v_status IS NULL THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Unknown reservation';
    END IF;
    IF v_status <> 'Pending' THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Only a pending reservation can be issued';
    END IF;

    SELECT available_copies INTO v_copies FROM Books WHERE book_id = v_book;
    IF v_copies <= 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No copies available for this book';
    END IF;

    SET NEW.issue_date = COALESCE(NEW.issue_date, CURDATE());
    SET NEW.due_date   = DATE_ADD(NEW.issue_date, INTERVAL 7 DAY);
    SET NEW.return_date = NULL;
    SET NEW.fine_amount = 0.00;
    SET NEW.fine_status = 'None';

    UPDATE Books SET available_copies = available_copies - 1 WHERE book_id = v_book;
    UPDATE Reservations SET status = 'Approved' WHERE reservation_id = NEW.reservation_id;
END$$

-- Returning a book
CREATE TRIGGER trg_borrow_bu
BEFORE UPDATE ON Borrow_Records
FOR EACH ROW
BEGIN
    DECLARE v_book INT;

    IF NEW.return_date IS NOT NULL AND OLD.return_date IS NULL THEN
        IF NEW.return_date < OLD.issue_date THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Return date cannot precede issue date';
        END IF;
        IF NEW.return_date > CURDATE() THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Return date cannot be in the future';
        END IF;

        SET NEW.fine_amount = GREATEST(DATEDIFF(NEW.return_date, OLD.due_date), 0) * 25.00;
        SET NEW.fine_status = IF(NEW.fine_amount > 0, 'Unpaid', 'None');

        SELECT book_id INTO v_book
        FROM Reservations WHERE reservation_id = OLD.reservation_id;
        UPDATE Books SET available_copies = available_copies + 1 WHERE book_id = v_book;
        UPDATE Reservations SET status = 'Completed' WHERE reservation_id = OLD.reservation_id;

    ELSEIF OLD.return_date IS NOT NULL THEN
        IF NOT (NEW.issue_date <=> OLD.issue_date)
           OR NOT (NEW.due_date <=> OLD.due_date)
           OR NOT (NEW.return_date <=> OLD.return_date)
           OR NOT (NEW.fine_amount <=> OLD.fine_amount)
           OR NOT (NEW.reservation_id <=> OLD.reservation_id) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'A returned loan is immutable';
        END IF;
        IF NEW.fine_status <> OLD.fine_status
           AND NOT (OLD.fine_status = 'Unpaid' AND NEW.fine_status = 'Paid') THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Only an unpaid fine can be marked Paid';
        END IF;

    ELSE
        IF NOT (NEW.issue_date <=> OLD.issue_date)
           OR NOT (NEW.due_date <=> OLD.due_date)
           OR NOT (NEW.reservation_id <=> OLD.reservation_id)
           OR NOT (NEW.fine_amount <=> OLD.fine_amount)
           OR NOT (NEW.fine_status <=> OLD.fine_status) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'An active loan cannot be edited';
        END IF;
    END IF;
END$$

-- Keep loan history; audit allowed deletes
CREATE TRIGGER trg_books_bd
BEFORE DELETE ON Books
FOR EACH ROW
BEGIN
    DECLARE v_refs INT DEFAULT 0;
    SELECT COUNT(*) INTO v_refs FROM Reservations WHERE book_id = OLD.book_id;
    IF v_refs > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Book has reservation history and cannot be deleted';
    END IF;
    INSERT INTO Audit_Log (table_name, action_type, row_pk, details)
    VALUES ('Books', 'DELETE', OLD.book_id, CONCAT(OLD.title, ' (ISBN ', OLD.isbn, ')'));
END$$

CREATE TRIGGER trg_users_bd
BEFORE DELETE ON Users
FOR EACH ROW
BEGIN
    DECLARE v_loans INT DEFAULT 0;
    SELECT COUNT(*) INTO v_loans
    FROM Borrow_Records br
    JOIN Reservations r ON r.reservation_id = br.reservation_id
    WHERE r.user_id = OLD.user_id;
    IF v_loans > 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'User has loan history and cannot be deleted';
    END IF;
    INSERT INTO Audit_Log (table_name, action_type, row_pk, details)
    VALUES ('Users', 'DELETE', OLD.user_id, CONCAT(OLD.username, ' - ', OLD.full_name));
END$$

DELIMITER ;

-- =====================================================================
-- Stored procedures
-- =====================================================================
DELIMITER $$

CREATE PROCEDURE sp_issue_book(IN p_reservation_id INT, OUT p_borrow_id INT)
BEGIN
    INSERT INTO Borrow_Records (reservation_id, issue_date)
    VALUES (p_reservation_id, CURDATE());
    SET p_borrow_id = LAST_INSERT_ID();
END$$

CREATE PROCEDURE sp_return_book(IN p_borrow_id INT, IN p_return_date DATE, OUT p_fine DECIMAL(8,2))
BEGIN
    UPDATE Borrow_Records
    SET return_date = p_return_date
    WHERE borrow_id = p_borrow_id AND return_date IS NULL;
    IF ROW_COUNT() = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Active loan not found';
    END IF;
    SELECT fine_amount INTO p_fine FROM Borrow_Records WHERE borrow_id = p_borrow_id;
END$$

CREATE PROCEDURE sp_settle_fine(IN p_borrow_id INT)
BEGIN
    UPDATE Borrow_Records
    SET fine_status = 'Paid'
    WHERE borrow_id = p_borrow_id AND fine_status = 'Unpaid';
    IF ROW_COUNT() = 0 THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'No unpaid fine on this loan';
    END IF;
END$$

CREATE PROCEDURE sp_pay_membership(IN p_user_id INT, IN p_method VARCHAR(20), IN p_txn VARCHAR(100))
BEGIN
    UPDATE Registrations
    SET status = 'Paid', payment_method = p_method, transaction_id = p_txn, paid_at = NOW()
    WHERE user_id = p_user_id AND status = 'Unpaid';
    IF ROW_COUNT() = 0 THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Registration not found or already paid';
    END IF;
END$$

DELIMITER ;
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
