<?php
declare(strict_types=1);

/**
 * WEB-DEV only: restore the CDD CMS layout without executing legacy HTML,
 * forms, iframe, inline JavaScript or cross-origin image requests.
 *
 * The original CMS owns page containers and the #cdd/#accord placement.
 * Dynamic sections are inserted server-side, with deterministic fallbacks.
 */
final class PublicCddCmsLayout
{
    public static function render(
        string $rawCms,
        string $heading,
        string $coursesHtml,
        string $faqHtml,
        string $modified = ''
    ): string {
        $cms = self::sanitize($rawCms);
        [$dom, $root] = self::fragment($cms);
        $xpath = new DOMXPath($dom);

        if ($xpath->query('.//h1', $root)->length === 0) {
            $wrapper = $dom->createElement('div');
            $wrapper->setAttribute('class', 'container cdd-intro');
            $h1 = $dom->createElement('h1');
            $h1->setAttribute('class', 'prisma-main-title');
            $h1->appendChild($dom->createTextNode($heading));
            $wrapper->appendChild($h1);
            $root->insertBefore($wrapper, $root->firstChild);
        }

        // The original page displayed pagina.MODIFICAT using the AJAX
        // "mostrar_data_actualitzacio_pagina.php" call. Restore it using the
        // same already-authorized CMS read; no extra HTTP or SQL write.
        $modifiedLabel = self::modificationLabel($modified);
        if ($modifiedLabel !== '' && !str_contains($cms, 'Darrera actualització')) {
            $dateSlot = self::uniqueSlot($xpath, $root, 'modificacio');
            if ($dateSlot !== null) {
                $dateSlot->appendChild($dom->createTextNode($modifiedLabel));
                $dateSlot->setAttribute('class', trim(
                    $dateSlot->getAttribute('class') . ' cdd-last-update'
                ));
            } else {
                $dateSlot = $dom->createElement('p');
                $dateSlot->setAttribute('class', 'cdd-last-update');
                $dateSlot->appendChild($dom->createTextNode($modifiedLabel));
                $intro = $xpath->query(
                    './/*[contains(concat(" ", normalize-space(@class), " "), " container ")][.//h1]',
                    $root
                )->item(0);
                $courseBefore = self::uniqueSlot($xpath, $root, 'cdd');
                if ($intro instanceof DOMElement
                    && $courseBefore instanceof DOMElement
                    && $xpath->query('.//*[@id="cdd"]', $intro)->length === 1) {
                    // When the CMS nests #cdd in the intro's container,
                    // place the date immediately before the catalog, not
                    // after the whole catalog or the FAQ.
                    $courseBefore->parentNode->insertBefore($dateSlot, $courseBefore);
                } elseif ($intro instanceof DOMElement) {
                    $intro->appendChild($dateSlot);
                } elseif ($courseBefore instanceof DOMElement) {
                    $courseBefore->parentNode->insertBefore($dateSlot, $courseBefore);
                } else {
                    $root->appendChild($dateSlot);
                }
            }
        }

        $courseSlot = self::uniqueSlot($xpath, $root, 'cdd');
        if ($courseSlot !== null) {
            // The original mostrar_tots_cdd.php returned its own Bootstrap
            // container. On live CMS pages #cdd can be outside the intro's
            // container; inserting bare year cards makes them viewport-wide.
            // Do not nest another container if the CMS already supplies one.
            if (self::hasContainerAncestor($courseSlot, $root)) {
                self::appendTrustedHtml($dom, $courseSlot, $coursesHtml);
            } else {
                $catalogContainer = $dom->createElement('div');
                $catalogContainer->setAttribute('class', 'container py-3 mb-4 cdd-catalog-container');
                self::appendTrustedHtml($dom, $catalogContainer, $coursesHtml);
                $courseSlot->appendChild($catalogContainer);
            }
        } else {
            self::appendFallback($dom, $root, 'catalog-courses-slot', 'cdd-results', $coursesHtml);
        }

        if ($faqHtml !== '') {
            $faqSlot = self::uniqueSlot($xpath, $root, 'accord');
            if ($faqSlot !== null) {
                // The historical CMS already owns the #accord/heading wrapper.
                // Import only Bootstrap panel children, not an extra FAQ heading.
                [$faqDom, $faqRoot] = self::fragment($faqHtml);
                $faqXpath = new DOMXPath($faqDom);
                $panels = $faqXpath->query(
                    './/div[contains(concat(" ", normalize-space(@class), " "), " panel-default ")]',
                    $faqRoot
                );
                if ($panels !== false && $panels->length > 0) {
                    foreach ($panels as $panel) {
                        $faqSlot->appendChild($dom->importNode($panel, true));
                    }
                } else {
                    self::appendTrustedHtml($dom, $faqSlot, $faqHtml);
                }
            } else {
                self::appendFallback($dom, $root, 'catalog-faq-slot', 'cdd-faq', $faqHtml);
            }
        }

        $html = '';
        foreach ($root->childNodes as $child) {
            $html .= $dom->saveHTML($child);
        }
        return $html;
    }

