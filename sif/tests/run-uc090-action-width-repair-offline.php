<?php
declare(strict_types=1);
/** Offline contract only: real MySQL 8 DDL remains untested. */
$root=dirname(__DIR__);
$old=file_get_contents($root.'/database/migrations/2026_10_27_000095_uc090_commercial_authorities.sql');
$new=file_get_contents($root.'/database/migrations/2026_11_12_000002_uc090_reviewer_action_capacity.sql');
$rule=file_get_contents($root.'/database/migrations/2026_10_28_000114_uc090_family_notification_reconciliation.sql');
if(!is_string($old)||!is_string($new)||!is_string($rule))throw new RuntimeException('Missing SQL');
$checks=[
 'old-width-30'=>str_contains($old,'ACTION_CODE VARCHAR(30)'),
 'long-action'=>str_contains($rule,'UC090_RECONCILE_FAMILY_NOTIFICATION')
   &&strlen('UC090_RECONCILE_FAMILY_NOTIFICATION')>30,
 'metadata-type'=>str_contains($new,'MAX(DATA_TYPE)'),
 'metadata-collation'=>str_contains($new,'MAX(COLLATION_NAME)'),
 'no-shrink'=>str_contains($new,"@uc090_action_length >= 40 THEN 'DO 0'"),
 'minimum-40'=>str_contains($new,'GREATEST(@uc090_action_length, 40)'),
 'only-expected-alter'=>substr_count($new,'ALTER TABLE')===1,
 'no-destructive-ddl'=>!preg_match('/\b(?:DROP|TRUNCATE)\s+(?:TABLE|COLUMN|DATABASE)\b/i',$new),
 'no-data-dml'=>!preg_match('/^\s*(?:INSERT|UPDATE|DELETE|REPLACE)\b/im',$new),
 'no-global-setting'=>!preg_match('/\bSET\s+GLOBAL\b/i',$new),
 'charset-collation'=>str_contains($new,'@uc090_action_charset')
   &&str_contains($new,'@uc090_action_collation'),
 'failed-metadata'=>str_contains($new,'REQUIRES_MANUAL_REVIEW'),
 'no-backslash-guard'=>str_contains($new,'NO_BACKSLASH_ESCAPES'),
 'not-null'=>str_contains($new,"@uc090_action_nullable='NO'"),
];
foreach($checks as $key=>$value)if(!$value)throw new RuntimeException('FAIL '.$key);
echo 'UC090 action capacity source: '.count($checks)." PASS, 0 FAIL\n";
