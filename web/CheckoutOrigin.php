<?php
declare(strict_types=1);

/**
 * URLs transaccionals per entorn. No mou cap controlador ni fa el cutover per si sol.
 *
 * Ús a la WEB: require_once __DIR__ . '/CheckoutOrigin.php';
 * echo htmlspecialchars(CheckoutOrigin::url('pagament', $token), ENT_QUOTES, 'UTF-8');
 *
 * PRISMA_PAY_CHECKOUT_ENABLED=0 és el valor segur per defecte.
 * PRISMA_ENVIRONMENT=development|test|preproduction|production és obligatori amb flag=1.
 */
final class CheckoutOrigin
{
    private const ORIGINS = [
        'development' => ['web' => 'https://web-dev.prisma.cat', 'pay' => 'https://pay-dev.prisma.cat'],
        'test' => ['web' => null, 'pay' => 'https://pay-test.prisma.cat'],
        'preproduction' => ['web' => 'https://web-pre.prisma.cat', 'pay' => 'https://pay-pre.prisma.cat'],
        'production' => ['web' => 'https://www.prisma.cat', 'pay' => 'https://pay.prisma.cat'],
    ];

    private const TOKEN_ROUTES = [
        'confirmacio', 'pagament', 'pagaments', 'packs/confirmacio',
        'tallers/confirmacio', 'tastets/confirmacio',
        'regal/confirmacio', 'regal/pagament', 'bescanvia/confirmacio',
        'descompte-amic/confirmacio', 'descompte-curs-grup/confirmacio',
    ];

    private const POST_ROUTES = [
        'efectPagAuto', 'efectPagGrupsAuto',
        'tallers/efectuarPagament', 'regal/efectuarPagament',
    ];

    public static function url(string $route, ?string $opaqueToken = null, array $query = []): string
    {
        // Cap URL Prova pot arribar al host de producció a través d'aquest helper.
        if (!in_array($route, self::TOKEN_ROUTES, true)
            && !in_array($route, self::POST_ROUTES, true)
        ) {
            throw new InvalidArgumentException('Ruta transaccional no permesa.');
        }

        $needsToken = in_array($route, self::TOKEN_ROUTES, true)
            && $route !== 'packs/confirmacio';
        if ($needsToken && ($opaqueToken === null || $opaqueToken === '')) {
            throw new InvalidArgumentException('Falta el token de la ruta.');
        }
        if (in_array($route, self::POST_ROUTES, true) && $opaqueToken !== null) {
            throw new InvalidArgumentException('Aquest endpoint POST no admet token al path.');
        }
        if ($opaqueToken !== null && !self::isSafeOpaquePath($opaqueToken)) {
            throw new InvalidArgumentException('Token/path no vàlid.');
        }

        $enabled = filter_var(
            getenv('PRISMA_PAY_CHECKOUT_ENABLED') ?: '0',
            FILTER_VALIDATE_BOOLEAN
        );
        $environment = trim((string) (getenv('PRISMA_ENVIRONMENT') ?: ''));
        if ($enabled && $environment === '') {
            throw new RuntimeException('PRISMA_ENVIRONMENT obligatori abans del cutover.');
        }
        if ($environment === '') {
            $environment = 'production'; // compatibilitat legacy fins configurar l'entorn
        }
        if (!array_key_exists($environment, self::ORIGINS)) {
            throw new RuntimeException('Entorn transaccional desconegut.');
        }
        $origin = self::ORIGINS[$environment][$enabled ? 'pay' : 'web'];
        if (!is_string($origin) || $origin === '') {
            throw new RuntimeException('No hi ha host WEB certificat per aquest entorn.');
        }

        $path = '/' . $route;
        if ($opaqueToken !== null) {
            $path .= '/' . $opaqueToken;
        } elseif ($route === 'packs/confirmacio') {
            $path .= '/';
        } else {
            $path .= '/';
        }

        if ($query !== []) {
            foreach ($query as $key => $value) {
                if (!is_string($key) || !is_scalar($value)) {
                    throw new InvalidArgumentException('Query string no vàlida.');
                }
            }
            $path .= '?' . http_build_query($query, '', '&', PHP_QUERY_RFC3986);
        }
        return $origin . $path;
    }

    private static function isSafeOpaquePath(string $token): bool
    {
        if (strlen($token) > 4096
            || preg_match('~^[A-Za-z0-9._~+/%=-]+$~D', $token) !== 1
            || preg_match('~(?:^|/)\.{1,2}(?:/|$)~', $token) === 1
            || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|7f)/i', $token) === 1
        ) {
            return false;
        }
        return true;
    }
}
