-- Import via phpMyAdmin OR: mysql -u root portfolio_db < schema.sql
CREATE DATABASE IF NOT EXISTS portfolio_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE portfolio_db;

CREATE TABLE IF NOT EXISTS projects (
  id INT AUTO_INCREMENT PRIMARY KEY,
  num VARCHAR(10) DEFAULT '01',
  role VARCHAR(100) DEFAULT '',
  year VARCHAR(10) DEFAULT '',
  title VARCHAR(150) NOT NULL,
  `desc` TEXT,
  long_desc TEXT,
  tags VARCHAR(255) DEFAULT '',
  live_url VARCHAR(255) DEFAULT '#',
  case_url VARCHAR(255) DEFAULT '#',
  emoji VARCHAR(10) DEFAULT '🚀',
  image VARCHAR(255) DEFAULT '',
  image_mobile VARCHAR(255) DEFAULT '',
  sort_order INT DEFAULT 0,
  KEY sort_order (sort_order)
);

CREATE TABLE IF NOT EXISTS timeline (
  id INT AUTO_INCREMENT PRIMARY KEY,
  year VARCHAR(20) NOT NULL,
  title VARCHAR(150) NOT NULL,
  `desc` TEXT,
  tags VARCHAR(255) DEFAULT '',
  sort_order INT DEFAULT 0,
  KEY sort_order (sort_order)
);

CREATE TABLE IF NOT EXISTS certificates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  org VARCHAR(150) DEFAULT '',
  `date` VARCHAR(30) DEFAULT '',
  verify_url VARCHAR(255) DEFAULT '#',
  image VARCHAR(255) DEFAULT '',
  icon VARCHAR(30) DEFAULT 'award',
  emoji VARCHAR(10) DEFAULT '🏅'
);
-- Portable column migrations (information_schema + PREPARE works on MySQL 8 and MariaDB).
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE certificates ADD COLUMN image VARCHAR(255) DEFAULT '''' AFTER verify_url', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificates' AND COLUMN_NAME = 'image');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE certificates ADD COLUMN icon VARCHAR(30) DEFAULT ''award'' AFTER image', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'certificates' AND COLUMN_NAME = 'icon');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  company VARCHAR(150) DEFAULT '',
  need VARCHAR(255) DEFAULT '',
  budget VARCHAR(50) DEFAULT '',
  message TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY created_at (created_at)
);

CREATE TABLE IF NOT EXISTS guestbook (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  message TEXT NOT NULL,
  color VARCHAR(12) NOT NULL DEFAULT 'lime',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
-- Idempotent for installs that already have the table (CREATE IF NOT EXISTS skips the body).
SET @sql = (SELECT IF(COUNT(*) = 0, 'ALTER TABLE guestbook ADD COLUMN color VARCHAR(12) NOT NULL DEFAULT ''lime'' AFTER message', 'DO 0') FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guestbook' AND COLUMN_NAME = 'color');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

CREATE TABLE IF NOT EXISTS site_likes (
  id INT PRIMARY KEY DEFAULT 1,
  total INT DEFAULT 0
);
INSERT IGNORE INTO site_likes (id,total) VALUES (1,0);

-- 1 per person: voter hash = sha256(IP + User-Agent), 1 row = 1 person
CREATE TABLE IF NOT EXISTS site_like_voters (
  voter_hash CHAR(64) PRIMARY KEY,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Emoji reaction bar. NB: the emoji column must use the binary collation —
-- utf8mb4_unicode_ci treats U+1F44F/U+1F525/U+1F90D as equal (unassigned in its
-- tables), which makes the PRIMARY KEY collide and silently drops rows.
CREATE TABLE IF NOT EXISTS reactions (
  emoji VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin PRIMARY KEY,
  total INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO reactions (emoji,total) VALUES ('👏',0),('🔥',0),('🤍',0);

-- live feed of reactions so other visitors can see the floating emoji
CREATE TABLE IF NOT EXISTS reaction_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  emoji VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL,
  session_id VARCHAR(64) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  KEY created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- presence: one row per open tab, refreshed on each poll
CREATE TABLE IF NOT EXISTS presence (
  session_id VARCHAR(64) PRIMARY KEY,
  last_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY last_seen (last_seen)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- No default admin account: admin login uses ADMIN_PASSWORD_HASH from .env.

INSERT INTO projects (num,role,year,title,`desc`,long_desc,tags,live_url,emoji,image,image_mobile,sort_order)
SELECT * FROM (SELECT
'01' AS num,'Open Source · Developer Tooling' AS role,'2026' AS year,'reviewer-harness' AS title,'One harness for every AI coding agent — guardrail rules and skills synced to 8 runtimes.' AS `desc`,'reviewer-harness is a zero-dependency Node.js CLI that writes anti-breakage rules, skills and prompts into each AI coding runtime''s native format. One config syncs 15 skills and 6 rules to Claude Code, OpenCode, Gemini CLI, Cline and four more, with a secret scan that blocks the sync if a key leaks.' AS long_desc,'Node.js,JavaScript,CSS' AS tags,'https://reviewer-harness-landing.vercel.app/' AS live_url,'🛡️' AS emoji,'assets/img/work/reviewer-harness.webp' AS image,'assets/img/work/reviewer-harness-mobile.webp' AS image_mobile,1 AS sort_order
UNION ALL SELECT '02','Personal · Web App','2026','Remotee','A universal remote control for your home devices, built end to end with PHP, CSS and JavaScript.','Remotee consolidates control of the devices you use every day into a single browser-based remote. Setup, pairing, and command dispatch share one surface, backed by a PHP, MySQL, CSS, and JavaScript stack designed to stay fast, secure, and easy to maintain.','PHP,MySQL,CSS,JavaScript','https://remotee.infinityfreeapp.com/','📱','assets/img/work/remotee.png','assets/img/work/remotee-mobile.png',2
) AS seed
WHERE NOT EXISTS (SELECT 1 FROM projects WHERE title = seed.title);
