<?php
declare(strict_types=1);

namespace Prisma\Sif\Service;

/**
 * Audit read-only del codi JavaScript carregat des de fora de PAY.
 *
 * Only literal <script src="..."> attributes can be determined statically.
 * Does not execute PHP or JS, does not access web or secrets.
 * All externally executed scripts in transactional pages are a NO-GO
 * until self-hosted or explicitly secured and signed off.
 */
final class PayCheckoutRemoteScriptAudit
{
    public static function inspect(string $runtime, array $routeConfig): array
    {
        $root = realpath($runtime);
        if (!is_string($root) || !is_dir($root)) {
            throw new \RuntimeException('PAY_RUNTIME_NOT_FOUND');
        }
        $groups = ['pages', 'post', 'returns'];
        $remote = [];
        $checked = [];
        foreach ($groups as $group) {
            foreach ($routeConfig[$group] ?? [] as $handler) {
                $file = $root . '/' . $handler;
                if (!is_file($file)) {
                    throw new \RuntimeException('PAY_HTML_HANDLER_MISSING');
                }
                if (isset($checked[$handler])) continue;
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
                foreach ($matches as $match) {
                    $url = trim($match[2]);
                    if (preg_match('~^(?:https?:)?//~i', $url) !== 1) {
                        continue;
                    }
                    $host = parse_url(str_starts_with($url, '//') ? 'https:' . $url : $url, PHP_URL_HOST);
                    $remote[] = [
                        'page' => $handler,
                        'host' => is_string($host) ? strtolower($host) : '',
                        'url' => $url,
                    ];
                }
            }
        }
        usort($remote, static fn (array $a, array $b): int =>
            strcmp($a['page'] . '|' . $a['url'], $b['page'] . '|' . $b['url']));
        return [
            'ok' => $remote === [],
            'scope' => 'literal_html_script_src_only',
            'checked_pages' => count($checked),
            'remote_script_count' => count($remote),
            'remote_scripts' => $remote,
            'pending' => 'Inline PHP/JS-generated script tags and indirect JS imports require E2E review',
            'production_authorized' => false,
        ];
    }
}
