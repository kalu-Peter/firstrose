-- ─────────────────────────────────────────────────────────────────────────────
-- Firstrose booking system — database install
--
-- Import this in phpMyAdmin (select your database → Import) on a NEW / EMPTY
-- database. Safe to re-import: existing tables and rows are left untouched.
--
-- Creates: tables, the two villas, and a starter admin account
--          (username: admin — change the password right after first login).
--
-- Upgrading a database that already has OLD Firstrose tables (bookings with
-- approved/rejected status)? Open /backend/setup.php instead — it migrates
-- the existing data in place.
-- ─────────────────────────────────────────────────────────────────────────────

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS villas (
  id          VARCHAR(50)   NOT NULL PRIMARY KEY,
  name        VARCHAR(150)  NOT NULL,
  base_price  DECIMAL(10,2) NOT NULL COMMENT 'Per night; per ROOM for multi-room villas',
  room_count  TINYINT       NOT NULL DEFAULT 1,
  min_stay    TINYINT       NOT NULL DEFAULT 1,
  currency    VARCHAR(10)   NOT NULL DEFAULT 'KSH',
  updated_at  TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admins (
  id              INT AUTO_INCREMENT PRIMARY KEY,
  username        VARCHAR(100) NOT NULL UNIQUE,
  name            VARCHAR(100) NOT NULL DEFAULT '',
  email           VARCHAR(150) NULL,
  password_hash   VARCHAR(255) NOT NULL,
  role            ENUM('admin','staff') NOT NULL DEFAULT 'admin',
  is_active       TINYINT(1)   NOT NULL DEFAULT 1,
  failed_attempts INT          NOT NULL DEFAULT 0,
  locked_until    DATETIME     NULL,
  last_login_at   DATETIME     NULL,
  created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP    NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS admin_tokens (
  id         INT AUTO_INCREMENT PRIMARY KEY,
  admin_id   INT       NOT NULL,
  token      CHAR(64)  NOT NULL COMMENT 'sha256 of the bearer token',
  expires_at DATETIME  NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_token (token),
  INDEX idx_admin (admin_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS bookings (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  villa_id     VARCHAR(50)  NOT NULL,
  villa_name   VARCHAR(150) NOT NULL,
  guest_name   VARCHAR(100) NOT NULL,
  email        VARCHAR(150) NOT NULL,
  phone        VARCHAR(30),
  check_in     DATE         NOT NULL,
  check_out    DATE         NOT NULL COMMENT 'exclusive',
  guests       INT          NOT NULL DEFAULT 1,
  total_price  DECIMAL(10,2) NULL,
  message      TEXT,
  admin_notes  TEXT NULL,
  room_number  TINYINT      DEFAULT NULL COMMENT '1-3 for 3-bed rooms, NULL = whole property',
  status       ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
  deposit_paid TINYINT(1)   NOT NULL DEFAULT 0,
  source       VARCHAR(30)  NOT NULL DEFAULT 'website',
  created_by   INT NULL,
  created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  updated_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_villa_dates (villa_id, check_in, check_out),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS blocked_dates (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  villa_id    VARCHAR(50)  NOT NULL,
  room_number TINYINT      DEFAULT NULL COMMENT 'NULL = whole villa, 1-3 = specific room',
  check_in    DATE         NOT NULL,
  check_out   DATE         NOT NULL COMMENT 'exclusive — first free night',
  source      VARCHAR(50)  NOT NULL DEFAULT 'manual',
  note        VARCHAR(255),
  created_by  INT NULL,
  created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_villa_dates (villa_id, check_in, check_out)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS price_overrides (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  villa_id    VARCHAR(50)   NOT NULL,
  room_number TINYINT       NOT NULL DEFAULT 0 COMMENT '0 = all rooms / whole villa, 1-3 = specific room',
  date        DATE          NOT NULL,
  price       DECIMAL(10,2) NOT NULL,
  label       VARCHAR(100)  NULL,
  created_by  INT           NULL,
  updated_at  TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_villa_room_date (villa_id, room_number, date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ── Data ─────────────────────────────────────────────────────────────────────

-- The two properties (prices editable later in Dashboard → Pricing)
INSERT IGNORE INTO villas (id, name, base_price, room_count, min_stay, currency) VALUES
  ('3bed-upper-floor', '3 Private Rooms — Upper Floor Apartment', 3300.00, 3, 3, 'KSH'),
  ('2bed-pool-house',  '2-Bedroom Villa',                         10000.00, 1, 1, 'KSH');

-- Starter admin (skipped if an 'admin' user already exists).
-- Temporary password is given to you separately — change it after first login.
INSERT IGNORE INTO admins (username, name, password_hash, role, is_active) VALUES
  ('admin', 'Site Admin', '$2y$10$8R5aEGmUuZ5C2PkptO2BBegkJNhgusAPOhcWNq2dmJ5yUg.cSBZEq', 'admin', 1);
