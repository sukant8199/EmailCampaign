ALTER TABLE users ADD COLUMN role ENUM('admin','user') NOT NULL DEFAULT 'user' AFTER password;
UPDATE users SET role='admin' ORDER BY id LIMIT 1;
