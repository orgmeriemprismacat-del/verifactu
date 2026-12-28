<?php
declare(strict_types=1);
require_once __DIR__.'/../app/SifInternalApiClient.php';

function checkCancellationTarget(string $expected,?string $explicit=null):void
{
    $client=new SifInternalApiClient(keyId:'test',secret:'test',cancellationUrl:$explicit);
    $read=static fn(string $name)=>(new ReflectionProperty($client,$name))->getValue($client);
    if ($read('cancellationUrl')!==$expected || $read('cancellationSignedPath')!=='/api/enrollment-cancellations/manage.php'
        || $read('url')!==getenv('SIF_INTERNAL_API_URL')) throw new RuntimeException('Unexpected cancellation destination');
}
$env=['SIF_ENV','SIF_INTERNAL_API_URL','SIF_INTERNAL_API_SIGNED_PATH','SIF_ENROLLMENT_CANCELLATION_API_URL','SIF_INTERNAL_ENROLLMENT_CANCELLATION_SIGNED_PATH'];
$old=[];
foreach ($env as $key) { $old[$key]=getenv($key); putenv($key); }
try {
    putenv('SIF_ENV=development');
    $query='https://pay-dev.prisma.cat/api/factures/query.php';
    putenv('SIF_INTERNAL_API_URL='.$query);
    checkCancellationTarget('https://pay-dev.prisma.cat/api/enrollment-cancellations/manage.php');
    putenv('SIF_ENROLLMENT_CANCELLATION_API_URL=https://configured.invalid/baixa');
    checkCancellationTarget('https://configured.invalid/baixa');
    checkCancellationTarget('https://explicit.invalid/baixa','https://explicit.invalid/baixa');
    putenv('SIF_ENROLLMENT_CANCELLATION_API_URL');
    putenv('SIF_ENV=preproduction');
    checkCancellationTarget($query);
    echo "OK cancellation DEV target and explicit overrides\n";
} finally {
    foreach ($old as $key=>$value) putenv($value===false?$key:$key.'='.$value);
}
