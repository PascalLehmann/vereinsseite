-- Automatische Saisonbestenliste aus Sportwinner (command=GetSchnitt).
--  * saisons.sw_liga_id         : Sportwinner-Liga der Saison (Gegenstueck zu sw_saison_id)
--  * saison_bestenliste_cache   : je interner Saison ein JSON-Schnappschuss der
--    Einzelwertung (Spieler, Spiele, Schnitt, bestes Einzelergebnis), woechentlich
--    montags im Zeitraum 01.09.-01.05. aktualisiert.
-- Zurueckliegende Saisons (22/23-25/26) liegen fest in data/bestenliste_historie.php.
-- Idempotent gehalten. WICHTIG: mit  mysql --default-character-set=utf8mb4  einspielen.

-- 1. saisons.sw_liga_id ------------------------------------------------------
SET @col_exists := (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'saisons' AND column_name = 'sw_liga_id'
);
SET @ddl := IF(@col_exists = 0,
  'ALTER TABLE `saisons` ADD COLUMN `sw_liga_id` VARCHAR(50) DEFAULT NULL AFTER `sw_saison_id`',
  'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;

-- 2. Aktuelle Saison 26/27 auf die Sportwinner-IDs der 6er-Liga Sued setzen -----
--    (Sportwinner-Saison 12 = Spieljahr 2026, Liga 4215 = "Gemischt - 6er-Liga Sued";
--     Team "SG ESG Karlsruhe / 9Killer 3 (G)"). system_settings.sportwinner_* bleibt
--     bewusst unangetastet – die oeffentliche Tabelle darf der letzten Saison
--     hinterherhaengen, die Bestenliste nicht.
UPDATE `saisons`
   SET `sw_saison_id` = '12',
       `sw_liga_id`   = '4215'
 WHERE `ist_aktuell` = 1 AND `label` = '26/27';

-- 3. Cache-Tabelle ----------------------------------------------------------
CREATE TABLE IF NOT EXISTS `saison_bestenliste_cache` (
  `saison_id`       INT NOT NULL,
  `daten`           JSON NOT NULL,
  `aktualisiert_am` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`saison_id`),
  CONSTRAINT `fk_blc_saison` FOREIGN KEY (`saison_id`) REFERENCES `saisons` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
