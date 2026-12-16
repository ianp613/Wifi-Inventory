-- Creates the ddc_inv database and its tables. Import once.
CREATE DATABASE IF NOT EXISTS ddc_inv CHARACTER SET utf8mb4;
USE ddc_inv;

CREATE TABLE inv_users (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  userid          VARCHAR(30)  NOT NULL UNIQUE,
  first_name      VARCHAR(60)  NOT NULL,
  middle_name     VARCHAR(60)  NOT NULL DEFAULT '',
  last_name       VARCHAR(60)  NOT NULL,
  email           VARCHAR(120) NOT NULL DEFAULT '',
  privilege       ENUM('administrator','supervisor','user') NOT NULL DEFAULT 'user',
  password        VARCHAR(255) NOT NULL,
  is_active       TINYINT NOT NULL DEFAULT 1,
  failed_attempts INT NOT NULL DEFAULT 0,
  locked_until    DATETIME NULL,
  created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inv_items (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name          VARCHAR(120) NOT NULL UNIQUE,
  measurement_type VARCHAR(20) NOT NULL DEFAULT 'Others',
  unit          VARCHAR(40)  NOT NULL DEFAULT 'Piece (pc)',
  stock         INT UNSIGNED NOT NULL DEFAULT 0,
  restock_point INT UNSIGNED NOT NULL DEFAULT 0,
  is_archived   TINYINT NOT NULL DEFAULT 0,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inv_requests (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id       INT UNSIGNED NOT NULL,
  item_id       INT UNSIGNED NOT NULL,
  quantity      INT UNSIGNED NOT NULL,
  remarks       VARCHAR(255) NOT NULL,
  status        ENUM('pending','approved','claimed','declined') NOT NULL DEFAULT 'pending',
  decided_by    INT UNSIGNED NULL,
  decided_at    DATETIME NULL,
  decision_note VARCHAR(255) NOT NULL DEFAULT '',
  claimed_at    DATETIME NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (status), KEY (item_id, status), KEY (user_id),
  FOREIGN KEY (user_id)    REFERENCES inv_users(id),
  FOREIGN KEY (item_id)    REFERENCES inv_items(id),
  FOREIGN KEY (decided_by) REFERENCES inv_users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inv_logs (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id    INT UNSIGNED NOT NULL,
  action      VARCHAR(30)  NOT NULL,
  item_id     INT UNSIGNED NULL,
  qty_change  INT NOT NULL DEFAULT 0,
  stock_after INT NULL,
  details     VARCHAR(500) NOT NULL DEFAULT '',
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (created_at), KEY (action, created_at),
  FOREIGN KEY (actor_id) REFERENCES inv_users(id),
  FOREIGN KEY (item_id)  REFERENCES inv_items(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inv_equipment (
  id            INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category      ENUM('manageable','unmanageable') NOT NULL,
  name          VARCHAR(120) NOT NULL,
  type          VARCHAR(60)  NOT NULL,
  brand         VARCHAR(60)  NOT NULL DEFAULT '',
  model         VARCHAR(80)  NOT NULL DEFAULT '',
  serial_no     VARCHAR(80)  NOT NULL DEFAULT '',
  status        VARCHAR(20)  NOT NULL DEFAULT 'Active',
  quantity      INT UNSIGNED NOT NULL DEFAULT 1,
  location      VARCHAR(120) NOT NULL,
  assigned_to   VARCHAR(120) NOT NULL DEFAULT '',
  remarks       VARCHAR(500) NOT NULL DEFAULT '',
  ip_address    VARCHAR(45)  NOT NULL DEFAULT '',
  mac_address   VARCHAR(17)  NOT NULL DEFAULT '',
  vlan          VARCHAR(60)  NOT NULL DEFAULT '',
  mgmt_port     SMALLINT UNSIGNED NULL,
  mgmt_protocol VARCHAR(10)  NOT NULL DEFAULT '',
  firmware      VARCHAR(60)  NOT NULL DEFAULT '',
  username      VARCHAR(100) NOT NULL DEFAULT '',
  password_enc  VARCHAR(400) NOT NULL DEFAULT '',
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY (category, name), KEY (ip_address)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Settings > IP Access Filter
CREATE TABLE inv_settings (
  name  VARCHAR(40)  NOT NULL PRIMARY KEY,
  value VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inv_ip_allow (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rule       VARCHAR(50)  NOT NULL UNIQUE,
  label      VARCHAR(100) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE inv_ip_exempt (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Settings > Theme
CREATE TABLE inv_user_prefs (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  theme   VARCHAR(20) NOT NULL DEFAULT 'system',
  fx      TINYINT(1)  NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inv_buildings (
  id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inv_building_rooms (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id INT UNSIGNED NOT NULL,
  name        VARCHAR(100) NOT NULL,
  UNIQUE KEY (building_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inv_building_projects (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  building_id INT UNSIGNED NOT NULL,
  name        VARCHAR(100) NOT NULL,
  UNIQUE KEY (building_id, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Where each equipment sits (the equipment's own `location` column keeps the combined text).
CREATE TABLE IF NOT EXISTS inv_equipment_place (
  equipment_id INT UNSIGNED NOT NULL PRIMARY KEY,
  building     VARCHAR(100) NOT NULL DEFAULT '',
  room         VARCHAR(100) NOT NULL DEFAULT '',
  project      VARCHAR(100) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Starting list of buildings, rooms and projects. Loaded only once (marker 'locations_seeded' in inv_settings),

-- so rooms and projects you later remove in the app do not come back if this file is imported again.



INSERT INTO inv_buildings (name) SELECT '1st Flr. Main Building' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT INTO inv_buildings (name) SELECT '2nd Flr. Main Building' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT INTO inv_buildings (name) SELECT '1st Flr. Annex Building' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT INTO inv_buildings (name) SELECT '2nd Flr. Annex Building' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT INTO inv_buildings (name) SELECT 'Palo Office' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT INTO inv_buildings (name) SELECT 'Real Office' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT INTO inv_buildings (name) SELECT 'Roaming | Multi-site' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_rooms (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'Production Area' AS n
    UNION ALL SELECT 'Tech Room'
    UNION ALL SELECT 'Server Room'
    UNION ALL SELECT 'Data Control'
    UNION ALL SELECT 'HR / Admin Room'
    UNION ALL SELECT 'Conference Room'
    UNION ALL SELECT 'Meeting Room'
    UNION ALL SELECT 'Social Media Room'
    UNION ALL SELECT 'AIMS'
    UNION ALL SELECT 'General Manager Office'
    UNION ALL SELECT 'Receptionist'
    UNION ALL SELECT 'DDC Mart'
    UNION ALL SELECT 'Electrical Room'
    UNION ALL SELECT 'Locker Room'
    UNION ALL SELECT 'Sleeping Quarter'
    UNION ALL SELECT 'Pantry'
) v
WHERE b.name = '1st Flr. Main Building' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_projects (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'IT' AS n
    UNION ALL SELECT 'Admin'
    UNION ALL SELECT 'Aims'
    UNION ALL SELECT 'SocMed'
    UNION ALL SELECT 'Data Control'
    UNION ALL SELECT 'Boohoo'
    UNION ALL SELECT 'Honorlock'
    UNION ALL SELECT 'Utility'
    UNION ALL SELECT 'Maintenance'
    UNION ALL SELECT 'Guard'
    UNION ALL SELECT 'Driver'
) v
WHERE b.name = '1st Flr. Main Building' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_rooms (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'Production Area' AS n
    UNION ALL SELECT 'Tech Room'
    UNION ALL SELECT 'Server Room'
    UNION ALL SELECT 'Network Monitoring Room'
    UNION ALL SELECT 'Conference Room'
    UNION ALL SELECT 'CCO Manager Room'
    UNION ALL SELECT 'Training Room'
    UNION ALL SELECT 'QA Room'
    UNION ALL SELECT 'Sleeping Quarter'
) v
WHERE b.name = '2nd Flr. Main Building' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_projects (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'IT' AS n
    UNION ALL SELECT 'CCO'
    UNION ALL SELECT 'Network Monitoring Team'
    UNION ALL SELECT 'Wifi Team'
    UNION ALL SELECT 'Utility'
    UNION ALL SELECT 'Maintenance'
    UNION ALL SELECT 'Guard'
    UNION ALL SELECT 'Driver'
) v
WHERE b.name = '2nd Flr. Main Building' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_rooms (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'Production Area' AS n
    UNION ALL SELECT 'Tech Room'
    UNION ALL SELECT 'Production Server Room'
    UNION ALL SELECT 'Conference Room'
    UNION ALL SELECT 'Pantry Server Room'
    UNION ALL SELECT 'KTV Room'
    UNION ALL SELECT 'Receptionist'
    UNION ALL SELECT 'Guest Room'
    UNION ALL SELECT 'Electrical Room'
    UNION ALL SELECT 'Locker Room'
    UNION ALL SELECT 'Pantry'
    UNION ALL SELECT 'Sleeping Quarter'
) v
WHERE b.name = '1st Flr. Annex Building' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_projects (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'IT' AS n
    UNION ALL SELECT 'Utility'
    UNION ALL SELECT 'Maintenance'
    UNION ALL SELECT 'Guard'
    UNION ALL SELECT 'Driver'
    UNION ALL SELECT 'CSUK'
    UNION ALL SELECT 'MAGNUM'
    UNION ALL SELECT 'OAK'
    UNION ALL SELECT 'ESTES'
    UNION ALL SELECT 'RL/SCALEHUB'
    UNION ALL SELECT 'TSTO'
    UNION ALL SELECT 'ESTES230'
    UNION ALL SELECT 'ACT'
    UNION ALL SELECT 'CMFC'
    UNION ALL SELECT 'FTSC'
    UNION ALL SELECT 'PMLI'
    UNION ALL SELECT 'VALC'
    UNION ALL SELECT 'DOUBLE D'
    UNION ALL SELECT 'FRONTLINE'
    UNION ALL SELECT 'MORAN'
    UNION ALL SELECT 'RIST'
    UNION ALL SELECT 'PITT OHIO'
    UNION ALL SELECT 'WARD'
    UNION ALL SELECT 'ASCENT'
    UNION ALL SELECT 'AVERITT'
    UNION ALL SELECT 'CUSTOM'
    UNION ALL SELECT 'CTBV'
    UNION ALL SELECT 'OFFEN'
    UNION ALL SELECT 'DYLT'
    UNION ALL SELECT 'SMTL'
    UNION ALL SELECT 'SEFL MAIN'
) v
WHERE b.name = '1st Flr. Annex Building' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_rooms (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'Production Area' AS n
    UNION ALL SELECT 'Tech Room'
    UNION ALL SELECT 'Server Room'
    UNION ALL SELECT 'Planning Area'
    UNION ALL SELECT 'Conference Room'
    UNION ALL SELECT 'Electrical Room'
) v
WHERE b.name = '2nd Flr. Annex Building' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_projects (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'IT' AS n
    UNION ALL SELECT 'Utility'
    UNION ALL SELECT 'Maintenance'
    UNION ALL SELECT 'Guard'
    UNION ALL SELECT 'Driver'
    UNION ALL SELECT 'Planning'
    UNION ALL SELECT 'US ODC'
    UNION ALL SELECT 'APAC'
    UNION ALL SELECT 'CA'
    UNION ALL SELECT 'EU ODC'
    UNION ALL SELECT 'USM'
    UNION ALL SELECT 'GBM ODC'
    UNION ALL SELECT 'MULTIJOB'
    UNION ALL SELECT 'TFF'
    UNION ALL SELECT 'DOHRN'
    UNION ALL SELECT 'ILGB2000'
) v
WHERE b.name = '2nd Flr. Annex Building' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_rooms (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'Production Area' AS n
    UNION ALL SELECT 'Tech Room'
    UNION ALL SELECT 'Server Room'
    UNION ALL SELECT 'Printing Press'
    UNION ALL SELECT 'Receptionist'
    UNION ALL SELECT 'Pantry'
    UNION ALL SELECT 'Locker Room'
    UNION ALL SELECT 'Electrical Room'
    UNION ALL SELECT 'Residential'
) v
WHERE b.name = 'Palo Office' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_projects (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'IT' AS n
    UNION ALL SELECT 'Utility'
    UNION ALL SELECT 'Maintenance'
    UNION ALL SELECT 'Guard'
    UNION ALL SELECT 'Driver'
) v
WHERE b.name = 'Palo Office' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_rooms (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'Tech Room' AS n
    UNION ALL SELECT 'Server Room'
) v
WHERE b.name = 'Real Office' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_projects (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'IT' AS n
    UNION ALL SELECT 'Accounting'
    UNION ALL SELECT 'Utility'
    UNION ALL SELECT 'Maintenance'
    UNION ALL SELECT 'Guard'
    UNION ALL SELECT 'Driver'
) v
WHERE b.name = 'Real Office' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_rooms (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'Roaming | Multi-site' AS n
) v
WHERE b.name = 'Roaming | Multi-site' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT IGNORE INTO inv_building_projects (building_id, name)
SELECT b.id, v.n FROM inv_buildings b
JOIN (
    SELECT 'IT - Technician' AS n
    UNION ALL SELECT 'IT - Manager'
    UNION ALL SELECT 'IT - Assistant Manager'
    UNION ALL SELECT 'Admin'
    UNION ALL SELECT 'Utility'
    UNION ALL SELECT 'Maintenance'
    UNION ALL SELECT 'Guard'
    UNION ALL SELECT 'Driver'
) v
WHERE b.name = 'Roaming | Multi-site' AND NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');

INSERT INTO inv_settings (name, value) SELECT 'locations_seeded', '1' FROM DUAL WHERE NOT EXISTS (SELECT 1 FROM inv_settings WHERE name = 'locations_seeded');
