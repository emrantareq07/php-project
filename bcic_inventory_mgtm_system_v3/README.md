# Fertilizer Factory Inventory (Raw PHP + MySQL)

## Requirements
PHP 8.0+ (with PDO MySQL), MySQL 5.7+/MariaDB, Apache (XAMPP / WAMP / Laragon is fine).

## Setup (Steps 1-2)
1. Copy this folder to `htdocs/inventory` (or `www/inventory`).
2. Import `database.sql` (phpMyAdmin -> Import) - it creates DB `fertilizer_inventory`, tables and seed data.
3. Edit `config/config.php` (DB user/password, `base_url`).
4. Open `http://localhost/inventory/install.php` once -> creates admin user. Then DELETE install.php.
5. Login at `http://localhost/inventory/login.php`  ->  admin / Admin@123

## Folder map (and its Laravel equivalent later)
| Raw PHP                  | Laravel equivalent                    |
|--------------------------|---------------------------------------|
| database.sql             | database/migrations + seeders         |
| config/config.php        | .env + config/*.php                   |
| includes/db.php (PDO)    | Eloquent / DB facade                  |
| includes/auth.php        | Auth + spatie/laravel-permission      |
| includes/functions.php   | helpers, CSRF middleware, Activity log|
| modules/*.php            | Controllers + Blade/Livewire views    |
| includes/header|footer   | resources/views/layouts/app.blade.php |

## Roadmap
- Step 3: Master data (Items, Stores, Vendors, Users) CRUD
- Step 4: Stock engine (StockService) + GRN receive
- Step 5: Indent -> Approval -> Issue
- Step 6: Stock ledger + reports (stock statement, consumption, ABC)
- Step 7: Bulk raw material (tank dip / stockpile readings), stock transfer, physical verification
