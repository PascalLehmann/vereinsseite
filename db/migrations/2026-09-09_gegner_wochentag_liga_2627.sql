-- Wochentag am Gegner (Tag des Spiels gegen uns = Heimspieltag des Gegners)
-- + Anlegen der 8 Ligagegner der 6er-Liga Süd gemischt 2026/2027, zugeordnet zu Saison 26/27.
-- Idempotent.
--
-- WICHTIG: mit UTF-8 einspielen, sonst werden die Umlaute doppelt kodiert:
--   mysql --default-character-set=utf8mb4 ... < diese_datei.sql

SET NAMES utf8mb4;

-- 1. Spalte wochentag
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'gegner' AND column_name = 'wochentag'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `gegner` ADD COLUMN `wochentag` VARCHAR(10) DEFAULT NULL AFTER `spielzeit`',
  'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. Gegner anlegen (nur wenn Name noch nicht existiert)
INSERT INTO `gegner` (`name`, `spielzeit`, `wochentag`, `bahnen`)
SELECT * FROM (SELECT 'SSC Karlsruhe 1'                    , '14:00:00', 'Samstag', '1-4') t
WHERE NOT EXISTS (SELECT 1 FROM `gegner` WHERE `name` = 'SSC Karlsruhe 1');

INSERT INTO `gegner` (`name`, `spielzeit`, `wochentag`, `bahnen`)
SELECT * FROM (SELECT 'DKC Schöner Kranz Ubstadt 2 (F)'    , '11:00:00', 'Sonntag', '1-4') t
WHERE NOT EXISTS (SELECT 1 FROM `gegner` WHERE `name` = 'DKC Schöner Kranz Ubstadt 2 (F)');

INSERT INTO `gegner` (`name`, `spielzeit`, `wochentag`, `bahnen`)
SELECT * FROM (SELECT 'HKO Young Stars 3 (G)'              , '15:30:00', 'Samstag', '5-8') t
WHERE NOT EXISTS (SELECT 1 FROM `gegner` WHERE `name` = 'HKO Young Stars 3 (G)');

INSERT INTO `gegner` (`name`, `spielzeit`, `wochentag`, `bahnen`)
SELECT * FROM (SELECT 'HKO Young Stars 4 (G)'              , '12:00:00', 'Samstag', '5-8') t
WHERE NOT EXISTS (SELECT 1 FROM `gegner` WHERE `name` = 'HKO Young Stars 4 (G)');

INSERT INTO `gegner` (`name`, `spielzeit`, `wochentag`, `bahnen`)
SELECT * FROM (SELECT 'SG Königsbach 2 (G)'               , '11:30:00', 'Samstag', '1-4') t
WHERE NOT EXISTS (SELECT 1 FROM `gegner` WHERE `name` = 'SG Königsbach 2 (G)');

INSERT INTO `gegner` (`name`, `spielzeit`, `wochentag`, `bahnen`)
SELECT * FROM (SELECT 'SV Phönix Ettlingen-Karlsruhe 2 (F)', '10:30:00', 'Sonntag', '5-8') t
WHERE NOT EXISTS (SELECT 1 FROM `gegner` WHERE `name` = 'SV Phönix Ettlingen-Karlsruhe 2 (F)');

INSERT INTO `gegner` (`name`, `spielzeit`, `wochentag`, `bahnen`)
SELECT * FROM (SELECT 'SV Phönix Ettlingen-Karlsruhe 5 (G)', '10:30:00', 'Sonntag', '1-4') t
WHERE NOT EXISTS (SELECT 1 FROM `gegner` WHERE `name` = 'SV Phönix Ettlingen-Karlsruhe 5 (G)');

INSERT INTO `gegner` (`name`, `spielzeit`, `wochentag`, `bahnen`)
SELECT * FROM (SELECT 'TSV Spessart 1 (G)'                 , '15:30:00', 'Samstag', '1-4') t
WHERE NOT EXISTS (SELECT 1 FROM `gegner` WHERE `name` = 'TSV Spessart 1 (G)');

-- 3. Zuordnung zu Saison 26/27
INSERT IGNORE INTO `gegner_saison` (`gegner_id`, `saison_id`)
SELECT g.`id`, s.`id`
FROM `gegner` g
CROSS JOIN `saisons` s
WHERE s.`label` = '26/27'
  AND g.`name` IN (
    'SSC Karlsruhe 1',
    'DKC Schöner Kranz Ubstadt 2 (F)',
    'HKO Young Stars 3 (G)',
    'HKO Young Stars 4 (G)',
    'SG Königsbach 2 (G)',
    'SV Phönix Ettlingen-Karlsruhe 2 (F)',
    'SV Phönix Ettlingen-Karlsruhe 5 (G)',
    'TSV Spessart 1 (G)'
  );
