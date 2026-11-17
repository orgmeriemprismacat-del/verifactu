<?php

declare(strict_types=1);

/**
 * CURS final signed DENIAL: bank proof is required for retry, no fake success.
 * Uses real verifier with synthetic PDO; no MySQL, Redsys, SMTP or writes.
 */
if (PHP_SAPI !== 'cli' || count($argv ?? []) !== 1) exit(2);
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Service\SignedDeniedCourseIntentProof;
use Prisma\Sif\Service\CourseLegacyNoticePolicy;
use Prisma\Sif\Exception\SifException;

final class FinalDenialFakeDb extends \PDO
{
    public array $notification = [];
    public array $evidence = [];
    public array $money = [];
    public int $writes = 0;
    public bool $tx = true;
    public function __construct() {}
    public function inTransaction(): bool { return $this->tx; }
    public function prepare(string $query, array $options = []): \PDOStatement|false
    {
        if (!str_starts_with(ltrim($query), 'SELECT')) {
            ++$this->writes;
            throw new \RuntimeException('No mutation permitted during bank proof');
        }
        if (str_contains($query, 'FROM redsys_notifications')) $bucket = 'notification';
        elseif (str_contains($query, 'FROM redsys_signed_callback_evidence')) $bucket = 'evidence';
        elseif (str_contains($query, 'FROM payment_transaction')) $bucket = 'payment_transaction';
        elseif (str_contains($query, 'FROM payment_external_receipt_claim')) $bucket = 'payment_external_receipt_claim';
        elseif (str_contains($query, 'FROM redsys_callback_queue')) $bucket = 'redsys_callback_queue';
        elseif (str_contains($query, 'FROM course_payment_fiscal_link')) $bucket = 'course_payment_fiscal_link';
        else throw new \RuntimeException('Unknown custodial source: ' . $query);
        return new FinalDenialFakeStmt($this, $bucket);
    }
}
final class FinalDenialFakeStmt extends \PDOStatement
{
    public function __construct(
        private FinalDenialFakeDb $db, private string $bucket
    ) {}
    public function execute(?array $params = null): bool
    {
        if (!is_array($params) || $params === []) throw new \RuntimeException('Unbound proof read');
        return true;
    }
    public function fetchAll(int $mode = \PDO::FETCH_DEFAULT, mixed ...$args): array
    {
        return match ($this->bucket) {
            'notification' => $this->db->notification,
            'evidence' => $this->db->evidence,
            default => $this->db->money[$this->bucket] ?? [],
        };
    }
    public function errorCode(): ?string { return '00000'; }
}
$db = new FinalDenialFakeDb();
$order = '123456789012';
$hash = str_repeat('a', 64);
$intent = [
    'SOURCE_TYPE' => 'CURS', 'SOURCE_ID' => '456', 'IDPAG' => 123,
    'DS_ORDER' => $order, 'UUID_INTENT' => '11111111-2222-4333-8444-555555555555',
    'STATUS' => 'PENDING', 'EXPECTED_AMOUNT' => '100.00',
    'CURRENCY' => 'EUR', 'TERMINAL' => '1',
];
$db->notification = [[
    'ID' => 90, 'DS_ORDER' => $order,
    'STATUS' => 'ERROR', 'SIGNATURE_VALID' => 1,
    'RESPONSE_CODE' => '0190', 'IMPORT' => '100.00',
    'CURRENCY_CODE' => '978', 'TERMINAL' => '1', 'PAYLOAD_HASH' => $hash,
]];
$db->evidence = [[
    'DS_ORDER' => $order, 'PAYLOAD_HASH' => $hash,
    'STATUS' => 'CAPTURED', 'RESPONSE_CODE' => '0190', 'IMPORT' => '100.00',
]];
$verify = new SignedDeniedCourseIntentProof();
$passed = 0;
$check = static function (bool $ok, string $label) use (&$passed): void {
    if (!$ok) throw new \RuntimeException('FAIL ' . $label);
    ++$passed;
    echo 'PASS ' . $label . PHP_EOL;
};
$reject = static function (\Closure $call, string $label) use ($check): void {
    try { $call(); }
    catch (SifException) { $check(true, $label); return; }
    throw new \RuntimeException('Expected bank rejection: ' . $label);
};
$expected = $verify->verify($db, $intent);
$check($expected['bank_hash'] === $hash
    && $expected['bank_reference'] === 'SIGNED_REDSYS_DENIAL:' . $order,
    'final bank-signed refusal qualifies for new-order retirement');

$bad = $intent;
$bad['STATUS'] = 'REVIEW';
$reject(static fn () => $verify->verify($db, $bad),
    'intent REVIEW cannot be retired as failed payment');
$db->notification[0]['STATUS'] = 'VALIDATED';
$reject(static fn () => $verify->verify($db, $intent),
    'bank-authorized status does not qualify');
