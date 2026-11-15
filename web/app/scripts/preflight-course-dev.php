<?php
declare(strict_types=1);
require_once __DIR__ . '/../PrismaWebLayout.php';


/**
 * UC-014 DEV: read-only gate for a controlled WEB upload and enrollment tests.
 *
 * php web/app/scripts/preflight-course-dev.php
 *
 * Does not mutate rows, send HTTP, SMTP, payments or AEAT registrations.
 * CLI-only; refuses PRE/PROD, even when called after copying to the wrong host.
 * Prints booleans and counts only, never credentials, names, DNI or coupon codes.
 */
if (PHP_SAPI !== 'cli' && !defined('PRISMA_DEV_PREFLIGHT_HTTP_VALIDATED')) {
    http_response_code(404);
    exit(2);
}

$checks = [];
$warnings = [];
$tables = [];
$environment = strtolower(trim((string) getenv('SIF_ENV')));
$dbName = trim((string) getenv('WEB_DB_NAME'));
$checks['environment_is_dev'] = $environment === 'development';
$checks['web_database_is_web_dev'] = $dbName === 'web_dev';
$webDbPassword = getenv('WEB_DB_PASSWORD');
$checks['web_dev_password_configured'] = is_string($webDbPassword) && $webDbPassword !== '';
unset($webDbPassword);
$checks['php_8_2_plus'] = PHP_VERSION_ID >= 80200;
$checks['mysqli_extension_available'] = extension_loaded('mysqli');
$checks['openssl_extension_available'] = extension_loaded('openssl');

// UC-020a: read-only Carnet Jove readiness. Do NOT call the SOAP provider,
// submit a document or include URL/credentials in the authenticated output.
// These booleans show config prerequisites, not actual eligibility or uptime.
$cjEnabled = filter_var(getenv('WEB_CARNET_JOVE_ENABLED') ?: '0', FILTER_VALIDATE_BOOLEAN);
$cjWsdl = trim((string) getenv('WEB_CARNET_JOVE_WSDL'));
$cjWsdlParts = parse_url($cjWsdl);
$cjUser = trim((string) getenv('WEB_CARNET_JOVE_USER'));
$cjPassword = getenv('WEB_CARNET_JOVE_PASSWORD');
$checks['carnet_jove_enabled'] = $cjEnabled;
$checks['carnet_jove_soap_extension_available'] = extension_loaded('soap') && class_exists('SoapClient', false);
$checks['carnet_jove_wsdl_https_configured'] = is_array($cjWsdlParts)
    && ($cjWsdlParts['scheme'] ?? '') === 'https'
    && is_string($cjWsdlParts['host'] ?? null)
    && $cjWsdlParts['host'] !== ''
    && !isset($cjWsdlParts['user']) && !isset($cjWsdlParts['pass'])
    && !isset($cjWsdlParts['fragment']);
$checks['carnet_jove_user_configured'] = $cjUser !== '';
$checks['carnet_jove_password_configured'] = is_string($cjPassword) && $cjPassword !== '';
$checks['carnet_jove_preview_adapter_exists'] = is_file(PrismaWebLayout::path('inc/buscarAlumneCarnetJove.php'));
$checks['carnet_jove_post_guard_exists'] = is_file(PrismaWebLayout::path('inc/CourseRegistrationPriceGuard.php'));
$checks['carnet_jove_configuration_present_not_verified'] =
    $checks['carnet_jove_enabled']
    && $checks['carnet_jove_soap_extension_available']
    && $checks['carnet_jove_wsdl_https_configured']
    && $checks['carnet_jove_user_configured']
    && $checks['carnet_jove_password_configured']
    && $checks['carnet_jove_preview_adapter_exists']
    && $checks['carnet_jove_post_guard_exists'];
