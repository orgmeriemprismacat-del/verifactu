<?php

declare(strict_types=1);

/** Export four real management DTOs using only the disposable lifecycle fixture. */
if (PHP_SAPI !== 'cli' || $argc !== 2 || $argv[1] === '') {
    fwrite(STDERR, "Usage: php sif/tests/export-uc035-grant-ui-fixtures.php OUTPUT.json\n");
    exit(2);
}
define('UC035_GRANT_LIFECYCLE_FIXTURES_ONLY', true);
require __DIR__ . '/run-uc035-grant-lifecycle-sqlite.php';

$db = ulFixture();
$created = ulCreate($db);
$uuid = $created['grant']['grant_id'];
$list = ulService()->list($db, uc035Actor(), [], ulConfig(), ulNow());
ulReadEvent($db, $uuid, ['read_selection' => ['record_ids' => ['1', '3', '4'], 'invoice_uuids' => [UC035_INVOICE]]]);
ulReadEvent($db, $uuid, [], ['result' => 'DENIED', 'resource_id' => UC035_MISSING]);
$activity = ulService()->activity($db, uc035Actor(), ['grant_id' => $uuid], ulConfig(), ulNow());
$revoked = ulService()->revoke($db, uc035Actor(), ['grant_id' => $uuid, 'expected_version' => '1',
    'reason' => 'Synthetic completed review'], ulConfig(), ulNow());

// The issued secret belongs only to this in-memory fixture. Replace it before
// exporting; generated credential bytes never leave this process.
$created['token'] = str_repeat('A', 43);
$payload = ['create' => $created, 'list' => $list, 'activity' => $activity, 'revoke' => $revoked];
$json = json_encode($payload, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
if (file_put_contents($argv[1], $json . "\n") === false) {
    fwrite(STDERR, "Could not write the synthetic management fixtures.\n");
    exit(1);
}
fwrite(STDOUT, "Exported four synthetic management DTOs; no issued credential exported.\n");
