<?php

declare(strict_types=1);

/**
 * UC-111 A111-03 read-only audit. Detects a known unsafe sequence in the
 * legacy secretary decision path. Does not execute SQL, SMTP or SIF calls.
 *
 * Default: emit JSON and exit 0 for inventory jobs.
 * --require-safe: emit JSON and exit 1 while the cutover is unsafe.
 */
$root = dirname(__DIR__, 2);
$legacyPath = $root . '/codi-drive/intranet-actual/Intranet.php';
$mailerPath = $root . '/codi-drive/intranet-actual/MailSMTPComvive.php';
$handlerPath = $root . '/codi-drive/intranet-actual/ajax/alumnes/sendMsgValidatProfessorNovell.php';

$files = [];
foreach (['legacy' => $legacyPath, 'mailer' => $mailerPath, 'handler' => $handlerPath] as $key => $path) {
    $content = is_file($path) ? file_get_contents($path) : false;
    if (!is_string($content)) {
        fwrite(STDERR, 'UC-111 audit cannot read ' . $key . ' source.' . PHP_EOL);
        exit(2);
    }
    $files[$key] = $content;
}

$marker = 'public function sendMsgValidatCurosProfessorNovell(';
$start = strpos($files['legacy'], $marker);
$end = $start === false ? false : strpos($files['legacy'], "\n\tpublic function ", $start + strlen($marker));
if ($start === false || $end === false) {
    fwrite(STDERR, 'UC-111 legacy method boundary cannot be established.' . PHP_EOL);
    exit(2);
}
$method = substr($files['legacy'], $start, $end - $start);

$updateAt = strpos($method, 'updValidNovellByInsc');
$mailAt = strpos($method, 'new MailSMTPComvive(');
$legacyCallAt = strpos($files['handler'], '->sendMsgValidatCurosProfessorNovell(');
$projectionAt = strpos($files['handler'], '->projectDecision(');
$uncheckedSend = str_contains($files['mailer'], '$this->mailer->send();');
$knownUnsafeSequence = $updateAt !== false
    && $mailAt !== false
    && $updateAt < $mailAt
    && $legacyCallAt !== false
    && $projectionAt !== false
    && $legacyCallAt < $projectionAt;

// A modified or unrecognised flow is NOT automatically certified safe.
// It must undergo manual re-audit before removing the cutover block.
$findings = [
    'uc' => 'UC-111',
    'action' => 'A111-03',
    'source_sha' => array_map(
        static fn (string $content): string => sha1('blob ' . strlen($content) . "\0" . $content),
        $files
    ),
    'legacy_mutation_before_smtp_and_sif_projection' => $knownUnsafeSequence,
    'smtp_send_return_not_checked_in_constructor' => $uncheckedSend,
    'safe_for_cutover' => false,
    'status' => $knownUnsafeSequence ? 'NO_GO_CONFIRMED' : 'NO_GO_REAUDIT_REQUIRED',
    'runtime_proof' => false,
];

$json = json_encode($findings, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
echo $json . PHP_EOL;
exit(in_array('--require-safe', $argv, true) ? 1 : 0);
