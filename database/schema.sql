-- =============================================================================
-- Author: Mateusz Kostrzeński
-- Youth Council Initiative & Consultation Portal  --  database/schema.sql  (v2)
-- Import via phpMyAdmin (Import tab) or:  mysql -u root < database/schema.sql
--
-- Already imported the first version? Do NOT re-import this file.
-- Run database/migration_v2.sql instead (it upgrades your existing tables).
-- =============================================================================

-- Create database
CREATE DATABASE IF NOT EXISTS youth_council_portal
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE youth_council_portal;

-- Table 1: user accounts
-- Roles (each higher role includes the permissions of the lower ones):
--   member       submit ideas
--   coordinator  + add projects
--   board        + review initiatives (status, council comment, delete)
--   admin        + manage user accounts and roles
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('member', 'coordinator', 'board', 'admin') NOT NULL DEFAULT 'member',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Table 2: initiatives (ideas and projects) & voting counters
--   language : the language the initiative itself is written in (shown as a label)
--   type     : 'idea' (submitted by members) or 'project' (added by coordinators)
CREATE TABLE IF NOT EXISTS initiatives (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(150) NOT NULL,
  category VARCHAR(50) NOT NULL,
  description TEXT NOT NULL,
  author_name VARCHAR(100) NOT NULL,
  language ENUM('en', 'pl', 'ja', 'zh') NOT NULL DEFAULT 'en',
  type ENUM('idea', 'project') NOT NULL DEFAULT 'idea',
  status ENUM('submitted', 'under_review', 'approved', 'completed', 'rejected') NOT NULL DEFAULT 'submitted',
  council_comment TEXT NULL,
  votes_count INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- Table 3: who supported what (one row per user + initiative).
-- Lets users withdraw support and lets coordinators / board / admins see the voters.
-- ON DELETE CASCADE: deleting an initiative or an account removes its vote rows.
CREATE TABLE IF NOT EXISTS votes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  initiative_id INT NOT NULL,
  user_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_vote (initiative_id, user_id),
  CONSTRAINT fk_votes_initiative FOREIGN KEY (initiative_id) REFERENCES initiatives(id) ON DELETE CASCADE,
  CONSTRAINT fk_votes_user       FOREIGN KEY (user_id)       REFERENCES users(id)       ON DELETE CASCADE
) ENGINE=InnoDB;

-- -----------------------------------------------------------------------------
-- >>> SAMPLE (DEMO) DATA: the INSERT block below is only an example so the board
-- >>> is not empty at first. HOW TO REMOVE IT:
-- >>>   * before importing : delete this INSERT block (from "INSERT INTO initiatives"
-- >>>                        to its closing ");") and import the file;
-- >>>   * after importing  : use database/clear_sample_data.sql (ready-made queries),
-- >>>                        or delete the entries one by one in the Council Panel.
-- -----------------------------------------------------------------------------
-- Seed data: sample initiatives in four languages (inspired by local youth councils & NGOs)
INSERT INTO initiatives (title, category, description, author_name, language, type, status, council_comment, votes_count) VALUES
(
  'Night Bus Route Expansion for Students',
  'Public Transport',
  'Proposal to extend weekend night bus frequency near high schools and dormitories to improve student safety.',
  'Alex K.', 'en', 'idea', 'under_review',
  'Forwarded to the District Infrastructure Committee for consultation.',
  42
),
(
  'Free Cybersecurity & Digital Hygiene Workshops',
  'Education & IT',
  'Series of practical workshops for high school students covering phishing prevention, password management, and safe networking.',
  'Maya W.', 'en', 'project', 'approved',
  'Approved for the spring semester schedule in partnership with local youth NGOs.',
  67
),
(
  'Youth Participatory Micro-Grants Portal',
  'Civic Engagement',
  'Transparent online system allowing student councils to apply for small community event funding.',
  'Daniel R.', 'en', 'project', 'completed',
  'Implemented in the current term; 8 student projects funded so far.',
  95
),
(
  '24/7 Quiet Study Zones in District Libraries',
  'Education & IT',
  'Extending opening hours of selected public libraries during high school final exam periods.',
  'Sofia L.', 'en', 'idea', 'submitted',
  NULL,
  28
),
(
  'Bezpłatne korepetycje rówieśnicze w bibliotekach',
  'Education & IT',
  'Uczniowie starszych klas prowadziliby bezpłatne zajęcia wyrównawcze dla młodszych kolegów w bibliotekach miejskich po lekcjach.',
  'Kasia M.', 'pl', 'idea', 'under_review',
  'Przekazano do Komisji Edukacji w celu konsultacji.',
  23
),
(
  '地域の公園での清掃活動デー',
  'Environment',
  '学生会と地域のNGOが協力して、毎月第一土曜日に市内の公園で清掃活動を行う提案です。',
  'ユイ T.', 'ja', 'project', 'approved',
  '春学期の活動計画に組み込まれました。',
  31
),
(
  '校园开放日:青少年职业体验计划',
  'Civic Engagement',
  '与本地企业和社团合作,让高中生在假期参与为期一周的职业体验活动,了解不同行业。',
  '李明', 'zh', 'idea', 'submitted',
  NULL,
  17
),
(
  'Bicycle Parking and Repair Stations at Schools',
  'Environment',
  'Install covered bicycle racks and public repair stands near secondary schools to encourage low-emission commuting.',
  'Nina P.', 'en', 'idea', 'under_review',
  'Cost estimate requested from the City Roads Authority.',
  34
),
(
  'Open-Air School Sports Days in City Parks',
  'Culture & Sport',
  'Organise a yearly inter-school sports festival in city parks, run jointly by student councils and local sports clubs.',
  'Tomas B.', 'en', 'idea', 'submitted',
  NULL,
  19
);

-- No user accounts are seeded on purpose (never ship default passwords).
-- Create the first administrator with public/setup_admin.php.