unset($cjEnabled, $cjWsdl, $cjWsdlParts, $cjUser, $cjPassword);
$checks['configuration_class_exists'] = is_file(PrismaWebLayout::path('inc/WebDatabaseConfig.php'));
$checks['persistent_idpag_allocator_exists'] = is_file(PrismaWebLayout::path('ConnexioBBDD_PreparedStatment.php'));
$checks['price_guard_exists'] = is_file(PrismaWebLayout::path('inc/CourseRegistrationPriceGuard.php'));
$checks['dev_activation_policy_exists'] = is_file(PrismaWebLayout::path('inc/CourseRegistrationDevActivation.php'));
$checks['promo_guard_exists'] = is_file(PrismaWebLayout::path('inc/CourseRegistrationPromotionGuard.php'));
$checks['customer_credit_ui_exists'] = is_file(PrismaWebLayout::path('InscripcioCurs.php'));
$checks['enrollment_endpoint_exists'] = is_file(PrismaWebLayout::path('ajax/enviarInscripcio.php'));
$checks['price_snapshot_migration_source_exists'] = is_file(
    PrismaWebLayout::path('database/migrations/2026_10_14_course_enrollment_pricing_snapshot.sql')
);
require_once PrismaWebLayout::path('inc/CourseRegistrationDevActivation.php');
$checks['new_pricing_flag_explicit'] = getenv('WEB_COURSE_AUTHORITATIVE_PRICING_ENABLED') === '1';
$checks['new_pricing_effectively_enabled'] = CourseRegistrationDevActivation::pricingFromEnvironment();
$checks['promotion_fiscal_bridge_explicit'] = getenv('WEB_COURSE_PROMO_FISCAL_BRIDGE_CONFIRMED') === '1';
$checks['credit_preview_explicit'] = getenv('WEB_SIF_CREDIT_CHECKOUT_UI_PREVIEW_ENABLED') === '1';
$checks['credit_preview_effectively_enabled'] = CourseRegistrationDevActivation::previewFromEnvironment();
$checks['real_credit_spending_forbidden'] = true;
$smtpMode = strtolower(trim((string) getenv('WEB_DEV_SMTP_MODE')));
$testRecipient = trim((string) getenv('WEB_DEV_SMTP_TEST_RECIPIENT'));
$checks['smtp_dev_sink_or_mock'] = in_array($smtpMode, ['mock', 'sink'], true)
    || ($smtpMode === 'redirect' && filter_var($testRecipient, FILTER_VALIDATE_EMAIL) !== false
        && strpbrk($testRecipient, "\r\n") === false);
$checks['smtp_dev_redirect_test_inbox'] = $smtpMode === 'redirect'
    && filter_var($testRecipient, FILTER_VALIDATE_EMAIL) !== false;
$checks['browser_preflight_token_configured'] =
    strlen((string) getenv('WEB_DEV_PREFLIGHT_TOKEN')) >= 32;
$checks['smtp_isolation_code_present'] = is_file(PrismaWebLayout::path('MailSMTPComvive.php'));
$checks['aeat_not_enabled_for_production'] = getenv('SIF_AEAT_PRODUCTION_ENABLED') !== '1'
    && !in_array(strtolower(trim((string) getenv('SIF_AEAT_MODE'))), ['production', 'prod'], true);

$gateway = (string) getenv('REDSYS_GATEWAY_URL');
$gatewayHost = strtolower((string) parse_url($gateway, PHP_URL_HOST));
$checks['redsys_sandbox_host_configured'] = $gateway === 'https://sis-t.redsys.es:25443/sis/realizarPago'
    || ($gateway === '' && strtolower(trim((string) getenv('SIF_ENV'))) === 'development');

$apiUrl = (string) getenv('SIF_INTERNAL_API_BASE_URL');
$apiHost = strtolower((string) parse_url($apiUrl, PHP_URL_HOST));
$checks['sif_dev_url_configured'] = $apiHost === 'pay-dev.prisma.cat'
    && strtolower((string) parse_url($apiUrl, PHP_URL_SCHEME)) === 'https';

