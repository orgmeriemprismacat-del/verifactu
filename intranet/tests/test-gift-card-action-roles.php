<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/IntranetGiftCardAccess.php';
$cases=[
    [['10','20','99'],'10','20',false,['10']],
    [['10','20','99'],'10','20',true,['20']],
    [['20'],'10','20',true,[]],
    [['10'],'10','20',true,[]],
    [['99'],'10','20',false,[]],
    [['10'],'','10',false,[]],
    [['10','20'],'10|20','20',false,['10','20']],
    [['10','10'],'10','20',false,['10']],
];
foreach($cases as [$roles,$view,$edit,$resend,$expected]) {
    if(IntranetGiftCardAccess::actionRoles($roles,$view,$edit,$resend)!==$expected) throw new RuntimeException('REGAL route role mismatch');
}
echo "REGAL ACL action role assertions: ".count($cases)."\n";
