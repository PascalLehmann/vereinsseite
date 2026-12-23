<?php
/**
 * Strukturierte Daten (JSON-LD, schema.org) fuer Suchmaschinen.
 *
 * Wird von templates/header.php eingebunden. Zwei Bloecke:
 *  - SportsClub: auf jeder Seite, beschreibt den Verein (Name, Anschrift, Kontakt).
 *  - SportsEvent: nur auf der Termin-Seite, damit Google die Spieltage als Events
 *    kennt (Chance auf Event-Rich-Results in der Suche).
 *
 * Die Seite setzt vor dem Einbinden des Headers optional:
 *   $strukturierteTermine = [...]   // Termin-Zeilen fuer die Event-Liste
 */

/**
 * Baut den SportsClub-Block.
 */
function jsonLdVerein(array $verein, string $basisUrl): array
{
    return [
        '@context' => 'https://schema.org',
        '@type' => 'SportsClub',
        'name' => $verein['name'],
        'sport' => 'Kegeln',
        'url' => $basisUrl . '/',
        'logo' => $basisUrl . '/assets/img/verein/logo-512.png',
        'image' => $basisUrl . '/assets/img/verein/og-image.jpg',
        'email' => $verein['email'],
        'telephone' => $verein['telefon'],
        'address' => [
            '@type' => 'PostalAddress',
            'streetAddress' => $verein['strasse'],
            'postalCode' => $verein['plz'],
            'addressLocality' => $verein['ort'],
            'addressCountry' => 'DE',
        ],
    ];
}

/**
 * Baut die SportsEvent-Liste aus Termin-Zeilen.
 *
 * @param array $termine Zeilen aus `termine` (inkl. gegner_name/strasse/plz/gegner_ort)
 * @param array $verein  Vereins-Stammdaten (= Heimspieladresse)
 * @return array<int,array<string,mixed>>
 */
function jsonLdTermine(array $termine, array $verein, string $basisUrl): array
{
    $events = [];

    foreach ($termine as $t) {
        if (($t['typ'] ?? '') !== 'spiel' || empty($t['termin_datum'])) {
            continue;
        }

        $heim = !empty($t['heimspiel']);
        $gegner = $t['gegner_name'] ?? 'Gegner';
        $start = $t['termin_datum'] . ($t['uhrzeit'] ? 'T' . substr($t['uhrzeit'], 0, 8) : '');

        $ort = $heim
            ? [
                'name' => $verein['name'],
                'strasse' => $verein['strasse'],
                'plz' => $verein['plz'],
                'ort' => $verein['ort'],
            ]
            : [
                'name' => $gegner,
                'strasse' => $t['strasse'] ?? '',
                'plz' => $t['plz'] ?? '',
                'ort' => $t['gegner_ort'] ?? '',
            ];

        $event = [
            '@context' => 'https://schema.org',
            '@type' => 'SportsEvent',
            'name' => ($heim ? 'Heimspiel' : 'Auswärtsspiel') . ': ' . $verein['name'] . ' – ' . $gegner,
            'sport' => 'Kegeln',
            'startDate' => $start,
            'eventStatus' => 'https://schema.org/EventScheduled',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'url' => $basisUrl . '/pages/termine/termine.php',
            'location' => [
                '@type' => 'Place',
                'name' => $ort['name'],
                'address' => array_filter([
                    '@type' => 'PostalAddress',
                    'streetAddress' => $ort['strasse'],
                    'postalCode' => $ort['plz'],
                    'addressLocality' => $ort['ort'],
                    'addressCountry' => 'DE',
                ]),
            ],
            'homeTeam' => [
                '@type' => 'SportsTeam',
                'name' => $heim ? $verein['name'] : $gegner,
            ],
            'awayTeam' => [
                '@type' => 'SportsTeam',
                'name' => $heim ? $gegner : $verein['name'],
            ],
            'organizer' => [
                '@type' => 'SportsOrganization',
                'name' => $verein['name'],
                'url' => $basisUrl . '/',
            ],
        ];

        $events[] = $event;
    }

    return $events;
}

/**
 * Gibt einen JSON-LD-Block als fertiges <script>-Tag aus.
 */
function jsonLdAusgeben(array $daten): void
{
    echo '<script type="application/ld+json">'
        . json_encode($daten, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP)
        . '</script>' . "\n";
}
