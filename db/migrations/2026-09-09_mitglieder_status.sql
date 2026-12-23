-- Mitglieder-Status: aktiv / passiv / ausgeschieden (vorher nur ist_aktiv 1/0).
-- `ist_aktiv` bleibt als Spiegel erhalten (1 nur bei status='aktiv'), damit älterer
-- Code weiter funktioniert. Idempotent.

SET NAMES utf8mb4;

SET @col := (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'mitglieder' AND column_name = 'status'
);

SET @ddl := IF(@col = 0,
  "ALTER TABLE mitglieder ADD COLUMN status VARCHAR(20) NOT NULL DEFAULT 'aktiv' AFTER ist_aktiv",
  "SELECT 1");
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;

-- Backfill nur beim ersten Lauf (Spalte gerade erst angelegt)
SET @bf := IF(@col = 0,
  "UPDATE mitglieder SET status = IF(ist_aktiv = 1, 'aktiv', 'passiv')",
  "SELECT 1");
PREPARE s FROM @bf; EXECUTE s; DEALLOCATE PREPARE s;

-- ist_aktiv als Spiegel von status halten (status = führendes Feld). Selbstheilend
-- gegen Drift; bei jedem Lauf ausführbar.
UPDATE mitglieder SET ist_aktiv = IF(status = 'aktiv', 1, 0);
