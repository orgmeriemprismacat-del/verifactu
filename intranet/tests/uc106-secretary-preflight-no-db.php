<?php
declare(strict_types=1);
/** No DB, SMTP, actual session, or server. Run: php -n .../uc106-secretary-preflight-no-db.php */
require dirname(__DIR__) . '/scripts/uc106-secretary-preflight.php';
$count = 0;
$check = static function (bool $valid, string $name) use (&$count): void {
    if (!$valid) throw new RuntimeException('UC106 Secretary preflight FAIL: ' . $name);
    ++$count;
};
$public = '/tmp/uc106-public-intranet';
$private = '/tmp/uc106-web-private';
$facts = [
    'environment' => 'development',
    'public_root' => $public,
    'private_root' => $private,
    'public_files' => array_fill_keys(Uc106SecretaryPreflight::PUBLIC_FILES, true),
    'private_files' => array_fill_keys(Uc106SecretaryPreflight::PRIVATE_FILES, true),
    'extensions' => ['mysqli' => true, 'ctype' => true],
];
$assess = static fn(array $delta): array => Uc106SecretaryPreflight::assess(array_replace($facts, $delta));
$good = $assess([]);
$check($good['ok'] === true, 'full synthetic contract can pass');
$check($good['scope'] === 'READ_ONLY_LOCAL_CONFIGURATION_NO_HOST_ACCEPTANCE', 'scope not deployment');
$check(in_array('secretary_real_session_and_page_permission', $good['not_verified'], true), 'session not credited');
$check(in_array('web_database_and_verified_moodle_account_bindings', $good['not_verified'], true), 'binding not credited');
$check(count($good['checks']) === 6 + count(Uc106SecretaryPreflight::PUBLIC_FILES)
    + count(Uc106SecretaryPreflight::PRIVATE_FILES), 'all expected checks');
foreach (['development', 'test', 'preproduction', 'production'] as $env) {
    $check($assess(['environment' => $env])['ok'], 'known environment ' . $env);
}
foreach (['DEVELOPMENT', 'local', ' production', '', null] as $env) {
    $check($assess(['environment' => $env])['checks']['known_environment'] === false,
        'unknown/malformed environment');
}
foreach ([$public, $public . '/nested', 'relative', null] as $root) {
    $check($assess(['private_root' => $root])['checks']['private_outside_intranet_document_root'] === false,
        'public/relative/missing code root cannot be private');
}
foreach (Uc106SecretaryPreflight::PUBLIC_FILES as $file) {
    $bad = $facts['public_files']; $bad[$file] = false;
    $check(!$assess(['public_files' => $bad])['ok'], 'missing public dependency ' . $file);
}
foreach (Uc106SecretaryPreflight::PRIVATE_FILES as $file) {
    $bad = $facts['private_files']; $bad[$file] = false;
    $check(!$assess(['private_files' => $bad])['ok'], 'public-symlink/missing private dependency ' . $file);
}
foreach (['mysqli', 'ctype'] as $extension) {
    $bad = $facts['extensions']; $bad[$extension] = false;
    $check(!$assess(['extensions' => $bad])['ok'], 'missing extension ' . $extension);
}
$json = json_encode($good, JSON_THROW_ON_ERROR);
$check(!str_contains($json, $private), 'never print private code root path');
$check(!str_contains($json, $public), 'never print public root path');
$check(!str_contains($json, '12345678'), 'never print identifier');
echo "UC106 Secretary preflight synthetic: {$count} PASS / 0 FAIL; no IO\n";
