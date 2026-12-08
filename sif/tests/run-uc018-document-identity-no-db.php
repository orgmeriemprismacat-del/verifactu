<?php
declare(strict_types=1);

require __DIR__.'/../src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Repository\CommercialEntitlementRepository;
use Prisma\Sif\Repository\LegacyPrismaStudentHistoryRepository;
use Prisma\Sif\Service\GiftRedemptionDocumentIdentity as Identity;

$passed = 0;
function check(bool $ok, string $label): void {
    global $passed;
    if (!$ok) throw new RuntimeException('FAIL '.$label);
    ++$passed; echo 'PASS '.$label.PHP_EOL;
}
function rejects(callable $fn, string $label): void {
    try { $fn(); } catch (SifException $e) { check($e->getCode() === 409, $label); return; }
    throw new RuntimeException('FAIL expected 409 '.$label);
}
function row(string $number, ?string $type='PASSAPORT', ?string $issuer='FR'): array {
    return ['DNI'=>$number,'TIPUS_DOCUMENT'=>$type,'PAIS_EMISSOR_DOCUMENT'=>$issuer];
}
final class DocPdo extends PDO {
    public array $rows=[];
    public string $sqlState='00000';
    public array $params=[];
    public string $sql='';
    public function __construct() {}
    public function prepare(string $query, array $options=[]): PDOStatement|false {
        $this->sql=$query; return new DocStmt($this);
    }
}
final class DocStmt extends PDOStatement {
    public function __construct(private DocPdo $db) {}
    public function execute(?array $params=null): bool { $this->db->params=$params??[]; return true; }
    public function fetchAll(int $mode=PDO::FETCH_DEFAULT,mixed ...$args): array { return $this->db->rows; }
    public function errorCode(): ?string { return $this->db->sqlState; }
}
$a=Identity::fromRow(row(' ab/123 '));
$b=Identity::fromRow(row('AB123'));
$c=Identity::fromRow(row('AB/123','PASSAPORT','DE'));
$d=Identity::fromRow(row('AB/123','DOC_ID_ESTRANGER','FR'));
check($a['number']==='AB/123','slash preserved');
check(count(array_unique(array_map([Identity::class,'newPartyKey'],[$a,$b,$c,$d])))===1,'existing coarse holder namespace preserved for every document');
check(count(array_unique(array_map([Identity::class,'verificationKey'],[$a,$b,$c,$d])))===4,'exact evidence distinguishes separators, type and country');
check(Identity::newPartyKey($a)==='person:id:'.hash('sha256','AB123'),'foreign holder remains compatible');
check(Identity::verificationKey(Identity::fromRow(row('AB-123')))!==Identity::verificationKey($a),'hyphen differs in evidence');
Identity::assertVerificationKey($a, Identity::verificationKey($a));
check(true,'exact proof accepted');
rejects(fn()=>Identity::assertVerificationKey($b,Identity::verificationKey($a)),'same coarse holder cannot replace resolver proof');
rejects(fn()=>Identity::assertVerificationKey($a,null),'missing resolver proof denied');
check(Identity::fromRow(row('A/B'))['number']==='A/B','three character foreign number');
check(strlen(Identity::fromRow(row(str_repeat('A',30)))['number'])===30,'thirty character foreign number');
rejects(fn()=>Identity::fromRow(row('AB')),'too short');
rejects(fn()=>Identity::fromRow(row('A/')),'invalid format');
rejects(fn()=>Identity::fromRow(row('AB123','PASSAPORT',null)),'partial classification');
rejects(fn()=>Identity::fromRow(row('AB123','PASSAPORT','ZZ')),'unknown issuer');
rejects(fn()=>Identity::fromRow(row('12345678Z','DNI','FR')),'Spanish issuer mismatch');
rejects(fn()=>Identity::fromRow(row('12345678A','DNI','ES')),'Spanish checksum mismatch');
$es=Identity::fromRow(row('12345678Z','DNI','ES'));
$esKey='person:id:'.hash('sha256','12345678Z');
check(Identity::newPartyKey($es)===$esKey,'existing domestic party key retained');
check(Identity::verificationKey($es)!==$esKey,'verification key independent of domestic holder');
$legacy=Identity::fromRow(row('AB/123',null,null));
$oldKey='person:id:'.hash('sha256','AB123');
check(Identity::newPartyKey($legacy)===$oldKey,'committed historical handoff retains original holder key');
check(Identity::snapshot($legacy)['type']===null && Identity::snapshot($legacy)['country']===null,'no historical classification invented');
$legacyParty=['PARTY_KEY'=>$oldKey,'NIF_CIF'=>'AB/123','SNAPSHOT_JSON'=>'{"source":"legacy_gift_enrollment"}'];
check(Identity::matchesStoredParty($legacy,$legacyParty,$oldKey),'original historical exact replay');
check(!Identity::matchesStoredParty(Identity::fromRow(row('AB123',null,null)),$legacyParty,$oldKey),'legacy slash collision rejected');
check(!Identity::matchesStoredParty($a,$legacyParty,$oldKey),'typed foreign old key without evidence denied');
Identity::assertDestinationDocument($legacyParty,$oldKey,Identity::verificationKey($legacy));
check(true,'exact historical proof accepted before consume');
rejects(fn()=>Identity::assertDestinationDocument($legacyParty,$oldKey,Identity::verificationKey(Identity::fromRow(row('AB123',null,null)))),'historical separator collision rejected before consume');
rejects(fn()=>Identity::assertDestinationDocument($legacyParty,$oldKey,null),'historical proof required before consume');
$legacyFrozen=$legacyParty;
$legacyFrozen['SNAPSHOT_JSON']=json_encode(['document_identity'=>Identity::snapshot($legacy)],JSON_THROW_ON_ERROR);
check(Identity::matchesStoredParty($legacy,$legacyFrozen,$oldKey),'new snapshot of committed legacy row replays with NULL/NULL');
Identity::assertDestinationDocument($legacyFrozen,$oldKey,Identity::verificationKey($legacy));
check(true,'committed legacy snapshot proof accepted');
$party=['PARTY_KEY'=>Identity::newPartyKey($a),'NIF_CIF'=>'AB/123',
    'SNAPSHOT_JSON'=>json_encode(['document_identity'=>Identity::snapshot($a)],JSON_THROW_ON_ERROR)];
