<?php

declare(strict_types=1);

/**
 * UC-001 invoice page preflight. A complete static inventory is necessary but
 * cannot prove session permissions, SIF availability, E2E or release approval.
 * This class has no I/O side effects except read-only filesystem checks.
 */
final class Uc001InvoicePageCutoverGate
{
    // Current main UC007 asset includes the separately gated UC004 invoice link
    // and its specialist recovery/partial-coverage actions.
    // Inventory pin only: the new source still needs the explicit external
    // approval and session/context pins. Never set or derive those values here.
    public const INVOICE_JS_BLOB = 'dc8c7abfba9937aa2f8be6b57780c48c6044e128';

    private const REQUIRED_FLAGS = [
        'SIF_UC001_INVOICE_PAGE_ENABLED',
        'SIF_UC007_QUERY_ENABLED',
    ];

    private const RECTIFICATION_FLAG = 'SIF_UC005_RECTIFICATION_UI_ENABLED';

    // UC-005 is an OPTIONAL capability, not a prerequisite to UC-007 reading.
    private const RECTIFICATION_FILES = [
        'app/SifRectificationAccess.php',
        'app/ajax/alumnes/sifRectificarFactura.php',
    ];

    private const REQUIRED_FILES = [
        'app/LegacyInvoiceReadContext.php',
        'app/SifInvoiceReadContext.php',
        'app/Uc001ReadChannelGate.php',
        'app/InvoiceReadDatabaseConnection.php',
        'app/IntranetIdentityEnvironment.php',
        'app/IntranetRuntimeEnvironment.php',
        'app/IntranetMysqliConnection.php',
        'app/LegacyInvoiceReadAuthorization.php',
        'app/LegacyInvoiceMutationAuthorization.php',
        'app/SifAuthenticatedActor.php',
        'app/SifInternalApiClient.php',
        'app/SifInternalDocumentClient.php',
        'app/Uc001InvoicePageActorMode.php',
        'app/Uc001InvoicePageView.php',
        'app/Uc001HistoricalFullReadGate.php',
        'app/Uc001LegacyInvoiceLookup.php',
        'app/Uc001LegacyInvoiceDetail.php',
        'app/Uc001LegacyLookupEndpoint.php',
        'app/Intranet.php',
        'app/IntranetProva.php',
        'app/LegacyConnexioWeb.php',
        'app/ConnexioIntranet.php',
        'app/ConnexioWeb.php',
        'app/ConnexioGestio.php',
        'app/Usuari.php',
        'app/Text.php',
        'app/inc/comprovarSessio.php',
        'app/inc/missatgesError.php',
        'app/ajax/mostrarMain.php',
        'app/ajax/alumnes/sifFactures.php',
        'app/ajax/alumnes/sifDocument.php',
        'app/ajax/alumnes/consultaUsuarisFacturaRelacionada.php',
        'app/ajax/alumnes/mostrarTaulaUsuaris2.php',
        'app/ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php',
        'app/ajax/alumnes/mostraModalConsultaInformacio_Factures.php',
        'app/ajax/alumnes/mostraModalPrevFactura_Factures.php',
        'app/ajax/alumnes/descarregaFactura.php',
        'app/ajax/alumnes/guardarDadesFactura_Factures.php',
        'app/ajax/alumnes/anularFactura_Factures.php',
        'public/js/alumnes-factura.js',
        'public/js/uc001-read-ui.js',
        'public/css/general.min.css',
        'public/css/variables.css',
        'public/img/sidebar.jpg',
        'public/css/forms.min.css',
        'public/css/table.css',
        'public/css/alerts.min.css',
        'public/css/modals.min.css',
        'public/css/alumnes-factura.css',
    ];

    private const PINNED_BLOBS = [
        'public/js/alumnes-factura.js' => self::INVOICE_JS_BLOB,
        'public/js/uc001-read-ui.js' => '3bdea117738627e9875fe5cefcf8b30d49f5e6ff',
        'app/ajax/alumnes/guardarDadesFactura_Factures.php' => '20548601e3e226e056567daea0d6f6125ac2d7e2',
        'app/ajax/alumnes/anularFactura_Factures.php' => '291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6',
    ];

