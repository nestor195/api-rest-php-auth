CREATE DATABASE IF NOT EXISTS api_tareas CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE api_tareas;

CREATE TABLE IF NOT EXISTS users (
  u_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  u_name VARCHAR(100) NOT NULL,
  u_email VARCHAR(190) NOT NULL UNIQUE,
  u_password_hash VARCHAR(255) NOT NULL,
  u_created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Convención: cada columna lleva el prefijo de su tabla (users: u_, refresh_tokens: rt_, login_attempts: la_, tasks: t_).
-- Los refresh tokens se guardan hasheados (SHA-256), nunca en texto plano.
CREATE TABLE IF NOT EXISTS refresh_tokens (
  rt_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rt_user_id INT UNSIGNED NOT NULL,
  rt_token_hash CHAR(64) NOT NULL UNIQUE,
  rt_expires_at DATETIME NOT NULL,
  rt_revoked_at DATETIME NULL,
  rt_created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (rt_user_id) REFERENCES users(u_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS login_attempts (
  la_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  la_email VARCHAR(190) NOT NULL,
  la_ip VARCHAR(45) NOT NULL,
  la_created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email_time (la_email, la_created_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tasks (
  t_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  t_user_id INT UNSIGNED NOT NULL,
  t_title VARCHAR(200) NOT NULL,
  t_description TEXT NULL,
  t_status ENUM('pendiente','en_progreso','hecha') NOT NULL DEFAULT 'pendiente',
  t_due_date DATE NULL,
  t_created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  t_updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (t_user_id) REFERENCES users(u_id) ON DELETE CASCADE,
  INDEX idx_user_status (t_user_id, t_status)
) ENGINE=InnoDB;
