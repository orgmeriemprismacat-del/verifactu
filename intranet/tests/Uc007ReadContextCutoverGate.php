<?php

declare(strict_types=1);

/** Static inventory gate only: it cannot certify runtime authorization or deployment. */
final class Uc007ReadContextCutoverGate
{
    private const ENDPOINTS = [
        'ajax/alumnes/sifFactures.php',
        'ajax/alumnes/sifDocument.php',
    ];

    private const COMMON = [
        'LegacyInvoiceReadContext.php',
        'LegacyInvoiceReadAuthorization.php',
        'LegacyInvoiceMutationAuthorization.php',
        'SifAuthenticatedActor.php',
        'Intranet.php',
        'inc/comprovarSessio.php',
        'ConnexioIntranet.php',
        'ConnexioWeb.php',
        'Usuari.php',
        'Text.php',
        'inc/missatgesError.php',
    ];

    public static function inspect(string $root): array
    {
        $root = rtrim($root, '/\\');
        $present = [];
        foreach (self::ENDPOINTS as $endpoint) {
            if (is_file($root . '/' . $endpoint)) {
                $present[] = $endpoint;
            }
        }

        if ($present === []) {
            return [
                'state' => is_file($root . '/LegacyInvoiceReadContext.php')
                    ? 'STAGED_CONTEXT' : 'NOT_PROMOTED',
                'endpoints' => [],
                'missing' => [],
                'safe_to_enable' => false,
            ];
        }

        $required = self::COMMON;
        if (in_array('ajax/alumnes/sifFactures.php', $present, true)) {
            $required[] = 'SifInternalApiClient.php';
        }
        if (in_array('ajax/alumnes/sifDocument.php', $present, true)) {
            $required[] = 'SifInternalDocumentClient.php';
        }

        $missing = [];
        foreach (array_unique($required) as $file) {
            $path = $root . '/' . $file;
            if (!is_file($path) || filesize($path) === 0) {
                $missing[] = $file;
            }
        }

        sort($missing);
        return [
            'state' => $missing === [] ? 'MANUAL_E2E_REQUIRED' : 'BLOCKED_INCOMPLETE',
            'endpoints' => $present,
            'missing' => $missing,
            'safe_to_enable' => false,
        ];
    }
}
