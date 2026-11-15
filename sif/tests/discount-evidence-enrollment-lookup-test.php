<?php
declare(strict_types=1);

require dirname(__DIR__).'/src/Exception/SifException.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceCaseAccess.php';
require dirname(__DIR__).'/src/Service/DiscountEvidenceEnrollmentLookup.php';
require dirname(__DIR__).'/src/Service/DiscountSectionIntranetAcl.php';
require dirname(__DIR__,2).'/intranet/app/SifInternalDiscountEvidenceQueueClient.php';

use Prisma\Sif\Service\DiscountEvidenceCaseAccess;
use Prisma\Sif\Service\DiscountEvidenceEnrollmentLookup;
use Prisma\Sif\Service\DiscountSectionIntranetAcl;

// Execute the real prepared lookup and per-case access SQL against an isolated
// database. These two small functions reproduce MySQL scalar functions only.
const LOOKUP_UUID='123e4567-e89b-42d3-a456-426614174000';
const LOOKUP_OTHER_UUID='223e4567-e89b-42d3-a456-426614174000';
const LOOKUP_ROLE='INTRANET_DISCOUNTS_READ_GRANTED';
const LOOKUP_NOW='2026-11-12 00:00:00';
$checks=0;
function lookupCheck(bool $condition,string $description):void {
    global $checks;
    ++$checks;
    if(!$condition)throw new RuntimeException($description);
}
function lookupThrows(callable $action,int $status,string $description):void {
    try {$action();} catch(Throwable $error) {
        lookupCheck($error->getCode()===$status,$description.' (unexpected '.get_class($error).' '.$error->getCode().')');
        return;
    }
    lookupCheck(false,$description.' (not rejected)');
}
function lookupFixture(array $operation=[],array $validation=[],?array $grant=[]):array {
    $db=new PDO('sqlite::memory:');
    $db->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $db->sqliteCreateFunction('UTC_TIMESTAMP',static fn():string=>LOOKUP_NOW,0);
    $db->sqliteCreateFunction('JSON_UNQUOTE',static fn(mixed $value):mixed=>$value,1);
    $db->exec('CREATE TABLE commercial_operation (UUID_OPERATION TEXT, SOURCE_CHANNEL TEXT, SOURCE_TYPE TEXT, SOURCE_ID TEXT, PRICE_SNAPSHOT_JSON TEXT, OPERATION_TYPE TEXT DEFAULT "ENROLLMENT", CLASSIFICATION TEXT DEFAULT "PENDING_VALIDATION")');
    $db->exec('CREATE TABLE discount_validation (UUID_VALIDATION TEXT, UUID_OPERATION TEXT, SUBJECT_PARTY_KEY TEXT, DISCOUNT_TYPE TEXT, STATUS TEXT, RULE_SNAPSHOT_JSON TEXT)');
    $db->exec('CREATE TABLE discount_evidence_access_grant (UUID_VALIDATION TEXT, ACTOR_ID TEXT, ACTION_CODE TEXT, REVOKED_AT TEXT, EXPIRES_AT TEXT)');
    $o=array_replace([
        'UUID_OPERATION'=>'operation-77','SOURCE_CHANNEL'=>'WEB','SOURCE_TYPE'=>'INSCRIPCIO','SOURCE_ID'=>'77',
        'PRICE_SNAPSHOT_JSON'=>'{"schema":"UC020B_WEB_PENDING_V1"}',
    ],$operation);
    $v=array_replace([
        'UUID_VALIDATION'=>LOOKUP_UUID,'UUID_OPERATION'=>'operation-77','SUBJECT_PARTY_KEY'=>'subject-77',
        'DISCOUNT_TYPE'=>'5','STATUS'=>'PENDING','RULE_SNAPSHOT_JSON'=>'{"kind":"SENSITIVE_DOCUMENTARY_PENDING"}',
    ],$validation);
    $db->prepare('INSERT INTO commercial_operation (UUID_OPERATION,SOURCE_CHANNEL,SOURCE_TYPE,SOURCE_ID,PRICE_SNAPSHOT_JSON) VALUES (?,?,?,?,?)')->execute(array_values($o));
    $db->prepare('INSERT INTO discount_validation VALUES (?,?,?,?,?,?)')->execute(array_values($v));
    if($grant!==null) {
        $g=array_replace([
            'UUID_VALIDATION'=>LOOKUP_UUID,'ACTOR_ID'=>'fixture-secretary','ACTION_CODE'=>'READ_EVIDENCE',
            'REVOKED_AT'=>null,'EXPIRES_AT'=>'2026-11-13 00:00:00',
        ],$grant);
        $db->prepare('INSERT INTO discount_evidence_access_grant VALUES (?,?,?,?,?)')->execute(array_values($g));
    }
    $access=new DiscountEvidenceCaseAccess($db,['READ_EVIDENCE'=>[LOOKUP_ROLE]]);
    return [$db,new DiscountEvidenceEnrollmentLookup($db,$access),$access];
}
function lookupFind(DiscountEvidenceEnrollmentLookup $lookup):array {
    return $lookup->find('fixture-secretary',[LOOKUP_ROLE],77);
}