    /** Pure rendering of pagina.MODIFICAT, with no guessed dates. */
    public static function modificationLabel(string $modified): string
    {
        $modified = trim($modified);
        if (preg_match('/^(\\d{4})-(\\d{2})-(\\d{2})(?:[ T].*)?$/D', $modified, $matches) !== 1) {
            return '';
        }
        $year = (int) $matches[1];
        $month = (int) $matches[2];
        $day = (int) $matches[3];
        if ($year < 2000 || $year > 2100 || !checkdate($month, $day, $year)) {
            return '';
        }
        $months = [
            1 => 'gener', 2 => 'febrer', 3 => 'març', 4 => 'abril',
            5 => 'maig', 6 => 'juny', 7 => 'juliol', 8 => 'agost',
            9 => 'setembre', 10 => 'octubre', 11 => 'novembre', 12 => 'desembre',
        ];
        $article = in_array($month, [4, 8, 10], true) ? "d'" : 'de ';
        return 'Darrera actualització: ' . $day . ' ' . $article . $months[$month] . ' del ' . $year;
    }

    /** Strict DOM allowlist, preserving real CSS classes with hyphens. */
    public static function sanitize(string $html): string
    {
        if (strlen($html) > 250000) {
            throw new RuntimeException('WEB_CDD_CMS_CONTENT_TOO_LARGE');
        }
        [$dom, $root] = self::fragment($html);
        self::cleanChildren($root);
        $safe = '';
        foreach ($root->childNodes as $child) {
            $safe .= $dom->saveHTML($child);
        }
        return $safe;
    }

