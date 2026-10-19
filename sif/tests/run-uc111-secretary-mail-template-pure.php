<?php

declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use Prisma\Sif\Service\NoviceSecretaryNotificationTemplate;

$passed = 0;
$test = static function (bool $ok, string $name) use (&$passed): void {
    if (!$ok) throw new RuntimeException('UC111 template: ' . $name);
    echo "[PASS] {$name}\n";
    $passed++;
};
foreach (['VALIDATED', 'REJECTED'] as $decision) {
    foreach (['ALUMNE', 'SECRETARIA'] as $role) {
        $rendered = NoviceSecretaryNotificationTemplate::render(
            "NOVICE_DECISION_{$decision}_{$role}", $role
        );
        $test(is_string($rendered['subject'])
            && str_contains($rendered['text'], 'JASOM')
            && str_contains($rendered['html'], '<p>')
            && !str_contains($rendered['text'], 'UUID')
            && ($decision !== 'VALIDATED'
                || str_contains($rendered['text'], 'íntegrament cobrat')),
            "{$decision}_{$role} static and no premature grant");
    }
}
foreach ([
    ['NOVICE_DECISION_UNKNOWN_ALUMNE', 'ALUMNE'],
    ['NOVICE_DECISION_VALIDATED_SECRETARIA', 'ALUMNE'],
    ['PAYMENT_CONFIRMED', 'ALUMNE'],
] as [$code, $role]) {
    try {
        NoviceSecretaryNotificationTemplate::render($code, $role);
        throw new RuntimeException('Unexpected accepted template: ' . $code);
    } catch (InvalidArgumentException $error) {
        $test(true, "reject {$code} for {$role}");
    }
}
echo "UC111 mail template: {$passed} PASS / 0 FAIL (no SMTP/DB)\n";
