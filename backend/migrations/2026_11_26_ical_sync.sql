-- ─────────────────────────────────────────────────────────────────────────────
-- Migration: iCal calendar sync (Airbnb, Booking.com, …)
-- Date: 2026-11-26
--
-- Import in phpMyAdmin (select the database → Import) AFTER
-- 2026_11_26_add_properties.sql. Only creates new tables, so it is safe to
-- import more than once. /backend/setup.php also applies it automatically.
--
--   calendar_feeds        — iCal links to IMPORT (e.g. an Airbnb listing's calendar)
--   calendar_feed_events  — reservations read from those links (block those nights)
--   calendar_exports      — secret links Airbnb etc. read to see OUR bookings
-- ─────────────────────────────────────────────────────────────────────────────

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS calendar_feeds (
  id               INT AUTO_INCREMENT PRIMARY KEY,
  villa_id         VARCHAR(50)  NOT NULL COMMENT 'properties.id (rentals only)',
  room_number      TINYINT      NULL COMMENT 'NULL = whole property, 1-n = one room',
  source           VARCHAR(50)  NOT NULL DEFAULT 'Airbnb',
  url              VARCHAR(1000) NOT NULL,
  is_active        TINYINT(1)   NOT NULL DEFAULT 1,
  last_synced_at   DATETIME     NULL,
  last_status      ENUM('ok','error') NULL,
  last_error       VARCHAR(500) NULL,
  last_event_count INT          NOT NULL DEFAULT 0,
  created_by       INT          NULL,
  created_at       TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_villa (villa_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS calendar_feed_events (
  id          INT AUTO_INCREMENT PRIMARY KEY,
  feed_id     INT          NOT NULL,
  uid         VARCHAR(255) NOT NULL,
  check_in    DATE         NOT NULL,
  check_out   DATE         NOT NULL COMMENT 'exclusive',
  summary     VARCHAR(255) NULL,
  created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_feed_uid (feed_id, uid, check_in),
  INDEX idx_dates (check_in, check_out)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS calendar_exports (
  id           INT AUTO_INCREMENT PRIMARY KEY,
  villa_id     VARCHAR(50) NOT NULL,
  room_number  TINYINT     NOT NULL DEFAULT 0 COMMENT '0 = whole property',
  platform     VARCHAR(50) NOT NULL DEFAULT 'Airbnb' COMMENT 'events imported from this platform are left out of the export',
  token        CHAR(40)    NOT NULL,
  created_at   TIMESTAMP   DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_token (token),
  UNIQUE KEY uk_target (villa_id, room_number, platform)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
