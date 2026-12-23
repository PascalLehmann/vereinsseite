<?php
/**
 * Helfer rund um die Saison-Verwaltung.
 * Erwartet eine offene PDO-Verbindung ($pdo aus db.php).
 */

/**
 * Alle Saisons, sortiert (neueste zuerst).
 * @return array<int,array{id:int,label:string,start_jahr:int,ist_aktuell:int,sortierung:int}>
 */
function getSaisons(PDO $pdo): array
{
    static $cache = null;
    if ($cache === null) {
        $cache = $pdo->query(
            "SELECT id, label, start_jahr, ist_aktuell, sortierung
             FROM saisons
             ORDER BY sortierung DESC, start_jahr DESC, label DESC"
        )->fetchAll(PDO::FETCH_ASSOC);
    }
    return $cache;
}

/**
 * ID der als "aktuell" markierten Saison (Fallback: neueste vorhandene).
 */
function getAktuelleSaisonId(PDO $pdo): ?int
{
    foreach (getSaisons($pdo) as $s) {
        if (!empty($s['ist_aktuell'])) {
            return (int) $s['id'];
        }
    }
    $alle = getSaisons($pdo);
    return $alle ? (int) $alle[0]['id'] : null;
}

/**
 * Label einer Saison-ID, oder null.
 */
function getSaisonLabel(PDO $pdo, $saisonId): ?string
{
    if (!$saisonId) {
        return null;
    }
    foreach (getSaisons($pdo) as $s) {
        if ((int) $s['id'] === (int) $saisonId) {
            return $s['label'];
        }
    }
    return null;
}

/**
 * Saison-IDs, denen ein Gegner zugeordnet ist.
 * @return int[]
 */
function getSaisonIdsFuerGegner(PDO $pdo, $gegnerId): array
{
    if (!$gegnerId) {
        return [];
    }
    $stmt = $pdo->prepare("SELECT saison_id FROM gegner_saison WHERE gegner_id = ?");
    $stmt->execute([$gegnerId]);
    return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Setzt die Saison-Zuordnung eines Gegners neu (loescht alte, schreibt uebergebene).
 * @param int[] $saisonIds
 */
function setSaisonIdsFuerGegner(PDO $pdo, int $gegnerId, array $saisonIds): void
{
    $pdo->prepare("DELETE FROM gegner_saison WHERE gegner_id = ?")->execute([$gegnerId]);
    $saisonIds = array_values(array_unique(array_filter(array_map('intval', $saisonIds))));
    if (!$saisonIds) {
        return;
    }
    $ins = $pdo->prepare("INSERT IGNORE INTO gegner_saison (gegner_id, saison_id) VALUES (?, ?)");
    foreach ($saisonIds as $sid) {
        $ins->execute([$gegnerId, $sid]);
    }
}

/**
 * Gegnerliste inkl. der zugeordneten Saison-IDs als kommaseparierter String ("saison_ids").
 * Fuer die Dropdowns im Termin-Formular (clientseitige Filterung).
 */
function getGegnerMitSaisons(PDO $pdo): array
{
    return $pdo->query(
        "SELECT g.id, g.name, g.spielzeit,
                COALESCE(GROUP_CONCAT(gs.saison_id ORDER BY gs.saison_id), '') AS saison_ids
         FROM gegner g
         LEFT JOIN gegner_saison gs ON gs.gegner_id = g.id
         GROUP BY g.id, g.name, g.spielzeit
         ORDER BY g.name"
    )->fetchAll(PDO::FETCH_ASSOC);
}