[$db,$lookup,$access]=lookupFixture();
$changes=(int)$db->query('SELECT total_changes()')->fetchColumn();
lookupCheck(lookupFind($lookup)===['uuid_validation'=>LOOKUP_UUID,'id_insc'=>77],
    'Successful lookup returns exactly the requested enrollment and case UUID');
lookupCheck((int)$db->query('SELECT total_changes()')->fetchColumn()===$changes,'Lookup performs no writes');
lookupCheck(!$access->allowed('fixture-secretary',LOOKUP_UUID,'other-operation','subject-77','READ_EVIDENCE',[LOOKUP_ROLE]),
    'Case grant is bound to the current operation');
lookupCheck(!$access->allowed('fixture-secretary',LOOKUP_UUID,'operation-77','other-subject','READ_EVIDENCE',[LOOKUP_ROLE]),
    'Case grant is bound to the current subject');

foreach(['PENDING','APPROVED','REJECTED'] as $status) {
    [, $lookup]=lookupFixture([],['STATUS'=>$status]);
    lookupCheck(lookupFind($lookup)['uuid_validation']===LOOKUP_UUID,'Existing '.$status.' case remains available for recovery');
}
foreach(['5','6','7','8'] as $type) {
    [, $lookup]=lookupFixture([],['DISCOUNT_TYPE'=>$type]);
    lookupCheck(lookupFind($lookup)['id_insc']===77,'Documentary type '.$type.' preserves the enrollment binding');
}

[, $lookup]=lookupFixture();
lookupThrows(fn()=>$lookup->find('other-actor',[LOOKUP_ROLE],77),403,'Another actor cannot reuse the case grant');
lookupThrows(fn()=>$lookup->find('',[LOOKUP_ROLE],77),403,'Empty actor cannot reuse the case grant');
lookupThrows(fn()=>$lookup->find('fixture-secretary',['INTRANET_DISCOUNTS_WRITE_GRANTED'],77),403,
    'A write marker does not substitute for current read authority');
lookupThrows(fn()=>$lookup->find('fixture-secretary',[],77),403,'Role-less actor cannot use the grant');
lookupThrows(fn()=>$lookup->find('fixture-secretary',[LOOKUP_ROLE],78),403,'Absent enrollment is not disclosed');
foreach([0,-1,2147483648] as $id) {
    lookupThrows(fn()=>$lookup->find('fixture-secretary',[LOOKUP_ROLE],$id),422,'Out-of-range enrollment is rejected');
}

foreach([
    'missing grant'=>null,
    'grant for another actor'=>['ACTOR_ID'=>'other-actor'],
    'grant for another case'=>['UUID_VALIDATION'=>LOOKUP_OTHER_UUID],
    'decision grant only'=>['ACTION_CODE'=>'DECIDE_DISCOUNT'],
    'revoked grant'=>['REVOKED_AT'=>'2026-11-11 23:59:00'],
    'expired grant'=>['EXPIRES_AT'=>'2026-11-11 23:59:59'],
    'grant expires exactly now'=>['EXPIRES_AT'=>LOOKUP_NOW],
] as $description=>$grant) {
    [, $lookup]=lookupFixture([],[],$grant);
    lookupThrows(fn()=>lookupFind($lookup),403,$description.' cannot disclose the mapping');
}
[$db,$lookup]=lookupFixture();
lookupFind($lookup);
$db->exec("UPDATE discount_evidence_access_grant SET REVOKED_AT='2026-11-12 00:00:00'");
lookupThrows(fn()=>lookupFind($lookup),403,'Revocation takes effect on the next request');

foreach([
    'non-WEB source'=>['SOURCE_CHANNEL'=>'INTRANET'],
    'independent evidence source'=>['SOURCE_TYPE'=>'UC116_DOC'],
    'noncanonical enrollment text'=>['SOURCE_ID'=>'077'],
    'unrelated price snapshot'=>['PRICE_SNAPSHOT_JSON'=>'{"schema":"OTHER"}'],
    'missing price schema'=>['PRICE_SNAPSHOT_JSON'=>'{}'],
] as $description=>$operation) {
    [, $lookup]=lookupFixture($operation);
    lookupThrows(fn()=>lookupFind($lookup),403,$description.' is excluded');
}
foreach([
    'USOC case'=>['DISCOUNT_TYPE'=>'4'],
    'invalid status'=>['STATUS'=>'CANCELLED'],
    'unrelated validation snapshot'=>['RULE_SNAPSHOT_JSON'=>'{"kind":"OTHER"}'],
    'missing validation kind'=>['RULE_SNAPSHOT_JSON'=>'{}'],
    'malformed stored UUID'=>['UUID_VALIDATION'=>'not-a-uuid'],
    'noncanonical uppercase UUID'=>['UUID_VALIDATION'=>strtoupper(LOOKUP_UUID)],
    'empty subject'=>['SUBJECT_PARTY_KEY'=>''],
    'null subject'=>['SUBJECT_PARTY_KEY'=>null],
] as $description=>$validation) {
    [, $lookup]=lookupFixture([],$validation);
    lookupThrows(fn()=>lookupFind($lookup),403,$description.' fails closed');
}

