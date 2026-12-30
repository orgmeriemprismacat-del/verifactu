<?php
declare(strict_types=1);

/**
 * UC107 CURS only: stable incident codes for the operator and safe browser.
 * Pure classification: never consults or changes business state, never logs payload.
 */
final class Uc107CourseFailureDiagnostic
{
    public const BUILD = 'UC107-DIAG-20261230-04';
    private const STAGES = [
        'BEFORE_UC107', 'REQUEST_AUTHORIZATION', 'DOCUMENT_INPUT', 'DISCOUNT_ADMISSION',
        'POSTAL_INPUT', 'FORM_PREPARATION', 'WEB_WRITER_CONFIG', 'WEB_WRITER_CONNECT',
        'DOCUMENT_SCHEMA_PREFLIGHT', 'POSTAL_SCHEMA_PREFLIGHT', 'COURSE_INFO_SELECT', 'UC107_LOCK_AND_RECEIPT', 'UC107_CLAIM_AND_RESERVATION',
        'UC107_START_RECEIPT', 'UC106_JOURNAL_START', 'IDPAG_ALLOCATION',
        'UC106_JOURNAL_IDPAG', 'UC107_RECEIPT_IDPAG', 'IDPAG_RESERVED', 'PAYMENT_LINK_PREFLIGHT', 'SMTP_PREFLIGHT',
        'COURSE_ALERT_SELECT', 'SMTP_CREDENTIALS', 'SMTP_CREDENTIALS_COPY',
        'SMTP_CREDENTIALS_PRIMARY', 'PRECOMMIT_SMTP',
        'PRECOMMIT_SMTP_COPY', 'PRECOMMIT_SMTP_SECRETARIA',
        'PRECOMMIT_SMTP_NOTIFICATION', 'BUSINESS_TRANSACTION_BEGIN',
        'PROMOTION_TARIFF_RECHECK', 'TEMPORAL_PROMOTION_RECHECK',
        'PROMOTION_CLAIM', 'INSCRIPCIONS_INSERT', 'INSCRIPCIONS_INSERT_EXECUTE',
        'POST_INSERT_SNAPSHOTS', 'UC107_RECEIPT_COMPLETION',
        'BUSINESS_COMMIT', 'UC106_POSTCOMMIT_ACK', 'POSTCOMMIT_SMTP',
        'POSTCOMMIT_MAILING_SELECT', 'POSTCOMMIT_MAILING_INSERT',
        'POSTCOMMIT_POBLACIONS_SELECT', 'POSTCOMMIT_POBLACIONS_INSERT',
        'POSTCOMMIT_AUTH_SELECT', 'POSTCOMMIT_AUTH_FEUSOC',
        'POSTCOMMIT_SMTP_FEUSOC', 'POSTCOMMIT_SMTP_SECRETARIA',
        'POSTCOMMIT_SMTP_STUDENT', 'CLOSE_AFTER_COMMIT',
    ];

    /** @return array{code:string,status:int,stage:string,reference:string,errno:int,sqlstate:string,exception:string,committed:bool,reason:string,source:string,caller:string} */
    public static function inspect(Throwable $failure, string $stage, bool $attempted, bool $committed): array
    {
        $safeStage = in_array($stage, self::STAGES, true) ? $stage : 'UNKNOWN';
        $sqlFailure = self::findSqlException($failure);
        $code = self::code($failure, $safeStage, $attempted, $committed, $sqlFailure);
        $state = 'NONE';
        if ($sqlFailure !== null && method_exists($sqlFailure, 'getSqlState')) {
            $candidate = strtoupper((string) $sqlFailure->getSqlState());
            if (preg_match('/^[A-Z0-9]{5}$/D', $candidate) === 1) $state = $candidate;
        }
        return [
            'code' => $code,
            'status' => $code === 'CURS_FORM_INVALID' ? 422 : (in_array($code, ['CURS_PAYMENT_LINK_UNAVAILABLE','CURS_SMTP_CONFIG_UNAVAILABLE','CURS_WEB_WRITER_UNAVAILABLE','CURS_DOCUMENT_SCHEMA_REQUIRED','CURS_ADDRESS_SCHEMA_REQUIRED','CURS_COURSE_METADATA_UNAVAILABLE'], true) ? 503 : ($attempted ? 409 : (in_array((int) $failure->getCode(), [403, 404, 405, 422], true)
                ? (int) $failure->getCode() : 503))),
            'stage' => $safeStage,
            'reference' => bin2hex(random_bytes(8)),
            'errno' => $sqlFailure !== null ? (int) $sqlFailure->getCode() : 0,
            'sqlstate' => $state,
            'exception' => get_class($failure),
            'committed' => $committed,
            'reason' => self::safeReason($failure),
            'source' => self::safeLocation($failure->getFile(), $failure->getLine()),
            'caller' => self::safeCaller($failure),
        ];
    }

