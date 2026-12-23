<?php
/**
 * Bereinigung von HTML aus dem Editor (CKEditor) vor der Ausgabe.
 *
 * News-Texte werden als HTML gespeichert und ungeprueft ausgegeben. Wer nur das
 * Recht "News erstellen" hat, koennte darueber Skripte einschleusen, die dann im
 * Browser eines Admins laufen. htmlBereinigen() laesst nur die vom Editor
 * erzeugten Formatierungen durch und entfernt alles andere (script, iframe,
 * on*-Attribute, javascript:-Links, ...).
 */

if (!function_exists('htmlBereinigen')) {
    function htmlBereinigen(string $html): string
    {
        if (trim($html) === '') {
            return '';
        }

        // Erlaubte Tags => erlaubte Attribute
        $erlaubt = [
            'p' => ['style', 'class'], 'br' => [], 'hr' => [],
            'strong' => [], 'b' => [], 'em' => [], 'i' => [], 'u' => [], 's' => [], 'strike' => [],
            'sub' => [], 'sup' => [], 'small' => [], 'mark' => [],
            'span' => ['style', 'class'], 'div' => ['style', 'class'],
            'h1' => ['style'], 'h2' => ['style'], 'h3' => ['style'], 'h4' => ['style'], 'h5' => ['style'], 'h6' => ['style'],
            'ul' => ['style'], 'ol' => ['style', 'start', 'type'], 'li' => ['style'],
            'blockquote' => ['style'], 'pre' => [], 'code' => [],
            'a' => ['href', 'title', 'target', 'rel'],
            'img' => ['src', 'alt', 'title', 'width', 'height', 'style'],
            'figure' => ['class', 'style'], 'figcaption' => [],
            'table' => ['style', 'class', 'border', 'cellpadding', 'cellspacing', 'width'],
            'thead' => [], 'tbody' => [], 'tfoot' => [], 'caption' => [],
            'tr' => ['style'], 'th' => ['style', 'colspan', 'rowspan', 'width'], 'td' => ['style', 'colspan', 'rowspan', 'width'],
        ];
        // Tags, die samt Inhalt entfernt werden (nicht nur "ausgepackt")
        $verwerfen = ['script', 'style', 'iframe', 'object', 'embed', 'applet', 'form', 'input', 'button',
            'textarea', 'select', 'link', 'meta', 'base', 'svg', 'math', 'noscript', 'template', 'frame', 'frameset'];

        $vorher = libxml_use_internal_errors(true);
        $doc = new DOMDocument();
        $doc->loadHTML(
            '<?xml encoding="UTF-8"><div id="__root">' . $html . '</div>',
            LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING
        );
        libxml_clear_errors();
        libxml_use_internal_errors($vorher);

        $root = $doc->getElementById('__root');
        if (!$root) {
            return htmlspecialchars(strip_tags($html));
        }

        $saeubern = function (DOMNode $knoten) use (&$saeubern, $erlaubt, $verwerfen): void {
            // Kinder zuerst einsammeln, weil beim Umbauen die Liste veraendert wird
            foreach (iterator_to_array($knoten->childNodes) as $kind) {
                if ($kind instanceof DOMComment || $kind instanceof DOMProcessingInstruction) {
                    $knoten->removeChild($kind);
                    continue;
                }
                if (!($kind instanceof DOMElement)) {
                    continue; // Text bleibt
                }

                $tag = strtolower($kind->tagName);

                if (in_array($tag, $verwerfen, true)) {
                    $knoten->removeChild($kind);
                    continue;
                }

                $saeubern($kind);

                if (!isset($erlaubt[$tag])) {
                    // Unbekanntes Tag: Hülle entfernen, bereinigten Inhalt behalten
                    while ($kind->firstChild) {
                        $knoten->insertBefore($kind->firstChild, $kind);
                    }
                    $knoten->removeChild($kind);
                    continue;
                }

                foreach (iterator_to_array($kind->attributes) as $attr) {
                    $name = strtolower($attr->name);
                    $wert = $attr->value;

                    if (!in_array($name, $erlaubt[$tag], true)) {
                        $kind->removeAttribute($attr->name);
                        continue;
                    }
                    if ($name === 'href' || $name === 'src') {
                        // Steuerzeichen/Leerraum entfernen, damit "java\nscript:" nicht durchrutscht
                        $pruef = strtolower(preg_replace('/[\x00-\x20\x7f]+/', '', html_entity_decode($wert, ENT_QUOTES | ENT_HTML5)));
                        $ok = preg_match('#^(https?:|mailto:|tel:|/|\#|\.{1,2}/|[a-z0-9_\-][^:]*$)#', $pruef) === 1
                            && !str_starts_with($pruef, '//');
                        if ($name === 'src') {
                            $ok = $ok && !str_starts_with($pruef, 'mailto:') && !str_starts_with($pruef, 'tel:');
                        }
                        if (!$ok) {
                            $kind->removeAttribute($attr->name);
                        }
                    } elseif ($name === 'style') {
                        $css = strtolower(html_entity_decode($wert, ENT_QUOTES | ENT_HTML5));
                        if (preg_match('/expression|javascript|url\s*\(|@import|behavior|-moz-binding|position\s*:\s*fixed/', $css)) {
                            $kind->removeAttribute($attr->name);
                        }
                    } elseif ($name === 'target') {
                        if (!in_array($wert, ['_blank', '_self'], true)) {
                            $kind->removeAttribute($attr->name);
                        }
                    }
                }

                // Externe Links in neuem Tab: Opener-Zugriff verhindern
                if ($tag === 'a' && $kind->getAttribute('target') === '_blank') {
                    $kind->setAttribute('rel', 'noopener noreferrer');
                }
            }
        };
        $saeubern($root);

        $out = '';
        foreach ($root->childNodes as $kind) {
            $out .= $doc->saveHTML($kind);
        }
        return $out;
    }
}
