<?php
declare(strict_types=1);

/**
 * UC-088 real pure reference-guard negative cases, synthetic locked rows.
 * PHP-only: no MySQL, browser, Redsys, AEAT or file writes.
 */
require dirname(__DIR__) . '/src/autoload.php';

use Prisma\Sif\Exception\SifException;
use Prisma\Sif\Service\PackRecipientCommercialPartyReferenceGuard as Guard;

$operation = '11111111-1111-4111-8111-111111111111';
$payerKey = 'legacy-nif-sha256:' . hash('sha256', '12345678Z');
$fiscalKey = 'fiscal-inscription-nif:' . substr(hash('sha256', 'NIF:B12345678'), 0, 32);
$line1 = '22222222-2222-4222-8222-222222222222';
$line2 = '33333333-3333-4333-8333-333333333333';
$line3 = '44444444-4444-4444-8444-444444444444';

$parties = [
    ['UUID_OPERATION'=>$operation, 'PARTY_KEY'=>$payerKey, 'PARTY_ROLE'=>'PAYER',
     'NIF_CIF'=>'12345678Z', 'NOM_RAO'=>'Pagador antic'],
    ['UUID_OPERATION'=>$operation, 'PARTY_KEY'=>$fiscalKey,
     'PARTY_ROLE'=>'BILLING_RECIPIENT', 'NIF_CIF'=>'B12345678',
     'NOM_RAO'=>'Receptor fiscal'],
];
$lines = [
    ['UUID_LINE'=>$line1, 'PARTICIPANT_PARTY_KEY'=>$payerKey],
    ['UUID_LINE'=>$line2, 'PARTICIPANT_PARTY_KEY'=>$payerKey],
    ['UUID_LINE'=>$line3, 'PARTICIPANT_PARTY_KEY'=>$fiscalKey],
];
$n=0;
$pass=static function(bool $yes, string $label) use (&$n): void {
    if (!$yes) throw new RuntimeException('FAIL UC088 party reference: ' . $label);
    ++$n;
};
$reject=static function(array $ls,array $ps,string $reason) use($pass,$operation): void {
    try {
        Guard::assertComplete($operation,$ls,$ps);
    } catch (SifException $e) {
        $pass($e->getCode()===409,$reason);
        return;
    }
    throw new RuntimeException('FAIL accepted reference: '.$reason);
};

Guard::assertComplete($operation,$lines,$parties);
$pass(true,'complete payer + fiscal role family');
Guard::assertComplete($operation,array_reverse($lines),array_reverse($parties));
$pass(true,'independent of locked row order');

$reject($lines,[$parties[1]],'orphan historical PAYER in selected family');
$reject($lines,[$parties[0]],'orphan unselected fiscal recipient');
$bad=$parties; $bad[0]['PARTY_ROLE']='BILLING_RECIPIENT';
$reject($lines,$bad,'legacy key cannot use fiscal recipient role');
$bad=$parties; $bad[1]['PARTY_ROLE']='PAYER';
$reject($lines,$bad,'fiscal key cannot use PAYER role');
$bad=$parties; $bad[1]['UUID_OPERATION']='99999999-9999-4999-8999-999999999999';
$reject($lines,$bad,'party linked to foreign operation');
$bad=$parties; $bad[1]['NIF_CIF']='B99999999';
$reject($lines,$bad,'fiscal hashed party key does not match NIF');
$bad=$parties; $bad[1]['NIF_CIF']='';
$reject($lines,$bad,'absent fiscal NIF');
$bad=$parties; $bad[1]['NOM_RAO']=str_repeat('À',121);
$reject($lines,$bad,'frozen fiscal name beyond AEAT 120 Unicode');
$bad=$parties; $bad[1]['NOM_RAO']='X';
$reject($lines,$bad,'frozen fiscal recipient name shorter than 2 Unicode');
$bad=$parties; $bad[1]['NOM_RAO']="Visible\u{200B}Spoof";
$reject($lines,$bad,'invalid Unicode format in fiscal name');
$bad=$parties; $bad[]=$parties[0];
$reject($lines,$bad,'duplicated party with same role');
$bad=$parties; $bad[] = array_replace($parties[0],
    ['PARTY_ROLE'=>'BILLING_RECIPIENT']);
$reject($lines,$bad,'same party key cannot be payer and fiscal receiver');
$bad=$lines; $bad[0]['PARTICIPANT_PARTY_KEY']='unknown';
$reject($bad,$parties,'non-authoritative custom key');
$bad=$lines; $bad[1]['PARTICIPANT_PARTY_KEY']=$fiscalKey.'tampered';
$reject($bad,$parties,'malformed signed fiscal key');
$bad=$lines; $bad[1]['UUID_LINE']=$bad[0]['UUID_LINE'];
$reject($bad,$parties,'duplicate commercial UUID');
$bad=$lines; $bad[2]['UUID_LINE']='not-a-uuid';
$reject($bad,$parties,'malformed commercial UUID');
$bad=$parties; $bad[0]['NIF_CIF']=null;
$reject($lines,$bad,'historical payer role has no document');
$bad=$parties; $bad[0]['NIF_CIF']='99999999X';
$reject($lines,$bad,'spoofed PAYER NIF does not match frozen legacy hash');
$bad=$parties; $bad[0]['NIF_CIF']="12.345.678-Z";
Guard::assertComplete($operation,$lines,$bad);
$pass(true,'historical PAYER displayed punctuation normalized before SHA comparison');
$bad=$parties; $bad[0]['NIF_CIF']="\xC3\x28";
$reject($lines,$bad,'invalid UTF-8 PAYER identifier fails closed');
$bad=$parties; $bad[0]['NIF_CIF']='  ';
$reject($lines,$bad,'blank PAYER identifier fails closed');

$reject([$lines[0]],$parties,'incomplete commercial line family');
$reject($lines,[],'all fiscal parties missing');
$reject($lines,array_merge($parties,[$parties[1]]),'multiple frozen fiscal recipient rows');
echo "UC088 complete SIF-locked payer/recipient references: {$n}/24 PASS (no DB).\n";
