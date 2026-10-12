<?php
declare(strict_types=1);
require dirname(__DIR__) . '/inc/TallerLegacyCallbackClaimGate.php';

$ok = 0;
TallerLegacyCallbackClaimGate::validate('123456789012', 9091, 12500, str_repeat('a', 64));
++$ok;
foreach ([
    ['', 9091, 12500, str_repeat('a', 64)],
    ['123456789012', 0, 12500, str_repeat('a', 64)],
    ['123456789012', 9091, 0, str_repeat('a', 64)],
    ['123456789012', 9091, 12500, 'bad'],
] as $args) {
    try {
        TallerLegacyCallbackClaimGate::validate(...$args);
        throw new LogicException('Expected invalid callback claim');
    } catch (RuntimeException $e) {
        ++$ok;
    }
}
echo "TALLER callback claim input: {$ok}/5 PASS (no MySQL run)\n";
