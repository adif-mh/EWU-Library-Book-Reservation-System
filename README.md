# EWU Library Management System

A library management system for East West University, built for the CSE302
Database Systems course.

## Features

- **Two roles**
  - *Student*: browse catalog, search, reserve up to 2 books, track loans,
    due dates and fines, pay the one-time membership fee.
  - *Librarian*: manage books, authors, categories, users, approve/issue
    reservations, record returns, settle fines, view reports and audit log.
- **Catalog** with categories, authors, copy tracking and availability.
- **Circulation**: reservations → issue → return workflow with a
  7-day loan period and **25 BDT/day** late fine.
- **Enforced rules**: unpaid fines block new reservations, max 2 active
  reservations per student, stock checks on issue/return.
- **Audit log** of every INSERT/UPDATE/DELETE via triggers.
- 9 built-in validation/report queries (`sql/queries.sql`).

## Stack

- PHP 8+ (`mysqli`, prepared statements, sessions, CSRF tokens)
- MariaDB 10.11 / MySQL 8
- Vanilla HTML/CSS/JS (`public/assets/`)

## Setup

The app needs PHP 8+ with `mysqli` and a MySQL/MariaDB server. Any local
stack works — XAMPP, MAMP, Herd, or a plain install. Pick your OS below;
all of them end with the same three steps: put `library/` on the web
server, run `tools/migrate.php` to build `library_db`, then open the app.

### Windows (XAMPP)

1. Install [XAMPP for Windows](https://www.apachefriends.org/) and start
   **Apache** and **MySQL** in the XAMPP Control Panel.
2. Copy the `library` folder into `C:\xampp\htdocs\library\`.
3. Build the database and open the app:

   ```bat
   cd C:\xampp\htdocs\library
   C:\xampp\php\php.exe tools\migrate.php
   ```

   Then visit <http://localhost/library/public/index.php>.

### macOS

- **MAMP**: install, start servers, copy `library/` to
  `/Applications/MAMP/htdocs/library/`, then:

  ```bash
  cd /Applications/MAMP/htdocs/library
  /Applications/MAMP/bin/php/php8*/bin/php tools/migrate.php
  ```

  Visit <http://localhost:8888/library/public/index.php>
  (MAMP's Apache runs on port 8888 by default).

- **Homebrew** (`brew install php mysql` or `mariadb`): copy `library/` to
  any folder served by `php -S localhost:8000` or your vhost, then:

  ```bash
  cd /path/to/library
  php tools/migrate.php
  ```

  Visit <http://localhost:8000/public/index.php> (with `php -S`).

### Linux

Any LAMP/LEMP stack or just PHP + MariaDB:

```bash
sudo apt install php-cli php-mysql mariadb-server   # Debian/Ubuntu
sudo systemctl start mariadb
mysql -u root -e "ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING '';" || true

cd /path/to/library
php tools/migrate.php
php -S localhost:8000 -t public
```

Visit <http://localhost:8000/index.php>. If MySQL needs a password,
set it in `app/database.php` first.

The login page offers a **Seed database** button if the DB is empty.

### Demo accounts

| Role      | Username      | Password      |
|-----------|---------------|---------------|
| Librarian | `librarian`   | `librarian123`|
| Student   | `meheno.adif` | `student123`  |
| Student (unpaid fines) | `farhana.akter` | `student123` |

## Project layout

```
library/
├── index.php            # redirects to public/
├── app/                 # shared PHP: auth, db, helpers, layout
├── public/              # web root: pages + assets/css|js|icons.svg
├── sql/
│   ├── schema.sql       # tables, view, triggers, stored procedures
│   ├── seed.sql         # demo data
│   └── queries.sql      # the 9 validation queries
├── tests/run.php        # rule tests (transactional, rolls back)
└── tools/migrate.php    # drop + rebuild library_db from sql/
```

DB connection settings live in `app/database.php` (defaults:
`127.0.0.1`, user `root`, no password — adjust for your environment).

## Database design

Rules live in the database, not just the UI:

- **CHECK constraints** — non-negative fines, valid dates, format checks
  on username/EWU ID/email, payment details required when status is Paid.
- **Triggers** — enforce reservation limits, block reservations with
  unpaid fines, compute `fine_amount = days_late × 25` on return,
  auto-restore stock, write the audit log.
- **Stored procedures** — `sp_issue_book`, `sp_return_book`,
  `sp_settle_fine`, `sp_pay_membership` wrap multi-step writes in
  transactions.
- **View** `v_active_loans` for open loans.

## Tests

```bat
cd C:\xampp\htdocs\library
C:\xampp\php\php.exe tests\run.php
```

Each case runs inside a transaction and rolls back, so the demo data is
never modified. Covers unique ISBN, stock/fine CHECKs, reservation limits,
unpaid-fine blocks, double-issue prevention, fine math, SQL-injection
resistance, password hashing, one-way fine settlement, stock restore on
return, and immutability of reservation/loan identity.


## Contributors
- Legend Ishra
- 
