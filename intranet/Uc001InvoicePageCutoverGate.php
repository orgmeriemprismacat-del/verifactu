<?php

declare(strict_types=1);

/**
 * UC-001 invoice page preflight. A complete static inventory is necessary but
 * cannot prove session permissions, SIF availability, E2E or release approval.
 * This class has no I/O side effects except read-only filesystem checks.
 */
final class Uc001InvoicePageCutoverGate
{
    public const INVOICE_JS_BLOB = '38787edc91fa63657fc6f551d97f86b452448188';

    private const REQUIRED_FLAGS = [
        'SIF_UC001_INVOICE_PAGE_ENABLED',
        'SIF_UC007_QUERY_ENABLED',
        'SIF_UC005_RECTIFICATION_UI_ENABLED',
    ];

    private const REQUIRED_FILES = [
        'LegacyInvoiceReadContext.php',
        'LegacyInvoiceReadAuthorization.php',
        'LegacyInvoiceMutationAuthorization.php',
        'SifAuthenticatedActor.php',
        'SifInternalApiClient.php',
        'SifInternalDocumentClient.php',
        'SifRectificationAccess.php',
        'Uc001InvoicePageActorMode.php',
        'Intranet.php',
        'ConnexioIntranet.php',
        'ConnexioWeb.php',
        'Usuari.php',
        'Text.php',
        'inc/comprovarSessio.php',
        'inc/missatgesError.php',
        'ajax/alumnes/sifFactures.php',
        'ajax/alumnes/sifDocument.php',
        'ajax/alumnes/sifRectificarFactura.php',
        'ajax/alumnes/consultaUsuarisFacturaRelacionada.php',
        'ajax/alumnes/mostrarTaulaUsuaris2.php',
        'ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php',
        'ajax/alumnes/mostraModalConsultaInformacio_Factures.php',
        'ajax/alumnes/mostraModalPrevFactura_Factures.php',
        'ajax/alumnes/descarregaFactura.php',
        'ajax/alumnes/guardarDadesFactura_Factures.php',
        'ajax/alumnes/anularFactura_Factures.php',
        'js/alumnes-factura.js',
    ];

    private const PINNED_BLOBS = [
        'js/alumnes-factura.js' => self::INVOICE_JS_BLOB,
        'ajax/alumnes/guardarDadesFactura_Factures.php' => '20548601e3e226e056567daea0d6f6125ac2d7e2',
        'ajax/alumnes/anularFactura_Factures.php' => '291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6',
    ];

    /** @return array<string,mixed> */
    public static function inspect(string $root, array $settings): array
    {
        $root = rtrim($root, '/\\');
        $enabled = [];
        foreach (self::REQUIRED_FLAGS as $name) {
            // Unlike filter_var, empty, 'true', typos and absent flags do not pass.
            $enabled[$name] = ($settings[$name] ?? null) === '1';
        }

        $approvedBlob = trim((string) ($settings['SIF_UC001_APPROVED_JS_BLOB'] ?? ''));
        $approved = hash_equals(self::INVOICE_JS_BLOB, $approvedBlob);
        $missing = [];
        $observedBlobs = [];
        $mismatched = [];

        foreach (self::REQUIRED_FILES as $relative) {
            $path = $root . '/' . $relative;
            if (!is_file($path) || !is_readable($path) || filesize($path) < 1) {
                $missing[] = $relative;
                continue;
            }

            if (isset(self::PINNED_BLOBS[$relative])) {
                $content = file_get_contents($path);
                if (!is_string($content) || $content === '') {
                    $missing[] = $relative;
                    continue;
                }

                $sha = sha1('blob ' . strlen($content) . "\0" . $content);
                $observedBlobs[$relative] = $sha;
                if (!hash_equals(self::PINNED_BLOBS[$relative], $sha)) {
                    $mismatched[] = $relative;
                }
            }
        }

        sort($missing);
        sort($mismatched);
        $ready = !in_array(false, $enabled, true)
            && $approved
            && $missing === []
            && $mismatched === [];

        return [
            'state' => $ready ? 'AUTHORIZATION_AND_E2E_REQUIRED' : 'NO_GO_INCOMPLETE_PAGE',
            'ready_for_authenticated_runtime' => $ready,
            'safe_to_deploy' => false,
            'flags_enabled' => $enabled,
            'approved_js_blob' => $approved,
            'missing_files' => $missing,
            'mismatched_blobs' => $mismatched,
            'observed_blobs' => $observedBlobs,
            'expected_blobs' => self::PINNED_BLOBS,
            'limits' => 'Static prerequisites only; no authentication, browser, server routing, MySQL, SIF, PREPROD or deploy evidence',
        ];
    }

    /** @return array<string,string> */
    public static function environment(): array
    {
        $settings = [];
        foreach ([...self::REQUIRED_FLAGS, 'SIF_UC001_APPROVED_JS_BLOB'] as $name) {
            $value = getenv($name);
            $settings[$name] = is_string($value) ? $value : '';
        }

        return $settings;
    }
}
