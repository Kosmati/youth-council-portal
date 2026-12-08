-- =============================================================================
-- Author: Mateusz Kostrzeński
-- migration_v2.sql  --  upgrade an EXISTING v1 database to v2
-- Run ONCE in phpMyAdmin: select the database "youth_council_portal" -> SQL tab
-- -> paste this file -> Go.   (Running it twice fails on the ADD COLUMN step.)
--
-- Changes:
--   users.role         : ('admin','councilor')  ->  ('member','coordinator','board','admin')
--                        existing 'councilor' accounts become 'board'
--   initiatives.language : new column (default 'en') - the language the initiative is written in
--   initiatives.type     : new column (default 'idea') - 'idea' or 'project'
-- Fresh installs do not need this file: database/schema.sql already contains v2.
-- =============================================================================

USE youth_council_portal;

-- 1) Roles: widen the ENUM first so old and new values are both valid ...
ALTER TABLE users
  MODIFY role ENUM('admin', 'councilor', 'member', 'coordinator', 'board') NOT NULL DEFAULT 'member';

-- ... convert the old role ...
UPDATE users SET role = 'board' WHERE role = 'councilor';

-- ... then narrow the ENUM to the final list.
ALTER TABLE users
  MODIFY role ENUM('member', 'coordinator', 'board', 'admin') NOT NULL DEFAULT 'member';

-- 2) Initiatives: language label and idea/project type
ALTER TABLE initiatives
  ADD COLUMN language ENUM('en', 'pl', 'ja', 'zh') NOT NULL DEFAULT 'en' AFTER author_name,
  ADD COLUMN type ENUM('idea', 'project') NOT NULL DEFAULT 'idea' AFTER language;

-- Optional: treat already approved / completed entries as projects.
-- UPDATE initiatives SET type = 'project' WHERE status IN ('approved', 'completed');