// UC020b WEB->SIF readiness, strictly local/read-only. These checks never
// send a signed request, generate a token, create an enrollment or expose keys.
$uc020bStageKey = (string) getenv('SIF_INTERNAL_API_KEY_ID');
$uc020bStageSecret = getenv('SIF_INTERNAL_API_SECRET');
$checks['uc020b_pending_enrollment_enabled'] =
    getenv('WEB_UC020B_PENDING_ENROLLMENT_DEV_ENABLED') === '1';
$checks['uc020b_web_stage_enabled'] =
    getenv('WEB_UC020B_SIF_STAGE_DEV_ENABLED') === '1';
$checks['uc020b_evidence_upload_enabled'] =
    getenv('WEB_UC020B_EVIDENCE_UPLOAD_DEV_ENABLED') === '1';
$checks['uc020b_web_stage_url_exact'] =
    getenv('WEB_UC020B_SIF_STAGE_URL') ===
    'https://pay-dev.prisma.cat/api/discount-sensitive/stage-pending.php';
$checks['uc020b_web_stage_hmac_key_id_format'] =
    preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $uc020bStageKey) === 1;
$checks['uc020b_web_stage_hmac_secret_length'] =
    is_string($uc020bStageSecret) && strlen($uc020bStageSecret) >= 32;
$checks['uc020b_web_stage_curl_available'] =
    function_exists('curl_init') && defined('CURLOPT_PROTOCOLS')
    && defined('CURLPROTO_HTTPS');
$checks['uc020b_web_stage_client_present'] =
    is_file(PrismaWebLayout::path('inc/UC020bWebStageClient.php'));
$checks['uc020b_web_stage_local_config_ready_not_http_tested'] =
    $checks['environment_is_dev'] && $checks['web_database_is_web_dev']
    && $checks['uc020b_pending_enrollment_enabled']
    && $checks['uc020b_web_stage_enabled']
    && $checks['uc020b_web_stage_url_exact']
    && $checks['uc020b_web_stage_hmac_key_id_format']
    && $checks['uc020b_web_stage_hmac_secret_length']
    && $checks['uc020b_web_stage_curl_available']
    && $checks['uc020b_web_stage_client_present'];
unset($uc020bStageKey, $uc020bStageSecret);

$db = null;
if ($checks['environment_is_dev'] && $checks['web_database_is_web_dev']
    && $checks['mysqli_extension_available'] && $checks['configuration_class_exists']) {
    try {
        require_once PrismaWebLayout::path('inc/WebDatabaseConfig.php');
        $config = WebDatabaseConfig::read();
        // The DB's configured name MUST have been validated above.
        $db = new mysqli(
            (string) $config['host'],
            (string) $config['user'],
            (string) $config['password'],
            (string) $config['name'],
            (int) $config['port']
        );
        $db->set_charset('utf8mb4');
        $checks['web_dev_database_connects'] = true;
        $query = $db->query(
            "SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES
              WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN
              ('inscripcions', 'curs', 'preu', 'descomptes', 'respGrups',
               'promocions', 'trobades', 'idpag_sequence',
               'course_enrollment_pricing_snapshot', 'params',
               'group_enrollment_attempts', 'info_pack', 'packs',
                'poblacions_validar', 'descomptes_grup', 'uc091_group_quote_snapshot')"
        );
        while ($row = $query->fetch_assoc()) {
            $tables[(string) $row['TABLE_NAME']] = strtoupper((string) $row['ENGINE']);
        }
        $query->free();
    } catch (Throwable) {
        $checks['web_dev_database_connects'] = false;
        $warnings[] = 'Cannot connect to web_dev or inspect read-only table metadata.';
    }
} else {
    $checks['web_dev_database_connects'] = false;
}