check(Identity::matchesStoredParty($a,$party,$party['PARTY_KEY']),'typed exact replay');
$reordered=$party;
$reordered['SNAPSHOT_JSON']=json_encode(['document_identity'=>array_reverse(Identity::snapshot($a),true)],JSON_THROW_ON_ERROR);
check(Identity::matchesStoredParty($a,$reordered,$party['PARTY_KEY']),'MySQL JSON object key order is irrelevant');
$extra=$party;
$extra['SNAPSHOT_JSON']=json_encode(['document_identity'=>Identity::snapshot($a)+['unexpected'=>true]],JSON_THROW_ON_ERROR);
check(!Identity::matchesStoredParty($a,$extra,$party['PARTY_KEY']),'unexpected snapshot metadata rejected');
check(!Identity::matchesStoredParty($c,$party,$party['PARTY_KEY']),'issuer change rejected on replay');
check(!Identity::matchesStoredParty($d,$party,$party['PARTY_KEY']),'type change rejected on replay');
check(!Identity::matchesStoredParty($b,$party,$party['PARTY_KEY']),'same coarse holder different number rejected on replay');
Identity::assertDestinationDocument($party,$oldKey,Identity::verificationKey($a));
check(true,'typed frozen proof accepted before consume');
rejects(fn()=>Identity::assertDestinationDocument($party,$oldKey,Identity::verificationKey($c)),'same holder different issuer rejected before consume');
rejects(fn()=>Identity::assertDestinationDocument($party,$oldKey,null),'missing typed proof rejected before consume');
$operation=['SOURCE_ID'=>'42','IDEMPOTENCY_KEY'=>Identity::operationKey('fixture',42),'PRICE_SNAPSHOT_JSON'=>'{"gift_entitlement_uuid":"fixture"}'];
Identity::assertDestinationScope($operation,['UUID_ENTITLEMENT'=>'fixture']);
check(true,'destination bound to exact entitlement and enrollment');
rejects(fn()=>Identity::assertDestinationScope($operation,['UUID_ENTITLEMENT'=>'different']),'another gift cannot consume same holder destination');
$wrongScope=$operation; $wrongScope['PRICE_SNAPSHOT_JSON']='{"gift_entitlement_uuid":"different"}';
rejects(fn()=>Identity::assertDestinationScope($wrongScope,['UUID_ENTITLEMENT'=>'fixture']),'price snapshot must bind same gift');
$wrongScope=$operation; $wrongScope['SOURCE_ID']='43';
rejects(fn()=>Identity::assertDestinationScope($wrongScope,['UUID_ENTITLEMENT'=>'fixture']),'destination enrollment change denied');
check(!array_key_exists('number',Identity::snapshot($a)),'raw document not duplicated in JSON');
// Test the actual operation-scoped replay predicate without a database.
$stagerClass=new ReflectionClass(\Prisma\Sif\Service\GiftPurchaseCommercialStager::class);
$stager=$stagerClass->newInstanceWithoutConstructor();
$matches=$stagerClass->getMethod('matchesFrozenPayerDocument');
foreach (['AB/123','AB-123','AB.123','AB 123'] as $document) {
    check($matches->invoke($stager,$document,strtolower($document),'pay_checkout_declared'),'confirmed PAYER exact normalized replay');
    check(!$matches->invoke($stager,$document,'AB123','pay_checkout_declared'),'confirmed PAYER significant separator differs');
}
foreach (['AB/123','AB-123','AB.123','AB 123'] as $document) {
    check($matches->invoke($stager,$document,strtolower($document),'legacy_gift_buyer'),'exact legacy buyer replay');
    check(!$matches->invoke($stager,$document,'AB123','legacy_gift_buyer'),'legacy buyer separator collision requires reconciliation');
}
check(!$matches->invoke($stager,'',' ','legacy_gift_buyer'),'empty frozen buyer denied');
check(!$matches->invoke($stager,'AB123','AB123','unknown'),'unknown payer provenance denied');
$legacyKey=$stagerClass->getMethod('canonicalNif');
check($legacyKey->invoke($stager,'AB-123')===$legacyKey->invoke($stager,'AB123'),'historical purchase key derivation unchanged');
check($legacyKey->invoke($stager,'AB/123')==='AB/123','historical purchase slash key unchanged');
$db=new DocPdo();
$codeHash=hash('sha256','fixture');
$entitlement=['UUID_ENTITLEMENT'=>'fixture','HOLDER_PARTY_KEY'=>CommercialEntitlementRepository::unclaimedGiftHolderKey($codeHash)];
check(Identity::resolvePartyKey($db,$a,$entitlement,$codeHash,42)===$party['PARTY_KEY']&&$db->sql==='','unclaimed typed holder stays legacy');
check(Identity::resolvePartyKey($db,$legacy,$entitlement,$codeHash,42)===$oldKey,'unclaimed entitlement may finish an already committed legacy handoff');
$entitlement['HOLDER_PARTY_KEY']=$party['PARTY_KEY'];
$db->rows=[$party];
check(Identity::resolvePartyKey($db,$a,$entitlement,$codeHash,42,true)===$party['PARTY_KEY']
    &&str_contains($db->sql,'FOR UPDATE')&&$db->params===['GIFT|REDEEM|ENTITLEMENT:fixture|INSC:42','42'],'existing claim anchored and locked');
