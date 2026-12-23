"""
MZ Computer Solutions — Local Repair Job Tracker
Lightweight local web app using Python standard library + SQLite.
Runs on http://127.0.0.1:8000 (local computer only).
"""

from __future__ import annotations

import base64
import datetime as dt
import json
import mimetypes
import os
import re
import sqlite3
import sys
import threading
import urllib.parse
import webbrowser
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

BASE_DIR = Path(__file__).resolve().parent
DATA_DIR = BASE_DIR / "data"
UPLOAD_DIR = DATA_DIR / "uploads"
STATIC_DIR = BASE_DIR / "static"
DB_PATH = DATA_DIR / "repair_tracker.db"

VALID_STATUSES = [
    "Registered",
    "Working",
    "Waiting for Approval",
    "Ready",
    "Done",
    "Cancelled",
    "Disposal",
]

STATUS_TIMESTAMP_COLUMN = {
    "Registered": "registered_at",
    "Working": "working_at",
    "Waiting for Approval": "waiting_approval_at",
    "Ready": "ready_at",
    "Done": "done_at",
    "Cancelled": "cancelled_at",
    "Disposal": "disposal_at",
}

DEFAULT_SETTINGS = {
    "shop_name": "MZ Computer Solutions",
    "shop_tagline": "Sales and Services Retail Store",
    "shop_phone": "",
    "shop_address": "",
    "whatsapp_country_code": "+60",
    "default_paper_size": "A5",
    "remark_no_refund": "No refund after payment is completed.",
    "remark_storage": "Completed devices are kept in the shop for up to 3 months only.",
    "remark_extra": "",
    "shop_signature_file": "",
    "shop_stamp_file": "",
}

ALLOWED_IMAGE_TYPES = {
    "image/png": ".png",
    "image/jpeg": ".jpg",
    "image/jpg": ".jpg",
    "image/webp": ".webp",
    "image/gif": ".gif",
}

MAX_UPLOAD_BYTES = 5 * 1024 * 1024  # 5 MB
TIMESTAMP_FMT = "%Y-%m-%d %H:%M:%S"


def now_str() -> str:
    return dt.datetime.now().strftime(TIMESTAMP_FMT)


def add_days_str(ts_str: str, days: int) -> str:
    parsed = dt.datetime.strptime(ts_str, TIMESTAMP_FMT)
    return (parsed + dt.timedelta(days=days)).strftime(TIMESTAMP_FMT)


def digits_only(value: str) -> str:
    return re.sub(r"\D+", "", value or "")


def normalize_country_code(code: str) -> str:
    d = digits_only(code)
    return d if d else "60"


def normalize_phone_for_match(phone: str, country_code: str = "+60") -> str:
    """Normalize phone numbers so 012-3456789, 0123456789 and +60123456789 match."""
    d = digits_only(phone)
    cc = normalize_country_code(country_code)
    if not d:
        return ""
    if d.startswith(cc) and len(d) > len(cc) + 5:
        d = d[len(cc):]
    if d.startswith("0") and len(d) > 6:
        d = d[1:]
    return d


def format_whatsapp_phone(phone: str, country_code: str = "+60") -> str:
    """Return international digits-only phone number for wa.me / web.whatsapp / whatsapp://."""
    d = digits_only(phone)
    cc = normalize_country_code(country_code)
    if not d:
        return ""
    if d.startswith("00"):
        return d[2:]
    if d.startswith(cc) and len(d) >= len(cc) + 7:
        return d
    if d.startswith("0"):
        return cc + d[1:]
    return cc + d


def normalize_serial(serial: str) -> str:
    return re.sub(r"\s+", "", (serial or "")).upper()


def get_conn() -> sqlite3.Connection:
    DATA_DIR.mkdir(parents=True, exist_ok=True)
    UPLOAD_DIR.mkdir(parents=True, exist_ok=True)
    conn = sqlite3.connect(DB_PATH)
    conn.row_factory = sqlite3.Row
    conn.execute("PRAGMA foreign_keys = ON")
    return conn