    public static function log(array $diagnostic): void
    {
        error_log('UC107_COURSE_FAILURE ref=' . $diagnostic['reference']
            . ' code=' . $diagnostic['code']
            . ' stage=' . $diagnostic['stage']
            . ' exception=' . $diagnostic['exception']
            . ' committed=' . ($diagnostic['committed'] ? '1' : '0')
            . ' mysql_errno=' . $diagnostic['errno']
            . ' sqlstate=' . $diagnostic['sqlstate']
            . ' reason=' . ($diagnostic['reason'] ?? 'UNCLASSIFIED')
            . ' source=' . ($diagnostic['source'] ?? 'UNKNOWN')
            . ' caller=' . ($diagnostic['caller'] ?? 'UNKNOWN')
            . ' build=' . self::BUILD);
    }

    public static function headers(array $diagnostic): void
    {
        header('Cache-Control: no-store, private');
        header('X-Prisma-Enrollment-Error: ' . $diagnostic['code']);
        // The confirmed duplicate is an expected academic rejection; retain
        // the machine code for the modal but keep the incident reference in logs.
        if ($diagnostic['code'] !== 'CURS_ACADEMIC_CONFLICT' || $diagnostic['status'] !== 409) {
            header('X-Prisma-Enrollment-Incident: ' . $diagnostic['reference']);
        }
    }

    /** Headers and text use exclusively safe classification data, no raw exception. */
    public static function respond(array $diagnostic, ?string $customMessage = null): void
    {
        http_response_code($diagnostic['status']);
        header('Content-Type: text/plain; charset=UTF-8');
        self::headers($diagnostic);
        if ($diagnostic['code'] === 'CURS_ACADEMIC_CONFLICT' && $diagnostic['status'] === 409) {
            echo 'Error: Ja estàs inscrit/a en aquest curs i edició. Si necessites modificar la teva inscripció o tens dubtes, contacta amb Secretaria.';
            return;
        }
        $message = $customMessage ?? self::publicMessage($diagnostic['code']);
        echo 'Error: ' . $message . ' Codi: ' . $diagnostic['code']
            . '. Referència: ' . $diagnostic['reference'] . '.';
    }

    private static function publicMessage(string $code): string
    {
        return match ($code) {
            'CURS_REQUEST_AUTHORIZATION' => 'No s’ha pogut validar la petició. Recarrega el formulari abans de tornar-ho a provar.',
            'CURS_FORM_INVALID' => 'Revisa les dades obligatòries del formulari. No s’ha creat cap matrícula.',
            'CURS_WEB_WRITER_UNAVAILABLE' => 'No s’ha pogut connectar al servei d’inscripcions. No s’ha creat cap matrícula en aquest intent.',
            'CURS_DOCUMENT_SCHEMA_REQUIRED', 'CURS_ADDRESS_SCHEMA_REQUIRED' => 'El servei d’inscripcions necessita una comprovació tècnica de les dades. No s’ha creat cap matrícula.',
            'CURS_COURSE_METADATA_UNAVAILABLE' => 'No s’ha pogut confirmar la informació del curs. No s’ha creat cap matrícula.',
            'CURS_SMTP_CONFIG_UNAVAILABLE' => 'No s’ha pogut preparar el correu d’inscripció. No s’ha creat cap matrícula en aquest intent.',
            'CURS_PAYMENT_LINK_UNAVAILABLE' => 'No s’ha pogut preparar l’enllaç de pagament. No s’ha creat cap matrícula en aquest intent.',
            'CURS_REQUEST_RETIRED' => 'L’intent anterior s’ha tancat sense matrícula. Inicia una sol·licitud nova.',
            'CURS_PENDING_REVIEW' => 'Hi ha una sol·licitud pendent de revisió. Consulta Secretaria abans de repetir-la.',
            'CURS_ACADEMIC_CONFLICT' => 'La matrícula necessita una comprovació de Secretaria abans de continuar.',
            'CURS_POSTCOMMIT_UNCERTAIN', 'CURS_SQL_COMMIT', 'CURS_COMMIT_UNCERTAIN' =>
                'La matrícula pot haver quedat registrada. No enviïs una altra sol·licitud i consulta Secretaria.',
            'CURS_SMTP_UNCONFIRMED' =>
                'No s’ha pogut verificar una notificació. La sol·licitud necessita revisió abans de continuar.',
            default => 'No s’ha pogut confirmar la inscripció. Conserva aquesta pantalla i consulta Secretaria abans de repetir-la.',
        };
    }

