-- MZ Computer Solutions — Repair Job Tracker (MySQL / MariaDB Schema for InfinityFree)
-- Import this file once inside InfinityFree phpMyAdmin.

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL UNIQUE,
  display_name VARCHAR(120) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin', 'staff') NOT NULL DEFAULT 'staff',
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS settings (
  `key` VARCHAR(80) NOT NULL PRIMARY KEY,
  `value` TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_code VARCHAR(32) NOT NULL UNIQUE,
  client_name VARCHAR(160) NOT NULL,
  phone VARCHAR(40) NOT NULL,
  phone_norm VARCHAR(32) NOT NULL,
  device_model VARCHAR(180) NOT NULL,
  serial_number VARCHAR(120) NOT NULL DEFAULT '',
  serial_norm VARCHAR(120) NOT NULL DEFAULT '',
  accessories_json TEXT NOT NULL,
  accessories_other VARCHAR(255) NOT NULL DEFAULT '',
  problem TEXT NOT NULL,
  device_password VARCHAR(255) NOT NULL DEFAULT '',
  received_by VARCHAR(120) NOT NULL DEFAULT '',
  status VARCHAR(40) NOT NULL DEFAULT 'Registered',
  notes TEXT NOT NULL,
  registered_at DATETIME NOT NULL,
  working_at DATETIME NULL,
  waiting_approval_at DATETIME NULL,
  ready_at DATETIME NULL,
  done_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  disposal_at DATETIME NULL,
  customer_updated_at DATETIME NULL,
  reminder_due_at DATETIME NULL,
  reminded_at DATETIME NULL,
  updated_at DATETIME NOT NULL,
  INDEX idx_jobs_phone_norm (phone_norm),
  INDEX idx_jobs_serial_norm (serial_norm),
  INDEX idx_jobs_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS status_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_id INT UNSIGNED NOT NULL,
  status VARCHAR(40) NOT NULL,
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  INDEX idx_status_logs_job (job_id),
  CONSTRAINT fk_status_logs_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS update_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_id INT UNSIGNED NOT NULL,
  kind VARCHAR(40) NOT NULL,
  channel VARCHAR(60) NOT NULL DEFAULT '',
  note VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  INDEX idx_update_logs_job (job_id),
  CONSTRAINT fk_update_logs_job FOREIGN KEY (job_id) REFERENCES jobs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO settings (`key`, `value`) VALUES
  ('shop_name', 'MZ Computer Solutions'),
  ('shop_tagline', 'Sales and Services Retail Store'),
  ('shop_phone', ''),
  ('shop_address', ''),
  ('whatsapp_country_code', '+60'),
  ('default_paper_size', 'A5'),
  ('remark_no_refund', 'No refund after payment is completed.'),
  ('remark_storage', 'Completed devices are kept in the shop for up to 3 months only.'),
  ('remark_extra', ''),
  ('shop_signature_file', ''),
  ('shop_stamp_file', '');