    // Approvals are EXPLICIT RELEASE DECISIONS, not hashes inferred from whatever
    // PHP happens to be present. These files define the authentication boundary.
    // Never put values from draft #409/#417 into production without review.
    private const SECURITY_FILE_APPROVAL_ENV = [
        'app/inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
        'app/LegacyInvoiceReadContext.php' => 'SIF_UC001_APPROVED_READ_CONTEXT_BLOB',
        'app/SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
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

        $rectificationFlag = (string) ($settings[self::RECTIFICATION_FLAG] ?? '');
        // '0' and absent/empty disable rectification. Reject ambiguous values
        // (notably 'true', which the legacy API may interpret as enabled).
        $rectificationFlagValid = in_array($rectificationFlag, ['', '0', '1'], true);
        $rectificationEnabled = $rectificationFlag === '1';
        $enabled[self::RECTIFICATION_FLAG] = $rectificationEnabled;

        $approvedBlob = trim((string) ($settings['SIF_UC001_APPROVED_JS_BLOB'] ?? ''));
        $approved = hash_equals(self::INVOICE_JS_BLOB, $approvedBlob);
        $missing = [];
        $observedBlobs = [];
        $mismatched = [];
        $unapprovedSecurityFiles = [];
        $approvedSecurityBlobs = [];
        foreach (self::SECURITY_FILE_APPROVAL_ENV as $path => $variable) {
            $value = $settings[$variable] ?? null;
            // Only lower-case 40 hex Git blob SHAs are accepted. No default:
            // the mere existence of a nonempty bootstrap is not authorization.
            if (!is_string($value) || preg_match('/^[a-f0-9]{40}$/D', $value) !== 1) {
                $unapprovedSecurityFiles[] = $path;
                continue;
            }

            $approvedSecurityBlobs[$path] = $value;
        }
        $pinnedBlobs = array_merge(self::PINNED_BLOBS, $approvedSecurityBlobs);

        $requiredFiles = self::REQUIRED_FILES;
        if ($rectificationEnabled) {
            $requiredFiles = array_merge($requiredFiles, self::RECTIFICATION_FILES);
        }

        foreach ($requiredFiles as $relative) {
            $path = $root . '/' . $relative;
            if (!is_file($path) || !is_readable($path) || filesize($path) < 1) {
                $missing[] = $relative;
                continue;
            }

            if (isset($pinnedBlobs[$relative])) {
                $content = file_get_contents($path);
                if (!is_string($content) || $content === '') {
                    $missing[] = $relative;
                    continue;
                }

                $sha = sha1('blob ' . strlen($content) . "\0" . $content);
                $observedBlobs[$relative] = $sha;
                if (!hash_equals($pinnedBlobs[$relative], $sha)) {
                    $mismatched[] = $relative;
                }
            }
        }

        sort($missing);
        sort($mismatched);
        $requiredFlagsEnabled = true;
        foreach (self::REQUIRED_FLAGS as $name) {
            if (!$enabled[$name]) {
                $requiredFlagsEnabled = false;
            }
        }

        $ready = $requiredFlagsEnabled
            && $rectificationFlagValid
            && $approved
            && $missing === []
            && $mismatched === []
            && $unapprovedSecurityFiles === [];

        return [
            'state' => $ready ? 'AUTHORIZATION_AND_E2E_REQUIRED' : 'NO_GO_INCOMPLETE_PAGE',
            'ready_for_authenticated_runtime' => $ready,
            'safe_to_deploy' => false,
            'flags_enabled' => $enabled,
            'rectification_enabled' => $rectificationEnabled,
            'rectification_flag_valid' => $rectificationFlagValid,
            'required_file_count' => count($requiredFiles),
            'approved_js_blob' => $approved,
            'missing_files' => $missing,
            'mismatched_blobs' => $mismatched,
            'unapproved_security_files' => $unapprovedSecurityFiles,
            'security_approval_required' => self::SECURITY_FILE_APPROVAL_ENV,
            'observed_blobs' => $observedBlobs,
            'expected_blobs' => $pinnedBlobs,
            'limits' => 'Static prerequisites only; UC-005 optional for UC-007 reading; no authentication, browser, server routing, MySQL, SIF, PREPROD or deploy evidence',
        ];
    }

    /** @return array<string,string> */
    public static function environment(): array
    {
        $settings = [];
        foreach ([...self::REQUIRED_FLAGS, self::RECTIFICATION_FLAG, 'SIF_UC001_APPROVED_JS_BLOB',
            ...array_values(self::SECURITY_FILE_APPROVAL_ENV)] as $name) {
            $value = getenv($name);
            $settings[$name] = is_string($value) ? $value : '';
        }

        return $settings;
    }
}