$db->notification[0]['STATUS'] = 'ERROR';
$db->notification[0]['RESPONSE_CODE'] = '9998';
$reject(static fn () => $verify->verify($db, $intent),
    'intermediate 3DS status cannot be marked unpaid');
// Final non-0101..0299 refusals must be accepted ONLY when the same signed
// payload hash/amount/code is confirmed in the immutable bank journal.
foreach (['9915', '9094', '9671', '9672', '9673', '9675', '9676', '9677', '9885'] as $code) {
    $db->notification[0]['RESPONSE_CODE'] = $code;
    $db->evidence[0]['RESPONSE_CODE'] = $code;
    $verified = $verify->verify($db, $intent);
    $check($verified['bank_hash'] === $hash, "documented final bank refusal {$code} qualifies");
}
$db->notification[0]['RESPONSE_CODE'] = '9094';
$db->evidence[0]['RESPONSE_CODE'] = '9676';
$reject(static fn () => $verify->verify($db, $intent),
    'extra-denial code requires byte-identical signed journal proof');
$db->notification[0]['RESPONSE_CODE'] = '0190';
$db->evidence[0]['RESPONSE_CODE'] = '0190';
foreach (['0300', '0400', '0481', '0900', '0909', '0912', '0913', '0944',
    '8210', '8220', '9997', '9998', '9999', '9000', '9900'] as $code) {
    $db->notification[0]['RESPONSE_CODE'] = $code;
    $db->evidence[0]['RESPONSE_CODE'] = $code;
    $reject(static fn () => $verify->verify($db, $intent),
        "non-payment/technical/intermediate {$code} never retires a bank intent");
}
$db->notification[0]['RESPONSE_CODE'] = '0190';
$db->evidence[0]['RESPONSE_CODE'] = '0190';
$db->notification[0]['SIGNATURE_VALID'] = 0;
$reject(static fn () => $verify->verify($db, $intent),
    'unsigned refusal does not authorize retry');
$db->notification[0]['SIGNATURE_VALID'] = 1;
$db->evidence[0]['PAYLOAD_HASH'] = str_repeat('b', 64);
$reject(static fn () => $verify->verify($db, $intent),
    'signed archive hash contradiction blocks');
$db->evidence[0]['PAYLOAD_HASH'] = $hash;
$db->evidence[] = $db->evidence[0];
$reject(static fn () => $verify->verify($db, $intent),
    'second signed envelope requires review');
array_pop($db->evidence);
$db->notification[0]['IMPORT'] = '99.00';
$reject(static fn () => $verify->verify($db, $intent),
    'bank amount changed before retirement');
$db->notification[0]['IMPORT'] = '100.00';
foreach ([
    'payment_transaction',
    'payment_external_receipt_claim',
    'redsys_callback_queue',
    'course_payment_fiscal_link',
] as $source) {
    $db->money[$source] = [['ID' => 1]];
    $reject(static fn () => $verify->verify($db, $intent),
        $source . ' prevents a second charge');
    unset($db->money[$source]);
}
$db->tx = false;
$reject(static fn () => $verify->verify($db, $intent),
    'signed proof cannot be read outside locked transaction');
$db->tx = true;
$retired = $intent;
$retired['STATUS'] = 'CANCELLED';
$proof = [
    'VERIFIED_BY' => SignedDeniedCourseIntentProof::VERIFIED_BY,
    'BANK_REFERENCE' => $expected['bank_reference'],
    'BANK_EVIDENCE_SHA256' => $expected['bank_hash'],
];
$verify->verifyRetired($db, $retired, $proof);
$check($db->writes === 0,
    'later order rechecks previous refusal without writing anything');
$proof['BANK_EVIDENCE_SHA256'] = str_repeat('c', 64);
$reject(static fn () => $verify->verifyRetired($db, $retired, $proof),
    'bank proof digest mutation is blocked after retirement');
// A partially updated FTP release must not rely on the legacy mail class
// to classify final signed bank refusals. The old entry point remains aligned.
foreach (['0190','9915','9094','9671','9676','9677','9885','9998','0300','0909','9999','9000',''] as $response) {
    $check(
        SignedDeniedCourseIntentProof::isVerifiedFinalUnpaidResponseForRetry($response)
            === CourseLegacyNoticePolicy::isVerifiedFinalUnpaidResponseForRetry($response),
        'retry proof and legacy compatibility predicate agree for ' . ($response ?: '(empty)')
    );
}
$check(!SignedDeniedCourseIntentProof::isVerifiedFinalUnpaidResponseForRetry(190),
    'integer or untrusted reply is not a bank refusal code');
echo "UC014 signed final bank refusal: {$passed} checks PASS (no DB/SMTP)\n";
