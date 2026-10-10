<?php

declare(strict_types=1);
require __DIR__ . '/../src/Aeat/EvidenceVerifier.php';
use Prisma\Sif\Aeat\EvidenceVerifier;

$root = sys_get_temp_dir() . '/uc009-evidence-' . bin2hex(random_bytes(8));
mkdir($root, 0700, true);
$base = '20261010T030000Z-' . str_repeat('a', 24);
$request = '<soap:Envelope>request</soap:Envelope>';
$response = '<soap:Envelope>response</soap:Envelope>';
$verifier = new EvidenceVerifier();
$passed = 0;
$failed = 0;
function check(string $name, callable $call, bool $expectThrow = false): void {
    global $passed, $failed;
    try {
        $result = $call();
        if ($expectThrow) { throw new RuntimeException('Expected exception was not raised.'); }
        if ($result !== true) { throw new RuntimeException('Check returned false.'); }
        $passed++;
        echo "[PASS] {$name}\n";
    } catch (Throwable $e) {
        if ($expectThrow && $e->getMessage() !== 'Expected exception was not raised.') {
            $passed++;
            echo "[PASS] {$name} (rejected)\n";
        } else {
            $failed++;
            echo "[FAIL] {$name}: {$e->getMessage()}\n";
        }
    }
}
function writePair(string $root, string $id, string $request, string $response): string {
    $p = $root . '/' . $id;
    mkdir($p, 0700, true);
    file_put_contents($p.'/request.xml', $request);
    file_put_contents($p.'/response.xml', $response);
    file_put_contents($p.'/request.json', json_encode(['request_sha256'=>hash('sha256',$request), 'environment'=>'preproduction','aeat_transport_mode'=>'test','release_id'=>null,'endpoint'=>'https://example.invalid/soap', 'submission_attempt_uuid'=>'12345678-1234-4234-9234-123456789012','uuid_factura'=>'abc','fiscal_order'=>1], JSON_THROW_ON_ERROR));
    file_put_contents($p.'/response.json', json_encode(['response_sha256'=>hash('sha256',$response), 'http_status'=>200], JSON_THROW_ON_ERROR));
    return $p;
}
function uniqueId(int $n): string {return '20261010T030000Z-' . sprintf('%024x', $n);}
function expectInvalid(EvidenceVerifier $v, string $root, string $id): bool {
    $status = $v->verify($root, $id);
    return $status['integrity_ok'] === false && $status['state'] === 'INVALID';
}
function purge(string $path): void {
    if (is_link($path) || is_file($path)) {unlink($path);return;}
    if (is_dir($path)) { foreach(scandir($path) as $f) {if($f!=='.'&&$f!=='..')purge($path.'/'.$f);}rmdir($path); }
}
try {
    $id=uniqueId(1);$dir=writePair($root,$id,$request,$response);
    check('verified response pair', fn()=> ($verifier->readVerifiedPair($root,$id)['response_http_status']??null)===200);
    check('hashes exactly match bytes', fn()=>($verifier->readVerifiedPair($root,$id)['request_sha256']??null)===hash('sha256',$request)&&($verifier->readVerifiedPair($root,$id)['response_sha256']??null)===hash('sha256',$response));
    check('hashes never attest AEAT acceptance', fn()=> $verifier->verify($root,$id)['aeat_acceptance_verified']===false);
    $id=uniqueId(2);$p=writePair($root,$id,$request,$response);file_put_contents($p.'/response.xml',$response.'TAMPER');
    check('response tampering fails integrity', fn()=>expectInvalid($verifier,$root,$id));
    check('response tampering cannot return verified pair', fn()=> $verifier->readVerifiedPair($root,$id),true);
    $id=uniqueId(3);$p=writePair($root,$id,$request,$response);file_put_contents($p.'/request.xml','altered');
    check('request tampering fails integrity', fn()=>expectInvalid($verifier,$root,$id));
    $id=uniqueId(4);$p=writePair($root,$id,$request,$response);unlink($p.'/response.xml');
    check('orphan response metadata fails integrity', fn()=>expectInvalid($verifier,$root,$id));
    $id=uniqueId(5);$p=writePair($root,$id,$request,$response);unlink($p.'/response.xml');unlink($p.'/response.json');
    check('no response is incomplete not accepted', fn()=> $verifier->verify($root,$id)['state']==='INCOMPLETE');
    check('incomplete response cannot return verified pair', fn()=> $verifier->readVerifiedPair($root,$id),true);
    $id=uniqueId(6);$p=writePair($root,$id,$request,$response);file_put_contents($p.'/response.json','{broken');
    check('invalid response JSON fails integrity', fn()=>expectInvalid($verifier,$root,$id));
    $id=uniqueId(7);$p=writePair($root,$id,$request,$response);file_put_contents($p.'/response.json', json_encode(['response_sha256'=>hash('sha256',$response),'http_status'=>'200']));
    check('invalid HTTP metadata rejected by readVerifiedPair', fn()=> $verifier->readVerifiedPair($root,$id),true);
    $id=uniqueId(8);$p=writePair($root,$id,$request,$response);file_put_contents($p.'/failure.json',json_encode(['code'=>'TIMED_OUT','at_utc'=>'2026-10-10T03:00:00Z']));
    check('failed attempt never considered recorded response', fn()=> $verifier->verify($root,$id)['state']==='FAILED_ATTEMPT');
    check('failed attempt cannot return verified pair', fn()=> $verifier->readVerifiedPair($root,$id),true);
    $id=uniqueId(9);$p=writePair($root,$id,$request,$response);file_put_contents($p.'/failure.json','{"not-code":true}');
    check('invalid failure metadata rejected', fn()=> expectInvalid($verifier,$root,$id));
    $id=uniqueId(10);$p=writePair($root,$id,$request,$response);unlink($p.'/response.xml');symlink($root.'/'.uniqueId(1).'/response.xml',$p.'/response.xml');
    check('response XML symlink rejected', fn()=> expectInvalid($verifier,$root,$id));
    $id=uniqueId(11);symlink($root.'/'.uniqueId(1),$root.'/'.$id);
    check('attempt directory symlink rejected', fn()=> $verifier->verify($root,$id),true);
    check('invalid attempt ID rejected', fn()=> $verifier->verify($root,'../etc/passwd'),true);
    $id=uniqueId(12);$p=writePair($root,$id,$request,$response);file_put_contents($p.'/response.json',json_encode(['response_sha256'=>str_repeat('f',64),'http_status'=>200]));
    check('response metadata hash mismatch rejected', fn()=>expectInvalid($verifier,$root,$id));
    $id=uniqueId(13);$p=writePair($root,$id,$request,$response);unlink($p.'/request.json');
    check('orphan request XML rejected', fn()=>expectInvalid($verifier,$root,$id));
} finally {purge($root);}
echo "EVIDENCE VERIFIER: {$passed} passed, {$failed} failed\n";
exit($failed ? 1 : 0);