    /** Exact allowlist: never serialize arbitrary exception text or stack arguments. */
    private static function safeReason(Throwable $failure): string
    {
        if ($failure->getMessage() === 'UC106_SMTP_UNCONFIRMED') {
            $reason = $failure->getPrevious()?->getMessage();
            return in_array($reason, [
                'SMTP_AUTH_REFUSED','SMTP_ENVELOPE_SENDER_REFUSED','SMTP_RECIPIENT_REFUSED',
                'SMTP_DATA_UNCONFIRMED','SMTP_CONNECT_OR_TLS_FAILED','SMTP_ADDRESS_INVALID',
                'SMTP_MESSAGE_INVALID','SMTP_UNCONFIRMED',
            ], true) ? $reason : 'SMTP_UNCONFIRMED';
        }
        return match ($failure->getMessage()) {
            'No hi ha orígens web configurats' => 'WEB_ORIGINS_NOT_CONFIGURED',
            'Origen de petició no autoritzat' => 'WEB_ORIGIN_NOT_ALLOWED',
            'Petició AJAX requerida' => 'WEB_AJAX_REQUIRED',
            'WEB_DATABASE_CONFIGURATION_INVALID' => 'WEB_DATABASE_CONFIGURATION_INVALID',
            'Dedicated WEB writer unavailable or privileges not verified' => 'DEDICATED_WEB_WRITER_REFUSED',
            'WEB_DEV_ENROLLMENT_SCOPE_REFUSED' => 'WEB_DEV_ENROLLMENT_SCOPE_REFUSED',
            'Dedicated WEB configuration changed' => 'DEDICATED_WEB_CONFIGURATION_CHANGED',
            'Legacy economic or unqualified SQL blocked; use the authorized SIF operation' => 'LEGACY_WRITER_GUARD_REFUSED',
            'WEB_DB_CHARSET_UTF8MB4_FAILED' => 'WEB_DB_CHARSET_UTF8MB4_FAILED',
            'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE' => 'UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE',
            'UC087_WEB_SCHEMA_MIGRATION_REQUIRED' => 'UC087_WEB_SCHEMA_MIGRATION_REQUIRED',
            'ADDRESS_SCHEMA_UNAVAILABLE' => 'ADDRESS_SCHEMA_UNAVAILABLE',
            'ADDRESS_SCHEMA_MIGRATION_REQUIRED' => 'ADDRESS_SCHEMA_MIGRATION_REQUIRED',
            'COURSE_INFO_RESULT_BUFFER_FAILED' => 'COURSE_INFO_RESULT_BUFFER_FAILED',
            'COURSE_INFO_NOT_UNIQUE_OR_INVALID' => 'COURSE_INFO_NOT_UNIQUE_OR_INVALID',
            'COURSE_INVITATION_KEY_INVALID' => 'COURSE_INVITATION_KEY_INVALID',
            'COURSE_INVITATION_UNAVAILABLE' => 'COURSE_INVITATION_POLICY_REFUSED',
            'COURSE_INVITATION_SIGNING_SECRET_INVALID' => 'COURSE_INVITATION_SIGNING_SECRET_INVALID',
            'UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED' => 'COURSE_CHECKOUT_SIGNING_SECRET_INVALID',
            default => 'UNCLASSIFIED',
        };
    }

