-- Saison-Verwaltung: eigene Saison-Tabelle, n:m zu Gegner, Saison am Ligaspiel-Termin.
-- Idempotent gehalten, damit ein zweiter Lauf (lokal / Produktion) nicht crasht.

-- 1. Saison-Stammdaten
CREATE TABLE IF NOT EXISTS `saisons` (
  `id`          INT NOT NULL AUTO_INCREMENT,
  `label`       VARCHAR(20)  NOT NULL,            -- Anzeige, z.B. "25/26"
  `start_jahr`  SMALLINT     NOT NULL,            -- 2025  (Sortierung / "aktuell"-Logik)
  `ist_aktuell` TINYINT(1)   NOT NULL DEFAULT 0,  -- genau eine Saison = 1
  `sortierung`  INT          NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_saisons_label` (`label`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Zuordnung Gegner <-> Saison (ein Gegner kann in mehreren Saisons spielen)
CREATE TABLE IF NOT EXISTS `gegner_saison` (
  `gegner_id` INT NOT NULL,
  `saison_id` INT NOT NULL,
  PRIMARY KEY (`gegner_id`, `saison_id`),
  KEY `idx_gs_saison` (`saison_id`),
  CONSTRAINT `fk_gs_gegner` FOREIGN KEY (`gegner_id`) REFERENCES `gegner` (`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_gs_saison` FOREIGN KEY (`saison_id`) REFERENCES `saisons` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Saison am Termin (nur fuer Ligaspiele relevant)
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'termine' AND column_name = 'saison_id'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `termine` ADD COLUMN `saison_id` INT DEFAULT NULL',
  'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;

SET @fk_exists := (
  SELECT COUNT(*) FROM information_schema.table_constraints
  WHERE table_schema = DATABASE() AND table_name = 'termine' AND constraint_name = 'fk_termine_saison'
);
SET @ddl := IF(@fk_exists = 0,
  'ALTER TABLE `termine` ADD CONSTRAINT `fk_termine_saison` FOREIGN KEY (`saison_id`) REFERENCES `saisons` (`id`) ON DELETE SET NULL',
  'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;

-- 4. Seed: aktuelle + letzte Saison
INSERT INTO `saisons` (`label`, `start_jahr`, `ist_aktuell`, `sortierung`) VALUES
  ('25/26', 2025, 1, 1),
  ('26/27', 2026, 0, 2)
ON DUPLICATE KEY UPDATE `label` = VALUES(`label`);

-- 5. Bestandsdaten auf 25/26
INSERT IGNORE INTO `gegner_saison` (`gegner_id`, `saison_id`)
  SELECT g.`id`, s.`id`
  FROM `gegner` g
  CROSS JOIN `saisons` s
  WHERE s.`label` = '25/26';

UPDATE `termine`
  SET `saison_id` = (SELECT `id` FROM `saisons` WHERE `label` = '25/26')
  WHERE `typ` = 'spiel' AND `saison_id` IS NULL;
