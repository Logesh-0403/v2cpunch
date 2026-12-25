# V2C Punch Attendance System – Production Server Deployment Guide

This guide covers deploying V2C Punch to any production web server (cPanel, Ubuntu/Debian VPS, Apache, Nginx, or Cloud Hosting).

---

## 1. Server Requirements

- **Web Server**: Apache 2.4+ (with `mod_rewrite`, `mod_headers`, `mod_deflate`) or Nginx
- **PHP Version**: PHP 8.0, 8.1, 8.2, or 8.3
- **PHP Extensions**:
  - `pdo_mysql`
  - `mbstring`
  - `gd` (for QR codes and image generation)
  - `zip` & `xml` (for Excel imports and exports)
  - `curl`
  - `json`
- **Database**: MySQL 5.7+ or MariaDB 10.3+

---

## 2. Step-by-Step Deployment Instructions

### Step 1: Upload Files
1. Upload the contents of the `vibetrack` folder to your server's document root (e.g. `/public_html/` or `/var/www/html/attendance/`).
2. Ensure hidden files like `.htaccess` are uploaded.

### Step 2: Create Database & Import Schema
1. In your hosting panel (e.g. cPanel MySQL Databases or phpMyAdmin), create a new database (e.g. `u123456_vibetrack`).
2. Create a database user with full privileges to the database.
3. Import the database dump:
   - File: `database/v2clogin_production.sql` or `database/vibetrack.sql` (and any needed SQL files in `database/migrations/`).

### Step 3: Configure Environment (.env)
1. In the application root on your server, copy `.env.example` to `.env`:
   ```bash
   cp .env.example .env
   ```
2. Open `.env` and fill in your database credentials and production URL:
   ```ini
   APP_NAME="V2C Punch"
   APP_ENV=production
   APP_URL=https://punch.yourdomain.com

   DB_HOST=localhost
   DB_PORT=3306
   DB_NAME=u123456_vibetrack
   DB_USER=u123456_admin
   DB_PASS=YourStrongDbPasswordHere
   ```
3. *Note*: `config/database.php` automatically loads `.env`. You don't need to modify any PHP files.

### Step 4: Folder Permissions
Ensure the following directories exist and have write permissions (`775` or `755`):
- `uploads/`
- `uploads/imports/`
- `exports/`
- `assets/qr/`
- `logs/`

On Linux:
```bash
chmod -R 775 uploads exports assets/qr logs
```

### Step 5: Test & Verify
1. Open your production URL: `https://punch.yourdomain.com/`
2. You will see the Login page.
3. Login with your Admin credentials.
4. Visit **Attendance Calendar** under Main Menu:
   - Check that past days where members attended show **Green dots** (`Present`).
   - Check that days where everyone was absent (including past Sundays) show **Red dots** (`Holiday`).
   - Click any date to test the popup modal with Present and Absent member counts.

---

## 3. Server Ready Checklist

- [x] Sunday is not a mandatory holiday (Sundays where members work show Present; Sundays where all are absent show Holiday with red dot).
- [x] If everyone is absent on a past date, marked as Holiday with Red dot.
- [x] Zero hardcoded absolute paths (works across Windows, Linux, and macOS).
- [x] Automatic HTTPS and domain-root or subfolder base URL detection (`config/app.php`).
- [x] Secure `.htaccess` blocking direct access to `.env`, `config/`, `database/`, and sensitive files.
- [x] `.env` support for seamless zero-code credential management.
- [x] Unified KPI card theme throughout all Admin and Member pages.
