<?php
declare(strict_types=1);

/**
 * UC-008 · PRE-only, read-only bridge contract.
 * Pure verification except for reading canonical page/JS files; caller supplies
 * the two factory checks (real PHP constructors, no HTTP requests) to avoid
 * recreating the security policy in this helper.
 */
final class SifUc008BridgeEvidence
{
    public static function inspect(
        array $settings,
        string $jsPath,
        string $pagePath,
        callable $internalConstructor,
        callable $panelConstructor
    ): array {
        $environment = strtolower(trim((string) ($settings['environment'] ?? '')));
        $internalUrl = trim((string) ($settings['internal_url'] ?? ''));
        $panelUrl = trim((string) ($settings['panel_url'] ?? ''));
        $internalPath = trim((string) ($settings['internal_path'] ?? ''));
        $panelPath = trim((string) ($settings['panel_path'] ?? ''));
        $internalKeyId = trim((string) ($settings['internal_key_id'] ?? ''));
        $panelKeyId = trim((string) ($settings['panel_key_id'] ?? ''));
        $internalSecret = (string) ($settings['internal_secret'] ?? '');
        $panelSecret = (string) ($settings['panel_secret'] ?? '');

        $checks = [
            'environment_not_production' => $environment === 'preproduction',
            'internal_url_configured' => $internalUrl !== '',
            'internal_signed_path_exact' => $internalPath === '/api/incidents/manage.php',
            'internal_key_id_configured' => $internalKeyId !== '',
            'internal_credential_strength' => strlen($internalSecret) >= 32,
            'panel_url_configured' => $panelUrl !== '',
            'panel_path_exact' => $panelPath === '/sif/incidencies/',
            'panel_key_id_configured' => $panelKeyId !== '',
            'panel_credential_strength' => strlen($panelSecret) >= 32,
            'internal_client_contract' => false,
            'panel_launch_contract' => false,
            'same_origin_surface_contract' => false,
        ];
        $internalHost = self::safeHost($internalUrl);
        $panelHost = self::safeHost($panelUrl);

        if ($checks['environment_not_production']
            && $checks['internal_signed_path_exact']
            && $checks['internal_key_id_configured']
            && $checks['internal_credential_strength']
            && self::urlMatchesPre($internalUrl, $internalPath)
        ) {
            try {
                $internalConstructor($internalUrl, $internalPath, $internalKeyId, $internalSecret);
                $checks['internal_client_contract'] = true;
            } catch (Throwable) {
                // No details: constructor messages can disclose configuration.
            }
        }

        if ($checks['environment_not_production']
            && $checks['panel_path_exact']
            && $checks['panel_key_id_configured']
            && $checks['panel_credential_strength']
            && self::urlMatchesPre($panelUrl, $panelPath)
        ) {
            try {
                $panelConstructor($panelUrl, $panelPath, $panelKeyId, $panelSecret);
                $checks['panel_launch_contract'] = true;
            } catch (Throwable) {
                // Fail closed without reflecting error details or credentials.
            }
        }

        $js = is_file($jsPath) && is_readable($jsPath) ? file_get_contents($jsPath) : false;
        $page = is_file($pagePath) && is_readable($pagePath) ? file_get_contents($pagePath) : false;
        if (is_string($js) && is_string($page)) {
            $checks['same_origin_surface_contract'] =
                str_contains($js, "const queryEndpoint = '/ajax/sif/sifIncidents.php';")
                && str_contains($js, "const launchEndpoint = '/ajax/sif/sifPanelLaunch.php';")
                && str_contains($page, '/js/sif-verifactu.js')
                && str_contains($page, '/css/sif-verifactu.css')
                && !str_contains($js, 'https://intranet.prisma.cat/ajax/sif/')
                && !str_contains($page, 'https://intranet.prisma.cat/js/')
                && !str_contains($page, 'https://intranet.prisma.cat/css/');
        }

        $failed = array_keys(array_filter(
            $checks,
            static fn (bool $pass): bool => !$pass
        ));
        return [
            'ok' => $failed === [],
            'scope' => 'uc-008-intranet-bridge-contract',
            'environment' => $environment,
            'internal_host' => $internalHost,
            'panel_host' => $panelHost,
            'read_only' => true,
            'production_authorized' => false,
            'checks' => $checks,
            'failed' => $failed,
        ];
    }

    private static function safeHost(string $url): ?string
    {
        $parts = parse_url($url);
        return is_array($parts) && is_string($parts['host'] ?? null)
            ? strtolower($parts['host']) : null;
    }

    private static function urlMatchesPre(string $url, string $path): bool
    {
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower((string) ($parts['scheme'] ?? '')) === 'https'
            && strtolower((string) ($parts['host'] ?? '')) === 'pay-pre.prisma.cat'
            && ($parts['path'] ?? null) === $path
            && (!isset($parts['port']) || (int) $parts['port'] === 443)
            && !isset($parts['user'])
            && !isset($parts['pass'])
            && !isset($parts['query'])
            && !isset($parts['fragment']);
    }
}
