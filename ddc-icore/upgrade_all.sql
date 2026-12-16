-- DDC ICORE: adds the tables for Equipments, Settings > IP Access Filter and Settings > Theme.
-- Import this once into your existing database (select the database in phpMyAdmin first, then Import).
-- It only creates new tables: nothing existing is changed or removed, and it is safe to run again.
-- After this, the app's database account needs plain SELECT / INSERT / UPDATE / DELETE only.

CREATE TABLE IF NOT EXISTS inv_equipment (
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

CREATE TABLE IF NOT EXISTS inv_settings (
  name  VARCHAR(40)  NOT NULL PRIMARY KEY,
  value VARCHAR(255) NOT NULL DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inv_ip_allow (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rule       VARCHAR(50)  NOT NULL UNIQUE,
  label      VARCHAR(100) NOT NULL DEFAULT '',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inv_ip_exempt (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS inv_user_prefs (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  theme   VARCHAR(20) NOT NULL DEFAULT 'system',
  fx      TINYINT(1)  NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
