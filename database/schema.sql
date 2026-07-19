CREATE DATABASE IF NOT EXISTS email_campaign CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE email_campaign;

CREATE TABLE users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','user') NOT NULL DEFAULT 'user',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE campaigns (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL,
  from_email VARCHAR(190) NULL,
  name VARCHAR(150) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  html_body MEDIUMTEXT NOT NULL,
  status ENUM('draft','queued','sending','completed','paused') NOT NULL DEFAULT 'draft',
  locked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  started_at DATETIME NULL,
  completed_at DATETIME NULL,
  CONSTRAINT fk_campaign_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_campaign_worker (status, locked_at)
) ENGINE=InnoDB;

CREATE TABLE recipients (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id BIGINT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  name VARCHAR(150) NULL,
  unsubscribe_token CHAR(64) NOT NULL UNIQUE,
  status ENUM('pending','sent','failed','unsubscribed','bounced','complained') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  ses_message_id VARCHAR(255) NULL,
  error_message VARCHAR(500) NULL,
  sent_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_recipient_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
  UNIQUE KEY uq_campaign_email (campaign_id, email),
  INDEX idx_recipient_worker (campaign_id, status)
) ENGINE=InnoDB;


CREATE TABLE recipient_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('sent','delivered','opened','bounced','complained') NOT NULL,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  metadata JSON NULL,
  CONSTRAINT fk_event_recipient FOREIGN KEY (recipient_id) REFERENCES recipients(id) ON DELETE CASCADE,
  INDEX idx_event_day (event_type, occurred_at),
  INDEX idx_event_recipient (recipient_id, occurred_at)
) ENGINE=InnoDB;

CREATE TABLE user_sender_settings (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED NOT NULL UNIQUE,
  smtp_host VARCHAR(190) NOT NULL DEFAULT 'smtp.gmail.com',
  smtp_port SMALLINT UNSIGNED NOT NULL DEFAULT 587,
  smtp_username VARCHAR(190) NOT NULL,
  smtp_password_encrypted TEXT NOT NULL,
  from_email VARCHAR(190) NOT NULL,
  from_name VARCHAR(150) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_sender_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
