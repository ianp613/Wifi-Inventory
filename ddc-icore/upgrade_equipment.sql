-- Run once on an existing ddc_inv to add the Equipments module. Nothing else is touched.
USE ddc_inv;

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
