# Bookora — Library Management System

Local PHP / MySQL academic project. Emerald and ivory luxury design, English/Arabic RTL, no paid services or external asset dependencies. All demo names, titles, publishers, and identifiers are fictional. `DEMO-0001` etc. are sample identifiers, not registered ISBNs.

## macOS installation

Requirements: PHP 8.1+ with PDO MySQL, MySQL 8+, Terminal. Homebrew is one installation option. If you already have PHP and MySQL, skip installing them. Do not install multiple database servers on the same port.

```sh
brew install php mysql
brew services start mysql
php -v
php -m | grep pdo_mysql
```

If Homebrew is missing, follow https://brew.sh/ first. If MySQL prompts for a password, use your actual local root password. These examples assume a fresh local MySQL installation. Extract the zip, move the `Bookora` folder to Desktop, then:

```sh
cd ~/Desktop/Bookora
mysql -u root -p < database/schema.sql
```

Press Enter at the password prompt if your local root password is empty. For a dedicated application account (recommended), log in with `mysql -u root -p`, then run the following SQL and replace the example password with your own. These permissions are for a local academic setup, not public deployment.

```sql
CREATE USER IF NOT EXISTS 'bookora_app'@'127.0.0.1' IDENTIFIED BY 'BookoraLocal@2026';
GRANT SELECT, INSERT, UPDATE, DELETE, SHOW VIEW, TRIGGER ON bookora.* TO 'bookora_app'@'127.0.0.1';
EXIT;
```

```sh
cp app/config.example.php app/config.php
nano app/config.php
```

Set `user` to `bookora_app` and `password` to your chosen password. If using the root account instead, set its actual password. Save nano with Ctrl+O, Enter, Ctrl+X.

```sh
php scripts/setup.php
php -S localhost:8000 -t public
```

Open **http://localhost:8000** in Chrome or Safari. Leave the terminal open. Stop the web server with Ctrl+C. To restart after closing the terminal:

```sh
brew services start mysql
cd ~/Desktop/Bookora
php -S localhost:8000 -t public
```

If port 8000 is already in use, use 8001 and open localhost:8001. The public directory is intentionally the document root; do not serve the whole project. The built-in PHP server is for local development only.

## Demo logins

| Role | Username | Password |
|---|---|---|
| Administrator | admin | Admin@2026 |
| Librarian | librarian | Library@2026 |
| Member | member | Member@2026 |
| Second member | omar | Member@2026 |

Setup seeds 12 fictional titles and their physical copies, 2 active members, a late active loan, and a returned loan with a partially paid fine. Seed will skip if users already exist. Change sample passwords if using anything other than demo data. New staff accounts and password resets require changing the temporary password on login.

## Demonstration sequence

1. Sign in as librarian. Browse catalogue, then Books & copies to add a title and generate physical copy labels. Search by title, author, ISBN, category or barcode.
2. Loans & returns: issue available copy `BK-0001-01` to `MB-1001`; try issuing the same barcode again to see rejection. Due date uses 14 days and member limit is 5 active loans.
3. Sign in as `omar`; reserve **The Art of Stillness**, currently borrowed by `member` (barcode `BK-0006-01`).
4. As librarian, search returns by `BK-0006-01` and confirm return. This calculates a 5 EGP/day fine, reserves the copy for Omar, and generates an in-app notification. Try issuing it to the wrong member; the system rejects it. As Omar, view Reservations/Notifications. After 48 hours, the hold expires and passes to the next eligible member or returns to availability.
5. Fines & payments: record a partial payment, verify the balance, then attempt an excessive payment (rejected). Lost/damaged returns accept a condition note and manually entered extra fine.
6. Register a new member from the login page, then approve in Members as a librarian or administrator. The new user cannot log in before approval.
7. Sign in as admin and test permissions, settings, staff account changes, password reset requests, and audit logs. Members can only see their own loan and reservation records.
8. Reports: daily circulation, overdue, inventory, fines; CSV export and browser Print / Save as PDF (no external PDF library needed). In the print dialog choose Save as PDF.

## Barcode camera

The label generator uses Code 128-B. Open Books & copies > Copies and print a label, or display it on another device. On Loans & returns choose Scan barcode with camera and grant permission. Hold the label horizontally, well lit, and in focus. The scanner uses the browser's native barcode detector when available and an offline scanline decoder for Bookora labels otherwise. Manual entry always works. The camera requires a secure browser context (localhost is normally supported); LAN HTTP may not work. Physical camera compatibility needs testing on the target Mac; a built-in webcam may have difficulty focusing on small labels. No images are transmitted to a server.

## Backups and maintenance

Run backup manually (requires MySQL's `mysqldump` command on PATH):

```sh
php scripts/backup.php
```

For backup privileges, the dedicated app account may need `SHOW VIEW` and `TRIGGER` (grant these on bookora.* from root), or use a separate backup account/config. Backup uses `--single-transaction` and stores SQL outside the web root. For automated daily backup and reservation expiration while the browser is closed, add cron entries on your Mac. Find absolute paths with `which php` and `which mysqldump`. Example for Apple Silicon Homebrew and the project on Desktop (replace YOURNAME):

```cron
0 2 * * * BOOKORA_MYSQLDUMP=/opt/homebrew/bin/mysqldump /opt/homebrew/bin/php /Users/YOURNAME/Desktop/Bookora/scripts/backup.php >> /Users/YOURNAME/Desktop/Bookora/backup.log 2>&1
*/5 * * * * /opt/homebrew/bin/php /Users/YOURNAME/Desktop/Bookora/scripts/maintenance.php >> /Users/YOURNAME/Desktop/Bookora/maintenance.log 2>&1
```

Use `crontab -e` to install the entries; macOS may need Terminal/cron permission to access Desktop. The Mac and MySQL must be running. Without the maintenance cron, reservation holds are reconciled on the next authenticated request. Backups are not scheduled until you configure the schedule.

Restore (this overwrites tables contained in the dump; first back up existing data):

```sh
mysql -u root -p bookora < backups/REPLACE_WITH_BACKUP_FILENAME.sql
```

## Implementation notes

- SRS FR-01–31 are addressed by authentication, role checks, staff administration, catalogue/copies, members, loans and returns, reservations, fines and reports. Admin can also perform librarian actions. Self-registration and Arabic were approved extensions to the original English academic scope. No email/SMS or online payment integration.
- Database uses author/book join table, categories, physical copies, unique member IDs and a unique generated active-copy constraint. Write operations use a transaction and a locked policy row to serialize circulation changes. Password hashes use PHP password_hash; sessions, CSRF tokens, prepared SQL statements and output escaping protect common local application flows.
- Fine rates are captured at checkout and remain unchanged for that loan. Late days are calendar-day differences in the configured timezone; overdue charges are posted on closure and estimated while a loan is active. Reservation hold is set when a copy becomes ready. Lost/damaged copies cannot be loaned until staff change their status.
- PDF uses browser printing. Interface labels are bilingual; user-entered titles, names, and audit action codes remain as stored. The sample account data is synthetic.
- For local operation, use localhost only. Network deployment requires HTTPS and production web server hardening. The SRS targets of 95% searches within 3 seconds with 50 concurrent users and 99% availability are not certified; they require a real deployed environment and load/uptime testing.
- Verification performed in build environment: PHP syntax checks, JavaScript syntax checks, simulated barcode encoder/decoder round trips. MySQL server/PDO MySQL and a physical camera were unavailable in that environment, so full integration and physical camera tests are required on your Mac.
