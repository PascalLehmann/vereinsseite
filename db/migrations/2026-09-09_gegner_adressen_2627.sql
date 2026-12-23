-- Spielort-Adressen der 8 Ligagegner 2026/2027 (recherchiert, Stand 2026-09-09).
-- Aktualisiert strasse/plz/ort in der gegner-Tabelle (Match per Name). Idempotent.
--
-- Mit UTF-8 einspielen (ß / Umlaute):
--   mysql --default-character-set=utf8mb4 ... < diese_datei.sql

SET NAMES utf8mb4;

UPDATE gegner SET strasse = 'Am Sportpark 5',      plz = '76131', ort = 'Karlsruhe'
  WHERE name = 'SSC Karlsruhe 1';

UPDATE gegner SET strasse = 'Stratthausweg 9',     plz = '76698', ort = 'Ubstadt-Weiher'
  WHERE name = 'DKC Schöner Kranz Ubstadt 2 (F)';

UPDATE gegner SET strasse = 'Huttenkreuzstraße 1', plz = '76275', ort = 'Ettlingen'
  WHERE name IN (
    'HKO Young Stars 3 (G)',
    'HKO Young Stars 4 (G)',
    'SV Phönix Ettlingen-Karlsruhe 2 (F)',
    'SV Phönix Ettlingen-Karlsruhe 5 (G)'
  );

UPDATE gegner SET strasse = 'Bleiche 1',           plz = '75203', ort = 'Königsbach-Stein'
  WHERE name = 'SG Königsbach 2 (G)';

UPDATE gegner SET strasse = 'Allmendstr. 60',      plz = '76275', ort = 'Ettlingen-Spessart'
  WHERE name = 'TSV Spessart 1 (G)';
