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
