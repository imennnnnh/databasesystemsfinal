-- =========================================================
-- 宿舍／租屋包裹代收與領取系統  schema.sql
-- 用 root 執行一次：建立資料庫、資料表、VIEW、TRIGGER、程式用帳號
-- 注意：會先刪掉舊的 databasesystemsfinal 資料庫
-- =========================================================

DROP DATABASE IF EXISTS databasesystemsfinal;
CREATE DATABASE databasesystemsfinal
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE databasesystemsfinal;

-- ---------- 宿舍 / 房間 ----------
CREATE TABLE buildings (
  building_id  INT AUTO_INCREMENT PRIMARY KEY,
  name         VARCHAR(30)  NOT NULL UNIQUE,
  address      VARCHAR(100) NOT NULL
) ENGINE=InnoDB;

CREATE TABLE rooms (
  room_id      INT AUTO_INCREMENT PRIMARY KEY,
  building_id  INT NOT NULL,
  room_no      VARCHAR(10) NOT NULL,
  UNIQUE KEY uq_room (building_id, room_no),
  CONSTRAINT fk_room_building FOREIGN KEY (building_id)
    REFERENCES buildings(building_id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- 人 ----------
CREATE TABLE residents (
  resident_id    INT AUTO_INCREMENT PRIMARY KEY,
  room_id        INT NOT NULL,
  student_no     VARCHAR(20)  NOT NULL UNIQUE,
  name           VARCHAR(30)  NOT NULL,
  phone          VARCHAR(20)  NOT NULL,
  email          VARCHAR(100) NULL,
  password_hash  VARCHAR(255) NOT NULL,
  is_active      TINYINT(1)   NOT NULL DEFAULT 1,
  created_at     DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_resident_room FOREIGN KEY (room_id)
    REFERENCES rooms(room_id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE admins (
  admin_id       INT AUTO_INCREMENT PRIMARY KEY,
  username       VARCHAR(30)  NOT NULL UNIQUE,
  name           VARCHAR(30)  NOT NULL,
  password_hash  VARCHAR(255) NOT NULL
) ENGINE=InnoDB;

-- ---------- 物流商 / 貨架 ----------
CREATE TABLE carriers (
  carrier_id  INT AUTO_INCREMENT PRIMARY KEY,
  name        VARCHAR(30) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE storage_locations (
  location_id  INT AUTO_INCREMENT PRIMARY KEY,
  code         VARCHAR(10) NOT NULL UNIQUE,          -- 例如 A-01
  size_type    ENUM('S','M','L') NOT NULL,           -- 適合放的包裹大小
  capacity     INT NOT NULL,
  CONSTRAINT ck_capacity CHECK (capacity > 0)
) ENGINE=InnoDB;

-- ---------- 包裹 ----------
CREATE TABLE packages (
  package_id    INT AUTO_INCREMENT PRIMARY KEY,
  resident_id   INT NOT NULL,
  carrier_id    INT NOT NULL,
  location_id   INT NOT NULL,
  received_by   INT NOT NULL,                        -- 登記的管理員
  tracking_no   VARCHAR(40) NOT NULL,
  size          ENUM('S','M','L') NOT NULL DEFAULT 'M',
  pickup_code   CHAR(6) NOT NULL,
  status        ENUM('pending','picked','overdue','returned') NOT NULL DEFAULT 'pending',
  arrived_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  note          VARCHAR(100) NULL,
  -- 只有「還在架上」的包裹，取件碼才不能重複（已領走的碼可以重複使用）
  active_code   CHAR(6) GENERATED ALWAYS AS
                (IF(status IN ('pending','overdue'), pickup_code, NULL)) STORED,
  UNIQUE KEY uq_active_code (active_code),
  UNIQUE KEY uq_tracking (carrier_id, tracking_no),
  KEY idx_status_arrived (status, arrived_at),
  CONSTRAINT ck_pickup_code CHECK (pickup_code REGEXP '^[0-9]{6}$'),
  CONSTRAINT fk_pkg_resident FOREIGN KEY (resident_id) REFERENCES residents(resident_id),
  CONSTRAINT fk_pkg_carrier  FOREIGN KEY (carrier_id)  REFERENCES carriers(carrier_id),
  CONSTRAINT fk_pkg_location FOREIGN KEY (location_id) REFERENCES storage_locations(location_id),
  CONSTRAINT fk_pkg_admin    FOREIGN KEY (received_by) REFERENCES admins(admin_id)
) ENGINE=InnoDB;

-- 一件包裹最多一筆領取紀錄（1 對 0..1）
CREATE TABLE pickup_records (
  pickup_id   INT AUTO_INCREMENT PRIMARY KEY,
  package_id  INT NOT NULL UNIQUE,
  picked_by   INT NOT NULL,                          -- 實際來領的住戶
  handled_by  INT NOT NULL,                          -- 經手管理員
  picked_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  is_proxy    TINYINT(1) NOT NULL DEFAULT 0,
  CONSTRAINT fk_pick_package FOREIGN KEY (package_id) REFERENCES packages(package_id) ON DELETE CASCADE,
  CONSTRAINT fk_pick_by      FOREIGN KEY (picked_by)  REFERENCES residents(resident_id),
  CONSTRAINT fk_pick_admin   FOREIGN KEY (handled_by) REFERENCES admins(admin_id)
) ENGINE=InnoDB;

-- 代領授權：住戶 N—M 住戶
CREATE TABLE proxy_authorizations (
  auth_id      INT AUTO_INCREMENT PRIMARY KEY,
  owner_id     INT NOT NULL,                         -- 包裹主人
  proxy_id     INT NOT NULL,                         -- 被授權的人
  package_id   INT NULL,                             -- NULL = 所有包裹
  valid_until  DATE NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT ck_not_self CHECK (owner_id <> proxy_id),
  CONSTRAINT fk_auth_owner   FOREIGN KEY (owner_id)   REFERENCES residents(resident_id) ON DELETE CASCADE,
  CONSTRAINT fk_auth_proxy   FOREIGN KEY (proxy_id)   REFERENCES residents(resident_id) ON DELETE CASCADE,
  CONSTRAINT fk_auth_package FOREIGN KEY (package_id) REFERENCES packages(package_id)   ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE notifications (
  notif_id     INT AUTO_INCREMENT PRIMARY KEY,
  resident_id  INT NOT NULL,
  package_id   INT NULL,
  type         ENUM('arrived','overdue','picked','proxy') NOT NULL,
  message      VARCHAR(200) NOT NULL,
  is_read      TINYINT(1) NOT NULL DEFAULT 0,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_unread (resident_id, is_read),
  CONSTRAINT fk_notif_resident FOREIGN KEY (resident_id) REFERENCES residents(resident_id) ON DELETE CASCADE,
  CONSTRAINT fk_notif_package  FOREIGN KEY (package_id)  REFERENCES packages(package_id)  ON DELETE CASCADE
) ENGINE=InnoDB;

-- =========================================================
-- VIEW：還在架上的包裹（含住戶、房號、物流商、貨架）
-- =========================================================
CREATE VIEW v_shelf_packages AS
SELECT p.package_id, p.tracking_no, p.size, p.pickup_code, p.status,
       p.arrived_at, p.note,
       DATEDIFF(NOW(), p.arrived_at) AS days_waiting,
       r.resident_id, r.student_no, r.name AS resident_name, r.phone,
       b.name AS building_name, rm.room_no,
       c.name AS carrier_name,
       l.location_id, l.code AS location_code
FROM packages p
JOIN residents r          ON r.resident_id = p.resident_id
JOIN rooms rm             ON rm.room_id    = r.room_id
JOIN buildings b          ON b.building_id = rm.building_id
JOIN carriers c           ON c.carrier_id  = p.carrier_id
JOIN storage_locations l  ON l.location_id = p.location_id
WHERE p.status IN ('pending','overdue');

-- VIEW：每個貨架目前放了幾件
CREATE VIEW v_location_usage AS
SELECT l.location_id, l.code, l.size_type, l.capacity,
       COUNT(p.package_id) AS used
FROM storage_locations l
LEFT JOIN packages p
       ON p.location_id = l.location_id
      AND p.status IN ('pending','overdue')
GROUP BY l.location_id, l.code, l.size_type, l.capacity;

-- =========================================================
-- TRIGGER：新增包裹時，自動寫一筆「到件通知」
-- =========================================================
DELIMITER //
CREATE TRIGGER trg_package_arrived
AFTER INSERT ON packages
FOR EACH ROW
BEGIN
  DECLARE v_carrier VARCHAR(30);
  DECLARE v_loc     VARCHAR(10);
  SELECT name INTO v_carrier FROM carriers WHERE carrier_id = NEW.carrier_id;
  SELECT code INTO v_loc FROM storage_locations WHERE location_id = NEW.location_id;
  INSERT INTO notifications (resident_id, package_id, type, message, created_at)
  VALUES (NEW.resident_id, NEW.package_id, 'arrived',
          CONCAT('你有一件', v_carrier, '包裹到了，放在 ', v_loc, '，取件碼 ', NEW.pickup_code),
          NEW.arrived_at);
END//
DELIMITER ;

-- =========================================================
-- 程式連線用的帳號（只能存取這個資料庫，不用 root）
-- 為了不把密碼放進 GitHub，帳號由 sql/app_user.php 產生：
-- setup_database.bat 會在這個檔案之後執行它，密碼存在 config.local.php
-- =========================================================
