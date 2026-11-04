<?php
declare(strict_types=1);

require dirname(__DIR__) . '/app/inc/UC020bPendingCatalogPolicy.php';

$passed = 0;
$check = static function (bool $ok, string $message) use (&$passed): void {
    if (!$ok) {
        throw new RuntimeException('UC020b catalog policy: ' . $message);
    }
    ++$passed;
};
$defaults = UC020bPendingCatalogPolicy::resolve(null);
$check(array_keys($defaults) === [5, 6, 7, 8], 'all four documentary types');
foreach ([5, 6, 7, 8] as $type) {
    $check($defaults[$type] === ['TOTS'], 'default category ' . $type);
}
$check(UC020bPendingCatalogPolicy::resolve('') === $defaults, 'empty config uses business types');
$check(UC020bPendingCatalogPolicy::resolve('  ') === $defaults, 'blank config uses business types');
$custom = UC020bPendingCatalogPolicy::resolve('{"5":["CURS_A"],"8":["TOTS"]}');
$check($custom[5] === ['CURS_A'] && $custom[8] === ['TOTS'], 'explicit override is retained');
foreach ([
    '[]', '{}', 'null', 'false', '{', '{"4":["TOTS"]}',
    '{"5":[]}', '{"5":"TOTS"}', '{"5":[1]}', '{"5":["bad lowercase"]}',
    '{"5":["CURS_CODE_TOO_LONG"]}', str_repeat('x', 4097),
] as $malformed) {
    try {
        UC020bPendingCatalogPolicy::resolve($malformed);
        throw new RuntimeException('Unapproved catalog accepted');
    } catch (RuntimeException $error) {
        $check($error->getMessage() === 'UC020B_PENDING_CATALOG_INVALID', 'invalid JSON/policy rejected');
    }
}
$before = getenv('WEB_UC020B_PENDING_CATALOG_JSON');
try {
    putenv('WEB_UC020B_PENDING_CATALOG_JSON');
    $check(UC020bPendingCatalogPolicy::fromEnvironment() === $defaults, 'no runtime catalog required');
    putenv('WEB_UC020B_PENDING_CATALOG_JSON={"7":["TOTS"]}');
    $fromEnv = UC020bPendingCatalogPolicy::fromEnvironment();
    $check(array_keys($fromEnv) === [7], 'explicit narrower policy retained');
} finally {
    $before === false ? putenv('WEB_UC020B_PENDING_CATALOG_JSON') :
        putenv('WEB_UC020B_PENDING_CATALOG_JSON=' . $before);
}
echo "UC020b default policy: {$passed} PASS / 0 FAIL (pure, no DB)\n";
