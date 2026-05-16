# PanipOne — Barangay Panipuan Information System

A modern, secure, mobile-friendly PHP/MySQL information system for **Barangay
Panipuan**.  It supports residents, secretaries, kagawads, the barangay
captain, tanod, and a system administrator — each with a dedicated dashboard
and permissions.

Built with **PHP 8 · MySQL/MariaDB · Tailwind CSS (CDN) · vanilla JavaScript**
and designed to run as-is on **XAMPP localhost**.

---

## 1. Quick start (XAMPP)

### 1.1 Place the project in `htdocs`

Copy this folder into your XAMPP installation, e.g.:

```
C:\xampp\htdocs\panipone_v1\
```

### 1.2 Start XAMPP

In XAMPP Control Panel, start **Apache** and **MySQL**.

### 1.3 Create the database

1. Open <http://localhost/phpmyadmin>
2. Click **Import** in the top menu.
3. Choose the file `database/panipone.sql` and click **Go**.

This creates the `panipone` database and all tables.

> **Already imported an earlier version?** Run
> `database/migrate_v2_messaging.sql` in phpMyAdmin to add the new
> `messages`, `directory_reviews` tables and the `users.bio` column.

### 1.4 Configure database credentials (optional)

The defaults in `config/database.php` work with stock XAMPP:

```php
const DB_HOST = '127.0.0.1';
const DB_PORT = 3306;
const DB_NAME = 'panipone';
const DB_USER = 'root';
const DB_PASS = '';
```

Update them if your MySQL `root` user has a password.

### 1.5 Finalise the admin password

Visit **once**:

```
http://localhost/panipone_v1/setup.php
```

This (re)hashes the default administrator password using your local PHP
installation, then displays the login credentials.
**Delete `setup.php` after running it** for production.

### 1.6 Open the app

```
http://localhost/panipone_v1/
```

Default credentials:

| Role  | Username | Password   |
|-------|----------|------------|
| Admin | `admin`  | `admin123` |

Residents register themselves through the **Register** page.  All other
roles (Secretary, Kagawad, Captain, Tanod) are created by the admin from
**Manage Users**.

---

## 2. Project structure

```
panipone_v1/
├── README.md                  ← this file
├── setup.php                  ← one-time admin-password helper
├── index.php                  ← public landing page
├── login.php                  ← login
├── register.php               ← resident self-registration
├── logout.php
├── dashboard.php              ← role-aware dashboard
├── announcements.php          ← list / post / delete announcements
├── directory.php              ← LinkedIn-style local directory
├── business.php               ← business listings
├── documents.php              ← document requests (request + manage)
├── incidents.php              ← Tanod incident reports + review
├── users.php                  ← admin user management
├── analytics.php              ← captain / admin analytics
├── messages.php               ← direct messages / inquiries
├── view_user.php              ← public profile + ratings + reviews
├── profile.php                ← edit own profile + change password
├── notifications.php          ← in-app notifications
│
├── config/
│   ├── config.php             ← app constants & session bootstrap
│   ├── database.php           ← PDO connection
│   └── .htaccess              ← denies direct web access
├── includes/
│   ├── auth.php               ← login / role guards
│   ├── functions.php          ← e(), url(), csrf, upload, etc.
│   ├── header.php             ← page wrapper (public + dashboard)
│   ├── sidebar.php            ← role-aware sidebar nav
│   ├── footer.php
│   └── .htaccess
├── assets/
│   ├── css/custom.css
│   └── js/app.js
├── database/
│   ├── panipone.sql           ← schema + seed admin
│   └── .htaccess
└── uploads/                   ← user-uploaded files
    ├── announcements/
    ├── business/
    ├── directory/
    ├── documents/             ← valid IDs / proof of residency
    ├── incidents/
    ├── profiles/
    └── .htaccess              ← blocks PHP execution
```

---

## 3. Roles & permissions