foreach (['inscripcions', 'curs', 'preu', 'descomptes', 'idpag_sequence'] as $table) {
    $checks['table_' . $table] = isset($tables[$table]);
}
$checks['idpag_sequence_innodb'] = ($tables['idpag_sequence'] ?? '') === 'INNODB';
$checks['idpag_counter_initialized'] = false;
$checks['idpag_counter_not_behind_legacy'] = false;
if ($db instanceof mysqli && $checks['table_idpag_sequence']) {
    try {
        $result = $db->query('SELECT LAST_IDPAG FROM idpag_sequence WHERE ID = 1');
        $counter = $result->fetch_assoc()['LAST_IDPAG'] ?? null;
        $result->free();
        $checks['idpag_counter_initialized'] = $counter !== null && ctype_digit((string) $counter);
        if ($checks['idpag_counter_initialized'] && isset($tables['inscripcions'])) {
            $max = (int) $db->query(
                'SELECT COALESCE(MAX(IDPAG), 0) AS max_id FROM inscripcions'
            )->fetch_assoc()['max_id'];
            if (isset($tables['respGrups'])) {
                $max = max($max, (int) $db->query(
                    'SELECT COALESCE(MAX(IDPAG), 0) AS max_id FROM respGrups'
                )->fetch_assoc()['max_id']);
            }
            $checks['idpag_counter_not_behind_legacy'] = (int) $counter >= $max;
        }
    } catch (Throwable) {
        $warnings[] = 'Could not verify the persistent IDPAG counter against legacy tables.';
    }
}

// Read-only catalog check: this only proves some active Carnet Jove (type 2)
// tariff exists. Course/edition-specific eligibility still needs a separate
// DB check and a real provider response. Do not return students or amounts.
$checks['carnet_jove_active_tariff_any_course'] = false;
if ($db instanceof mysqli && isset($tables['descomptes'])) {
    try {
        $cjTariffResult = $db->query(
            "SELECT 1 FROM descomptes
              WHERE TIPUS = 2 AND DATAI <= CURRENT_TIMESTAMP
              AND (DATAF IS NULL OR CURRENT_TIMESTAMP <= DATAF) LIMIT 1"
        );
        $checks['carnet_jove_active_tariff_any_course'] =
            $cjTariffResult instanceof mysqli_result && $cjTariffResult->num_rows > 0;
        if ($cjTariffResult instanceof mysqli_result) $cjTariffResult->free();
    } catch (Throwable) {
        $warnings[] = 'Could not verify presence of an active Carnet Jove tariff.';
    }
}

$checks['promo_web_tables_innodb'] =
    ($tables['inscripcions'] ?? '') === 'INNODB'
    && ($tables['promocions'] ?? '') === 'INNODB'
    && ($tables['course_enrollment_pricing_snapshot'] ?? '') === 'INNODB';
$checks['promo_code_sources_present'] = isset($tables['promocions'], $tables['trobades']);

// UC-015/UC-118 read-only acceptance for PACK/GRUP. This authenticated
// preflight never reads params.VALOR, touches students or starts SMTP/IDPAG.
// A PASS is a prerequisite for controlled tests, not proof of delivery.
$checks['pack_writer_exists'] = is_file(PrismaWebLayout::path('ajax/enviarInscripcioPack.php'));
$checks['group_writer_exists'] = is_file(PrismaWebLayout::path('DescompteGrup.php'));
$checks['group_post_endpoint_exists'] = is_file(PrismaWebLayout::path('ajax/enviaDades_DescompteGrup.php'));
$checks['group_smtp_reader_exists'] = is_file(PrismaWebLayout::path('inc/Uc118GroupSmtpCredentialsReader.php'));
$checks['pack_group_mail_transport_exists'] = is_file(PrismaWebLayout::path('MailSMTPComvive.php'));
$checks['pack_catalog_tables_present'] = isset($tables['packs'], $tables['info_pack']);
$checks['group_attempt_journal_present'] = isset($tables['group_enrollment_attempts']);
$checks['group_attempt_journal_innodb'] =
    ($tables['group_enrollment_attempts'] ?? '') === 'INNODB';

