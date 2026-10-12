<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/** DEC-PAY-PRIVACY-2026-10-12-01: browser dependencies are served first-party. */
final class PayCheckoutRemoteScriptAudit
{
    private const FONT_AWESOME_KIT = '/js1619773569/fontawesome-free-7.3.1.min.js';

    public static function inspect(string $runtime, array $routeConfig): array
    {
        $root = realpath($runtime);
        if (!is_string($root) || !is_dir($root)) {
            throw new \RuntimeException('PAY_RUNTIME_NOT_FOUND');
        }
        $groups = ['pages', 'post', 'returns'];
        $checked = [];
        $approved = [];
        $blocked = [];
        $missingOrRepeatedKit = [];
        foreach ($groups as $group) {
            foreach ($routeConfig[$group] ?? [] as $handler) {
                $file = $root . '/' . $handler;
                if (!is_file($file)) {
                    throw new \RuntimeException('PAY_HTML_HANDLER_MISSING');
                }
                if (isset($checked[$handler])) {
                    continue;
                }
                $checked[$handler] = true;
                $data = file_get_contents($file);
                if (!is_string($data)) {
                    throw new \RuntimeException('PAY_HTML_HANDLER_UNREADABLE');
                }
                preg_match_all(
                    '~<script\b[^>]*\bsrc\s*=\s*(["\x27])([^"\x27]+)\1~i',
                    $data,
                    $matches,
                    PREG_SET_ORDER
                );
                $kitCount = 0;
                foreach ($matches as $match) {
                    $url = trim($match[2]);
                    if ($url === self::FONT_AWESOME_KIT) {
                        ++$kitCount;
                    }
                    $row = ['page' => $handler, 'url' => $url];
                    $local = preg_match('~^/js1619773569/[A-Za-z0-9._-]+(?:\?ver=[A-Za-z0-9._-]+)?$~D', $url) === 1;
                    $webPrefix = '<?= PrismaPayUrls::webBase() ?>/js1619773569/';
                    $web = str_starts_with($url, $webPrefix)
                        && preg_match('~^[A-Za-z0-9._-]+(?:\?ver=[A-Za-z0-9._-]+)?$~D', substr($url, strlen($webPrefix))) === 1;
                    if ($local || $web) {
                        $row['library'] = 'first-party-reviewed-runtime';
                        $approved[] = $row;
                    } else {
                        // Includes protocol-relative URLs, data/blob schemes and all remote CDNs/Kits.
                        $blocked[] = $row;
                    }
                }
                // Third-party stylesheet tags and tracking code must not be hidden
                // behind the consent guard. PHP-generated assets still require HAR.
                preg_match_all('~<link\b[^>]*>~i', $data, $linkTags);
                foreach ($linkTags[0] as $tag) {
                    if (!preg_match('~\brel\s*=\s*([\'"])stylesheet\1~i', $tag)) {
                        continue;
                    }
                    if (preg_match('~\bhref\s*=\s*([\'"])((?:https?:)?//[^\'"]+)\1~i', $tag, $href)) {
                        $blocked[] = ['page' => $handler, 'url' => $href[2]];
                    }
                }
                if (preg_match('~\bgtag\s*\(|\bdataLayer\b|googletagmanager\.com|google-analytics\.com|googleadservices\.com|fonts\.googleapis\.com|kit\.fontawesome\.com|(?:https?:)?//cdnjs\.cloudflare\.com|(?:https?:)?//stackpath\.bootstrapcdn\.com~i', $data)) {
                    $blocked[] = ['page' => $handler, 'url' => 'literal-marketing-or-remote-resource-marker'];
                }
                // Local SVG+JS also observes icons added by header/footer AJAX.
                if ($kitCount !== 1) {
                    $missingOrRepeatedKit[] = ['page' => $handler, 'kit_count' => $kitCount];
                }
                if (str_contains($data, 'font-awesome-prisma.min.css')) {
                    $blocked[] = [
                        'page' => $handler,
                        'url' => 'legacy-font-awesome-prisma.min.css',
                    ];
                }
            }
        }
        $sort = static function (array $a, array $b): int {
            return strcmp($a['page'] . '|' . $a['url'], $b['page'] . '|' . $b['url']);
        };
        usort($approved, $sort);
        usort($blocked, $sort);
        return [
            'ok' => $blocked === [] && $missingOrRepeatedKit === [],
            'scope' => 'literal_html_script_stylesheet_and_tracking_markers',
            'checked_pages' => count($checked),
            'approved_dependency_count' => count($approved),
            'approved_dependencies' => $approved,
            'blocked_dependency_count' => count($blocked),
            'blocked_dependencies' => $blocked,
            'kit_issues' => $missingOrRepeatedKit,
            'kit_version_verified' => false, // legacy output field; no remote Kit permitted
            'icon_issues' => $missingOrRepeatedKit,
            'pending' => 'Verify local vendor hashes, dynamic resources, effective CSP and browser E2E',
            'production_authorized' => false,
        ];
    }
}
