<?php
declare(strict_types=1);

/** Child of uc087_pay_correction_no_db.php; copied unchanged into its fixture. */
if (!str_starts_with(basename(dirname(__DIR__, 2)), 'uc087-pay-correction-')
    || !is_dir(dirname(__DIR__, 2) . '/sessions')) {
    throw new RuntimeException('UC087_PAY_FIXTURE_REQUIRES_ISOLATED_TREE');
}
ob_start();
require dirname(__DIR__) . '/app/CourseCheckoutToken.php';
require dirname(__DIR__) . '/app/inc/CourseBillingConfirmation.php';
require dirname(__DIR__, 2) . '/sif/src/Service/CourseBillingConfirmationPolicy.php';
putenv('SIF_ENV=development');
putenv('SIF_REDSYS_COURSE_CUTOVER_ENABLED=1'); // isolated screen fixture only
putenv('SIF_REDSYS_COURSE_LEGACY_DRAIN_CONFIRMED=1');
putenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED=0');
putenv('UC014_COURSE_CHECKOUT_HMAC_SECRET=uc087-pay-synthetic-secret-at-least-thirty-two-characters');
$GLOBALS['uc087_connections'] = 0;
$GLOBALS['uc087_gate_reads'] = 0;
$originalApproved = [
    'idpag' => '777', 'enrollment_id' => 88, 'payment_amount' => '70.00',
    'course_title' => 'Synthetic course',
];
$GLOBALS['uc087_approved'] = $originalApproved;
$token = CourseCheckoutToken::issue(777, 88);
$payer = ['name' => 'Declared Payer', 'document' => '12345678Z'];
$original = [
    'name' => 'Original Recipient', 'nif' => 'B12345678', 'id_type' => 'NIF',
    'address' => 'Synthetic Street 1', 'cp' => '08001', 'city' => 'Barcelona',
    'province' => 'Barcelona', 'country' => 'ES', 'email' => 'test@example.invalid',
];
$csrf = CourseBillingConfirmation::begin($originalApproved, $token, $payer);
$previous = CourseBillingConfirmation::confirm($originalApproved, $token, $csrf, $original);
$_POST = [
    'idPag' => '777', 'checkout_token' => $token, 'importPagare' => '70.00',
    'billing_csrf' => $csrf, 'confirmar_facturacio' => '1',
];
foreach ($original as $key => $value) $_POST['billing_' . $key] = $value;
$case = $argv[1] ?? '';
switch ($case) {
    case 'valid_new_recipient': $_POST['billing_name'] = 'Different Company'; break;
    case 'missing_name': unset($_POST['billing_name']); break;
    case 'array_name': $_POST['billing_name'] = ['UC087_UNSAFE_REFLECTION']; break;
    case 'array_country': $_POST['billing_country'] = ['UC087_UNSAFE_REFLECTION']; break;
    case 'array_id_type': $_POST['billing_id_type'] = ['UC087_UNSAFE_REFLECTION']; break;
    case 'array_id_country': $_POST['billing_id_country'] = ['UC087_UNSAFE_REFLECTION']; break;
    case 'missing_nif': unset($_POST['billing_nif']); break;
    case 'invalid_email': $_POST['billing_email'] = 'not-an-email'; break;
    case 'foreign_idotro_off':
        $_POST['billing_id_type'] = '03'; $_POST['billing_id_country'] = 'FR';
        $_POST['billing_nif'] = 'AB-123/7'; break;
    case 'forged_csrf': $_POST['billing_csrf'] = str_repeat('e', 64); break;
    case 'array_csrf': $_POST['billing_csrf'] = ['UC087_UNSAFE_REFLECTION']; break;
    case 'different_enrollment': $GLOBALS['uc087_approved']['enrollment_id'] = 89; break;
    case 'missing_action': unset($_POST['confirmar_facturacio']); break;
    case 'wrong_action': $_POST['confirmar_facturacio'] = '0'; break;
    case 'array_action': $_POST['confirmar_facturacio'] = ['UC087_UNSAFE_REFLECTION']; break;
    case 'null_action': $_POST['confirmar_facturacio'] = null; break;
    case 'integer_action': $_POST['confirmar_facturacio'] = 1; break;
    case 'missing_action_forged_csrf':
        unset($_POST['confirmar_facturacio']);
        $_POST['billing_csrf'] = str_repeat('e', 64); break;
    case 'array_action_forged_csrf':
        $_POST['confirmar_facturacio'] = ['UC087_UNSAFE_REFLECTION'];
        $_POST['billing_csrf'] = str_repeat('e', 64); break;
    case 'wrong_action_different_enrollment':
        $_POST['confirmar_facturacio'] = '0';
        $GLOBALS['uc087_approved']['enrollment_id'] = 89; break;
    case 'missing_action_expired':
        unset($_POST['confirmar_facturacio']);
        // Same expiry branch as a normal correction; malformed action must
        // never turn an expired challenge into a new initialisation.
    case 'expired_session':
        session_start();
        $_SESSION['uc014_billing_confirmation_v1']['expires_at'] = time() - 1;
        session_write_close(); break;
    default: throw new RuntimeException('UC087_PAY_FIXTURE_CASE_UNKNOWN');
}
$_SERVER = [
    'REQUEST_METHOD' => 'POST', 'HTTP_HOST' => 'pay-dev.prisma.cat',
    'HTTP_ORIGIN' => 'https://pay-dev.prisma.cat', 'HTTP_SEC_FETCH_SITE' => 'same-origin',
];
register_shutdown_function(static function () use ($originalApproved, $token, $previous, $case): void {
    $html = (string) ob_get_clean();
    $result = [
        'status' => http_response_code() ?: 200,
        'old_nonce_usable' => false,
        'editable' => str_contains($html, 'name="billing_csrf"'),
        'new_nonce' => false,
        'gate_reads' => $GLOBALS['uc087_gate_reads'],
        'connections' => $GLOBALS['uc087_connections'],
        'unsafe_reflection' => str_contains($html, 'UC087_UNSAFE_REFLECTION')
            || preg_match('/value="Array"/', $html) === 1,
        'manual_review' => str_contains($html, 'revisió de secretaria'),
        'id_other_enabled' => getenv('SIF_UC087_IDOTRO_ISSUANCE_ENABLED') === '1',
    ];
    try {
        CourseBillingConfirmation::requireConfirmed($originalApproved, $token, $previous['nonce']);
        $result['old_nonce_usable'] = true;
    } catch (RuntimeException) {}
    if (preg_match('/name="billing_confirmation_nonce" value="([a-f0-9]{64})"/', $html, $match)) {
        $resolved = CourseBillingConfirmation::requireConfirmed($originalApproved, $token, $match[1]);
        $result['new_nonce'] = true;
        $result['separate_payer'] = $resolved['billing']['name'] === 'Different Company'
            && $resolved['payer']['name'] === 'Declared Payer';
        $policy = \Prisma\Sif\Service\CourseBillingConfirmationPolicy::class;
        $signed = $policy::normalize($resolved);
        $frozen = ['confirmed_billing' => $signed['billing'], 'declared_payer' => $signed['payer']];
        $policy::assertSameFrozen($frozen, $signed);
        $result['frozen_same_allowed'] = true;
        $frozen['confirmed_billing'] = $previous['billing'];
        try { $policy::assertSameFrozen($frozen, $signed); }
        catch (\Prisma\Sif\Exception\SifException $error) {
            $result['frozen_changed_refused'] = $error->getCode() === 409;
        }
    }
    if ($case === 'foreign_idotro_off') {
        $result['foreign_fields_retained'] = str_contains($html, 'value="03" selected')
            && preg_match('/name="billing_id_country"[^>]*value="FR"/', $html) === 1
            && preg_match('/name="billing_country"[^>]*value="ES"/', $html) === 1;
    }
    $result['session_open'] = session_status() === PHP_SESSION_ACTIVE;
    echo json_encode($result, JSON_THROW_ON_ERROR);
});
require dirname(__DIR__) . '/public/pagina_confirmar_facturacio_automatic.php';
