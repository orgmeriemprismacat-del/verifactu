<?php
declare(strict_types=1);

// CLI-only regression of the reviewed WEB/PAY bundle/claim boundary.
// Load only the bounded source fragment from this trusted checkout.
// All SIF and SMTP operations below are test doubles; no network or DB.
if (PHP_SAPI !== 'cli') {
    exit(1);
}
error_reporting(E_ALL);
set_error_handler(static function (int $severity, string $message): never {
    throw new ErrorException($message, 0, $severity);
});

final class MailSMTPComvive
{
    public function __construct(private bool $accepted) {}
    public function enviat(): bool { return $this->accepted; }
}
final class GiftMailAckTestClient
{
    public array $claims = [];
    public array $completions = [];
    public function __construct(public string $mode = 'ok') {}
    public function claimNotificationBundle(string $id, string $code, string $recipient): array
    {
        $this->claims[] = [$id, $code, $recipient];
        if ($this->mode === 'lost_claim') throw new RuntimeException('timeout');
        $r = ['uuid_notification' => $id, 'should_send' => true, 'status' => 'SENDING',
            'uuid_delivery_attempt' => 'aaaaaaaa-bbbb-4ccc-8ddd-eeeeeeeeeeee'];
        switch ($this->mode) {
            case 'sent': $r['should_send'] = false; $r['status'] = 'SENT'; break;
            case 'sending': $r['should_send'] = false; $r['status'] = 'SENDING'; $r['reason'] = 'AMBIGUOUS'; break;
            case 'failed': $r['should_send'] = false; $r['status'] = 'FAILED'; $r['reason'] = 'FAILED_REQUIRES_REVIEW'; break;
            case 'wrong_id': $r['uuid_notification'] = '00000000-0000-4000-8000-000000000001'; break;
            case 'wrong_state': $r['status'] = 'PENDING'; break;
            case 'wrong_attempt': $r['uuid_delivery_attempt'] = 'invalid'; break;
        }
        return $r;
    }
    public function completeNotificationBundle(string $id, string $attempt, bool $accepted): array
    {
        $this->completions[] = [$id, $attempt, $accepted];
        if ($this->mode === 'lost_complete') throw new RuntimeException('timeout');
        return ['uuid_notification' => $id,
            'status' => $this->mode === 'wrong_complete' ? 'PENDING' : ($accepted ? 'SENT' : 'FAILED')];
    }
}
function giftMailAckRun(string $fragment, array $sifGiftRedemption, GiftMailAckTestClient $sifGiftClient,
    bool $ready = true, bool $accept = true, bool $factoryThrows = false): array
{
    require $fragment;
    $sends = 0;
    foreach ($expectedCodes as $code) {
        $sendGovernedGiftMail($code, 'synthetic@example.test', static function (string $recipient)
            use (&$sends, $accept, $factoryThrows) {
                ++$sends;
                if ($factoryThrows) throw new RuntimeException('synthetic');
                return new MailSMTPComvive($accept);
            }, $ready);
    }
    return [$sends, count($sifGiftClient->claims), count($sifGiftClient->completions), $giftMailIssues];
}
$count = 0;
function giftMailAckCheck(bool $ok, string $label): void
{
    global $count;
    if (!$ok) throw new RuntimeException($label);
    ++$count;
    echo 'PASS ' . $label . PHP_EOL;
}
$root = dirname(__DIR__, 2);
$web = file_get_contents($root . '/web/public/ajax/enviarInscripcioBescanvia.php');
$pay = file_get_contents($root . '/sif/private/checkout-release/ajax/enviarInscripcioBescanvia.php');
if (!is_string($web) || $web !== $pay) throw new RuntimeException('WEB/PAY mirror mismatch');
$start = strpos($web, "\t" . '$giftMailIssues = [];');
$end = $start === false ? false : strpos($web, "\n\t// Resolve credentials only after", $start);
if ($start === false || $end === false || $end <= $start) throw new RuntimeException('Mail boundary moved');
$fragment = tempnam(sys_get_temp_dir(), 'uc018-mail-ack-');
if ($fragment === false) throw new RuntimeException('Could not create test fragment');
try {
    $source = "<?php\n" . substr($web, $start, $end - $start);
    if (file_put_contents($fragment, $source) !== strlen($source)) throw new RuntimeException('Could not write test fragment');
    $codes = ['GIFT_REDEEM_INTERNAL_DETAIL_PRIMARY', 'GIFT_REDEEM_RESGUARD_PRIMARY',
        'GIFT_REDEEM_SECRETARY_CONFIRMATION', 'GIFT_REDEEM_INTERNAL_DETAIL_GMAIL',
        'GIFT_REDEEM_RESGUARD_SECONDARY', 'GIFT_REDEEM_STUDENT_CONFIRMATION'];
    $items = [];
    foreach ($codes as $i => $code) {
        $items[] = ['message_code' => $code, 'uuid_notification' => sprintf('11111111-2222-4333-8444-%012d', $i + 1)];
    }
    $valid = ['notification_bundle' => ['notifications' => $items]];
    $run = static fn (array $data, string $mode = 'ok', bool $ready = true, bool $accept = true, bool $throws = false): array
        => giftMailAckRun($fragment, $data, new GiftMailAckTestClient($mode), $ready, $accept, $throws);
    giftMailAckCheck($run($valid) === [6, 6, 6, []], 'six governed sends and completions');
    foreach (['sent', 'sending', 'failed', 'lost_claim', 'wrong_id', 'wrong_state', 'wrong_attempt'] as $mode) {
        $r = $run($valid, $mode);
        giftMailAckCheck(array_slice($r, 0, 3) === [0, 6, 0], $mode . ' no SMTP');
        giftMailAckCheck($mode === 'sent' ? $r[3] === [] : count($r[3]) === 6, $mode . ' correct review state');
    }
    $r = $run($valid, 'ok', false);
    giftMailAckCheck(array_slice($r, 0, 3) === [0, 0, 0] && count($r[3]) === 6, 'configuration unavailable: no claim');
    $r = $run($valid, 'ok', true, false);
    giftMailAckCheck(array_slice($r, 0, 3) === [6, 6, 6] && count($r[3]) === 6, 'SMTP false completion FAILED');
    foreach (['lost_complete', 'wrong_complete'] as $mode) {
        $r = $run($valid, $mode);
        giftMailAckCheck(array_slice($r, 0, 3) === [6, 6, 6] && count($r[3]) === 6, $mode . ' review, no retries');
    }
    $r = $run($valid, 'ok', true, true, true);
    giftMailAckCheck(array_slice($r, 0, 3) === [6, 6, 0] && count($r[3]) === 6, 'factory exception leaves ambiguous claim');
    $cases = ['absent' => [], 'empty' => ['notification_bundle' => []],
        'review' => ['notification_bundle' => ['status' => 'REVIEW_REQUIRED', 'notifications' => $items]],
        'partial' => ['notification_bundle' => ['notifications' => array_slice($items, 0, 5)]]];
    foreach (['duplicate_code', 'duplicate_uuid', 'bad_uuid', 'unknown_code'] as $case) {
        $bad = $items;
        switch ($case) {
            case 'duplicate_code': $bad[5]['message_code'] = $bad[0]['message_code']; break;
            case 'duplicate_uuid': $bad[5]['uuid_notification'] = $bad[0]['uuid_notification']; break;
            case 'bad_uuid': $bad[5]['uuid_notification'] = '11111111-2222-1333-8444-000000000006'; break;
            case 'unknown_code': $bad[5]['message_code'] = 'OTHER'; break;
        }
        $cases[$case] = ['notification_bundle' => ['notifications' => $bad]];
    }
    foreach ($cases as $label => $data) {
        $r = $run($data);
        giftMailAckCheck(array_slice($r, 0, 3) === [0, 0, 0]
            && in_array('BUNDLE_REQUIRES_REVIEW', $r[3], true), $label . ' no claims or SMTP');
    }
    echo "TOTAL $count PASS\n";
} finally {
    unlink($fragment);
}