| Role                  | Self-register | Documents       | Announcements   | Directory / Business | Incident Reports               | Manage Users | Analytics |
|-----------------------|---------------|-----------------|-----------------|----------------------|--------------------------------|--------------|-----------|
| **Resident**          | ✅            | Request + track | View            | Post own             | —                              | —            | —         |
| **Secretary**         | ❌ (admin)    | Approve/Decline | View            | View                 | —                              | —            | —         |
| **Kagawad**           | ❌            | —               | Post + view     | View                 | Review incoming reports        | —            | —         |
| **Captain**           | ❌            | —               | Post + Pin      | View                 | View                           | —            | ✅        |
| **Tanod**             | ❌            | —               | View            | View                 | Submit reports with photos     | —            | —         |
| **Admin**             | (seeded)      | Full            | Full            | Full                 | Full                           | ✅           | ✅        |

---

## 4. Features at a glance

- 🎨 **Professional blue-themed UI** built with Tailwind (CDN) + Lucide icons.
- 📱 **Fully responsive** — sidebar collapses to a slide-over on mobile.
- 🔐 **Secure authentication**
  - PHP `password_hash()` / `password_verify()` (bcrypt by default)
  - Session-based login with `session_regenerate_id()`
  - CSRF tokens on every form
  - Role-aware access control (`require_login`, `require_role`)
- 🗄️ **MySQL via PDO prepared statements** — no SQL injection vectors.
- 📤 **Hardened file uploads**
  - Extension whitelisting (jpg / png / pdf / webp)
  - 5 MB max per file
  - Randomised filenames in dedicated subfolders
  - `.htaccess` blocks PHP execution inside `uploads/`
- 🔔 **In-app notifications** — request-status updates, new reports, welcome
  messages, etc.
- 📊 **Analytics dashboard** with monthly trends and role distribution
  (zero-dependency CSS bar charts).
- 🔍 **Search & filter** on every list page (announcements, directory,
  businesses, documents, incidents, users).
- 💬 **Direct messaging & inquiries** — residents can contact service
  providers, send inquiries, or follow up on requests from inside the
  portal. Threaded replies are supported.
- ⭐ **Public profiles + ratings** — each user has a profile page
  (`view_user.php?id=N`) that lists their directory posts, businesses,
  and community ratings (1–5 stars + comment).
- 🧱 **Reusable components** — header / sidebar / footer partials, shared
  helper functions, consistent badge & button styling.

---

## 5. Default content

The bundled SQL only seeds the **admin** account.  Once you log in, you can:

1. Create accounts for the Secretary, Kagawad(s), Captain, and Tanod(s)
   from **Manage Users**.
2. Encourage residents to **Register** from the landing page.
3. Post your first announcement and start accepting document requests.

---

## 6. Customisation tips

- **Change branding** — edit the brand color palette in
  `includes/header.php` (Tailwind `tailwind.config.theme.extend.colors.brand`)
  and the SVG favicon in the same file.
- **Add document types** — edit the `$documentTypes` array near the top of
  `documents.php`.
- **Change upload size limits** — edit `MAX_UPLOAD_BYTES` in
  `config/config.php` (and your `php.ini` `upload_max_filesize` if needed).
- **Deploy outside XAMPP** — point your virtual host at the project root and
  ensure `uploads/` is writable by the web-server user.

---

## 7. Troubleshooting

| Problem                                       | Fix                                                                                   |
|-----------------------------------------------|----------------------------------------------------------------------------------------|
| "Database connection failed"                  | Start MySQL in XAMPP; verify credentials in `config/database.php`.                     |
| Login keeps failing for `admin / admin123`    | Visit `http://localhost/panipone_v1/setup.php` once to re-hash the admin password.    |
| "Permission denied" when uploading            | On Linux/macOS: `chmod -R 775 uploads/` and ensure ownership matches the Apache user. |
| Sidebar links 404 in a custom XAMPP subfolder | `BASE_URL` is derived automatically — just keep `config/`, `includes/` and the PHP files in the same project root. |

---

## 8. License

This project is provided as-is for educational and barangay-level
deployments.  You are free to adapt and extend it for your community.