    private static function safeLocation(string $path, int $line): string
    {
        $file = basename($path);
        if (!in_array($file, [
            'enviarInscripcio.php','ConnexioBBDD_PreparedStatment.php',
            'WebDatabaseConfig.php','TransitionalDedicatedWebWriter.php','TransitionalLegacyWriterGuard.php','WebDevEnrollmentWriter.php',
            'Uc087EnrollmentSchemaGuard.php','PostalAddressValidation.php','PublicWebMutationAuthorization.php',
            'Uc087EnrollmentDocumentInput.php','Text.php','Numero.php','Template.php',
            'Uc107EnrollmentReceipt.php','Uc107EnrollmentWriteScope.php','Uc106EnrollmentAttemptJournal.php','MailSMTPComvive.php',
            'Uc107MysqliEnrollmentMutexStore.php','CourseCheckoutToken.php',
        ], true)) return 'UNKNOWN';
        return $file . ':' . max(0, $line);
    }

    private static function safeCaller(Throwable $failure): string
    {
        foreach ($failure->getTrace() as $frame) {
            if (!isset($frame['file'], $frame['line'])) continue;
            $location = self::safeLocation((string) $frame['file'], (int) $frame['line']);
            if ($location !== 'UNKNOWN') return $location;
        }
        return 'UNKNOWN';
    }

    private static function findSqlException(Throwable $failure): ?Throwable
    {
        for ($current = $failure, $depth = 0; $current !== null && $depth < 6; $current = $current->getPrevious(), $depth++) {
            if ($current instanceof mysqli_sql_exception) return $current;
        }
        return null;
    }

