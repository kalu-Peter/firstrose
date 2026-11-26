<?php
/**
 * Idempotent schema migrations. Safe to run any number of times, on a fresh
 * database or one created by the old schema.sql.
 *
 * Uses information_schema checks instead of `ADD COLUMN IF NOT EXISTS`
 * so it works on both MariaDB and MySQL 8.
 */

function mig_table_exists(PDO $db, string $table): bool {
    $s = $db->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $s->execute([$table]);
    return (int) $s->fetchColumn() > 0;
}

function mig_column(PDO $db, string $table, string $column): ?array {
    $s = $db->prepare('SELECT * FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $s->execute([$table, $column]);
    return $s->fetch() ?: null;
}

function mig_index_exists(PDO $db, string $table, string $index): bool {
    $s = $db->prepare('SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?');
    $s->execute([$table, $index]);
    return (int) $s->fetchColumn() > 0;
}

function mig_add_column(PDO $db, string $table, string $column, string $definition, array &$log): void {
    if (!mig_column($db, $table, $column)) {
        $db->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        $log[] = "Added $table.$column";
    }
}

function mig_add_index(PDO $db, string $table, string $index, string $definition, array &$log): void {
    if (!mig_index_exists($db, $table, $index)) {
        $db->exec("ALTER TABLE `$table` ADD $definition");
        $log[] = "Added index $table.$index";
    }
}

/** Split a .sql file into statements (no `;` inside string literals assumed). */
function sql_file_statements(string $file): array {
    $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents($file));
    return array_values(array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $sql))));
}

