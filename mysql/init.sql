-- Initialize database schema and seed data
CREATE TABLE IF NOT EXISTS notes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(255) NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Idempotent seed rows (won't duplicate on re-run)
INSERT INTO notes (title, body)
SELECT 'Welcome', 'Your LAMP stack is up!'
WHERE NOT EXISTS (
  SELECT 1 FROM notes WHERE title = 'Welcome' AND body = 'Your LAMP stack is up!'
);

INSERT INTO notes (title, body)
SELECT 'Dockerized', 'This data is seeded from mysql/init.sql'
WHERE NOT EXISTS (
  SELECT 1 FROM notes WHERE title = 'Dockerized' AND body = 'This data is seeded from mysql/init.sql'
);

-- Prometheus MySQL exporter user (dev only)
CREATE USER IF NOT EXISTS 'exporter'@'%' IDENTIFIED BY 'exporter_password';
GRANT PROCESS, REPLICATION CLIENT, SELECT ON *.* TO 'exporter'@'%';
FLUSH PRIVILEGES;