    private static function code(Throwable $failure, string $stage, bool $attempted, bool $committed, ?Throwable $sqlFailure): string
    {
        if ($committed || in_array($stage, [
            'UC106_POSTCOMMIT_ACK', 'POSTCOMMIT_SMTP', 'POSTCOMMIT_MAILING_SELECT',
            'POSTCOMMIT_MAILING_INSERT', 'POSTCOMMIT_POBLACIONS_SELECT',
            'POSTCOMMIT_POBLACIONS_INSERT', 'POSTCOMMIT_AUTH_SELECT',
            'POSTCOMMIT_AUTH_FEUSOC', 'POSTCOMMIT_SMTP_FEUSOC',
            'POSTCOMMIT_SMTP_SECRETARIA', 'POSTCOMMIT_SMTP_STUDENT',
            'CLOSE_AFTER_COMMIT',
        ], true)) return 'CURS_POSTCOMMIT_UNCERTAIN';

        $message = $failure->getMessage(); // compared with fixed, non-PII literal codes only
        if (!$attempted) {
            $reason = self::safeReason($failure);
            if ($stage === 'REQUEST_AUTHORIZATION' || in_array($reason, ['WEB_ORIGINS_NOT_CONFIGURED','WEB_ORIGIN_NOT_ALLOWED','WEB_AJAX_REQUIRED'], true)) return 'CURS_REQUEST_AUTHORIZATION';
            if ($stage === 'DOCUMENT_SCHEMA_PREFLIGHT' || in_array($reason, ['UC087_WEB_SCHEMA_PREFLIGHT_UNAVAILABLE','UC087_WEB_SCHEMA_MIGRATION_REQUIRED'], true)) return 'CURS_DOCUMENT_SCHEMA_REQUIRED';
            if ($stage === 'POSTAL_SCHEMA_PREFLIGHT' || in_array($reason, ['ADDRESS_SCHEMA_UNAVAILABLE','ADDRESS_SCHEMA_MIGRATION_REQUIRED'], true)) return 'CURS_ADDRESS_SCHEMA_REQUIRED';
            if (in_array($stage, ['WEB_WRITER_CONFIG','WEB_WRITER_CONNECT'], true) || in_array($reason, [
                'WEB_DATABASE_CONFIGURATION_INVALID','DEDICATED_WEB_WRITER_REFUSED','DEDICATED_WEB_CONFIGURATION_CHANGED','WEB_DEV_ENROLLMENT_SCOPE_REFUSED',
                'LEGACY_WRITER_GUARD_REFUSED','WEB_DB_CHARSET_UTF8MB4_FAILED',
            ], true)) return 'CURS_WEB_WRITER_UNAVAILABLE';
            if ($stage === 'COURSE_INFO_SELECT' || in_array($reason, ['COURSE_INFO_RESULT_BUFFER_FAILED','COURSE_INFO_NOT_UNIQUE_OR_INVALID'], true)) return 'CURS_COURSE_METADATA_UNAVAILABLE';
            if ($stage === 'FORM_PREPARATION' && in_array((int) $failure->getCode(), [1008,1010], true)) return 'CURS_FORM_INVALID';
        }
        if ($stage === 'SMTP_PREFLIGHT' && ($message === 'WEB_ENROLLMENT_SMTP_PARAMS_UNAVAILABLE' || $sqlFailure !== null)) return 'CURS_SMTP_CONFIG_UNAVAILABLE';
        if ($stage === 'PAYMENT_LINK_PREFLIGHT' && in_array($message, [
            'COURSE_INVITATION_KEY_INVALID', 'COURSE_INVITATION_UNAVAILABLE',
            'COURSE_INVITATION_SIGNING_SECRET_INVALID', 'UC014_COURSE_CHECKOUT_HMAC_SECRET_NOT_CONFIGURED',
        ], true)) return 'CURS_PAYMENT_LINK_UNAVAILABLE';
        if ($message === 'UC107_RECONCILED_REQUEST_RETIRED') return 'CURS_REQUEST_RETIRED';
        if ($message === 'UC107_ATTEMPT_REVIEW_REQUIRED' || $message === 'UC107_BATCH_REVIEW_REQUIRED') {
            return 'CURS_PENDING_REVIEW';
        }
        if ($message === 'UC107_EXISTING_ACTIVE_ENROLLMENT') return 'CURS_ACADEMIC_CONFLICT';
        if ($message === 'UC106_SMTP_UNCONFIRMED') return 'CURS_SMTP_UNCONFIRMED';
        if ($message === 'UC107_UNLOCK_FAILED_AFTER_ERROR' || $message === 'UC107_LOCK_OWNERSHIP_LOST'
            || $message === 'UC107_LOCK_UNAVAILABLE') return 'CURS_LOCK_UNCERTAIN';
        if (in_array($message, [
            'UC107_JOURNAL_SCHEMA_REQUIRED', 'UC107_INNODB_REQUIRED',
            'UC107_IDPAG_SEQUENCE_NOT_INITIALIZED', 'UC107_DATABASE_SCOPE_CHANGED',
        ], true)) return 'CURS_DATABASE_PREFLIGHT';
        if (str_starts_with($message, 'UC106_JOURNAL_')
            || str_starts_with($message, 'UC107_JOURNAL_')) return 'CURS_JOURNAL_FAILURE';
        if ($sqlFailure !== null) {
            // MySQL client errno 2014 is a cursor/result lifecycle problem,
            // not a missing INSERT column or a duplicate academic enrollment.
            if ((int) $sqlFailure->getCode() === 2014) {
                return 'CURS_SQL_COMMANDS_OUT_OF_SYNC';
            }
            return match ($stage) {
                'COURSE_ALERT_SELECT' => 'CURS_SQL_ALERT',
                'SMTP_CREDENTIALS', 'SMTP_CREDENTIALS_COPY', 'SMTP_CREDENTIALS_PRIMARY' => 'CURS_SQL_SMTP_CONFIG',
                'IDPAG_ALLOCATION', 'UC106_JOURNAL_IDPAG', 'UC107_RECEIPT_IDPAG' => 'CURS_SQL_RESERVATION',
                'INSCRIPCIONS_INSERT', 'INSCRIPCIONS_INSERT_EXECUTE' => 'CURS_SQL_INSERT',
                'POST_INSERT_SNAPSHOTS', 'PROMOTION_TARIFF_RECHECK',
                'TEMPORAL_PROMOTION_RECHECK', 'PROMOTION_CLAIM' => 'CURS_SQL_PRICE',
                'UC107_RECEIPT_COMPLETION', 'UC107_START_RECEIPT' => 'CURS_SQL_RECEIPT',
                'BUSINESS_COMMIT' => 'CURS_SQL_COMMIT',
                default => 'CURS_SQL_OTHER',
            };
        }
        if (!$attempted) return 'CURS_PREPARATION_FAILURE';
        if ($stage === 'BUSINESS_COMMIT') return 'CURS_COMMIT_UNCERTAIN';
        if (str_starts_with($message, 'UC107_')) return 'CURS_ENROLLMENT_GUARD';
        return 'CURS_INTERNAL_FAILURE';
    }
}