def init_db() -> None:
    conn = get_conn()
    try:
        conn.executescript(
            """
            CREATE TABLE IF NOT EXISTS settings (
                key TEXT PRIMARY KEY,
                value TEXT NOT NULL DEFAULT ''
            );

            CREATE TABLE IF NOT EXISTS jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                job_code TEXT UNIQUE NOT NULL,
                client_name TEXT NOT NULL,
                phone TEXT NOT NULL,
                phone_norm TEXT NOT NULL,
                device_model TEXT NOT NULL,
                serial_number TEXT NOT NULL DEFAULT '',
                serial_norm TEXT NOT NULL DEFAULT '',
                accessories_json TEXT NOT NULL DEFAULT '[]',
                accessories_other TEXT NOT NULL DEFAULT '',
                problem TEXT NOT NULL,
                device_password TEXT NOT NULL DEFAULT '',
                received_by TEXT NOT NULL DEFAULT '',
                status TEXT NOT NULL DEFAULT 'Registered',
                notes TEXT NOT NULL DEFAULT '',
                registered_at TEXT NOT NULL,
                working_at TEXT,
                waiting_approval_at TEXT,
                ready_at TEXT,
                done_at TEXT,
                cancelled_at TEXT,
                disposal_at TEXT,
                customer_updated_at TEXT,
                reminder_due_at TEXT,
                reminded_at TEXT,
                updated_at TEXT NOT NULL
            );

            CREATE INDEX IF NOT EXISTS idx_jobs_phone_norm ON jobs(phone_norm);
            CREATE INDEX IF NOT EXISTS idx_jobs_serial_norm ON jobs(serial_norm);
            CREATE INDEX IF NOT EXISTS idx_jobs_status ON jobs(status);

            CREATE TABLE IF NOT EXISTS status_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                job_id INTEGER NOT NULL,
                status TEXT NOT NULL,
                note TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL,
                FOREIGN KEY (job_id) REFERENCES jobs(id)
            );

            CREATE TABLE IF NOT EXISTS update_logs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                job_id INTEGER NOT NULL,
                kind TEXT NOT NULL,
                channel TEXT NOT NULL DEFAULT '',
                note TEXT NOT NULL DEFAULT '',
                created_at TEXT NOT NULL,
                FOREIGN KEY (job_id) REFERENCES jobs(id)
            );
            """
        )
        for key, value in DEFAULT_SETTINGS.items():
            conn.execute(
                "INSERT OR IGNORE INTO settings (key, value) VALUES (?, ?)",
                (key, value),
            )
        conn.commit()
    finally:
        conn.close()


def read_settings(conn: sqlite3.Connection) -> dict:
    rows = conn.execute("SELECT key, value FROM settings").fetchall()
    result = dict(DEFAULT_SETTINGS)
    for row in rows:
        result[row["key"]] = row["value"]
    return result


def generate_job_code(conn: sqlite3.Connection) -> str:
    year = dt.datetime.now().strftime("%Y")
    prefix = f"MZ-{year}-"
    row = conn.execute(
        "SELECT job_code FROM jobs WHERE job_code LIKE ? ORDER BY id DESC LIMIT 1",
        (prefix + "%",),
    ).fetchone()
    if not row:
        seq = 1
    else:
        tail = row["job_code"].rsplit("-", 1)[-1]
        try:
            seq = int(tail) + 1
        except ValueError:
            seq = conn.execute("SELECT COUNT(*) FROM jobs").fetchone()[0] + 1
    while True:
        code = f"{prefix}{seq:04d}"
        exists = conn.execute("SELECT 1 FROM jobs WHERE job_code = ?", (code,)).fetchone()
        if not exists:
            return code
        seq += 1


def serialize_job(row: sqlite3.Row, settings: dict) -> dict:
    d = dict(row)
    try:
        accessories = json.loads(d.get("accessories_json") or "[]")
        if not isinstance(accessories, list):
            accessories = []
    except json.JSONDecodeError:
        accessories = []
    d["accessories"] = accessories
    d["whatsapp_phone"] = format_whatsapp_phone(
        d.get("phone", ""), settings.get("whatsapp_country_code", "+60")
    )

    reminder_due = d.get("reminder_due_at")
    reminded_at = d.get("reminded_at")
    is_done = d.get("status") == "Done"
    now = now_str()
    d["reminder_status"] = "none"
    if is_done and reminder_due:
        if reminded_at:
            d["reminder_status"] = "reminded"
        elif now >= reminder_due:
            d["reminder_status"] = "due"
        else:
            d["reminder_status"] = "scheduled"
    return d


