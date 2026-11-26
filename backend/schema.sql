-- ─────────────────────────────────────────────────────────────────────────────
-- Firstrose booking system — database install
--
-- Import this in phpMyAdmin (select your database → Import) on a NEW / EMPTY
-- database. Safe to re-import: existing tables and rows are left untouched.
--
-- Creates: tables, the two original rentals, and a starter admin account
--          (username: admin — change the password right after first login).
--
-- Upgrading a database that already has OLD Firstrose tables (bookings with
-- approved/rejected status)? Open /backend/setup.php instead — it migrates
-- the existing data in place.
-- ─────────────────────────────────────────────────────────────────────────────

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS properties (
  id              VARCHAR(50)   NOT NULL PRIMARY KEY COMMENT 'URL slug; bookings reference it',
  listing_type    ENUM('rent','sale') NOT NULL DEFAULT 'rent',
  property_type   ENUM('room','house','plot') NOT NULL COMMENT 'rent: room|house · sale: house|plot',
  title           VARCHAR(150)  NOT NULL,
  location        VARCHAR(150)  NULL,
  summary         VARCHAR(255)  NULL,
  description     TEXT          NULL,
  features        TEXT          NULL COMMENT 'JSON array of strings',
  images          TEXT          NULL COMMENT 'JSON array of image paths (backend/uploads/…)',
  bedrooms        TINYINT       NULL,
  bathrooms       TINYINT       NULL,
  -- rentals
  base_price      DECIMAL(10,2) NULL COMMENT 'Per night; per ROOM when property_type = room',
  room_count      TINYINT       NOT NULL DEFAULT 1 COMMENT 'Individually bookable rooms (room type)',
  min_stay        TINYINT       NOT NULL DEFAULT 1,
  max_guests      TINYINT       NULL,
  -- for sale
  sale_price      DECIMAL(14,2) NULL,
  land_size       DECIMAL(12,2) NULL,
  land_size_unit  ENUM('sqm','acres','hectares') NULL,
  floor_area_sqm  DECIMAL(10,2) NULL,
  sale_status     ENUM('available','under_offer','sold') NOT NULL DEFAULT 'available',
  -- common
  currency        VARCHAR(10)   NOT NULL DEFAULT 'KSH',
  is_published    TINYINT(1)    NOT NULL DEFAULT 1,
  sort_order      INT           NOT NULL DEFAULT 0,
  created_by      INT           NULL,
  created_at      TIMESTAMP     DEFAULT CURRENT_TIMESTAMP,
  updated_at      TIMESTAMP     NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_listing (listing_type, is_published, sort_order)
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

-- The two original rentals (prices editable later in Dashboard → Pricing / Properties)
INSERT IGNORE INTO properties (id, listing_type, property_type, title, location, base_price, room_count, min_stay, currency, is_published) VALUES
  ('3bed-upper-floor', 'rent', 'room',  '3 Private Rooms — Upper Floor Apartment', 'Galu Beach, Diani', 3300.00, 3, 3, 'KSH', 1),
  ('2bed-pool-house',  'rent', 'house', '2-Bedroom Villa',                         'Galu Beach, Diani', 10000.00, 1, 1, 'KSH', 1);

UPDATE properties SET
  summary     = '3 individually bookable rooms on the upper floor, ideal for couples.',
  description = '3 individually bookable rooms on the upper floor — ideal for couples. Each room shares a fully equipped kitchen and pool. The entire floor can also be rented as one unit for groups.',
  features    = '["Swimming pool","Shared kitchen","Wi-Fi","10 min walk to the beach"]',
  bedrooms = 3, bathrooms = 3, max_guests = 6, sort_order = 1
WHERE id = '3bed-upper-floor' AND description IS NULL;

UPDATE properties SET
  summary     = 'Two-bedroom villa with a private swimming pool.',
  description = 'An intimate two-bedroom villa with a private swimming pool — perfect for couples or small families seeking a luxurious, sun-soaked escape.',
  features    = '["Private swimming pool","Full kitchen","Wi-Fi","10 min walk to the beach"]',
  bedrooms = 2, bathrooms = 3, max_guests = 5, sort_order = 2
WHERE id = '2bed-pool-house' AND description IS NULL;

-- Starter admin (skipped if an 'admin' user already exists).
-- Temporary password is given to you separately — change it after first login.
INSERT IGNORE INTO admins (username, name, password_hash, role, is_active) VALUES
  ('admin', 'Site Admin', '$2y$10$8R5aEGmUuZ5C2PkptO2BBegkJNhgusAPOhcWNq2dmJ5yUg.cSBZEq', 'admin', 1);
