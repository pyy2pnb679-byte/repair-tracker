# MZ Computer Solutions — Repair Job Tracker

Repair job tracker for **MZ Computer Solutions** staff to register, track, update via WhatsApp, and print A5/A4 repair jobsheets.

This repository includes **two** ready-to-use versions:

1. **Local Windows app (`app.py` + `start.bat`)** — Runs offline on one shop PC using Python + SQLite.
2. **InfinityFree online version (`site/` + `sql/schema.sql`)** — PHP + MySQL app with **staff login**, protected image uploads, and automatic GitHub Actions FTPS deployment.

## Files

| Path | What it is |
|---|---|
| `README.md` | Project overview, local startup, and InfinityFree deployment guide |
| `requirement.md` | What we need, what we do not need, and why |
| `AGENTS.md` | Rules the AI agent must follow |
| `app.py`, `start.bat`, `static/` | Local Python + SQLite version |
| `site/` | InfinityFree PHP + MySQL version (only this folder is uploaded) |
| `sql/schema.sql` | MySQL database schema for InfinityFree phpMyAdmin |
| `.github/workflows/deploy.yml` | Automatic FTPS deploy to InfinityFree on every push to `main` |

## Features

- **Customer & device lookup:** Auto-fills existing client name (by phone number) and device model (by serial number), shows past repair jobs, and starts every new job as `Registered`.
- **WhatsApp links:** One-click **WhatsApp Web** and **WhatsApp Desktop** links with ready-made status and 1-week follow-up messages using country code `+60` (editable in Shop Settings).
- **Accessories & intake details:** Checkboxes for bag, adapter/charger, power cord, dongle, mouse, and other accessories; problem description; **visible device password**; and receiving technician. No quote/approval fields on the jobsheet.
- **Statuses & timestamps:** `Registered`, `Working`, `Waiting for Approval`, `Ready`, `Done`, `Cancelled`, and `Disposal`, with automatic timestamps, a **Customer Updated** timestamp button, and an automatic **1-week follow-up reminder** 7 days after `Done`.
- **Digital shop signature/stamp & printing:** Upload shop signature and stamp images under **Shop Settings**; the client section stays blank for manual signing/stamping on paper. Prints cleanly on **A5** by default and also supports **A4**, **Letter**, and **Statement** on ink-tank / DeskJet printers.
- **Required remarks printed on every jobsheet:**
  1. No refund after payment is completed.
  2. Completed devices are kept in the shop for up to 3 months only.
- **Staff login (InfinityFree version):** Secure session login (`password_hash`) with CSRF protection, admin-only staff account creation & password resets, and protected signature/stamp image serving.

## Option A — Run Locally on Windows

1. Double-click **`start.bat`** (or run `py app.py` inside this folder).
2. Your browser will open **`http://127.0.0.1:8000`** automatically.
3. Open **Shop Settings** to fill in shop contact details and upload your signature and stamp images.
4. Keep the black command window open while using the app. Press `Ctrl+C` or close it to stop.

## Option B — Deploy to InfinityFree (PHP + MySQL)

1. **Create a MySQL database in InfinityFree:**
   - Open your InfinityFree control panel → **MySQL Databases** → create a database (for example, `repair_tracker`).
   - Note down the **MySQL Hostname**, **Database Name**, **Username**, and **Password** (keep them private — never paste them in chat or files).
   - Open **phpMyAdmin** for that database and import **`sql/schema.sql`** (the app can also create missing tables automatically on first run).

2. **Add GitHub Repository Secrets:**
   - On GitHub, open your repo → **Settings → Secrets and variables → Actions → New repository secret**.
   - Add these 7 secrets:
     - `FTP_USERNAME` — from **FTP Details** in InfinityFree (starts with `if0_`)
     - `FTP_PASSWORD` — from the same **FTP Details** page
     - `DB_HOST` — MySQL Hostname (e.g. `sqlXXX.infinityfree.com`)
     - `DB_NAME` — full MySQL Database Name
     - `DB_USER` — MySQL Username
     - `DB_PASS` — MySQL Password
     - `SETUP_KEY` — any strong one-time secret phrase you choose (used once to create your first admin login)
   - *(Optional)* If you use a custom domain on InfinityFree, add a repository **variable** named `FTP_DIR` (e.g. `/yourdomain.com/htdocs/`).

3. **Run the GitHub Actions deployment:**
   - Open the **Actions** tab on GitHub → select **Deploy repair tracker to InfinityFree** → click **Run workflow** (it also runs automatically on every push to `main`).
   - Wait until the workflow turns green. It checks PHP syntax, generates `site/config.php` from your secrets, and uploads `site/` over strict FTPS (without overwriting already-uploaded shop signature/stamp images).

4. **Create your first Admin login:**
   - Visit your InfinityFree website URL in your browser. It opens **`setup.php`** automatically.
   - Enter your `SETUP_KEY` and create your first admin account.
   - Once created, `setup.php` locks itself permanently. You can add more technician/staff logins inside **Shop Settings**.

> **Important reminder:** Never put secrets or passwords in files or chats. During training, use **made-up test data only** (no real customer names, phone numbers, or device passwords).
