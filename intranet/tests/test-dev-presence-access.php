<?php
declare(strict_types=1);
require_once dirname(__DIR__).'/app/IntranetDevPresenceAccess.php';
foreach ([
 ['meriem_developer',['78'],'78',true],
 ['other',['78'],'78',false],
 ['other',['8'],'78',false],
 ['other',['8'],'78|8',true],
 ['other',['8'],'78|18',false],
 ['other',['8'],'78||8',false],
 ['meriem_developer',['78'],'8',false],
] as [$actor,$roles,$acl,$expected]) {
 if (IntranetDevPresenceAccess::canRead($actor,$roles,$acl,78)!==$expected) throw new RuntimeException('ACL mismatch');
}
$filters=IntranetDevPresenceAccess::filters([]);
if ($filters['user']!==0 || $filters['fromUtc'] >= $filters['untilUtc']) throw new RuntimeException('Filter default');
foreach ([['user'=>'8x'],['user'=>['8']],['from'=>'2026-02-31'],['from'=>'1900-01-01']] as $invalid) {
 try { IntranetDevPresenceAccess::filters($invalid); } catch (RuntimeException $e) { if ($e->getCode()===400) continue; throw $e; }
 throw new RuntimeException('Invalid filter accepted');
}
echo "Presence access cases OK\n";