function run_migrations(PDO $db): array {
    $log = [];

    // ── properties: rentals + listings for sale ──────────────────────────────
    // Single source of truth: migrations/2026_11_26_add_properties.sql
    // (the old `villas` table, if present, is copied in and then left unused)
    $hadProperties = mig_table_exists($db, 'properties');
    $hasVillas     = mig_table_exists($db, 'villas');
    foreach (sql_file_statements(__DIR__ . '/../migrations/2026_11_26_add_properties.sql') as $stmt) {
        if (!$hasVillas && stripos($stmt, 'FROM villas') !== false) continue;
        $db->exec($stmt);
        if (!$hasVillas && stripos($stmt, 'CREATE TABLE IF NOT EXISTS properties') !== false) {
            // Fresh install: seed the two original rentals (never overwrites existing rows)
            $seed = $db->prepare("INSERT IGNORE INTO properties (id, listing_type, property_type, title, location, base_price, room_count, min_stay) VALUES (?, 'rent', ?, ?, 'Galu Beach, Diani', ?, ?, ?)");
            $seed->execute(['3bed-upper-floor', 'room', '3 Private Rooms — Upper Floor Apartment', 3300, 3, 3]);
            $seed->execute(['2bed-pool-house', 'house', '2-Bedroom Villa', 10000, 1, 1]);
        }
    }
    if (!$hadProperties) {
        $n = (int) $db->query('SELECT COUNT(*) FROM properties')->fetchColumn();
        $log[] = "Created properties table ($n rental" . ($n === 1 ? '' : 's') . ($hasVillas ? ' carried over from villas' : ' seeded') . ')';
    }

    // ── admins ──────────────────────────────────────────────────────────────
    $db->exec("CREATE TABLE IF NOT EXISTS admins (
        id              INT AUTO_INCREMENT PRIMARY KEY,
        username        VARCHAR(100) NOT NULL UNIQUE,
        password_hash   VARCHAR(255) NOT NULL,
        created_at      TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mig_add_column($db, 'admins', 'name',            "VARCHAR(100) NOT NULL DEFAULT '' AFTER username", $log);
    mig_add_column($db, 'admins', 'email',           'VARCHAR(150) NULL AFTER name', $log);
    mig_add_column($db, 'admins', 'role',            "ENUM('admin','staff') NOT NULL DEFAULT 'admin' AFTER password_hash", $log);
    mig_add_column($db, 'admins', 'is_active',       'TINYINT(1) NOT NULL DEFAULT 1 AFTER role', $log);
    mig_add_column($db, 'admins', 'failed_attempts', 'INT NOT NULL DEFAULT 0 AFTER is_active', $log);
    mig_add_column($db, 'admins', 'locked_until',    'DATETIME NULL AFTER failed_attempts', $log);
    mig_add_column($db, 'admins', 'last_login_at',   'DATETIME NULL AFTER locked_until', $log);
    mig_add_column($db, 'admins', 'updated_at',      'TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP', $log);

    // ── admin_tokens (now tied to an admin, stored hashed) ───────────────────
    $db->exec("CREATE TABLE IF NOT EXISTS admin_tokens (
        id         INT AUTO_INCREMENT PRIMARY KEY,
        token      CHAR(64)  NOT NULL,
        expires_at DATETIME  NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        UNIQUE KEY uk_token (token)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    if (!mig_column($db, 'admin_tokens', 'admin_id')) {
        $db->exec('DELETE FROM admin_tokens');   // legacy un-owned tokens are useless now
        $db->exec('ALTER TABLE admin_tokens ADD COLUMN admin_id INT NOT NULL AFTER id');
        $log[] = 'Added admin_tokens.admin_id (old sessions cleared)';
    }
    mig_add_index($db, 'admin_tokens', 'idx_admin', 'INDEX idx_admin (admin_id)', $log);

    // ── bookings ─────────────────────────────────────────────────────────────
    $db->exec("CREATE TABLE IF NOT EXISTS bookings (
        id           INT AUTO_INCREMENT PRIMARY KEY,
        villa_id     VARCHAR(50)  NOT NULL,
        villa_name   VARCHAR(150) NOT NULL,
        guest_name   VARCHAR(100) NOT NULL,
        email        VARCHAR(150) NOT NULL,
        phone        VARCHAR(30),
        check_in     DATE         NOT NULL,
        check_out    DATE         NOT NULL,
        guests       INT          NOT NULL DEFAULT 1,
        message      TEXT,
        room_number  TINYINT      DEFAULT NULL COMMENT '1-3 for 3-bed rooms, NULL = whole property',
        status       ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
        deposit_paid TINYINT(1)   NOT NULL DEFAULT 0,
        created_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP,
        updated_at   TIMESTAMP    DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mig_add_column($db, 'bookings', 'room_number', "TINYINT DEFAULT NULL COMMENT '1-3 for 3-bed rooms, NULL = whole property'", $log);

    // approved/rejected → confirmed/cancelled
    $status = mig_column($db, 'bookings', 'status');
    if ($status && strpos($status['COLUMN_TYPE'], 'confirmed') === false) {
        $db->exec("ALTER TABLE bookings MODIFY status ENUM('pending','approved','rejected','confirmed','cancelled') NOT NULL DEFAULT 'pending'");
        $n = $db->exec("UPDATE bookings SET status = 'confirmed' WHERE status = 'approved'");
        $m = $db->exec("UPDATE bookings SET status = 'cancelled' WHERE status = 'rejected'");
        $db->exec("ALTER TABLE bookings MODIFY status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending'");
        $log[] = "Booking statuses migrated ($n approved→confirmed, $m rejected→cancelled)";
    }
    mig_add_column($db, 'bookings', 'total_price',  'DECIMAL(10,2) NULL AFTER guests', $log);
    mig_add_column($db, 'bookings', 'source',       "VARCHAR(30) NOT NULL DEFAULT 'website' AFTER deposit_paid", $log);
    mig_add_column($db, 'bookings', 'admin_notes',  'TEXT NULL AFTER message', $log);
    mig_add_column($db, 'bookings', 'created_by',   'INT NULL AFTER source', $log);
    mig_add_index($db, 'bookings', 'idx_villa_dates', 'INDEX idx_villa_dates (villa_id, check_in, check_out)', $log);
    mig_add_index($db, 'bookings', 'idx_status', 'INDEX idx_status (status)', $log);

    // ── blocked_dates ────────────────────────────────────────────────────────
    $db->exec("CREATE TABLE IF NOT EXISTS blocked_dates (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        villa_id    VARCHAR(50)  NOT NULL,
        room_number TINYINT      DEFAULT NULL COMMENT 'NULL = whole villa, 1-3 = specific room',
        check_in    DATE         NOT NULL,
        check_out   DATE         NOT NULL COMMENT 'exclusive — first free night',
        source      VARCHAR(50)  NOT NULL DEFAULT 'manual',
        note        VARCHAR(255),
        created_at  TIMESTAMP    DEFAULT CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    mig_add_column($db, 'blocked_dates', 'created_by', 'INT NULL AFTER note', $log);
    mig_add_index($db, 'blocked_dates', 'idx_villa_dates', 'INDEX idx_villa_dates (villa_id, check_in, check_out)', $log);

    // ── price_overrides: one row per villa/room/night set on the calendar ────
    $newPrices = !mig_table_exists($db, 'price_overrides');
    $db->exec("CREATE TABLE IF NOT EXISTS price_overrides (
        id          INT AUTO_INCREMENT PRIMARY KEY,
        villa_id    VARCHAR(50)   NOT NULL,
        room_number TINYINT       NOT NULL DEFAULT 0 COMMENT '0 = all rooms / whole villa, 1-3 = specific room',
        date        DATE          NOT NULL,
        price       DECIMAL(10,2) NOT NULL,
        label       VARCHAR(100)  NULL,
        created_by  INT           NULL,
        updated_at  TIMESTAMP     DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        UNIQUE KEY uk_villa_room_date (villa_id, room_number, date)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

    // Carry over legacy range-based pricing_rules (lowest priority first so higher wins)
    if ($newPrices && mig_table_exists($db, 'pricing_rules')) {
        $rules = $db->query('SELECT * FROM pricing_rules ORDER BY priority ASC, id ASC')->fetchAll();
        $up = $db->prepare(
            'INSERT INTO price_overrides (villa_id, room_number, date, price, label) VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE price = VALUES(price), label = VALUES(label)'
        );
        $count = 0;
        foreach ($rules as $r) {
            $end = date('Y-m-d', strtotime($r['end_date'] . ' +1 day'));   // rules were inclusive
            foreach (date_range($r['start_date'], $end) as $d) {
                $up->execute([$r['villa_id'], (int) ($r['room_number'] ?? 0), $d, $r['price'], $r['label']]);
                $count++;
            }
        }
        if ($rules) $log[] = 'Copied ' . count($rules) . " legacy pricing rules into price_overrides ($count nights)";
    }

    return $log;
}