def fetch_past_jobs(
    conn: sqlite3.Connection,
    settings: dict,
    phone_norm: str = "",
    serial_norm: str = "",
    exclude_id: int | None = None,
) -> list[dict]:
    clauses = []
    params: list = []
    if phone_norm:
        clauses.append("phone_norm = ?")
        params.append(phone_norm)
    if serial_norm:
        clauses.append("serial_norm = ?")
        params.append(serial_norm)
    if not clauses:
        return []
    where = "(" + " OR ".join(clauses) + ")"
    if exclude_id is not None:
        where += " AND id != ?"
        params.append(exclude_id)
    rows = conn.execute(
        f"SELECT * FROM jobs WHERE {where} ORDER BY id DESC LIMIT 20",
        params,
    ).fetchall()
    return [serialize_job(r, settings) for r in rows]


class RepairTrackerHandler(BaseHTTPRequestHandler):
    server_version = "MZRepairTracker/1.0"

    def log_message(self, format: str, *args) -> None:
        sys.stdout.write(f"[{now_str()}] {format % args}\n")
        sys.stdout.flush()

    def send_json(self, status_code: int, payload: dict | list) -> None:
        body = json.dumps(payload, ensure_ascii=False).encode("utf-8")
        self.send_response(status_code)
        self.send_header("Content-Type", "application/json; charset=utf-8")
        self.send_header("Content-Length", str(len(body)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(body)

    def send_error_json(self, status_code: int, message: str) -> None:
        self.send_json(status_code, {"error": message})

    def read_json_body(self) -> dict:
        length_str = self.headers.get("Content-Length", "0")
        try:
            length = int(length_str)
        except ValueError:
            raise ValueError("Invalid Content-Length")
        if length <= 0:
            return {}
        if length > 10 * 1024 * 1024:
            raise ValueError("Request body is too large")
        raw = self.rfile.read(length)
        data = json.loads(raw.decode("utf-8"))
        if not isinstance(data, dict):
            raise ValueError("Expected JSON object")
        return data

    def serve_static_file(self, rel_path: str) -> None:
        if rel_path in ("", "/"):
            rel_path = "index.html"
        rel_path = rel_path.lstrip("/").replace("\\", "/")
        candidate = (STATIC_DIR / rel_path).resolve()
        try:
            candidate.relative_to(STATIC_DIR.resolve())
        except ValueError:
            self.send_error_json(403, "Forbidden")
            return
        if not candidate.is_file():
            self.send_error_json(404, "File not found")
            return
        ctype, _ = mimetypes.guess_type(str(candidate))
        if not ctype:
            ctype = "application/octet-stream"
        if ctype.startswith("text/") or ctype in ("application/javascript", "application/json"):
            ctype += "; charset=utf-8"
        data = candidate.read_bytes()
        self.send_response(200)
        self.send_header("Content-Type", ctype)
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(data)

    def serve_media_file(self, filename: str) -> None:
        if not filename or "/" in filename or "\\" in filename or ".." in filename:
            self.send_error_json(400, "Invalid filename")
            return
        candidate = (UPLOAD_DIR / filename).resolve()
        try:
            candidate.relative_to(UPLOAD_DIR.resolve())
        except ValueError:
            self.send_error_json(403, "Forbidden")
            return
        if not candidate.is_file():
            self.send_error_json(404, "Image not found")
            return
        ctype, _ = mimetypes.guess_type(str(candidate))
        data = candidate.read_bytes()
        self.send_response(200)
        self.send_header("Content-Type", ctype or "application/octet-stream")
        self.send_header("Content-Length", str(len(data)))
        self.send_header("Cache-Control", "no-store")
        self.end_headers()
        self.wfile.write(data)

    def do_GET(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path
        qs = urllib.parse.parse_qs(parsed.query)

        if path.startswith("/api/media/"):
            filename = urllib.parse.unquote(path[len("/api/media/"):])
            self.serve_media_file(filename)
            return

        if path == "/api/meta":
            self.send_json(200, {"statuses": VALID_STATUSES})
            return

        if path == "/api/settings":
            conn = get_conn()
            try:
                self.send_json(200, read_settings(conn))
            finally:
                conn.close()
            return

        if path == "/api/technicians":
            conn = get_conn()
            try:
                rows = conn.execute(
                    "SELECT DISTINCT received_by FROM jobs WHERE TRIM(received_by) != '' ORDER BY received_by"
                ).fetchall()
                self.send_json(200, {"technicians": [r["received_by"] for r in rows]})
            finally:
                conn.close()
            return

        if path == "/api/lookup":
            phone = (qs.get("phone", [""])[0] or "").strip()
            serial = (qs.get("serial", [""])[0] or "").strip()
            conn = get_conn()
            try:
                settings = read_settings(conn)
                cc = settings.get("whatsapp_country_code", "+60")
                p_norm = normalize_phone_for_match(phone, cc)
                s_norm = normalize_serial(serial)

                customer_match = None
                device_match = None
                past_jobs = []

                if len(p_norm) >= 6:
                    row = conn.execute(
                        "SELECT * FROM jobs WHERE phone_norm = ? ORDER BY id DESC LIMIT 1",
                        (p_norm,),
                    ).fetchone()
                    if row:
                        customer_match = {
                            "client_name": row["client_name"],
                            "phone": row["phone"],
                            "job_count": conn.execute(
                                "SELECT COUNT(*) FROM jobs WHERE phone_norm = ?",
                                (p_norm,),
                            ).fetchone()[0],
                        }

                if len(s_norm) >= 3:
                    row = conn.execute(
                        "SELECT * FROM jobs WHERE serial_norm = ? ORDER BY id DESC LIMIT 1",
                        (s_norm,),
                    ).fetchone()
                    if row:
                        device_match = {
                            "device_model": row["device_model"],
                            "serial_number": row["serial_number"],
                            "client_name": row["client_name"],
                            "phone": row["phone"],
                            "job_count": conn.execute(
                                "SELECT COUNT(*) FROM jobs WHERE serial_norm = ?",
                                (s_norm,),
                            ).fetchone()[0],
                        }

                if (customer_match and len(p_norm) >= 6) or (device_match and len(s_norm) >= 3):
                    past_jobs = fetch_past_jobs(
                        conn,
                        settings,
                        phone_norm=p_norm if len(p_norm) >= 6 else "",
                        serial_norm=s_norm if len(s_norm) >= 3 else "",
                    )

                self.send_json(
                    200,
                    {
                        "customer_match": customer_match,
                        "device_match": device_match,
                        "past_jobs": past_jobs,
                    },
                )
            finally:
                conn.close()
            return

        if path == "/api/jobs":
            q = (qs.get("q", [""])[0] or "").strip()
            status_filter = (qs.get("status", [""])[0] or "").strip()
            reminders_only = (qs.get("reminders", [""])[0] or "").strip() == "1"

            conn = get_conn()
            try:
                settings = read_settings(conn)
                cc = settings.get("whatsapp_country_code", "+60")
                all_rows = conn.execute("SELECT * FROM jobs ORDER BY id DESC").fetchall()
                all_jobs = [serialize_job(r, settings) for r in all_rows]

                counts = {s: 0 for s in VALID_STATUSES}
                reminder_due_count = 0
                reminder_scheduled_count = 0
                for j in all_jobs:
                    if j["status"] in counts:
                        counts[j["status"]] += 1
                    if j["reminder_status"] == "due":
                        reminder_due_count += 1
                    elif j["reminder_status"] == "scheduled":
                        reminder_scheduled_count += 1

                filtered = all_jobs
                if status_filter and status_filter != "All":
                    filtered = [j for j in filtered if j["status"] == status_filter]
                if reminders_only:
                    filtered = [j for j in filtered if j["reminder_status"] in ("due", "scheduled")]
                if q:
                    ql = q.lower()
                    qp = normalize_phone_for_match(q, cc)
                    qs_norm = normalize_serial(q)
                    matched = []
                    for j in filtered:
                        if (
                            ql in j["job_code"].lower()
                            or ql in j["client_name"].lower()
                            or ql in j["phone"].lower()
                            or ql in j["device_model"].lower()
                            or ql in j["serial_number"].lower()
                            or ql in j["received_by"].lower()
                            or (qp and len(qp) >= 4 and qp in j["phone_norm"])
                            or (qs_norm and len(qs_norm) >= 3 and qs_norm in j["serial_norm"])
                        ):
                            matched.append(j)
                    filtered = matched

                self.send_json(
                    200,
                    {
                        "jobs": filtered,
                        "total_count": len(all_jobs),
                        "status_counts": counts,
                        "reminder_due_count": reminder_due_count,
                        "reminder_scheduled_count": reminder_scheduled_count,
                    },
                )
            finally:
                conn.close()
            return

        m = re.fullmatch(r"/api/jobs/(\d+)", path)
        if m:
            job_id = int(m.group(1))
            conn = get_conn()
            try:
                settings = read_settings(conn)
                row = conn.execute("SELECT * FROM jobs WHERE id = ?", (job_id,)).fetchone()
                if not row:
                    self.send_error_json(404, "Job not found")
                    return
                job = serialize_job(row, settings)
                status_logs = [
                    dict(r)
                    for r in conn.execute(
                        "SELECT * FROM status_logs WHERE job_id = ? ORDER BY id DESC",
                        (job_id,),
                    ).fetchall()
                ]
                update_logs = [
                    dict(r)
                    for r in conn.execute(
                        "SELECT * FROM update_logs WHERE job_id = ? ORDER BY id DESC",
                        (job_id,),
                    ).fetchall()
                ]
                past_jobs = fetch_past_jobs(
                    conn,
                    settings,
                    phone_norm=job["phone_norm"],
                    serial_norm=job["serial_norm"],
                    exclude_id=job_id,
                )
                self.send_json(
                    200,
                    {
                        "job": job,
                        "status_logs": status_logs,
                        "update_logs": update_logs,
                        "past_jobs": past_jobs,
                    },
                )
            finally:
                conn.close()
            return

        if path.startswith("/api/"):
            self.send_error_json(404, "API endpoint not found")
            return

        self.serve_static_file(path)

    def do_POST(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path

        try:
            body = self.read_json_body()
        except (ValueError, json.JSONDecodeError) as exc:
            self.send_error_json(400, str(exc))
            return

        if path == "/api/settings/upload":
            kind = (body.get("kind") or "").strip()
            data_url = (body.get("data_url") or "").strip()
            if kind not in ("signature", "stamp"):
                self.send_error_json(400, "Invalid image kind. Expected signature or stamp.")
                return
            match = re.match(r"^data:([^;]+);base64,(.+)$", data_url, flags=re.DOTALL)
            if not match:
                self.send_error_json(400, "Invalid image data.")
                return
            mime_type = match.group(1).strip().lower()
            ext = ALLOWED_IMAGE_TYPES.get(mime_type)
            if not ext:
                self.send_error_json(400, "Supported image formats: PNG, JPG, WebP, GIF.")
                return
            try:
                raw_bytes = base64.b64decode(match.group(2), validate=True)
            except Exception:
                self.send_error_json(400, "Could not decode image data.")
                return
            if len(raw_bytes) == 0 or len(raw_bytes) > MAX_UPLOAD_BYTES:
                self.send_error_json(400, "Image must be smaller than 5 MB.")
                return

            # Unique timestamped filename so browser never shows a stale cached copy
            stamp_token = dt.datetime.now().strftime("%Y%m%d%H%M%S%f")
            filename = f"shop_{kind}_{stamp_token}{ext}"
            target = UPLOAD_DIR / filename
            target.write_bytes(raw_bytes)

            setting_key = f"shop_{kind}_file"
            conn = get_conn()
            try:
                conn.execute(
                    "INSERT INTO settings (key, value) VALUES (?, ?) "
                    "ON CONFLICT(key) DO UPDATE SET value = excluded.value",
                    (setting_key, filename),
                )
                conn.commit()
                self.send_json(200, {"filename": filename, "settings": read_settings(conn)})
            finally:
                conn.close()
            return

        if path == "/api/settings/clear-image":
            kind = (body.get("kind") or "").strip()
            if kind not in ("signature", "stamp"):
                self.send_error_json(400, "Invalid image kind.")
                return
            setting_key = f"shop_{kind}_file"
            conn = get_conn()
            try:
                conn.execute(
                    "INSERT INTO settings (key, value) VALUES (?, '') "
                    "ON CONFLICT(key) DO UPDATE SET value = ''",
                    (setting_key,),
                )
                conn.commit()
                self.send_json(200, {"settings": read_settings(conn)})
            finally:
                conn.close()
            return

        if path == "/api/jobs":
            client_name = (body.get("client_name") or "").strip()
            phone = (body.get("phone") or "").strip()
            device_model = (body.get("device_model") or "").strip()
            serial_number = (body.get("serial_number") or "").strip()
            accessories = body.get("accessories") or []
            if not isinstance(accessories, list):
                accessories = []
            accessories = [str(a).strip() for a in accessories if str(a).strip()]
            accessories_other = (body.get("accessories_other") or "").strip()
            problem = (body.get("problem") or "").strip()
            device_password = str(body.get("device_password") or "")
            received_by = (body.get("received_by") or "").strip()
            notes = (body.get("notes") or "").strip()

            if not client_name:
                self.send_error_json(400, "Client name is required.")
                return
            if not phone or len(digits_only(phone)) < 6:
                self.send_error_json(400, "Please enter a valid phone number.")
                return
            if not device_model:
                self.send_error_json(400, "Device model is required.")
                return
            if not problem:
                self.send_error_json(400, "Problem description is required.")
                return

            conn = get_conn()
            try:
                settings = read_settings(conn)
                cc = settings.get("whatsapp_country_code", "+60")
                job_code = generate_job_code(conn)
                ts = now_str()
                cur = conn.execute(
                    """
                    INSERT INTO jobs (
                        job_code, client_name, phone, phone_norm,
                        device_model, serial_number, serial_norm,
                        accessories_json, accessories_other,
                        problem, device_password, received_by,
                        status, notes, registered_at, updated_at
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'Registered', ?, ?, ?)
                    """,
                    (
                        job_code,
                        client_name,
                        phone,
                        normalize_phone_for_match(phone, cc),
                        device_model,
                        serial_number,
                        normalize_serial(serial_number),
                        json.dumps(accessories, ensure_ascii=False),
                        accessories_other,
                        problem,
                        device_password,
                        received_by,
                        notes,
                        ts,
                        ts,
                    ),
                )
                job_id = cur.lastrowid
                conn.execute(
                    "INSERT INTO status_logs (job_id, status, note, created_at) VALUES (?, 'Registered', 'Job registered', ?)",
                    (job_id, ts),
                )
                conn.commit()
                row = conn.execute("SELECT * FROM jobs WHERE id = ?", (job_id,)).fetchone()
                self.send_json(201, {"job": serialize_job(row, settings)})
            finally:
                conn.close()
            return

        m_update = re.fullmatch(r"/api/jobs/(\d+)/customer-update", path)
        if m_update:
            job_id = int(m_update.group(1))
            channel = (body.get("channel") or "Manual").strip()
            note = (body.get("note") or "").strip()
            conn = get_conn()
            try:
                settings = read_settings(conn)
                row = conn.execute("SELECT * FROM jobs WHERE id = ?", (job_id,)).fetchone()
                if not row:
                    self.send_error_json(404, "Job not found")
                    return
                ts = now_str()
                conn.execute(
                    "UPDATE jobs SET customer_updated_at = ?, updated_at = ? WHERE id = ?",
                    (ts, ts, job_id),
                )
                conn.execute(
                    "INSERT INTO update_logs (job_id, kind, channel, note, created_at) VALUES (?, 'customer_update', ?, ?, ?)",
                    (job_id, channel, note or "Customer updated on job status", ts),
                )
                conn.commit()
                row = conn.execute("SELECT * FROM jobs WHERE id = ?", (job_id,)).fetchone()
                self.send_json(200, {"job": serialize_job(row, settings)})
            finally:
                conn.close()
            return

        m_remind = re.fullmatch(r"/api/jobs/(\d+)/mark-reminded", path)
        if m_remind:
            job_id = int(m_remind.group(1))
            channel = (body.get("channel") or "WhatsApp").strip()
            note = (body.get("note") or "").strip()
            conn = get_conn()
            try:
                settings = read_settings(conn)
                row = conn.execute("SELECT * FROM jobs WHERE id = ?", (job_id,)).fetchone()
                if not row:
                    self.send_error_json(404, "Job not found")
                    return
                ts = now_str()
                conn.execute(
                    "UPDATE jobs SET reminded_at = ?, customer_updated_at = ?, updated_at = ? WHERE id = ?",
                    (ts, ts, ts, job_id),
                )
                conn.execute(
                    "INSERT INTO update_logs (job_id, kind, channel, note, created_at) VALUES (?, 'reminder', ?, ?, ?)",
                    (job_id, channel, note or "1-week follow-up reminder sent to customer", ts),
                )
                conn.commit()
                row = conn.execute("SELECT * FROM jobs WHERE id = ?", (job_id,)).fetchone()
                self.send_json(200, {"job": serialize_job(row, settings)})
            finally:
                conn.close()
            return

        self.send_error_json(404, "API endpoint not found")

    def do_PUT(self) -> None:
        parsed = urllib.parse.urlparse(self.path)
        path = parsed.path

        try:
            body = self.read_json_body()
        except (ValueError, json.JSONDecodeError) as exc:
            self.send_error_json(400, str(exc))
            return

        if path == "/api/settings":
            allowed_text_keys = [
                "shop_name",
                "shop_tagline",
                "shop_phone",
                "shop_address",
                "whatsapp_country_code",
                "default_paper_size",
                "remark_no_refund",
                "remark_storage",
                "remark_extra",
            ]
            conn = get_conn()
            try:
                for key in allowed_text_keys:
                    if key in body:
                        val = str(body[key] or "").strip()
                        if key == "whatsapp_country_code":
                            cc_digits = digits_only(val)
                            val = f"+{cc_digits}" if cc_digits else "+60"
                        if key == "default_paper_size" and val not in ("A5", "A4", "Letter", "Statement"):
                            val = "A5"
                        conn.execute(
                            "INSERT INTO settings (key, value) VALUES (?, ?) "
                            "ON CONFLICT(key) DO UPDATE SET value = excluded.value",
                            (key, val),
                        )
                conn.commit()
                self.send_json(200, read_settings(conn))
            finally:
                conn.close()
            return

        m = re.fullmatch(r"/api/jobs/(\d+)", path)
        if m:
            job_id = int(m.group(1))
            conn = get_conn()
            try:
                settings = read_settings(conn)
                cc = settings.get("whatsapp_country_code", "+60")
                row = conn.execute("SELECT * FROM jobs WHERE id = ?", (job_id,)).fetchone()
                if not row:
                    self.send_error_json(404, "Job not found")
                    return

                current = dict(row)
                client_name = str(body.get("client_name", current["client_name"]) or "").strip()
                phone = str(body.get("phone", current["phone"]) or "").strip()
                device_model = str(body.get("device_model", current["device_model"]) or "").strip()
                serial_number = str(body.get("serial_number", current["serial_number"]) or "").strip()

                if "accessories" in body and isinstance(body["accessories"], list):
                    accessories = [str(a).strip() for a in body["accessories"] if str(a).strip()]
                else:
                    accessories = json.loads(current["accessories_json"] or "[]")

                accessories_other = str(body.get("accessories_other", current["accessories_other"]) or "").strip()
                problem = str(body.get("problem", current["problem"]) or "").strip()
                device_password = str(body.get("device_password", current["device_password"]) or "")
                received_by = str(body.get("received_by", current["received_by"]) or "").strip()
                notes = str(body.get("notes", current["notes"]) or "").strip()
                new_status = str(body.get("status", current["status"]) or "").strip()
                status_note = str(body.get("status_note") or "").strip()

                if not client_name:
                    self.send_error_json(400, "Client name is required.")
                    return
                if not phone or len(digits_only(phone)) < 6:
                    self.send_error_json(400, "Please enter a valid phone number.")
                    return
                if not device_model:
                    self.send_error_json(400, "Device model is required.")
                    return
                if not problem:
                    self.send_error_json(400, "Problem description is required.")
                    return
                if new_status not in VALID_STATUSES:
                    self.send_error_json(400, f"Invalid status: {new_status}")
                    return

                ts = now_str()
                status_changed = new_status != current["status"]

                working_at = current["working_at"]
                waiting_approval_at = current["waiting_approval_at"]
                ready_at = current["ready_at"]
                done_at = current["done_at"]
                cancelled_at = current["cancelled_at"]
                disposal_at = current["disposal_at"]
                reminder_due_at = current["reminder_due_at"]
                reminded_at = current["reminded_at"]

                if status_changed:
                    if new_status == "Working":
                        working_at = ts
                    elif new_status == "Waiting for Approval":
                        waiting_approval_at = ts
                    elif new_status == "Ready":
                        ready_at = ts
                    elif new_status == "Done":
                        done_at = ts
                        reminder_due_at = add_days_str(ts, 7)
                        reminded_at = None
                    elif new_status == "Cancelled":
                        cancelled_at = ts
                    elif new_status == "Disposal":
                        disposal_at = ts

                conn.execute(
                    """
                    UPDATE jobs SET
                        client_name = ?,
                        phone = ?,
                        phone_norm = ?,
                        device_model = ?,
                        serial_number = ?,
                        serial_norm = ?,
                        accessories_json = ?,
                        accessories_other = ?,
                        problem = ?,
                        device_password = ?,
                        received_by = ?,
                        notes = ?,
                        status = ?,
                        working_at = ?,
                        waiting_approval_at = ?,
                        ready_at = ?,
                        done_at = ?,
                        cancelled_at = ?,
                        disposal_at = ?,
                        reminder_due_at = ?,
                        reminded_at = ?,
                        updated_at = ?
                    WHERE id = ?
                    """,
                    (
                        client_name,
                        phone,
                        normalize_phone_for_match(phone, cc),
                        device_model,
                        serial_number,
                        normalize_serial(serial_number),
                        json.dumps(accessories, ensure_ascii=False),
                        accessories_other,
                        problem,
                        device_password,
                        received_by,
                        notes,
                        new_status,
                        working_at,
                        waiting_approval_at,
                        ready_at,
                        done_at,
                        cancelled_at,
                        disposal_at,
                        reminder_due_at,
                        reminded_at,
                        ts,
                        job_id,
                    ),
                )
                if status_changed:
                    conn.execute(
                        "INSERT INTO status_logs (job_id, status, note, created_at) VALUES (?, ?, ?, ?)",
                        (job_id, new_status, status_note or f"Status changed to {new_status}", ts),
                    )
                conn.commit()
                updated_row = conn.execute("SELECT * FROM jobs WHERE id = ?", (job_id,)).fetchone()
                self.send_json(200, {"job": serialize_job(updated_row, settings)})
            finally:
                conn.close()
            return

        self.send_error_json(404, "API endpoint not found")


def main() -> None:
    init_db()
    host = "127.0.0.1"
    port = int(os.environ.get("PORT", "8000"))
    server = ThreadingHTTPServer((host, port), RepairTrackerHandler)
    print(f"MZ Computer Solutions Repair Job Tracker running at http://{host}:{port}")
    print("Press Ctrl+C to stop.")
    if os.environ.get("NO_BROWSER") != "1":
        threading.Timer(0.6, lambda: webbrowser.open(f"http://{host}:{port}")).start()
    try:
        server.serve_forever()
    except KeyboardInterrupt:
        print("\nStopping server...")
    finally:
        server.server_close()


if __name__ == "__main__":
    main()
