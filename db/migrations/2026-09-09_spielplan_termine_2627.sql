-- 16 Ligaspiel-Termine der SG ESG Karlsruhe / 9 Killer 3 (G), Saison 26/27
-- (NBKV 6er-Liga Süd gemischt 2026/2027, Spielwoche 4 + 13 = spielfrei -> nicht enthalten).
-- Idempotent: pro (Saison 26/27, sw_spieltag) wird nur eingefügt, wenn noch kein Ligaspiel existiert.
--
-- WICHTIG mit UTF-8 einspielen (Umlaute in Schöner/Phönix):
--   mysql --default-character-set=utf8mb4 ... < diese_datei.sql

SET NAMES utf8mb4;

SET @saison := (SELECT id FROM saisons WHERE label = '26/27' LIMIT 1);

INSERT INTO termine (typ, titel, termin_datum, uhrzeit, heimspiel, gegner_id, treffpunkt_zeit, sw_spieltag, saison_id)
SELECT x.typ, x.titel, x.termin_datum, x.uhrzeit, x.heimspiel,
       (SELECT g.id FROM gegner g WHERE g.name = x.gegner_name LIMIT 1),
       x.treffpunkt_zeit, x.sw_spieltag, @saison
FROM (
              SELECT 'spiel' AS typ, 'Heimspiel gegen HKO Young Stars 3 (G)'                 AS titel, '2026-09-19' AS termin_datum, '13:30:00' AS uhrzeit, 1 AS heimspiel, 'HKO Young Stars 3 (G)'               AS gegner_name, CAST(NULL AS TIME) AS treffpunkt_zeit, 1  AS sw_spieltag
    UNION ALL SELECT 'spiel', 'Auswärtsspiel gegen HKO Young Stars 4 (G)',                        '2026-09-26', '12:00:00', 0, 'HKO Young Stars 4 (G)',                '10:30:00', 2
    UNION ALL SELECT 'spiel', 'Heimspiel gegen TSV Spessart 1 (G)',                               '2026-10-03', '13:30:00', 1, 'TSV Spessart 1 (G)',                   NULL,       3
    UNION ALL SELECT 'spiel', 'Heimspiel gegen SV Phönix Ettlingen-Karlsruhe 2 (F)',             '2026-10-31', '13:30:00', 1, 'SV Phönix Ettlingen-Karlsruhe 2 (F)',  NULL,       5
    UNION ALL SELECT 'spiel', 'Auswärtsspiel gegen SG Königsbach 2 (G)',                          '2026-11-07', '11:30:00', 0, 'SG Königsbach 2 (G)',                  '10:00:00', 6
    UNION ALL SELECT 'spiel', 'Heimspiel gegen SV Phönix Ettlingen-Karlsruhe 5 (G)',             '2026-11-14', '13:30:00', 1, 'SV Phönix Ettlingen-Karlsruhe 5 (G)',  NULL,       7
    UNION ALL SELECT 'spiel', 'Heimspiel gegen SSC Karlsruhe 1',                                  '2026-11-28', '13:30:00', 1, 'SSC Karlsruhe 1',                      NULL,       8
    UNION ALL SELECT 'spiel', 'Auswärtsspiel gegen DKC Schöner Kranz Ubstadt 2 (F)',             '2026-12-13', '11:00:00', 0, 'DKC Schöner Kranz Ubstadt 2 (F)',      '09:30:00', 9
    UNION ALL SELECT 'spiel', 'Auswärtsspiel gegen HKO Young Stars 3 (G)',                        '2027-01-09', '15:30:00', 0, 'HKO Young Stars 3 (G)',                '14:00:00', 10
    UNION ALL SELECT 'spiel', 'Heimspiel gegen HKO Young Stars 4 (G)',                            '2027-01-16', '13:30:00', 1, 'HKO Young Stars 4 (G)',                NULL,       11
    UNION ALL SELECT 'spiel', 'Auswärtsspiel gegen TSV Spessart 1 (G)',                           '2027-01-23', '15:30:00', 0, 'TSV Spessart 1 (G)',                   '14:00:00', 12
    UNION ALL SELECT 'spiel', 'Auswärtsspiel gegen SV Phönix Ettlingen-Karlsruhe 2 (F)',         '2027-03-07', '10:30:00', 0, 'SV Phönix Ettlingen-Karlsruhe 2 (F)',  '09:00:00', 14
    UNION ALL SELECT 'spiel', 'Heimspiel gegen SG Königsbach 2 (G)',                              '2027-03-13', '13:30:00', 1, 'SG Königsbach 2 (G)',                  NULL,       15
    UNION ALL SELECT 'spiel', 'Auswärtsspiel gegen SV Phönix Ettlingen-Karlsruhe 5 (G)',         '2027-03-21', '10:30:00', 0, 'SV Phönix Ettlingen-Karlsruhe 5 (G)',  '09:00:00', 16
    UNION ALL SELECT 'spiel', 'Auswärtsspiel gegen SSC Karlsruhe 1',                              '2027-04-10', '14:00:00', 0, 'SSC Karlsruhe 1',                      '12:30:00', 17
    UNION ALL SELECT 'spiel', 'Heimspiel gegen DKC Schöner Kranz Ubstadt 2 (F)',                 '2027-04-17', '13:30:00', 1, 'DKC Schöner Kranz Ubstadt 2 (F)',      NULL,       18
) AS x
WHERE @saison IS NOT NULL
  AND NOT EXISTS (
    SELECT 1 FROM termine t
    WHERE t.typ = 'spiel' AND t.saison_id = @saison AND t.sw_spieltag = x.sw_spieltag
  );
