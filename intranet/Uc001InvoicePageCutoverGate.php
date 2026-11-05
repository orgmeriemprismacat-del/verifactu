<?php

declare(strict_types=1);

/**
 * UC-001 invoice page preflight. A complete static inventory is necessary but
 * cannot prove session permissions, SIF availability, E2E or release approval.
 * This class has no I/O side effects except read-only filesystem checks.
 */
final class Uc001InvoicePageCutoverGate
{
    // UC007 query/selection completion, preserving the canonical PDF-only guard.
    // This pin does not supply the separate environment release approval.
    public const INVOICE_JS_BLOB = '1e76bf117b086e248a9b384dee3f0ea72a2945d1';

    private const REQUIRED_FLAGS = [
        'SIF_UC001_INVOICE_PAGE_ENABLED',
        'SIF_UC007_QUERY_ENABLED',
    ];

    private const RECTIFICATION_FLAG = 'SIF_UC005_RECTIFICATION_UI_ENABLED';

    // UC-005 is an OPTIONAL capability, not a prerequisite to UC-007 reading.
    private const RECTIFICATION_FILES = [
        'SifRectificationAccess.php',
        'ajax/alumnes/sifRectificarFactura.php',
    ];

    private const REQUIRED_FILES = [
        'LegacyInvoiceReadContext.php',
        'SifInvoiceReadContext.php',
        'Uc001ReadChannelGate.php',
        'InvoiceReadDatabaseConnection.php',
        'LegacyInvoiceReadAuthorization.php',
        'LegacyInvoiceMutationAuthorization.php',
        'SifAuthenticatedActor.php',
        'SifInternalApiClient.php',
        'SifInternalDocumentClient.php',
        'Uc001InvoicePageActorMode.php',
        'Uc001InvoicePageView.php',
        'Uc001HistoricalFullReadGate.php',
        'Uc001LegacyInvoiceLookup.php',
        'Uc001LegacyInvoiceDetail.php',
        'Uc001LegacyLookupEndpoint.php',
        'Intranet.php',
        'IntranetProva.php',
        'LegacyConnexioWeb.php',
        'ConnexioIntranet.php',
        'ConnexioWeb.php',
        'ConnexioGestio.php',
        'Usuari.php',
        'Text.php',
        'inc/comprovarSessio.php',
        'inc/missatgesError.php',
        'ajax/mostrarMain.php',
        'ajax/alumnes/sifFactures.php',
        'ajax/alumnes/sifDocument.php',
        'ajax/alumnes/consultaUsuarisFacturaRelacionada.php',
        'ajax/alumnes/mostrarTaulaUsuaris2.php',
        'ajax/alumnes/mostrarTotesFacturesUsuari_Factures.php',
        'ajax/alumnes/mostraModalConsultaInformacio_Factures.php',
        'ajax/alumnes/mostraModalPrevFactura_Factures.php',
        'ajax/alumnes/descarregaFactura.php',
        'ajax/alumnes/guardarDadesFactura_Factures.php',
        'ajax/alumnes/anularFactura_Factures.php',
        'js/alumnes-factura.js',
        'js/uc001-read-ui.js',
        'css/general.min.css',
        'css/variables.css',
        'img/sidebar.jpg',
        'css/forms.min.css',
        'css/table.css',
        'css/alerts.min.css',
        'css/modals.min.css',
        'css/alumnes-factura.css',
    ];

    private const PINNED_BLOBS = [
        'js/alumnes-factura.js' => self::INVOICE_JS_BLOB,
        'js/uc001-read-ui.js' => '3bdea117738627e9875fe5cefcf8b30d49f5e6ff',
        'ajax/alumnes/guardarDadesFactura_Factures.php' => '20548601e3e226e056567daea0d6f6125ac2d7e2',
        'ajax/alumnes/anularFactura_Factures.php' => '291830a5443da1c4bafbd10c6ff6bd4a5e0b79e6',
    ];

    // Approvals are EXPLICIT RELEASE DECISIONS, not hashes inferred from whatever
    // PHP happens to be present. These files define the authentication boundary.
    // Never put values from draft #409/#417 into production without review.
    private const SECURITY_FILE_APPROVAL_ENV = [
        'inc/comprovarSessio.php' => 'SIF_UC001_APPROVED_SESSION_BOOTSTRAP_BLOB',
        'LegacyInvoiceReadContext.php' => 'SIF_UC001_APPROVED_READ_CONTEXT_BLOB',
        'SifInvoiceReadContext.php' => 'SIF_UC001_APPROVED_SIF_READ_CONTEXT_BLOB',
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
            $path = $root . '/' . (preg_match('~^(?:css|js|img)/~', $relative) === 1
                ? 'public/' . $relative : $relative);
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
