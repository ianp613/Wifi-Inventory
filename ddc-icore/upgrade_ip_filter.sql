-- Run once on an existing ddc_inv to add Settings > IP Access Filter. (The app also creates these tables by itself on first use.)
USE ddc_inv;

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
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  FOREIGN KEY (user_id) REFERENCES inv_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Settings > Theme
CREATE TABLE IF NOT EXISTS inv_user_prefs (
  user_id INT UNSIGNED NOT NULL PRIMARY KEY,
  theme   VARCHAR(20) NOT NULL DEFAULT 'system',
  fx      TINYINT(1)  NOT NULL DEFAULT 1,
  FOREIGN KEY (user_id) REFERENCES inv_users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
