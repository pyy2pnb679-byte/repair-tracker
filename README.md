# MZ Computer Solutions — Repair Job Tracker

A simple local web app for **MZ Computer Solutions** staff to register, track, update via WhatsApp, and print repair jobsheets. All records and uploaded shop images are saved locally on this computer.

## Files

| File | What it is |
|---|---|
| `README.md` | A short introduction to the project and how to start it |
| `requirement.md` | What we need, what we do not need, and why |
| `AGENTS.md` | Rules the AI agent must follow |
| `app.py` | Local Python server and SQLite database API (no extra packages needed) |
| `start.bat` | Double-click launcher for Windows |
| `static/` | Web app interface and printable A5/A4 jobsheet layout |
| `data/` | Automatically created folder holding `repair_tracker.db` and uploaded shop images |

## Features

- **Customer & device lookup:** Auto-fills existing client name (by phone number) and device model (by serial number), shows past repair jobs, and starts every new job as `Registered`.
- **WhatsApp links:** Opens **WhatsApp Web** or **WhatsApp Desktop** with a ready-made status or 1-week follow-up message using country code `+60` (editable in Shop Settings).
- **Accessories & intake details:** Checkboxes for bag, adapter/charger, power cord, dongle, mouse, and other accessories; problem description; **visible device password**; and receiving technician. No quote/approval fields on the jobsheet.
- **Statuses & timestamps:** `Registered`, `Working`, `Waiting for Approval`, `Ready`, `Done`, `Cancelled`, and `Disposal`, with automatic timestamps, a **Customer Updated** timestamp button, and a **1-week follow-up reminder** after a job is marked `Done`.
- **Digital shop signature/stamp & printing:** Upload shop signature and stamp images under **Shop Settings**; the client section stays blank for manual signing/stamping on paper. Prints cleanly on **A5** by default and also supports **A4**, **Letter**, and **Statement** on ink-tank / DeskJet printers.
- **Required remarks printed on every jobsheet:**
  1. No refund after payment is completed.
  2. Completed devices are kept in the shop for up to 3 months only.

## How to start it

1. Double-click **`start.bat`** inside this folder (or open a terminal here and run `py app.py`).
2. Your browser will open **`http://127.0.0.1:8000`** automatically.
3. Go to **Shop Settings** first to fill in your shop address/phone and upload your shop signature and stamp images.
4. Keep the black command window open while using the app. Press `Ctrl+C` or close that window to stop it.

> **Reminder:** Use practice/test data during training. Always back up the `data/` folder regularly when using real records.
