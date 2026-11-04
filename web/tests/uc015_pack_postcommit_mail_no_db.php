<?php

declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/PackEnrollmentPostCommitMailer.php';

$pass = 0;
$check = static function(bool $good, string $name) use (&$pass): void {
    if (!$good) throw new RuntimeException('FAIL: ' . $name);
    ++$pass;
};
$reject = static function(callable $fn, string $error) use ($check): void {
    try { $fn(); }
    catch (RuntimeException $e) {
        $check($e->getMessage() === $error, 'denial ' . $error);
        return;
    }
    $check(false, 'missing denial ' . $error);
};

final class Uc015FakeMail
{
    public function __construct(private bool $accepted) {}
    public function enviat(): bool { return $this->accepted; }
}
$mk = static fn(string $name): array => [
    'user-fixture', 'secret-fixture', 'Sender', 'from@example.test',
    'Learner', 'learner@example.test', 'Recipient', 'recipient@example.test',
    $name, 'Synthetic body',
];
$batch = [$mk('A'), $mk('B'), $mk('C')];
$calls = [];
$sender = static function(array $args) use (&$calls): Uc015FakeMail {
    $calls[] = $args[8];
    return new Uc015FakeMail(true);
};
$reject(static fn () => PackEnrollmentPostCommitMailer::deliver(false, $batch, $sender), 'PACK_MAIL_BEFORE_COMMIT_DENIED');
$check($calls === [], 'no SMTP invocation before commit');
$reject(static fn () => PackEnrollmentPostCommitMailer::deliver(true, [], $sender), 'PACK_MAIL_BATCH_INVALID');
$check($calls === [], 'empty batch never sends');
$reject(static fn () => PackEnrollmentPostCommitMailer::deliver(true, [2 => $mk('A')], $sender), 'PACK_MAIL_BATCH_INVALID');
$check($calls === [], 'non-list batch never sends');
$reject(static fn () => PackEnrollmentPostCommitMailer::deliver(true, [$mk('A'), ['one']], $sender), 'PACK_MAIL_MESSAGE_INVALID');
$check($calls === [], 'invalid second message prevents partial send');
$bad = $mk('A');
$bad[1] = 12;
$reject(static fn () => PackEnrollmentPostCommitMailer::deliver(true, [$bad], $sender), 'PACK_MAIL_MESSAGE_INVALID');
$check($calls === [], 'wrong argument type prevents send');
$result = PackEnrollmentPostCommitMailer::deliver(true, $batch, $sender);
$check($result === ['attempted'=>3,'accepted'=>3,'mocked'=>0,'failed'=>0], 'all accepted');
$check($calls === ['A','B','C'], 'preserves legacy notification ordering');
$calls = [];
$mixed = static function(array $a) use (&$calls): Uc015FakeMail {
    $calls[] = $a[8];
    if ($a[8] === 'B') throw new RuntimeException('Synthetic network failure');
    return new Uc015FakeMail($a[8] !== 'C');
};
$result = PackEnrollmentPostCommitMailer::deliver(true, $batch, $mixed);
$check($result['attempted'] === 3, 'all attempted despite failure');
$check($result['accepted'] === 1, 'first success retained');
$check($result['failed'] === 2, 'transport rejection and throw recorded');
$check($calls === ['A','B','C'], 'failures do not skip later notices');
$result = PackEnrollmentPostCommitMailer::deliver(true, [$mk('M')], static fn() => new Uc015FakeMail(false), true);
$check($result === ['attempted'=>1,'accepted'=>0,'mocked'=>1,'failed'=>0], 'DEV mock is not a failed real SMTP');
$result = PackEnrollmentPostCommitMailer::deliver(true, [$mk('M')], static fn() => new Uc015FakeMail(false), false);
$check($result['failed'] === 1 && $result['mocked'] === 0, 'non-mock false is review');
$result = PackEnrollmentPostCommitMailer::deliver(true, [$mk('X')], static fn() => new stdClass());
$check($result['failed'] === 1, 'no acceptance method is review');
$reject(static fn () => PackEnrollmentPostCommitMailer::deliver(true, array_fill(0, 11, $mk('X')), $sender), 'PACK_MAIL_BATCH_INVALID');

// No data are sent over SMTP, no DB access and no changes to fiscal state.
echo "UC015 PACK postcommit mail boundary: {$pass} PASS / 0 FAIL (no DB/SMTP)\n";
