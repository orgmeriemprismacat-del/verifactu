<?php
declare(strict_types=1);

// Static safety contract: no DB, session, email, or SIF requests.
$root = dirname(__DIR__);
$paths = [
    'app/IntranetNoticeEconomicPolicy.php',
    'app/IntranetPendingNoticeWebReader.php',
    'app/IntranetPendingNoticeOutboxPolicy.php',
    'app/IntranetPendingNoticeOutboxConnection.php',
    'app/IntranetPendingNoticeOutboxRepository.php',
    'app/IntranetPendingNoticeOutboxSchemaGuard.php',
    'app/IntranetPendingNoticeQaPreflight.php',
    'app/IntranetPendingNoticeDeliveryPolicy.php',
    'app/IntranetPendingNoticeQaDeliveryPolicy.php',
    'app/IntranetPendingNoticeQaWorkerConnection.php',
    'app/IntranetPendingNoticeQaOutboxRepository.php',
    'app/IntranetPendingNoticeQaMailTransport.php',
    'app/IntranetPendingNoticeQaEnvelope.php',
    'app/IntranetPendingNoticeQaWorker.php',
    'app/IntranetRoutinePaymentInstructions.php',
    'app/IntranetPendingNoticePaymentLinkPolicy.php',
    'app/IntranetPendingNoticeCourseReader.php',
    'app/IntranetPendingCourseNoticeDraftReader.php',
    'app/IntranetPendingCourseMailComposer.php',
    'app/IntranetPendingNoticeAccess.php',
    'app/ajax/avisos-cursos-pendents.php',
    'app/ajax/avisos-cursos-pendents-llistat.php',
    'app/ajax/avisos-cursos-pendents-esborrany.php',
    'app/ajax/avisos-cursos-pendents-preparar.php',
    'app/pages/avisos-cursos-pendents.php',
    'public/ajax/avisos-cursos-pendents.php',
    'public/ajax/avisos-cursos-pendents-llistat.php',
    'public/ajax/avisos-cursos-pendents-esborrany.php',
    'public/ajax/avisos-cursos-pendents-preparar.php',
    'public/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php',
    'public/js/intra-pending-notice.js',
    'public/js/intra-pending-notice-list.js',
    'public/css/intra-pending-notice.css',
    'app/IntranetDevAccess.php',
    'tests/intra-pending-notice-course-list-no-db.php',
    'tests/intra-pending-notice-outbox-policy-no-db.php',
    'tests/intra-pending-notice-outbox-schema-guard-no-db.php',
    'tests/intra-pending-notice-qa-preflight-no-db.php',
    'scripts/qa-pending-course-notice-check.php',
    'tests/intra-pending-notice-delivery-policy-no-db.php',
    'tests/intra-pending-notice-outbox-connection-no-db.php',
    'tests/intra-pending-notice-qa-delivery-no-db.php',
    'tests/intra-pending-notice-qa-smtp-settings-no-db.php',
    'tests/intra-pending-notice-qa-envelope-no-db.php',
    'tests/intra-pending-notice-qa-worker-connection-no-db.php',
    'scripts/qa-pending-course-notice-worker.php',
    'database/migrations/2026_11_20_000001_pending_course_notice_outbox_dev.sql',
    'tests/intra-routine-payment-instructions-no-db.php',
    'tests/intra-pending-notice-payment-link-policy-no-db.php',
    'tests/intra-pending-notice-web-checkout-contract-no-db.php',
    'templates/inscripcions/pagaments/missatgeTextManeresPagar.php',
    'app/IntranetDevHome.php',
    'app/IntranetRuntimeEnvironment.php',
    'app/ajax/menu.php',
];
$source = [];
foreach ($paths as $path) {
    $content = file_get_contents($root . '/' . $path);
    if (!is_string($content) || $content === '') {
        throw new RuntimeException('Missing or empty asset: ' . $path);
    }
    $source[$path] = $content;
}
$checks = [
    'feature flag off by default' => str_contains($source['app/IntranetPendingNoticeAccess.php'], 'INTRA_PENDING_NOTICE_PREVIEW_ENABLED'),
    'session recheck' => str_contains($source['app/IntranetPendingNoticeAccess.php'], 'comprovarSessio.php'),
    'apartats ACL' => str_contains($source['app/IntranetPendingNoticeAccess.php'], 'LegacyInvoiceReadAuthorization::assertCanView'),
    'POST+CSRF' => str_contains($source['app/IntranetPendingNoticeAccess.php'], 'X_CSRF_TOKEN'),
    'temporary staff link uses its own route READ permission' =>
        str_contains($source['app/ajax/avisos-cursos-pendents.php'],
            "LegacyInvoiceReadAuthorization::assertCanView(\$user, '/alumnes/mostrar-alumne/')")
        && str_contains($source['app/ajax/avisos-cursos-pendents.php'],
            "'staff_payment_link_page' => \$canOpenSecretaryLink"),
    'WEB reader' => str_contains($source['app/ajax/avisos-cursos-pendents.php'], 'IntranetPendingNoticeWebReader::forEnrollment'),
    'select-only WEB connection' => str_contains($source['app/IntranetPendingNoticeWebReader.php'], 'ConnexioWeb')
        && str_contains($source['app/IntranetPendingNoticeWebReader.php'], 'SELECT ID, A_PAGAR, PAGAMENT'),
    'WEB fields decide notice' => str_contains($source['app/IntranetNoticeEconomicPolicy.php'], "['A_PAGAR']")
        && str_contains($source['app/IntranetNoticeEconomicPolicy.php'], "['PAGAMENT']"),
    'not an SIF invoice query' => !str_contains($source['app/ajax/avisos-cursos-pendents.php'], 'viewStudentEconomics'),
    'no legacy email mutator' => !preg_match('/sendMsgAvis|MailSMTP|registerPayment\s*\(/i', $source['app/ajax/avisos-cursos-pendents.php']),
    'same-origin JS' => str_contains($source['public/js/intra-pending-notice.js'], "fetch('/ajax/avisos-cursos-pendents.php'"),
    'no production endpoint in JS' => !str_contains($source['public/js/intra-pending-notice.js'], 'https://intranet.prisma.cat/ajax/'),
    'standard DEV shell' => str_contains($source['app/pages/avisos-cursos-pendents.php'], 'IntranetDevHome::render'),
    'public boundary page' => str_contains($source['public/cursos-previ-inici-cursos-avisar-inici-cursos-pendents.php'], 'IntranetPublicBoundary::enforce'),
    'public boundary AJAX' => str_contains($source['public/ajax/avisos-cursos-pendents.php'], 'IntranetPublicBoundary::enforce'),
    'no instructions on REVIEW' => str_contains($source['app/IntranetNoticeEconomicPolicy.php'], "'payment_instructions_allowed' => false"),
    'no email on preview' => str_contains($source['app/ajax/avisos-cursos-pendents.php'], "'email_sent' => false"),
    'no charges on preview' => str_contains($source['app/ajax/avisos-cursos-pendents.php'], "'mutation_performed' => false"),
    'course edition reader bounded' => str_contains($source['app/IntranetPendingNoticeCourseReader.php'], 'ORDER BY i.ID ASC LIMIT 31'),
    'course edition pending only' => str_contains($source['app/IntranetPendingNoticeCourseReader.php'], 'INNER JOIN curs c')
        && str_contains($source['app/IntranetPendingNoticeCourseReader.php'], "c.ESTAT='P'")
        && str_contains($source['app/IntranetPendingNoticeCourseReader.php'], 'correu_pendent_inici'),
    'course edition shared IDPAG safeguard' => str_contains($source['app/IntranetPendingNoticeCourseReader.php'], 'i.IDPAG > 0'),
    'course list CSRF + ACL' => str_contains($source['app/ajax/avisos-cursos-pendents-llistat.php'], "IntranetPendingNoticeAccess::assertPost('avisos-cursos-pendents-llistat.php')"),
    'course list no mail' => !preg_match('/MailSMTP|sendMsgAvis|registerPayment\\s*\\(/i', $source['app/ajax/avisos-cursos-pendents-llistat.php']),
    'course list public boundary' => str_contains($source['public/ajax/avisos-cursos-pendents-llistat.php'], 'IntranetPublicBoundary::enforce'),
    'selection client same-origin POST' => str_contains($source['public/js/intra-pending-notice-list.js'], "fetch('/ajax/avisos-cursos-pendents-llistat.php'"),
    'staff preview no send action' => !str_contains($source['public/js/intra-pending-notice-list.js'], "action: 'send'"),
    'no HTML injection by rows' => str_contains($source['public/js/intra-pending-notice-list.js'], 'textContent = String(content)'),
    'course selection present' => str_contains($source['app/pages/avisos-cursos-pendents.php'], 'intra-pending-notice-list-form'),
    'actual pending editions' => str_contains($source['app/ajax/avisos-cursos-pendents-llistat.php'], 'pendingEditions'),
    'original mail composer' => str_contains($source['app/IntranetPendingCourseMailComposer.php'], 'composeIndividual'),
    'server draft read current WEB' => str_contains($source['app/IntranetPendingCourseNoticeDraftReader.php'], 'FROM inscripcions i INNER JOIN curs c'),
    'draft endpoint authenticated' => str_contains($source['app/ajax/avisos-cursos-pendents-esborrany.php'], "assertPost('avisos-cursos-pendents-esborrany.php')"),
    'draft public boundary' => str_contains($source['public/ajax/avisos-cursos-pendents-esborrany.php'], 'IntranetPublicBoundary::enforce'),
    'draft UI uses authenticated server' => str_contains($source['public/js/intra-pending-notice-list.js'], "fetch('/ajax/avisos-cursos-pendents-esborrany.php'"),
    'draft never sends' => !preg_match('/MailSMTP|->send\\s*\\(/i', $source['app/ajax/avisos-cursos-pendents-esborrany.php']),

    'original payment template is used' => str_contains($source['app/IntranetRoutinePaymentInstructions.php'], 'missatgeTextManeresPagar.php'),
    'payment annex refuses missing link' => str_contains($source['app/IntranetRoutinePaymentInstructions.php'], 'IntranetPendingNoticePaymentLinkPolicy::assertEmailSafe'),
    'payment annex no mail send' => !preg_match('/MailSMTP|->send\\s*\\(/', $source['app/IntranetRoutinePaymentInstructions.php']),
    'payment annex production host isolation' => str_contains($source['app/IntranetPendingNoticePaymentLinkPolicy.php'], "'development'=>'pay-dev.prisma.cat'"),
    'payment annex tests' => str_contains($source['tests/intra-routine-payment-instructions-no-db.php'], 'fail-closed payment-template checks PASS'),
    'UC106 expires in 30 minutes' => str_contains($source['app/IntranetPendingNoticePaymentLinkPolicy.php'], "'maximum_ttl_seconds'=>1800"),
    'UC106 URL not email safe' => str_contains($source['app/IntranetPendingNoticePaymentLinkPolicy.php'], 'NOTICE_PAYMENT_UC106_TOKEN_TOO_SHORT_FOR_EMAIL'),
    'UC107 manual verification required' => str_contains($source['app/IntranetPendingNoticePaymentLinkPolicy.php'], 'NOTICE_PAYMENT_UC107_NEEDS_VERIFIED_HOLDER'),
    'new payment URL policy PHP tests' => str_contains($source['tests/intra-pending-notice-payment-link-policy-no-db.php'], 'payment link policy checks PASS'),
    'WEB checkout real token tests' => str_contains($source['tests/intra-pending-notice-web-checkout-contract-no-db.php'], 'CourseCheckoutToken::issue')
        && str_contains($source['tests/intra-pending-notice-web-checkout-contract-no-db.php'], 'Uc107ConfirmationTokenV2::issue'),


    'queue enabled only with separate flag' => str_contains($source['app/IntranetPendingNoticeAccess.php'], 'INTRA_PENDING_NOTICE_QUEUE_ENABLED'),
    'queue needs apartats send right' => str_contains($source['app/IntranetPendingNoticeAccess.php'], 'ROLS_ENVIAR_MSG'),
    'queue uses dedicated DB credentials' => str_contains($source['app/IntranetPendingNoticeOutboxConnection.php'], 'INTRA_PENDING_NOTICE_DB_USER'),
    'queue SQL uniqueness' => str_contains($source['database/migrations/2026_11_20_000001_pending_course_notice_outbox_dev.sql'], 'UNIQUE KEY UQ_INTRA_COURSE_NOTICE_KEY'),
    'schema metadata guard checked before DB use' => str_contains($source['app/IntranetPendingNoticeOutboxConnection.php'], 'IntranetPendingNoticeOutboxSchemaGuard::assertReady')
        && str_contains($source['app/IntranetPendingNoticeQaWorkerConnection.php'], 'IntranetPendingNoticeOutboxSchemaGuard::assertReady'),
    'schema guard requires exact unique hash identity' => str_contains($source['app/IntranetPendingNoticeOutboxSchemaGuard.php'], 'UQ_INTRA_COURSE_NOTICE_KEY')
        && str_contains($source['app/IntranetPendingNoticeOutboxSchemaGuard.php'], 'ascii_bin'),
    'schema guard detects unexpected triggers visible to worker' => str_contains($source['app/IntranetPendingNoticeOutboxSchemaGuard.php'], 'INTRA_NOTICE_OUTBOX_TRIGGERS_UNREVIEWED'),
    'schema guard PHP tests' => str_contains($source['tests/intra-pending-notice-outbox-schema-guard-no-db.php'], 'schema metadata checks PASS'),
    'queue DB cannot be WEB' => str_contains($source['app/IntranetPendingNoticeOutboxConnection.php'], "'intra_dev'"),
    'queue reuses no fiscal outbox' => !str_contains($source['app/IntranetPendingNoticeOutboxRepository.php'], 'notification_outbox'),
    'queue stores no email address' => !str_contains($source['app/IntranetPendingNoticeOutboxRepository.php'], 'recipient@example'),
    'queue holds unpaid without link' => str_contains($source['app/IntranetPendingNoticeOutboxPolicy.php'], 'HOLD_PAYMENT_LINK'),
    'queue never SMTP' => !preg_match('/MailSMTP|->send\\s*\\(/', $source['app/ajax/avisos-cursos-pendents-preparar.php']),
    'queue route uses separate SEND ACL' => str_contains($source['app/ajax/avisos-cursos-pendents-preparar.php'], 'assertMayPrepareSend'),
    'queue public boundary' => str_contains($source['public/ajax/avisos-cursos-pendents-preparar.php'], 'IntranetPublicBoundary::enforce'),
    'queue UI explicit non-send' => str_contains($source['app/pages/avisos-cursos-pendents.php'], 'Registrar a la cua (sense enviar correus)'),
    'delivery ambiguity no auto-retry' => str_contains($source['app/IntranetPendingNoticeDeliveryPolicy.php'], 'REVIEW'),
    'configuration allowlist' => str_contains($source['app/IntranetRuntimeEnvironment.php'], 'INTRA_PENDING_NOTICE_DB_DSN'),
    'QA requires separate flag' => str_contains($source['app/IntranetPendingNoticeQaWorkerConnection.php'], 'INTRA_PENDING_NOTICE_SMTP_QA_ENABLED'),
    'QA DB pinned to intra_dev' => str_contains($source['app/IntranetPendingNoticeQaWorkerConnection.php'], "'intra_dev'"),
    'QA worker account distinct from preparer' => str_contains($source['app/IntranetPendingNoticeQaWorkerConnection.php'], 'INTRA_PENDING_NOTICE_DB_USER'),
    'QA SQL claim before SMTP' => str_contains($source['app/IntranetPendingNoticeQaOutboxRepository.php'], 'FOR UPDATE')
        && str_contains($source['app/IntranetPendingNoticeQaOutboxRepository.php'], 'STUDENT_ATTEMPTS=1'),
    'QA SMTP destination only configured test mailbox' => str_contains($source['app/IntranetPendingNoticeQaMailTransport.php'], "addAddress($cfg['qa_to']"),
    'QA envelope checks persisted recipient hash' => str_contains($source['app/IntranetPendingNoticeQaEnvelope.php'], 'hash_equals($expectedRecipientSha256')
        && str_contains($source['app/IntranetPendingNoticeQaEnvelope.php'], "plan['recipient_sha256']"),
    'QA transport forwards saved hash to envelope' => str_contains($source['app/IntranetPendingNoticeQaMailTransport.php'], '$expectedRecipientSha256')
        && str_contains($source['app/IntranetPendingNoticeQaMailTransport.php'], 'IntranetPendingNoticeQaEnvelope::build'),
    'QA worker passes saved hash to SMTP callback' => str_contains($source['app/IntranetPendingNoticeQaWorker.php'], "(string)$job['RECIPIENT_SHA256']")
        && str_contains($source['scripts/qa-pending-course-notice-worker.php'], '$recipientSha256'),
    'QA resguard preserves original academic body' => str_contains($source['app/IntranetPendingNoticeQaEnvelope.php'], '$copyNote . $html')
        && str_contains($source['app/IntranetPendingNoticeQaEnvelope.php'], 'Resguard intern: còpia'),
    'QA envelope test cases' => str_contains($source['tests/intra-pending-notice-qa-envelope-no-db.php'], 'recipient change rejected against stored hash'),
    'QA never addresses student' => !str_contains($source['app/IntranetPendingNoticeQaMailTransport.php'], 'addAddress($intended'),
    'QA preflights PHPMailer' => str_contains($source['scripts/qa-pending-course-notice-worker.php'], 'IntranetPendingNoticeQaMailTransport::preflight()'),
    'QA manual CLI only' => str_contains($source['scripts/qa-pending-course-notice-worker.php'], "PHP_SAPI !== 'cli'")
        && str_contains($source['scripts/qa-pending-course-notice-worker.php'], "'--once'"),
    'QA safe preflight mode available' => str_contains($source['scripts/qa-pending-course-notice-worker.php'], "if ($mode === '--check')")
        && str_contains($source['scripts/qa-pending-course-notice-worker.php'], 'IntranetPendingNoticeQaPreflight::render')
        && str_contains($source['app/IntranetPendingNoticeQaPreflight.php'], "SMTP_NOT_CALLED")
        && str_contains($source['app/IntranetPendingNoticeQaPreflight.php'], "DB_NOT_MUTATED"),
    'QA preflight without enabling SMTP' => str_contains($source['app/IntranetPendingNoticeQaPreflight.php'], 'preflight(true)')
        && str_contains($source['app/IntranetPendingNoticeQaPreflight.php'], 'connect(true)')
        && str_contains($source['app/IntranetPendingNoticeQaMailTransport.php'], '!$readOnlyPreflight')
        && str_contains($source['app/IntranetPendingNoticeQaWorkerConnection.php'], '!$readOnlyPreflight'),
    'standalone no-arguments QA preflight CLI' => str_contains($source['scripts/qa-pending-course-notice-check.php'], "PHP_SAPI !== 'cli'")
        && str_contains($source['scripts/qa-pending-course-notice-check.php'], 'IntranetPendingNoticeQaPreflight::inspect'),
    'standalone preflight does not claim or send' => !preg_match('/::claimOne\\s*\\(|::send\\s*\\(|->send\\s*\\(/',
        $source['scripts/qa-pending-course-notice-check.php'] . $source['app/IntranetPendingNoticeQaPreflight.php']),
    'old --check routes through safe shared preflight' => str_contains($source['scripts/qa-pending-course-notice-worker.php'],
        'IntranetPendingNoticeQaPreflight::render'),
    'preflight pure PHP tests' => str_contains($source['tests/intra-pending-notice-qa-preflight-no-db.php'],
        'preflight output checks PASS'),
    'QA receipts distinct from real' => str_contains($source['app/IntranetPendingNoticeQaDeliveryPolicy.php'], "'QA_SENT'"),
    'QA receipts cannot mark WEB' => str_contains($source['app/IntranetPendingNoticeQaDeliveryPolicy.php'], 'return false;'),
    'QA worker rechecks WEB and intended recipient' => str_contains($source['app/IntranetPendingNoticeQaWorker.php'], 'assertCurrentDraft')
        && str_contains($source['app/IntranetPendingNoticeQaWorker.php'], 'RECIPIENT_SHA256'),
    'QA worker does not change WEB fields' => !str_contains($source['app/IntranetPendingNoticeQaWorker.php'], 'UPDATE inscripcions'),
    'SQL QA states' => str_contains($source['database/migrations/2026_11_20_000001_pending_course_notice_outbox_dev.sql'], "'QA_CLAIMED'"),
    'QA tests included' => str_contains($source['tests/intra-pending-notice-qa-delivery-no-db.php'], 'QA lifecycle checks PASS'),


];
foreach ($checks as $name => $ok) {
    if (!$ok) {
        fwrite(STDERR, 'FAIL: ' . $name . PHP_EOL);
        exit(1);
    }
    echo 'PASS: ' . $name . PHP_EOL;
}
echo count($checks) . ' static checks PASS' . PHP_EOL;
