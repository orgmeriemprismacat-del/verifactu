<?php

declare(strict_types=1);

// Pure PHP + structural HTTP test. No DB, sessions, emails or live endpoint.
if (PHP_SAPI !== 'cli') { exit(2); }
require dirname(__DIR__) . '/Uc002LegacyNoteHttpActionPolicy.php';

$cases = [
    'PREVIEW allowed' => [['action' => 'PREVIEW'], 'PREVIEW'],
    'SAVE allowed' => [['action' => 'SAVE'], 'SAVE'],
    'INSPECT_HOLD read allowed' => [['action' => 'INSPECT_HOLD'], 'INSPECT_HOLD'],
    'INSPECT_SAVE read allowed' => [['action' => 'INSPECT_SAVE'], 'INSPECT_SAVE'],
    'SAVE_SEND remains forbidden' => [['action' => 'SAVE_SEND'], 403],
    'unknown action forbidden' => [['action' => 'REGISTER_PAYMENT'], 422],
    'lowercase send forbidden' => [['action' => 'save_send'], 422],
    'empty action forbidden' => [['action' => ''], 422],
    'missing action forbidden' => [[], 422],
    'array action forbidden' => [['action' => ['SAVE']], 422],
    'integer action forbidden' => [['action' => 1], 422],
];
$passed = 0;
foreach ($cases as $label => [$payload, $expected]) {
    try {
        $actual = Uc002LegacyNoteHttpActionPolicy::authorize($payload);
        $ok = $actual === $expected;
    } catch (Throwable $error) {
        $ok = $error->getCode() === $expected && is_int($expected);
    }
    echo ($ok ? '[PASS] ' : '[FAIL] '), $label, PHP_EOL;
    $passed += (int) $ok;
}

// The release gate remains first, and action authorization precedes WEB
// connection or the transactional repository's apply() dispatch.
$route = (string) file_get_contents(dirname(__DIR__) . '/app/ajax/alumnes/uc002ObservacionsPagament.php');
$positions = [
    '503' => strpos($route, 'http_response_code(503);'),
    'return' => strpos($route, "return;\n\n// Staged"),
    'policy_require' => strpos($route, "require_once \$root . '/Uc002LegacyNoteHttpActionPolicy.php';"),
    'policy_call' => strpos($route, 'Uc002LegacyNoteHttpActionPolicy::authorize($request)'),
    'db_connect' => strpos($route, 'Uc002LegacyNoteWebConnection::connect()'),
    'writer' => strpos($route, '$repo->apply($web, $request, (string) $actorId)'),
];
$checks = [
    '503 before unreachable staging' => $positions['503'] !== false
        && $positions['return'] !== false && $positions['503'] < $positions['return'],
    'policy is explicitly required in stage' => $positions['policy_require'] !== false
        && $positions['return'] < $positions['policy_require'],
    'policy runs before connecting to WEB' => $positions['policy_call'] !== false
        && $positions['db_connect'] !== false && $positions['policy_call'] < $positions['db_connect'],
    'policy precedes write dispatch' => $positions['policy_call'] !== false
        && $positions['writer'] !== false && $positions['policy_call'] < $positions['writer'],
];
foreach ($checks as $label => $ok) {
    echo ($ok ? '[PASS] ' : '[FAIL] '), $label, PHP_EOL;
    $passed += (int) $ok;
}
$total = count($cases) + count($checks);
echo "UC002 note HTTP action policy: {$passed}/{$total}\n";
exit($passed === $total ? 0 : 1);
