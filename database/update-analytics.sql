CREATE TABLE IF NOT EXISTS recipient_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipient_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('sent','delivered','opened','bounced','complained') NOT NULL,
  occurred_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  metadata JSON NULL,
  CONSTRAINT fk_event_recipient FOREIGN KEY (recipient_id) REFERENCES recipients(id) ON DELETE CASCADE,
  INDEX idx_event_day (event_type, occurred_at),
  INDEX idx_event_recipient (recipient_id, occurred_at)
) ENGINE=InnoDB;
