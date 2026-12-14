<?php
declare(strict_types=1);

use Prisma\Sif\Service\TransitionalEnrollmentSignedEvidence as Evidence;

if (!in_array(PHP_SAPI, ['cli','wasm'], true)) { exit(1); }

require_once __DIR__.'/../src/Service/TransitionalEnrollmentSignedEvidence.php';

// Standalone CLI test. Ephemeral signers, never part of the SIF runtime.
function testSigner1986(string $role): OpenSSLAsymmetricKey
{
    $file = tempnam(sys_get_temp_dir(), 'rsa');
    try {
        file_put_contents($file, "[req]\ndistinguished_name=dn\n[dn]\n");
        $key = openssl_pkey_new(['config'=>$file,'private_key_bits'=>2048,'private_key_type'=>OPENSSL_KEYTYPE_RSA]);
        putenv("SIF_DEV_ENROLLMENT_{$role}_PUBLIC_KEY=".openssl_pkey_get_details($key)['key']);
        return $key;
    } finally {
        unlink($file);
    }
}

function sign1986(string $role, OpenSSLAsymmetricKey $key, array $context, array $proof, int $offset=0): array
{
    $issued = time()+$offset;
    $expires = $issued+300;
    $json = json_encode(compact('issued','expires','context','proof'), JSON_THROW_ON_ERROR);
    if (!openssl_sign("SIF/DEV/CANCELLATION/1/$role\n".$json, $signature, $key, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Signing failed');
    }
    return [$json,base64_encode($signature)];
}

function reject1986(array $args): void
{
    try {
        Evidence::forCancellation(...$args);
    } catch (DomainException) {
        return;
    }
    throw new RuntimeException('Untrusted evidence accepted');
}

putenv('SIF_ENV=development');
$commercial1986 = testSigner1986('OBLIGATION');
$accounting1986 = testSigner1986('OWNERSHIP');
$context1986 = ['request_id'=>'test','actor_id'=>'qa','input_hash'=>str_repeat('a',64),
    'source_hash'=>str_repeat('b',64),'snapshot_hash'=>str_repeat('c',64),
    'enrollment_id'=>5,'idpag'=>12,'state'=>'1','price_cents'=>9000,'payment_cents'=>9000];
$q1986 = sign1986('OBLIGATION',$commercial1986,$context1986,['approved'=>true]);
$o1986 = sign1986('OWNERSHIP',$accounting1986,$context1986,['lot'=>[]]);
Evidence::forCancellation(...array_merge($q1986,$o1986));
reject1986([$q1986[0].' ',$q1986[1],...$o1986]);
reject1986([...$q1986,...sign1986('OWNERSHIP',$commercial1986,$context1986,['lot'=>[]])]);
reject1986([...$q1986,...sign1986('OBLIGATION',$accounting1986,$context1986,['lot'=>[]])]);
foreach ($context1986 as $field=>$value) {
    reject1986([...$q1986,...sign1986('OWNERSHIP',$accounting1986,[$field=>'changed']+$context1986,['lot'=>[]])]);
}
foreach ([-600,600] as $offset) {
    reject1986([...$q1986,...sign1986('OWNERSHIP',$accounting1986,$context1986,['lot'=>[]],$offset)]);
}
putenv('SIF_ENV=production');
reject1986([...$q1986,...$o1986]);
putenv('SIF_ENV=development');
$old1986 = getenv('SIF_DEV_ENROLLMENT_OWNERSHIP_PUBLIC_KEY');
putenv('SIF_DEV_ENROLLMENT_OWNERSHIP_PUBLIC_KEY');
reject1986([...$q1986,...$o1986]);
putenv('SIF_DEV_ENROLLMENT_OWNERSHIP_PUBLIC_KEY='.getenv('SIF_DEV_ENROLLMENT_OBLIGATION_PUBLIC_KEY'));
reject1986([...$q1986,...sign1986('OWNERSHIP',$commercial1986,$context1986,['lot'=>[]])]);
putenv('SIF_DEV_ENROLLMENT_OWNERSHIP_PUBLIC_KEY='.$old1986);
echo "OK DEV signed enrollment evidence, separation, context, expiry and tampering\n";
