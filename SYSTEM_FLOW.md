# VibeTrack – System Flow & Architecture Documentation

## 1. Project Overview & Workflow Concept

**VibeTrack** is a modern, responsive freelancing team attendance management system built with **PHP 8.3+**, **MySQL (MariaDB)**, **Bootstrap 5**, **Chart.js**, and **Lucide Icons**.

The core operational paradigm is:
```
SCAN IN ───► WORK ───► SCAN OUT
```

---

## 2. High-Level System Architecture

```mermaid
flowchart TD
    subgraph AdminRole ["Administrator (Laptop / Office Tablet)"]
        A1["admin/qr-management.php"] -->|Generates Rotating QR Token| A2["QR Display Screen\n(Valid 1:00 PM – 6:00 PM IST)"]
        A3["admin/corrections.php"] -->|Approves / Rejects| A4["Early Scan Approvals"]
        A5["admin/dashboard.php"] -->|Monitors Real-Time| A6["Live Attendance Counters & Working Members"]
    end

    subgraph MemberRole ["Member (Mobile Phone / Laptop)"]
        M1["member/dashboard.php"] -->|Opens Camera Scanner| M2["member/scan.php"]
        M2 -->|Scans QR Display| M3["api/qr-validate.php"]
    end

    subgraph BackendEngine ["Attendance Calculation Engine"]
        M3 --> G1{"GPS Geofencing Active?"}
        G1 -->|Yes, outside radius| G2["Reject Attendance\nShow distance\nOffer Location Exception Request"]
        G1 -->|Yes, inside radius OR Disabled| E1{"What time is it in Asia/Kolkata?"}
        
        E1 -->|Before 1:00 PM IST\n(Early Scan)| E2["Create pending 'early_check_in' request\nRecord exact scan timestamp & GPS distance\nNotify Admin for approval"]
        
        E1 -->|1:00 PM – 6:00 PM IST\n(Standard Afternoon Window)| E3{"Does member have an\nopen session today?"}
        
        E1 -->|After 6:00 PM IST\n(Window Closed)| E4["Check-in closed for today\n(Check-out still allowed)"]
        
        E3 -->|NO open session| E5["CHECK-IN SUCCESSFUL\n1. Insert attendance record (GPS verified)\n2. Determine Category (On-Time / Late)\n3. Pick Random Funny Comment\n4. Display Confirmation Modal"]
        
        E3 -->|YES open session| E6["CHECK-OUT SUCCESSFUL\n1. Update check_out_at timestamp (GPS verified)\n2. Calculate exact working duration\n3. Display Total Session Time"]
        
        E2 -.->|Approve| E5
        G2 -.->|Admin Approves Exception| E5
    end
```

---

## 3. Detailed Operational Steps

### A. Member Daily Flow

```
1. Open App ──► 2. Click Scan QR ──► 3. Point Camera ──► 4. Automatic Recognition
```

1. **Authentication & Session Persistence**:
   - Member logs in at `http://localhost/vibetrack/login.php` using their unique **Member ID** (e.g., `V2C001`) or email.
   - A secure 30-day persistent authentication token is stored, eliminating daily login hassles.

