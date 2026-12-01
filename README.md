# V2C LogIn – Production Attendance Management System

> **SCAN IN. WORK. SCAN OUT.**  
> Real-Time QR Attendance & Google Sheets Synchronization with GPS Geofencing.

---

## 🚀 Production Server Deployment Guide

### 1. Upload Files
Upload the contents of the `vibetrack` directory to your web server document root (or subfolder, e.g. `/public_html` or `/var/www/html`).

### 2. Configure Database
1. Create a MySQL database (e.g. `vibetrack` or your custom DB name).
2. Import the complete production database dump:
   ```bash
   mysql -u <db_user> -p <db_name> < database/v2clogin_production.sql
   ```
   *This single file creates all tables, seeds default admins, punchline comments, and loads all 1,032 historical attendance records from July through November.*
3. Set your database credentials in `config/database.php` (or set environment variables `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`).

### 3. Web Server Permissions
Ensure the web server (Apache / Nginx / PHP-FPM) has write permissions for:
- `uploads/imports/`
- `exports/`
- `assets/qr/`

On Linux/cPanel:
```bash
chmod -R 775 uploads exports assets/qr
```

### 4. Cron Job (Automated 9:00 PM Auto-Checkout)
To automatically check out members who forgot to scan out, add this cron job running daily at 9:00 PM (IST):
```bash
0 21 * * * php /path/to/vibetrack/api/auto-checkout.php > /dev/null 2>&1
```
*(Or call `https://yourdomain.com/api/auto-checkout.php` via an uptime monitor or cPanel Cron)*.

---

## 📊 Google Sheets Real-Time Sync (Option 3)
1. In your Google Sheet, open **Extensions &rarr; Apps Script**.
2. Paste the multi-month webhook code from `includes/GoogleSheetsSync.php`.
3. Deploy as **Web App** with:
   - **Execute as:** `Me`
   - **Who has access:** `Anyone`
4. In V2C LogIn Admin &rarr; **Attendance Settings**, turn ON the sync toggle and paste your Web App URL.
5. All future check-ins and check-outs will automatically push to their respective monthly tabs (`November 2026`, `December 2026`, etc.).

---

## 🔒 Security & Best Practices
- `.htaccess` files protect `uploads/`, `exports/`, and `database/` from direct public downloads.
- CSRF tokens protect all state-changing actions.
- Passwords use secure `bcrypt` hashing with salt cost 12.
- Anti-duplicate scan lock prevents double-scanning within 60 seconds.
