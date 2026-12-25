<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/SifInternalApiClient.php';
function transportCheck(bool $valid,string $label):void{if(!$valid)throw new RuntimeException('FAIL '.$label);}
function urlOf(SifInternalApiClient $client):string{return (new ReflectionProperty($client,'url'))->getValue($client);}
function rejectedTransport():bool{try{$client=new SifInternalApiClient();return urlOf($client)==='';}catch(RuntimeException $e){return $e->getMessage()==='Could not derive SIF internal API URL';}}
foreach(['SIF_INTERNAL_API_URL','SIF_INTERNAL_QUERY_API_URL','SIF_INTERNAL_API_SIGNED_PATH','SIF_STUDENT_ECONOMIC_API_URL'] as $name)putenv($name);
putenv('SIF_ENV=development');
putenv('SIF_INTERNAL_API_KEY_ID=qa');
putenv('SIF_INTERNAL_API_SECRET=qa-fixture');
$canonical='https://pay-dev.prisma.cat/api/factures/query.php';
transportCheck(urlOf(new SifInternalApiClient())===$canonical,'missing DEV query URL uses canonical PAY only');
putenv('SIF_INTERNAL_QUERY_API_URL=https://other.invalid/api/factures/query.php');
transportCheck(rejectedTransport(),'wrong alias is not silently overridden');
putenv('SIF_INTERNAL_QUERY_API_URL');
putenv('SIF_INTERNAL_API_SECRET');
transportCheck(rejectedTransport(),'missing credential fails closed');
putenv('SIF_INTERNAL_API_SECRET=qa-fixture');
putenv('SIF_ENV=preproduction');
transportCheck(rejectedTransport(),'no DEV fallback in PRE');
echo "Manual invoice canonical DEV transport fallback: PASS\n";
