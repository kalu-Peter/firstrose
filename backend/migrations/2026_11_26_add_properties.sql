-- ─────────────────────────────────────────────────────────────────────────────
-- Migration: add `properties` (rentals + listings for sale)
-- Date: 2026-11-26
--
-- For a database that already runs the booking system (has the `villas` table).
-- Import in phpMyAdmin: select the database → Import → this file.
-- Safe to import more than once — nothing existing is overwritten.
--
-- (Fresh installs don't need this: backend/schema.sql already includes it.
--  /backend/setup.php also applies this migration automatically.)
--
-- What it does
--   1. Creates the `properties` table.
--   2. Copies your existing rental villas into it — same ids, so bookings,
--      pricing and availability keep working — with their current prices.
--   3. Fills in descriptions / bedrooms etc. for the two existing villas.
--   The old `villas` table is left in place (no longer used) as a backup.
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

-- Existing rentals → properties (keeps prices you've set in the dashboard)
INSERT IGNORE INTO properties (id, listing_type, property_type, title, location, base_price, room_count, min_stay, currency, is_published)
SELECT id, 'rent', IF(room_count > 1, 'room', 'house'), name, 'Galu Beach, Diani', base_price, room_count, min_stay, currency, 1
FROM villas;

-- Details for the two original villas (only fills empty fields)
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
