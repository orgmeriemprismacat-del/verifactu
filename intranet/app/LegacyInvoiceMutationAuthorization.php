<?php

final class LegacyInvoiceMutationAuthorization
{
    public static function assertCanEdit($user, $intranet, string $page = '/alumnes/factura/'): void
    {
        if (!is_object($user)
            || !method_exists($user, 'tePermisVisualitzacio')
            || !is_object($intranet)
            || !method_exists($intranet, 'consultaRolsEdiicio')) {
            throw new RuntimeException('No es pot validar el permís d’edició', 403);
        }

        $rolesEditar = (string) $intranet->consultaRolsEdiicio($page);
        if ($rolesEditar === '' || !$user->tePermisVisualitzacio($rolesEditar)) {
            throw new RuntimeException('No tens permisos per modificar factures', 403);
        }
    }

    public static function assertSameOrigin(): void
    {
        $origin = trim((string) ($_SERVER['HTTP_ORIGIN'] ?? ''));
        $referer = trim((string) ($_SERVER['HTTP_REFERER'] ?? ''));
        // A dedicated DEV vhost must never inherit the production-origin
        // fallback. The operator has to explicitly authorize *only* DEV.
        $configuredValue = getenv('INTRANET_ALLOWED_ORIGINS');
        if (in_array($_SERVER['HTTP_HOST'] ?? '', ['intranet-dev.prisma.cat', 'intranet-dev.prisma.cat:443'], true)
            && (!is_string($configuredValue) || trim($configuredValue) !== 'https://intranet-dev.prisma.cat')) {
            throw new RuntimeException('Origen DEV de peticions fiscals no configurat', 403);
        }
        if (in_array($_SERVER['HTTP_HOST']??'', ['intranet-pre.prisma.cat','intranet-pre.prisma.cat:443'],true)
            && trim((string)$configuredValue)!=='https://intranet-pre.prisma.cat')
            throw new RuntimeException('Origen PRE no configurat',403);
        $configured = $configuredValue ?: 'https://intranet.prisma.cat';
        $allowedOrigins = array_values(array_filter(array_map(
            static fn (string $value): string => rtrim(trim($value), '/'),
            preg_split('/[;,]/', $configured) ?: []
        )));

        if ($allowedOrigins === []) {
            throw new RuntimeException('No hi ha orígens de la intranet configurats', 403);
        }

        // The legacy helper previously allowed an XMLHttpRequest marker without
        // either browser origin signal. This cannot establish same-origin and
        // must fail closed before any legacy invoice mutation is attempted.
        if ($origin === '' && $referer === '') {
            throw new RuntimeException('No es pot validar l’origen de la petició', 403);
        }

        if ($origin !== '' && !in_array(rtrim($origin, '/'), $allowedOrigins, true)) {
            throw new RuntimeException('Origen de petició no autoritzat', 403);
        }

        if ($referer !== '') {
            $refererScheme = parse_url($referer, PHP_URL_SCHEME);
            $refererHost = parse_url($referer, PHP_URL_HOST);
            if (!is_string($refererScheme) || !is_string($refererHost)
                || $refererScheme === '' || $refererHost === '') {
                throw new RuntimeException('Referer de petició invàlid', 403);
            }
            $refererOrigin = strtolower($refererScheme) . '://' . strtolower($refererHost);
            $refererPort = parse_url($referer, PHP_URL_PORT);
            if ($refererPort !== null) {
                $refererOrigin .= ':' . $refererPort;
            }
            if (!in_array($refererOrigin, $allowedOrigins, true)) {
                throw new RuntimeException('Origen de petició no autoritzat', 403);
            }
        }

        $requestedWith = strtolower(trim((string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')));
        if ($requestedWith !== 'xmlhttprequest') {
            throw new RuntimeException('Petició AJAX requerida', 403);
        }
    }
}
