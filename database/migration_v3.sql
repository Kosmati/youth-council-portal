-- =============================================================================
-- Author: Mateusz Kostrzeński
-- migration_v3.sql  --  per-account votes (withdraw support + "who supported")
-- Run ONCE in phpMyAdmin: select the database "youth_council_portal" -> SQL tab
-- -> paste this file -> Go.   (Needs v2 already applied.)
--
-- Adds the `votes` table. Existing votes_count numbers are KEPT as they are; they
-- simply have no account attached (the page shows them as "earlier votes without
-- an account"). From now on every support is tied to the user who gave it.
-- Fresh installs do not need this file: schema.sql already contains it.
-- =============================================================================

USE youth_council_portal;

CREATE TABLE IF NOT EXISTS votes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  initiative_id INT NOT NULL,
  user_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_vote (initiative_id, user_id),
  CONSTRAINT fk_votes_initiative FOREIGN KEY (initiative_id) REFERENCES initiatives(id) ON DELETE CASCADE,
  CONSTRAINT fk_votes_user       FOREIGN KEY (user_id)       REFERENCES users(id)       ON DELETE CASCADE
) ENGINE=InnoDB;