2. **Opening Camera Scanner**:
   - On [`member/dashboard.php`](file:///c:/xampp/htdocs/vibetrack/member/dashboard.php), the primary action is the **Scan QR** button.
   - Clicking it opens [`member/scan.php`](file:///c:/xampp/htdocs/vibetrack/member/scan.php), which initializes the camera using `html5-qrcode`.

3. **Scanning the Displayed QR Code**:
   - The scanner captures the encrypted token and sends it to `api/qr-validate.php` along with the member's session identity.
   - **Case 1: Early Scan (Before 1:00 PM IST)**:
     - The engine detects the scan is before the 1:00 PM afternoon attendance window.
     - Automatically creates a pending request in `correction_requests` (`request_type = 'early_check_in'`).
     - Scanner shows an amber alert modal: *"Early scan recorded at 11:45 AM. Attendance QR opens at 1:00 PM. An approval request has been sent to the Admin."*
     - If scanned again while pending, alerts the member that review is already in progress.
   - **Case 2: Standard Check-In (1:00 PM – 6:00 PM IST)**:
     - The server validates that the member has no open session today.
     - Creates a new record in `attendance` with `check_in_at = UTC_TIMESTAMP()`.
     - Categorizes check-in time:
       - **On-Time Entry**: 1:00 PM – 1:30 PM IST
       - **Slightly Late Entry**: 1:30 PM – 2:00 PM IST
       - **Very Late Entry**: After 2:00 PM IST
     - Selects an active comment from that category avoiding consecutive repeats.
     - Displays confirmation modal with IST timestamp and the matching funny comment.
   - **Case 3: Standard Check-Out (Clocking Out)**:
     - The server detects an unclosed attendance session (`check_out_at IS NULL`).
     - Sets `check_out_at = UTC_TIMESTAMP()`.
     - Computes `duration_mins = check_out_at - check_in_at`.
     - Displays checkout modal showing total working time (e.g. `4 Hours 15 Minutes`).

---

### B. Administrator Daily Flow

```
1. Display QR ──► 2. Monitor Live Dashboard ──► 3. Approve Requests ──► 4. Export Reports
```

1. **Launching Attendance QR Code Display**:
   - Admin navigates to [`admin/qr-management.php`](file:///c:/xampp/htdocs/vibetrack/admin/qr-management.php).
   - Launches full-screen mode on a tablet, wall monitor, or office desk laptop.
   - The QR code contains time-limited tokens (rotating every 60 minutes) to prevent unauthorized photo sharing or reuse.

2. **Early Scan Alerts & 1-Click Approvals**:
   - If members scan before 1:00 PM, an alert banner appears on [`admin/dashboard.php`](file:///c:/xampp/htdocs/vibetrack/admin/dashboard.php):
     > *"Early Check-In Approvals Pending (N): Members scanned their QR code before the 1:00 PM afternoon attendance window."*
   - Clicking **Review Requests** opens [`admin/corrections.php`](file:///c:/xampp/htdocs/vibetrack/admin/corrections.php).
   - Admin filters by **Early Check-Ins**, reviews the scan timestamp, and clicks **Approve**.
   - Upon approval, the member's session is created with their scan timestamp, and they are officially clocked in.

3. **Live Dashboard Analytics**:
   - [`admin/dashboard.php`](file:///c:/xampp/htdocs/vibetrack/admin/dashboard.php) displays 6 server-rendered real-time metric cards:
     1. **Total Members**
     2. **Checked In Today**
     3. **Currently Working** (with live active list)
     4. **Checked Out**
     5. **No Attendance**
     6. **Total Team Hours Today**
   - Background AJAX refreshes counters and the 7-day attendance trend chart every 15 seconds.

4. **Check-In Funny Comments Management & Bulk Upload**:
   - Admin controls all comments via [`admin/comments.php`](file:///c:/xampp/htdocs/vibetrack/admin/comments.php).
   - Three categories: **On-Time Entry**, **Slightly Late Entry**, and **Very Late Entry** (zero default or AI-generated comments).
   - Admin can add individual comments or click **Bulk Upload** to import Excel (`.xlsx`, `.xls`) or CSV files with live SheetJS client-side preview, validation, and duplicate detection.

5. **Universal Sorting on All Name Lists**:
   - All tables throughout the application have:
     - **Interactive Column Headers**: Click any header (`th.sortable`) to sort ascending/descending with Lucide arrows.
     - **Sort by Dropdowns**: Instant selection by *Full Name (A to Z)*, *Full Name (Z to A)*, *Member ID*, *Duration*, or *Status*.
     - **Live Search Filter**: Filters records in real time as the administrator types.

6. **Flexible Hours & Reporting Engine**:
   - No rigid office shifts or penalty deductions. Multiple sessions per day are simply added together.
   - [`admin/reports.php`](file:///c:/xampp/htdocs/vibetrack/admin/reports.php) generates Daily, Weekly, Monthly, and Yearly reports with 1-click export to **Excel** (`PhpSpreadsheet`) and **PDF** (`Dompdf`).

---

## 4. Key Database Entities & Relationships

```mermaid
erDiagram
    MEMBERS ||--o{ ATTENDANCE : logs
    MEMBERS ||--o{ CORRECTION_REQUESTS : submits
    ADMINS ||--o{ QR_TOKENS : generates
    ADMINS ||--o{ COMMENTS : manages
    COMMENTS ||--o{ COMMENT_DISPLAY_LOG : tracked_in
    MEMBERS ||--o{ COMMENT_DISPLAY_LOG : views

    MEMBERS {
        int id PK
        string member_id "Unique (e.g. V2C001)"
        string full_name
        string email
        string password_hash
        string role
        boolean is_active
    }

    ATTENDANCE {
        int id PK
        int member_id FK
        date session_date
        datetime check_in_at "UTC"
        datetime check_out_at "UTC"
        int duration_mins
        int qr_token_id FK
        boolean is_corrected
    }

    CORRECTION_REQUESTS {
        int id PK
        int member_id FK
        date request_date
        datetime requested_check_in "UTC"
        datetime requested_check_out "UTC"
        string request_type "correction | early_check_in"
        enum status "pending | approved | rejected"
    }

    COMMENTS {
        int id PK
        text content
        varchar category "on_time | slightly_late | very_late"
        boolean is_active
    }
```

---

## 5. Security Architecture

1. **Server-Authoritative Time**: All check-in and check-out timestamps are recorded using server UTC time (`nowUTC()`) converted to `Asia/Kolkata` for display. Client device times are never trusted.
2. **Rotating QR Tokens**: QR codes hold transient tokens with expiration and auto-regeneration. QR codes never contain sensitive user credentials.
3. **Transaction Safety**: Attendance state changes run inside database transactions with row-level locking (`FOR UPDATE`) and duplicate-scan debounce intervals (60 seconds) to prevent double submissions.
4. **CSRF Protection**: All mutating POST/PUT requests require valid `csrf_token` validation.
