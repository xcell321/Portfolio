-- Import via phpMyAdmin OR: mysql -u root portfolio_db < schema.sql
CREATE DATABASE IF NOT EXISTS portfolio_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE portfolio_db;

CREATE TABLE IF NOT EXISTS admin_users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) UNIQUE NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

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
  sort_order INT DEFAULT 0
);

CREATE TABLE IF NOT EXISTS timeline (
  id INT AUTO_INCREMENT PRIMARY KEY,
  year VARCHAR(20) NOT NULL,
  title VARCHAR(150) NOT NULL,
  `desc` TEXT,
  tags VARCHAR(255) DEFAULT '',
  sort_order INT DEFAULT 0
);

CREATE TABLE IF NOT EXISTS certificates (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  org VARCHAR(150) DEFAULT '',
  `date` VARCHAR(30) DEFAULT '',
  verify_url VARCHAR(255) DEFAULT '#',
  emoji VARCHAR(10) DEFAULT '🏅'
);

CREATE TABLE IF NOT EXISTS messages (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL,
  company VARCHAR(150) DEFAULT '',
  need VARCHAR(255) DEFAULT '',
  budget VARCHAR(50) DEFAULT '',
  message TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE IF NOT EXISTS guestbook (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  message TEXT NOT NULL,
  color VARCHAR(12) NOT NULL DEFAULT 'lime',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
-- Idempotent for installs that already have the table (CREATE IF NOT EXISTS skips the body).
ALTER TABLE guestbook ADD COLUMN IF NOT EXISTS color VARCHAR(12) NOT NULL DEFAULT 'lime' AFTER message;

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

-- No default admin account (a shipped default password is a known-credential risk).
-- Create one yourself with a strong, unique password; store only the hash:
--   php -r "echo password_hash('your-strong-password', PASSWORD_DEFAULT), PHP_EOL;"
--   INSERT INTO admin_users (username,password_hash) VALUES ('admin','<paste-hash>');

INSERT IGNORE INTO projects (num,role,year,title,`desc`,long_desc,tags,live_url,emoji,image,image_mobile,sort_order) VALUES
('01','Open Source · Developer Tooling','2026','reviewer-harness','One harness for every AI coding agent — guardrail rules and skills synced to 8 runtimes.','reviewer-harness is a zero-dependency Node.js CLI that writes anti-breakage rules, skills and prompts into each AI coding runtime''s native format. One config syncs 15 skills and 6 rules to Claude Code, OpenCode, Gemini CLI, Cline and four more, with a secret scan that blocks the sync if a key leaks.','Node.js,JavaScript,CSS','https://reviewer-harness-landing.vercel.app/','🛡️','assets/img/work/reviewer-harness.webp','assets/img/work/reviewer-harness-mobile.webp',1),
('02','Personal · Web App','2026','Remotee','A universal remote control for your home devices, built end to end with PHP, CSS and JavaScript.','Remotee consolidates control of the devices you use every day into a single browser-based remote. Setup, pairing, and command dispatch share one surface, backed by a PHP, MySQL, CSS, and JavaScript stack designed to stay fast, secure, and easy to maintain.','PHP,MySQL,CSS,JavaScript','https://remotee.infinityfreeapp.com/','📱','assets/img/work/remotee.png','assets/img/work/remotee-mobile.png',2),
('03','Freelance · Web App','2025','Project Beta','Add/edit via Admin > Projects.','','PHP,JavaScript,CSS','#','📊','','',3),
('04','Personal · UI/UX','2025','Project Gamma','All text is yours to edit.','','Figma,PHP,MySQL','#','📝','','',4),
('05','Client Work · Website','2024','Project Delta','Showcase for client work.','','PHP,Bootstrap,MySQL','#','🏗️','','',5);
