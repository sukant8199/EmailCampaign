-- Run this once on existing installations before using per-campaign SES senders.
ALTER TABLE campaigns ADD COLUMN from_email VARCHAR(190) NULL AFTER user_id;