rejects(fn()=>Identity::resolvePartyKey($db,$b,$entitlement,$codeHash,42),'same holder different exact participant denied');
$db->rows=[$party,$party];
rejects(fn()=>Identity::resolvePartyKey($db,$a,$entitlement,$codeHash,42),'duplicate participant evidence rejected');
$db->rows=[];
rejects(fn()=>Identity::resolvePartyKey($db,$a,$entitlement,$codeHash,42),'claim without same staged enrollment rejected');
$db->sqlState='HY000';
foreach ([[], [$party]] as $uncertainRows) {
    $db->rows=$uncertainRows;
    $unavailable=false;
    try { Identity::resolvePartyKey($db,$a,$entitlement,$codeHash,42,true); }
    catch (SifException $exception) { $unavailable=$exception->getCode()===503; }
    check($unavailable,'uncertain participant read rejected before authorizing replay (rows '.count($uncertainRows).')');
}
$db->sqlState='00000';
$db=new DocPdo();
(new LegacyPrismaStudentHistoryRepository())->findByDocument($db,' ab/123 ',42,'2026-11-28 12:00:00','PASSAPORT','FR');
check($db->params===['AB/123','PASSAPORT','FR','PASSAPORT','FR',42,'2026-11-28 12:00:00'],'history binds exact document and classification with original cutoff');
check(str_contains($db->sql,'BINARY UPPER(TRIM(i.DNI))')&&str_contains($db->sql,'NOT EXISTS')
    &&str_contains($db->sql,'i.TIPUS_DOCUMENT IS NULL AND i.PAIS_EMISSOR_DOCUMENT IS NULL'),'history guards known classification and ambiguous legacy rows');
foreach (['enviarInscripcio.php','enviarInscripcioBescanvia.php'] as $name) {
    $root=dirname(__DIR__,2);
    $web=file_get_contents($root.'/web/public/ajax/'.$name);
    $pay=file_get_contents($root.'/sif/private/checkout-release/ajax/'.$name);
    $manifest=json_decode(file_get_contents($root.'/sif/private/checkout-release/release-manifest.json'),true,512,JSON_THROW_ON_ERROR);
    $entry=array_values(array_filter($manifest['files'],static fn($e)=>$e['path']==='ajax/'.$name));
    check($web===$pay&&count($entry)===1&&hash('sha256',$pay)===$entry[0]['sha256'],'WEB/PAY mirror and manifest '.$name);
    check(str_contains($web,'$historyType')&&str_contains($web,'$historyIssuer')&&!str_contains($web,'WHERE CURS=? AND DNI=? AND GENERAT=1'),'typed course history '.$name);
}
echo $passed.' checks passed (pure and static; no real MySQL or HTTP)'.PHP_EOL;
