# EWU Library Book Reservation System

[![GitHub](https://img.shields.io/badge/GitHub-adif--mh%2FEWU--Library--Book--Reservation--System-181717?logo=github)](https://github.com/adif-mh/EWU-Library-Book-Reservation-System)

A library management system for East West University, built for the CSE302
Database Systems course. It covers the full book reservation lifecycle:
catalog browsing, reservations, issuing, returns, fines, and membership fees.
The business rules sit in the database, so they still hold if someone skips
the UI and writes SQL directly.

## Features

- Two roles:
  - _Student_: browse and search the catalog, reserve up to 2 books, track
    loans, due dates and fines. Fines and the one-time membership fee are
    paid at the library desk.
  - _Librarian_: manage books, authors, categories, and users; approve and
    issue reservations; record returns; record fee and fine payments; view reports and the
    audit log.
- Catalog with categories, authors, copy tracking, and live availability.
- Circulation workflow: reservations, issue, and return, with a 7-day loan
  period and a **25 BDT/day** late fine.
- Enforced rules: unpaid fines block new reservations, students get at most
  2 active reservations, and stock is checked on issue and return.
- Audit log of deleted books and users, written by triggers.
- 9 built-in validation and report queries in [`sql/queries.sql`](sql/queries.sql).

## Tech stack

- PHP 8+ with `mysqli`, prepared statements, sessions, and CSRF tokens
- MariaDB 10.11 / MySQL 8
- Vanilla HTML/CSS/JS in [`public/assets/`](public/assets/)

## Repository layout

```
EWU-Library-Book-Reservation-System/
├── index.php            # redirects to public/
├── app/                 # shared PHP: auth, database, helpers, layout, reports
├── public/              # web root: one page per feature + assets/css|js|icons.svg
├── sql/
│   ├── schema.sql       # tables, view, triggers, stored procedures
│   ├── seed.sql         # demo data
│   ├── library.sql      # schema + seed in one script (for submission)
│   └── queries.sql      # the 9 validation queries
├── tests/run.php        # rule tests (transactional, rolls back)
├── docs/                # project description and EERD
└── tools/migrate.php    # drop + rebuild library_db from sql/
```

DB connection settings live in [`app/database.php`](app/database.php).
Defaults are `127.0.0.1`, user `root`, no password. Change them if your
setup needs it.

## Setup

Clone the repo and cd into it. The folder will be named
`EWU-Library-Book-Reservation-System`; rename it to `library` if you want
the shorter paths below, or just use whatever name you cloned into. Nothing
in the code depends on the folder name.

```bash
git clone https://github.com/adif-mh/EWU-Library-Book-Reservation-System.git
cd EWU-Library-Book-Reservation-System
```

You need PHP 8+ with the `mysqli` extension and a MySQL or MariaDB server.
XAMPP, MAMP, Herd, or a plain install all work. The steps are the same
everywhere: point your web server at the project folder, run
`tools/migrate.php` to build `library_db`, then open the app.

### Windows (XAMPP)

1. Install [XAMPP for Windows](https://www.apachefriends.org/) and start
   **Apache** and **MySQL** in the XAMPP Control Panel.
2. Clone the repo into `C:\xampp\htdocs\` (or copy the folder there). The
   app will be at `C:\xampp\htdocs\EWU-Library-Book-Reservation-System`.
3. Build the database:

   ```bat
   cd C:\xampp\htdocs\EWU-Library-Book-Reservation-System
   C:\xampp\php\php.exe tools\migrate.php
   ```

   Then visit
   <http://localhost/EWU-Library-Book-Reservation-System/public/index.php>.

### macOS

**MAMP:** install it, start the servers, and clone or copy the project into
`/Applications/MAMP/htdocs/`. Then run:

```bash
cd /Applications/MAMP/htdocs/EWU-Library-Book-Reservation-System
/Applications/MAMP/bin/php/php8*/bin/php tools/migrate.php
```

Visit
<http://localhost:8888/EWU-Library-Book-Reservation-System/public/index.php>.
MAMP's Apache uses port 8888 by default.

**Homebrew** (`brew install php mysql` or `mariadb`): clone the repo anywhere
and serve it with `php -S` or your vhost, then run:

```bash
cd /path/to/EWU-Library-Book-Reservation-System
php tools/migrate.php
```

Visit <http://localhost:8000/public/index.php>.

### Linux

Any LAMP/LEMP stack or just PHP with MariaDB:

```bash
sudo apt install php-cli php-mysql mariadb-server   # Debian/Ubuntu
sudo systemctl start mariadb
mysql -u root -e "ALTER USER 'root'@'localhost' IDENTIFIED VIA mysql_native_password USING '';" || true

cd /path/to/EWU-Library-Book-Reservation-System
php tools/migrate.php
php -S localhost:8000 -t public
```

Visit <http://localhost:8000/index.php>. If MySQL needs a password, set it
in `app/database.php` first.

If the database is empty, the login page has a **Seed database** button.

### Demo accounts

| Role                   | Username        | Password       |
| ---------------------- | --------------- | -------------- |
| Librarian              | `librarian`     | `librarian123` |
| Student                | `meheno.adif`   | `student123`   |
| Student (unpaid fines) | `farhana.akter` | `student123`   |

## Database design

The business rules live in the database:

- CHECK constraints: non-negative fines, valid dates, format checks on
  username/EWU ID/email, and payment details required when status is `Paid`.
- Triggers: enforce reservation limits, block reservations with unpaid
  fines, compute `fine_amount = days_late * 25` on return, restore stock
  automatically, and log deleted books and users.
- Stored procedures: `sp_issue_book`, `sp_return_book`, `sp_settle_fine`,
  and `sp_pay_membership`. Each does one write, which is atomic together
  with the triggers it fires.
- View `v_active_loans` for open loans.

## Tests

```bash
php tests/run.php
```

Each case runs inside a transaction and rolls back, so the demo data stays
untouched. The suite covers unique ISBN, stock and fine CHECKs, reservation
limits, unpaid-fine blocks, double-issue prevention, fine math,
SQL-injection resistance, password hashing, one-way fine settlement, stock
restore on return, future return dates, and immutability of reservation and loan identity.
