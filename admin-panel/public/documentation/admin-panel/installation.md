# Installation — Admin Panel (Laravel)

This guide walks you through the process of setting up the Laravel Admin Panel on your local machine. Follow these steps carefully to ensure a proper installation.

## 1) What you'll need

- A computer with internet access
- Basic knowledge of command line operations
- The project's source code (from CodeCanyon)

## 2) Install PHP and Composer

The Admin Panel requires **PHP 8.2 or newer**.

Steps (Windows):

1. **Install PHP:**
   - Download PHP for Windows from https://windows.php.net/download
   - Choose the latest PHP 8.2.x (or newer) Thread Safe version
   - Extract the ZIP to `C:\php`
   - Add PHP to your system's PATH:
     - Open System Properties → Advanced → Environment Variables
     - Under System Variables, find PATH and click Edit
     - Add `C:\php` as a new entry
     - Click OK to save
   - Open `php.ini` and enable the extensions Laravel needs: `bcmath`, `ctype`, `curl`, `fileinfo`, `json`, `mbstring`, `openssl`, `pdo_mysql` (or `pdo_sqlite`), `tokenizer`, `xml`.

2. **Install Composer:**
   - Download the Composer installer from https://getcomposer.org/download/
   - Run the installer and follow the prompts, selecting the PHP you just installed
   - Verify installation by opening a new PowerShell window and typing:

```cmd
php -v
composer -v
```

## 3) Install Node.js

The Admin Panel's UI assets are built with **Vite**, so you'll also need Node.js:

```cmd
node -v
npm -v
```

If these aren't recognized, install Node.js LTS from [nodejs.org](https://nodejs.org/en/download).

## 4) Choose a database

The Admin Panel works with either **SQLite** (simplest for local development, no server to install) or **MySQL** (recommended for production). Pick one:

- **SQLite** — nothing to install; you'll just create an empty database file (step 6).
- **MySQL** — download and install [MySQL Installer](https://dev.mysql.com/downloads/installer/) (Server only), and remember the root password you set.

## 5) Get the project files and install dependencies

1. Locate the `admin-panel` folder from your CodeCanyon download and open it in VS Code.
2. Install PHP and JavaScript dependencies:

```cmd
composer install
npm install
```

## 6) Configure the environment

1. Copy `.env.example` to `.env` and generate an application key:

```cmd
copy .env.example .env
php artisan key:generate
```

2. Open `.env` and set your database connection. For SQLite (the default):

```env
DB_CONNECTION=sqlite
```

Then create the empty database file:

```cmd
type nul > database\database.sqlite
```

For MySQL instead, create an empty database first, then set:

```env
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=root
DB_PASSWORD=your_password
```

## 7) Start the server and complete setup in the browser

1. Start the Laravel dev server and, in a separate terminal, the Vite dev server:

```cmd
php artisan serve
```

```cmd
npm run dev
```

2. Open **http://localhost:8000** in your browser. On a fresh install (no `storage/app/installed.lock` yet), you're redirected to the built-in **installer wizard**, which walks through four steps:

   - **Requirements** — confirms your PHP version and required extensions are OK, and that `storage/` and `bootstrap/cache/` are writable.
   - **License** — enter your CodeCanyon **Purchase Code**, which is verified with Hyperdash's activation server.
   - **Database** — enter your **App URL** and database host/port/name/username/password. The installer runs the migrations and seeds the default accounts for you — no manual `artisan migrate` needed.
   - **Finish** — confirms installation is complete. The installer created starter accounts (see the table below); **sign in and change every password immediately**.

3. Click **Continue to Login** and sign in with a starter account:

   | Role | Email | Password |
   | --- | --- | --- |
   | Super Admin | `superadmin@example.com` | `password` |
   | Admin | `admin@example.com` | `password` |
   | Store Owner | `owner@example.com` | `password` |
   | Delivery Driver | `driver@example.com` | `password` |
   | Customer | `customer@example.com` | `password` |

> **Important — security:** these starter passwords are public knowledge. Right after your first sign-in open **User Management**, change the password of every account you keep (or delete the ones you do not need) **before** you point a real domain at the site.

> **Purchase code:** the installer will not go past the **License** step until your CodeCanyon purchase code has been accepted by the activation server, and it cannot be skipped by typing a later step's address. Without internet access to the activation server the installation stops at that step.

## 8) Configure Customer Web Connection

The Customer Web is a separate static site (see [Customer Web](../customer-web/introduction.md)). It only needs your Admin Panel API address, set in its `.env` **before you build it**:

```env
VITE_ADMIN_API_URL=http://localhost:8000/api
```

For a live site use your public HTTPS address, for example `https://admin.your-domain.com/api`. The storefront and the Admin Panel can run on different domains.

## 9) Troubleshooting

- If PHP is not recognized, verify it's in your PATH.
- For database connection errors, check your MySQL service is running (if you chose MySQL), or that `database/database.sqlite` exists (if you chose SQLite).
- If the installer won't let you past **Requirements**, run `php -m` to confirm the required extensions are enabled in `php.ini`, then restart `php artisan serve`.
- For permission issues in storage or cache:
  ```cmd
  php artisan cache:clear
  php artisan config:clear
  ```
- For composer memory issues, try:
  ```cmd
  php -d memory_limit=-1 composer install
  ```
- If you need to redo the installer (e.g. on a fresh clone), delete `storage/app/installed.lock` — the next visit to the site will show the wizard again. Don't do this on a live production instance.

Once installed, proceed to the [Overview](./overview.md) guide for a step-by-step tour of the Admin Panel.

## 10) Turn on the scheduler (cron) on your live server

Several features run on a schedule: payout generation, prescription expiry, **driver vehicle-document expiry**, order reminders and more. On a production server add **one** cron entry that runs the Laravel scheduler every minute (replace the path with your Admin Panel folder):

```cron
* * * * * cd /path/to/admin-panel && php artisan schedule:run >> /dev/null 2>&1
```

In cPanel use **Cron Jobs → Standard**, set every field to `*` and paste the command. In **Admin Panel → System → Cron Jobs** you can see which scheduled tasks exist and whether they have run recently. If the scheduler is not running, those features silently stop.

![Cron Jobs](../images/admin/system-cron-jobs.png)
