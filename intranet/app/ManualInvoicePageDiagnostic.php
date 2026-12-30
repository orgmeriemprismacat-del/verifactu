<?php
declare(strict_types=1);

/** Fixed, private diagnostics for loading the manual invoice screen; no fiscal writes. */
final class ManualInvoicePageDiagnostic
{
    public const PAGE_FILES = [
        'ACCESS_DEPENDENCY' => 'app/ManualInvoiceWorkspaceAccess.php',
        'CSRF_DEPENDENCY' => 'app/IntranetMutationCsrf.php',
        'HOME_DEPENDENCY' => 'app/IntranetDevHome.php',
        'PORTAL_DEPENDENCY' => 'app/IntranetDevAccess.php',
    ];
    public const AJAX_FILES = [
        'ACCESS_DEPENDENCY' => 'app/ManualInvoiceWorkspaceAccess.php',
        'CSRF_DEPENDENCY' => 'app/IntranetMutationCsrf.php',
        'ENTITY_READ_DEPENDENCY' => 'app/ManualInvoiceEntityReadModel.php',
        'PROVINCE_DEPENDENCY' => 'app/FiscalProvinceProposal.php',
        'DRAFT_DEPENDENCY' => 'app/ManualInvoiceDraftPreview.php',
        'SPECIALIST_READ_DEPENDENCY' => 'app/ManualInvoiceSpecialistSearch.php',
        'SPECIALIST_SESSION_DEPENDENCY' => 'app/ManualWorkspaceSpecialistSession.php',
        'ISSUE_JOURNAL_DEPENDENCY' => 'app/ManualInvoiceIssueSessionJournal.php',
        'ENTITY_JOURNAL_DEPENDENCY' => 'app/ManualInvoiceEntitySessionJournal.php',
    ];
    public const FORM_FILES = [
        'FORM_CSS' => 'public/css/facturacio-crear-factura-manual.css',
        'FORM_JS' => 'public/js/facturacio-crear-factura-manual.js',
        'PROVINCE_JS' => 'public/js/prisma-fiscal-province.js',
        'AJAX_GATEWAY' => 'public/ajax/facturacio/facturaManual.php',
        'AJAX_CONTROLLER' => 'app/ajax/facturacio/facturaManual.php',
        'SHELL_CSS' => 'public/css/intra-dev-access.css',
        'ENV_CSS' => 'public/css/intra-environments.css',
        'BOOTSTRAP_CSS' => 'public/assets/vendor/bootstrap.min.css',
        'GENERAL_CSS' => 'public/assets/css/general.min.css',
        'GENERAL_V5_CSS' => 'public/assets/css/general_v5.min.css',
        'INICI_CSS' => 'public/assets/css/inici.min.css',
        'HOME_CSS' => 'public/assets/css/home-topics.css',
        'PROFILE_CSS' => 'public/css/perfil-info.css',
        'SHELL_JS' => 'public/js/intra-dev-shell.js',
    ];
    public const NOTIFICATION_FILES = [
        'NOTIFICATION_CSS' => 'public/css/notificacions.css',
        'NOTIFICATION_JS' => 'public/js/notificacions.js',
    ];
    private const STAGES = [
        'REQUEST', 'PAGE_DEPENDENCIES', 'RUNTIME', 'HOST', 'SESSION_BOOTSTRAP',
        'SESSION_START', 'SESSION_DEPENDENCIES', 'SESSION_PRINCIPAL', 'SESSION_WEB_CONNECTION',
        'SESSION_WEB_KEY_QUERY', 'SESSION_WEB_KEY_CARDINALITY', 'SESSION_WEB_KEY_VALUE',
        'SESSION_INTRA_CONNECTION', 'SESSION_INTRA_USER_QUERY', 'SESSION_INTRA_USER_CARDINALITY',
        'SESSION_INTRA_USER_FETCH', 'SESSION_CREDENTIAL_MATCH', 'SESSION_CREDENTIAL_INTEGRITY',
        'SESSION_ROLES_REFRESH', 'SESSION_OK', 'SESSION_TIMESTAMP', 'SESSION_ACTOR',
        'ACL_CONNECTION', 'ACL_QUERY', 'ACL_CARDINALITY', 'ACL_RESULT', 'ACL_ROLES',
        'CSRF', 'LOGOUT_CSRF', 'FORM', 'SHELL_CONNECTION', 'SHELL_RENDER', 'PORTAL_RENDER',
        'AJAX_DEPENDENCIES','AJAX_SIF_DISCOVERY','AJAX_SIF_INVOICE_SEARCH','AJAX_SIF_PREVIEW','AJAX_LINKED_FISCAL_PREVIEW','AJAX_SEARCH_WEB','AJAX_SEARCH_WEB_CONFIG','AJAX_LINKED_SETTLEMENT','AJAX_RECEIPT_LOOKUP','AJAX_RECTIFICATION_SEARCH','AJAX_RECTIFICATION_WORKSPACE','AJAX_SIF_HISTORY','AJAX_DRAFT_PREVIEW','AJAX_OPERATION','AJAX_COURSE_INVITATION','AJAX_INDEPENDENT_TRANSFER','AJAX_EXTERNAL_TPV_WORKSPACE','AJAX_SIF_ISSUE_CLOSURE',
    ];

    /** Only callers' fixed paths, never a request parameter. */
    public static function assertDependencies(string $root, string &$stage, array $files): void
    {
        foreach ($files as $name => $relative) {
            $stage = $name;
            $file = $root . '/' . $relative;
            if (!is_file($file) || !is_readable($file) || (str_ends_with($relative, '.php') && is_link($file))) {
                throw new RuntimeException('Dependència de factura manual no disponible', 503);
            }
        }
        $stage = 'PAGE_DEPENDENCIES';
    }

    /** No message, SQL, stack, session, user, credentials or filesystem path in log or response. */
    public static function report(string $stage, int $status, Throwable $error): string
    {
        if (!in_array($stage, self::STAGES, true)
            && !array_key_exists($stage, self::PAGE_FILES) && !array_key_exists($stage, self::FORM_FILES)
            && !array_key_exists($stage, self::NOTIFICATION_FILES) && !array_key_exists($stage, self::AJAX_FILES)) {
            $stage = 'UNKNOWN';
        }
        $reference = bin2hex(random_bytes(8));
        $errno = 0;
        for ($cause = $error; $cause !== null; $cause = $cause->getPrevious()) {
            if ($cause instanceof mysqli_sql_exception) {
                $errno = (int) $cause->getCode();
                break;
            }
        }
        $type = match (true) {
            $error instanceof TypeError => 'type_error',
            $error instanceof Error => 'php_error',
            $error instanceof mysqli_sql_exception => 'mysqli_exception',
            $error instanceof RuntimeException => 'runtime_exception',
            default => 'exception',
        };
        $source = basename($error->getFile());
        if (preg_match('/^[A-Za-z0-9._-]{1,80}$/D', $source) !== 1) $source = '-';
        error_log(sprintf('INTRA_MANUAL_PAGE ref=%s stage=%s http=%d type=%s mysql_errno=%d source=%s:%d',
            $reference, $stage, $status, $type, $errno, $source, $error->getLine()));
        header('X-Prisma-Manual-Invoice-Reference: '.$reference);
        return $reference;
    }
}
