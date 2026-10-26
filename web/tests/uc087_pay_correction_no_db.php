<?php
declare(strict_types=1);

/**
 * Prepared, NOT EXECUTED: real CURS screen + billing session/CSRF/nonce and SIF
 * frozen-recipient policy, with synthetic enrollment reads only. No HTTP, DB,
 * Redsys or environment configuration. IDOtro stays OFF in every child.
 * After explicit test authorization: php web/tests/uc087_pay_correction_no_db.php
 */
$root = dirname(__DIR__, 2);
$temporary = sys_get_temp_dir() . '/uc087-pay-correction-' . bin2hex(random_bytes(8));
$files = [
    'web/pagina_confirmar_facturacio_automatic.php',
    'web/CourseCheckoutToken.php', 'web/CourseCheckoutPostGuard.php',
    'web/inc/PrismaPayUrls.php', 'web/inc/CourseBillingConfirmation.php',
    'web/inc/FiscalRecipientIdentification.php', 'web/inc/Uc087StudentDocument.php',
    'web/inc/Uc019DeniedOfferConsentPolicy.php',
    'web/inc/uc087/SifException.php',
    'web/inc/uc087/AeatRecipientCountryCatalog.php',
    'web/inc/uc087/FiscalRecipientIdentificationBoundary.php',
    'sif/src/Service/CourseBillingConfirmationPolicy.php',
    'web/tests/uc087_pay_correction_fixture.php',
];
$checks = 0;
$check = static function (bool $condition, string $label) use (&$checks): void {
    if (!$condition) throw new RuntimeException('UC087_PAY_CORRECTION_FAIL: ' . $label);
    ++$checks;
};
$remove = static function (string $directory) use (&$remove): void {
    foreach (scandir($directory) ?: [] as $entry) {
        if ($entry === '.' || $entry === '..') continue;
        $path = $directory . '/' . $entry;
        if (is_dir($path)) $remove($path);
        else unlink($path);
    }
    rmdir($directory);
};
try {
    foreach ($files as $file) {
        $target = $temporary . '/' . $file;
        if (!is_dir(dirname($target)) && !mkdir(dirname($target), 0700, true)) {
            throw new RuntimeException('UC087_PAY_FIXTURE_DIRECTORY_FAILED');
        }
        if (!copy($root . '/' . $file, $target)) {
            throw new RuntimeException('UC087_PAY_FIXTURE_COPY_FAILED');
        }
        $check(hash_file('sha256', $root . '/' . $file) === hash_file('sha256', $target),
            'exact runtime/test copy ' . $file);
    }
    mkdir($temporary . '/sessions', 0700);
    // These two adapters substitute only DB access. The checkout token, POST
    // authorization, screen, fiscal normalizers and session helper remain real.
    file_put_contents($temporary . '/web/ConnexioBBDD_PreparedStatment.php', <<<'PHP'
<?php
final class ConnexioBBDDSTMT {
    public mixed $connexio = null;
    public function connectarBD(): void { ++$GLOBALS['uc087_connections']; }
    public function desconectarBD(): void {}
}
PHP);
    file_put_contents($temporary . '/web/inc/JasomNovicePaymentGate.php', <<<'PHP'
<?php
final class JasomNovicePaymentGate {
    public static function assertCanPrepare(mixed $connection, array $post): array {
        ++$GLOBALS['uc087_gate_reads'];
        return $GLOBALS['uc087_approved'];
    }
}
PHP);

    $cases = [
        // status, old nonce usable, editable form, new nonce emitted
        'valid_new_recipient' => [200, false, false, true],
        'missing_name' => [409, false, false, false],
        'array_name' => [409, false, false, false],
        'array_country' => [409, false, false, false],
        'array_id_type' => [409, false, false, false],
        'array_id_country' => [409, false, false, false],
        'missing_nif' => [409, false, false, false],
        'invalid_email' => [422, false, true, false],
        'foreign_idotro_off' => [422, false, true, false],
        'forged_csrf' => [409, true, false, false],
        'array_csrf' => [409, true, false, false],
        'different_enrollment' => [409, true, false, false],
        'expired_session' => [409, false, false, false],
        'missing_action' => [409, false, false, false],
        'wrong_action' => [409, false, false, false],
        'array_action' => [409, false, false, false],
        'null_action' => [409, false, false, false],
        'integer_action' => [409, false, false, false],
        'missing_action_forged_csrf' => [409, true, false, false],
        'array_action_forged_csrf' => [409, true, false, false],
        'missing_action_expired' => [409, false, false, false],
        'wrong_action_different_enrollment' => [409, true, false, false],
    ];
    foreach ($cases as $case => [$status, $oldUsable, $editable, $newNonce]) {
        $process = proc_open([
            PHP_BINARY, '-d', 'session.save_path=' . $temporary . '/sessions',
            $temporary . '/web/tests/uc087_pay_correction_fixture.php', $case,
        ], [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes,
            $temporary);
        if (!is_resource($process)) throw new RuntimeException('UC087_PAY_CHILD_FAILED');
        fclose($pipes[0]);
        $output = stream_get_contents($pipes[1]); fclose($pipes[1]);
        $errors = stream_get_contents($pipes[2]); fclose($pipes[2]);
        $exit = proc_close($process);
        $check($exit === 0, $case . ' child exits cleanly: ' . $errors);
        $result = json_decode($output, true, 32, JSON_THROW_ON_ERROR);
        $check(($result['status'] ?? null) === $status, $case . ' response status');
        $check(($result['old_nonce_usable'] ?? null) === $oldUsable, $case . ' old nonce policy');
        $check(($result['editable'] ?? null) === $editable, $case . ' editable form policy');
        $check(($result['new_nonce'] ?? null) === $newNonce, $case . ' new consent policy');
        $check(($result['gate_reads'] ?? null) === 1 && ($result['connections'] ?? null) === 1,
            $case . ' authoritative gate read without an enrollment INSERT');
        $check(($result['unsafe_reflection'] ?? true) === false,
            $case . ' no malformed fiscal value reflected');
        $check(($result['manual_review'] ?? true) === false,
            $case . ' no ordinary document-authenticity review');
        $check(($result['session_open'] ?? true) === false, $case . ' session lock released');
        $check(($result['id_other_enabled'] ?? true) === false, $case . ' IDOtro remains OFF');
        if ($case === 'valid_new_recipient') {
            $check(($result['separate_payer'] ?? false) === true,
                'replacing student suggestion does not replace declared payer');
            $check(($result['frozen_same_allowed'] ?? false) === true
                && ($result['frozen_changed_refused'] ?? false) === true,
                'SIF accepts same frozen recipient and refuses changed pending intent');
        }
        if ($case === 'foreign_idotro_off') {
            $check(($result['foreign_fields_retained'] ?? false) === true,
                'foreign document issuer and ES domicile retained independently for correction');
        }
    }
    echo 'UC087 PAY correction: ' . $checks . " PASS (synthetic PHP session, no DB/HTTP/Redsys)\n";
} finally {
    if (is_dir($temporary)) $remove($temporary);
}