// The actual UC118GroupStorageEngineGuard checks EIGHT transactional tables,
// not just the three initially surfaced by this preflight. Show each result
// as a boolean so an operator can distinguish missing tables and bad engines
// before allocating any IDPAG or attempting an enrollment.
$groupRequiredTables = [
    'respGrups', 'inscripcions', 'poblacions_validar',
    'group_enrollment_attempts', 'curs', 'preu',
    'descomptes_grup', 'uc091_group_quote_snapshot',
];
$checks['group_all_required_tables_innodb'] = true;
foreach ($groupRequiredTables as $groupTable) {
    $ready = ($tables[$groupTable] ?? '') === 'INNODB';
    $checks['group_required_' . $groupTable . '_innodb'] = $ready;
    if (!$ready) {
        $checks['group_all_required_tables_innodb'] = false;
    }
}
$checks['group_responsible_innodb'] = ($tables['respGrups'] ?? '') === 'INNODB';
$checks['pack_group_enrollments_innodb'] = ($tables['inscripcions'] ?? '') === 'INNODB';
$checks['pack_group_smtp_profile_formacio_unique'] = false;
$checks['pack_group_smtp_profile_secretaria_unique'] = false;
$checks['pack_group_smtp_profiles_readonly_checked'] = false;
if ($db instanceof mysqli && isset($tables['params'])) {
    try {
        // COUNT only: do not select or expose the value, identity, or password.
        $sql = "SELECT TIPUS, COUNT(*) AS n FROM params
            WHERE TIPUS IN (
                'autentificacioInscripcioCopiaInscripcionsFormacio',
                'autentificacioInscripcio'
            ) AND DATAI <= CURRENT_TIMESTAMP
              AND (DATAF IS NULL OR DATAF >= CURRENT_TIMESTAMP)
            GROUP BY TIPUS";
        $active = $db->query($sql);
        if (!($active instanceof mysqli_result)) {
            throw new RuntimeException('PACK_GROUP_SMTP_PARAMS_READ_FAILED');
        }
        $profileCounts = [];
        try {
            while ($profile = $active->fetch_assoc()) {
                $profileCounts[(string) $profile['TIPUS']] = (int) $profile['n'];
            }
        } finally {
            $active->free();
        }
        $checks['pack_group_smtp_profile_formacio_unique'] =
            ($profileCounts['autentificacioInscripcioCopiaInscripcionsFormacio'] ?? 0) === 1;
        $checks['pack_group_smtp_profile_secretaria_unique'] =
            ($profileCounts['autentificacioInscripcio'] ?? 0) === 1;
        $checks['pack_group_smtp_profiles_readonly_checked'] = true;
        unset($profileCounts);
    } catch (Throwable) {
        // A DB or schema fault is NO-GO; never guess a missing key is valid.
        $warnings[] = 'Could not verify PACK/GRUP active WEB.params profile counts.';
    }
}
$checks['pack_group_dev_mail_redirect_qa'] = $environment === 'development'
    && $smtpMode === 'redirect'
    && filter_var($testRecipient, FILTER_VALIDATE_EMAIL) !== false
    && strpbrk($testRecipient, "\r\n") === false;
$packGroupReadiness = [
    'environment_is_dev', 'web_database_is_web_dev',
    'web_dev_database_connects', 'idpag_sequence_innodb',
    'idpag_counter_initialized', 'idpag_counter_not_behind_legacy',
    'pack_writer_exists', 'group_writer_exists',
    'group_post_endpoint_exists', 'group_smtp_reader_exists',
    'pack_group_mail_transport_exists', 'pack_catalog_tables_present',
    'group_attempt_journal_innodb', 'group_responsible_innodb',
    'pack_group_enrollments_innodb', 'group_all_required_tables_innodb',
    'pack_group_smtp_profiles_readonly_checked',
    'pack_group_smtp_profile_formacio_unique',
    'pack_group_smtp_profile_secretaria_unique',
];

if ($db instanceof mysqli) {
    $db->close();
}

