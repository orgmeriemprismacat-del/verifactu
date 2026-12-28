<?php
declare(strict_types=1);
// No DB, API, session or writes: exact response policy used by the payer adapter.
require_once dirname(__DIR__).'/app/IntranetPayerV2.php';
foreach ([
    ['READ',401,401], ['READ',403,403], ['READ',404,404], ['READ',409,409],
    ['READ',422,422], ['READ',503,503], ['READ',500,503], ['READ',200,503],
    ['READ','403',503], ['READ',null,503],
    ['READ_RECEIPT',403,503], ['READ_RECEIPT',409,409],
    ['SET',403,503], ['SET',422,503], ['SET',409,409],
    ['WITHDRAW_ACCESS',403,503], ['WITHDRAW_ACCESS',409,409],
] as [$action,$http,$expected]) {
    if (IntranetPayerV2::contactFailureStatus($action,$http)!==$expected)
        throw new LogicException('Unexpected payer response classification');
}
echo "PASS payer read status classification; ambiguous writes and receipt recovery preserved\n";
