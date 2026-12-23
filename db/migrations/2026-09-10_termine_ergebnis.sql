-- Ergebnis-Erfassung an Ligaspiel-Terminen (aus unserer Sicht: wir vs. Gegner).
-- Idempotent.

SET @add := '';
SELECT GROUP_CONCAT(c SEPARATOR ', ') INTO @add FROM (
  SELECT 'ADD COLUMN mp_wir DECIMAL(3,1) DEFAULT NULL' c WHERE NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='termine' AND column_name='mp_wir')
  UNION ALL
  SELECT 'ADD COLUMN mp_gegner DECIMAL(3,1) DEFAULT NULL' WHERE NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='termine' AND column_name='mp_gegner')
  UNION ALL
  SELECT 'ADD COLUMN holz_wir INT DEFAULT NULL' WHERE NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='termine' AND column_name='holz_wir')
  UNION ALL
  SELECT 'ADD COLUMN holz_gegner INT DEFAULT NULL' WHERE NOT EXISTS (SELECT 1 FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='termine' AND column_name='holz_gegner')
) x;

SET @ddl := IF(@add IS NOT NULL AND @add <> '', CONCAT('ALTER TABLE termine ', @add), 'SELECT 1');
PREPARE s FROM @ddl; EXECUTE s; DEALLOCATE PREPARE s;