[$db,$lookup]=lookupFixture();
$db->prepare('INSERT INTO discount_validation VALUES (?,?,?,?,?,?)')->execute([
    LOOKUP_OTHER_UUID,'operation-77','subject-77','5','APPROVED','{"kind":"SENSITIVE_DOCUMENTARY_PENDING"}',
]);
lookupThrows(fn()=>lookupFind($lookup),403,'Two matching cases are ambiguous even when only one is granted');
[$db,$lookup]=lookupFixture();
$db->exec('DROP TABLE commercial_operation');
lookupThrows(fn()=>lookupFind($lookup),503,'Unavailable source does not produce a false empty success');
[, $lookup]=lookupFixture(['PRICE_SNAPSHOT_JSON'=>'not-json']);
lookupThrows(fn()=>lookupFind($lookup),503,'Corrupt persisted JSON fails closed');

lookupCheck(DiscountSectionIntranetAcl::permissionFor('uc116-queue','lookup')==='READ',
    'Lookup enters the existing current-section READ policy');
lookupCheck(DiscountSectionIntranetAcl::permissionFor('uc116-queue','list')==='READ',
    'Existing queue listing retains its READ policy');
lookupThrows(fn()=>DiscountSectionIntranetAcl::permissionFor('uc116-queue','grant'),403,
    'Queue cannot administer grants');

$secret=str_repeat('fixture-only-secret-',2);
$client=new SifInternalDiscountEvidenceQueueClient('development','fixture-key',$secret);
$prepared=$client->prepareLookup('fixture-secretary',[LOOKUP_ROLE],77);
lookupCheck($prepared['url']==='https://pay-dev.prisma.cat/api/discount-evidence/queue.php','Lookup uses canonical existing signed endpoint');
lookupCheck($prepared['body']==='{"action":"lookup","id_insc":77}','Signed payload contains only action and integer enrollment');
$headers=[];
foreach($prepared['headers'] as $header) {
    [$name,$value]=explode(': ',$header,2);$headers[$name]=$value;
}
$canonical=static function(string $body)use($headers):string {
    return implode("\n",['POST','/api/discount-evidence/queue.php',
        $headers['X-SIF-Timestamp'],$headers['X-SIF-Request-Id'],$headers['X-SIF-Actor-Id'],
        $headers['X-SIF-Actor-Roles'],hash('sha256',$body)]);
};
lookupCheck(hash_equals($headers['X-SIF-Signature'],hash_hmac('sha256',$canonical($prepared['body']),$secret)),
    'Actual client HMAC binds canonical action, enrollment, actor and roles');
foreach(['{"action":"lookup","id_insc":78}','{"action":"list","id_insc":77}'] as $altered) {
    lookupCheck(!hash_equals($headers['X-SIF-Signature'],hash_hmac('sha256',$canonical($altered),$secret)),
        'Changing action or enrollment invalidates the signature');
}
lookupCheck($client->prepare('fixture-secretary',[LOOKUP_ROLE],null)['body']==='{"action":"list","after":null}',
    'Existing list request stays wire compatible');
lookupCheck($client->prepare('fixture-secretary',[LOOKUP_ROLE],LOOKUP_UUID)['body']
    ==='{"action":"list","after":"'.LOOKUP_UUID.'"}','Existing list cursor stays wire compatible');
foreach([0,-1,2147483648] as $id) {
    lookupThrows(fn()=>$client->prepareLookup('fixture-secretary',[LOOKUP_ROLE],$id),0,'Client rejects invalid enrollment before signing');
}
lookupThrows(fn()=>$client->prepareLookup('fixture-secretary',[],77),401,'Client cannot sign an actor without roles');
lookupThrows(fn()=>$client->prepareLookup('invalid actor',[LOOKUP_ROLE],77),401,'Client cannot sign malformed actor identity');
lookupThrows(fn()=>$client->prepare('fixture-secretary',[LOOKUP_ROLE],'not-a-uuid'),0,'List cursor validation is preserved');

echo "discount-evidence-enrollment-lookup: {$checks} checks OK\n";
