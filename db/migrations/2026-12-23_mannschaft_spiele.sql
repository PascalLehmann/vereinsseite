-- Mannschaftsrekorde (Heim / Auswaerts) ueber alle Saisons.
-- Der Bestenlisten-Import durchsucht alle Sportwinner-Saisons und -Ligen und legt jedes
-- gespielte Spiel einer unserer Mannschaften mit Mannschafts-Holz hier ab
-- (mannschaftsrekord_helper.php). Daraus werden Heim- und Auswaertsrekord ermittelt.
--
-- Die Tabelle wird beim ersten Import auch automatisch angelegt (CREATE TABLE IF NOT
-- EXISTS im Helfer) – diese Datei dokumentiert das Schema und erlaubt manuelles Einspielen.
-- Idempotent. WICHTIG: mit  mysql --default-character-set=utf8mb4  einspielen.

CREATE TABLE IF NOT EXISTS `system_settings` (
  `setting_key`   VARCHAR(50) PRIMARY KEY,
  `setting_value` VARCHAR(255)
);

CREATE TABLE IF NOT EXISTS `mannschaft_spiele` (
  `sw_spiel_id`     INT NOT NULL,                     -- Sportwinner-Spiel-ID
  `sw_saison_id`    VARCHAR(10)  NOT NULL,
  `sw_liga_id`      VARCHAR(20)  NOT NULL,
  `liga`            VARCHAR(150) NOT NULL DEFAULT '',
  `spieltag`        SMALLINT NULL,
  `spiel_datum`     DATE NULL,
  `heimspiel`       TINYINT(1)   NOT NULL,            -- 1 = unsere Mannschaft spielte zu Hause
  `mannschaft`      VARCHAR(150) NOT NULL DEFAULT '', -- z.B. "SG ESG Karlsruhe / 9Killer 1"
  `gegner`          VARCHAR(150) NOT NULL DEFAULT '',
  `holz_wir`        INT NULL,                         -- Mannschafts-Holz (NULL = Details nicht abrufbar)
  `holz_gegner`     INT NULL,
  `mp_wir`          DECIMAL(4,1) NULL,
  `mp_gegner`       DECIMAL(4,1) NULL,
  `ist_120`         TINYINT(1)   NOT NULL DEFAULT 0,  -- nur 120-Wurf-Spiele zaehlen fuer Rekorde
  `holz_versuche`   TINYINT      NOT NULL DEFAULT 0,  -- erfolglose Detail-Abrufe (Parken nach 3)
  `aktualisiert_am` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`sw_spiel_id`),
  KEY `idx_ms_rekord` (`heimspiel`, `ist_120`, `holz_wir`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
