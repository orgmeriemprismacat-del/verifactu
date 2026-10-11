<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Política d'assets transaccionals: es conserva jQuery + Bootstrap legacy.
 *
 * Per evitar falsos positius, una dependència HTTPS exacta i revisada
 * NO és per si mateixa un NO-GO. URLs arbitràries, HTTP, canvis de versió,
 * esquemes protocol-relative i Font Awesome duplicat sí que es bloquegen.
 *
 * IMPORTANT: aquesta auditoria estàtica NO certifica versions/seguretat de
 * tercers ni la versió remota del Kit de Font Awesome. Cal prova browser.
 */
final class PayCheckoutRemoteScriptAudit
{
    private const APPROVED_URLS = [
        'https://cdnjs.cloudflare.com/ajax/libs/jquery/3.5.1/jquery.min.js' => 'jquery-3.5.1',
        'https://stackpath.bootstrapcdn.com/bootstrap/4.5.0/js/bootstrap.min.js' => 'bootstrap-4.5.0',
        'https://kit.fontawesome.com/5b3303ad4a.js' => 'fontawesome-kit',
    ];

    private const FONT_AWESOME_KIT = 'https://kit.fontawesome.com/5b3303ad4a.js';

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
                    if (preg_match('~^(?:https?:)?//~i', $url) !== 1) {
                        continue;
                    }
                    $row = ['page' => $handler, 'url' => $url];
                    if (isset(self::APPROVED_URLS[$url])) {
                        $row['library'] = self::APPROVED_URLS[$url];
                        $approved[] = $row;
                    } else {
                        $blocked[] = $row;
                    }
                }
                // Font Awesome carrega les icones del header/footer AJAX també.
                // Els handlers de retorn Redsys no necessiten aquest Kit.
                if ($group !== 'returns' && $kitCount !== 1) {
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
            'scope' => 'literal_html_script_src_and_legacy_css_only',
            'checked_pages' => count($checked),
            'approved_dependency_count' => count($approved),
            'approved_dependencies' => $approved,
            'blocked_dependency_count' => count($blocked),
            'blocked_dependencies' => $blocked,
            'kit_issues' => $missingOrRepeatedKit,
            'kit_version_verified' => false,
            'pending' => 'Configure Font Awesome Kit for v7.2, subset by icon; review third-party security, dynamic imports and browser E2E',
            'production_authorized' => false,
        ];
    }
}