// Upload-only scope does not authorize payment; data-level smoke is a
// second independent gate. No "GO" for fiscal or card test is inferred.
$uploadChecks = [
    'environment_is_dev', 'web_database_is_web_dev', 'php_8_2_plus',
    'mysqli_extension_available', 'openssl_extension_available',
    'configuration_class_exists', 'persistent_idpag_allocator_exists',
    'price_guard_exists', 'dev_activation_policy_exists', 'promo_guard_exists', 'customer_credit_ui_exists',
    'enrollment_endpoint_exists', 'aeat_not_enabled_for_production',
];
$enrollmentChecks = array_merge($uploadChecks, [
    'web_dev_database_connects', 'web_dev_password_configured', 'table_inscripcions', 'table_curs',
    'table_preu', 'table_descomptes', 'table_idpag_sequence',
    'idpag_sequence_innodb', 'idpag_counter_initialized',
    'idpag_counter_not_behind_legacy', 'smtp_dev_sink_or_mock',
    'smtp_isolation_code_present',
]);
$allTrue = static function (array $required) use ($checks): bool {
    foreach ($required as $name) {
        if (($checks[$name] ?? false) !== true) {
            return false;
        }
    }
    return true;
};

$answer = [
    'scope' => 'UC014_DEV_READ_ONLY',
    'timestamp_utc' => gmdate('Y-m-d\TH:i:s\Z'),
    'environment' => $environment,
    'database_name' => $dbName,
    'checks' => $checks,
    'gates' => [
        'GO_UPLOAD_CODE_DEV' => $allTrue($uploadChecks),
        'GO_NORMAL_ENROLLMENT_SMOKE_DEV' => $allTrue($enrollmentChecks),
        'GO_PROMO_SMOKE_DEV' => $allTrue($enrollmentChecks)
            && $checks['promo_web_tables_innodb']
            && $checks['promo_code_sources_present']
            && $checks['new_pricing_flag_explicit']
            && $checks['promotion_fiscal_bridge_explicit'],
        'GO_PACK_GROUP_READONLY_PREREQUISITES_DEV' => $allTrue($packGroupReadiness),
        'GO_PACK_GROUP_SMTP_QA_CONFIGURATION_ONLY' => $allTrue($packGroupReadiness)
            && $checks['pack_group_dev_mail_redirect_qa'],
        'GO_REDSYS_SANDBOX_CONFIGURATION_ONLY' => $allTrue($enrollmentChecks)
            && $checks['redsys_sandbox_host_configured']
            && $checks['sif_dev_url_configured'],
        // A valid configuration is not a successful HTTPS/WSDL/SOAP probe.
        // Keep NO-GO until the provider confirms its interface and authorized
        // tests prove both preview and checkout with consented test identities.
        'GO_CARNET_JOVE_LIVE_VALIDATION' => false,
        'GO_REAL_CREDIT_SPENDING' => false,
        'GO_PRODUCTION' => false,
    ],
    'warnings' => $warnings,
    'notes' => [
        'Upload gate checks code and safe environment only; PHP lint and browser smoke still required.',
        'Normal-enrollment gate does not authorize real Redsys, SMTP to users, AEAT or fiscal issuance.',
        'PACK/GRUP gates check only read-only prerequisites; they never confirm E2E enrollment or mailbox delivery.',
        'The UC118 group readiness includes all 8 required InnoDB tables; missing and wrong-engine entries remain NO-GO.',
        'Promo gate only permits a controlled test after verifying the WEB/SIF fiscal snapshot reader.',
        'Flags do not activate automatically. Never set the fiscal bridge flag without SIF evidence.',
        'Carnet Jove checks only report presence of configuration; no DNS, WSDL, SOAP, DNI or provider call occurs.',
    ],
];
echo json_encode($answer, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . PHP_EOL;
exit($answer['gates']['GO_UPLOAD_CODE_DEV'] ? 0 : 1);
