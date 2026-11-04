<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once dirname(__DIR__) . '/app/DescompteGrup.php';

/**
 * No MySQL, mail, HTTP or payment. Exercises the ACTUAL monolith method
 * with an unconstructed, inert group and the same default commit flag.
 */
$reflection = new ReflectionClass(DescompteGrup::class);
$group = $reflection->newInstanceWithoutConstructor();
$committed = $reflection->getProperty('groupEnrollmentCommitted');
$method = $reflection->getMethod('groupAssertCommittedBeforeSmtp');
$pass = 0;
$fail = [];
$committed->setValue($group, false);
try {
    $method->invoke($group);
    $fail[] = 'uncommitted enrollment permitted SMTP';
} catch (LogicException $e) {
    if ($e->getMessage() === 'UC118_GROUP_SMTP_BEFORE_COMMIT_FORBIDDEN') ++$pass;
    else $fail[] = 'wrong uncommitted refusal';
}
$committed->setValue($group, true);
try {
    $method->invoke($group);
    ++$pass;
} catch (Throwable $error) {
    $fail[] = 'committed enrollment rejected';
}
$committed->setValue($group, false);
try {
    $method->invoke($group);
    $fail[] = 'SMTP allowed after a simulated revoked commit flag';
} catch (LogicException $e) {
    if ($e->getMessage() === 'UC118_GROUP_SMTP_BEFORE_COMMIT_FORBIDDEN') ++$pass;
    else $fail[] = 'wrong guard reset refusal';
}
echo 'UC118 postcommit SMTP runtime guard: '.$pass.' PASS / '.count($fail).' FAIL'.PHP_EOL;
foreach ($fail as $message) fwrite(STDERR,'FAIL: '.$message.PHP_EOL);
exit($fail ? 1 : 0);
