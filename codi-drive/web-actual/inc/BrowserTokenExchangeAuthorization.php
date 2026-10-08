<?php

final class BrowserTokenExchangeAuthorization
{
    public static function assertAllowedFormPost(): void
    {
        $method = strtoupper(trim((string) ($_SERVER['REQUEST_METHOD'] ?? '')));
        if ($method !== 'POST') {
            throw new RuntimeException('Mètode no autoritzat', 405);
        }

        $allowedOrigins = self::allowedOrigins();
        $originRaw = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $origin = self::canonicalOrigin($originRaw);
        $refererRaw = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        $refererOrigin = self::canonicalOrigin($refererRaw);
        $fetchSite = strtolower(trim((string) ($_SERVER['HTTP_SEC_FETCH_SITE'] ?? '')));

        if ($originRaw !== '') {
            if ($origin === null || !in_array($origin, $allowedOrigins, true)) {
                throw new RuntimeException('Origen de petició no autoritzat', 403);
            }
        }
        elseif ($refererRaw !== '') {
            if ($refererOrigin === null
                || !in_array($refererOrigin, $allowedOrigins, true)
            ) {
                throw new RuntimeException('Origen de petició no autoritzat', 403);
            }
        }
        elseif (!in_array($fetchSite, ['same-origin', 'same-site'], true)) {
            throw new RuntimeException('No es pot acreditar l’origen de la petició', 403);
        }

        if ($fetchSite !== ''
            && !in_array($fetchSite, ['same-origin', 'same-site'], true)
        ) {
            throw new RuntimeException('Petició cross-site no autoritzada', 403);
        }
    }

    private static function allowedOrigins(): array
    {
        $configured = getenv('WEB_ALLOWED_ORIGINS')
            ?: 'https://www.prisma.cat;https://prisma.cat';

        $origins = [];
        foreach (preg_split('/[;,]/', $configured) ?: [] as $configuredOrigin) {
            $canonical = self::canonicalOrigin(trim((string) $configuredOrigin));
            if ($canonical !== null) {
                $origins[$canonical] = true;
            }
        }

        $allowed = array_keys($origins);
        if ($allowed === []) {
            throw new RuntimeException('No hi ha orígens web configurats', 403);
        }

        return $allowed;
    }

    private static function canonicalOrigin(string $value): ?string
    {
        if ($value === '') {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));
        $host = strtolower((string) parse_url($value, PHP_URL_HOST));
        if (!in_array($scheme, ['https'], true) || $host === '') {
            return null;
        }

        $origin = $scheme . '://' . $host;
        $port = parse_url($value, PHP_URL_PORT);
        if ($port !== null && (int) $port !== 443) {
            $origin .= ':' . (int) $port;
        }

        return $origin;
    }
}