    private static function fragment(string $html): array
    {
        $dom = new DOMDocument('1.0', 'UTF-8');
        $prev = libxml_use_internal_errors(true);
        try {
            $valid = $dom->loadHTML(
                '<?xml encoding="UTF-8"?><div id="prisma-cdd-fragment-root">' .
                $html . '</div>',
                LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING
            );
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prev);
        }
        $root = $dom->getElementById('prisma-cdd-fragment-root');
        if (!$valid || !$root instanceof DOMElement) {
            throw new RuntimeException('WEB_CDD_CMS_CONTENT_INVALID');
        }
        return [$dom, $root];
    }

    private static function cleanChildren(DOMNode $node): void
    {
        $allowed = [
            'p','div','span','section','article','main','figure','figcaption',
            'h1','h2','h3','h4','h5','h6','ul','ol','li','a','strong','em','b',
            'i','u','br','hr','blockquote','small','sup','sub','img','picture',
            'table','thead','tbody','tr','td','th','details','summary'
        ];
        foreach (iterator_to_array($node->childNodes) as $child) {
            if ($child instanceof DOMComment || $child instanceof DOMProcessingInstruction) {
                $node->removeChild($child);
                continue;
            }
            if (!$child instanceof DOMElement) continue;
            $tag = strtolower($child->tagName);
            if (!in_array($tag, $allowed, true)) {
                // Legacy editors wrapped full paragraphs and anchors in inert
                // formatting tags. Preserve their safe contents, not attributes.
                // Active and unknown containers remain excluded.
                if (in_array($tag, ['font', 'center', 'big', 'tt', 'nobr', 's', 'strike'], true)) {
                    self::cleanChildren($child);
                    while ($child->firstChild !== null) {
                        $node->insertBefore($child->firstChild, $child);
                    }
                }
                $node->removeChild($child);
                continue;
            }

            $attrs = [];
            foreach ($child->attributes as $attr) $attrs[$attr->name] = $attr->value;
            foreach ($attrs as $key => $_) $child->removeAttribute($key);

            if (isset($attrs['class'])
                && strlen($attrs['class']) <= 500
                && preg_match('/^[A-Za-z0-9_ -]+$/D', $attrs['class'])) {
                $child->setAttribute('class', $attrs['class']);
            }
            if (isset($attrs['id'])
                && preg_match('/^[A-Za-z][A-Za-z0-9_-]{0,119}$/D', $attrs['id'])) {
                $child->setAttribute('id', $attrs['id']);
            }
            if (isset($attrs['title']) && strlen($attrs['title']) < 350) {
                $child->setAttribute('title', $attrs['title']);
            }
            if (isset($attrs['style'])) {
                $style = self::safeStyle($attrs['style']);
                if ($style !== '') $child->setAttribute('style', $style);
            }

            if ($tag === 'a') {
                $href = self::safeHref($attrs['href'] ?? '');
                if ($href !== null) {
                    $child->setAttribute('href', $href);
                    if (preg_match('~^https?://~i', $href) === 1) {
                        $child->setAttribute('rel', 'noopener noreferrer');
                        $child->setAttribute('target', '_blank');
                    }
                }
            }
            if ($tag === 'img') {
                $src = self::safeImage($attrs['src'] ?? $attrs['data-src'] ?? '');
                if ($src === null) {
                    $node->removeChild($child);
                    continue;
                }
                $child->setAttribute('src', $src);
                $child->setAttribute('alt', (function_exists('mb_substr') ? mb_substr((string) ($attrs['alt'] ?? ''), 0, 350) : substr((string) ($attrs['alt'] ?? ''), 0, 350)));
                $child->setAttribute('loading', 'lazy');
                foreach (['width','height'] as $dimension) {
                    $number = $attrs[$dimension] ?? '';
                    if (ctype_digit((string) $number) && (int) $number > 0 && (int) $number <= 3000) {
                        $child->setAttribute($dimension, (string) $number);
                    }
                }
            }
            self::cleanChildren($child);
        }
    }

    private static function safeHref(string $raw): ?string
    {
        $value = trim($raw);
        if ($value === '' || strlen($value) > 1200 || preg_match('/[\x00-\x1F\x7F\\\\]/', $value)) {
            return null;
        }
        if (preg_match('~^http://~i', $value) === 1) {
            // Upgrade only historical first-party and institutional links.
            // Other insecure HTTP URLs remain non-clickable.
            $legacy = parse_url($value);
            $host = is_array($legacy) ? strtolower((string) ($legacy['host'] ?? '')) : '';
            if (preg_match('/(?:^|\\.)(?:gencat\\.cat|prisma\\.cat)$/D', $host) !== 1) {
                return null;
            }
            $value = 'https://' . substr($value, 7);
        }
        foreach (['https://www.prisma.cat', 'https://prisma.cat',
            'https://web-dev.prisma.cat'] as $origin) {
            if (str_starts_with($value, $origin . '/')) {
                $value = substr($value, strlen($origin));
                break;
            }
        }
        if (preg_match('~^#[A-Za-z][A-Za-z0-9_-]{0,119}$~D', $value)) return $value;
        if (str_starts_with($value, '/') && !str_starts_with($value, '//')
            && !str_contains($value, '..')
            && preg_match('~^/[A-Za-z0-9/_#?&=%+.,;:@-]*$~D', $value)) {
            return $value;
        }
        if (str_starts_with($value, 'https://')
            && filter_var($value, FILTER_VALIDATE_URL) !== false) {
            $parts = parse_url($value);
            if (is_array($parts) && !isset($parts['user']) && !isset($parts['pass'])
                && !isset($parts['port'])) {
                return $value;
            }
        }
        return null;
    }

    private static function safeImage(string $raw): ?string
    {
        $src = trim($raw);
        foreach (['https://www.prisma.cat', 'https://prisma.cat',
            'https://web-dev.prisma.cat'] as $origin) {
            if (str_starts_with($src, $origin . '/')) {
                $src = substr($src, strlen($origin));
                break;
            }
        }
        if (str_starts_with($src, 'img/') || str_starts_with($src, 'img_cursos/')) {
            $src = '/' . $src;
        }
        if (strlen($src) > 500 || str_contains($src, '..')
            || preg_match('~^/(?:img|img_cursos)/[A-Za-z0-9_./-]+\.(?:jpe?g|png|webp|gif)$~iD', $src) !== 1) {
            return null;
        }
        return $src;
    }

    /** Only safe static layout declarations; no url(), expression() or scripts. */
    private static function safeStyle(string $raw): string
    {
        if (strlen($raw) > 700) return '';
        $properties = [
            'margin','margin-top','margin-bottom','margin-left','margin-right',
            'padding','padding-top','padding-bottom','padding-left','padding-right',
            'text-align','max-width','min-width','width','height','max-height',
            'min-height','color','background-color','border-radius','float'
        ];
        $declarations = [];
        foreach (explode(';', $raw) as $segment) {
            if (!str_contains($segment, ':')) continue;
            [$property,$value] = array_map('trim', explode(':', $segment, 2));
            $property = strtolower($property);
            if (!in_array($property, $properties, true)) continue;
            if (preg_match(
                '/^(?:-?\d+(?:\.\d+)?(?:px|rem|em|%|vh|vw)?|auto|none|left|right|center|#[0-9a-f]{3,8}|var\(--[a-z0-9-]+\))$/iD',
                $value
            )) {
                $declarations[] = $property . ':' . $value;
            }
        }
        return implode(';', $declarations);
    }

    /** Bootstrap .container, not .prisma-container (which is the full-width page). */
    private static function hasContainerAncestor(DOMElement $slot, DOMNode $root): bool
    {
        for ($element = $slot; $element instanceof DOMElement && $element !== $root;
             $element = $element->parentNode) {
            if (preg_match('/(?:^|\\s)container(?:\\s|$)/D', $element->getAttribute('class')) === 1) {
                return true;
            }
        }
        return false;
    }

    private static function uniqueSlot(DOMXPath $xpath, DOMNode $root, string $id): ?DOMElement
    {
        $matches = $xpath->query('.//*[@id="' . $id . '"]', $root);
        if ($matches === false || $matches->length > 1) {
            throw new RuntimeException('WEB_CDD_CMS_AMBIGUOUS_SLOT');
        }
        $node = $matches->item(0);
        return $node instanceof DOMElement ? $node : null;
    }

    private static function appendFallback(
        DOMDocument $dom,
        DOMNode $root,
        string $id,
        string $class,
        string $html
    ): void {
        $section = $dom->createElement('section');
        $section->setAttribute('id', $id);
        $section->setAttribute('class', 'container ' . $class);
        self::appendTrustedHtml($dom, $section, $html);
        $root->appendChild($section);
    }

    private static function appendTrustedHtml(DOMDocument $doc, DOMNode $target, string $html): void
    {
        [$fragmentDoc, $wrapper] = self::fragment($html);
        foreach (iterator_to_array($wrapper->childNodes) as $child) {
            $target->appendChild($doc->importNode($child, true));
        }
    }
}
